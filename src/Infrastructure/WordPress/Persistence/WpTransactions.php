<?php
/**
 * Transactions port for the domain, on the WordPress database.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Shared\Transactions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs domain writes through Transaction::run().
 */
final class WpTransactions implements Transactions {

	/**
	 * Runs the writes in one transaction.
	 *
	 * @param callable(): void $writes Writes.
	 */
	public function run( callable $writes ): void {
		Transaction::run( $writes );
	}
}
