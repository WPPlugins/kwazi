<?php
/**
 * Cron: the daily clean-up (trash after 30 days, imports, spam and webhook deliveries after 30 days),
 * the booking reminders every 5 minutes, and the webhook queue (every 5 minutes as a safety net,
 * and right after an event).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Contact\ContactService;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The kwazi_daily cron event.
 */
final class Maintenance {

	public const HOOK = 'kwazi_daily';

	public const REMINDERS = 'kwazi_reminders';

	public const WEBHOOKS = 'kwazi_webhooks';

	public const WEBHOOKS_NOW = 'kwazi_webhooks_now';

	/**
	 * The weekly usage statistics; only scheduled while the site owner shares them.
	 */
	public const TELEMETRY = 'kwazi_telemetry';

	/**
	 * Hooks into WordPress. Scheduling on init also repairs a lost event (e.g. after a migration).
	 */
	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Reminders every 5 minutes, as the spec says.
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( self::REMINDERS, array( self::class, 'reminders' ) );
		add_action( self::WEBHOOKS, array( self::class, 'webhooks' ) );
		add_action( self::WEBHOOKS_NOW, array( self::class, 'webhooks' ) );
		add_action( self::TELEMETRY, static fn() => Plugin::services()->telemetry()->run( time() ) );
		add_action( 'kwazi_public_event', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the 5-minute interval.
	 *
	 * @param array<string, array<string, mixed>> $schedules Intervals.
	 * @return array<string, array<string, mixed>>
	 */
	public static function intervals( array $schedules ): array {
		$schedules['kwazi_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (Kwazi reminders)', 'kwazi' ),
		);
		return $schedules;
	}

	/**
	 * Sends the booking reminders that are due; stops the event when none waits any more.
	 */
	public static function reminders(): void {
		// Booking off: nothing goes out, but the run stays, so waiting reminders still go out
		// once Booking is on again.
		if ( ! AppGate::on( 'booking' ) ) {
			return;
		}
		$appointments = Plugin::services()->appointments();
		$appointments->send_reminders( time() );
		if ( ! $appointments->reminders_wait( time() ) ) {
			wp_clear_scheduled_hook( self::REMINDERS );
		}
	}

	/**
	 * Makes sure a 5-minute event runs. The stores call this when work arrives (a queued delivery,
	 * a confirmed appointment): a site without that work has no 5-minute event at all.
	 *
	 * @param string $hook REMINDERS or WEBHOOKS.
	 */
	public static function ensure( string $hook ): void {
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'kwazi_five_minutes', $hook );
		}
	}

	/**
	 * Queues a public event for the webhooks that want it, and asks WordPress to send it soon:
	 * a cron run right away, started without waiting at the end of this request.
	 *
	 * @param array<string, mixed> $event Public event.
	 */
	public static function enqueue( array $event ): void {
		if ( Plugin::services()->webhooks()->enqueue( $event ) > 0 && ! wp_next_scheduled( self::WEBHOOKS_NOW ) ) {
			wp_schedule_single_event( time(), self::WEBHOOKS_NOW );
			add_action(
				'shutdown',
				static function (): void {
					spawn_cron();
				}
			);
		}
	}

	/**
	 * Sends the webhook deliveries that are due.
	 */
	public static function webhooks(): void {
		// ponytail: a retry sooner than 5 minutes waits for the next 5-minute run or the next event;
		// schedule a single event per retry time if that delay matters.
		$webhooks = Plugin::services()->webhooks();
		$webhooks->run( time() );
		if ( ! $webhooks->pending() ) {
			wp_clear_scheduled_hook( self::WEBHOOKS );
		}
	}

	/**
	 * Schedules the daily event once. The 5-minute events only exist while there is work (ensure()).
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Removes the event, on deactivation.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::REMINDERS );
		wp_clear_scheduled_hook( self::WEBHOOKS );
		wp_clear_scheduled_hook( self::WEBHOOKS_NOW );
		wp_clear_scheduled_hook( self::TELEMETRY );
	}

	/**
	 * The clean-up itself.
	 */
	public static function run(): void {
		$services = Plugin::services();
		$services->contacts()->purge_deleted_before( gmdate( 'Y-m-d H:i:s', time() - ContactService::TRASH_KEEP_DAYS * DAY_IN_SECONDS ) );
		$services->imports()->purge( time() );
		$services->submissions()->purge_spam( time() );
		$services->webhooks()->purge( time() );
		$services->audit()->purge( time() );
	}
}
