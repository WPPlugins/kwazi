<?php
/**
 * Booking by visitors, without an account: services and free times (with the notice and horizon of
 * the service), booking through the details form, and cancelling or moving with the secret link from
 * the mail. The details are checked before the lock; the submission and the appointment are stored
 * inside it, so a refused time or invalid details store nothing.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\ConflictException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Domain\Shared\RateLimiter;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Domain\Submission\SubmissionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public booking use cases.
 */
final class PublicBooking {

	/**
	 * Longest period of free times per request.
	 */
	public const MAX_DAYS = 31;

	/**
	 * Moves and cancellations per 10 minutes and client.
	 */
	public const OWN_CHANGES = 10;

	/**
	 * Wires the service.
	 *
	 * @param ServiceRepository     $services      Services.
	 * @param AppointmentRepository $appointments  Appointments.
	 * @param AppointmentService    $booking       Storing, moving and cancelling, shared with the team.
	 * @param Reservations          $reservations  Free times and the lock.
	 * @param SubmissionService     $submissions   The details form.
	 * @param ContactRepository     $contacts      Contacts, for the phone number of the client.
	 * @param BookingSetup          $setup         Default form and business details.
	 * @param BookingNotifier       $notifier      Mails.
	 * @param StaffDirectory        $staff         Staff names.
	 * @param BookingSettings       $settings      Cancel deadline and its text.
	 * @param RateLimiter           $limiter       Limit on a client's moves and cancellations.
	 */
	public function __construct(
		private readonly ServiceRepository $services,
		private readonly AppointmentRepository $appointments,
		private readonly AppointmentService $booking,
		private readonly Reservations $reservations,
		private readonly SubmissionService $submissions,
		private readonly ContactRepository $contacts,
		private readonly BookingSetup $setup,
		private readonly BookingNotifier $notifier,
		private readonly StaffDirectory $staff,
		private readonly BookingSettings $settings,
		private readonly RateLimiter $limiter
	) {
	}

	/**
	 * Services a visitor can book: online, not archived, with at least one staff member.
	 *
	 * @return array<int, array{service: Service, staff: array<int, array{id: int, name: string}>, form_id: int}>
	 */
	public function services(): array {
		$services = $this->services->all( false );
		$names    = $this->staff->names( array_merge( array( 0 ), ...array_map( static fn( Service $service ) => $service->staff, $services ) ) );
		$out      = array();
		foreach ( $services as $service ) {
			$staff = array_values( array_filter( $service->staff, static fn( int $id ) => isset( $names[ $id ] ) ) );
			if ( ! $service->bookable_online || array() === $staff ) {
				continue;
			}
			$out[] = array(
				'service' => $service,
				'staff'   => array_map(
					static fn( int $id ) => array(
						'id'   => $id,
						'name' => $names[ $id ],
					),
					$staff
				),
				'form_id' => $service->form_id ?? $this->setup->booking_form_id(),
			);
		}
		return $out;
	}

	/**
	 * Free times of a service for a visitor.
	 *
	 * @param string   $uuid  Service id.
	 * @param int|null $staff One staff member, or null for anyone.
	 * @param string   $from  First day, Y-m-d (local).
	 * @param string   $to    Last day, Y-m-d (local), at most MAX_DAYS later.
	 * @return array<int, array{start: int, staff: int[]}>
	 *
	 * @throws NotFoundException   Not bookable online, or not a staff member of the service.
	 * @throws ValidationException Invalid or too long period.
	 */
	public function slots( string $uuid, ?int $staff, string $from, string $to ): array {
		$service = $this->online( $uuid );
		// Nobody does the service yet: no free times. Only a staff member asked for is unknown.
		$ids = null === $staff ? $this->team_of( $service, null ) : $this->staff_for( $service, $staff );
		return $this->reservations->slots( $service, $ids, $from, $to, true, self::MAX_DAYS );
	}

	/**
	 * Free times to move the appointment of a link to: its service and staff member, with its own
	 * time counted as free (so half an hour later works), as reschedule() allows.
	 *
	 * @param string $token Token from the link.
	 * @param string $from  First day, Y-m-d (local).
	 * @param string $to    Last day, Y-m-d (local), at most MAX_DAYS later.
	 * @return array<int, array{start: int, staff: int[]}>
	 *
	 * @throws NotFoundException   Unknown token, or the service can no longer be booked online.
	 * @throws ValidationException Too late, no longer active, or an invalid period.
	 */
	public function move_slots( string $token, string $from, string $to ): array {
		return $this->free_for( $this->by_token( $token ), $from, $to );
	}

	/**
	 * Books for a visitor. Spam gets the same answer as a booking, without an appointment.
	 *
	 * @param array<string, mixed> $input   service, staff (or null), starts_at (ISO 8601), location (address,
	 *                                      for a service at the client), fields, consents, honeypot, token.
	 * @param array<string, mixed> $context ip_hash, page_url, now.
	 * @return array{status: string, appointment: Appointment|null, service: Service, start: int}
	 *
	 * @throws NotFoundException    Service, staff member or form not available.
	 * @throws RateLimitedException Too many submissions from this IP.
	 * @throws ValidationException  No service (service: required), invalid details or time (errors by field, also of the form), or
	 *                              booking: not_online (e.g. the maximum of upcoming online bookings).
	 * @throws ConflictException    The time is no longer free (with the nearest free times).
	 */
	public function book( array $input, array $context ): array {
		if ( ! is_string( $input['service'] ?? null ) || '' === $input['service'] ) {
			// A field error, not "service not found": the visitor (or the client) forgot it.
			ValidationException::raise( array( 'service' => 'required' ) );
		}
		$service = $this->online( $input['service'] );
		$staff   = $this->staff_for( $service, self::user_id( $input['staff'] ?? null ) );
		$form_id = $service->form_id ?? $this->setup->booking_form_id();
		if ( null !== $this->setup->form_error( $form_id ) ) {
			NotFoundException::raise( 'form' );
		}

		$errors = array();
		$start  = AppointmentService::parse_time( $input['starts_at'] ?? null );
		if ( null === $start ) {
			$errors['starts_at'] = 'invalid_date';
		}
		$location = '';
		if ( 'client' === $service->location_type ) {
			try {
				$location = Input::line( $input['location'] ?? '', 255 );
			} catch ( \InvalidArgumentException $e ) {
				$errors['location'] = $e->getMessage();
			}
			if ( '' === $location && ! isset( $errors['location'] ) ) {
				$errors['location'] = 'required';
			}
		}
		$submission = null;
		try {
			$submission = $this->submissions->accept(
				$form_id,
				array_intersect_key( $input, array_flip( array( 'fields', 'consents', 'honeypot', 'token' ) ) ),
				$context
			);
		} catch ( ValidationException $e ) {
			$errors += $e->details;
		}
		// The team calls a phone appointment at the number typed here (B13, Boyd 2026-10-29).
		if ( null !== $submission && 'phone' === $service->location_type && '' === trim( (string) ( $submission->data['contact.phone'] ?? '' ) ) ) {
			$errors['contact.phone'] = 'required';
		}
		if ( $errors || null === $submission || null === $start ) {
			ValidationException::raise( $errors );
		}

		$status = 'review' === $service->confirmation ? 'pending' : 'confirmed';
		if ( 'spam' === $submission->status ) {
			$this->submissions->record( $submission );
			return array(
				'status'      => $status,
				'appointment' => null,
				'service'     => $service,
				'start'       => $start,
			);
		}

		[ $token, $hash ] = ManageToken::issue();
		$actor            = Actor::system( 'booking', mb_substr( $service->name, 0, 100 ) );
		$appointment      = $this->reservations->reserve(
			$service,
			$staff,
			$start,
			true,
			false,
			null,
			function ( int $user_id, int $start, int $end ) use ( $submission, $service, &$status, $location, $actor, $hash ) {
				// Only now, with the time still free: the limit per address (so a time that is never free
				// says nothing about an address, security pass 2026-10-16), the submission, the contact,
				// then the appointment.
				$this->assert_room( (string) ( $submission->data['contact.email'] ?? '' ) );
				// An online appointment is only confirmed with a link (Boyd, 2026-10-29): without one of the
				// team member it is a request, which the team confirms with a link.
				if ( 'online' === $service->location_type && '' === $this->booking->meeting_link( $user_id ) ) {
					$status = 'pending';
				}
				$this->submissions->record( $submission, false );
				$contact = null === $submission->contact_id ? null : ( $this->contacts->by_ids( array( $submission->contact_id ) )[0] ?? null );
				if ( null === $contact ) {
					// The submission is kept as failed for the team; there is nobody to book for.
					ValidationException::raise( array( 'contact' => 'failed' ) );
				}
				return $this->booking->insert(
					$user_id,
					$service,
					$start,
					$end,
					array(
						'status'        => $status,
						'notes'         => '',
						'location_type' => null,
						'location'      => $location,
						'meeting_url'   => '',
						'submission_id' => $submission->id,
					),
					(int) $contact->id,
					// A phone appointment is at the number the visitor typed, never a stored one they may not know.
					is_string( $submission->data['contact.phone'] ?? null ) ? $submission->data['contact.phone'] : '',
					$actor,
					$hash
				);
			}
		);
		$this->booking->booked( $appointment, $actor );
		$this->notifier->client( 'pending' === $status ? 'received' : 'confirmed', $appointment, $token );
		$this->notifier->staff( 'booked', $appointment );
		return array(
			'status'      => $status,
			'appointment' => $appointment,
			'service'     => $service,
			'start'       => $start,
		);
	}

	/**
	 * What the manage link shows. The link works until the appointment is over.
	 *
	 * @param string $token Token from the link.
	 * @return array{appointment: Appointment, staff_name: string, can_change: bool, can_move: bool, change_until: int, late_text: string, business: array<string, string>}
	 *
	 * @throws NotFoundException Unknown token or an appointment that is over.
	 */
	public function manage( string $token ): array {
		return $this->view( $this->by_token( $token ) );
	}

	/**
	 * Cancels with the link, until the deadline.
	 *
	 * @param string $token Token from the link.
	 * @return array<string, mixed> As manage().
	 *
	 * @throws NotFoundException   Unknown token.
	 * @throws ValidationException Too late (starts_at: too_late) or no longer active (status: not_active).
	 */
	public function cancel( string $token ): array {
		return $this->cancel_appointment( $this->by_token( $token ) );
	}

	/**
	 * Moves with the link to another free time of the same staff member, until the deadline. For a
	 * service that is reviewed first, the moved appointment is a request again.
	 *
	 * @param string $token     Token from the link.
	 * @param mixed  $starts_at New start, ISO 8601.
	 * @return array<string, mixed> As manage().
	 *
	 * @throws NotFoundException   Unknown token, or the service can no longer be booked online.
	 * @throws ValidationException Too late, no longer active, or an invalid time.
	 * @throws ConflictException   The time is not free.
	 */
	public function reschedule( string $token, mixed $starts_at ): array {
		// The visitor used this link, so the mail keeps it.
		return $this->move_appointment( $this->by_token( $token ), $starts_at, $token );
	}

	/**
	 * Every appointment of a contact, as the manage link shows one: upcoming first (soonest on
	 * top), then the ones that are over (newest on top). For the client dashboard (klantportaal K5).
	 *
	 * @param int $contact_id Contact of the logged-in client.
	 * @return array<int, array<string, mixed>> As manage().
	 */
	public function own( int $contact_id ): array {
		$now      = time();
		$upcoming = array();
		$past     = array();
		foreach ( $this->appointments->for_contact( $contact_id ) as $appointment ) {
			if ( (int) strtotime( $appointment->ends_at . ' UTC' ) >= $now ) {
				$upcoming[] = $appointment;
			} else {
				$past[] = $appointment;
			}
		}
		usort( $upcoming, static fn( Appointment $a, Appointment $b ) => strcmp( $a->starts_at, $b->starts_at ) );
		usort( $past, static fn( Appointment $a, Appointment $b ) => strcmp( $b->starts_at, $a->starts_at ) );
		return array_map( fn( Appointment $appointment ) => $this->view( $appointment ), array_merge( $upcoming, $past ) );
	}

	/**
	 * Free times to move an own appointment to, as move_slots().
	 *
	 * @param int    $contact_id Contact of the logged-in client.
	 * @param string $uuid       Appointment.
	 * @param string $from       First day, Y-m-d (local).
	 * @param string $to         Last day, Y-m-d (local), at most MAX_DAYS later.
	 * @return array<int, array{start: int, staff: int[]}>
	 *
	 * @throws NotFoundException   Not an appointment of this contact, over, or the service is no longer online.
	 * @throws ValidationException Too late, no longer active, or an invalid period.
	 */
	public function move_slots_own( int $contact_id, string $uuid, string $from, string $to ): array {
		return $this->free_for( $this->by_owner( $contact_id, $uuid ), $from, $to );
	}

	/**
	 * Cancels an own appointment with the rules of the link.
	 *
	 * @param int    $contact_id Contact of the logged-in client.
	 * @param string $uuid       Appointment.
	 * @return array<string, mixed> As manage().
	 *
	 * @throws NotFoundException   Not an appointment of this contact, or over.
	 * @throws ValidationException Too late or no longer active.
	 */
	public function cancel_own( int $contact_id, string $uuid ): array {
		$this->limit_own( $contact_id );
		return $this->cancel_appointment( $this->by_owner( $contact_id, $uuid ) );
	}

	/**
	 * Moves an own appointment with the rules of the link. The mail has no manage link: the client
	 * manages it in the dashboard.
	 *
	 * @param int    $contact_id Contact of the logged-in client.
	 * @param string $uuid       Appointment.
	 * @param mixed  $starts_at  New start, ISO 8601.
	 * @return array<string, mixed> As manage().
	 *
	 * @throws NotFoundException   Not an appointment of this contact, over, or the service is no longer online.
	 * @throws ValidationException Too late, no longer active, or an invalid time.
	 * @throws ConflictException   The time is not free.
	 */
	public function reschedule_own( int $contact_id, string $uuid, mixed $starts_at ): array {
		$this->limit_own( $contact_id );
		return $this->move_appointment( $this->by_owner( $contact_id, $uuid ), $starts_at, null );
	}

	/**
	 * Moves and cancellations of a client: each mails both sides, so at most OWN_CHANGES per 10
	 * minutes per contact, for the routes and the abilities alike (security review 2026-10-29).
	 *
	 * @param int $contact_id Contact of the logged-in client.
	 *
	 * @throws RateLimitedException Over the limit.
	 */
	private function limit_own( int $contact_id ): void {
		if ( ! $this->limiter->allow( 'own_change|' . $contact_id, self::OWN_CHANGES, 600 ) ) {
			RateLimitedException::raise();
		}
	}

	/**
	 * Free times of the same staff member for a client's own appointment.
	 *
	 * @param Appointment $appointment Appointment.
	 * @param string      $from        First day.
	 * @param string      $to          Last day.
	 * @return array<int, array{start: int, staff: int[]}>
	 */
	private function free_for( Appointment $appointment, string $from, string $to ): array {
		$this->require_change( $appointment );
		$service = $this->online( $appointment->service_uuid );
		return $this->reservations->slots( $service, $this->staff_for( $service, $appointment->staff_user_id ), $from, $to, true, self::MAX_DAYS, (int) $appointment->id );
	}

	/**
	 * Cancels for the client and mails both sides.
	 *
	 * @param Appointment $appointment Appointment.
	 * @return array<string, mixed> As manage().
	 */
	private function cancel_appointment( Appointment $appointment ): array {
		$this->require_change( $appointment );
		$this->booking->mark_cancelled( $appointment, null, Actor::system( 'booking', 'client' ) );
		$this->notifier->client( 'cancelled', $appointment, null );
		$this->notifier->staff( 'cancelled', $appointment );
		return $this->view( $appointment );
	}

	/**
	 * Moves for the client to another free time of the same staff member and mails both sides.
	 *
	 * @param Appointment $appointment Appointment.
	 * @param mixed       $starts_at   New start, ISO 8601.
	 * @param string|null $token       Manage link to keep in the client mail, or null for none.
	 * @return array<string, mixed> As manage().
	 */
	private function move_appointment( Appointment $appointment, mixed $starts_at, ?string $token ): array {
		$this->require_change( $appointment );
		$start = AppointmentService::parse_time( $starts_at );
		if ( null === $start ) {
			ValidationException::raise( array( 'starts_at' => 'invalid_date' ) );
		}
		if ( (int) strtotime( $appointment->starts_at . ' UTC' ) === $start ) {
			// Nothing to move.
			return $this->view( $appointment );
		}
		$service = $this->online( $appointment->service_uuid );
		// Only while the staff member still offers this service (the manage page hides moving otherwise).
		$staff  = $this->staff_for( $service, $appointment->staff_user_id );
		$status = 'review' === $service->confirmation ? 'pending' : $appointment->status;
		$was    = $appointment->status;
		$moved  = $this->booking->move( $appointment, $service, $staff, $start, true, false, $status, Actor::system( 'booking', 'client' ) );
		$kind   = 'pending' === $moved->status ? 'received' : 'rescheduled';
		// A confirmed appointment that becomes a request again takes its event out of the calendar (B61).
		$this->notifier->client( 'received' === $kind && 'confirmed' === $was ? 'move_requested' : $kind, $moved, $token );
		$this->notifier->staff( 'rescheduled', $moved );
		return $this->view( $moved );
	}

	/**
	 * A contact books at most max_open_bookings upcoming appointments online (decision 2026-10-15),
	 * so one address cannot fill the calendar. The team can always book more in the app.
	 *
	 * @param string $email Address from the details step.
	 *
	 * @throws ValidationException Code booking: not_online.
	 */
	private function assert_room( string $email ): void {
		$max     = $this->settings->max_open_bookings;
		$contact = 0 === $max || '' === $email ? null : $this->contacts->by_email( $email );
		if ( null === $contact ) {
			return;
		}
		$open = $this->appointments->find(
			array(
				'contact_id' => (int) $contact->id,
				'from'       => time() + 1,
				'status'     => Appointment::BUSY,
			)
		);
		if ( count( $open ) >= $max ) {
			// A general reason: the address is not verified, so the answer must not tell who has how many appointments.
			ValidationException::raise( array( 'booking' => 'not_online' ) );
		}
	}

	/**
	 * The appointment of a token, while it is not over.
	 *
	 * @param string $token Token.
	 *
	 * @throws NotFoundException Unknown or over.
	 */
	private function by_token( string $token ): Appointment {
		$appointment = '' === $token || strlen( $token ) > 100 ? null : $this->appointments->by_token_hash( ManageToken::hash( $token ) );
		if ( null === $appointment || (int) strtotime( $appointment->ends_at . ' UTC' ) < time() ) {
			NotFoundException::raise( 'appointment' );
		}
		return $appointment;
	}

	/**
	 * An appointment of this contact, while it is not over. Another contact's appointment is as
	 * unknown as a made-up id.
	 *
	 * @param int    $contact_id Contact.
	 * @param string $uuid       Appointment.
	 *
	 * @throws NotFoundException Unknown, of another contact, or over.
	 */
	private function by_owner( int $contact_id, string $uuid ): Appointment {
		$appointment = '' === $uuid || $contact_id <= 0 ? null : $this->appointments->by_uuid( $uuid );
		if ( null === $appointment || $appointment->contact_id !== $contact_id || (int) strtotime( $appointment->ends_at . ' UTC' ) < time() ) {
			NotFoundException::raise( 'appointment' );
		}
		return $appointment;
	}

	/**
	 * The appointment can still be changed by the visitor.
	 *
	 * @param Appointment $appointment Appointment.
	 *
	 * @throws ValidationException No longer active or too late.
	 */
	private function require_change( Appointment $appointment ): void {
		if ( ! in_array( $appointment->status, Appointment::BUSY, true ) ) {
			ValidationException::raise( array( 'status' => 'not_active' ) );
		}
		if ( time() >= $this->notifier->change_until( $appointment ) ) {
			ValidationException::raise( array( 'starts_at' => 'too_late' ) );
		}
	}

	/**
	 * What the manage page needs.
	 *
	 * @param Appointment $appointment Appointment.
	 * @return array{appointment: Appointment, staff_name: string, can_change: bool, can_move: bool, change_until: int, late_text: string, business: array<string, string>}
	 */
	private function view( Appointment $appointment ): array {
		$until  = $this->notifier->change_until( $appointment );
		$change = in_array( $appointment->status, Appointment::BUSY, true ) && time() < $until;
		return array(
			'appointment'  => $appointment,
			'staff_name'   => $this->staff->names( array( $appointment->staff_user_id ) )[ $appointment->staff_user_id ] ?? '',
			'can_change'   => $change,
			// Moving also needs the service online and the staff member still doing it (B17); cancelling doesn't.
			'can_move'     => $change && $this->movable( $appointment ),
			'change_until' => $until,
			'late_text'    => $this->settings->late_cancel_text,
			'business'     => $this->setup->business(),
		);
	}

	/**
	 * Whether there is still somewhere to move to: the service is online and its staff member does it.
	 *
	 * @param Appointment $appointment Appointment.
	 */
	private function movable( Appointment $appointment ): bool {
		try {
			$this->staff_for( $this->online( $appointment->service_uuid ), $appointment->staff_user_id );
			return true;
		} catch ( NotFoundException ) {
			return false;
		}
	}

	/**
	 * A service a visitor may book.
	 *
	 * @param string $uuid Service id.
	 *
	 * @throws NotFoundException Unknown, archived or not bookable online.
	 */
	private function online( string $uuid ): Service {
		$service = '' === $uuid ? null : $this->services->by_uuid( $uuid );
		if ( null === $service || null !== $service->archived_at || ! $service->bookable_online ) {
			NotFoundException::raise( 'service' );
		}
		return $service;
	}

	/**
	 * Staff members of the service who are still on the team; one of them when asked.
	 *
	 * @param Service  $service Service.
	 * @param int|null $user_id One staff member, or null.
	 * @return int[]
	 *
	 * @throws NotFoundException Not a staff member of the service.
	 */
	private function staff_for( Service $service, ?int $user_id ): array {
		$staff = $this->team_of( $service, $user_id );
		if ( array() === $staff ) {
			NotFoundException::raise( 'staff' );
		}
		return $staff;
	}

	/**
	 * Staff members of the service who are still on the team (one of them when asked), maybe none.
	 *
	 * @param Service  $service Service.
	 * @param int|null $user_id One staff member, or null.
	 * @return int[]
	 */
	private function team_of( Service $service, ?int $user_id ): array {
		$names = $this->staff->names( array_merge( array( 0 ), $service->staff ) );
		return array_values( array_filter( $service->staff, static fn( int $id ) => isset( $names[ $id ] ) && ( null === $user_id || $id === $user_id ) ) );
	}

	/**
	 * A user id from input, or null.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws NotFoundException Not a user id.
	 */
	private static function user_id( mixed $value ): ?int {
		if ( null === $value || '' === $value ) {
			return null;
		}
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return (int) $value;
		}
		NotFoundException::raise( 'staff' );
	}
}
