<?php
/**
 * An invitation to the team that waits until it is accepted (docs/specs/team-rollen.md). Only the
 * hash of its single-use key is kept.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pending invitation.
 */
final class Invitation {

	/**
	 * Days an invitation stays valid.
	 */
	public const DAYS = 7;

	/**
	 * Builds an invitation.
	 *
	 * @param string $id         Public id.
	 * @param string $name       Name of the person.
	 * @param string $email      Address it was sent to.
	 * @param string $role       site_admin, kwazi_admin or staff.
	 * @param int    $invited_by User id of who invited.
	 * @param string $key_hash   SHA-256 of the single-use key.
	 * @param int    $expires_at Unix time.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $email,
		public readonly string $role,
		public readonly int $invited_by,
		public readonly string $key_hash,
		public readonly int $expires_at
	) {
	}
}
