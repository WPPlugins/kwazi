<?php
/**
 * The question when Kwazi is deactivated (Fase 6e, mockup Deactiveren): on the plugins screen,
 * for who may deactivate plugins, and only once Kwazi's service has an address. Skipping is as
 * easy as sending; without JavaScript the link simply deactivates.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Admin;

use Kwazi\Infrastructure\WordPress\Telemetry\WpTelemetryChannel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Script and texts of the question.
 */
final class DeactivateFeedback {

	public const HANDLE = 'kwazi-deactivate';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Loads the question on the plugins screen.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'plugins.php' !== $hook || ! current_user_can( 'activate_plugins' ) || ! ( new WpTelemetryChannel() )->live() ) {
			return;
		}
		$url = plugin_dir_url( KWAZI_FILE ) . 'assets/wp-admin/';
		wp_enqueue_style( self::HANDLE, $url . 'deactivate.css', array(), KWAZI_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			$url . 'deactivate.js',
			array(),
			KWAZI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.kwaziDeactivate = ' . wp_json_encode(
				array(
					'plugin'   => plugin_basename( KWAZI_FILE ),
					'path'     => rest_url( 'kwazi/v1/feedback/deactivate' ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'reasons'  => array(
						'temporary'       => __( 'Just temporarily, or I’m troubleshooting', 'kwazi' ),
						'missing_feature' => __( 'I’m missing a feature', 'kwazi' ),
						'too_hard'        => __( 'It’s too hard to set up', 'kwazi' ),
						'not_working'     => __( 'Something doesn’t work as expected', 'kwazi' ),
						'other_tool'      => __( 'I switched to another tool', 'kwazi' ),
						'other'           => __( 'Other', 'kwazi' ),
					),
					'messages' => array(
						'title' => __( 'Quick question before you go', 'kwazi' ),
						'intro' => __( 'Why are you deactivating Kwazi? Answering is optional.', 'kwazi' ),
						'more'  => __( 'Anything else? (optional)', 'kwazi' ),
						'note'  => __( 'Only your answer and the Kwazi, WordPress and PHP versions are sent. No site address or email. Your data stays on your site.', 'kwazi' ),
						'skip'  => __( 'Skip & deactivate', 'kwazi' ),
						'send'  => __( 'Send & deactivate', 'kwazi' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
