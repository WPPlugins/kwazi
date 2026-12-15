<?php
/**
 * One event for one webhook, with its attempts.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Delivery record.
 */
final class WebhookDelivery {

	public const STATUSES = array( 'queued', 'retrying', 'delivered', 'failed' );

	public ?int $id = null;

	public string $uuid = '';

	public int $webhook_id = 0;

	/**
	 * Public event name.
	 *
	 * @var string
	 */
	public string $event = '';

	/**
	 * The event id from the payload (evt_…).
	 *
	 * @var string
	 */
	public string $event_id = '';

	/**
	 * The JSON body as sent.
	 *
	 * @var string
	 */
	public string $payload = '';

	public string $status = 'queued';

	public int $attempts = 0;

	public ?int $response_code = null;

	/**
	 * Short reason of the last failure: plain text, at most 200 characters.
	 *
	 * @var string
	 */
	public string $error = '';

	public int $duration_ms = 0;

	public ?string $next_attempt_at = null;

	public string $created_at = '';

	public ?string $delivered_at = null;
}
