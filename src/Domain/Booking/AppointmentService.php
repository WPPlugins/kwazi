<?php
/**
 * Free times and appointments. Booking takes a lock per staff member and checks the time again
 * inside it, so two requests never get the same time.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\ConflictException;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appointment use cases.
 */
final class AppointmentService {

	private const BOOK_FIELDS = array( 'contact', 'service', 'staff', 'starts_at', 'notes', 'outside_hours', 'location_type', 'location', 'meeting_url', 'status', 'notify' );

	/**
	 * What the calendar shows: everything but cancelled and declined.
	 */
	public const ON_CALENDAR = array( 'pending', 'confirmed', 'completed', 'no_show' );

	/**
	 * Wires the service.
	 *
	 * @param AppointmentRepository $appointments  Storage.
	 * @param ServiceRepository     $services      Services.
	 * @param ScheduleService       $schedules     Hours, exceptions, meeting links.
	 * @param ContactService        $contacts      Contacts (visibility).
	 * @param ContactRepository     $contact_store Contacts, for the name in an appointment.
	 * @param ActivityLog           $activities    Timeline.
	 * @param Permissions           $permissions   Permission checks.
	 * @param Events                $events        Event bus.
	 * @param Reservations          $reservations  Free times and taking a time under a lock.
	 * @param BookingNotifier       $notifier      Mails to the client and the staff member.
	 * @param BookingSettings       $settings      Reminder settings.
	 * @param Clients               $clients       The client of an appointment as the reader may see it.
	 */
	public function __construct(
		private readonly AppointmentRepository $appointments,
		private readonly ServiceRepository $services,
		private readonly ScheduleService $schedules,
		private readonly ContactService $contacts,
		private readonly ContactRepository $contact_store,
		private readonly ActivityLog $activities,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly Reservations $reservations,
		private readonly BookingNotifier $notifier,
		private readonly BookingSettings $settings,
		private readonly Clients $clients
	) {
	}

	/**
	 * Free start times for the team: from now on, without the notice and horizon that apply to visitors.
	 *
	 * @param Actor       $actor   Actor; needs kwazi_view_contacts.
	 * @param string      $uuid    Service id.
	 * @param int|null    $user_id One staff member, or null for everyone who does the service.
	 * @param string      $from    First day, Y-m-d (local).
	 * @param string      $to      Last day, Y-m-d (local), at most 62 days after the first.
	 * @param string|null $moving  Appointment being moved (its id): its own time counts as free.
	 * @return array<int, array{start: int, staff: int[]}>
	 *
	 * @throws NotFoundException The appointment being moved is unknown or not visible.
	 */
	public function slots( Actor $actor, string $uuid, ?int $user_id, string $from, string $to, ?string $moving = null ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$service = $this->bookable( $uuid );
		// Moving: the appointment's own time is free (only one the actor may see, or its time would leak).
		$except = null === $moving ? null : (int) $this->visible( $actor, $moving )->id;
		// Nobody (visible) does the service yet: no free times. Only a staff member asked for is unknown.
		$staff = null === $user_id ? $this->staff_of( $actor, $service, null ) : $this->candidates( $actor, $service, $user_id );
		return $this->reservations->slots( $service, $staff, $from, $to, false, 62, $except );
	}

	/**
	 * Books an appointment for a contact. Without a staff member ("no preference") the least busy
	 * staff member of that day who is free gets it. Outside working hours only on purpose, and never
	 * over another appointment.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_bookings, must see the contact and the staff member.
	 * @param array<string, mixed> $data  contact, service, staff, starts_at (ISO 8601), notes, outside_hours,
	 *                                    location_type, location, meeting_url, status (confirmed or pending).
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown or hidden contact, service or staff member.
	 * @throws ValidationException Invalid input or a time in the past.
	 * @throws ConflictException   The time is not free (with the nearest free times).
	 */
	public function book( Actor $actor, array $data ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$input            = $this->booking_input( $data );
		$contact          = $this->contacts->get( $actor, $input['contact'] );
		$service          = $this->bookable( $input['service'] );
		if ( 'client' === ( $input['location_type'] ?? $service->location_type ) && '' === $input['location'] ) {
			// Held at the client's address by default, as booking by a visitor and changing the place require.
			ValidationException::raise( array( 'location' => 'required' ) );
		}
		$staff            = $this->candidates( $actor, $service, $input['staff'] );
		[ $token, $hash ] = ManageToken::issue();

		$appointment = $this->reservations->reserve(
			$service,
			$staff,
			$input['starts_at'],
			false,
			$input['outside_hours'],
			null,
			fn( int $user_id, int $start, int $end ) => $this->insert( $user_id, $service, $start, $end, $input, (int) $contact->id, (string) $contact->phone, $actor, $hash )
		);
		$this->booked( $appointment, $actor );
		if ( $input['notify'] ) {
			$this->notifier->client( 'pending' === $appointment->status ? 'received' : 'confirmed', $appointment, $token );
		}
		// A colleague booked it for them; nobody needs a mail about their own booking.
		if ( $actor->user_id !== $appointment->staff_user_id ) {
			$this->notifier->staff( 'booked', $appointment );
		}
		return $appointment;
	}

	/**
	 * Cancels an appointment that still holds its time. The client gets a mail; the staff member too
	 * when someone else cancelled. The reason stays internal.
	 *
	 * @param Actor       $actor  Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string      $uuid   Public id.
	 * @param string|null $reason Internal reason.
	 *
	 * @throws ValidationException The appointment is no longer active (status: not_active), or the reason is too long.
	 */
	public function cancel( Actor $actor, string $uuid, ?string $reason ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		try {
			$reason = Input::line( $reason ?? '', 500 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'reason' => $e->getMessage() ) );
		}
		$this->mark_cancelled( $appointment, '' === $reason ? null : $reason, $actor );
		$this->notifier->client( 'cancelled', $appointment, null );
		if ( $actor->user_id !== $appointment->staff_user_id ) {
			$this->notifier->staff( 'cancelled', $appointment );
		}
		return $this->get( $actor, $uuid );
	}

	/**
	 * Changes where an appointment takes place (V6): the client gets a mail with the new place, a
	 * calendar file once confirmed, and a new manage link.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string               $uuid  Public id.
	 * @param array<string, mixed> $data  location_type, location (address), meeting_url (http/https; '' = the staff member's).
	 *
	 * @throws ValidationException Invalid input or an appointment that is no longer active.
	 */
	public function change_place( Actor $actor, string $uuid, array $data ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		$errors      = array();
		foreach ( array_diff( array_keys( $data ), array( 'location_type', 'location', 'meeting_url' ) ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		$type = $data['location_type'] ?? null;
		if ( ! in_array( $type, Service::LOCATIONS, true ) ) {
			$errors['location_type'] = 'invalid_option';
		}
		$location = '';
		$meeting  = '';
		try {
			$location = Input::line( $data['location'] ?? '', 255 );
		} catch ( \InvalidArgumentException $e ) {
			$errors['location'] = $e->getMessage();
		}
		try {
			$meeting = Input::url( $data['meeting_url'] ?? '', Appointment::MEETING_URL_MAX );
		} catch ( \InvalidArgumentException $e ) {
			$errors['meeting_url'] = $e->getMessage();
		}
		if ( 'client' === $type && '' === $location && ! isset( $errors['location'] ) ) {
			$errors['location'] = 'required';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$service = $this->services->by_uuid( $appointment->service_uuid );
		$contact = $this->contact_store->by_ids( array( $appointment->contact_id ) )[0] ?? null;
		$was     = self::state( $appointment );
		$this->set_place( $appointment, (string) $type, $location, $meeting, null === $service ? '' : $service->location_details, null === $contact ? '' : (string) $contact->phone );
		[ $token, $hash ]               = ManageToken::issue();
		$appointment->manage_token_hash = $hash;
		$appointment->updated_at        = gmdate( 'Y-m-d H:i:s' );
		if ( ! $this->appointments->update_if( $appointment, $was ) ) {
			ValidationException::raise( array( 'status' => 'not_active' ) );
		}
		$this->log( $appointment, 'appointment_place_changed', $actor, array( 'location_type' => $appointment->location_type ) );
		$this->notifier->client( 'changed', $appointment, $token );
		return $this->get( $actor, $uuid );
	}

	/**
	 * Moves an appointment to another time and/or staff member, never over another appointment.
	 * The client gets a mail with a new manage link (the link of an older mail stops working).
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_bookings, must see the appointment and the new staff member.
	 * @param string               $uuid  Public id.
	 * @param array<string, mixed> $data  starts_at (ISO 8601), staff (user id; default the same), outside_hours.
	 *
	 * @throws ValidationException Invalid input or an appointment that is no longer active.
	 * @throws ConflictException   The time is not free.
	 */
	public function reschedule( Actor $actor, string $uuid, array $data ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		$errors      = array();
		foreach ( array_diff( array_keys( $data ), array( 'starts_at', 'staff', 'outside_hours' ) ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		$start = self::parse_time( $data['starts_at'] ?? null );
		if ( null === $start ) {
			$errors['starts_at'] = 'invalid_date';
		} elseif ( $start < time() ) {
			$errors['starts_at'] = 'in_past';
		}
		$staff = $data['staff'] ?? $appointment->staff_user_id;
		if ( ! ( is_int( $staff ) || ( is_string( $staff ) && ctype_digit( $staff ) ) ) ) {
			$errors['staff'] = 'invalid';
		}
		$outside = $data['outside_hours'] ?? false;
		if ( ! is_bool( $outside ) ) {
			$errors['outside_hours'] = 'invalid';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$service          = $this->services->by_uuid( $appointment->service_uuid ) ?? NotFoundException::raise( 'service' );
		$from             = $appointment->staff_user_id;
		[ $token, $hash ] = ManageToken::issue();
		$moved            = $this->move( $appointment, $service, $this->candidates( $actor, $service, (int) $staff ), (int) $start, false, $outside, $appointment->status, $actor, $hash );
		$this->notifier->client( 'rescheduled', $moved, $token );
		foreach ( array_unique( array( $from, $moved->staff_user_id ) ) as $user_id ) {
			if ( $actor->user_id !== $user_id ) {
				$this->notifier->staff( 'rescheduled', $moved, $user_id );
			}
		}
		return $this->get( $actor, $uuid );
	}

	/**
	 * Moves an appointment under the lock: the new time must be free, its own old time does not count.
	 * Shared with the visitor's manage link (PublicBooking); callers check permissions.
	 *
	 * @param Appointment $appointment Appointment.
	 * @param Service     $service     Its service.
	 * @param int[]       $staff       Staff members who may get it.
	 * @param int         $start       New start, Unix time.
	 * @param bool        $for_visitor      For a visitor (notice and horizon apply).
	 * @param bool        $outside     Outside working hours on purpose (team only).
	 * @param string      $status      Status after the move.
	 * @param Actor       $actor       Actor, for the timeline.
	 * @param string|null $token_hash  New manage token, saved in the same write; null keeps the current one.
	 *
	 * @throws ConflictException   The time is not free.
	 * @throws ValidationException Cancelled or moved by another request meanwhile (status: not_active).
	 */
	public function move( Appointment $appointment, Service $service, array $staff, int $start, bool $for_visitor, bool $outside, string $status, Actor $actor, ?string $token_hash = null ): Appointment {
		$old   = $appointment->starts_at;
		$was   = self::state( $appointment );
		$moved = $this->reservations->reserve(
			$service,
			$staff,
			$start,
			$for_visitor,
			$outside,
			$appointment->id,
			function ( int $user_id, int $start, int $end ) use ( $appointment, $status, $was, $token_hash ) {
				$appointment->staff_user_id     = $user_id;
				$appointment->starts_at         = gmdate( 'Y-m-d H:i:s', $start );
				$appointment->ends_at           = gmdate( 'Y-m-d H:i:s', $end );
				$appointment->status            = $status;
				$appointment->manage_token_hash = $token_hash ?? $appointment->manage_token_hash;
				// A new time gets its own reminder.
				$appointment->reminder_sent_at = null;
				$appointment->updated_at       = gmdate( 'Y-m-d H:i:s' );
				if ( ! $this->appointments->update_if( $appointment, $was ) ) {
					ValidationException::raise( array( 'status' => 'not_active' ) );
				}
				return $appointment;
			}
		);
		$this->activities->record(
			Activity::by(
				$actor,
				'appointment_rescheduled',
				$moved->contact_id,
				null,
				array(
					'appointment' => $moved->uuid,
					'service'     => $moved->service_name,
					'from'        => self::iso( (int) strtotime( $old . ' UTC' ) ),
					'starts_at'   => self::iso( $start ),
					'staff'       => $moved->staff_user_id,
					'status'      => $moved->status,
				)
			)
		);
		$this->events->dispatch( 'appointment_rescheduled', array( $moved, $actor ) );
		return $moved;
	}

	/**
	 * Marks an appointment cancelled, on the timeline and as an event. Shared with the manage link;
	 * callers check permissions.
	 *
	 * @param Appointment $appointment Active appointment.
	 * @param string|null $reason      Internal reason.
	 * @param Actor       $actor       Actor.
	 *
	 * @throws ValidationException Cancelled or moved by another request meanwhile (status: not_active).
	 */
	public function mark_cancelled( Appointment $appointment, ?string $reason, Actor $actor ): void {
		$was                        = self::state( $appointment );
		$appointment->status        = 'cancelled';
		$appointment->cancel_reason = $reason;
		$appointment->cancelled_at  = gmdate( 'Y-m-d H:i:s' );
		$appointment->updated_at    = $appointment->cancelled_at;
		if ( ! $this->appointments->update_if( $appointment, $was ) ) {
			ValidationException::raise( array( 'status' => 'not_active' ) );
		}
		$this->activities->record(
			Activity::by(
				$actor,
				'appointment_cancelled',
				$appointment->contact_id,
				null,
				array(
					'appointment' => $appointment->uuid,
					'service'     => $appointment->service_name,
					'starts_at'   => self::iso( (int) strtotime( $appointment->starts_at . ' UTC' ) ),
					'staff'       => $appointment->staff_user_id,
				)
			)
		);
		$this->events->dispatch( 'appointment_cancelled', array( $appointment, $actor ) );
	}

	/**
	 * Timeline and event for a new appointment. Shared with booking by visitors.
	 *
	 * @param Appointment $appointment New appointment.
	 * @param Actor       $actor       Actor.
	 */
	public function booked( Appointment $appointment, Actor $actor ): void {
		$this->activities->record(
			Activity::by(
				$actor,
				'appointment_booked',
				$appointment->contact_id,
				null,
				array(
					'appointment' => $appointment->uuid,
					'service'     => $appointment->service_name,
					'starts_at'   => self::iso( (int) strtotime( $appointment->starts_at . ' UTC' ) ),
					'staff'       => $appointment->staff_user_id,
					'status'      => $appointment->status,
				)
			)
		);
		$this->events->dispatch( 'appointment_booked', array( $appointment, $actor ) );
	}

	/**
	 * Appointments in a period and/or of a contact, by start time, with the client. With "only own"
	 * a staff member sees only their own calendar.
	 *
	 * @param Actor                $actor   Actor; needs kwazi_view_contacts.
	 * @param array<string, mixed> $filters from, to (Y-m-d, local, at most 62 days), staff (user id),
	 *                                      status (list), contact (public id); or updated_since (UTC
	 *                                      datetime) with limit and cursor for polling. A period, a
	 *                                      contact, updated_since or a status is required; a status
	 *                                      alone means from now on.
	 * @phpstan-return Page<Appointment>
	 *
	 * @throws ValidationException No period, contact or updated_since, or an invalid period.
	 */
	public function find( Actor $actor, array $filters ): Page {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$query = array();
		$since = is_string( $filters['updated_since'] ?? null ) ? $filters['updated_since'] : null;
		$from  = is_string( $filters['from'] ?? null ) ? $filters['from'] : null;
		if ( null !== $from ) {
			[ $query['from'], $query['to'] ] = $this->reservations->period( $from, is_string( $filters['to'] ?? null ) ? $filters['to'] : $from );
		} elseif ( ! isset( $filters['contact'] ) && null === $since ) {
			if ( empty( $filters['status'] ) ) {
				ValidationException::raise( array( 'from' => 'required' ) );
			}
			// A status alone: from now on, without an upper bound (the booking horizon bounds it).
			$query['from'] = time();
		}
		if ( isset( $filters['contact'] ) ) {
			$query['contact_id'] = (int) $this->contacts->get( $actor, (string) $filters['contact'] )->id;
		}
		$staff = isset( $filters['staff'] ) && is_numeric( $filters['staff'] ) ? (int) $filters['staff'] : null;
		if ( ! $this->permissions->sees_all_contacts( $actor ) ) {
			$staff = null === $staff || $staff === $actor->user_id ? (int) $actor->user_id : -1;
		}
		if ( null !== $staff ) {
			$query['staff'] = $staff;
		}
		if ( isset( $filters['status'] ) ) {
			$query['status'] = array_values( array_intersect( (array) $filters['status'], Appointment::STATUSES ) );
		}
		if ( null !== $since && null === $from ) {
			// Polling: changed since a moment, in pages by keyset (newest id first).
			$limit             = max( 1, min( 100, (int) ( $filters['limit'] ?? 25 ) ) );
			$query['after_id'] = Page::after_id( is_string( $filters['cursor'] ?? null ) ? $filters['cursor'] : null );
			$query['limit']    = $limit + 1;
			[ $items, $total ] = $this->appointments->changed( $since, array_filter( $query, static fn( $value ) => null !== $value ) );
			$more              = count( $items ) > $limit;
			$items             = array_slice( $items, 0, $limit );
			$last              = end( $items );
			return new Page( $this->with_clients( $actor, $items ), $more && $last ? Page::cursor_for( (int) $last->id ) : null, $total );
		}
		// A period or a contact is bounded: one page.
		$items = $this->with_clients( $actor, $this->appointments->find( $query ) );
		return new Page( $items, null, count( $items ) );
	}

	/**
	 * Every request still waiting for confirmation from a moment on, soonest first ("only own":
	 * only their own).
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $from  Unix time.
	 * @return Appointment[]
	 */
	public function requests( Actor $actor, int $from ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$query = array(
			'from'   => $from,
			'status' => array( 'pending' ),
		);
		if ( ! $this->permissions->sees_all_contacts( $actor ) ) {
			$query['staff'] = (int) $actor->user_id;
		}
		return $this->with_clients( $actor, $this->appointments->find( $query ) );
	}

	/**
	 * The calendar of a period: per visible staff member the working hours of each day (after time
	 * off, closures and extra hours), and the appointments that are not cancelled or declined.
	 *
	 * @param Actor    $actor Actor; needs kwazi_view_contacts.
	 * @param string   $from  First day, Y-m-d (local).
	 * @param string   $to    Last day, Y-m-d (local), at most 62 days later.
	 * @param int|null $staff One staff member, or null for everyone the actor may see.
	 * @return array{staff: array<int, array{user_id: int, name: string, days: array<string, array<int, array{0: string, 1: string}>>}>, appointments: Appointment[]}
	 */
	public function calendar( Actor $actor, string $from, string $to, ?int $staff = null ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$team  = array_values( array_filter( $this->schedules->team( $actor ), static fn( array $m ) => null === $staff || $m['user_id'] === $staff ) );
		$hours = $this->reservations->working_hours( array_column( $team, 'user_id' ), $from, $to );
		$out   = array();
		foreach ( $team as $member ) {
			$out[] = array(
				'user_id' => $member['user_id'],
				'name'    => $member['name'],
				'days'    => $hours[ $member['user_id'] ] ?? array(),
			);
		}
		$visible = array_column( $team, 'user_id' );
		return array(
			'staff'        => $out,
			'appointments' => array_values(
				array_filter(
					$this->find(
						$actor,
						array(
							'from'   => $from,
							'to'     => $to,
							'staff'  => $staff,
							'status' => self::ON_CALENDAR,
						)
					)->items,
					static fn( Appointment $a ) => in_array( $a->staff_user_id, $visible, true )
				)
			),
		);
	}

	/**
	 * The fixed meeting link of a staff member, or ''.
	 *
	 * @param int $user_id Staff member.
	 */
	public function meeting_link( int $user_id ): string {
		return $this->schedules->meeting_url( $user_id );
	}

	/**
	 * Confirms a request. The client gets a mail with the calendar file and a new manage link. An
	 * online appointment needs a meeting link (Boyd, 2026-10-28): the given one, its own, or the staff member's.
	 *
	 * @param Actor  $actor       Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string $uuid        Public id.
	 * @param mixed  $meeting_url Meeting link for an online appointment (http/https), or null/'' for the one it has.
	 *
	 * @throws ValidationException Not a request (status: not_pending), its time has passed (starts_at: in_past),
	 *                             or online without a link (meeting_url: required).
	 */
	public function confirm( Actor $actor, string $uuid, mixed $meeting_url = null ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		if ( 'pending' !== $appointment->status ) {
			ValidationException::raise( array( 'status' => 'not_pending' ) );
		}
		$start = (int) strtotime( $appointment->starts_at . ' UTC' );
		if ( $start < time() ) {
			// No confirmation with a calendar invite for a time that has passed.
			ValidationException::raise( array( 'starts_at' => 'in_past' ) );
		}
		if ( 'online' === $appointment->location_type ) {
			// The client gets the link in the confirmation, so an online appointment needs one: given here,
			// set on the appointment, or the staff member's own (maybe added after the booking).
			try {
				$given = Input::url( $meeting_url ?? '', Appointment::MEETING_URL_MAX );
			} catch ( \InvalidArgumentException $e ) {
				ValidationException::raise( array( 'meeting_url' => $e->getMessage() ) );
			}
			$link = '' !== $given ? $given : ( '' !== $appointment->meeting_url ? $appointment->meeting_url : $this->schedules->meeting_url( $appointment->staff_user_id ) );
			if ( '' === $link ) {
				ValidationException::raise( array( 'meeting_url' => 'required' ) );
			}
			$appointment->meeting_url = $link;
		}
		if ( $start - $this->settings->reminder_hours * 3600 <= time() ) {
			// Inside the reminder window the confirmation is the reminder (a second mail minutes later
			// would only replace the link of this one).
			$appointment->reminder_sent_at = gmdate( 'Y-m-d H:i:s' );
		}
		[ $token, $hash ]               = ManageToken::issue();
		$appointment->manage_token_hash = $hash;
		$this->transition( $appointment, 'confirmed', null, 'appointment_confirmed', $actor );
		$this->notifier->client( 'confirmed', $appointment, $token );
		return $this->get( $actor, $uuid );
	}

	/**
	 * Declines a request: the time is free again and the client gets a mail. The reason stays internal.
	 *
	 * @param Actor       $actor  Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string      $uuid   Public id.
	 * @param string|null $reason Internal reason.
	 *
	 * @throws ValidationException Not a request, or the reason is too long.
	 */
	public function decline( Actor $actor, string $uuid, ?string $reason ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		if ( 'pending' !== $appointment->status ) {
			ValidationException::raise( array( 'status' => 'not_pending' ) );
		}
		$this->transition( $appointment, 'declined', $this->reason( $reason ), 'appointment_declined', $actor );
		$this->notifier->client( 'declined', $appointment, null );
		return $this->get( $actor, $uuid );
	}

	/**
	 * Marks an appointment that started as completed. No mail.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string $uuid  Public id.
	 */
	public function complete( Actor $actor, string $uuid ): Appointment {
		return $this->finish( $actor, $uuid, 'completed', 'appointment_completed' );
	}

	/**
	 * Marks that the client did not come. No mail.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string $uuid  Public id.
	 */
	public function no_show( Actor $actor, string $uuid ): Appointment {
		return $this->finish( $actor, $uuid, 'no_show', 'appointment_no_show' );
	}

	/**
	 * The internal note of an appointment (any status). Never shown to the client.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_bookings and must see the appointment.
	 * @param string $uuid  Public id.
	 * @param mixed  $notes Note.
	 *
	 * @throws ValidationException Too long.
	 */
	public function note( Actor $actor, string $uuid, mixed $notes ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->visible( $actor, $uuid );
		try {
			$appointment->notes = Input::text( $notes, 2000 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'notes' => $e->getMessage() ) );
		}
		$was                     = self::state( $appointment );
		$appointment->updated_at = gmdate( 'Y-m-d H:i:s' );
		if ( ! $this->appointments->update_if( $appointment, $was ) ) {
			ValidationException::raise( array( 'status' => 'changed' ) );
		}
		$this->events->dispatch( 'appointment_updated', array( $appointment, $actor ) );
		return $this->get( $actor, $uuid );
	}

	/**
	 * Whether reminders are on and a confirmed appointment still waits for one (system: the cron
	 * stops itself when not).
	 *
	 * @param int $now Unix time.
	 */
	public function reminders_wait( int $now ): bool {
		return $this->settings->reminder_enabled && $this->appointments->reminder_waits( $now );
	}

	/**
	 * Sends the reminders that are due (cron, every 5 minutes): confirmed appointments that start within
	 * the reminder time and were booked before that window began (a booking for tomorrow made an hour ago
	 * just got its confirmation). Each is marked first with a conditional update, so two runs at the same
	 * moment send one mail.
	 *
	 * @param int $now Unix time.
	 * @return int Reminders sent.
	 */
	public function send_reminders( int $now ): int {
		if ( ! $this->settings->reminder_enabled ) {
			return 0;
		}
		$window = $this->settings->reminder_hours * 3600;
		$sent   = 0;
		foreach ( $this->appointments->due_reminders( $now, $now + $window ) as $appointment ) {
			if ( (int) strtotime( $appointment->created_at . ' UTC' ) > (int) strtotime( $appointment->starts_at . ' UTC' ) - $window ) {
				continue;
			}
			$at = gmdate( 'Y-m-d H:i:s', $now );
			if ( ! $this->appointments->mark_reminded( (int) $appointment->id, $at ) ) {
				continue;
			}
			// The reminder is the newest mail, so it carries a new manage link; when it does not go out,
			// the link of the client's last mail stays the one that works.
			[ $token, $hash ]               = ManageToken::issue();
			$was                            = self::state( $appointment );
			$old_hash                       = $appointment->manage_token_hash;
			$appointment->reminder_sent_at  = $at;
			$appointment->manage_token_hash = $hash;
			if ( ! $this->appointments->update_if( $appointment, $was ) ) {
				continue;
			}
			if ( $this->notifier->client( 'reminder', $appointment, $token ) ) {
				++$sent;
				continue;
			}
			// Only the hash, and only while it is still the new one: a change made meanwhile stays.
			if ( null !== $old_hash ) {
				$this->appointments->swap_token_hash( (int) $appointment->id, $hash, $old_hash );
			}
		}//end foreach
		return $sent;
	}

	/**
	 * One appointment, with the name, email and phone of the client (also when the contact itself
	 * belongs to a colleague: the staff member needs them to do the appointment, V3).
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts; with "only own" only their own appointments.
	 * @param string $uuid  Public id.
	 */
	public function get( Actor $actor, string $uuid ): Appointment {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->with_clients( $actor, array( $this->visible( $actor, $uuid ) ) )[0];
	}

	/**
	 * Stores the appointment with its snapshots. Callers check permissions and take the lock.
	 *
	 * @param int                  $user_id    Staff member.
	 * @param Service              $service    Service.
	 * @param int                  $start      Unix time.
	 * @param int                  $end        Unix time.
	 * @param array<string, mixed> $input      Validated input.
	 * @param int                  $contact_id Internal contact id.
	 * @param string               $phone      Phone of the contact, for appointments by phone.
	 * @param Actor                $actor      Actor.
	 * @param string               $token_hash Hash of the manage token.
	 */
	public function insert( int $user_id, Service $service, int $start, int $end, array $input, int $contact_id, string $phone, Actor $actor, string $token_hash ): Appointment {
		$appointment                = new Appointment();
		$appointment->uuid          = Uuid::v7();
		$appointment->contact_id    = $contact_id;
		$appointment->service_id    = (int) $service->id;
		$appointment->service_uuid  = $service->uuid;
		$appointment->service_name  = $service->name;
		$appointment->staff_user_id = $user_id;
		$appointment->starts_at     = gmdate( 'Y-m-d H:i:s', $start );
		$appointment->ends_at       = gmdate( 'Y-m-d H:i:s', $end );
		$appointment->buffer_before = $service->buffer_before;
		$appointment->buffer_after  = $service->buffer_after;
		$appointment->status        = $input['status'];
		$appointment->notes         = $input['notes'];
		$this->set_place( $appointment, $input['location_type'] ?? $service->location_type, $input['location'], $input['meeting_url'], $service->location_details, $phone );
		$appointment->source            = $actor->channel;
		$appointment->manage_token_hash = $token_hash;
		$appointment->submission_id     = $input['submission_id'] ?? null;
		$appointment->created_at        = gmdate( 'Y-m-d H:i:s' );
		$appointment->updated_at        = $appointment->created_at;
		return $this->appointments->insert( $appointment );
	}

	/**
	 * Completed or no-show, for an active appointment that started.
	 *
	 * @param Actor  $actor    Actor.
	 * @param string $uuid     Public id.
	 * @param string $status   completed or no_show.
	 * @param string $activity Timeline type.
	 *
	 * @throws ValidationException Not started yet (starts_at: not_started) or not active.
	 */
	private function finish( Actor $actor, string $uuid, string $status, string $activity ): Appointment {
		$this->require( $actor, Capability::MANAGE_BOOKINGS );
		$appointment = $this->changeable( $actor, $uuid );
		if ( (int) strtotime( $appointment->starts_at . ' UTC' ) > time() ) {
			ValidationException::raise( array( 'starts_at' => 'not_started' ) );
		}
		$this->transition( $appointment, $status, null, $activity, $actor );
		return $this->get( $actor, $uuid );
	}

	/**
	 * Changes the status with a conditional write, a timeline line and an event (kwazi_ + the type).
	 *
	 * @param Appointment $appointment Appointment as read.
	 * @param string      $status      New status.
	 * @param string|null $reason      Internal reason (declined).
	 * @param string      $activity    Timeline type, also the event name.
	 * @param Actor       $actor       Actor.
	 *
	 * @throws ValidationException Changed by another request meanwhile (status: not_active).
	 */
	private function transition( Appointment $appointment, string $status, ?string $reason, string $activity, Actor $actor ): void {
		$was                     = self::state( $appointment );
		$appointment->status     = $status;
		$appointment->updated_at = gmdate( 'Y-m-d H:i:s' );
		if ( null !== $reason ) {
			$appointment->cancel_reason = $reason;
		}
		if ( ! $this->appointments->update_if( $appointment, $was ) ) {
			ValidationException::raise( array( 'status' => 'not_active' ) );
		}
		$this->log( $appointment, $activity, $actor );
	}

	/**
	 * A timeline line on the contact and the event kwazi_ + the type.
	 *
	 * @param Appointment          $appointment Appointment.
	 * @param string               $activity    Timeline type, also the event name.
	 * @param Actor                $actor       Actor.
	 * @param array<string, mixed> $extra       More data for the line.
	 */
	private function log( Appointment $appointment, string $activity, Actor $actor, array $extra = array() ): void {
		$this->activities->record(
			Activity::by(
				$actor,
				$activity,
				$appointment->contact_id,
				null,
				array(
					'appointment' => $appointment->uuid,
					'service'     => $appointment->service_name,
					'starts_at'   => self::iso( (int) strtotime( $appointment->starts_at . ' UTC' ) ),
					'staff'       => $appointment->staff_user_id,
				) + $extra
			)
		);
		$this->events->dispatch( $activity, array( $appointment, $actor ) );
	}

	/**
	 * Sets where an appointment takes place, as a snapshot: the address typed for this appointment,
	 * else the one of the service; the phone of the contact; the meeting link given, else the one
	 * of the staff member.
	 *
	 * @param Appointment $appointment      Appointment.
	 * @param string      $type             in_person, client, phone or online.
	 * @param string      $location         Address given (one line), or ''.
	 * @param string      $meeting_url      Meeting link given (http/https), or ''.
	 * @param string      $service_location Address of the service.
	 * @param string      $phone            Phone of the contact.
	 */
	private function set_place( Appointment $appointment, string $type, string $location, string $meeting_url, string $service_location, string $phone ): void {
		$appointment->location_type     = $type;
		$appointment->location_snapshot = match ( $type ) {
			'client' => $location,
			'phone' => $phone,
			'online' => '',
			default => '' !== $location ? $location : $service_location,
		};
		$appointment->meeting_url = 'online' === $type
			? ( '' !== $meeting_url ? $meeting_url : $this->schedules->meeting_url( $appointment->staff_user_id ) )
			: '';
	}

	/**
	 * A visible appointment in any status ("only own": only their own).
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Public id.
	 *
	 * @throws NotFoundException Unknown or not visible.
	 */
	private function visible( Actor $actor, string $uuid ): Appointment {
		$appointment = $this->appointments->by_uuid( $uuid );
		if ( null === $appointment || ! ( $this->permissions->sees_all_contacts( $actor ) || $actor->user_id === $appointment->staff_user_id ) ) {
			NotFoundException::raise( 'appointment' );
		}
		return $appointment;
	}

	/**
	 * An internal reason, one line.
	 *
	 * @param string|null $reason Reason.
	 *
	 * @throws ValidationException Too long.
	 */
	private function reason( ?string $reason ): ?string {
		try {
			$reason = Input::line( $reason ?? '', 500 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'reason' => $e->getMessage() ) );
		}
		return '' === $reason ? null : $reason;
	}

	/**
	 * Adds id, name, email and phone of the client to each appointment (V3: the staff member needs them).
	 *
	 * @param Actor         $actor        Reader.
	 * @param Appointment[] $appointments Appointments.
	 * @return Appointment[]
	 */
	private function with_clients( Actor $actor, array $appointments ): array {
		foreach ( $this->clients->of( $actor, $appointments ) as $key => $client ) {
			$appointments[ $key ]->contact = $client;
		}
		return $appointments;
	}

	/**
	 * An appointment the actor may change: visible to them and still holding its time.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Public id.
	 *
	 * @throws NotFoundException   Unknown or not visible ("only own": not their own).
	 * @throws ValidationException No longer active (status: not_active).
	 */
	private function changeable( Actor $actor, string $uuid ): Appointment {
		$appointment = $this->visible( $actor, $uuid );
		if ( ! in_array( $appointment->status, Appointment::BUSY, true ) ) {
			ValidationException::raise( array( 'status' => 'not_active' ) );
		}
		return $appointment;
	}

	/**
	 * What a conditional save compares: the appointment as it was read.
	 *
	 * @param Appointment $appointment Appointment as read.
	 * @return array{status: string, starts_at: string, staff_user_id: int}
	 */
	private static function state( Appointment $appointment ): array {
		return array(
			'status'        => $appointment->status,
			'starts_at'     => $appointment->starts_at,
			'staff_user_id' => $appointment->staff_user_id,
		);
	}

	/**
	 * Validated booking input.
	 *
	 * @param array<string, mixed> $data Raw input.
	 * @return array{contact: string, service: string, staff: int|null, starts_at: int, notes: string, outside_hours: bool, location_type: string|null, location: string, meeting_url: string, status: string, notify: bool}
	 *
	 * @throws ValidationException Errors by field.
	 */
	private function booking_input( array $data ): array {
		$errors = array();
		foreach ( array_diff( array_keys( $data ), self::BOOK_FIELDS ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		foreach ( array( 'contact', 'service' ) as $key ) {
			if ( ! is_string( $data[ $key ] ?? null ) || '' === $data[ $key ] ) {
				$errors[ $key ] = 'required';
			}
		}
		$staff = $data['staff'] ?? null;
		if ( null !== $staff && ! ( is_int( $staff ) || ( is_string( $staff ) && ctype_digit( $staff ) ) ) ) {
			$errors['staff'] = 'invalid';
		}
		$start = self::parse_time( $data['starts_at'] ?? null );
		if ( null === $start ) {
			$errors['starts_at'] = 'invalid_date';
		} elseif ( $start < time() ) {
			$errors['starts_at'] = 'in_past';
		}
		$location_type = $data['location_type'] ?? null;
		if ( null !== $location_type && ! in_array( $location_type, Service::LOCATIONS, true ) ) {
			$errors['location_type'] = 'invalid_option';
		}
		$status = $data['status'] ?? 'confirmed';
		if ( ! in_array( $status, array( 'confirmed', 'pending' ), true ) ) {
			$errors['status'] = 'invalid_option';
		}
		$outside = $data['outside_hours'] ?? false;
		if ( ! is_bool( $outside ) ) {
			$errors['outside_hours'] = 'invalid';
		}
		$notify = $data['notify'] ?? true;
		if ( ! is_bool( $notify ) ) {
			$errors['notify'] = 'invalid';
		}
		$text = array();
		foreach ( array(
			'notes'    => 2000,
			'location' => 255,
		) as $key => $max ) {
			try {
				$text[ $key ] = 'notes' === $key ? Input::text( $data[ $key ] ?? '', $max ) : Input::line( $data[ $key ] ?? '', $max );
			} catch ( \InvalidArgumentException $e ) {
				$errors[ $key ] = $e->getMessage();
				$text[ $key ]   = '';
			}
		}
		try {
			$meeting = Input::url( $data['meeting_url'] ?? '', Appointment::MEETING_URL_MAX );
		} catch ( \InvalidArgumentException $e ) {
			$errors['meeting_url'] = $e->getMessage();
			$meeting               = '';
		}
		if ( 'client' === $location_type && '' === $text['location'] ) {
			$errors['location'] = 'required';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		return array(
			'contact'       => (string) $data['contact'],
			'service'       => (string) $data['service'],
			'staff'         => null === $staff ? null : (int) $staff,
			'starts_at'     => (int) $start,
			'notes'         => $text['notes'],
			'outside_hours' => (bool) $outside,
			'location_type' => $location_type,
			'location'      => $text['location'],
			'meeting_url'   => $meeting,
			'status'        => $status,
			'notify'        => (bool) $notify,
		);
	}

	/**
	 * Staff members who do the service and whom the actor may book for ("only own": themselves).
	 *
	 * @param Actor    $actor   Actor.
	 * @param Service  $service Service.
	 * @param int|null $user_id One staff member, or null for all.
	 * @return int[]
	 *
	 * @throws NotFoundException Nobody left.
	 */
	private function candidates( Actor $actor, Service $service, ?int $user_id ): array {
		$staff = $this->staff_of( $actor, $service, $user_id );
		if ( array() === $staff ) {
			NotFoundException::raise( 'staff' );
		}
		return $staff;
	}

	/**
	 * Staff members who do the service and whom the actor may see, maybe none.
	 *
	 * @param Actor    $actor   Actor.
	 * @param Service  $service Service.
	 * @param int|null $user_id One staff member, or null for all.
	 * @return int[]
	 */
	private function staff_of( Actor $actor, Service $service, ?int $user_id ): array {
		return array_values(
			array_filter(
				$service->staff,
				fn( int $id ) => ( null === $user_id || $id === $user_id ) && $this->schedules->sees( $actor, $id )
			)
		);
	}

	/**
	 * A service that can be booked (exists and is not archived).
	 *
	 * @param string $uuid Public id.
	 *
	 * @throws NotFoundException Unknown or archived.
	 */
	private function bookable( string $uuid ): Service {
		$service = $this->services->by_uuid( $uuid );
		if ( null === $service || null !== $service->archived_at ) {
			NotFoundException::raise( 'service' );
		}
		return $service;
	}

	/**
	 * ISO 8601 UTC.
	 *
	 * @param int $time Unix time.
	 */
	public static function iso( int $time ): string {
		return gmdate( 'Y-m-d\TH:i:s\Z', $time );
	}

	/**
	 * Unix time of an ISO 8601 moment with a time zone, on a whole minute; null when invalid.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse_time( mixed $value ): ?int {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:00)?(Z|[+-]\d{2}:\d{2})$/', $value ) ) {
			return null;
		}
		try {
			return ( new \DateTimeImmutable( $value ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Requires a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}
}
