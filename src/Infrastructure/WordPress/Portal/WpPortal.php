<?php
/**
 * WordPress side of the portal settings: the option, free paths, 2FA, login protection, images.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Domain\Portal\PortalEnvironment;
use Kwazi\Domain\Portal\PortalStore;
use Kwazi\Infrastructure\WordPress\Integrations\WpUrlGuard;
use Kwazi\Infrastructure\WordPress\Integrations\WpWebhookTransport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapter for the PortalStore and PortalEnvironment ports.
 */
final class WpPortal implements PortalStore, PortalEnvironment {

	/**
	 * Wires the adapter.
	 *
	 * @param \WP_HTTP_Proxy|null $proxy The site's proxy settings; null for WordPress's own.
	 */
	public function __construct( private readonly ?\WP_HTTP_Proxy $proxy = null ) {
	}

	/**
	 * Settings with the defaults.
	 *
	 * @return array{path: string, staff_out: bool, require_2fa: bool, idle_hours: int, logo_id: int|null, powered_by: bool, booking_page: bool, host: string, host_reachable: bool, host_https: bool, host_checked_at: string|null}
	 */
	public function settings(): array {
		return Portal::settings();
	}

	/**
	 * Saves the settings (autoloaded: read on every request).
	 *
	 * @param array{path: string, staff_out: bool, require_2fa: bool, idle_hours: int, logo_id: int|null, powered_by: bool, booking_page: bool, host: string, host_reachable: bool, host_https: bool, host_checked_at: string|null} $settings Settings.
	 */
	public function save( array $settings ): void {
		$stored = get_option( Portal::OPTION );
		$before = Portal::url();
		update_option( Portal::OPTION, $settings + ( is_array( $stored ) ? $stored : array() ), true );
		if ( Portal::url() !== $before ) {
			// A page cache may still hold the old page on the new address (the homepage on a new
			// portal host): LiteSpeed Cache's own hook; without that plugin nothing listens.
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's hook.
		}
	}

	/**
	 * Why a path cannot be the portal, or null.
	 *
	 * @param string $path Path.
	 */
	public function collision( string $path ): ?string {
		return Portal::collision( $path );
	}

	/**
	 * Whether the site has pretty permalinks.
	 */
	public function pretty_urls(): bool {
		return (bool) get_option( 'permalink_structure' );
	}

	/**
	 * Address of the portal at a path.
	 *
	 * @param string $path Path.
	 */
	public function url( string $path ): string {
		return get_option( 'permalink_structure' ) ? home_url( '/' . $path . '/' ) : Portal::url();
	}

	/**
	 * Address of the booking page at a path of the portal.
	 *
	 * @param string $path Path of the portal.
	 */
	public function booking_url( string $path ): string {
		return get_option( 'permalink_structure' ) ? home_url( '/' . $path . '/book/' ) : add_query_arg( 'kwazi_portal', 'book', home_url( '/' ) );
	}

	/**
	 * Host name of the site.
	 */
	public function site_host(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Asks the host for the answer to a one-time check: only this site can give it. HTTPS with a
	 * valid certificate first, then plain HTTP to tell a missing certificate from a wrong address.
	 * Only public addresses, pinned like webhooks (no SSRF to the network of the server).
	 *
	 * @param string $host Host name.
	 * @return array{reachable: bool, https: bool}
	 */
	public function probe( string $host ): array {
		$token = wp_generate_password( 32, false );
		set_transient( Portal::PROBE, hash( 'sha256', $token ), 2 * MINUTE_IN_SECONDS );
		$https     = $this->answers( 'https', $host, $token );
		$reachable = $https || $this->answers( 'http', $host, $token );
		delete_transient( Portal::PROBE );
		return array(
			'reachable' => $reachable,
			'https'     => $https,
		);
	}

	/**
	 * Whether the host gives this site's answer over a scheme.
	 *
	 * @param string $scheme https or http.
	 * @param string $host   Host name.
	 * @param string $token  Token of the check.
	 */
	private function answers( string $scheme, string $host, string $token ): bool {
		$guard   = new WpUrlGuard(
			static function ( string $name ): array {
				/**
				 * Addresses of a host for the portal host check (tests never use real DNS).
				 *
				 * @param string[]|null $addresses Null to look them up.
				 * @param string        $name      Host name.
				 */
				$addresses = apply_filters( 'kwazi_resolve_host', null, $name );
				return is_array( $addresses ) ? $addresses : WpUrlGuard::resolve( $name );
			}
		);
		$address = $guard->address( 'https://' . $host . '/' );
		// Without cURL, or behind a proxy that looks the host up itself, the pin cannot hold: then
		// nothing is asked (fail closed, as for webhooks).
		if ( null === $address || ! WpWebhookTransport::can_pin() || WpWebhookTransport::through_proxy( $scheme . '://' . $host . '/', $this->proxy ?? new \WP_HTTP_Proxy() ) ) {
			return false;
		}
		$response = wp_remote_get(
			$scheme . '://' . $host . '/?kwazi_portal_probe=' . $token,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 1024,
				// The checked address in cURL's form (IPv6 in brackets): never looked up again.
				'kwazi_pin'           => $host . ':' . ( 'https' === $scheme ? '443' : '80' ) . ':' . $address,
			)
		);
		return ! is_wp_error( $response )
			&& 200 === (int) wp_remote_retrieve_response_code( $response )
			&& hash_equals( (string) Portal::probe_answer( $token ), trim( (string) wp_remote_retrieve_body( $response ) ) );
	}

	/**
	 * The active 2FA plugin.
	 */
	public function two_factor(): ?string {
		return TwoFactor::provider();
	}

	/**
	 * The plugin that limits failed logins, or null when Kwazi does it.
	 */
	public function login_protection(): ?string {
		return LoginThrottle::other_protection();
	}

	/**
	 * Address of an image attachment.
	 *
	 * @param int $id Attachment id.
	 */
	public function image_url( int $id ): ?string {
		if ( ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$url = wp_get_attachment_image_url( $id, 'medium' );
		return is_string( $url ) ? $url : null;
	}
}
