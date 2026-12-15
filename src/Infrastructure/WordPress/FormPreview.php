<?php
/**
 * Preview of a form on the site (V9): ?kwazi_form_preview=<id>&_wpnonce=… shows the form in the
 * theme, also a draft, only to whoever manages forms; sending is off. Not indexed, not cached.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Infrastructure\WordPress\Frontend\FormRenderer;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form preview page.
 */
final class FormPreview {

	private const NONCE = 'kwazi_form_preview';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ) );
	}

	/**
	 * Link to the preview of a form, for the current user.
	 *
	 * @param int $form_id Form id.
	 */
	public static function url( int $form_id ): string {
		return add_query_arg(
			array(
				'kwazi_form_preview' => $form_id,
				'_wpnonce'           => wp_create_nonce( self::NONCE ),
			),
			home_url( '/' )
		);
	}

	/**
	 * The preview, or null when the current user may not see it (or the form does not exist).
	 *
	 * @param int    $form_id Form id.
	 * @param string $nonce   Nonce from the link.
	 */
	public static function render( int $form_id, string $nonce ): ?string {
		return self::page( $form_id, (bool) wp_verify_nonce( $nonce, self::NONCE ) );
	}

	/**
	 * The preview for a checked link, or null.
	 *
	 * @param int  $form_id     Form id.
	 * @param bool $valid_nonce Whether the nonce of the link is valid.
	 */
	private static function page( int $form_id, bool $valid_nonce ): ?string {
		if ( ! $valid_nonce || ! current_user_can( Capability::MANAGE_FORMS ) ) {
			return null;
		}
		try {
			$form = Plugin::services()->forms()->get( Actor::user( get_current_user_id(), 'app' ), $form_id );
		} catch ( KwaziException $e ) {
			return null;
		}
		return '<h1>' . esc_html( $form->name ) . '</h1>' . FormRenderer::preview( $form );
	}

	/**
	 * Shows the page when the query asks for it.
	 */
	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- The nonce is verified right below, before anything is shown.
		if ( ! isset( $_GET['kwazi_form_preview'] ) || ! AppGate::on( 'forms' ) ) {
			return;
		}
		// The id becomes a number and the nonce a yes/no before anything is rendered: nothing of the
		// request reaches the page.
		$form_id = (int) absint( wp_unslash( $_GET['kwazi_form_preview'] ) );
		$valid   = isset( $_GET['_wpnonce'] ) && (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE );
		// phpcs:enable
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );
		$html = self::page( $form_id, $valid );
		status_header( null === $html ? 403 : 200 );
		MarketingPages::document(
			$html ?? '<p>' . esc_html__( 'You can’t see this preview. Open it again from the form builder.', 'kwazi' ) . '</p>',
			__( 'Form preview', 'kwazi' )
		);
		exit;
	}
}
