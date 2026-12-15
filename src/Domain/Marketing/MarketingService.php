<?php
/**
 * Marketing consent. Only explicit consent counts, always confirmed by the person in a mail
 * (double opt-in). Unsubscribing puts a hash of the address on a blocklist that survives
 * deleting and erasing the contact. Kwazi sends no marketing itself: integrations read the status.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Marketing;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\EmailHasher;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\MailFailedException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\TooSoonException;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent requests, confirmation and unsubscribing.
 */
final class MarketingService {

	public const STATUSES      = array( 'none', 'pending', 'subscribed', 'unsubscribed' );
	public const CONFIRM_DAYS  = 7;
	public const MAIL_INTERVAL = 86400;

	/**
	 * Wires the service.
	 *
	 * @param ContactService      $contacts      Contacts, for permissions and visibility.
	 * @param ContactRepository   $contact_store Contacts, to change the status (also in the trash).
	 * @param MarketingRepository $marketing     Requests and blocklist.
	 * @param MarketingMailer     $mailer        Confirmation mail.
	 * @param ActivityLog         $activities    Timeline.
	 * @param Permissions         $permissions   Permission checks.
	 * @param Events              $events        Event bus.
	 * @param EmailHasher         $hasher        Email hashes for the blocklist.
	 * @param string              $key           Secret key for unsubscribe links.
	 * @param string              $consent_text  What the person agrees to when the team asks.
	 */
	public function __construct(
		private readonly ContactService $contacts,
		private readonly ContactRepository $contact_store,
		private readonly MarketingRepository $marketing,
		private readonly MarketingMailer $mailer,
		private readonly ActivityLog $activities,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly EmailHasher $hasher,
		private readonly string $key,
		private readonly string $consent_text
	) {
	}

	/**
	 * The team asks a contact for consent: Kwazi mails a confirmation link; only the click subscribes.
	 * An unsubscribed contact may be asked again, with a reason (e.g. "asked by phone").
	 *
	 * @param Actor       $actor  Actor; needs kwazi_edit_contacts and must see the contact.
	 * @param string      $uuid   Contact id.
	 * @param string|null $reason Why, required for an unsubscribed contact.
	 *
	 * @throws ForbiddenException   Missing capability.
	 * @throws NotFoundException    Unknown or invisible contact.
	 * @throws ValidationException  No email address, or no reason for an unsubscribed contact.
	 * @throws TooSoonException     A confirmation mail went out less than a day ago; details.retry_at says from when.
	 * @throws MailFailedException  The mail could not be sent; nothing changed.
	 */
	public function request( Actor $actor, string $uuid, ?string $reason = null ): Contact {
		$this->require( $actor );
		$contact = $this->contacts->get( $actor, $uuid );
		try {
			$reason = Input::line( $reason ?? '', 255 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'reason' => $e->getMessage() ) );
		}
		if ( null === $contact->email ) {
			ValidationException::raise( array( 'email' => 'email_required' ) );
		}
		if ( 'subscribed' === $contact->marketing ) {
			return $contact;
		}
		if ( 'unsubscribed' === $contact->marketing && '' === $reason ) {
			ValidationException::raise( array( 'reason' => 'reason_required' ) );
		}

		$this->ask( $actor, $contact, $this->consent_text, $reason, '', null, null, true );
		return $this->contacts->get( $actor, $uuid );
	}

	/**
	 * Merges two contacts (ContactService::merge) and, when asked and the contact that goes had
	 * consent, asks the address that stays for it by mail (B69). Consent belongs to an address: it is
	 * never copied, only requested.
	 *
	 * @param Actor  $actor         Actor; as ContactService::merge.
	 * @param string $keep_uuid     Contact that stays.
	 * @param string $other_uuid    Contact that disappears.
	 * @param bool   $ask_marketing Ask the kept address for consent when the other one had it.
	 *
	 * @throws MailFailedException The request mail could not be sent; the merge did happen.
	 */
	public function merge( Actor $actor, string $keep_uuid, string $other_uuid, bool $ask_marketing ): Contact {
		$had = $ask_marketing ? $this->contacts->get( $actor, $other_uuid )->marketing : 'none';
		$kept = $this->contacts->merge( $actor, $keep_uuid, $other_uuid );
		if ( 'subscribed' !== $had || null === $kept->email || ! in_array( $kept->marketing, array( 'none', 'pending' ), true ) ) {
			return $kept;
		}
		try {
			$this->ask( $actor, $kept, $this->consent_text, '', '', null, null, true );
		} catch ( TooSoonException $e ) {
			// A confirmation mail left less than a day ago: that one still works.
			return $kept;
		}
		return $this->contacts->get( $actor, $kept->uuid );
	}

	/**
	 * A visitor ticked a marketing box on a form: recorded as given, confirmed by mail.
	 * Within a day of the last mail nothing is sent again (no mail bombing through a form).
	 *
	 * @param Actor   $actor         System actor of the form.
	 * @param Contact $contact       Contact of the submission.
	 * @param string  $text          The text of the box, as shown.
	 * @param string  $ip_hash       Hashed IP of the visitor.
	 * @param int     $form_id       Form id.
	 * @param int     $submission_id Internal submission id.
	 * @param bool    $new_contact   The form just created the contact.
	 */
	public function request_from_form( Actor $actor, Contact $contact, string $text, string $ip_hash, int $form_id, int $submission_id, bool $new_contact = true ): void {
		// Anyone can type someone else's address: an existing contact keeps its status until the person
		// confirms by mail (Boyd 2026-11-24); a contact this form just created starts as pending.
		$this->ask( $actor, $contact, $text, '', $ip_hash, $form_id, $submission_id, false, $new_contact );
	}

	/**
	 * The person clicked "Confirm" in the mail. Invalid, used, expired or outdated tokens do nothing.
	 *
	 * @param string $token   Token from the link.
	 * @param string $ip_hash Hashed IP of the click.
	 * @return bool Whether the contact is now subscribed.
	 */
	public function confirm( string $token, string $ip_hash ): bool {
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			return false;
		}
		$request = $this->marketing->request_by_token( hash( 'sha256', $token ) );
		if ( null === $request || strtotime( $request['expires_at'] . ' UTC' ) < time() ) {
			return false;
		}
		$contact = $this->contact_store->by_ids( array( $request['contact_id'] ) )[0] ?? null;
		// Consent belongs to the address it was asked for.
		if ( null === $contact || null === $contact->email || ! hash_equals( $request['email_hash'], $this->hasher->hash( $contact->email ) ) ) {
			return false;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		if ( ! $this->marketing->confirm_request( $request['id'], $ip_hash, $now ) ) {
			return false;
		}
		$this->marketing->unblock( $request['email_hash'] );
		if ( 'subscribed' === $contact->marketing ) {
			// Another link of the same request was first: nothing changes, nothing to report.
			return true;
		}
		$actor = Actor::system( 'email', 'Confirmation link' );
		$this->set_status( $contact, 'subscribed', $now );
		$this->activities->record( Activity::by( $actor, 'marketing_subscribed', $contact->id ) );
		$this->events->dispatch( 'marketing_subscribed', array( $contact, $actor ) );
		return true;
	}

	/**
	 * The team unsubscribes a contact; the address goes on the blocklist.
	 *
	 * @param Actor  $actor Actor; needs kwazi_edit_contacts and must see the contact.
	 * @param string $uuid  Contact id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or invisible contact.
	 */
	public function unsubscribe( Actor $actor, string $uuid ): Contact {
		$this->require( $actor );
		$this->mark_unsubscribed( $this->contacts->get( $actor, $uuid ), $actor );
		return $this->contacts->get( $actor, $uuid );
	}

	/**
	 * The person used the unsubscribe link. Blocks the address even when the contact no longer exists.
	 *
	 * @param string $token Token from the link.
	 * @return bool Whether the token was valid.
	 */
	public function unsubscribe_by_token( string $token ): bool {
		$data = UnsubscribeToken::verify( $token, $this->key );
		if ( null === $data ) {
			return false;
		}
		$this->marketing->block( $data['email_hash'], gmdate( 'Y-m-d H:i:s' ) );
		$contact = $this->contact_store->by_uuid( $data['contact'] );
		if ( null !== $contact && null !== $contact->email && hash_equals( $data['email_hash'], $this->hasher->hash( $contact->email ) ) ) {
			$this->mark_unsubscribed( $contact, Actor::system( 'email', 'Unsubscribe link' ) );
		}
		return true;
	}

	/**
	 * Token for the unsubscribe link of a contact, e.g. for an integration's {unsubscribe_url}.
	 *
	 * @param Contact $contact Contact.
	 */
	public function unsubscribe_token( Contact $contact ): string {
		return UnsubscribeToken::issue( $contact->uuid, $this->hasher->hash( (string) $contact->email ), $this->key );
	}

	/**
	 * Records the request and, unless a mail went out within the last day, mails a confirmation link.
	 *
	 * @param Actor    $actor         Actor.
	 * @param Contact  $contact       Contact.
	 * @param string   $text          Consent text as shown.
	 * @param string   $note          Reason given by the team.
	 * @param string   $ip_hash       Hashed IP of a visitor, or ''.
	 * @param int|null $form_id       Form id.
	 * @param int|null $submission_id Submission id.
	 * @param bool     $strict        Throw instead of silently skipping the mail when it is too soon.
	 * @param bool     $pending       Set the status to pending once the mail went out.
	 *
	 * @throws TooSoonException     When strict and too soon.
	 * @throws MailFailedException  When strict and the mail could not be sent.
	 */
	private function ask( Actor $actor, Contact $contact, string $text, string $note, string $ip_hash, ?int $form_id, ?int $submission_id, bool $strict, bool $pending = true ): void {
		$now   = time();
		$last  = $this->marketing->last_mail_at( (int) $contact->id, $this->hasher->hash( (string) $contact->email ) );
		$soon  = null !== $last && strtotime( $last . ' UTC' ) > $now - self::MAIL_INTERVAL;
		$email = $contact->email;
		if ( $soon && $strict ) {
			TooSoonException::until( (int) strtotime( (string) $last . ' UTC' ) + self::MAIL_INTERVAL );
		}
		// Without an address or within a day, the request is only recorded.
		$token = null === $email || $soon || 'subscribed' === $contact->marketing ? null : bin2hex( random_bytes( 32 ) );
		$sent  = null !== $token && $this->mailer->send_confirmation( $contact, $token, $this->unsubscribe_token( $contact ) );

		$this->marketing->add_request(
			(int) $contact->id,
			array(
				'text'          => $text,
				'note'          => $note,
				'email_hash'    => null === $email ? '' : $this->hasher->hash( $email ),
				'token_hash'    => $sent ? hash( 'sha256', (string) $token ) : null,
				'expires_at'    => $sent ? gmdate( 'Y-m-d H:i:s', $now + self::CONFIRM_DAYS * 86400 ) : null,
				'ip_hash'       => $ip_hash,
				'form_id'       => $form_id,
				'submission_id' => $submission_id,
				'created_at'    => gmdate( 'Y-m-d H:i:s', $now ),
			)
		);
		if ( null !== $token && ! $sent && $strict ) {
			MailFailedException::raise();
		}
		if ( ! $sent ) {
			return;
		}

		// An objection stays until the person confirms: whoever asked (a stranger on a form, or the team) cannot undo it.
		if ( $pending && 'unsubscribed' !== $contact->marketing ) {
			$this->set_status( $contact, 'pending', gmdate( 'Y-m-d H:i:s', $now ) );
		}
		$this->activities->record( Activity::by( $actor, 'marketing_requested', $contact->id, null, '' === $note ? array() : array( 'reason' => $note ) ) );
		$this->events->dispatch( 'marketing_requested', array( $contact, $actor ) );
	}

	/**
	 * Status unsubscribed, the address on the blocklist, open confirmation links cancelled.
	 *
	 * @param Contact $contact Contact.
	 * @param Actor   $actor   Actor.
	 */
	private function mark_unsubscribed( Contact $contact, Actor $actor ): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( null !== $contact->email ) {
			$this->marketing->block( $this->hasher->hash( $contact->email ), $now );
		}
		$this->marketing->cancel_requests( (int) $contact->id );
		if ( 'unsubscribed' === $contact->marketing ) {
			return;
		}
		$this->set_status( $contact, 'unsubscribed', $now );
		$this->activities->record( Activity::by( $actor, 'marketing_unsubscribed', $contact->id ) );
		$this->events->dispatch( 'marketing_unsubscribed', array( $contact, $actor ) );
	}

	/**
	 * Saves a new status.
	 *
	 * @param Contact $contact Contact.
	 * @param string  $status  Status.
	 * @param string  $utc     UTC datetime.
	 */
	private function set_status( Contact $contact, string $status, string $utc ): void {
		$contact->marketing            = $status;
		$contact->marketing_updated_at = $utc;
		// A change of the contact: polling with updated_since must see it.
		$contact->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->contact_store->update( $contact );
	}

	/**
	 * Changing someone's marketing status is editing the contact.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::EDIT_CONTACTS ) ) {
			ForbiddenException::raise( Capability::EDIT_CONTACTS );
		}
	}
}
