<?php
/**
 * The overview screen in one call: today's appointments, waiting requests, new contacts,
 * submissions and recent activity. Composition only: every part comes from its own service,
 * with that service's rights and visibility ("only own" counts and shows only their own).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Overview;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\AppointmentService;
use Kwazi\Domain\Booking\ServiceCatalog;
use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Submission\SubmissionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview use case.
 */
final class OverviewService {

	/**
	 * Requests listed; the total says how many more there are.
	 */
	public const REQUESTS = 5;

	/**
	 * Entries of recent activity.
	 */
	public const ACTIVITY = 10;

	/**
	 * Days that count as "new" for contacts and submissions.
	 */
	public const DAYS = 7;

	/**
	 * Where new contacts came from: over a month, a week is too short to compare channels.
	 */
	public const SOURCE_DAYS = 30;

	/**
	 * Wires the service.
	 *
	 * @param AppointmentService $appointments Appointments.
	 * @param ContactService     $contacts     Contacts and their timelines.
	 * @param SubmissionService  $submissions  Submissions.
	 * @param ServiceCatalog     $services     Services, to know whether any is reviewed first.
	 * @param \DateTimeZone      $timezone     Time zone of the business ("today").
	 * @param bool               $booking      The Booking app is on.
	 * @param bool               $forms        The Forms app is on.
	 */
	public function __construct(
		private readonly AppointmentService $appointments,
		private readonly ContactService $contacts,
		private readonly SubmissionService $submissions,
		private readonly ServiceCatalog $services,
		private readonly \DateTimeZone $timezone,
		private readonly bool $booking,
		private readonly bool $forms
	) {
	}

	/**
	 * The overview. Parts of an app that is off are null.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $now   Unix time.
	 * @return array{today: array{total: int, upcoming: int, appointments: Appointment[]}|null, requests: array{total: int, appointments: Appointment[], review_services: bool}|null, new_contacts: array{total: int, since: int}, submissions: array{received: int, since: int}|null, activity: \Kwazi\Domain\Activity\Activity[], sources: array{since: int, first: array<int, array{source: string, medium: string, count: int}>, last: array<int, array{source: string, medium: string, count: int}>}}
	 */
	public function get( Actor $actor, int $now ): array {
		$since                = $now - self::DAYS * 86400;
		$query                = new ContactQuery();
		$query->created_since = gmdate( 'Y-m-d H:i:s', $since );
		$query->limit         = 1;
		$new_contacts         = array(
			'total' => (int) $this->contacts->find( $actor, $query )->total,
			'since' => $since,
		);

		$today    = null;
		$requests = null;
		if ( $this->booking ) {
			$day      = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $this->timezone )->format( 'Y-m-d' );
			$list     = $this->appointments->find(
				$actor,
				array(
					'from'   => $day,
					'to'     => $day,
					'status' => AppointmentService::ON_CALENDAR,
				)
			)->items;
			$today    = array(
				'total'        => count( $list ),
				'upcoming'     => count( array_filter( $list, static fn( Appointment $a ) => in_array( $a->status, Appointment::BUSY, true ) && (int) strtotime( $a->starts_at . ' UTC' ) > $now ) ),
				'appointments' => $list,
			);
			$waiting  = $this->appointments->requests( $actor, $now );
			$requests = array(
				'total'           => count( $waiting ),
				'appointments'    => array_slice( $waiting, 0, self::REQUESTS ),
				'review_services' => array() !== array_filter( $this->services->all( $actor ), static fn( $service ) => 'review' === $service->confirmation ),
			);
		}//end if

		$submissions = null;
		if ( $this->forms ) {
			$submissions = array(
				'received' => array_sum( array_column( $this->submissions->counts( $actor, self::DAYS ), 'received' ) ),
				'since'    => $since,
			);
		}

		return array(
			'today'        => $today,
			'requests'     => $requests,
			'new_contacts' => $new_contacts,
			'submissions'  => $submissions,
			'activity'     => $this->contacts->recent_activities( $actor, self::ACTIVITY ),
			'sources'      => array(
				'since' => $now - self::SOURCE_DAYS * 86400,
				'first' => $this->contacts->source_counts( $actor, 'first', gmdate( 'Y-m-d H:i:s', $now - self::SOURCE_DAYS * 86400 ) ),
				'last'  => $this->contacts->source_counts( $actor, 'last', gmdate( 'Y-m-d H:i:s', $now - self::SOURCE_DAYS * 86400 ) ),
			),
		);
	}
}
