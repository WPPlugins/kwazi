<?php
/**
 * Webhooks and their deliveries in kwazi_webhooks and kwazi_webhook_deliveries.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Integration\Webhook;
use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Integration\WebhookStore;
use Kwazi\Domain\Shared\Page;
use Kwazi\Infrastructure\WordPress\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables, always through $wpdb->prepare().

/**
 * WordPress implementation of the webhook store.
 */
final class WpWebhookStore implements WebhookStore {

	/**
	 * Every webhook, oldest first.
	 *
	 * @return Webhook[]
	 */
	public function all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $this->webhooks() ), ARRAY_A );
		return array_map( array( $this, 'webhook' ), $rows );
	}

	/**
	 * A webhook by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Webhook {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $this->webhooks(), $uuid ), ARRAY_A );
		return $row ? $this->webhook( $row ) : null;
	}

	/**
	 * A webhook by internal id.
	 *
	 * @param int $id Internal id.
	 */
	public function by_id( int $id ): ?Webhook {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->webhooks(), $id ), ARRAY_A );
		return $row ? $this->webhook( $row ) : null;
	}

	/**
	 * Stores a new webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function insert( Webhook $webhook ): void {
		global $wpdb;
		$wpdb->insert( $this->webhooks(), $this->webhook_row( $webhook ) );
		$webhook->id = (int) $wpdb->insert_id;
	}

	/**
	 * Saves a webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function update( Webhook $webhook ): void {
		global $wpdb;
		$wpdb->update( $this->webhooks(), $this->webhook_row( $webhook ), array( 'id' => (int) $webhook->id ) );
		// Switched on or resumed: deliveries that waited while it was off can go again.
		if ( $webhook->active && '' === $webhook->paused ) {
			Maintenance::ensure( Maintenance::WEBHOOKS );
		}
	}

	/**
	 * Saves only the failure count and the pause.
	 *
	 * @param Webhook $webhook Webhook.
	 */
	public function save_health( Webhook $webhook ): void {
		global $wpdb;
		$wpdb->update(
			$this->webhooks(),
			array(
				'failures' => $webhook->failures,
				'paused'   => $webhook->paused,
			),
			array( 'id' => (int) $webhook->id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Counts an attempt and holds the delivery, if no other run did since it was read.
	 *
	 * @param WebhookDelivery $delivery Delivery as read.
	 * @param string          $until    UTC datetime.
	 */
	public function claim( WebhookDelivery $delivery, string $until ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET attempts = attempts + 1, next_attempt_at = %s WHERE id = %d AND attempts = %d', $this->deliveries_table(), $until, (int) $delivery->id, $delivery->attempts ) );
	}

	/**
	 * Removes a webhook and its deliveries.
	 *
	 * @param int $id Internal id.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->deliveries_table(), array( 'webhook_id' => $id ), array( '%d' ) );
		$wpdb->delete( $this->webhooks(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Stores a new delivery.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 */
	public function insert_delivery( WebhookDelivery $delivery ): void {
		global $wpdb;
		$wpdb->insert( $this->deliveries_table(), $this->delivery_row( $delivery ) );
		$delivery->id = (int) $wpdb->insert_id;
		Maintenance::ensure( Maintenance::WEBHOOKS );
	}

	/**
	 * Saves a delivery.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 */
	public function update_delivery( WebhookDelivery $delivery ): void {
		global $wpdb;
		$wpdb->update( $this->deliveries_table(), $this->delivery_row( $delivery ), array( 'id' => (int) $delivery->id ) );
		// A retry (also after a manual resend) needs the queue run; it stops itself when nothing waits.
		if ( in_array( $delivery->status, array( 'queued', 'retrying' ), true ) ) {
			Maintenance::ensure( Maintenance::WEBHOOKS );
		}
	}

	/**
	 * A delivery by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function delivery( string $uuid ): ?WebhookDelivery {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $this->deliveries_table(), $uuid ), ARRAY_A );
		return $row ? $this->delivery_from( $row ) : null;
	}

	/**
	 * Due deliveries of webhooks that are on and not paused, oldest first.
	 *
	 * @param string $now   UTC datetime.
	 * @param int    $limit Maximum.
	 * @return WebhookDelivery[]
	 */
	public function due( string $now, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.* FROM %i d JOIN %i w ON w.id = d.webhook_id
				WHERE d.status IN ('queued', 'retrying') AND d.next_attempt_at <= %s AND w.active = 1 AND w.paused = ''
				ORDER BY d.next_attempt_at ASC, d.id ASC LIMIT %d",
				$this->deliveries_table(),
				$this->webhooks(),
				$now,
				$limit
			),
			ARRAY_A
		);
		return array_map( array( $this, 'delivery_from' ), $rows );
	}

	/**
	 * Deliveries of a webhook, newest first.
	 *
	 * @param int                  $webhook_id Internal id.
	 * @param array<string, mixed> $filters    status, cursor, limit.
	 * @phpstan-return Page<WebhookDelivery>
	 */
	public function deliveries( int $webhook_id, array $filters ): Page {
		global $wpdb;
		$sql  = 'FROM %i WHERE webhook_id = %d';
		$args = array( $this->deliveries_table(), $webhook_id );
		if ( isset( $filters['status'] ) ) {
			$sql   .= ' AND status = %s';
			$args[] = (string) $filters['status'];
		}
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $filters['cursor'] ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, ...$args ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$limit = max( 1, min( 100, (int) ( $filters['limit'] ?? 25 ) ) );
		$after = Page::after_id( isset( $filters['cursor'] ) ? (string) $filters['cursor'] : null );
		if ( null !== $after ) {
			$sql   .= ' AND id < %d';
			$args[] = $after;
		}
		$args[] = $limit + 1;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * ' . $sql . ' ORDER BY id DESC LIMIT %d', ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		$last = end( $rows );
		return new Page( array_map( array( $this, 'delivery_from' ), $rows ), $more && $last ? Page::cursor_for( (int) $last['id'] ) : null, $total );
	}

	/**
	 * Removes every delivery whose body mentions one of these values.
	 *
	 * @param string[] $needles Public id and email addresses.
	 */
	public function erase_mentioning( array $needles ): int {
		global $wpdb;
		$needles = array_values( array_filter( array_unique( $needles ), static fn( string $needle ) => '' !== $needle ) );
		if ( array() === $needles ) {
			return 0;
		}
		$where = implode( ' OR ', array_fill( 0, count( $needles ), 'payload LIKE %s' ) );
		$args  = array_map( static fn( string $needle ) => '%' . $wpdb->esc_like( $needle ) . '%', $needles );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ' . $where, $this->deliveries_table(), ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One fixed placeholder per value.
	}

	/**
	 * Removes deliveries created before a moment.
	 *
	 * @param string $before UTC datetime.
	 */
	public function purge( string $before ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->deliveries_table(), $before ) );
	}

	/**
	 * Table of webhooks.
	 */
	private function webhooks(): string {
		global $wpdb;
		return $wpdb->prefix . 'kwazi_webhooks';
	}

	/**
	 * Table of deliveries.
	 */
	private function deliveries_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kwazi_webhook_deliveries';
	}

	/**
	 * Columns of a webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 * @return array<string, mixed>
	 */
	private function webhook_row( Webhook $webhook ): array {
		return array(
			'uuid'        => $webhook->uuid,
			'name'        => $webhook->name,
			'url'         => $webhook->url,
			'events'      => (string) wp_json_encode( array_values( $webhook->events ) ),
			'secret'      => $webhook->sealed_secret,
			'secret_hint' => $webhook->secret_hint,
			'active'      => $webhook->active ? 1 : 0,
			'paused'      => $webhook->paused,
			'failures'    => $webhook->failures,
			'created_by'  => $webhook->created_by,
			'created_at'  => $webhook->created_at,
			'updated_at'  => '' === $webhook->updated_at ? null : $webhook->updated_at,
		);
	}

	/**
	 * A webhook from its row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function webhook( array $row ): Webhook {
		$webhook                = new Webhook();
		$webhook->id            = (int) $row['id'];
		$webhook->uuid          = (string) $row['uuid'];
		$webhook->name          = (string) $row['name'];
		$webhook->url           = (string) $row['url'];
		$events                 = json_decode( (string) $row['events'], true );
		$webhook->events        = is_array( $events ) ? array_values( array_filter( $events, 'is_string' ) ) : array();
		$webhook->sealed_secret = (string) $row['secret'];
		$webhook->secret_hint   = (string) $row['secret_hint'];
		$webhook->active        = (bool) (int) $row['active'];
		$webhook->paused        = (string) $row['paused'];
		$webhook->failures      = (int) $row['failures'];
		$webhook->created_by    = null === $row['created_by'] ? null : (int) $row['created_by'];
		$webhook->created_at    = (string) $row['created_at'];
		$webhook->updated_at    = (string) ( $row['updated_at'] ?? '' );
		return $webhook;
	}

	/**
	 * Columns of a delivery.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 * @return array<string, mixed>
	 */
	private function delivery_row( WebhookDelivery $delivery ): array {
		return array(
			'uuid'            => $delivery->uuid,
			'webhook_id'      => $delivery->webhook_id,
			'event'           => $delivery->event,
			'event_id'        => $delivery->event_id,
			'payload'         => $delivery->payload,
			'status'          => $delivery->status,
			'attempts'        => $delivery->attempts,
			'response_code'   => $delivery->response_code,
			'error'           => $delivery->error,
			'duration_ms'     => $delivery->duration_ms,
			'next_attempt_at' => $delivery->next_attempt_at,
			'created_at'      => $delivery->created_at,
			'delivered_at'    => $delivery->delivered_at,
		);
	}

	/**
	 * A delivery from its row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function delivery_from( array $row ): WebhookDelivery {
		$delivery                  = new WebhookDelivery();
		$delivery->id              = (int) $row['id'];
		$delivery->uuid            = (string) $row['uuid'];
		$delivery->webhook_id      = (int) $row['webhook_id'];
		$delivery->event           = (string) $row['event'];
		$delivery->event_id        = (string) $row['event_id'];
		$delivery->payload         = (string) $row['payload'];
		$delivery->status          = (string) $row['status'];
		$delivery->attempts        = (int) $row['attempts'];
		$delivery->response_code   = null === $row['response_code'] ? null : (int) $row['response_code'];
		$delivery->error           = (string) $row['error'];
		$delivery->duration_ms     = (int) $row['duration_ms'];
		$delivery->next_attempt_at = null === $row['next_attempt_at'] ? null : (string) $row['next_attempt_at'];
		$delivery->created_at      = (string) $row['created_at'];
		$delivery->delivered_at    = null === $row['delivered_at'] ? null : (string) $row['delivered_at'];
		return $delivery;
	}
}
