<?php
/**
 * Storage of pending invitations.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Port.
 */
interface InvitationStore {

	/**
	 * Every pending invitation, newest first.
	 *
	 * @return Invitation[]
	 */
	public function all(): array;

	/**
	 * Keeps an invitation; one per address, so a new one replaces the old.
	 *
	 * @param Invitation $invitation Invitation.
	 */
	public function save( Invitation $invitation ): void;

	/**
	 * Removes an invitation.
	 *
	 * @param string $id Public id.
	 */
	public function delete( string $id ): void;
}
