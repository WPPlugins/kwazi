<?php
/**
 * An app that plugs into Kwazi: built in (Forms, Booking) or a separate plugin.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\App;

use InvalidArgumentException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object describing one app.
 */
final class AppDefinition {

	/**
	 * Creates an app definition.
	 *
	 * @param string $id          Stable slug, e.g. "booking". Used in options, ability namespaces and REST routes.
	 * @param string $name        Display name.
	 * @param bool   $always_on   True for the core app (Contacts), which cannot be switched off.
	 * @param string $description One line about what the app does, for the Apps screen.
	 *
	 * @throws InvalidArgumentException When the id is not a lowercase slug.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly bool $always_on = false,
		public readonly string $description = ''
	) {
		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{1,39}$/', $id ) ) {
			throw new InvalidArgumentException( 'App id must be a lowercase slug.' );
		}
	}
}
