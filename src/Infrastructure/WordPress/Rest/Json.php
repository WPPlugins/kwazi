<?php
/**
 * Public JSON shapes. Internal ids never leave the server; times are ISO 8601 UTC.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Audit\AuditEntry;
use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\ScheduleException;
use Kwazi\Domain\Booking\Service;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\Touch;
use Kwazi\Domain\Field\Field;
use Kwazi\Domain\Field\FieldGroup;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Import\Import;
use Kwazi\Domain\Integration\ApiKey;
use Kwazi\Domain\Integration\Webhook;
use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Organization\Organization;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Submission\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domain objects to API arrays.
 */
final class Json {

	/**
	 * Contact.
	 *
	 * @param Contact $contact Contact.
	 * @return array<string, mixed>
	 */
	public static function contact( Contact $contact ): array {
		return array(
			'id'                   => $contact->uuid,
			'first_name'           => $contact->first_name,
			'last_name'            => $contact->last_name,
			'email'                => $contact->email,
			'phone'                => $contact->phone,
			'status'               => $contact->status,
			'marketing'            => $contact->marketing,
			'marketing_updated_at' => self::time( $contact->marketing_updated_at ),
			'source'               => $contact->source,
			'owner_user_id'        => $contact->owner_user_id,
			'tags'                 => $contact->tags,
			'fields'               => (object) $contact->fields,
			'organization'         => $contact->organization,
			'last_activity'        => self::last_activity( $contact->last_activity ),
			'attribution'          => array_map( static fn( ?Touch $touch ) => null === $touch ? null : array( 'at' => self::time( $touch->at ) ) + $touch->to_array(), $contact->attribution ),
			'created_at'           => self::time( $contact->created_at ),
			'updated_at'           => self::time( $contact->updated_at ),
			'deleted_at'           => self::time( $contact->deleted_at ),
		);
	}

	/**
	 * Organization.
	 *
	 * @param Organization $organization Organization.
	 * @return array<string, mixed>
	 */
	public static function organization( Organization $organization ): array {
		return array(
			'id'             => $organization->uuid,
			'name'           => $organization->name,
			'vat_number'     => $organization->vat_number,
			'email'          => $organization->email,
			'phone'          => $organization->phone,
			'website'        => $organization->website,
			'address_line'   => $organization->address_line,
			'postal_code'    => $organization->postal_code,
			'city'           => $organization->city,
			'country'        => $organization->country,
			'owner_user_id'  => $organization->owner_user_id,
			'fields'         => (object) $organization->fields,
			'contacts_count' => $organization->contacts_count,
			'last_activity'  => self::last_activity( $organization->last_activity ),
			'created_at'     => self::time( $organization->created_at ),
			'updated_at'     => self::time( $organization->updated_at ),
			'deleted_at'     => self::time( $organization->deleted_at ),
		);
	}

	/**
	 * Timeline entry. Text is raw; clients escape it.
	 *
	 * @param Activity $activity Activity.
	 * @return array<string, mixed>
	 */
	public static function activity( Activity $activity ): array {
		return array(
			'type'        => $activity->type,
			'subject'     => $activity->subject,
			'body'        => $activity->body,
			'data'        => (object) $activity->data,
			'channel'     => $activity->channel,
			'actor_label' => $activity->actor_label,
			'user_id'     => $activity->user_id,
			'contact'     => $activity->contact,
			'created_at'  => self::time( $activity->created_at ),
		);
	}

	/**
	 * Consent as the person gave it. The hashed IP stays on the server.
	 *
	 * @param array{purpose: string, granted: bool, verified: bool, text: string, created_at: string} $consent Consent.
	 * @return array<string, mixed>
	 */
	public static function consent( array $consent ): array {
		return array(
			'purpose'  => $consent['purpose'],
			'granted'  => $consent['granted'],
			'verified' => $consent['verified'],
			'text'     => $consent['text'],
			'given_at' => self::time( $consent['created_at'] ),
		);
	}

	/**
	 * Field definition.
	 *
	 * @param Field $field Field.
	 * @return array<string, mixed>
	 */
	public static function field( Field $field ): array {
		return array(
			'id'           => $field->uuid,
			'entity'       => $field->entity,
			'key'          => $field->field_key,
			'label'        => $field->label,
			'type'         => $field->type,
			'options'      => $field->options,
			'group'        => $field->group_uuid,
			'sort_order'   => $field->sort_order,
			'source'       => $field->source,
			'show_in_list' => $field->show_in_list,
			'archived'     => null !== $field->archived_at,
			'created_at'   => self::time( $field->created_at ),
		);
	}

	/**
	 * Field group.
	 *
	 * @param FieldGroup $group Group.
	 * @return array<string, mixed>
	 */
	public static function group( FieldGroup $group ): array {
		return array(
			'id'         => $group->uuid,
			'entity'     => $group->entity,
			'label'      => $group->label,
			'sort_order' => $group->sort_order,
		);
	}

	/**
	 * Organization of a contact, with the role of that link.
	 *
	 * @param array{organization: Organization, role: string|null, is_primary: bool} $link Link.
	 * @return array<string, mixed>
	 */
	public static function organization_link( array $link ): array {
		return array(
			'organization' => self::organization( $link['organization'] ),
			'role'         => $link['role'],
			'is_primary'   => $link['is_primary'],
		);
	}

	/**
	 * Person of an organization, with the role of that link.
	 *
	 * @param array{contact: Contact, role: string|null, is_primary: bool} $link Link.
	 * @return array<string, mixed>
	 */
	public static function contact_link( array $link ): array {
		return array(
			'contact'    => self::contact( $link['contact'] ),
			'role'       => $link['role'],
			'is_primary' => $link['is_primary'],
		);
	}

	/**
	 * An existing organization that looks like a new one, and why.
	 *
	 * @param array{organization: Organization, reasons: string[]} $similar Match.
	 * @return array<string, mixed>
	 */
	public static function similar_organization( array $similar ): array {
		return array(
			'organization' => self::organization( $similar['organization'] ),
			'reasons'      => $similar['reasons'],
		);
	}

	/**
	 * Two organizations that may be the same, and why.
	 *
	 * @param array{first: Organization, second: Organization, reasons: string[]} $pair Pair.
	 * @return array<string, mixed>
	 */
	public static function organization_pair( array $pair ): array {
		return array(
			'first'   => self::organization( $pair['first'] ),
			'second'  => self::organization( $pair['second'] ),
			'reasons' => $pair['reasons'],
		);
	}

	/**
	 * Form, with its submissions of the last 30 days (received and spam) when known.
	 *
	 * @param Form                                 $form   Form.
	 * @param array{received: int, spam: int}|null $recent Counts of the last 30 days.
	 * @return array<string, mixed>
	 */
	public static function form( Form $form, ?array $recent = null ): array {
		$definition = $form->definition;
		if ( isset( $definition['style'] ) ) {
			// An object, also when empty (like the definition itself).
			$definition['style'] = (object) $definition['style'];
		}
		$out = array(
			'id'         => (int) $form->id,
			'name'       => $form->name,
			'status'     => $form->status,
			'definition' => (object) $definition,
			'used_on'    => $form->used_on,
			'booking'    => $form->booking,
			'created_at' => self::time( $form->created_at ),
			'updated_at' => self::time( $form->updated_at ),
		);
		if ( null !== $recent ) {
			$out['submissions_30d'] = $recent['received'];
			$out['spam_30d']        = $recent['spam'];
		}
		return $out;
	}

	/**
	 * Bookable service.
	 *
	 * @param Service $service Service.
	 * @return array<string, mixed>
	 */
	public static function service( Service $service ): array {
		return array(
			'id'               => $service->uuid,
			'name'             => $service->name,
			'description'      => $service->description,
			'duration_min'     => $service->duration_min,
			'buffer_before'    => $service->buffer_before,
			'buffer_after'     => $service->buffer_after,
			'price'            => $service->price,
			'location_type'    => $service->location_type,
			'location_details' => $service->location_details,
			'confirmation'     => $service->confirmation,
			'bookable_online'  => $service->bookable_online,
			'min_notice_min'   => $service->min_notice_min,
			'max_advance_days' => $service->max_advance_days,
			'form_id'          => $service->form_id,
			'sort_order'       => $service->sort_order,
			'staff'            => $service->staff,
			'archived'         => null !== $service->archived_at,
			'created_at'       => self::time( $service->created_at ),
			'updated_at'       => self::time( $service->updated_at ),
		);
	}

	/**
	 * Time off, extra hours or a closure of the business (user_id null).
	 *
	 * @param ScheduleException $exception Exception.
	 * @return array<string, mixed>
	 */
	public static function schedule_exception( ScheduleException $exception ): array {
		return array(
			'id'           => $exception->uuid,
			'user_id'      => $exception->user_id,
			'date_from'    => $exception->date_from,
			'date_to'      => $exception->date_to,
			'start'        => $exception->start,
			'end'          => $exception->end,
			'type'         => $exception->type,
			'label'        => $exception->label,
			'appointments' => (int) $exception->appointments,
		);
	}

	/**
	 * Free start, ISO 8601 UTC, with the staff members free then.
	 *
	 * @param array{start: int, staff: int[]} $slot Slot.
	 * @return array<string, mixed>
	 */
	public static function slot( array $slot ): array {
		return array(
			'start' => gmdate( 'Y-m-d\TH:i:s\Z', $slot['start'] ),
			'staff' => $slot['staff'],
		);
	}

	/**
	 * A service as a visitor sees it: no buffers, notice or other settings of the team.
	 *
	 * @param array{service: Service, staff: array<int, array{id: int, name: string}>, form_id: int} $item From PublicBooking::services().
	 * @return array<string, mixed>
	 */
	public static function public_service( array $item ): array {
		$service = $item['service'];
		return array(
			'id'               => $service->uuid,
			'name'             => $service->name,
			'description'      => $service->description,
			'duration_min'     => $service->duration_min,
			'price'            => $service->price,
			'location_type'    => $service->location_type,
			'location_details' => 'in_person' === $service->location_type ? $service->location_details : '',
			'confirmation'     => $service->confirmation,
			'staff'            => $item['staff'],
			'form_id'          => $item['form_id'],
		);
	}

	/**
	 * The answer to a booking: the same for spam, so a bot learns nothing.
	 *
	 * @param array{status: string, service: Service, start: int} $result From PublicBooking::book().
	 * @return array<string, mixed>
	 */
	public static function booking_result( array $result ): array {
		return array(
			'status'    => $result['status'],
			'service'   => $result['service']->name,
			'starts_at' => gmdate( 'Y-m-d\TH:i:s\Z', $result['start'] ),
			'ends_at'   => gmdate( 'Y-m-d\TH:i:s\Z', $result['start'] + $result['service']->duration_min * 60 ),
		);
	}

	/**
	 * An own appointment of a logged-in client: the manage view with its id (kwazi/v1/me).
	 *
	 * @param array<string, mixed> $view From PublicBooking::own().
	 * @return array<string, mixed>
	 */
	public static function own_appointment( array $view ): array {
		return array( 'id' => $view['appointment']->uuid ) + self::manage_view( $view );
	}

	/**
	 * What the manage link shows: the appointment, not the person. The address a visitor typed is
	 * left out (anyone could have typed it for this mail address); the meeting link only once confirmed.
	 *
	 * @param array<string, mixed> $view From PublicBooking::manage().
	 * @return array<string, mixed>
	 */
	public static function manage_view( array $view ): array {
		$appointment = $view['appointment'];
		return array(
			'status'       => $appointment->status,
			'service'      => array(
				'id'   => $appointment->service_uuid,
				'name' => $appointment->service_name,
			),
			'staff'        => array(
				'id'   => $appointment->staff_user_id,
				'name' => $view['staff_name'],
			),
			'starts_at'    => self::time( $appointment->starts_at ),
			'ends_at'      => self::time( $appointment->ends_at ),
			'location'     => array(
				'type'    => $appointment->location_type,
				'details' => 'in_person' === $appointment->location_type ? $appointment->location_snapshot : '',
			),
			'meeting_url'  => 'confirmed' === $appointment->status && '' !== $appointment->meeting_url ? $appointment->meeting_url : null,
			'can_change'   => $view['can_change'],
			'can_move'     => $view['can_move'],
			'change_until' => $view['change_until'] > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $view['change_until'] ) : null,
			'late_text'    => $view['late_text'],
			'business'     => $view['business'],
		);
	}

	/**
	 * The overview (OverviewService::get()).
	 *
	 * @param array<string, mixed> $overview Overview.
	 * @return array<string, mixed>
	 */
	public static function overview( array $overview ): array {
		$appointments = static fn( array $items ) => array_map( array( self::class, 'appointment' ), $items );
		$since        = static fn( int $time ) => gmdate( 'Y-m-d\TH:i:s\Z', $time );
		return array(
			'today'        => null === $overview['today'] ? null : array_merge( $overview['today'], array( 'appointments' => $appointments( $overview['today']['appointments'] ) ) ),
			'requests'     => null === $overview['requests'] ? null : array_merge( $overview['requests'], array( 'appointments' => $appointments( $overview['requests']['appointments'] ) ) ),
			'new_contacts' => array_merge( $overview['new_contacts'], array( 'since' => $since( $overview['new_contacts']['since'] ) ) ),
			'submissions'  => null === $overview['submissions'] ? null : array_merge( $overview['submissions'], array( 'since' => $since( $overview['submissions']['since'] ) ) ),
			'activity'     => array_map( array( self::class, 'activity' ), $overview['activity'] ),
			'sources'      => array_merge( $overview['sources'], array( 'since' => $since( $overview['sources']['since'] ) ) ),
		);
	}

	/**
	 * Appointment. The manage token never leaves the server.
	 *
	 * @param Appointment $appointment Appointment.
	 * @return array<string, mixed>
	 */
	public static function appointment( Appointment $appointment ): array {
		return array(
			'id'            => $appointment->uuid,
			'status'        => $appointment->status,
			'service'       => array(
				'id'   => '' === $appointment->service_uuid ? null : $appointment->service_uuid,
				'name' => $appointment->service_name,
			),
			'staff'         => array( 'id' => $appointment->staff_user_id ),
			'contact'       => $appointment->contact,
			'starts_at'     => self::time( $appointment->starts_at ),
			'ends_at'       => self::time( $appointment->ends_at ),
			'location'      => array(
				'type'    => $appointment->location_type,
				'details' => $appointment->location_snapshot,
			),
			'meeting_url'   => '' === $appointment->meeting_url ? null : $appointment->meeting_url,
			'notes'         => $appointment->notes,
			'source'        => $appointment->source,
			'submission'    => $appointment->submission_uuid,
			'cancel_reason' => $appointment->cancel_reason,
			'created_at'    => self::time( $appointment->created_at ),
			'updated_at'    => self::time( $appointment->updated_at ),
		);
	}

	/**
	 * Submission. The hashed IP never leaves the server.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string, mixed>
	 */
	public static function submission( Submission $submission ): array {
		return array(
			'id'           => $submission->uuid,
			'form'         => array(
				'id'   => $submission->form_id,
				'name' => (string) ( $submission->meta['form'] ?? '' ),
			),
			'status'       => $submission->status,
			'result'       => $submission->result,
			'contact'      => $submission->contact,
			'organization' => $submission->organization,
			'values'       => (object) $submission->data,
			'page'         => (string) ( $submission->meta['page'] ?? '' ),
			'spam_reason'  => isset( $submission->meta['spam'] ) ? (string) $submission->meta['spam'] : null,
			'error'        => isset( $submission->meta['error'] ) ? (string) $submission->meta['error'] : null,
			'created_at'   => self::time( $submission->created_at ),
		);
	}

	/**
	 * A page as { items, next_cursor }.
	 *
	 * @param Page     $page   Page.
	 * @param callable $mapper Item mapper.
	 * @phpstan-param Page<mixed> $page
	 * @return array{items: array<int, mixed>, next_cursor: string|null}
	 */
	public static function page( Page $page, callable $mapper ): array {
		return array(
			'items'       => array_map( $mapper, $page->items ),
			'next_cursor' => $page->next_cursor,
			'total'       => $page->total,
		);
	}

	/**
	 * Import job. The uploaded file itself never leaves the server; error rows only carry line and error.
	 *
	 * @param Import $import Import.
	 * @return array<string, mixed>
	 */
	public static function import( Import $import ): array {
		return array(
			'id'          => $import->uuid,
			'file_name'   => $import->file_name,
			'status'      => $import->status,
			'headers'     => $import->headers,
			'mapping'     => $import->mapping,
			'options'     => array(
				'duplicates' => $import->options['duplicates'] ?? 'fill_empty',
				'tag'        => $import->options['tag'] ?? '',
			),
			'preview'     => $import->preview,
			'totals'      => (object) $import->totals,
			'errors'      => array_map(
				static fn( array $error ) => array(
					'row'   => $error['row'],
					'error' => $error['error'],
				),
				array_slice( $import->errors, 0, 100 )
			),
			'created_at'  => self::time( $import->created_at ),
			'finished_at' => self::time( $import->finished_at ),
		);
	}

	/**
	 * Personal data export with ISO times.
	 *
	 * @param array<string, mixed> $data PrivacyService::export() result.
	 * @return array<string, mixed>
	 */
	public static function personal_data( array $data ): array {
		if ( null !== $data['contact'] ) {
			foreach ( array( 'created_at', 'updated_at', 'deleted_at' ) as $key ) {
				$data['contact'][ $key ] = self::time( $data['contact'][ $key ] );
			}
			$data['contact']['fields'] = (object) $data['contact']['fields'];
		}
		foreach ( $data['activities'] as $index => $item ) {
			// Like contact.fields: an object, also when empty.
			$data['activities'][ $index ]['details'] = (object) $item['details'];
		}
		foreach ( array( 'activities', 'consents', 'submissions', 'appointments' ) as $list ) {
			foreach ( $data[ $list ] as $index => $item ) {
				foreach ( array( 'created_at', 'starts_at', 'ends_at' ) as $key ) {
					if ( array_key_exists( $key, $item ) ) {
						$data[ $list ][ $index ][ $key ] = self::time( $item[ $key ] );
					}
				}
			}
		}
		return $data;
	}

	/**
	 * Last activity with an ISO time.
	 *
	 * @param array{type: string, created_at: string}|null $activity Last activity.
	 * @return array{type: string, created_at: string|null}|null
	 */
	private static function last_activity( ?array $activity ): ?array {
		return null === $activity ? null : array(
			'type'       => $activity['type'],
			'created_at' => self::time( $activity['created_at'] ),
		);
	}

	/**
	 * Audit log entry. An empty label means the person was erased (the public id stays).
	 *
	 * @param AuditEntry $entry Entry.
	 * @return array<string, mixed>
	 */
	public static function audit_entry( AuditEntry $entry ): array {
		return array(
			'id'         => $entry->uuid,
			'created_at' => self::time( $entry->created_at ),
			'user'       => null === $entry->user_id ? null : array(
				'id'   => $entry->user_id,
				'name' => $entry->user_name,
			),
			'channel'    => $entry->channel,
			'credential' => '' === $entry->credential ? null : $entry->credential,
			'action'     => $entry->action,
			'object'     => '' === $entry->object_type ? null : array(
				'type'  => $entry->object_type,
				'id'    => '' === $entry->object_id ? null : $entry->object_id,
				'label' => '' === $entry->object_label ? null : $entry->object_label,
			),
			'details'    => (object) $entry->details,
		);
	}

	/**
	 * Webhook. The secret never leaves the server again; the hint shows its last 4 characters.
	 *
	 * @param Webhook $webhook Webhook.
	 * @return array<string, mixed>
	 */
	public static function webhook( Webhook $webhook ): array {
		return array(
			'id'          => $webhook->uuid,
			'name'        => $webhook->name,
			'url'         => $webhook->url,
			'events'      => array_values( $webhook->events ),
			'active'      => $webhook->active,
			'paused'      => '' === $webhook->paused ? null : $webhook->paused,
			'failures'    => $webhook->failures,
			'secret_hint' => $webhook->secret_hint,
			'created_at'  => self::time( $webhook->created_at ),
			'updated_at'  => self::time( $webhook->updated_at ),
		);
	}

	/**
	 * A Kwazi API key, without the key itself: name, last 4 characters, owner, when made and last used.
	 *
	 * @param ApiKey $key   Key.
	 * @param string $owner Display name of the owner.
	 * @return array<string, mixed>
	 */
	public static function api_key( ApiKey $key, string $owner ): array {
		return array(
			'id'           => $key->uuid,
			'name'         => $key->name,
			'last4'        => $key->last4,
			'owner'        => array(
				'id'   => $key->user_id,
				'name' => $owner,
			),
			'created_at'   => self::time( $key->created_at ),
			'last_used_at' => self::time( $key->last_used_at ),
		);
	}

	/**
	 * Delivery of a webhook, with the body as sent.
	 *
	 * @param WebhookDelivery $delivery Delivery.
	 * @return array<string, mixed>
	 */
	public static function webhook_delivery( WebhookDelivery $delivery ): array {
		$payload = json_decode( $delivery->payload, true );
		return array(
			'id'              => $delivery->uuid,
			'event'           => $delivery->event,
			'event_id'        => $delivery->event_id,
			'status'          => $delivery->status,
			'attempts'        => $delivery->attempts,
			'response_code'   => $delivery->response_code,
			'error'           => '' === $delivery->error ? null : $delivery->error,
			'duration_ms'     => $delivery->duration_ms,
			'next_attempt_at' => self::time( $delivery->next_attempt_at ),
			'created_at'      => self::time( $delivery->created_at ),
			'delivered_at'    => self::time( $delivery->delivered_at ),
			'payload'         => is_array( $payload ) ? $payload : (object) array(),
		);
	}

	/**
	 * Database UTC time to ISO 8601.
	 *
	 * @param string|null $time Y-m-d H:i:s in UTC.
	 */
	public static function time( ?string $time ): ?string {
		return null === $time || '' === $time ? null : str_replace( ' ', 'T', $time ) . 'Z';
	}
}
