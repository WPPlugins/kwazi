<?php
/**
 * Port: a lock per staff member, so two requests never book the same time.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs work while holding a named lock.
 */
interface BookingLock {

	/**
	 * Runs the work under the lock and releases it afterwards.
	 *
	 * @param string   $name Lock name.
	 * @param callable $work Work.
	 * @return mixed What the work returns.
	 *
	 * @throws \Kwazi\Domain\Shared\ConflictException When the lock is not free within a few seconds.
	 */
	public function run( string $name, callable $work ): mixed;
}
