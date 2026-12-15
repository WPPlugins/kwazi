<?php
/**
 * Port: the roles of the site, their Kwazi rights and which records each role sees.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Role;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role storage port.
 */
interface RoleStore {

	/**
	 * Every role of the site with its Kwazi capabilities, in the site's order.
	 *
	 * @return array<string, array{name: string, capabilities: string[]}>
	 */
	public function roles(): array;

	/**
	 * Gives a role exactly these Kwazi capabilities; its other rights stay.
	 *
	 * @param string   $role         Role slug.
	 * @param string[] $capabilities Kwazi capabilities.
	 */
	public function set_capabilities( string $role, array $capabilities ): void;

	/**
	 * The stored visibility per role (all or own).
	 *
	 * @return array<string, string>
	 */
	public function visibility(): array;

	/**
	 * Visibility of a role without its own choice: the general setting.
	 */
	public function default_visibility(): string;

	/**
	 * Saves the visibility per role.
	 *
	 * @param array<string, string> $visibility Role slug → all or own.
	 */
	public function save_visibility( array $visibility ): void;

	/**
	 * The role anyone gets by signing up on the site, or null while sign-up is closed.
	 */
	public function open_registration_role(): ?string;

	/**
	 * Roles of a user.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	public function user_roles( int $user_id ): array;
}
