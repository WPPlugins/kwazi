<?php
/**
 * Working hours, time off, closures of the business and meeting links. A staff member manages their
 * own, a manager everyone's and the business's (V2). With "only own", a colleague's schedule is not found.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\MailFailedException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule use cases.
 */
final class ScheduleService {

	/**
	 * Kwazi's three roles (docs/specs/team-rollen.md).
	 */
	public const ACCESS = array( 'site_admin', 'kwazi_admin', 'staff' );

	private const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

	/**
	 * Wires the service.
	 *
	 * @param ScheduleRepository    $schedules   Storage.
	 * @param ServiceRepository     $services    Services, for who does what.
	 * @param StaffDirectory        $staff        Staff names.
	 * @param Permissions           $permissions  Permission checks.
	 * @param Events                $events       Event bus.
	 * @param StaffAccounts         $accounts     User accounts, for inviting (V7).
	 * @param AppointmentRepository $appointments Appointments, to count what falls in time off.
	 * @param \DateTimeZone         $timezone     Time zone of the business.
	 * @param InvitationStore       $invitations  Pending invitations (docs/specs/team-rollen.md).
	 */
	public function __construct(
		private readonly ScheduleRepository $schedules,
		private readonly ServiceRepository $services,
		private readonly StaffDirectory $staff,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly StaffAccounts $accounts,
		private readonly AppointmentRepository $appointments,
		private readonly \DateTimeZone $timezone,
		private readonly InvitationStore $invitations
	) {
	}

	/**
	 * Invites a staff member (V7): a new user with the role Kwazi staff, or the role added to the
	 * existing user with that email address. Never another role, and no password through Kwazi.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm and WordPress' create_users,
	 *                                    plus promote_user for that user when the address exists.
	 * @param array<string, mixed> $data  name, email.
	 * @return array{user_id: int, created: bool, mail_sent: bool|null} mail_sent: null when no mail was needed (B93).
	 *
	 * @throws ForbiddenException  Missing rights.
	 * @throws ValidationException Invalid name or email.
	 */
	public function invite( Actor $actor, array $data ): array {
		ForbiddenException::unless_in_person( $actor, 'invite_staff' );
		$this->require( $actor, Capability::MANAGE_CRM );
		$errors = array();
		foreach ( array_diff( array_keys( $data ), array( 'name', 'email', 'role' ) ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		$name  = '';
		$email = '';
		try {
			$name = Input::line( $data['name'] ?? '', 100 );
		} catch ( \InvalidArgumentException $e ) {
			$errors['name'] = $e->getMessage();
		}
		if ( '' === $name && ! isset( $errors['name'] ) ) {
			$errors['name'] = 'required';
		}
		try {
			$email = Input::email( $data['email'] ?? '' );
		} catch ( \InvalidArgumentException $e ) {
			$errors['email'] = $e->getMessage();
		}
		if ( '' === $email && ! isset( $errors['email'] ) ) {
			$errors['email'] = 'required';
		}
		$role = $data['role'] ?? 'staff';
		if ( ! in_array( $role, self::ACCESS, true ) ) {
			$errors['role'] = 'invalid';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		// Checked before the address is looked up: whoever may not create users gets the same answer
		// for every address, so this cannot be used to find out who has an account on the site.
		// Kwazi follows WordPress' own user rights, as on the Users screen (wp.org review 2026-12-01).
		$actor_id = (int) $actor->user_id;
		if ( ! $this->accounts->may_create( $actor_id ) ) {
			ForbiddenException::raise( 'create_users' );
		}
		if ( ! in_array( $role, $this->givable( $actor, null ), true ) ) {
			ForbiddenException::raise( 'role' );
		}
		$existing = $this->accounts->by_email( $email );
		$sent     = null;
		if ( null === $existing ) {
			$user_id = $this->accounts->create( $name, $email, $actor->user_id );
			if ( 'staff' !== $role ) {
				$this->accounts->set_access( $user_id, $role );
			}
			$sent = $this->accounts->invite_account( $user_id, $actor->user_id );
		} else {
			if ( ! $this->accounts->may_promote( $actor_id, $existing ) ) {
				ForbiddenException::raise( 'promote_user' );
			}
			// Already on the team: their role stays (change it with set_role()).
			if ( null === $this->accounts->access( $existing ) ) {
				$this->accounts->set_access( $existing, $role );
			}
			$user_id = $existing;
		}//end if
		$this->events->dispatch( 'staff_invited', array( $user_id, null === $existing, $actor ) );
		return array(
			'user_id'   => $user_id,
			'created'   => null === $existing,
			'mail_sent' => $sent,
		);
	}

	/**
	 * Sends a waiting invitation again with a new link (B93); the earlier link stops working and the
	 * seven days start again.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm, WordPress' create_users and the right to
	 *                      give the invitation's role.
	 * @param string $id    Public id of the invitation.
	 *
	 * @throws NotFoundException   Unknown invitation.
	 * @throws MailFailedException The mail did not leave.
	 */
	public function resend_invitation( Actor $actor, string $id ): void {
		ForbiddenException::unless_in_person( $actor, 'invite_staff' );
		$this->require( $actor, Capability::MANAGE_CRM );
		foreach ( $this->invitations->all() as $invitation ) {
			if ( $invitation->id !== $id ) {
				continue;
			}
			if ( ! $this->accounts->may_create( (int) $actor->user_id ) ) {
				ForbiddenException::raise( 'create_users' );
			}
			if ( ! in_array( $invitation->role, $this->givable( $actor, null ), true ) ) {
				ForbiddenException::raise( 'role' );
			}
			// Whoever sends it again now stands behind it: accepting checks their rights.
			$key = str_replace( '-', '', Uuid::v4() . Uuid::v4() );
			$this->invitations->save( new Invitation( $invitation->id, $invitation->name, $invitation->email, $invitation->role, (int) $actor->user_id, hash( 'sha256', $key ), time() + Invitation::DAYS * 86400 ) );
			if ( ! $this->accounts->send_invitation( $invitation->email, $invitation->name, (int) $actor->user_id, $key ) ) {
				MailFailedException::raise();
			}
			$this->events->dispatch( 'staff_invitation_resent', array( 0, $invitation->email, $actor ) );
			return;
		}
		NotFoundException::raise( 'invitation' );
	}

	/**
	 * Mails a new account that never signed in the link to choose a password again (B93).
	 *
	 * @param Actor $actor   Actor; needs kwazi_manage_crm and WordPress' promote_user for that user.
	 * @param int   $user_id Invited user.
	 *
	 * @throws NotFoundException   Not an account that waits for its first login.
	 * @throws MailFailedException The mail did not leave.
	 */
	public function resend_account_invitation( Actor $actor, int $user_id ): void {
		ForbiddenException::unless_in_person( $actor, 'invite_staff' );
		$this->require( $actor, Capability::MANAGE_CRM );
		if ( ! $this->accounts->may_promote( (int) $actor->user_id, $user_id ) ) {
			ForbiddenException::raise( 'promote_user' );
		}
		if ( ! $this->accounts->invited( $user_id ) ) {
			NotFoundException::raise( 'invitation' );
		}
		if ( ! $this->accounts->invite_account( $user_id, $actor->user_id ) ) {
			MailFailedException::raise();
		}
		$this->events->dispatch( 'staff_invitation_resent', array( $user_id, '', $actor ) );
	}

	/**
	 * The staff members the actor may see, with hours, services and meeting link.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array<int, array{user_id: int, name: string, hours: array<int, array<int, array{0: string, 1: string}>>, services: string[], meeting_url: string, client_replies: bool, role: string, sees: string, invited: bool}>
	 */
	public function team( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$services = $this->services->all( true );
		$out      = array();
		foreach ( $this->staff->names() as $user_id => $name ) {
			if ( ! $this->sees( $actor, $user_id ) ) {
				continue;
			}
			$member = Actor::user( $user_id, 'app' );
			$out[]  = array(
				'user_id'            => $user_id,
				'name'               => $name,
				'hours'              => $this->schedules->hours( $user_id ),
				'services'           => array_values( array_map( static fn( Service $s ) => $s->uuid, array_filter( $services, static fn( Service $s ) => null === $s->archived_at && in_array( $user_id, $s->staff, true ) ) ) ),
				'meeting_url'        => $this->schedules->meeting_url( $user_id ),
				'client_replies'     => '' !== $this->schedules->reply_address( $user_id ),
				'role'               => $this->permissions->can( $member, Capability::MANAGE_CRM ) ? 'manager' : 'staff',
				'sees'               => $this->permissions->sees_all_contacts( $member ) ? 'all' : 'own',
				'invited'            => $this->accounts->invited( $user_id ),
				// The first WordPress user is often called "admin": the screen asks for a real name.
				'name_is_login'      => $this->accounts->name_is_login( $user_id ),
				'can_rename'         => $this->may_rename( $actor, $user_id ),
				'access'             => $this->accounts->access( $user_id ) ?? 'staff',
				'roles_you_can_give' => $this->givable( $actor, $user_id ),
				'can_remove'         => $this->may_remove( $actor, $user_id ),
				'can_edit_link'      => $this->may_link( $actor, $user_id ),
			);
		}//end foreach
		return $out;
	}

	/**
	 * Weekly hours of a staff member.
	 *
	 * @param Actor $actor   Actor; needs kwazi_view_contacts.
	 * @param int   $user_id Staff member.
	 * @return array<int, array<int, array{0: string, 1: string}>>
	 */
	public function hours( Actor $actor, int $user_id ): array {
		$this->visible( $actor, $user_id );
		return $this->schedules->hours( $user_id );
	}

	/**
	 * Replaces the weekly hours: per ISO weekday (1 = Monday) a list of [start, end] blocks.
	 *
	 * @param Actor               $actor   Actor; the staff member themselves (kwazi_manage_bookings) or kwazi_manage_crm.
	 * @param int                 $user_id Staff member.
	 * @param array<mixed, mixed> $hours   Blocks per weekday; missing days have no hours.
	 * @return array<int, array<int, array{0: string, 1: string}>>
	 */
	public function set_hours( Actor $actor, int $user_id, array $hours ): array {
		$this->may_edit( $actor, $user_id );
		$clean  = array_fill_keys( range( 1, 7 ), array() );
		$errors = array();
		foreach ( $hours as $day => $blocks ) {
			$weekday = is_int( $day ) || ctype_digit( $day ) ? (int) $day : 0;
			if ( $weekday < 1 || $weekday > 7 || ! is_array( $blocks ) || ! array_is_list( $blocks ) || count( $blocks ) > 6 ) {
				$errors[ 'hours.' . $day ] = 'invalid';
				continue;
			}
			foreach ( $blocks as $index => $block ) {
				$valid = is_array( $block ) && 2 === count( $block ) && array_is_list( $block )
					&& is_string( $block[0] ) && is_string( $block[1] )
					&& 1 === preg_match( self::TIME, $block[0] ) && 1 === preg_match( self::TIME, $block[1] ) && $block[0] < $block[1];
				if ( ! $valid ) {
					$errors[ "hours.$weekday.$index" ] = 'invalid_time';
					continue;
				}
				$clean[ $weekday ][] = array( $block[0], $block[1] );
			}
			sort( $clean[ $weekday ] );
			$count = count( $clean[ $weekday ] );
			for ( $i = 1; $i < $count; $i++ ) {
				if ( $clean[ $weekday ][ $i ][0] < $clean[ $weekday ][ $i - 1 ][1] ) {
					$errors[ "hours.$weekday" ] = 'overlap';
				}
			}
		}//end foreach
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$this->schedules->set_hours( $user_id, $clean );
		$this->events->dispatch( 'staff_hours_updated', array( $user_id, $actor ) );
		return $this->schedules->hours( $user_id );
	}

	/**
	 * Exceptions of a staff member, or the closures of the business when null.
	 *
	 * @param Actor    $actor   Actor; needs kwazi_view_contacts.
	 * @param int|null $user_id Staff member or null.
	 * @return ScheduleException[]
	 */
	public function exceptions( Actor $actor, ?int $user_id ): array {
		if ( null === $user_id ) {
			$this->require( $actor, Capability::VIEW_CONTACTS );
		} else {
			$this->visible( $actor, $user_id );
		}
		$exceptions = $this->schedules->exceptions_of( $user_id );
		foreach ( $exceptions as $exception ) {
			$exception->appointments = $this->affected( $actor, $exception );
		}
		return $exceptions;
	}

	/**
	 * How many active appointments fall in time off or a closure (whole days, or the hours given
	 * on each day). For a closure, "only own" counts only the actor's own appointments.
	 *
	 * @param Actor             $actor     Reader.
	 * @param ScheduleException $exception Exception.
	 */
	private function affected( Actor $actor, ScheduleException $exception ): int {
		if ( 'closed' !== $exception->type ) {
			return 0;
		}
		$staff = $exception->user_id ?? ( $this->permissions->sees_all_contacts( $actor ) ? null : (int) $actor->user_id );
		$from  = new \DateTimeImmutable( $exception->date_from . ' 00:00', $this->timezone );
		$to    = ( new \DateTimeImmutable( $exception->date_to . ' 00:00', $this->timezone ) )->modify( '+1 day' );
		$query = array(
			'from'   => $from->getTimestamp(),
			'to'     => $to->getTimestamp() - 1,
			'status' => Appointment::BUSY,
		);
		if ( null !== $staff ) {
			$query['staff'] = $staff;
		}
		$count = 0;
		foreach ( $this->appointments->find( $query ) as $appointment ) {
			if ( null === $exception->start || null === $exception->end ) {
				++$count;
				continue;
			}
			// Hours on the day the appointment starts, in local time.
			$start = ( new \DateTimeImmutable( $appointment->starts_at, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $this->timezone );
			$end   = ( new \DateTimeImmutable( $appointment->ends_at, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $this->timezone );
			$day   = $start->format( 'Y-m-d' );
			$off   = new \DateTimeImmutable( $day . ' ' . $exception->start, $this->timezone );
			$back  = new \DateTimeImmutable( $day . ' ' . $exception->end, $this->timezone );
			if ( $start < $back && $end > $off ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Adds time off or extra hours for a staff member, or a closure of the business (null).
	 *
	 * @param Actor                $actor   Actor; for themselves kwazi_manage_bookings, else kwazi_manage_crm.
	 * @param int|null             $user_id Staff member or null.
	 * @param array<string, mixed> $data    date_from, date_to, start, end, type, label.
	 */
	public function add_exception( Actor $actor, ?int $user_id, array $data ): ScheduleException {
		if ( null === $user_id ) {
			$this->require( $actor, Capability::MANAGE_CRM );
		} else {
			$this->may_edit( $actor, $user_id );
		}
		$errors = array();
		foreach ( array_diff( array_keys( $data ), array( 'date_from', 'date_to', 'start', 'end', 'type', 'label' ) ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		$from = self::date( $data['date_from'] ?? null );
		$to   = array_key_exists( 'date_to', $data ) && null !== $data['date_to'] && '' !== $data['date_to'] ? self::date( $data['date_to'] ) : $from;
		if ( null === $from ) {
			$errors['date_from'] = 'invalid_date';
		}
		if ( null === $to || ( null !== $from && ( $to < $from || ( new \DateTimeImmutable( $from ) )->diff( new \DateTimeImmutable( $to ) )->days > 366 ) ) ) {
			$errors['date_to'] = 'invalid_date';
		}
		$start = $data['start'] ?? null;
		$end   = $data['end'] ?? null;
		if ( ( null === $start ) !== ( null === $end )
			|| ( null !== $start && ( ! is_string( $start ) || ! is_string( $end ) || 1 !== preg_match( self::TIME, $start ) || 1 !== preg_match( self::TIME, $end ) || $start >= $end ) ) ) {
			$errors['start'] = 'invalid_time';
		}
		$type = $data['type'] ?? null;
		if ( ! in_array( $type, ScheduleException::TYPES, true ) ) {
			$errors['type'] = 'invalid_option';
		} elseif ( 'extra' === $type && null === $start ) {
			$errors['start'] = 'required';
		}
		try {
			$label = Input::line( $data['label'] ?? '', 190 );
		} catch ( \InvalidArgumentException $e ) {
			$errors['label'] = $e->getMessage();
			$label           = '';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$exception = new ScheduleException( (string) $from, (string) $to, $start, $end, (string) $type, $user_id, $label, Uuid::v7() );
		$this->schedules->add_exception( $exception );
		$this->events->dispatch( 'schedule_exception_added', array( $exception, $actor ) );
		$exception->appointments = $this->affected( $actor, $exception );
		return $exception;
	}

	/**
	 * Removes an exception.
	 *
	 * @param Actor  $actor Actor; like add_exception().
	 * @param string $uuid  Public id.
	 */
	public function delete_exception( Actor $actor, string $uuid ): void {
		$exception = $this->schedules->exception( $uuid );
		if ( null === $exception || ( null !== $exception->user_id && ! $this->sees( $actor, $exception->user_id ) ) ) {
			NotFoundException::raise( 'exception' );
		}
		if ( null === $exception->user_id ) {
			$this->require( $actor, Capability::MANAGE_CRM );
		} else {
			$this->may_edit( $actor, $exception->user_id );
		}
		$this->schedules->delete_exception( $uuid );
		$this->events->dispatch( 'schedule_exception_deleted', array( $exception, $actor ) );
	}

	/**
	 * Sets or clears the fixed meeting link (http or https only).
	 *
	 * @param Actor  $actor   Actor; like set_hours().
	 * @param int    $user_id Staff member.
	 * @param string $url     Link or ''.
	 */
	public function set_meeting_url( Actor $actor, int $user_id, string $url ): string {
		$this->may_set_link( $actor, $user_id );
		try {
			$url = Input::url( $url, Appointment::MEETING_URL_MAX );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'meeting_url' => $e->getMessage() ) );
		}
		$changed = $this->schedules->meeting_url( $user_id ) !== $url;
		$this->schedules->set_meeting_url( $user_id, $url );
		if ( $changed ) {
			$this->events->dispatch( 'staff_updated', array( $user_id, array( 'meeting_url' ), $actor ) );
		}
		return $url;
	}

	/**
	 * Replaces the services a staff member does.
	 *
	 * @param Actor        $actor   Actor; needs kwazi_manage_crm.
	 * @param int          $user_id Staff member.
	 * @param array<mixed> $uuids   Public service ids (anything else is refused).
	 */
	public function set_services( Actor $actor, int $user_id, array $uuids ): void {
		$this->require( $actor, Capability::MANAGE_CRM );
		$this->visible( $actor, $user_id );
		$this->store_services( $actor, $user_id, $this->service_ids( $uuids ) );
	}

	/**
	 * Internal ids of public service ids.
	 *
	 * @param array<mixed> $uuids Public service ids.
	 * @return int[]
	 *
	 * @throws ValidationException Not a service (services: invalid_option).
	 */
	private function service_ids( array $uuids ): array {
		$ids = array();
		foreach ( $uuids as $uuid ) {
			$service = is_string( $uuid ) ? $this->services->by_uuid( $uuid ) : null;
			if ( null === $service ) {
				ValidationException::raise( array( 'services' => 'invalid_option' ) );
			}
			$ids[] = (int) $service->id;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Saves the services of a staff member, with the event. Callers check permissions and input.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 * @param int[] $ids     Internal service ids.
	 */
	private function store_services( Actor $actor, int $user_id, array $ids ): void {
		$this->services->set_services_of( $user_id, $ids );
		$this->events->dispatch( 'staff_services_updated', array( $user_id, $actor ) );
	}

	/**
	 * Changes the meeting link and/or the services of a staff member and returns them as in team().
	 *
	 * @param Actor                $actor   Actor; meeting link like set_hours(), services kwazi_manage_crm.
	 * @param int                  $user_id Staff member.
	 * @param array<string, mixed> $data    meeting_url, services (public ids).
	 * @return array{user_id: int, name: string, hours: array<int, array<int, array{0: string, 1: string}>>, services: string[], meeting_url: string}
	 */
	public function update_staff( Actor $actor, int $user_id, array $data ): array {
		// The name changes a WordPress account: only in Kwazi itself, through rename() (wp.org review 2026-12-01).
		$extra = array_diff( array_keys( $data ), array( 'meeting_url', 'services', 'client_replies' ) );
		if ( array() !== $extra ) {
			ValidationException::raise( array_fill_keys( array_map( 'strval', $extra ), 'unknown_field' ) );
		}
		// Every check before the first write, so a refused request changes nothing.
		$ids = null;
		$url = null;
		if ( array_key_exists( 'services', $data ) ) {
			$this->require( $actor, Capability::MANAGE_CRM );
			$this->visible( $actor, $user_id );
			if ( ! is_array( $data['services'] ) ) {
				ValidationException::raise( array( 'services' => 'invalid' ) );
			}
			$ids = $this->service_ids( $data['services'] );
		}
		if ( array_key_exists( 'meeting_url', $data ) ) {
			$this->may_set_link( $actor, $user_id );
			try {
				// Null clears the link like ''; a number or a list is not a link.
				$url = Input::url( null === $data['meeting_url'] || is_string( $data['meeting_url'] ) ? $data['meeting_url'] : array(), Appointment::MEETING_URL_MAX );
			} catch ( \InvalidArgumentException $e ) {
				ValidationException::raise( array( 'meeting_url' => $e->getMessage() ) );
			}
		}
		$replies = null;
		if ( array_key_exists( 'client_replies', $data ) ) {
			// It shows their own address to clients: only they decide (B62, Boyd 2026-10-29).
			if ( $actor->user_id !== $user_id ) {
				ForbiddenException::raise( 'client_replies' );
			}
			if ( ! is_bool( $data['client_replies'] ) ) {
				ValidationException::raise( array( 'client_replies' => 'invalid' ) );
			}
			$replies = $data['client_replies'];
		}
		// The link reaches clients: who changed it goes in the audit log (which fields, never the values).
		$changed = null !== $url && $this->schedules->meeting_url( $user_id ) !== $url ? array( 'meeting_url' ) : array();
		if ( null !== $ids ) {
			$this->store_services( $actor, $user_id, $ids );
		}
		if ( null !== $replies ) {
			$this->schedules->set_client_replies( $user_id, $replies );
		}
		if ( null !== $url ) {
			$this->schedules->set_meeting_url( $user_id, $url );
		}
		if ( array() !== $changed ) {
			$this->events->dispatch( 'staff_updated', array( $user_id, $changed, $actor ) );
		}
		$this->visible( $actor, $user_id );
		return array_values( array_filter( $this->team( $actor ), static fn( array $m ) => $m['user_id'] === $user_id ) )[0];
	}

	/**
	 * A new name clients and colleagues see (emails, booking calendar, the app). It is the WordPress
	 * display name, so only a person in Kwazi itself changes it, also their own, and only with
	 * WordPress' edit_user for that account (wp.org review 2026-12-01).
	 *
	 * @param Actor $actor   Actor; in person, edit_user, and kwazi_manage_bookings (own) or kwazi_manage_crm.
	 * @param int   $user_id Staff member.
	 * @param mixed $name    New name: 1 to 100 characters, markup removed.
	 * @return array<string, mixed> The member, as in team().
	 *
	 * @throws ForbiddenException  Not in person, or missing rights.
	 * @throws ValidationException Empty or too long (name: invalid).
	 */
	public function rename( Actor $actor, int $user_id, mixed $name ): array {
		$clean = $this->valid_name( $actor, $user_id, $name );
		if ( ( $this->staff->names()[ $user_id ] ?? null ) !== $clean ) {
			$this->accounts->rename( $user_id, $clean );
			$this->events->dispatch( 'staff_updated', array( $user_id, array( 'name' ), $actor ) );
		}
		return array_values( array_filter( $this->team( $actor ), static fn( array $m ) => $m['user_id'] === $user_id ) )[0];
	}

	/**
	 * Hours and exceptions of a staff member around a period, for the SlotEngine (no permission check:
	 * callers decide who may book).
	 *
	 * @param int                               $user_id Staff member.
	 * @param string                            $from    Y-m-d.
	 * @param string                            $to      Y-m-d.
	 * @param array<int, array{0: int, 1: int}> $busy Busy intervals.
	 */
	public function availability( int $user_id, string $from, string $to, array $busy ): StaffAvailability {
		return new StaffAvailability( $this->schedules->hours( $user_id ), $this->schedules->exceptions_between( $user_id, $from, $to ), $busy );
	}

	/**
	 * Meeting link of a staff member (no permission check).
	 *
	 * @param int $user_id Staff member.
	 */
	public function meeting_url( int $user_id ): string {
		return $this->schedules->meeting_url( $user_id );
	}

	/**
	 * Whether the actor may see this staff member's schedule: everyone when all contacts are visible,
	 * else only themselves; never someone who is not staff.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 */
	public function sees( Actor $actor, int $user_id ): bool {
		return $this->permissions->is_staff( $user_id )
			&& ( $this->permissions->sees_all_contacts( $actor ) || $actor->user_id === $user_id );
	}

	/**
	 * Requires that the actor may see the staff member.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 *
	 * @throws NotFoundException Not staff, or hidden from the actor.
	 */
	private function visible( Actor $actor, int $user_id ): void {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		if ( ! $this->sees( $actor, $user_id ) ) {
			NotFoundException::raise( 'staff' );
		}
	}

	/**
	 * Pending invitations, for who manages the team (docs/specs/team-rollen.md).
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return list<array{id: string, name: string, email: string, role: string, expires_at: string}>
	 */
	public function invitations( Actor $actor ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		return array_map(
			static fn( Invitation $i ) => array(
				'id'         => $i->id,
				'name'       => $i->name,
				'email'      => $i->email,
				'role'       => $i->role,
				'expires_at' => gmdate( 'Y-m-d\TH:i:s\Z', $i->expires_at ),
			),
			$this->invitations->all()
		);
	}

	/**
	 * Withdraws a pending invitation; its link stops working.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $id    Public id.
	 *
	 * @throws NotFoundException Unknown invitation.
	 */
	public function revoke_invitation( Actor $actor, string $id ): void {
		ForbiddenException::unless_in_person( $actor, 'invite_staff' );
		$this->require( $actor, Capability::MANAGE_CRM );
		foreach ( $this->invitations->all() as $invitation ) {
			if ( $invitation->id === $id ) {
				$this->invitations->delete( $id );
				$this->events->dispatch( 'staff_invitation_revoked', array( 0, $invitation->email, $actor ) );
				return;
			}
		}
		NotFoundException::raise( 'invitation' );
	}

	/**
	 * Accepts an invitation by its single-use key (the public page). Without an account for the
	 * address one is made with the role; with one, only that account, signed in, takes it.
	 *
	 * @param string   $key      Key from the mail link.
	 * @param int|null $user_id  Who is signed in, or null.
	 * @return array{status: string, user_id?: int}  status invalid, needs_account, sign_in, created or joined.
	 */
	public function accept_invitation( string $key, ?int $user_id ): array {
		$found = null;
		$hash  = hash( 'sha256', $key );
		foreach ( $this->invitations->all() as $invitation ) {
			if ( '' !== $key && hash_equals( $invitation->key_hash, $hash ) ) {
				$found = $invitation;
			}
		}
		// Whoever invited must still be allowed to give this role.
		if ( null === $found || ! in_array( $found->role, $this->givable( Actor::user( $found->invited_by, 'app' ), null ), true ) ) {
			return array( 'status' => 'invalid' );
		}
		$existing = $this->accounts->by_email( $found->email );
		// The public page never makes a website administrator (Boyd 2026-11-24): an invitation as site
		// admin only works for an account that already exists, signed in.
		if ( null === $existing && 'site_admin' === $found->role ) {
			return array( 'status' => 'needs_account' );
		}
		// An invitation from before 1.0.14 (a Kwazi admin could invite then): only with the inviter's
		// WordPress right to make this account, or to give this existing account a role.
		$right = null === $existing
			? $this->accounts->may_create( $found->invited_by )
			: $this->accounts->may_promote( $found->invited_by, $existing );
		if ( ! $right ) {
			return array( 'status' => 'invalid' );
		}
		if ( null === $existing ) {
			$new = $this->accounts->create_accepted( $found->name, $found->email, $found->role );
			$this->invitations->delete( $found->id );
			$this->events->dispatch( 'staff_invitation_accepted', array( $new, true, Actor::user( $new, 'app' ) ) );
			return array(
				'status'  => 'created',
				'user_id' => $new,
			);
		}
		if ( $user_id !== $existing ) {
			return array( 'status' => 'sign_in' );
		}
		// Already on the team: their role stays.
		if ( null === $this->accounts->access( $existing ) ) {
			$this->accounts->set_access( $existing, $found->role );
		}
		$this->invitations->delete( $found->id );
		$this->events->dispatch( 'staff_invitation_accepted', array( $existing, false, Actor::user( $existing, 'app' ) ) );
		return array(
			'status'  => 'joined',
			'user_id' => $existing,
		);
	}

	/**
	 * Gives a team member one of the three roles (docs/specs/team-rollen.md).
	 *
	 * @param Actor $actor   Actor; WordPress' promote_users and promote_user for that account, then
	 *                       strictly per level: a website admin anything, others team members and
	 *                       Kwazi admins only.
	 * @param int   $user_id Team member.
	 * @param mixed $role    site_admin, kwazi_admin or staff.
	 * @return array<string, mixed> The member, as in team().
	 *
	 * @throws ValidationException Unknown role, lowering your own role, the last website admin.
	 * @throws ForbiddenException  Not allowed at this level.
	 */
	public function set_role( Actor $actor, int $user_id, mixed $role ): array {
		ForbiddenException::unless_in_person( $actor, 'staff_role' );
		$this->require( $actor, Capability::MANAGE_CRM );
		$from = $this->on_team( $actor, $user_id );
		if ( ! is_string( $role ) || ! in_array( $role, self::ACCESS, true ) ) {
			ValidationException::raise( array( 'role' => 'invalid' ) );
		}
		if ( $actor->user_id === $user_id && self::rank( $role ) < self::rank( $from ) ) {
			ValidationException::raise( array( 'role' => 'own_role' ) );
		}
		if ( ! in_array( $role, $this->givable( $actor, $user_id ), true ) ) {
			ForbiddenException::raise( 'role' );
		}
		if ( 'site_admin' === $from && 'site_admin' !== $role && $this->accounts->site_admins() <= 1 ) {
			ValidationException::raise( array( 'role' => 'last_site_admin' ) );
		}
		if ( $from !== $role ) {
			$this->accounts->set_access( $user_id, $role );
			$this->events->dispatch( 'staff_role_changed', array( $user_id, $from, $role, $actor ) );
		}
		return array_values( array_filter( $this->team( $actor ), static fn( array $m ) => $m['user_id'] === $user_id ) )[0];
	}

	/**
	 * Removes someone from the team (docs/specs/team-rollen.md): a colleague takes over their contacts,
	 * organizations and appointments; the account is deleted when it has nothing else on the site,
	 * else only its Kwazi role goes.
	 *
	 * @param Actor $actor     Actor; like set_role().
	 * @param int   $user_id   Team member.
	 * @param mixed $successor User id of the colleague who takes over.
	 * @return array{deleted: bool, access_left: bool}
	 *
	 * @throws ValidationException Yourself, an unfit or busy successor, a website admin with content.
	 * @throws ForbiddenException  Not allowed at this level.
	 */
	public function remove( Actor $actor, int $user_id, mixed $successor ): array {
		ForbiddenException::unless_in_person( $actor, 'remove_staff' );
		$this->require( $actor, Capability::MANAGE_CRM );
		$access = $this->on_team( $actor, $user_id );
		if ( $actor->user_id === $user_id ) {
			ValidationException::raise( array( 'user' => 'self' ) );
		}
		if ( ! $this->may_remove( $actor, $user_id ) ) {
			ForbiddenException::raise( 'remove' );
		}
		if ( ! is_int( $successor ) || $successor === $user_id || null === $this->accounts->access( $successor ) || ! $this->sees( $actor, $successor ) ) {
			ValidationException::raise( array( 'successor' => 'invalid' ) );
		}
		// The colleague takes the appointments as they are: none may fall on one of their own.
		$conflicts = array();
		$query     = array(
			'staff'  => $user_id,
			'from'   => time(),
			'to'     => time() + 10 * 366 * 86400,
			'status' => Appointment::BUSY,
		);
		foreach ( $this->appointments->find( $query ) as $appointment ) {
			$start = (int) strtotime( $appointment->starts_at . ' UTC' );
			$end   = (int) strtotime( $appointment->ends_at . ' UTC' );
			if ( array() !== $this->appointments->busy( $successor, $start, $end ) ) {
				$conflicts[] = $appointment->uuid;
			}
		}
		if ( array() !== $conflicts ) {
			ValidationException::with( 'successor', 'busy', array( 'conflicts' => $conflicts ) );
		}
		$delete = $this->accounts->deletable( $user_id, (int) $actor->user_id );
		if ( ! $delete && 'site_admin' === $access ) {
			// A website admin with content keeps the site: that is WordPress' Users screen.
			ValidationException::raise( array( 'user' => 'has_content' ) );
		}
		$name = $this->staff->names( array( $user_id ) )[ $user_id ] ?? '';
		$this->accounts->remove( $user_id, $successor, $delete );
		$this->events->dispatch( 'staff_removed', array( $user_id, $name, $successor, $delete, $actor ) );
		return array(
			'deleted'     => $delete,
			// Another WordPress role (or a right of their own) can still give access to Kwazi: say so.
			'access_left' => ! $delete && $this->permissions->is_staff( $user_id ),
		);
	}

	/**
	 * The roles the actor may give this member (or a new one, for null), strictly per level.
	 *
	 * @param Actor    $actor   Actor.
	 * @param int|null $user_id Member, or null for an invitation.
	 * @return string[]
	 */
	private function givable( Actor $actor, ?int $user_id ): array {
		if ( null === $actor->user_id || ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			return array();
		}
		// Giving a role changes a WordPress account: only with WordPress' own right for it.
		if ( ! $this->permissions->can( $actor, 'promote_users' ) || ( null !== $user_id && ! $this->accounts->may_promote( $actor->user_id, $user_id ) ) ) {
			return array();
		}
		$level  = $this->accounts->access( $actor->user_id );
		$target = null === $user_id ? null : $this->accounts->access( $user_id );
		if ( 'site_admin' === $level ) {
			$roles = self::ACCESS;
		} elseif ( in_array( $level, array( 'site_admin', 'kwazi_admin' ), true ) && 'site_admin' !== $target ) {
			$roles = array( 'kwazi_admin', 'staff' );
		} else {
			return array();
		}
		if ( $user_id === $actor->user_id && null !== $target ) {
			// Never lower your own role.
			$roles = array_filter( $roles, static fn( string $r ) => self::rank( $r ) >= self::rank( $target ) );
		}
		return array_values( $roles );
	}

	/**
	 * Whether the actor may remove this member: never themselves; a website admin only by a website
	 * admin who may delete users, and never the last one.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Member.
	 */
	private function may_remove( Actor $actor, int $user_id ): bool {
		if ( null === $actor->user_id || $actor->user_id === $user_id || ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			return false;
		}
		// Taking the Kwazi role away changes a WordPress account: WordPress' right for that user.
		if ( ! $this->accounts->may_promote( $actor->user_id, $user_id ) ) {
			return false;
		}
		$level  = $this->accounts->access( $actor->user_id );
		$target = $this->accounts->access( $user_id );
		if ( 'site_admin' === $target ) {
			return 'site_admin' === $level && $this->permissions->can( $actor, 'delete_users' ) && $this->accounts->site_admins() > 1;
		}
		return in_array( $level, array( 'site_admin', 'kwazi_admin' ), true );
	}

	/**
	 * The member's role; unknown or invisible users are not found (nothing to tell apart).
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id User id.
	 *
	 * @throws NotFoundException Not on the team, or not visible.
	 */
	private function on_team( Actor $actor, int $user_id ): string {
		$access = $this->accounts->access( $user_id );
		if ( null === $access || ! $this->sees( $actor, $user_id ) ) {
			NotFoundException::raise( 'staff' );
		}
		return $access;
	}

	/**
	 * Order of the roles, lowest first.
	 *
	 * @param string $access Role.
	 */
	private static function rank( string $access ): int {
		return (int) array_search( $access, array( 'staff', 'kwazi_admin', 'site_admin' ), true );
	}

	/**
	 * A new name clients and colleagues see (emails, booking calendar, the app), checked but not saved.
	 *
	 * @param Actor $actor   Actor; like set_hours(), and the platform must let them edit that user.
	 * @param int   $user_id Staff member.
	 * @param mixed $name    New name: 1 to 100 characters, markup removed.
	 *
	 * @throws ValidationException Empty or too long (name: invalid).
	 */
	private function valid_name( Actor $actor, int $user_id, mixed $name ): string {
		// A name changes a WordPress account: only in Kwazi itself, also your own (wp.org review 2026-12-01).
		ForbiddenException::unless_in_person( $actor, 'staff_name' );
		$this->may_edit( $actor, $user_id );
		if ( ! $this->may_rename( $actor, $user_id ) ) {
			ForbiddenException::raise( 'edit_user' );
		}
		$clean = is_string( $name ) ? trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $name ) ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Domain code uses no WordPress functions (B13); a name has no script content to keep out.
		if ( '' === $clean || mb_strlen( $clean ) > 100 ) {
			ValidationException::raise( array( 'name' => 'invalid' ) );
		}
		return $clean;
	}

	/**
	 * Whether the actor may change this member's name.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 */
	private function may_rename( Actor $actor, int $user_id ): bool {
		if ( null === $actor->user_id || ! $this->accounts->may_rename( $actor->user_id, $user_id ) ) {
			return false;
		}
		return ( $actor->user_id === $user_id && $this->permissions->can( $actor, Capability::MANAGE_BOOKINGS ) )
			|| $this->permissions->can( $actor, Capability::MANAGE_CRM );
	}

	/**
	 * Requires that the actor may change this staff member's schedule.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 *
	 * @throws ForbiddenException Not themselves with kwazi_manage_bookings, and no kwazi_manage_crm.
	 */
	private function may_edit( Actor $actor, int $user_id ): void {
		$this->visible( $actor, $user_id );
		$own = null !== $actor->user_id && $actor->user_id === $user_id && $this->permissions->can( $actor, Capability::MANAGE_BOOKINGS );
		if ( ! $own && ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
	}

	/**
	 * Whether the actor may set this staff member's meeting link: as the schedule, but the link of a
	 * website admin only by that person or another website admin (B52, Boyd 2026-10-29).
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 */
	private function may_link( Actor $actor, int $user_id ): bool {
		try {
			$this->may_set_link( $actor, $user_id );
			return true;
		} catch ( ForbiddenException ) {
			return false;
		}
	}

	/**
	 * Requires that the actor may set this staff member's meeting link.
	 *
	 * @param Actor $actor   Actor.
	 * @param int   $user_id Staff member.
	 *
	 * @throws ForbiddenException As may_edit(), or a website admin's link by someone else who is no website admin.
	 */
	private function may_set_link( Actor $actor, int $user_id ): void {
		$this->may_edit( $actor, $user_id );
		if ( $actor->user_id !== $user_id && 'site_admin' === $this->accounts->access( $user_id ) && 'site_admin' !== $this->accounts->access( (int) $actor->user_id ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
	}

	/**
	 * A valid Y-m-d date, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function date( mixed $value ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return $value;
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
