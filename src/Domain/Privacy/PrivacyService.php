<?php
/**
 * Personal data requests (GDPR): everything Kwazi holds about an email address, and erasing it.
 * Used by WordPress' privacy tools, REST and abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Privacy;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Audit\AuditStore;
use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\AppointmentRepository;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Contact\Touch;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Import\ImportRepository;
use Kwazi\Domain\Integration\WebhookStore;
use Kwazi\Domain\Marketing\MarketingRepository;
use Kwazi\Domain\Organization\OrganizationRepository;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\EmailHasher;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Submission\SubmissionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export and erasure by email address. Contacts in the trash count too.
 */
final class PrivacyService {

	/**
	 * Wires the service.
	 *
	 * @param ContactRepository      $contacts      Contacts.
	 * @param OrganizationRepository $organizations Organizations.
	 * @param FieldService           $fields        Custom fields.
	 * @param ActivityLog            $activities    Timeline.
	 * @param ImportRepository       $imports       Imports (their files hold personal data).
	 * @param SubmissionRepository   $submissions   Form submissions.
	 * @param Permissions            $permissions   Permission checks.
	 * @param Events                 $events        Event bus.
	 * @param MarketingRepository    $marketing     Blocklist: an erased person stays unsubscribed.
	 * @param EmailHasher            $hasher        Email hashes for the blocklist.
	 * @param AppointmentRepository  $appointments  Appointments.
	 * @param WebhookStore           $webhooks      Webhook deliveries (their bodies hold personal data).
	 * @param AuditStore             $audit         Audit log (its labels name the person).
	 */
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly OrganizationRepository $organizations,
		private readonly FieldService $fields,
		private readonly ActivityLog $activities,
		private readonly ImportRepository $imports,
		private readonly SubmissionRepository $submissions,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly MarketingRepository $marketing,
		private readonly EmailHasher $hasher,
		private readonly AppointmentRepository $appointments,
		private readonly WebhookStore $webhooks,
		private readonly AuditStore $audit
	) {
	}

	/**
	 * Everything Kwazi holds about the person with this email address, or null when there is nobody.
	 * A form that makes no contact still holds the address: those submissions are in it too, also
	 * without a contact (contact is then null), found like erase() finds them.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $email Email address.
	 * @return array{contact: array<string, mixed>|null, organizations: array<int, array<string, mixed>>, activities: array<int, array<string, mixed>>, consents: array<int, array<string, mixed>>, submissions: array<int, array<string, mixed>>, appointments: array<int, array<string, mixed>>}|null
	 */
	public function export( Actor $actor, string $email ): ?array {
		$contact = $this->find( $actor, $email );
		$address = mb_strtolower( trim( $email ) );
		$loose   = false === filter_var( $address, FILTER_VALIDATE_EMAIL ) ? array() : $this->submissions->mentioning( $address );
		// A submission of someone else that names this address (booking for a friend) is theirs, not this person's (GDPR art. 15(4)).
		$own   = null === $contact ? null : (int) $contact->id;
		$loose = array_values( array_filter( $loose, static fn( Submission $s ): bool => null === $s->contact_id || $own === (int) $s->contact_id ) );
		if ( null !== $contact ) {
			return $this->data( $actor, $contact, $loose );
		}
		if ( array() === $loose ) {
			return null;
		}
		// No contact to name in the audit log: the number of submissions instead.
		$this->events->dispatch( 'personal_data_exported', array( count( $loose ), $actor ) );
		return array(
			'contact'       => null,
			'organizations' => array(),
			'activities'    => array(),
			'consents'      => array(),
			'submissions'   => array_map( array( self::class, 'submission' ), $loose ),
			'appointments'  => array(),
		);
	}

	/**
	 * A submission in an export.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string, mixed>
	 */
	private static function submission( Submission $submission ): array {
		return array(
			'form'       => (string) ( $submission->meta['form'] ?? '' ),
			'form_id'    => $submission->form_id,
			'status'     => $submission->status,
			'values'     => $submission->data,
			'page'       => (string) ( $submission->meta['page'] ?? '' ),
			'source'     => $submission->meta['attribution']['last'] ?? $submission->meta['attribution']['first'] ?? null,
			'created_at' => $submission->created_at,
		);
	}

	/**
	 * Everything Kwazi holds about one contact.
	 *
	 * @param Actor        $actor   Actor.
	 * @param Contact      $contact Contact.
	 * @param Submission[] $loose   Submissions with the asked address, linked to the contact or not.
	 * @return array{contact: array<string, mixed>, organizations: array<int, array<string, mixed>>, activities: array<int, array<string, mixed>>, consents: array<int, array<string, mixed>>, submissions: array<int, array<string, mixed>>, appointments: array<int, array<string, mixed>>}
	 */
	private function data( Actor $actor, Contact $contact, array $loose ): array {
		$id = (int) $contact->id;

		$labels = array();
		foreach ( $this->fields->for_entity( Actor::system( 'system' ), 'contact', true ) as $field ) {
			$labels[ $field->field_key ] = $field->label;
		}
		$fields = array();
		foreach ( $this->fields->values_for( 'contact', array( $id ) )[ $id ] ?? array() as $key => $value ) {
			// Labels are not unique: a second one gets its key, so no value disappears (#15).
			$label            = $labels[ $key ] ?? $key;
			$label            = isset( $fields[ $label ] ) ? $label . ' (' . $key . ')' : $label;
			$fields[ $label ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		// An export of personal data is in the audit log (GDPR art. 15), with the public id only.
		$this->events->dispatch( 'personal_data_exported', array( $contact->uuid, $actor ) );

		$links         = $this->organizations->of_contact( $id );
		$organizations = array();
		foreach ( $this->organizations->by_ids( array_column( $links, 'organization_id' ) ) as $organization ) {
			$organizations[ (int) $organization->id ] = $organization->name;
		}

		return array(
			'contact'       => array(
				'id'          => $contact->uuid,
				'first_name'  => $contact->first_name,
				'last_name'   => $contact->last_name,
				'email'       => (string) $contact->email,
				'phone'       => $contact->phone,
				'status'      => $contact->status,
				'marketing'   => $contact->marketing,
				'source'      => $contact->source,
				'tags'        => $contact->tags,
				'fields'      => $fields,
				'attribution' => array_map( static fn( ?Touch $touch ) => $touch?->to_array(), $contact->attribution ),
				'created_at'  => $contact->created_at,
				'updated_at'  => $contact->updated_at,
				'deleted_at'  => $contact->deleted_at,
			),
			'organizations' => array_values(
				array_map(
					static fn( array $link ) => array(
						'name' => $organizations[ $link['organization_id'] ] ?? '',
						'role' => (string) $link['role'],
					),
					$links
				)
			),
			'activities'    => array_map(
				static fn( Activity $activity ) => array(
					'type'       => $activity->type,
					'subject'    => $activity->subject,
					'body'       => $activity->body,
					'details'    => $activity->data,
					'channel'    => $activity->channel,
					'created_at' => $activity->created_at,
				),
				$this->all_activities( $id )
			),
			'consents'      => $this->contacts->consents( $id ),
			'submissions'   => array_map( array( self::class, 'submission' ), $this->submissions_of( $id, $loose ) ),
			'appointments'  => array_map(
				static fn( Appointment $appointment ) => array(
					'service'    => $appointment->service_name,
					'starts_at'  => $appointment->starts_at,
					'ends_at'    => $appointment->ends_at,
					'status'     => $appointment->status,
					'location'   => trim( $appointment->location_type . ' ' . $appointment->location_snapshot ),
					'notes'      => $appointment->notes,
					'created_at' => $appointment->created_at,
				),
				$this->appointments->for_contact( $id )
			),
		);
	}

	/**
	 * Permanently erases the person with this email address and everything linked to them.
	 * Only an anonymous "contact_erased" entry with the public id stays, so integrations can follow.
	 * Form submissions of the person go too, and imports that mention the address; others expire within 30 days (daily clean-up).
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $email Email address.
	 * @return bool Whether anything was erased.
	 */
	public function erase( Actor $actor, string $email ): bool {
		$contact = $this->find( $actor, $email );
		if ( null === $contact ) {
			// Nobody in the CRM, but a form that makes no contact, an import or a webhook delivery can still hold the address.
			$address = mb_strtolower( trim( $email ) );
			return '' !== $address && false !== filter_var( $address, FILTER_VALIDATE_EMAIL )
				&& $this->forget( $actor, array( $address ), 0 ) + $this->webhooks->erase_mentioning( array( $address ) ) > 0;
		}
		// Records merged into this one were the same person: their public ids go too (their addresses
		// are never kept after a merge). Only the "merged" timeline entries know them: read them first.
		$ids       = array( $contact->uuid );
		$addresses = array( mb_strtolower( trim( $email ) ), mb_strtolower( (string) $contact->email ) );
		$former    = array();
		foreach ( $this->all_activities( (int) $contact->id ) as $activity ) {
			if ( 'merged' === $activity->type ) {
				$ids[] = (string) ( $activity->data['other']['id'] ?? '' );
				if ( is_string( $activity->data['former_email_hash'] ?? null ) ) {
					$former[] = $activity->data['former_email_hash'];
				}
				// Merges from before 2026-10-17 still name the old address: forget it with this contact.
				$addresses[] = mb_strtolower( (string) ( $activity->data['differences']['email'] ?? '' ) );
			}
		}
		$ids       = array_values( array_filter( array_unique( $ids ) ) );
		$addresses = array_values( array_filter( array_unique( $addresses ) ) );

		// Organizations of this person, read before the links go: only those lose the address (#14).
		$organizations = array_map( 'intval', array_column( $this->organizations->of_contact( (int) $contact->id ), 'organization_id' ) );
		// An address of a merged-away contact that is still on one of their organizations: matched by
		// its keyed hash only (release review 2026-10-19).
		if ( array() !== $former && array() !== $organizations ) {
			foreach ( $this->organizations->by_ids( $organizations ) as $organization ) {
				$address = mb_strtolower( (string) $organization->email );
				if ( '' !== $address && in_array( $this->hasher->hash( $address ), $former, true ) ) {
					$addresses[] = $address;
				}
			}
			$addresses = array_values( array_unique( $addresses ) );
		}
		$this->contacts->erase( (int) $contact->id );
		$this->forget( $actor, $addresses, (int) $contact->id, $organizations );
		// Webhook deliveries that carry the person go too, queued ones included (never sent after erasure).
		$this->webhooks->erase_mentioning( array_merge( $ids, $addresses ) );
		// The audit trail keeps the public ids, not the name.
		foreach ( $ids as $id ) {
			$this->audit->forget( $id );
		}
		$this->activities->record( Activity::by( $actor, 'contact_erased', null, null, array( 'contact' => $contact->uuid ) ) );
		$this->events->dispatch( 'contact_erased', array( $contact->uuid, $actor ) );
		return true;
	}

	/**
	 * Removes submissions and imports that hold these addresses, and blocks them for marketing. Each
	 * removed submission that went out as form.submitted is a submission.deleted (ids only), so a
	 * copy at a webhook recipient goes too (GDPR art. 17(2) and 19).
	 *
	 * @param Actor    $actor      Who erases.
	 * @param string[] $addresses  Email addresses, lower case.
	 * @param int      $contact_id Internal id of the erased contact, 0 for none.
	 * @param int[]    $organizations Internal ids of their organizations: only these lose the address.
	 * @return int Rows removed.
	 */
	private function forget( Actor $actor, array $addresses, int $contact_id, array $organizations = array() ): int {
		$removed = 0;
		foreach ( $addresses as $address ) {
			$removed += $this->imports->delete_mentioning( $address );
			foreach ( $this->submissions->erase( $contact_id, $address ) as $submission ) {
				++$removed;
				// Spam was never sent, so no copy exists.
				if ( 'spam' !== $submission->status ) {
					$this->events->dispatch( 'submission_deleted', array( $submission, $actor ) );
				}
			}
			$removed += $this->organizations->forget_email( $address, $organizations );
			// Only a keyed hash stays, so the person never gets marketing again (objection, GDPR art. 21).
			$this->marketing->block( $this->hasher->hash( $address ), gmdate( 'Y-m-d H:i:s' ) );
		}
		return $removed;
	}

	/**
	 * The contact with this email address, also from the trash.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $email Email address.
	 */
	private function find( Actor $actor, string $email ): ?Contact {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
		try {
			$email = Input::email( $email );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
		return '' === $email ? null : $this->contacts->by_email( $email );
	}

	/**
	 * The submissions of a contact plus the loose ones with their address, once each, oldest first.
	 *
	 * @param int          $contact_id Internal id.
	 * @param Submission[] $loose      Submissions with the address.
	 * @return Submission[]
	 */
	private function submissions_of( int $contact_id, array $loose ): array {
		$all = array();
		foreach ( array_merge( $this->submissions->for_contact( $contact_id ), $loose ) as $submission ) {
			$all[ (int) $submission->id ] = $submission;
		}
		ksort( $all );
		return array_values( $all );
	}

	/**
	 * Every timeline entry of a contact.
	 *
	 * @param int $contact_id Internal id.
	 * @return Activity[]
	 */
	private function all_activities( int $contact_id ): array {
		$all    = array();
		$before = null;
		do {
			$page   = $this->activities->for_contact( $contact_id, 500, $before );
			$all    = array_merge( $all, $page );
			$before = array() === $page ? null : end( $page )->id;
			$full   = 500 === count( $page );
		} while ( $full );
		return $all;
	}
}
