<?php
/**
 * Webhooks (Fase 4b): managers of integrations subscribe an https address to public events. Every
 * event becomes a signed delivery, sent from a queue (never during a visitor's request), retried
 * up to 6 times, and after 20 failures in a row the webhook pauses and the owner gets a mail. The
 * secret is shown once and stored encrypted (A2); the address is checked again before every send.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Domain\Shared\RateLimiter;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook use cases.
 */
final class WebhookService {

	public const MAX_WEBHOOKS = 20;

	public const MAX_ATTEMPTS = 6;

	/**
	 * Seconds to wait after attempt 1, 2, 3, 4 and 5.
	 */
	public const RETRY_DELAYS = array( 60, 300, 1800, 7200, 43200 );

	public const PAUSE_AFTER = 20;

	public const KEEP_DAYS = 30;

	public const TEST_EVENT = 'webhook.test';

	/**
	 * Tests and resends per webhook in MANUAL_WINDOW seconds: each sends a request out at once.
	 */
	public const MANUAL_LIMIT = 10;

	public const MANUAL_WINDOW = 600;

	/**
	 * What a manager of integrations sets on a webhook; anything else is refused.
	 */
	private const WRITABLE = array( 'name', 'url', 'events', 'active' );

	/**
	 * Deliveries per queue run.
	 */
	private const BATCH = 200;

	/**
	 * Seconds a delivery is held while it is sent: a run that dies meanwhile does not block the queue.
	 */
	private const LEASE = 600;

	/**
	 * Seconds one run may send for; the next run (5 minutes later) takes the rest.
	 */
	private const RUN_SECONDS = 20;

	/**
	 * Wires the service.
	 *
	 * @param WebhookStore     $store       Storage.
	 * @param SecretBox        $box         Secret encryption.
	 * @param UrlGuard         $guard       SSRF check.
	 * @param WebhookTransport $transport   HTTP.
	 * @param WebhookNotifier  $notifier    Mail to the owner.
	 * @param Permissions      $permissions Permission checks.
	 * @param Events           $events      Event bus.
	 * @param string[]         $available   Public events of the apps that are on.
	 * @param RateLimiter      $limiter     Limit on tests and resends.
	 */
	public function __construct(
		private readonly WebhookStore $store,
		private readonly SecretBox $box,
		private readonly UrlGuard $guard,
		private readonly WebhookTransport $transport,
		private readonly WebhookNotifier $notifier,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly array $available,
		private readonly RateLimiter $limiter
	) {
	}

	/**
	 * The events a webhook can subscribe to.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_integrations.
	 * @return string[]
	 */
	public function events( Actor $actor ): array {
		$this->require( $actor );
		return $this->available;
	}

	/**
	 * Every webhook.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_integrations.
	 * @return Webhook[]
	 */
	public function all( Actor $actor ): array {
		$this->require( $actor );
		return $this->store->all();
	}

	/**
	 * One webhook.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id.
	 *
	 * @throws NotFoundException Unknown.
	 */
	public function get( Actor $actor, string $uuid ): Webhook {
		$this->require( $actor );
		return $this->find( $uuid );
	}

	/**
	 * A new webhook, with its secret: the only time the secret is shown.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_integrations.
	 * @param array<string, mixed> $data  name, url, events, active.
	 * @return array{webhook: Webhook, secret: string}
	 *
	 * @throws ValidationException Errors by key, or webhook: too_many.
	 */
	public function create( Actor $actor, array $data ): array {
		$this->require( $actor );
		if ( count( $this->store->all() ) >= self::MAX_WEBHOOKS ) {
			ValidationException::raise( array( 'webhook' => 'too_many' ) );
		}
		$webhook             = new Webhook();
		$webhook->uuid       = Uuid::v7();
		$webhook->created_by = $actor->user_id;
		$webhook->created_at = gmdate( 'Y-m-d H:i:s' );
		$webhook->updated_at = $webhook->created_at;
		$this->apply( $webhook, $data, true );
		$secret = $this->seal( $webhook );
		$this->store->insert( $webhook );
		$this->events->dispatch( 'webhook_created', array( $webhook, $actor ) );
		return array(
			'webhook' => $webhook,
			'secret'  => $secret,
		);
	}

	/**
	 * Changes a webhook. Switching it on again resumes it after a pause for failures.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_integrations.
	 * @param string               $uuid  Public id.
	 * @param array<string, mixed> $data  name, url, events, active.
	 *
	 * @throws ValidationException Errors by key.
	 */
	public function update( Actor $actor, string $uuid, array $data ): Webhook {
		$this->require( $actor );
		$webhook = $this->find( $uuid );
		$before  = self::settings( $webhook );
		$this->apply( $webhook, $data, false );
		$after = self::settings( $webhook );
		// Names of the changed fields (never values) for the audit log: where data goes matters.
		$changed = array_keys( array_filter( $before, static fn( $value, string $key ) => $value !== $after[ $key ], ARRAY_FILTER_USE_BOTH ) );
		if ( true === ( $data['active'] ?? null ) && 'failures' === $webhook->paused ) {
			$webhook->paused   = '';
			$webhook->failures = 0;
		}
		$webhook->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->store->update( $webhook );
		$this->events->dispatch( 'webhook_updated', array( $webhook, $changed, $actor ) );
		return $webhook;
	}

	/**
	 * What an admin sets on a webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 * @return array<string, mixed>
	 */
	private static function settings( Webhook $webhook ): array {
		return array(
			'name'   => $webhook->name,
			'url'    => $webhook->url,
			'events' => $webhook->events,
			'active' => $webhook->active,
		);
	}

	/**
	 * A new secret (the old one stops working at once); resumes a webhook paused for its secret.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id.
	 * @return array{webhook: Webhook, secret: string}
	 */
	public function regenerate( Actor $actor, string $uuid ): array {
		$this->require( $actor );
		$webhook = $this->find( $uuid );
		$secret  = $this->seal( $webhook );
		if ( 'secret' === $webhook->paused ) {
			$webhook->paused = '';
		}
		$webhook->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->store->update( $webhook );
		$this->events->dispatch( 'webhook_secret_regenerated', array( $webhook, $actor ) );
		return array(
			'webhook' => $webhook,
			'secret'  => $secret,
		);
	}

	/**
	 * Removes a webhook and its deliveries.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id.
	 */
	public function delete( Actor $actor, string $uuid ): void {
		$this->require( $actor );
		$webhook = $this->find( $uuid );
		$this->store->delete( (int) $webhook->id );
		$this->events->dispatch( 'webhook_deleted', array( $webhook, $actor ) );
	}

	/**
	 * Sends a test event right away, also to a webhook that is off or paused. It is tried once:
	 * a failed test is not retried by the queue.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id.
	 *
	 * @throws RateLimitedException Too many tests and resends for this webhook.
	 */
	public function test( Actor $actor, string $uuid ): WebhookDelivery {
		$this->require( $actor );
		$webhook = $this->find( $uuid );
		$this->limit( $webhook );
		$delivery = $this->queue(
			$webhook,
			array(
				'event'       => self::TEST_EVENT,
				'id'          => 'evt_' . Uuid::v7(),
				'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'data'        => array(
					'webhook' => array(
						'id'   => $webhook->uuid,
						'name' => $webhook->name,
					),
				),
			)
		);
		$delivery = $this->attempt( $delivery, $webhook, time(), true );
		// Also when it could not be signed (still queued): a test is finished, never sent later.
		if ( 'delivered' !== $delivery->status && 'failed' !== $delivery->status ) {
			$delivery->status          = 'failed';
			$delivery->next_attempt_at = null;
			$this->store->update_delivery( $delivery );
		}
		$this->events->dispatch( 'webhook_tested', array( $webhook, $delivery, $actor ) );
		return $delivery;
	}

	/**
	 * Deliveries of a webhook, newest first.
	 *
	 * @param Actor                $actor   Actor; needs kwazi_manage_integrations.
	 * @param string               $uuid    Public id of the webhook.
	 * @param array<string, mixed> $filters status, cursor, limit.
	 * @phpstan-return Page<WebhookDelivery>
	 */
	public function deliveries( Actor $actor, string $uuid, array $filters ): Page {
		$this->require( $actor );
		$webhook = $this->find( $uuid );
		if ( isset( $filters['status'] ) && ! in_array( $filters['status'], WebhookDelivery::STATUSES, true ) ) {
			ValidationException::raise( array( 'status' => 'invalid' ) );
		}
		return $this->store->deliveries( (int) $webhook->id, $filters );
	}

	/**
	 * One delivery.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id of the delivery.
	 *
	 * @throws NotFoundException Unknown.
	 */
	public function delivery( Actor $actor, string $uuid ): WebhookDelivery {
		$this->require( $actor );
		$delivery = $this->store->delivery( $uuid );
		if ( null === $delivery ) {
			NotFoundException::raise( 'webhook_delivery' );
		}
		return $delivery;
	}

	/**
	 * Tries a delivery again right away.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_integrations.
	 * @param string $uuid  Public id of the delivery.
	 *
	 * @throws RateLimitedException Too many tests and resends for this webhook.
	 */
	public function resend( Actor $actor, string $uuid ): WebhookDelivery {
		$delivery = $this->delivery( $actor, $uuid );
		$webhook  = $this->store->by_id( $delivery->webhook_id );
		if ( null === $webhook ) {
			NotFoundException::raise( 'webhook' );
		}
		$this->limit( $webhook );
		$delivery = $this->attempt( $delivery, $webhook, time(), true );
		$this->events->dispatch( 'webhook_delivery_resent', array( $webhook, $delivery, $actor ) );
		return $delivery;
	}

	/**
	 * Counts a test or resend: each sends a request out at once, so they are limited per webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 *
	 * @throws RateLimitedException Over the limit.
	 */
	private function limit( Webhook $webhook ): void {
		if ( ! $this->limiter->allow( 'webhook_manual|' . $webhook->uuid, self::MANUAL_LIMIT, self::MANUAL_WINDOW ) ) {
			RateLimitedException::raise();
		}
	}

	/**
	 * Queues a public event for every active webhook that wants it (system: no actor).
	 *
	 * @param array<string, mixed> $event { event, id, occurred_at, data }.
	 * @return int Queued deliveries.
	 */
	public function enqueue( array $event ): int {
		$name = (string) ( $event['event'] ?? '' );
		if ( ! in_array( $name, $this->available, true ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $this->store->all() as $webhook ) {
			if ( $webhook->active && '' === $webhook->paused && in_array( $name, $webhook->events, true ) ) {
				$this->queue( $webhook, $event );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Sends what is due (system: the cron).
	 *
	 * @param int $now Unix time.
	 * @return int Attempts made.
	 */
	public function run( int $now ): int {
		$started = time();
		$count   = 0;
		foreach ( $this->store->due( gmdate( 'Y-m-d H:i:s', $now ), self::BATCH ) as $delivery ) {
			if ( time() - $started >= self::RUN_SECONDS ) {
				break;
			}
			// Read per delivery: it can be paused, switched off or changed halfway through a batch.
			$webhook = $this->store->by_id( $delivery->webhook_id );
			if ( null === $webhook || ! $webhook->active || '' !== $webhook->paused ) {
				continue;
			}
			$before = $delivery->attempts;
			$this->attempt( $delivery, $webhook, $now );
			// Another run may have claimed it first.
			if ( $delivery->attempts > $before ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Whether a delivery of an active webhook still waits to be sent (system: the cron stops itself when not).
	 */
	public function pending(): bool {
		return array() !== $this->store->due( '9999-12-31 23:59:59', 1 );
	}

	/**
	 * Removes deliveries older than KEEP_DAYS (system: the daily cron).
	 *
	 * @param int $now Unix time.
	 * @return int Removed.
	 */
	public function purge( int $now ): int {
		return $this->store->purge( gmdate( 'Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400 ) );
	}

	/**
	 * One attempt: decrypt, claim, check the address again, sign, send, then schedule the next try or
	 * pause the webhook. Skipped when another run claimed the delivery first.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 * @param Webhook         $webhook  Its webhook.
	 * @param int             $now      Unix time.
	 * @param bool            $manual   A test or resend: the outcome does not count towards the pause (B40).
	 */
	private function attempt( WebhookDelivery $delivery, Webhook $webhook, int $now, bool $manual = false ): WebhookDelivery {
		$secret = $this->box->open( $webhook->sealed_secret );
		if ( null === $secret ) {
			// Never send unsigned: pause until a new secret is made.
			$delivery->error = 'secret_unreadable';
			$this->store->update_delivery( $delivery );
			$this->pause( $webhook, 'secret' );
			return $delivery;
		}
		// Counted before sending: a run that dies while sending still uses up an attempt, and the
		// delivery waits LEASE seconds instead of blocking the front of the queue.
		if ( ! $this->store->claim( $delivery, gmdate( 'Y-m-d H:i:s', $now + self::LEASE ) ) ) {
			return $delivery;
		}
		++$delivery->attempts;
		$address = $this->guard->address( $webhook->url );
		if ( null === $address ) {
			$result = array(
				'code'  => null,
				'error' => 'not_allowed',
				'ms'    => 0,
			);
		} else {
			$result = $this->transport->post(
				$webhook->url,
				$address,
				array(
					'Content-Type'      => 'application/json',
					'X-Kwazi-Event'     => $delivery->event,
					'X-Kwazi-Delivery'  => $delivery->uuid,
					// The moment of sending: receivers reject signatures older than five minutes.
					'X-Kwazi-Signature' => WebhookSignature::header( $secret, time(), $delivery->payload ),
				),
				$delivery->payload
			);
		}
		$delivery->response_code = $result['code'];
		$delivery->duration_ms   = $result['ms'];
		if ( null !== $result['code'] && $result['code'] >= 200 && $result['code'] < 300 ) {
			$delivery->status          = 'delivered';
			$delivery->error           = '';
			$delivery->next_attempt_at = null;
			$delivery->delivered_at    = gmdate( 'Y-m-d H:i:s', $now );
			if ( ! $manual && 0 !== $webhook->failures ) {
				$webhook->failures = 0;
				$this->store->save_health( $webhook );
			}
		} else {
			$delivery->error = '' !== $result['error'] ? $result['error'] : 'HTTP ' . (int) $result['code'];
			if ( $delivery->attempts >= self::MAX_ATTEMPTS ) {
				$delivery->status          = 'failed';
				$delivery->next_attempt_at = null;
			} else {
				$delivery->status          = 'retrying';
				$delivery->next_attempt_at = gmdate( 'Y-m-d H:i:s', $now + self::RETRY_DELAYS[ $delivery->attempts - 1 ] );
			}
			if ( ! $manual ) {
				++$webhook->failures;
				if ( $webhook->failures >= self::PAUSE_AFTER ) {
					$this->pause( $webhook, 'failures' );
				} else {
					$this->store->save_health( $webhook );
				}
			}
		}//end if
		$this->store->update_delivery( $delivery );
		return $delivery;
	}

	/**
	 * Pauses a webhook and tells the owner, once.
	 *
	 * @param Webhook $webhook Webhook.
	 * @param string  $reason  failures or secret.
	 */
	private function pause( Webhook $webhook, string $reason ): void {
		if ( '' !== $webhook->paused ) {
			$this->store->save_health( $webhook );
			return;
		}
		$webhook->paused = $reason;
		$this->store->save_health( $webhook );
		$this->notifier->paused( $webhook );
	}

	/**
	 * A new queued delivery for a webhook.
	 *
	 * @param Webhook              $webhook Webhook.
	 * @param array<string, mixed> $event   Public event.
	 */
	private function queue( Webhook $webhook, array $event ): WebhookDelivery {
		$delivery                  = new WebhookDelivery();
		$delivery->uuid            = Uuid::v7();
		$delivery->webhook_id      = (int) $webhook->id;
		$delivery->event           = (string) $event['event'];
		$delivery->event_id        = (string) ( $event['id'] ?? '' );
		$delivery->payload         = (string) json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain code uses no WordPress (B13); the event holds only strings, numbers and arrays.
		$delivery->created_at      = gmdate( 'Y-m-d H:i:s' );
		$delivery->next_attempt_at = $delivery->created_at;
		$this->store->insert_delivery( $delivery );
		return $delivery;
	}

	/**
	 * A new secret, stored encrypted on the webhook.
	 *
	 * @param Webhook $webhook Webhook.
	 * @return string The secret, to show once.
	 */
	private function seal( Webhook $webhook ): string {
		$secret                 = 'whsec_' . bin2hex( random_bytes( 32 ) );
		$webhook->sealed_secret = $this->box->seal( $secret );
		$webhook->secret_hint   = substr( $secret, -4 );
		return $secret;
	}

	/**
	 * Validates and copies the changeable properties.
	 *
	 * @param Webhook              $webhook Webhook.
	 * @param array<string, mixed> $data    name, url, events, active.
	 * @param bool                 $all     Whether every property is required (a new webhook).
	 *
	 * @throws ValidationException Errors by key.
	 */
	private function apply( Webhook $webhook, array $data, bool $all ): void {
		$errors = array_fill_keys( array_map( 'strval', array_keys( array_diff_key( $data, array_flip( self::WRITABLE ) ) ) ), 'unknown_field' );
		if ( $all || array_key_exists( 'name', $data ) ) {
			try {
				$webhook->name = Input::line( $data['name'] ?? '', 190 );
				if ( '' === $webhook->name ) {
					$errors['name'] = 'required';
				}
			} catch ( \InvalidArgumentException $e ) {
				$errors['name'] = $e->getMessage();
			}
		}
		if ( $all || array_key_exists( 'url', $data ) ) {
			$url = is_string( $data['url'] ?? null ) ? trim( $data['url'] ) : '';
			if ( strlen( $url ) > 500 || 1 !== preg_match( '#^https://[^\s\x00-\x1f\x7f]+$#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$errors['url'] = 'invalid_url';
			} elseif ( ! $this->guard->allowed( $url ) ) {
				$errors['url'] = 'not_allowed';
			} else {
				$webhook->url = $url;
			}
		}
		if ( $all || array_key_exists( 'events', $data ) ) {
			$events = $data['events'] ?? null;
			if ( ! is_array( $events ) || array() === $events ) {
				$errors['events'] = 'required';
			} elseif ( array_filter( $events, 'is_string' ) !== $events ) {
				$errors['events'] = 'invalid';
			} elseif ( array() !== array_diff( $events, $this->available ) ) {
				$errors['events'] = 'unknown_event';
			} else {
				$webhook->events = array_values( array_unique( array_map( 'strval', $events ) ) );
			}
		}
		if ( array_key_exists( 'active', $data ) ) {
			if ( ! is_bool( $data['active'] ) ) {
				$errors['active'] = 'invalid';
			} else {
				$webhook->active = $data['active'];
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
	}

	/**
	 * A webhook by public id.
	 *
	 * @param string $uuid Public id.
	 *
	 * @throws NotFoundException Unknown.
	 */
	private function find( string $uuid ): Webhook {
		$webhook = $this->store->by_uuid( $uuid );
		if ( null === $webhook ) {
			NotFoundException::raise( 'webhook' );
		}
		return $webhook;
	}

	/**
	 * Requires kwazi_manage_integrations.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) {
			ForbiddenException::raise( Capability::MANAGE_INTEGRATIONS );
		}
	}
}
