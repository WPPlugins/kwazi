<?php
/**
 * Submitting a form without JavaScript: admin-post.php receives the POST, SubmissionService
 * handles it, and the visitor is sent back (Post/Redirect/Get). Errors and the values to show
 * again live for a few minutes under an unguessable key that only this browser has.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Infrastructure\WordPress\AppGate;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Infrastructure\WordPress\ClientIp;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-post.php handler.
 */
final class FormPost {

	private const PREFIX   = 'kwazi_fs_';
	private const LIFETIME = 600;

	/**
	 * Nonce action of a form posted without JavaScript.
	 */
	public const NONCE = 'kwazi_form_post';

	/**
	 * State read in this request, by form id.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $current = null;

	/**
	 * Hooks into WordPress: for visitors and for logged-in users alike; the form never acts as the user.
	 */
	public static function register(): void {
		add_action( 'admin_post_nopriv_kwazi_form', array( self::class, 'handle' ) );
		add_action( 'admin_post_kwazi_form', array( self::class, 'handle' ) );
		add_action( 'send_headers', array( self::class, 'no_cache' ) );
	}

	/**
	 * A page opened with a state key shows what the visitor typed: never store it in a page cache.
	 */
	public static function no_cache(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks that the key is there.
		if ( ! isset( $_GET['kwazi_form'] ) && ! isset( $_GET['kwazi_form_limited'] ) && ! isset( $_GET['kwazi_form_expired'] ) ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The shared constant that page cache plugins read.
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/**
	 * Handles the POST and redirects.
	 */
	public static function handle(): void {
		if ( ! AppGate::on( 'forms' ) ) {
			wp_die( esc_html__( 'Page not found', 'kwazi' ), '', array( 'response' => 404 ) );
		}
		$post = self::posted();
		wp_safe_redirect( null === $post ? self::expired() : self::process( $post ), 303 );
		exit;
	}

	/**
	 * A post without a valid nonce (a page open too long, or a post from another site): nothing of
	 * it is read or stored. It counts for the rate limit, and the visitor goes back to send again.
	 */
	private static function expired(): string {
		PublicRateLimit::allow( 'form' );
		$page = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );
		return add_query_arg( 'kwazi_form_expired', 1, $page );
	}

	/**
	 * The nonce checked first: without a valid one nothing else is read (null). Then only the values
	 * process() reads, each one sanitized. On top of the nonce: honeypot, time token, rate limit and
	 * validation on the server.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function posted(): ?array {
		$nonce = isset( $_POST['_kwazi_nonce'] ) && is_string( $_POST['_kwazi_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_kwazi_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return null;
		}
		$text = static fn( string $key ): string => isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return array(
			'kwazi_form' => isset( $_POST['kwazi_form'] ) && is_string( $_POST['kwazi_form'] ) ? absint( wp_unslash( $_POST['kwazi_form'] ) ) : 0,
			'page'       => isset( $_POST['page'] ) && is_string( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '',
			// A message keeps its lines; the service validates every value against the form.
			'fields'     => isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_textarea_field' ) : array(),
			'consents'   => isset( $_POST['consents'] ) && is_array( $_POST['consents'] ) ? map_deep( wp_unslash( $_POST['consents'] ), 'sanitize_text_field' ) : array(),
			'kwazi_hp'   => $text( 'kwazi_hp' ),
			'token'      => $text( 'token' ),
		);
	}

	/**
	 * Submits and returns where the visitor goes next.
	 *
	 * @param array<string, mixed> $post Posted data.
	 */
	public static function process( array $post ): string {
		$form_id = (int) ( $post['kwazi_form'] ?? 0 );
		$posted  = is_string( $post['page'] ?? null ) && '' !== $post['page'] ? $post['page'] : (string) wp_get_referer();
		$page    = wp_validate_redirect( esc_url_raw( $posted ), home_url( '/' ) );
		$form    = Plugin::services()->forms()->published( $form_id );
		if ( null === $form ) {
			return home_url( '/' );
		}
		// Every attempt counts, also one with errors: over the limit nothing is stored, a flag in the
		// URL is enough for the message.
		if ( ! PublicRateLimit::allow( 'form' ) ) {
			return add_query_arg( 'kwazi_form_limited', $form_id, $page ) . '#kwazi-form-' . $form_id;
		}
		$fields = self::values( $form->fields(), $post['fields'] ?? array() );

		$submissions = Plugin::services()->submissions();
		try {
			$submissions->submit(
				$form_id,
				array(
					'fields'   => $fields,
					'consents' => is_array( $post['consents'] ?? null ) ? $post['consents'] : array(),
					'honeypot' => is_string( $post['kwazi_hp'] ?? null ) ? $post['kwazi_hp'] : '',
					'token'    => is_string( $post['token'] ?? null ) ? $post['token'] : '',
				),
				array(
					'ip_hash'     => ClientIp::hash(),
					'page_url'    => $page,
					'now'         => time(),
					'attribution' => \Kwazi\Infrastructure\WordPress\Frontend\Attribution::cookie(),
				)
			);
			$after = $submissions->confirmation( $form_id );
			if ( 'redirect' === $after['type'] ) {
				return wp_validate_redirect( $after['url'], $page );
			}
			$state = array( 'sent' => true );
		} catch ( ValidationException $e ) {
			$errors = $e->details;
			$state  = array( 'values' => $fields );
			if ( isset( $errors['token'] ) ) {
				$state['error'] = 'expired';
				unset( $errors['token'] );
			}
			$state['errors'] = $errors;
		} catch ( RateLimitedException $e ) {
			// Over the limit nothing is stored: a flag in the URL is enough for the message.
			return add_query_arg( 'kwazi_form_limited', $form_id, $page ) . '#kwazi-form-' . $form_id;
		} catch ( NotFoundException $e ) {
			return home_url( '/' );
		}//end try

		return self::redirect( $form_id, $state, $page );
	}

	/**
	 * Stores the state under an unguessable key and returns the page to go back to.
	 *
	 * @param int                  $form_id Form id.
	 * @param array<string, mixed> $state   What the page shows.
	 * @param string               $page    Page of the form.
	 */
	private static function redirect( int $form_id, array $state, string $page ): string {
		$key = wp_generate_password( 32, false );
		set_transient( self::PREFIX . $key, array( 'form' => $form_id ) + $state, self::LIFETIME );
		return add_query_arg( 'kwazi_form', $key, $page ) . '#kwazi-form-' . $form_id;
	}

	/**
	 * The state stored under a key; read once, then deleted.
	 *
	 * @param string $key Key from the URL.
	 * @return array<string, mixed>
	 */
	public static function state( string $key ): array {
		if ( 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) {
			return array();
		}
		$state = get_transient( self::PREFIX . $key );
		delete_transient( self::PREFIX . $key );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * State for a form shown on this page after a redirect back.
	 *
	 * @param int $form_id Form id.
	 * @return array<string, mixed>
	 */
	public static function for_form( int $form_id ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a fixed message.
		if ( isset( $_GET['kwazi_form_limited'] ) && absint( $_GET['kwazi_form_limited'] ) === $form_id ) {
			return array( 'error' => 'rate_limited' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a fixed message.
		if ( isset( $_GET['kwazi_form_expired'] ) ) {
			return array( 'error' => 'expired' );
		}
		if ( null === self::$current ) {
			self::$current = array();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lookup by an unguessable key.
			$key = isset( $_GET['kwazi_form'] ) ? sanitize_text_field( wp_unslash( $_GET['kwazi_form'] ) ) : '';
			if ( '' !== $key ) {
				$state = self::state( $key );
				if ( isset( $state['form'] ) ) {
					self::$current[ (int) $state['form'] ] = $state;
				}
			}
		}
		return self::$current[ $form_id ] ?? array();
	}

	/**
	 * Posted values of this form's fields, limited in size; only kept to show them again after an error.
	 *
	 * @param array<int, array<string, mixed>> $elements Field elements of the form.
	 * @param mixed                            $fields   Posted fields.
	 * @return array<string, mixed>
	 */
	private static function values( array $elements, mixed $fields ): array {
		$fields = is_array( $fields ) ? $fields : array();
		$out    = array();
		foreach ( array_column( $elements, 'target' ) as $target ) {
			$value = $fields[ $target ] ?? null;
			if ( is_array( $value ) ) {
				$out[ $target ] = array_map( static fn( $v ) => mb_substr( is_scalar( $v ) ? (string) $v : '', 0, 500 ), array_slice( $value, 0, 50 ) );
			} elseif ( is_scalar( $value ) ) {
				// One over the limit, so the service refuses it (too_long) instead of a silent cut.
				$out[ $target ] = mb_substr( (string) $value, 0, \Kwazi\Domain\Submission\SubmissionService::MAX_VALUE + 1 );
			}
			// The country chosen next to a phone number; the service checks it against its list.
			if ( str_ends_with( $target, '.phone' ) && is_string( $fields[ $target . '@country' ] ?? null ) ) {
				$out[ $target . '@country' ] = substr( (string) $fields[ $target . '@country' ], 0, 2 );
			}
		}
		return $out;
	}
}
