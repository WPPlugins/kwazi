<?php
/**
 * The client of an appointment as a staff member may see it. V3: the staff member of an appointment
 * sees its client, also a colleague's contact. But an online booking can be made by anyone, the
 * staff member too, with any address: then a staff member who may not see that contact gets what
 * the visitor typed, never the live contact (security pass 2026-10-16).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Submission\SubmissionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client details per appointment.
 */
final class Clients {

	/**
	 * Wires the reader.
	 *
	 * @param ContactRepository    $contacts    Contacts.
	 * @param SubmissionRepository $submissions The booking forms.
	 * @param Permissions          $permissions Who sees which contacts.
	 */
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly SubmissionRepository $submissions,
		private readonly Permissions $permissions
	) {
	}

	/**
	 * Id, name, email and phone of the client of each appointment, by the same keys.
	 *
	 * @param Actor         $actor        Reader.
	 * @param Appointment[] $appointments Appointments.
	 * @return array<int|string, array{id: string|null, name: string, email: string|null, phone: string}|null>
	 */
	public function of( Actor $actor, array $appointments ): array {
		$all      = $this->permissions->sees_all_contacts( $actor );
		$contacts = array();
		foreach ( $this->contacts->by_ids( array_values( array_unique( array_map( static fn( Appointment $a ) => $a->contact_id, $appointments ) ) ) ) as $contact ) {
			$contacts[ (int) $contact->id ] = $contact;
		}
		$clients = array();
		foreach ( $appointments as $key => $appointment ) {
			$contact = $contacts[ $appointment->contact_id ] ?? null;
			if ( null === $contact ) {
				$clients[ $key ] = null;
			} elseif ( $all || null === $appointment->submission_id || ( null !== $actor->user_id && $contact->owner_user_id === $actor->user_id ) ) {
				$clients[ $key ] = array(
					'id'    => $contact->uuid,
					'name'  => $contact->display_name(),
					'email' => $contact->email,
					'phone' => $contact->phone,
				);
			} else {
				$clients[ $key ] = $this->typed( $appointment->submission_id );
			}
		}
		return $clients;
	}

	/**
	 * What the visitor typed in the booking form.
	 *
	 * @param int $submission_id Internal id.
	 * @return array{id: null, name: string, email: string|null, phone: string}
	 */
	private function typed( int $submission_id ): array {
		$data  = $this->submissions->by_id( $submission_id )->data ?? array();
		$text  = static fn( string $key ): string => is_string( $data[ $key ] ?? null ) ? $data[ $key ] : '';
		$email = '' === $text( 'contact.email' ) ? null : $text( 'contact.email' );
		$name  = trim( $text( 'contact.first_name' ) . ' ' . $text( 'contact.last_name' ) );
		return array(
			'id'    => null,
			'name'  => '' !== $name ? $name : ( $email ?? $text( 'contact.phone' ) ),
			'email' => $email,
			'phone' => $text( 'contact.phone' ),
		);
	}
}
