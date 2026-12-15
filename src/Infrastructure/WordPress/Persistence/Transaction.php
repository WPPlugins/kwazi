<?php
/**
 * Runs several writes as one: all of them, or none.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Transaction control has no WordPress API.

/**
 * Database transaction around a callback.
 */
final class Transaction {

	/**
	 * Runs the callback in a transaction and rolls back on any error.
	 * Inside a transaction someone else owns (autocommit off, as in the test suite), it joins that one:
	 * a nested START TRANSACTION would silently commit it.
	 *
	 * @param callable(): void $callback Writes; throw to roll back.
	 *
	 * @throws \Throwable Whatever the callback throws, after the rollback.
	 */
	public static function run( callable $callback ): void {
		global $wpdb;
		$own = '1' === (string) $wpdb->get_var( 'SELECT @@autocommit' );
		if ( $own ) {
			$wpdb->query( 'START TRANSACTION' );
		}
		try {
			$callback();
		} catch ( \Throwable $e ) {
			if ( $own ) {
				$wpdb->query( 'ROLLBACK' );
			}
			throw $e;
		}
		if ( $own ) {
			$wpdb->query( 'COMMIT' );
		}
	}

	/**
	 * Throws when a query failed, so run() rolls back.
	 *
	 * @param int|bool $result Result of $wpdb->query(), insert(), update() or delete().
	 *
	 * @throws \RuntimeException On false.
	 */
	public static function check( int|bool $result ): void {
		if ( false === $result ) {
			throw new \RuntimeException( 'A database write failed.' );
		}
	}
}
