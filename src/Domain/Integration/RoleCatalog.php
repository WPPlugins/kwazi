<?php
/**
 * The roles that have Kwazi capabilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role catalog port.
 */
interface RoleCatalog {

	/**
	 * Roles with at least one Kwazi capability: slug → name.
	 *
	 * @return array<string, string>
	 */
	public function kwazi_roles(): array;
}
