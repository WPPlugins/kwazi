<?php
/**
 * Tells the site owner that a webhook was paused.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notification port.
 */
interface WebhookNotifier {

	/**
	 * A webhook stopped sending.
	 *
	 * @param Webhook $webhook Webhook (paused says why).
	 */
	public function paused( Webhook $webhook ): void;
}
