<?php
/**
 * Booking mails in the Kwazi layout (MailLayout): to the client with a calendar file, to the
 * staff member with a link to the contact. Fixed, translatable texts (V4); editable texts come
 * with Settings → Emails later.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\BookingMailer;
use Kwazi\Domain\Booking\Ics;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use PHPMailer\PHPMailer\PHPMailer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the BookingMailer port.
 */
final class WpBookingMailer implements BookingMailer {

	/**
	 * Mails the client. Nothing a visitor typed goes in (not the name, not the address they gave):
	 * a public form decides the recipient, so the mail must never carry text of their choosing.
	 *
	 * @param string               $kind        received, move_requested, confirmed, rescheduled, changed, cancelled, declined or reminder.
	 * @param Appointment          $appointment Appointment.
	 * @param string               $to          Validated address of the client.
	 * @param string|null          $token       Manage token for the link, or null.
	 * @param array<string, mixed> $details     business, staff_name, change_until, can_change.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function to_client( string $kind, Appointment $appointment, string $to, ?string $token, array $details ): bool {
		$business = (array) $details['business'];
		$name     = (string) $business['name'];
		$service  = $appointment->service_name;
		$when     = $this->when( $appointment );
		$link     = null === $token ? '' : BookingPages::url( $token );

		$subject = match ( $kind ) {
			/* translators: 1: service, 2: date and time */
			'received', 'move_requested' => __( 'Request received: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'rescheduled' => __( 'Moved: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'cancelled' => __( 'Cancelled: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'declined' => __( 'Not available: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'reminder' => __( 'Reminder: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'changed' => __( 'New location: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			default => __( 'Confirmed: %1$s, %2$s', 'kwazi' ),
		};
		$intro = match ( $kind ) {
			/* translators: %s: business name */
			'received' => __( 'We received your request for an appointment with %s. You will get an email as soon as it is confirmed.', 'kwazi' ),
			/* translators: %s: business name */
			'move_requested' => __( 'We received your request to move your appointment with %s. The earlier time no longer holds; you will get an email as soon as the new time is confirmed.', 'kwazi' ),
			/* translators: %s: business name */
			'rescheduled' => __( 'Your appointment with %s was moved. This is the new time:', 'kwazi' ),
			/* translators: %s: business name */
			'cancelled' => __( 'Your appointment with %s was cancelled.', 'kwazi' ),
			/* translators: %s: business name */
			'declined' => __( 'Unfortunately %s can’t take your request for this time. Please choose another time on our website, or contact us.', 'kwazi' ),
			/* translators: %s: business name */
			'reminder' => __( 'A reminder of your appointment with %s:', 'kwazi' ),
			/* translators: %s: business name */
			'changed' => __( 'The location of your appointment with %s changed. These are the new details:', 'kwazi' ),
			/* translators: %s: business name */
			default => __( 'Your appointment with %s is confirmed.', 'kwazi' ),
		};

		/* translators: %s: service name */
		$facts = array( sprintf( __( 'What: %s', 'kwazi' ), $service ) );
		/* translators: %s: date and time */
		$facts[] = sprintf( __( 'When: %s', 'kwazi' ), $when );
		if ( '' !== (string) $details['staff_name'] ) {
			/* translators: %s: staff member */
			$facts[] = sprintf( __( 'With: %s', 'kwazi' ), $details['staff_name'] );
		}
		$place = in_array( $kind, array( 'cancelled', 'declined' ), true ) ? '' : $this->place( $appointment, $business );
		if ( '' !== $place ) {
			/* translators: %s: place */
			$facts[] = sprintf( __( 'Where: %s', 'kwazi' ), $place );
		}
		$blocks = array( __( 'Hello,', 'kwazi' ), sprintf( $intro, $name ), implode( "\n", $facts ) );
		if ( '' !== $link ) {
			$blocks[] = empty( $details['can_change'] )
				? __( 'View your appointment:', 'kwazi' )
				: sprintf(
					/* translators: %s: date and time */
					__( 'Need to cancel or move it? You can until %s:', 'kwazi' ),
					$this->date_time( (int) $details['change_until'] )
				);
			$blocks[] = array(
				'button' => __( 'Open your appointment', 'kwazi' ),
				'url'    => $link,
			);
		}
		$vat    = '' === (string) ( $business['vat'] ?? '' ) ? '' : sprintf( /* translators: %s: VAT number */ __( 'VAT %s', 'kwazi' ), $business['vat'] );
		$footer = array_values( array_filter( array( $name, $business['address'], $business['phone'], $business['email'], $vat ) ) );

		$reply_to = (string) ( $details['reply_to'] ?? $business['email'] );
		$cancel   = in_array( $kind, array( 'cancelled', 'move_requested' ), true );
		$ics      = null;
		// Without an organizer a cancellation cannot reach the calendar: no file that would add a cancelled event (B62).
		if ( ( in_array( $kind, array( 'confirmed', 'rescheduled' ), true ) || ( 'changed' === $kind && 'confirmed' === $appointment->status ) || $cancel ) && ! ( $cancel && '' === $reply_to ) ) {
			$ics = $this->calendar_file( $appointment, $business, $link, $cancel ? 'CANCEL' : 'REQUEST', $to, $reply_to );
		}
		return $this->send( $to, sprintf( $subject, $service, $when ), $blocks, $footer, $ics, $reply_to, true );
	}

	/**
	 * Mails a staff member about their appointment, as plain text.
	 *
	 * @param string               $kind        booked, rescheduled or cancelled.
	 * @param Appointment          $appointment Appointment.
	 * @param int                  $user_id     Staff member to mail.
	 * @param array<string, mixed> $client      id, name, email, phone.
	 * @param array<string, mixed> $details     business, staff_name.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function to_staff( string $kind, Appointment $appointment, int $user_id, array $client, array $details ): bool {
		$user = get_userdata( $user_id );
		if ( false === $user || '' === $user->user_email ) {
			return false;
		}
		$when    = $this->when( $appointment );
		$subject = match ( $kind ) {
			/* translators: 1: service, 2: date and time */
			'rescheduled' => __( 'Appointment moved: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			'cancelled' => __( 'Appointment cancelled: %1$s, %2$s', 'kwazi' ),
			/* translators: 1: service, 2: date and time */
			default => __( 'New appointment: %1$s, %2$s', 'kwazi' ),
		};
		$facts  = array(
			/* translators: %s: service name */
			sprintf( __( 'What: %s', 'kwazi' ), $appointment->service_name ),
			/* translators: %s: date and time */
			sprintf( __( 'When: %s', 'kwazi' ), $when ),
			/* translators: %s: status */
			sprintf( __( 'Status: %s', 'kwazi' ), 'pending' === $appointment->status ? __( 'waiting for your approval', 'kwazi' ) : ( 'cancelled' === $appointment->status ? __( 'cancelled', 'kwazi' ) : __( 'confirmed', 'kwazi' ) ) ),
		);
		$blocks = array(
			match ( $kind ) {
				'rescheduled' => __( 'An appointment was moved.', 'kwazi' ),
				'cancelled' => __( 'An appointment was cancelled.', 'kwazi' ),
				default => __( 'A new appointment was booked.', 'kwazi' ),
			},
			implode( "\n", $facts ),
		);
		$who = array();
		if ( array() !== $client ) {
			/* translators: %s: name of the client */
			$who[] = sprintf( __( 'Client: %s', 'kwazi' ), $client['name'] );
			foreach ( array(
				/* translators: %s: email address */
				'email' => __( 'Email: %s', 'kwazi' ),
				/* translators: %s: phone number */
				'phone' => __( 'Phone: %s', 'kwazi' ),
			) as $key => $label ) {
				if ( '' !== (string) $client[ $key ] ) {
					$who[] = sprintf( $label, $client[ $key ] );
				}
			}
		}
		if ( 'client' === $appointment->location_type && '' !== $appointment->location_snapshot ) {
			/* translators: %s: address */
			$who[] = sprintf( __( 'Address: %s', 'kwazi' ), $appointment->location_snapshot );
		}
		if ( array() !== $who ) {
			$blocks[] = implode( "\n", $who );
		}
		if ( isset( $client['id'] ) ) {
			$blocks[] = array(
				'button' => __( 'Open the contact in Kwazi', 'kwazi' ),
				'url'    => Portal::link( 'contacts/' . (string) $client['id'] ),
			);
		}
		return $this->send( $user->user_email, sprintf( $subject, $appointment->service_name, $when ), $blocks, array(), null, (string) ( $client['email'] ?? '' ) );
	}

	/**
	 * Sends one mail in the Kwazi layout, with the calendar file added just for it.
	 *
	 * @param string                                   $to       Recipient.
	 * @param string                                   $subject  Subject.
	 * @param array<int, string|array<string, string>> $blocks   Body.
	 * @param string[]                                 $footer   Footer lines.
	 * @param string|null                              $ics      Calendar file.
	 * @param string                                   $reply_to Reply-To address, if valid.
	 * @param bool                                     $to_client   To the client.
	 */
	private function send( string $to, string $subject, array $blocks, array $footer, ?string $ics, string $reply_to, bool $to_client = false ): bool {
		$headers = '' !== $reply_to && is_email( $reply_to ) ? array( 'Reply-To: ' . $reply_to ) : array();
		$attach  = null === $ics ? null : static function ( PHPMailer $mailer ) use ( $ics ): void {
			$mailer->addStringAttachment( $ics, 'invite.ics', PHPMailer::ENCODING_BASE64, 'text/calendar; charset=UTF-8; method=' . ( str_contains( $ics, "METHOD:CANCEL\r\n" ) ? 'CANCEL' : 'REQUEST' ) );
		};
		return MailLayout::send( $to, $subject, $blocks, $footer, $headers, $attach, $to_client );
	}

	/**
	 * Calendar file of an appointment: REQUEST or CANCEL for a mail, '' for a file to import (the
	 * manage page). Only places the business chose; the meeting link only once confirmed.
	 *
	 * @param Appointment           $appointment Appointment.
	 * @param array<string, string> $business    Business details.
	 * @param string                $link        Manage link for the description, or ''.
	 * @param string                $method      REQUEST, CANCEL or ''.
	 * @param string                $attendee    Address of the client, or '' (B62).
	 * @param string|null           $organizer   Who organizes it, or null for the business email.
	 */
	public function calendar_file( Appointment $appointment, array $business, string $link = '', string $method = '', string $attendee = '', ?string $organizer = null ): string {
		$cancel = 'CANCEL' === $method;
		return Ics::event(
			array(
				'uid'             => $appointment->uuid . '@' . (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				// One more with every saved change, so calendars replace the earlier version (B14).
				'sequence'        => $appointment->ics_sequence,
				'method'          => $method,
				'start'           => (int) strtotime( $appointment->starts_at . ' UTC' ),
				'end'             => (int) strtotime( $appointment->ends_at . ' UTC' ),
				'stamp'           => time(),
				'summary'         => $appointment->service_name . ' – ' . $business['name'],
				// The meeting link only for a confirmed appointment (place()), also when a request is cancelled or moved.
				'location'        => $this->place( $appointment, $business ),
				'description'     => '' === $link ? '' : __( 'Cancel or move:', 'kwazi' ) . ' ' . $link,
				'url'             => 'online' === $appointment->location_type && 'confirmed' === $appointment->status ? $appointment->meeting_url : '',
				'organizer_name'  => $business['name'],
				// Only the address the business chose to show; never the site's admin address.
				'organizer_email' => $organizer ?? $business['email'],
				'attendee_email'  => $attendee,
			)
		);
	}

	/**
	 * Where, as the business set it: never the address or phone number a visitor typed, and the
	 * meeting link only for a confirmed appointment.
	 *
	 * @param Appointment           $appointment Appointment.
	 * @param array<string, string> $business    Business details.
	 */
	private function place( Appointment $appointment, array $business ): string {
		return match ( $appointment->location_type ) {
			'client' => __( 'at the address you gave', 'kwazi' ),
			'phone' => __( 'by phone: we will call you', 'kwazi' ),
			// The link only once confirmed: a service that is reviewed first must not hand it out to every request.
			'online' => 'confirmed' === $appointment->status && '' !== $appointment->meeting_url ? $appointment->meeting_url : __( 'online: you will get the link once it is confirmed', 'kwazi' ),
			default => '' !== $appointment->location_snapshot ? $appointment->location_snapshot : $business['address'],
		};
	}

	/**
	 * "Monday October 19, 2026, 10:00–10:30 (Europe/Brussels)".
	 *
	 * @param Appointment $appointment Appointment.
	 */
	private function when( Appointment $appointment ): string {
		$time = (string) get_option( 'time_format', 'H:i' );
		return $this->date_time( (int) strtotime( $appointment->starts_at . ' UTC' ) ) . '–' . wp_date( $time, (int) strtotime( $appointment->ends_at . ' UTC' ) ) . ' (' . Frontend\BookingWidget::timezone()['timezone_label'] . ')';
	}

	/**
	 * Day, date and time in the time zone and formats of the site.
	 *
	 * @param int $time Unix time.
	 */
	private function date_time( int $time ): string {
		return (string) wp_date( 'l ' . get_option( 'date_format', 'F j, Y' ) . ', ' . get_option( 'time_format', 'H:i' ), $time );
	}
}
