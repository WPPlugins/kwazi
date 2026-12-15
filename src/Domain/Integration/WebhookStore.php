<?php
/**
 * Storage of webhooks and their deliveries.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook storage port.
 */
interface WebhookStore {

	/**
	 * Every webhook, oldest first.
	 *
	 * @return Webhook[]
	 */
	public function all(): array;

	/**
	 * A webhook by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Webhook;

	/**
	 * A webhook by internal id.
	 *
	 * @param int $id Internal id.
	 */
	public function by_id( int $id ): ?Webhook;

	/**
	 * Stores a new webhook and sets its id.
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function insert( Webhook $webhook ): void;

	/**
	 * Saves a webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function update( Webhook $webhook ): void;

	/**
	 * Saves only the failure count and the pause: the queue never overwrites what an admin
	 * changed meanwhile (on/off, address, secret).
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function save_health( Webhook $webhook ): void;

	/**
	 * Counts an attempt and holds the delivery until a moment, unless another run did since it was read.
	 *
	 * @param WebhookDelivery $delivery Delivery as read.
	 * @param string          $until    UTC datetime.
	 * @return bool Whether this run may send it.
	 */
	public function claim( WebhookDelivery $delivery, string $until ): bool;

	/**
	 * Removes a webhook and its deliveries.
	 *
	 * @param int $id Internal id.
	 */
	public function delete( int $id ): void;

	/**
	 * Stores a new delivery and sets its id.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 */
	public function insert_delivery( WebhookDelivery $delivery ): void;

	/**
	 * Saves a delivery.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 */
	public function update_delivery( WebhookDelivery $delivery ): void;

	/**
	 * A delivery by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function delivery( string $uuid ): ?WebhookDelivery;

	/**
	 * Deliveries to try now (queued or retrying, due), oldest first.
	 *
	 * @param string $now   UTC datetime.
	 * @param int    $limit Maximum.
	 * @return WebhookDelivery[]
	 */
	public function due( string $now, int $limit ): array;

	/**
	 * Deliveries of a webhook, newest first.
	 *
	 * @param int                  $webhook_id Internal id.
	 * @param array<string, mixed> $filters    status, cursor, limit.
	 * @phpstan-return Page<WebhookDelivery>
	 */
	public function deliveries( int $webhook_id, array $filters ): Page;

	/**
	 * Removes every delivery whose body mentions one of these values (erasure, GDPR art. 17):
	 * also the queued ones, so personal data is never sent after it was erased.
	 *
	 * @param string[] $needles Public id and email addresses of the person.
	 * @return int Removed.
	 */
	public function erase_mentioning( array $needles ): int;

	/**
	 * Removes deliveries created before a moment.
	 *
	 * @param string $before UTC datetime.
	 * @return int Removed.
	 */
	public function purge( string $before ): int;
}
