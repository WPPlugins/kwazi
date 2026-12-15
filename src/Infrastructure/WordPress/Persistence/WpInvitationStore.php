<?php
/**
 * Pending invitations in the option kwazi_invitations (not autoloaded: read on the Team tab and the
 * accept page only). Expired ones are dropped on every read.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\Invitation;
use Kwazi\Domain\Booking\InvitationStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the InvitationStore port.
 */
final class WpInvitationStore implements InvitationStore {

	public const OPTION = 'kwazi_invitations';

	/**
	 * Every pending, unexpired invitation, newest first.
	 *
	 * @return Invitation[]
	 */
	public function all(): array {
		$out = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['expires_at'] ?? 0 ) < time() ) {
				continue;
			}
			$out[] = new Invitation( (string) $row['id'], (string) $row['name'], (string) $row['email'], (string) $row['role'], (int) $row['invited_by'], (string) $row['key_hash'], (int) $row['expires_at'] );
		}
		usort( $out, static fn( Invitation $a, Invitation $b ) => $b->expires_at <=> $a->expires_at );
		return $out;
	}

	/**
	 * Keeps an invitation, replacing one for the same address.
	 *
	 * @param Invitation $invitation Invitation.
	 */
	public function save( Invitation $invitation ): void {
		$keep   = array_filter( $this->all(), static fn( Invitation $i ) => strtolower( $i->email ) !== strtolower( $invitation->email ) );
		$keep[] = $invitation;
		$this->write( $keep );
	}

	/**
	 * Removes an invitation.
	 *
	 * @param string $id Public id.
	 */
	public function delete( string $id ): void {
		$this->write( array_filter( $this->all(), static fn( Invitation $i ) => $i->id !== $id ) );
	}

	/**
	 * Writes the list.
	 *
	 * @param Invitation[] $invitations Invitations.
	 */
	private function write( array $invitations ): void {
		update_option( self::OPTION, array_values( array_map( static fn( Invitation $i ) => get_object_vars( $i ), $invitations ) ), false );
	}
}
