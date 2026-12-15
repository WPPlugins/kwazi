<?php
/**
 * Port: booking mails to the client and to the staff member.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends booking mails.
 */
interface BookingMailer {

	/**
	 * Mails the client. Holds nothing a visitor typed (V4 and the lesson of 2c): service, time, staff
	 * member, place as the business set it, the manage link and the business details.
	 *
	 * @param string               $kind        received, move_requested, confirmed, rescheduled, changed, cancelled, declined or reminder.
	 * @param Appointment          $appointment Appointment.
	 * @param string               $to          Validated address of the client.
	 * @param string|null          $token       Manage token for the link, or null for no link.
	 * @param array<string, mixed> $details     business (name, address, phone, email), staff_name, change_until (Unix), can_change (online changes on).
	 * @return bool Whether the mail system accepted the mail.
	 */
	public function to_client( string $kind, Appointment $appointment, string $to, ?string $token, array $details ): bool;

	/**
	 * Mails a staff member (plain text) about a booking, a move or a cancellation of their appointment.
	 *
	 * @param string               $kind        booked, rescheduled or cancelled.
	 * @param Appointment          $appointment Appointment.
	 * @param int                  $user_id     Staff member to mail.
	 * @param array<string, mixed> $client      id, name, email, phone of the contact.
	 * @param array<string, mixed> $details     business, staff_name.
	 * @return bool Whether the mail system accepted the mail.
	 */
	public function to_staff( string $kind, Appointment $appointment, int $user_id, array $client, array $details ): bool;
}
