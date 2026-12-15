<?php
/**
 * Booking abilities: services, the team's hours and time off, free times and booking.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\AppointmentService;
use Kwazi\Domain\Booking\ScheduleException;
use Kwazi\Domain\Booking\ScheduleService;
use Kwazi\Domain\Booking\Service;
use Kwazi\Domain\Booking\ServiceCatalog;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class BookingAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id       = array( 'id' => S::id() );
		$user     = array(
			'user_id' => array(
				'type'        => 'integer',
				'description' => 'WordPress user id of the staff member (see kwazi/list-staff).',
			),
		);
		$date     = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$time     = array(
			'type'    => array( 'string', 'null' ),
			'pattern' => '^\d{2}:\d{2}$',
		);
		$deleted  = S::object(
			array(
				'id'      => S::id(),
				'deleted' => array( 'type' => 'boolean' ),
			)
		);
		$services = S::service_input();
		$widget   = array(
			'service' => S::id(),
			'staff'   => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'WordPress user id of a staff member (see kwazi/list-staff).',
			),
		);

		return array(
			'kwazi/list-services'            => array(
				'label'       => __( 'List services', 'kwazi' ),
				'description' => __( 'Lists the bookable services: length, buffers, price (shown only), location (in_person, client, phone, online), confirmation (auto or review) and the user ids of the staff who do them.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array( 'include_archived' => array( 'type' => 'boolean' ) ) ),
				'output'      => S::list( S::service() ),
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'service' ), self::catalog()->all( $actor, (bool) ( $in['include_archived'] ?? false ) ) ),
			),
			'kwazi/get-service'              => array(
				'label'       => __( 'Get a service', 'kwazi' ),
				'description' => __( 'Returns one service, also when it is archived.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::service(),
				'run'         => static fn( array $in, Actor $actor ) => Json::service( self::catalog()->get( $actor, $in['id'] ) ),
			),
			'kwazi/create-service'           => array(
				'label'       => __( 'Create a service', 'kwazi' ),
				'description' => __( 'Creates a bookable service. name and duration_min are required; staff lists the user ids who do it.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input( $services, array( 'name', 'duration_min' ) ),
				'output'      => S::service(),
				'run'         => static fn( array $in, Actor $actor ) => Json::service( self::catalog()->create( $actor, $in ) ),
			),
			'kwazi/update-service'           => array(
				'label'       => __( 'Update a service', 'kwazi' ),
				'description' => __( 'Changes the given settings of a service; archived: false brings an archived service back. Existing appointments keep what they were booked with.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id + $services + array( 'archived' => array( 'type' => 'boolean' ) ), array( 'id' ) ),
				'output'      => S::service(),
				'run'         => static fn( array $in, Actor $actor ) => Json::service( self::catalog()->update( $actor, $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/archive-service'          => array(
				'label'       => __( 'Archive a service', 'kwazi' ),
				'description' => __( 'Archives a service: it can no longer be booked, its appointments and history stay. Undo with kwazi/update-service and archived: false.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::service(),
				'run'         => static fn( array $in, Actor $actor ) => Json::service( self::catalog()->archive( $actor, $in['id'] ) ),
			),
			'kwazi/list-staff'               => array(
				'label'       => __( 'List staff', 'kwazi' ),
				'description' => __( 'Lists the staff members the user may see, with their weekly hours, the services they do and their meeting link for online appointments.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::staff_member() ),
				'run'         => static fn( array $in, Actor $actor ) => self::schedules()->team( $actor ),
			),
			'kwazi/update-staff'             => array(
				'label'       => __( 'Update a staff member', 'kwazi' ),
				'description' => __( 'Sets the fixed meeting link of a staff member (http or https; empty clears it) and/or replaces the services they do (service ids; managers only). Staff members may change their own link. client_replies (true/false) lets clients reply to the staff member instead of the business; only the person themselves sets it. The name is a WordPress account setting: only a person changes it, in Kwazi itself (see kwazi/explain-admin-task, task staff_name).', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input(
					$user + array(
						'meeting_url'    => S::string( 2048 ),
						'services'       => S::list( S::id() ),
						'client_replies' => array( 'type' => 'boolean' ),
					),
					array( 'user_id' )
				),
				'output'      => S::staff_member(),
				'run'         => static fn( array $in, Actor $actor ) => self::schedules()->update_staff( $actor, (int) $in['user_id'], array_diff_key( $in, array( 'user_id' => true ) ) ),
			),
			'kwazi/list-invitations'         => array(
				'label'       => __( 'List team invitations', 'kwazi' ),
				'description' => __( 'Lists the invitations to the team that wait until the person accepts them: name, email address, role and until when the link works.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list(
					S::object(
						array(
							'id'         => S::string(),
							'name'       => S::string(),
							'email'      => S::string(),
							'role'       => S::string(),
							'expires_at' => S::string(),
						)
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => self::schedules()->invitations( $actor ),
			),
			'kwazi/get-staff-schedule'       => array(
				'label'       => __( 'Get a staff schedule', 'kwazi' ),
				'description' => __( 'Returns the weekly hours of a staff member and their time off and extra hours.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $user, array( 'user_id' ) ),
				'output'      => S::object(
					array(
						'hours'      => S::hours(),
						'exceptions' => S::list( S::schedule_exception() ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => array(
					'hours'      => self::schedules()->hours( $actor, (int) $in['user_id'] ),
					'exceptions' => array_map( array( Json::class, 'schedule_exception' ), self::schedules()->exceptions( $actor, (int) $in['user_id'] ) ),
				),
			),
			'kwazi/update-staff-hours'       => array(
				'label'       => __( 'Set working hours', 'kwazi' ),
				'description' => __( 'Replaces the weekly working hours of a staff member. Weekdays left out have no hours. Staff members may set their own; managers anyone\'s.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $user + array( 'hours' => S::hours() ), array( 'user_id', 'hours' ) ),
				'output'      => S::hours(),
				'run'         => static fn( array $in, Actor $actor ) => self::schedules()->set_hours( $actor, (int) $in['user_id'], (array) $in['hours'] ),
			),
			'kwazi/add-time-off'             => array(
				'label'       => __( 'Add time off or extra hours', 'kwazi' ),
				'description' => __( 'Adds time off (type closed) or extra hours (type extra, needs start and end) for a staff member, for one day or a period, all day or between two times. Without user_id it closes the whole business (managers only).', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'user_id'   => array( 'type' => array( 'integer', 'null' ) ),
						'date_from' => $date,
						'date_to'   => $date,
						'start'     => $time,
						'end'       => $time,
						'type'      => array(
							'type' => 'string',
							'enum' => ScheduleException::TYPES,
						),
						'label'     => S::string( 190 ),
					),
					array( 'date_from', 'type' )
				),
				'output'      => S::schedule_exception(),
				'run'         => static fn( array $in, Actor $actor ) => Json::schedule_exception( self::schedules()->add_exception( $actor, isset( $in['user_id'] ) ? (int) $in['user_id'] : null, array_diff_key( $in, array( 'user_id' => true ) ) ) ),
			),
			'kwazi/remove-time-off'          => array(
				'label'       => __( 'Remove time off', 'kwazi' ),
				'description' => __( 'Removes time off, extra hours or a closure of the business. Only use this when the user explicitly asks.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'delete',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => $deleted,
				'run'         => static function ( array $in, Actor $actor ) {
					self::schedules()->delete_exception( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/list-closures'            => array(
				'label'       => __( 'List closures', 'kwazi' ),
				'description' => __( 'Lists the days or hours the whole business is closed (holidays, closing days).', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::schedule_exception() ),
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'schedule_exception' ), self::schedules()->exceptions( $actor, null ) ),
			),
			'kwazi/get-available-slots'      => array(
				'label'       => __( 'Get free times', 'kwazi' ),
				'description' => __( 'Lists free start times (ISO 8601 UTC) for a service between two local days (at most 62 days apart; from defaults to today, to to from), with the staff members free at each. Leave staff out for anyone who does the service. To move an appointment, pass its id as appointment: its own time then counts as free.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'service'     => S::id(),
						'staff'       => array( 'type' => 'integer' ),
						'from'        => $date,
						'to'          => $date,
						'appointment' => S::id(),
					),
					array( 'service' )
				),
				'output'      => S::list( S::slot() ),
				// Without from: today, as GET /slots.
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'slot' ), self::appointments()->slots( $actor, $in['service'], isset( $in['staff'] ) ? (int) $in['staff'] : null, $in['from'] ?? wp_date( 'Y-m-d' ), $in['to'] ?? $in['from'] ?? wp_date( 'Y-m-d' ), $in['appointment'] ?? null ) ),
			),
			'kwazi/book-appointment'         => array(
				'label'       => __( 'Book an appointment', 'kwazi' ),
				'description' => __( 'Books an appointment for a contact at a free start time from kwazi/get-available-slots. Without staff the least busy free staff member gets it. If the time was taken meanwhile, the error lists the nearest free times.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'contact'       => S::id(),
						'service'       => S::id(),
						'staff'         => array( 'type' => array( 'integer', 'null' ) ),
						'starts_at'     => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'ISO 8601 with a time zone, e.g. 2026-10-19T08:00:00Z.',
						),
						'notes'         => S::string( 2000 ),
						'outside_hours' => array(
							'type'        => 'boolean',
							'description' => 'Book outside working hours on purpose (never over another appointment).',
						),
						'location_type' => array(
							'type' => 'string',
							'enum' => Service::LOCATIONS,
						),
						'location'      => S::string( 255 ),
						'meeting_url'   => S::string( 2048 ),
						'status'        => array(
							'type' => 'string',
							'enum' => array( 'confirmed', 'pending' ),
						),
						'notify'        => array(
							'type'        => 'boolean',
							'description' => 'Mail the client (default true); false books without a mail.',
						),
					),
					array( 'contact', 'service', 'starts_at' )
				),
				'output'      => S::appointment(),
				'run'         => static function ( array $in, Actor $actor ) {
					$appointment = self::appointments()->book( $actor, $in );
					return Json::appointment( self::appointments()->get( $actor, $appointment->uuid ) );
				},
			),
			'kwazi/get-appointment'          => array(
				'label'       => __( 'Get an appointment', 'kwazi' ),
				'description' => __( 'Returns one appointment with its service, staff member, client (name, email, phone), time, place and status.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->get( $actor, $in['id'] ) ),
			),
			'kwazi/cancel-appointment'       => array(
				'label'       => __( 'Cancel an appointment', 'kwazi' ),
				'description' => __( 'Cancels an appointment that is pending or confirmed. The client gets an email (and a calendar cancellation); the reason is internal and never sent to the client. It cannot be undone: book again if needed.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'destructive' => true,
				'input'       => S::input( $id + array( 'reason' => S::string( 500 ) ), array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->cancel( $actor, $in['id'], $in['reason'] ?? null ) ),
			),
			'kwazi/change-appointment-place' => array(
				'label'       => __( 'Change where an appointment takes place', 'kwazi' ),
				'description' => __( 'Changes the place of a pending or confirmed appointment: location_type in_person (location = address; empty = the address of the service), client (location = the client\'s address, required), phone (the client\'s phone number) or online (meeting_url, http/https; empty = the staff member\'s link). The client gets an email with the new place, a calendar file once confirmed and a new manage link.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'location_type' => array(
							'type' => 'string',
							'enum' => Service::LOCATIONS,
						),
						'location'      => S::string( 255 ),
						'meeting_url'   => S::string( 2048 ),
					),
					array( 'id', 'location_type' )
				),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->change_place( $actor, $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/reschedule-appointment'   => array(
				'label'       => __( 'Move an appointment', 'kwazi' ),
				'description' => __( 'Moves an appointment to another free time (starts_at, ISO 8601 with time zone; see kwazi/get-available-slots) and optionally another staff member (user id). outside_hours: true allows a time outside working hours, never over another appointment. The client gets an email with the new time and a new manage link.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'starts_at'     => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'staff'         => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'outside_hours' => array( 'type' => 'boolean' ),
					),
					array( 'id', 'starts_at' )
				),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->reschedule( $actor, $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/get-booking-embed'        => array(
				'label'       => __( 'Get the embed codes of the booking widget', 'kwazi' ),
				'description' => __( 'Returns a shortcode and block markup for the booking widget (all services bookable online, or only one service and/or one staff member) the pages that already show a booking widget (used_on) and the booking page on its own (booking_page: its address, or null while it is off). Visitors cannot book online yet when used_on is empty and booking_page is null. Put it on a page with kwazi/embed-booking-in-page.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $widget ),
				'output'      => S::object(
					array(
						'shortcode'    => S::string(),
						'block'        => S::string(),
						'used_on'      => array(
							'type'        => 'array',
							'description' => 'Pages that already show a booking widget (drafts only for who may edit them).',
						),
						'booking_page' => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'Address of the booking page on its own (Settings → Portal), or null while it is off.',
						),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->widget_embed()->embed( $actor, $in['service'] ?? null, $in['staff'] ?? null ),
			),
			'kwazi/embed-booking-in-page'    => array(
				'label'       => __( 'Put the booking widget on a page', 'kwazi' ),
				'description' => __( 'Adds the booking widget at the end of an existing page or post (page_id), or creates a new page with it (new_page_title). A new page is always a draft: tell the user to review and publish it (edit_url). Only works for pages the user may edit.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					$widget + array(
						'page_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'new_page_title' => S::string( 190 ),
					)
				),
				'output'      => S::object(
					array(
						'page_id'  => array( 'type' => 'integer' ),
						'status'   => S::string(),
						'edit_url' => S::string(),
						'created'  => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->widget_embed()->embed_in_page( $actor, $in['service'] ?? null, $in['staff'] ?? null, $in['page_id'] ?? null, $in['new_page_title'] ?? null ),
			),
			'kwazi/find-appointments'        => array(
				'label'       => __( 'Find appointments', 'kwazi' ),
				'description' => __( 'Lists appointments with their client: in a period of local days (from, to; at most 62 days) and/or of one contact (contact id), by start time; or everything changed since a moment (updated_since) in pages of `limit` with a `next_cursor`; or statuses alone, from now on (e.g. every request waiting for confirmation: status pending). Optionally one staff member (user id) and statuses (pending, confirmed, declined, cancelled, completed, no_show). With "only own" visibility a staff member only gets their own calendar.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'from'          => $date,
						'to'            => $date,
						'staff'         => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'status'        => S::list(
							array(
								'type' => 'string',
								'enum' => Appointment::STATUSES,
							)
						),
						'contact'       => S::id(),
						'updated_since' => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'limit'         => S::limit(),
						'cursor'        => S::string( 64 ),
					)
				),
				'output'      => S::page( S::appointment() ),
				'run'         => static function ( array $in, Actor $actor ) {
					if ( isset( $in['updated_since'] ) ) {
						$in['updated_since'] = Rest::utc( $in['updated_since'] );
					}
					return Json::page( self::appointments()->find( $actor, $in ), array( Json::class, 'appointment' ) );
				},
			),
			'kwazi/get-overview'             => array(
				'label'       => __( 'Get the overview', 'kwazi' ),
				'description' => __( 'Returns what is going on: today\'s appointments (how many are still to come), the requests waiting for confirmation (soonest 5 and the total), new contacts and form submissions of the last 7 days, and the 10 newest timeline entries with their contact. Only what the user may see. Use it to answer "what is on today?" or "anything new?".', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::overview(),
				'run'         => static fn( array $in, Actor $actor ) => Json::overview( Plugin::services()->overview()->get( $actor, time() ) ),
			),
			'kwazi/get-calendar'             => array(
				'label'       => __( 'Get the calendar', 'kwazi' ),
				'description' => __( 'Returns per staff member the working hours of each day (after time off, closures and extra hours) and the appointments that are not cancelled or declined, for local days from..to (at most 62 days). Use it to see who is free or busy on a day.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'from'  => $date,
						'to'    => $date,
						'staff' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					array( 'from' )
				),
				'output'      => S::object(
					array(
						'timezone'     => array(
							'type'        => 'string',
							'description' => 'Time zone of the business; the hours of staff are in it.',
						),
						'staff'        => array(
							'type'        => 'array',
							'description' => 'user_id, name and days: { "Y-m-d": [ [ "09:00", "12:00" ], … ] }.',
						),
						'appointments' => S::list( S::appointment() ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ): array {
					$calendar = self::appointments()->calendar( $actor, $in['from'], $in['to'] ?? $in['from'], $in['staff'] ?? null );
					return array(
						'timezone'     => wp_timezone_string(),
						'staff'        => $calendar['staff'],
						'appointments' => array_map( array( Json::class, 'appointment' ), $calendar['appointments'] ),
					);
				},
			),
			'kwazi/confirm-appointment'      => array(
				'label'       => __( 'Confirm an appointment request', 'kwazi' ),
				'description' => __( 'Confirms an appointment that waits for confirmation (status pending). The client gets an email with a calendar file and a link to cancel or move. An online appointment needs a meeting link: give meeting_url (http/https) when neither the appointment nor the staff member has one, else the error meeting_url: required.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'input'       => S::input( $id + array( 'meeting_url' => S::string( 2048 ) ), array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->confirm( $actor, $in['id'], $in['meeting_url'] ?? null ) ),
			),
			'kwazi/decline-appointment'      => array(
				'label'       => __( 'Decline an appointment request', 'kwazi' ),
				'description' => __( 'Declines an appointment that waits for confirmation. The time is free again and the client gets an email; the reason is internal and never sent to the client.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'destructive' => true,
				'input'       => S::input( $id + array( 'reason' => S::string( 500 ) ), array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->decline( $actor, $in['id'], $in['reason'] ?? null ) ),
			),
			'kwazi/complete-appointment'     => array(
				'label'       => __( 'Mark an appointment as completed', 'kwazi' ),
				'description' => __( 'Marks an appointment that has started as completed. No email is sent.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->complete( $actor, $in['id'] ) ),
			),
			'kwazi/mark-no-show'             => array(
				'label'       => __( 'Mark an appointment as no-show', 'kwazi' ),
				'description' => __( 'Marks that the client did not come to an appointment that has started. No email is sent.', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->no_show( $actor, $in['id'] ) ),
			),
			'kwazi/update-appointment-note'  => array(
				'label'       => __( 'Update the note of an appointment', 'kwazi' ),
				'description' => __( 'Replaces the internal note of an appointment (for the team only, never shown to the client).', 'kwazi' ),
				'capability'  => Capability::MANAGE_BOOKINGS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id + array( 'notes' => S::string( 2000 ) ), array( 'id', 'notes' ) ),
				'output'      => S::appointment(),
				'run'         => static fn( array $in, Actor $actor ) => Json::appointment( self::appointments()->note( $actor, $in['id'], $in['notes'] ) ),
			),
			'kwazi/get-booking-settings'     => array(
				'label'       => __( 'Get the booking settings', 'kwazi' ),
				'description' => __( 'Returns the booking settings: grid of start times, notice and horizon for visitors, how long before the start a visitor may still cancel, reminders, terms and the default form for the details step. The business details are in kwazi/get-general-settings.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::booking_settings(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->booking_setup()->get( $actor ),
			),
			'kwazi/update-booking-settings'  => array(
				'label'       => __( 'Update the booking settings', 'kwazi' ),
				'description' => __( 'Changes the booking settings that are given; anything left out stays. A service can set its own notice, horizon and form instead. Business details are changed with kwazi/update-general-settings.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::booking_settings( true ),
				'output'      => S::booking_settings(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->booking_setup()->update( $actor, $in ),
			),
		);
	}

	/**
	 * Services.
	 */
	private static function catalog(): ServiceCatalog {
		return Plugin::services()->booking_services();
	}

	/**
	 * Schedules.
	 */
	private static function schedules(): ScheduleService {
		return Plugin::services()->schedules();
	}

	/**
	 * Appointments.
	 */
	private static function appointments(): AppointmentService {
		return Plugin::services()->appointments();
	}
}
