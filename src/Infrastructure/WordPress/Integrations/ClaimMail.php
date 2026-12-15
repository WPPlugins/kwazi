<?php
/**
 * B75: when a team member takes over a colleague's contact, the colleague gets a mail.
 * Until the notifications of 1.1 exist.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Infrastructure\WordPress\MailLayout;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Infrastructure\WordPress\Team;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mails the previous owner of a contact that was taken over.
 */
final class ClaimMail {

	/**
	 * Hooks into Kwazi.
	 */
	public static function register(): void {
		add_action( 'kwazi_contact_claimed', array( self::class, 'send' ), 10, 3 );
	}

	/**
	 * The mail: who took over which contact, and a link to it. Nothing else about the contact.
	 *
	 * @param Contact $contact  Contact.
	 * @param int     $previous Previous owner.
	 * @param Actor   $actor    Who took it over.
	 */
	public static function send( Contact $contact, int $previous, Actor $actor ): void {
		$user = get_userdata( $previous );
		if ( false === $user || '' === $user->user_email ) {
			return;
		}
		$names = ( new Team() )->names( array( $previous, (int) $actor->user_id ) );
		$by    = $names[ (int) $actor->user_id ] ?? __( 'A colleague', 'kwazi' );
		MailLayout::send(
			$user->user_email,
			/* translators: 1: colleague, 2: contact */
			sprintf( __( '%1$s took over %2$s', 'kwazi' ), $by, $contact->display_name() ),
			array(
				/* translators: %s: first name */
				sprintf( __( 'Hello %s,', 'kwazi' ), $names[ $previous ] ?? $user->display_name ),
				/* translators: 1: colleague, 2: contact */
				sprintf( __( '%1$s is now the owner of %2$s, a contact that was yours.', 'kwazi' ), $by, $contact->display_name() ),
				array(
					'button' => __( 'Open the contact in Kwazi', 'kwazi' ),
					'url'    => Portal::link( 'contacts/' . $contact->uuid ),
				),
			)
		);
	}
}
