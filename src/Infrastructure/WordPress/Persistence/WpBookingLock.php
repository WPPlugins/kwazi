<?php
/**
 * A MySQL named lock per staff member (GET_LOCK), so booking checks and writes one at a time. A
 * database without GET_LOCK (SQLite, as on WordPress Playground) gets an option as the lock.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\BookingLock;
use Kwazi\Domain\Shared\ConflictException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Locks are not data: no WordPress API or cache applies.

/**
 * WordPress implementation of the BookingLock port.
 */
final class WpBookingLock implements BookingLock {

	public const WAIT = 5;

	/**
	 * A lock older than this belongs to a request that died.
	 */
	private const STALE = 30;

	/**
	 * Sets how long to wait for the lock.
	 *
	 * @param int $wait Seconds.
	 */
	public function __construct( private int $wait = self::WAIT ) {}

	/**
	 * Runs the work under the lock. The table prefix makes the name unique per site on a shared database.
	 *
	 * @param string   $name Lock name.
	 * @param callable $work Work.
	 * @return mixed
	 *
	 * @throws ConflictException When another request holds the lock longer than the wait.
	 */
	public function run( string $name, callable $work ): mixed {
		global $wpdb;
		$lock = substr( $wpdb->prefix . $name, 0, 64 );
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, $this->wait ) );
		if ( '0' === (string) $got ) {
			ConflictException::slot_taken();
		}
		// MySQL answers 1 (locked) or 0 (busy); anything else, such as NULL or the '1=1' of the SQLite
		// integration, is no lock at all.
		if ( '1' !== (string) $got ) {
			return $this->with_option( 'kwazi_lock_' . md5( $lock ), $work );
		}
		try {
			return $work();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * The same lock as an option: add_option() only succeeds for one request (unique option name). The
	 * value is "time:token", so a request only ever removes its own lock, or a stale one it read, in one
	 * conditional DELETE.
	 *
	 * @param string   $option Option name.
	 * @param callable $work   Work.
	 * @return mixed
	 *
	 * @throws ConflictException When another request holds the lock longer than the wait.
	 */
	private function with_option( string $option, callable $work ): mixed {
		$mine  = time() . ':' . bin2hex( random_bytes( 8 ) );
		$until = microtime( true ) + $this->wait;
		while ( ! add_option( $option, $mine, '', false ) ) {
			$held = $this->held( $option );
			if ( null !== $held && (int) strtok( $held, ':' ) < time() - self::STALE ) {
				// Only that stale value goes: if another request took over meanwhile, nothing is removed.
				$this->remove( $option, $held );
				continue;
			}
			if ( microtime( true ) >= $until ) {
				ConflictException::slot_taken();
			}
			usleep( 100000 );
		}
		try {
			return $work();
		} finally {
			$this->remove( $option, $mine );
		}
	}

	/**
	 * The value of the lock option as the database has it now (no cache).
	 *
	 * @param string $option Option name.
	 */
	private function held( string $option ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
	}

	/**
	 * Removes the lock option only while it still has this value.
	 *
	 * @param string $option Option name.
	 * @param string $value  Expected value.
	 */
	private function remove( string $option, string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $option, $value ) );
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
