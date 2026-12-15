<?php
/**
 * Runs import batches: through WP-cron in the background, and one batch per status poll,
 * so an import also finishes on hosts where WP-cron does not fire (e.g. no loopback requests).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Import\Import;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background runner with a lock, so two requests never process the same batch.
 */
final class ImportRunner {

	public const HOOK = 'kwazi_import_batch';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'kwazi_import_started', array( self::class, 'on_started' ) );
		add_action(
			self::HOOK,
			static function ( string $uuid ): void {
				self::step( $uuid );
			}
		);
	}

	/**
	 * Queues the first background batch.
	 *
	 * @param Import $import Started import.
	 */
	public static function on_started( Import $import ): void {
		self::schedule( $import->uuid );
	}

	/**
	 * Processes one batch unless another request is busy with it; queues the next one.
	 *
	 * @param string $uuid Import id.
	 * @return bool Whether this request ran a batch (false: another one holds the import).
	 */
	public static function step( string $uuid ): bool {
		$lock = 'kwazi_import_lock_' . md5( $uuid );
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( (int) get_option( $lock ) > time() - 120 ) {
				return false;
			}
			update_option( $lock, time(), false );
			// Stale lock from a request that died.
		}
		try {
			$more = Plugin::services()->imports()->process_batch( $uuid );
		} finally {
			delete_option( $lock );
		}
		if ( $more ) {
			self::schedule( $uuid );
		}
		return true;
	}

	/**
	 * Queues a background batch.
	 *
	 * @param string $uuid Import id.
	 */
	private static function schedule( string $uuid ): void {
		if ( ! wp_next_scheduled( self::HOOK, array( $uuid ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( $uuid ) );
		}
	}
}
