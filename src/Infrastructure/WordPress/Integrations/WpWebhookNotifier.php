<?php
/**
 * Mails the site's admin address when a webhook pauses.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\Webhook;
use Kwazi\Domain\Integration\WebhookNotifier;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Infrastructure\WordPress\MailLayout;
use Kwazi\Infrastructure\WordPress\Portal\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mail to the site administrator, in the Kwazi layout.
 */
final class WpWebhookNotifier implements WebhookNotifier {

	/**
	 * Sends the mail.
	 *
	 * @param Webhook $webhook Paused webhook.
	 */
	public function paused( Webhook $webhook ): void {
		$why = 'secret' === $webhook->paused
			? __( 'Kwazi can’t read its signing secret anymore, because the site’s security keys changed. Make a new secret to start it again.', 'kwazi' )
			/* translators: %d: number of failures */
			: sprintf( __( 'The last %d attempts to send to it failed. Check the app that receives them, then switch the webhook on again.', 'kwazi' ), WebhookService::PAUSE_AFTER );
		MailLayout::send(
			(string) get_option( 'admin_email' ),
			/* translators: 1: site name, 2: webhook name */
			sprintf( __( '[%1$s] Webhook "%2$s" paused', 'kwazi' ), wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ), $webhook->name ),
			array(
				/* translators: %s: webhook name */
				sprintf( __( 'Kwazi stopped sending events to the webhook "%s".', 'kwazi' ), $webhook->name ),
				$why,
				array(
					'button' => __( 'Open the webhooks', 'kwazi' ),
					'url'    => Portal::link( 'integrations/webhooks' ),
				),
			)
		);
	}
}
