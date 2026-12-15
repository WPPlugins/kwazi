<?php
/**
 * Sends the right booking mail after a change is stored. A mail that fails never undoes the change:
 * the appointment stands and the team sees it in the app.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Shared\Actor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking mails with what they need.
 */
final class BookingNotifier {

	/**
	 * Wires the notifier.
	 *
	 * @param ContactRepository  $contacts  Contacts, for the address of the client.
	 * @param StaffDirectory     $staff     Staff names.
	 * @param BookingMailer      $mailer    Mails.
	 * @param BookingSetup       $setup     Business details.
	 * @param BookingSettings    $settings  Cancel deadline.
	 * @param Clients            $clients   The client as the staff member may see it.
	 * @param ScheduleRepository $schedules Who lets clients reply to them.
	 */
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly StaffDirectory $staff,
		private readonly BookingMailer $mailer,
		private readonly BookingSetup $setup,
		private readonly BookingSettings $settings,
		private readonly Clients $clients,
		private readonly ScheduleRepository $schedules
	) {
	}

	/**
	 * Mails the client, when the contact has an address.
	 *
	 * @param string      $kind        received, move_requested, confirmed, rescheduled, changed, cancelled, declined or reminder.
	 * @param Appointment $appointment Appointment.
	 * @param string|null $token       Manage token for the link, or null.
	 * @return bool Whether the mail went out.
	 */
	public function client( string $kind, Appointment $appointment, ?string $token ): bool {
		$email = (string) ( $this->contacts->by_ids( array( $appointment->contact_id ) )[0]->email ?? '' );
		if ( '' === $email ) {
			return false;
		}
		try {
			return $this->mailer->to_client( $kind, $appointment, $email, $token, $this->details( $appointment ) );
		} catch ( \Throwable $e ) {
			// The appointment is stored; a mail failure must not undo it.
			return false;
		}
	}

	/**
	 * Mails a staff member about their appointment.
	 *
	 * @param string      $kind        booked, rescheduled or cancelled.
	 * @param Appointment $appointment Appointment.
	 * @param int|null    $user_id     Staff member, or null for the one of the appointment.
	 */
	public function staff( string $kind, Appointment $appointment, ?int $user_id = null ): void {
		$user_id = $user_id ?? $appointment->staff_user_id;
		// What this staff member may see of the client (an online booking with any address, #4).
		$client = $this->clients->of( Actor::user( $user_id, 'app' ), array( $appointment ) )[0] ?? array();
		try {
			$this->mailer->to_staff( $kind, $appointment, $user_id, $client, $this->details( $appointment ) );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- The appointment is stored; a mail failure must not undo it.
		}
	}

	/**
	 * Until when a visitor may still cancel or move; 0 when the business turned changes online off.
	 *
	 * @param Appointment $appointment Appointment.
	 */
	public function change_until( Appointment $appointment ): int {
		if ( ! $this->settings->client_changes ) {
			return 0;
		}
		return (int) strtotime( $appointment->starts_at . ' UTC' ) - $this->settings->cancel_notice_hours * 3600;
	}

	/**
	 * Details every mail uses.
	 *
	 * @param Appointment $appointment Appointment.
	 * @return array<string, mixed>
	 */
	private function details( Appointment $appointment ): array {
		return array(
			'business'     => $this->setup->business(),
			// The staff member when they chose so (B62), else the business: Reply-To and organizer.
			'reply_to'     => '' !== $this->schedules->reply_address( $appointment->staff_user_id ) ? $this->schedules->reply_address( $appointment->staff_user_id ) : $this->setup->reply_to(),
			'staff_name'   => $this->staff->names( array( $appointment->staff_user_id ) )[ $appointment->staff_user_id ] ?? '',
			'change_until' => $this->change_until( $appointment ),
			'can_change'   => $this->settings->client_changes,
		);
	}
}
