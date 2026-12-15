<?php
/**
 * Public form submissions: antispam, validation, the raw submission first, then
 * find-or-create of the contact (an existing one is only linked, never changed) and its
 * organization, consents and timeline.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Submission;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Contact\Touch;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Form\FormRepository;
use Kwazi\Domain\Form\FormToken;
use Kwazi\Domain\Import\Csv;
use Kwazi\Domain\Marketing\MarketingService;
use Kwazi\Domain\Organization\OrganizationRepository;
use Kwazi\Domain\Organization\OrganizationService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\DuplicateException;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\PhoneNumber;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submissions.
 */
final class SubmissionService {

	public const RATE_LIMIT  = 5;
	public const RATE_WINDOW = 600;

	/**
	 * Days spam is kept, so a mistake can still be undone.
	 */
	public const SPAM_KEEP_DAYS = 30;

	/**
	 * Characters of one value a visitor may send; more is refused (too_long).
	 */
	public const MAX_VALUE = 10000;

	/**
	 * Wires the service.
	 *
	 * @param SubmissionRepository   $submissions   Storage.
	 * @param FormRepository         $forms         Forms.
	 * @param ContactService         $contacts      Contacts (validation, timeline, events).
	 * @param ContactRepository      $contact_store Contacts, for lookups that include the trash.
	 * @param OrganizationService    $organizations Organizations.
	 * @param OrganizationRepository $org_store     Organizations, for lookups by VAT number or name.
	 * @param FieldService           $fields        Custom fields.
	 * @param ActivityLog            $activities    Timeline.
	 * @param Permissions            $permissions   Permission checks.
	 * @param Events                 $events        Event bus.
	 * @param MarketingService       $marketing     Marketing consent (double opt-in).
	 * @param SubmissionMailer       $mailer        Notification mail to the team.
	 * @param string                 $secret        Site secret for form tokens.
	 * @param string                 $country       Country of the business, for phone numbers.
	 * @param \Closure|null          $forms_on      Whether the Forms app is on; null = always.
	 */
	public function __construct(
		private readonly SubmissionRepository $submissions,
		private readonly FormRepository $forms,
		private readonly ContactService $contacts,
		private readonly ContactRepository $contact_store,
		private readonly OrganizationService $organizations,
		private readonly OrganizationRepository $org_store,
		private readonly FieldService $fields,
		private readonly ActivityLog $activities,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly MarketingService $marketing,
		private readonly SubmissionMailer $mailer,
		private readonly string $secret,
		private readonly string $country,
		private readonly ?\Closure $forms_on = null
	) {
	}

	/**
	 * Handles a submission from a visitor. Spam is kept (status spam) and looks like a success to the sender.
	 *
	 * @param int                  $form_id Form id.
	 * @param array<string, mixed> $input   fields (target => value), consents (purposes), honeypot, token.
	 * @param array<string, mixed> $context ip_hash, page_url, now (unix time).
	 *
	 * @throws NotFoundException    Unknown or unpublished form.
	 * @throws RateLimitedException Too many submissions from this IP.
	 * @throws ValidationException  Invalid input, or the page is too old (token: expired).
	 */
	public function submit( int $form_id, array $input, array $context ): Submission {
		return $this->record( $this->accept( $form_id, $input, $context ) );
	}

	/**
	 * Every check of a submission, without storing anything: rate limit, time token, honeypot and
	 * validation. Returns the submission to record, with status spam or received. Booking uses this
	 * to check the details before it takes the lock, and records only when the time is still free.
	 *
	 * @param int                  $form_id Form id.
	 * @param array<string, mixed> $input   fields (target => value), consents (purposes), honeypot, token.
	 * @param array<string, mixed> $context ip_hash, page_url, now (unix time), attribution (raw kwazi_attr
	 *                                      cookie, '' without consent or when attribution is off).
	 *
	 * @throws NotFoundException    Unknown or unpublished form.
	 * @throws RateLimitedException Too many submissions from this IP.
	 * @throws ValidationException  Invalid input, or the page is too old (token: expired).
	 */
	public function accept( int $form_id, array $input, array $context ): Submission {
		$form = $this->forms->by_id( $form_id );
		if ( null === $form || 'publish' !== $form->status ) {
			NotFoundException::raise( 'form' );
		}
		$now     = (int) $context['now'];
		$ip_hash = (string) $context['ip_hash'];
		// Before the spam checks, so a bot cannot fill the database with spam rows.
		if ( $this->submissions->count_since( $ip_hash, gmdate( 'Y-m-d H:i:s', $now - self::RATE_WINDOW ) ) >= self::RATE_LIMIT ) {
			RateLimitedException::raise();
		}

		$token = FormToken::check( is_string( $input['token'] ?? null ) ? $input['token'] : '', $form_id, $now, $this->secret );
		if ( 'expired' === $token ) {
			ValidationException::raise( array( 'token' => 'expired' ) );
		}
		$fields   = $this->posted( $form, is_array( $input['fields'] ?? null ) ? $input['fields'] : array() );
		$consents = array_filter( is_array( $input['consents'] ?? null ) ? $input['consents'] : array(), 'is_string' );

		$submission             = new Submission();
		$submission->uuid       = Uuid::v7();
		$submission->form_id    = (int) $form->id;
		$submission->ip_hash    = $ip_hash;
		$submission->meta       = array(
			'form' => $form->name,
			'page' => Input::line( mb_substr( is_string( $context['page_url'] ?? null ) ? $context['page_url'] : '', 0, 500 ), 500 ),
		);
		$submission->created_at = gmdate( 'Y-m-d H:i:s', $now );
		$submission->data       = $fields;
		// Where the visitor came from, as this submission saw it (an invalid cookie gives nothing).
		$touches = array_filter( Touch::from_cookie( is_string( $context['attribution'] ?? null ) ? $context['attribution'] : '', $now ) );
		if ( array() !== $touches ) {
			$submission->meta['attribution'] = array_map( static fn( Touch $touch ) => $touch->to_array(), $touches );
		}
		// The ticked consents with the text shown, also on a spam row: marked "not spam" later, they still count.
		foreach ( $form->consents() as $consent ) {
			if ( in_array( $consent['purpose'], $consents, true ) ) {
				$submission->data[ 'consent.' . $consent['purpose'] ] = $consent['text'];
			}
		}

		$spam = '' !== ( $input['honeypot'] ?? '' ) ? 'honeypot' : ( 'ok' === $token ? null : $token );
		if ( null !== $spam ) {
			$submission->status       = 'spam';
			$submission->meta['spam'] = $spam;
			return $submission;
		}

		$this->validate( $form, $fields, $consents );
		return $submission;
	}

	/**
	 * Stores a submission from accept() and, unless it is spam, processes it: find-or-create of the
	 * contact, consents, timeline, event and (optionally) the notification mail of the form.
	 *
	 * @param Submission $submission From accept().
	 * @param bool       $notify     Send the form's notification mail (booking sends its own).
	 */
	public function record( Submission $submission, bool $notify = true ): Submission {
		$this->submissions->insert( $submission );
		$form = 'spam' === $submission->status ? null : $this->forms->by_id( $submission->form_id );
		if ( null !== $form ) {
			$this->process( $submission, $form, $notify );
		}
		return $submission;
	}

	/**
	 * A new time token for a published form, for pages served from a cache longer than a token lives.
	 * The minimum time between showing and sending still counts from now.
	 *
	 * @param int $form_id Form id.
	 * @param int $now     Unix time.
	 *
	 * @throws NotFoundException Unknown or unpublished form.
	 */
	public function fresh_token( int $form_id, int $now ): string {
		$form = $this->forms->by_id( $form_id );
		if ( null === $form || 'publish' !== $form->status ) {
			NotFoundException::raise( 'form' );
		}
		return FormToken::issue( $form_id, $now, $this->secret );
	}

	/**
	 * What the visitor sees after sending a published form: its "after submit" setting.
	 * Public information, the same for every submission (also spam).
	 *
	 * @param int $form_id Form id.
	 * @return array<string, string> type message (with message) or redirect (with url).
	 *
	 * @throws NotFoundException Unknown or unpublished form.
	 */
	public function confirmation( int $form_id ): array {
		$form = $this->forms->by_id( $form_id );
		if ( null === $form || 'publish' !== $form->status ) {
			NotFoundException::raise( 'form' );
		}
		return $form->definition['after_submit'] ?? array(
			'type'    => 'message',
			'message' => '',
		);
	}

	/**
	 * One submission, if the actor may see it.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $uuid  Public id.
	 */
	public function get( Actor $actor, string $uuid ): Submission {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->link( $actor, array( $this->visible( $actor, $uuid ) ) )[0];
	}

	/**
	 * Submissions the actor may see, newest first.
	 *
	 * @param Actor                $actor   Actor; needs kwazi_view_contacts.
	 * @param array<string, mixed> $filters form_id, status, contact (public id) or contact_id, limit, cursor.
	 * @return Page<Submission>
	 */
	public function find( Actor $actor, array $filters ): Page {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		if ( isset( $filters['contact'] ) ) {
			// By public id; a contact the actor may not see is not found.
			$filters['contact_id'] = (int) $this->contacts->get( $actor, (string) $filters['contact'] )->id;
			unset( $filters['contact'] );
		}
		$page = $this->submissions->find( $filters, $this->only_owner( $actor ) );
		return new Page( $this->link( $actor, $page->items ), $page->next_cursor, $page->total );
	}

	/**
	 * The submissions of one contact as the client reads them in their dashboard (klantportaal K8):
	 * newest first, no spam, and only the answers to the fields of the form, with the label of the
	 * form (empty: the screen uses the name of the field). No consents, meta or internal data.
	 *
	 * @param int $contact_id Contact of the logged-in client.
	 * @return array<int, array{uuid: string, form: string, created_at: string, answers: array<int, array{target: string, label: string, value: string|string[]}>}>
	 */
	public function of_client( int $contact_id ): array {
		if ( $contact_id <= 0 ) {
			return array();
		}
		$items = $this->submissions->find(
			array(
				'contact_id' => $contact_id,
				'status'     => 'received',
				'limit'      => 100,
			),
			null
		)->items;
		$forms = array();
		$out   = array();
		foreach ( $items as $submission ) {
			$form_id = $submission->form_id;
			if ( ! array_key_exists( $form_id, $forms ) ) {
				$forms[ $form_id ] = $this->forms->by_id( $form_id );
			}
			$form    = $forms[ $form_id ];
			$answers = array();
			foreach ( null === $form ? array() : $form->fields() as $element ) {
				$value = $submission->data[ $element['target'] ] ?? null;
				if ( is_string( $value ) || is_array( $value ) ) {
					$answers[] = array(
						'target' => (string) $element['target'],
						'label'  => (string) ( $element['label'] ?? '' ),
						'value'  => $value,
					);
				}
			}
			$out[] = array(
				'uuid'       => $submission->uuid,
				'form'       => null === $form ? (string) ( $submission->meta['form'] ?? '' ) : $form->name,
				'created_at' => $submission->created_at,
				'answers'    => $answers,
			);
		}//end foreach
		return $out;
	}

	/**
	 * Received and spam submissions per form in the last days, for the list of forms. Only what the
	 * actor may see is counted, so the numbers reveal nothing about other people's contacts.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $days  Days back.
	 * @return array<int, array{received: int, spam: int}> By form id.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function counts( Actor $actor, int $days ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->submissions->counts_by_form( gmdate( 'Y-m-d H:i:s', time() - $days * 86400 ), $this->only_owner( $actor ) );
	}

	/**
	 * Submissions the actor may see as CSV: one column per submitted value. Every cell goes
	 * through Csv::safe_cell, so a visitor cannot plant a spreadsheet formula.
	 *
	 * @param Actor                $actor     Actor; needs kwazi_manage_forms.
	 * @param array<string, mixed> $filters   form_id, status.
	 * @param string               $delimiter , or ;.
	 * @return array{csv: string, count: int}
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function csv( Actor $actor, array $filters, string $delimiter ): array {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$items  = array();
		$cursor = null;
		do {
			$page   = $this->find(
				$actor,
				array(
					'limit'  => 100,
					'cursor' => $cursor,
				) + array_intersect_key( $filters, array_flip( array( 'form_id', 'status' ) ) )
			);
			$items  = array_merge( $items, $page->items );
			$cursor = $page->next_cursor;
		} while ( null !== $cursor );

		$keys = array();
		foreach ( $items as $submission ) {
			$keys += array_fill_keys( array_keys( $submission->data ), true );
		}
		$keys = array_keys( $keys );
		$rows = array( array_merge( array( 'ID', 'Form', 'Status', 'Result', 'Contact', 'Page', 'Created at' ), $keys ) );
		foreach ( $items as $submission ) {
			$rows[] = array_merge(
				array(
					$submission->uuid,
					(string) ( $submission->meta['form'] ?? '' ),
					$submission->status,
					(string) $submission->result,
					$submission->contact['name'] ?? '',
					(string) ( $submission->meta['page'] ?? '' ),
					str_replace( ' ', 'T', $submission->created_at ) . 'Z',
				),
				array_map( static fn( $key ) => implode( ', ', (array) ( $submission->data[ $key ] ?? '' ) ), $keys )
			);
		}
		$this->events->dispatch( 'submissions_exported', array( count( $items ), $actor ) );
		return array(
			'csv'   => Csv::write( $rows, ';' === $delimiter ? ';' : ',' ),
			'count' => count( $items ),
		);
	}

	/**
	 * Takes a submission out of spam and processes it as if it came in normally.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_forms.
	 * @param string $uuid  Public id.
	 */
	public function not_spam( Actor $actor, string $uuid ): Submission {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$submission = $this->visible( $actor, $uuid );
		if ( 'spam' !== $submission->status ) {
			return $this->link( $actor, array( $submission ) )[0];
		}
		$submission->status = 'received';
		unset( $submission->meta['spam'] );
		$form = $this->forms->by_id( $submission->form_id );
		if ( null === $form ) {
			$submission->result = 'failed';
			$this->submissions->update( $submission );
			return $this->link( $actor, array( $submission ) )[0];
		}
		$this->submissions->update( $submission );
		$this->process( $submission, $form );
		return $this->link( $actor, array( $submission ) )[0];
	}

	/**
	 * Erases spam older than 30 days (daily clean-up, a system task). Received submissions stay.
	 *
	 * @param int $now Unix time.
	 * @return int Number removed.
	 */
	public function purge_spam( int $now ): int {
		return $this->submissions->delete_spam_before( gmdate( 'Y-m-d H:i:s', $now - self::SPAM_KEEP_DAYS * 86400 ) );
	}

	/**
	 * Deletes a submission.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_forms.
	 * @param string $uuid  Public id.
	 */
	public function delete( Actor $actor, string $uuid ): void {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$submission = $this->visible( $actor, $uuid );
		$this->submissions->delete( (int) $submission->id );
		$this->events->dispatch( 'submission_deleted', array( $submission, $actor ) );
	}

	/**
	 * The values of the fields on this form, trimmed; anything else that was posted is dropped.
	 *
	 * @param Form                 $form   Form.
	 * @param array<string, mixed> $posted Posted values by target.
	 * @return array<string, mixed>
	 */
	private function posted( Form $form, array $posted ): array {
		$values = array();
		foreach ( $form->fields() as $element ) {
			$value = $posted[ $element['target'] ] ?? '';
			if ( is_array( $value ) ) {
				$value = array_values( array_map( static fn( $v ) => mb_substr( trim( (string) ( is_scalar( $v ) ? $v : '' ) ), 0, 500 ), array_slice( $value, 0, 50 ) ) );
				$value = array_values( array_filter( $value, static fn( $v ) => '' !== $v ) );
			} else {
				// One character over the limit is enough for validate() to refuse it (too_long).
				$value = mb_substr( trim( is_scalar( $value ) ? (string) $value : '' ), 0, self::MAX_VALUE + 1 );
			}
			// The country the visitor chose next to a phone number (contact.phone@country); an unknown code
			// is ignored and the default country of the business applies later, as before.
			$country = $posted[ $element['target'] . '@country' ] ?? null;
			if ( is_string( $value ) && '' !== $value && is_string( $country ) && str_ends_with( $element['target'], '.phone' ) && isset( PhoneNumber::COUNTRIES[ $country ] ) ) {
				$value = PhoneNumber::with_country( $value, $country );
			}
			if ( '' !== $value && array() !== $value ) {
				$values[ $element['target'] ] = $value;
			}
		}
		return $values;
	}

	/**
	 * Same rules as the app: required fields, then each field's own validation.
	 *
	 * @param Form                 $form     Form.
	 * @param array<string, mixed> $fields   Posted values by target.
	 * @param string[]             $consents Ticked purposes.
	 *
	 * @throws ValidationException Errors by target, e.g. contact.email: invalid_email.
	 */
	private function validate( Form $form, array $fields, array $consents ): void {
		$errors = array();
		foreach ( $form->fields() as $element ) {
			$value = $fields[ $element['target'] ] ?? null;
			if ( $element['required'] && null === $value ) {
				$errors[ $element['target'] ] = 'required';
			} elseif ( is_string( $value ) && mb_strlen( $value ) > self::MAX_VALUE ) {
				$errors[ $element['target'] ] = 'too_long';
			} elseif ( is_string( $value ) && is_numeric( $value ) ) {
				// The limits of this form; the field itself checks that it is a number.
				if ( null !== ( $element['min'] ?? null ) && $value + 0 < $element['min'] ) {
					$errors[ $element['target'] ] = 'below_minimum';
				} elseif ( null !== ( $element['max'] ?? null ) && $value + 0 > $element['max'] ) {
					$errors[ $element['target'] ] = 'above_maximum';
				}
			}
		}
		foreach ( $form->consents() as $consent ) {
			if ( $consent['required'] && ! in_array( $consent['purpose'], $consents, true ) ) {
				$errors[ 'consent.' . $consent['purpose'] ] = 'required';
			}
		}

		$groups = $this->group( $fields );
		$checks = array(
			'contact'      => fn( array $values ) => $this->contacts->check( $values ),
			'organization' => fn( array $values ) => $this->organizations->check( $values ),
		);
		foreach ( $checks as $entity => $check ) {
			try {
				$check( $groups[ $entity ]['values'] );
			} catch ( ValidationException $e ) {
				foreach ( $e->details as $key => $code ) {
					$errors[ $entity . '.' . $key ] = $code;
				}
			}
		}
		foreach ( $groups as $entity => $group ) {
			try {
				$this->fields->validate( $entity, $group['fields'] );
			} catch ( ValidationException $e ) {
				foreach ( $e->details as $key => $code ) {
					$errors[ $entity . '.' . $key ] = $code;
				}
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
	}

	/**
	 * Find-or-create of contact and organization, consents and timeline. A failure here never
	 * loses the submission: it is kept with result "failed" for the team to handle.
	 *
	 * @param Submission $submission Saved submission.
	 * @param Form       $form       Its form.
	 * @param bool       $notify     Send the notification mail of the form.
	 */
	private function process( Submission $submission, Form $form, bool $notify = true ): void {
		$actor   = Actor::system( 'form', mb_substr( $form->name, 0, 100 ) );
		$contact = null;
		try {
			$contact = $this->contact( $submission, $form, $actor );
			if ( null !== $contact ) {
				$submission->contact_id = $contact->id;
				// An anonymous visitor may not link an existing contact to an organization; the team sees it in the submission.
				$submission->organization_id = 'created' === $submission->result ? $this->organization( $submission, $contact, $actor ) : null;
				foreach ( $form->consents() as $consent ) {
					$text = $submission->data[ 'consent.' . $consent['purpose'] ] ?? null;
					if ( null === $text ) {
						continue;
					}
					if ( $consent['marketing'] ?? false ) {
						$this->marketing->request_from_form( $actor, $contact, $text, $submission->ip_hash, (int) $form->id, (int) $submission->id, 'created' === $submission->result );
					} else {
						$this->submissions->add_consent( (int) $contact->id, (int) $submission->id, (int) $form->id, $consent['purpose'], $text, $submission->ip_hash, $submission->created_at );
					}
				}
				$this->activities->record(
					Activity::by(
						$actor,
						'form_submitted',
						$contact->id,
						null,
						array(
							'form_id'    => $form->id,
							'form'       => $form->name,
							'submission' => $submission->uuid,
							'result'     => $submission->result,
							'mode'       => $submission->meta['mode'] ?? null,
						)
					)
				);
			}//end if
		} catch ( \Throwable $e ) {
			$submission->result        = 'failed';
			$submission->meta['error'] = $e instanceof ValidationException
				? implode( ', ', array_map( static fn( $k, $v ) => $k . ': ' . ( is_string( $v ) ? $v : 'invalid' ), array_keys( $e->details ), $e->details ) )
				: ( $e instanceof KwaziException ? $e->error_code() : 'error' );
		}//end try
		$this->submissions->update( $submission );
		$this->events->dispatch( 'form_submitted', array( $submission, $form ) );
		if ( $notify ) {
			$this->notify( $submission, $form, $contact );
		}
	}

	/**
	 * Mails the team, after everything is stored: a slow or failing mail never loses the submission.
	 * Recipients come only from the form and the owner (if still on the team); the visitor's address
	 * is at most the Reply-To.
	 *
	 * @param Submission   $submission Processed submission.
	 * @param Form         $form       Its form.
	 * @param Contact|null $contact    Linked contact.
	 */
	private function notify( Submission $submission, Form $form, ?Contact $contact ): void {
		$settings = $form->definition['notify'] ?? array();
		$owner    = ( $settings['owner'] ?? false ) && null !== $contact?->owner_user_id && $this->permissions->is_staff( $contact->owner_user_id )
			? $contact->owner_user_id
			: null;
		$emails   = $settings['emails'] ?? array();
		if ( array() === $emails && null === $owner ) {
			return;
		}
		try {
			$reply_to = Input::email( $submission->data['contact.email'] ?? '' );
		} catch ( \InvalidArgumentException $e ) {
			$reply_to = '';
		}
		try {
			$this->mailer->notify( $emails, $owner, $form, $submission, '' === $reply_to ? null : $reply_to );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- The submission is stored; the team sees it in the app.
		}
	}

	/**
	 * Finds the contact by email (also in the trash, which restores it as it was) and links it, or creates it. Without email and phone there is no contact.
	 *
	 * @param Submission $submission Submission (result is set).
	 * @param Form       $form       Form.
	 * @param Actor      $actor      System actor for this form.
	 *
	 * @throws DuplicateException When the address is taken but the contact cannot be found again.
	 */
	private function contact( Submission $submission, Form $form, Actor $actor ): ?Contact {
		$data = $this->group( $submission->data )['contact'];
		$data = $data['values'] + ( array() === $data['fields'] ? array() : array( 'fields' => $data['fields'] ) );
		if ( '' === ( $data['email'] ?? '' ) && '' === ( $data['phone'] ?? '' ) ) {
			$submission->result = 'no_contact';
			return null;
		}
		$settings = $form->definition['new_contacts'];
		if ( array() !== $settings['tags'] ) {
			$data['tags'] = $settings['tags'];
		}
		// Origin follows its own rule (ContactService): an existing contact keeps its first source.
		// A touch older than the window Touch accepts (spam marked "not spam" much later) is left out.
		$touches = array();
		foreach ( (array) ( $submission->meta['attribution'] ?? array() ) as $touch => $value ) {
			try {
				$touches[ $touch ] = Touch::from_array( $value, time() )->to_array();
			} catch ( \InvalidArgumentException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Origin is optional; the contact still counts.
			}
		}
		if ( array() !== $touches ) {
			$data['attribution'] = $touches;
		}

		$existing = $this->existing_contact( $data );
		if ( null === $existing ) {
			try {
				$submission->result = 'created';
				return $this->contacts->create(
					$actor,
					$data + array(
						'status'        => $settings['status'],
						'source'        => $settings['source'],
						'owner_user_id' => $settings['owner_user_id'],
					)
				);
			} catch ( DuplicateException $e ) {
				// Someone with this address was created at the same moment: link that one.
				$existing = $this->existing_contact( $data ) ?? throw $e;
			}
		}

		// Anyone can type any address in a public form, so a submission only links to the contact
		// with that address and never changes its details (wp.org review 4.4, Boyd 2026-11-23). The
		// answers stay in the submission for the team. A contact in the trash comes back as it was,
		// so the purge never deletes it with this submission or booking (Boyd 2026-11-24).
		$submission->result       = 'matched';
		$submission->meta['mode'] = 'linked';
		if ( null !== $existing->deleted_at ) {
			$this->contacts->restore( $actor, $existing->uuid );
		}
		return $existing;
	}

	/**
	 * An existing contact with this email address. Only the address counts: a phone number
	 * would let a visitor fill in someone else's contact.
	 *
	 * @param array<string, mixed> $data Contact data.
	 */
	private function existing_contact( array $data ): ?Contact {
		return '' === ( $data['email'] ?? '' ) ? null : $this->contact_store->by_email( Input::email( $data['email'] ) );
	}

	/**
	 * Finds the organization by VAT number, then name key (no legal form); fills it in or creates it, and links the contact.
	 * Only for a contact this submission created, so an anonymous visitor never creates loose
	 * organizations nor links someone else's contact.
	 *
	 * @param Submission $submission Submission.
	 * @param Contact    $contact    Contact.
	 * @param Actor      $actor      System actor for this form.
	 * @return int|null Internal organization id.
	 */
	private function organization( Submission $submission, Contact $contact, Actor $actor ): ?int {
		$group = $this->group( $submission->data )['organization'];
		$data  = $group['values'] + ( array() === $group['fields'] ? array() : array( 'fields' => $group['fields'] ) );
		if ( '' === ( $data['name'] ?? '' ) && '' === ( $data['vat_number'] ?? '' ) ) {
			return null;
		}

		$existing = null;
		if ( '' !== ( $data['vat_number'] ?? '' ) ) {
			$existing = $this->org_store->by_vat( $this->organizations->clean_vat( $data['vat_number'] ) );
		}
		if ( null === $existing && '' !== ( $data['name'] ?? '' ) ) {
			$existing = $this->org_store->by_name( $data['name'] );
		}
		$organization = null === $existing
			? $this->organizations->create( $actor, $data )
			: $this->organizations->update( $actor, $existing->uuid, $data, 'fill_empty' );

		$linked = array_column( $this->org_store->of_contact( (int) $contact->id ), 'organization_id' );
		if ( ! in_array( $organization->id, $linked, true ) ) {
			$this->organizations->link( $actor, $organization->uuid, $contact->uuid );
		}
		return $organization->id;
	}

	/**
	 * Values by entity: standard values and custom field values, without the entity prefix.
	 * Phone numbers become international like in the import.
	 *
	 * @param array<string, mixed> $values Values by target.
	 * @return array<string, array{values: array<string, mixed>, fields: array<string, mixed>}>
	 */
	private function group( array $values ): array {
		$groups = array();
		foreach ( array( 'contact', 'organization', 'submission' ) as $entity ) {
			$groups[ $entity ] = array(
				'values' => array(),
				'fields' => array(),
			);
		}
		foreach ( $values as $target => $value ) {
			$parts = explode( '.', (string) $target, 3 );
			if ( ! isset( $groups[ $parts[0] ] ) ) {
				continue;
			}
			if ( 'fields' === ( $parts[1] ?? '' ) && isset( $parts[2] ) ) {
				$groups[ $parts[0] ]['fields'][ $parts[2] ] = $value;
			} elseif ( isset( $parts[1] ) ) {
				$groups[ $parts[0] ]['values'][ $parts[1] ] = 'phone' === $parts[1] && is_string( $value ) ? PhoneNumber::normalize( $value, $this->country ) : $value;
			}
		}
		return $groups;
	}

	/**
	 * A submission that exists and that the actor may see; anything else is "not found", so nothing leaks.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Public id.
	 */
	private function visible( Actor $actor, string $uuid ): Submission {
		$submission = $this->submissions->by_uuid( $uuid );
		if ( null === $submission || ! $this->can_see( $actor, $submission ) ) {
			NotFoundException::raise( 'submission' );
		}
		// With Forms off, Booking keeps only the answers of its own bookings (B50).
		if ( null !== $this->forms_on && ! ( $this->forms_on )() && ! $this->submissions->of_booking( (int) $submission->id ) ) {
			NotFoundException::raise( 'submission' );
		}
		return $submission;
	}

	/**
	 * Adds the linked contact (when the actor may see it) and organization, by public id and name.
	 *
	 * @param Actor        $actor       Actor.
	 * @param Submission[] $submissions Submissions.
	 * @return Submission[]
	 */
	private function link( Actor $actor, array $submissions ): array {
		$contacts = array();
		foreach ( $this->contacts->by_ids( $actor, array_values( array_filter( array_map( static fn( Submission $s ) => $s->contact_id, $submissions ) ) ) ) as $contact ) {
			$contacts[ (int) $contact->id ] = array(
				'id'   => $contact->uuid,
				'name' => $contact->display_name(),
			);
		}
		$organizations = array();
		foreach ( $this->org_store->by_ids( array_values( array_filter( array_map( static fn( Submission $s ) => $s->organization_id, $submissions ) ) ) ) as $organization ) {
			if ( null === $organization->deleted_at ) {
				$organizations[ (int) $organization->id ] = array(
					'id'   => $organization->uuid,
					'name' => $organization->name,
				);
			}
		}
		foreach ( $submissions as $submission ) {
			$submission->contact      = $contacts[ (int) $submission->contact_id ] ?? null;
			$submission->organization = $organizations[ (int) $submission->organization_id ] ?? null;
		}
		return $submissions;
	}

	/**
	 * Whether the actor may see a submission: like its contact. Without a contact there is no owner,
	 * so whoever sees all contacts sees it (everyone by default, managers with "only own").
	 *
	 * @param Actor      $actor      Actor.
	 * @param Submission $submission Submission.
	 */
	private function can_see( Actor $actor, Submission $submission ): bool {
		if ( null === $submission->contact_id ) {
			return $this->permissions->sees_all_contacts( $actor );
		}
		$contact = $this->contact_store->by_ids( array( $submission->contact_id ) )[0] ?? null;
		return null !== $contact && $this->contacts->can_see( $actor, $contact );
	}

	/**
	 * The owner a reader is limited to with "only own", or null when they see all contacts.
	 *
	 * @param Actor $actor Reader.
	 */
	private function only_owner( Actor $actor ): ?int {
		return $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id;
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
