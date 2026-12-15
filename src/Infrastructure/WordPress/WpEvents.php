<?php
/**
 * Domain events as WordPress actions: kwazi_contact_created, kwazi_contact_updated...
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Shared\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the Events port.
 */
final class WpEvents implements Events {

	/**
	 * Fires kwazi_{name} with the payload as arguments.
	 *
	 * @param string  $name    Event name without prefix.
	 * @param mixed[] $payload Arguments.
	 */
	public function dispatch( string $name, array $payload ): void {
		do_action( 'kwazi_' . $name, ...$payload ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Event names are snake_case constants.

		/**
		 * Every domain event in one place, for the audit log.
		 *
		 * @param string  $name    Event name without prefix.
		 * @param mixed[] $payload Its arguments.
		 */
		do_action( 'kwazi_domain_event', $name, $payload );
	}
}
