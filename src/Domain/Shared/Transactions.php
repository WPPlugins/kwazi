<?php
/**
 * Port: several writes as one, all of them or none.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs writes in one database transaction.
 */
interface Transactions {

	/**
	 * Runs the writes; any exception rolls them all back and is thrown again.
	 * Keep side effects (events, mails) outside: they cannot be rolled back.
	 *
	 * @param callable(): void $writes Writes.
	 */
	public function run( callable $writes ): void;
}
