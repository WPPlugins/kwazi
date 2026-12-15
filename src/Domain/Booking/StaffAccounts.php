<?php
/**
 * Port: user accounts for the team (V7). WordPress decides who may create or promote users.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff accounts.
 */
interface StaffAccounts {

	/**
	 * The user with this email address, or null.
	 *
	 * @param string $email Email address.
	 */
	public function by_email( string $email ): ?int;

	/**
	 * Creates a user with the role Kwazi staff and no password known to anyone, marked as invited
	 * until the first login. The mail to choose a password goes with invite_account().
	 *
	 * @param string   $name       Display name.
	 * @param string   $email      Email address.
	 * @param int|null $invited_by User who invites, or null (an API key).
	 * @return int User id.
	 */
	public function create( string $name, string $email, ?int $invited_by = null ): int;

	/**
	 * Mails a new account the link to choose a password; an earlier link stops working.
	 *
	 * @param int      $user_id    Invited user.
	 * @param int|null $invited_by User who invites, or null.
	 * @return bool Whether the mail left.
	 */
	public function invite_account( int $user_id, ?int $invited_by ): bool;

	/**
	 * Adds the role Kwazi staff to an existing user (other roles stay).
	 *
	 * @param int $user_id User id.
	 */
	public function add_staff_role( int $user_id ): void;

	/**
	 * Whether the user may create users.
	 *
	 * @param int $actor_id User id of the actor.
	 */
	public function may_create( int $actor_id ): bool;

	/**
	 * Whether the user may change the roles of another user.
	 *
	 * @param int $actor_id User id of the actor.
	 * @param int $user_id  User to change.
	 */
	public function may_promote( int $actor_id, int $user_id ): bool;

	/**
	 * Whether the user was invited and has not logged in yet.
	 *
	 * @param int $user_id User id.
	 */
	public function invited( int $user_id ): bool;

	/**
	 * Whether the actor may change this user's name (as on the Users screen).
	 *
	 * @param int $actor_id User id of the actor.
	 * @param int $user_id  User to change.
	 */
	public function may_rename( int $actor_id, int $user_id ): bool;

	/**
	 * Sets the name others see (display name).
	 *
	 * @param int    $user_id User id.
	 * @param string $name    New name, already checked.
	 */
	public function rename( int $user_id, string $name ): void;

	/**
	 * Whether the name others see is still the login name (WordPress' default, e.g. "admin").
	 *
	 * @param int $user_id User id.
	 */
	public function name_is_login( int $user_id ): bool;

	/**
	 * Which of Kwazi's three roles the user has (docs/specs/team-rollen.md): site_admin, kwazi_admin,
	 * staff, or null when not on the team.
	 *
	 * @param int $user_id User id.
	 */
	public function access( int $user_id ): ?string;

	/**
	 * Gives one of the three roles in place of the other two; other platform roles stay.
	 *
	 * @param int    $user_id User id.
	 * @param string $access  site_admin, kwazi_admin or staff.
	 */
	public function set_access( int $user_id, string $access ): void;

	/**
	 * How many website admins the site has.
	 */
	public function site_admins(): int;

	/**
	 * Whether the account may go: the platform lets the actor delete it, and nothing else on the site
	 * (no content, no other role).
	 *
	 * @param int $user_id  User id.
	 * @param int $actor_id Who removes them.
	 */
	public function deletable( int $user_id, int $actor_id ): bool;

	/**
	 * Removes the user from the team: the account is deleted, or only loses its Kwazi role. Either way
	 * the successor gets their contacts, organizations and appointments; services, hours and absences go.
	 *
	 * @param int  $user_id   User to remove.
	 * @param int  $successor Who takes over.
	 * @param bool $delete    Delete the account (else only the Kwazi role goes).
	 */
	public function remove( int $user_id, int $successor, bool $delete ): void;

	/**
	 * Makes an account with a Kwazi role for an accepted invitation; no mail (the person goes
	 * straight to choosing a password).
	 *
	 * @param string $name   Display name.
	 * @param string $email  Email address.
	 * @param string $access site_admin, kwazi_admin or staff.
	 * @return int User id.
	 */
	public function create_accepted( string $name, string $email, string $access ): int;

	/**
	 * Where the user chooses a password (single use, like WordPress' reset link).
	 *
	 * @param int $user_id User id.
	 */
	public function password_url( int $user_id ): string;

	/**
	 * Mails an invitation that waits: the same mail whether the address has an account or not.
	 *
	 * @param string $email      Address.
	 * @param string $name       Name of the person.
	 * @param int    $invited_by Who invited.
	 * @param string $key        Single-use key for the link (never stored).
	 * @return bool Whether the mail left.
	 */
	public function send_invitation( string $email, string $name, int $invited_by, string $key ): bool;
}
