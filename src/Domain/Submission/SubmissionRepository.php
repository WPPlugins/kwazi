<?php
/**
 * Port: submission storage, and the consents that submissions record.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Submission;

use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submission persistence.
 */
interface SubmissionRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Submission $submission New submission.
	 */
	public function insert( Submission $submission ): Submission;

	/**
	 * Saves a submission.
	 *
	 * @param Submission $submission Existing submission.
	 */
	public function update( Submission $submission ): void;

	/**
	 * By internal id.
	 *
	 * @param int $id Internal id.
	 */
	public function by_id( int $id ): ?Submission;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Submission;

	/**
	 * Whether an appointment was booked with this submission (its answers).
	 *
	 * @param int $id Internal id.
	 */
	public function of_booking( int $id ): bool;

	/**
	 * Newest first.
	 *
	 * @param array{form_id?: int, status?: string, contact_id?: int, limit?: int, cursor?: string|null} $filters    Filters.
	 * @param int|null                                                                                   $only_owner Only submissions of contacts owned by this user (none without a contact).
	 * @return Page<Submission>
	 */
	public function find( array $filters, ?int $only_owner ): Page;

	/**
	 * Submissions (any status) from an IP hash since a moment, for the rate limit.
	 *
	 * @param string $ip_hash Hashed IP.
	 * @param string $utc     UTC datetime.
	 */
	public function count_since( string $ip_hash, string $utc ): int;

	/**
	 * Submissions per form and status since a moment, with the same visibility as find().
	 *
	 * @param string   $utc        UTC datetime.
	 * @param int|null $only_owner Only submissions of contacts owned by this user (none without a contact).
	 * @return array<int, array{received: int, spam: int}> By form id.
	 */
	public function counts_by_form( string $utc, ?int $only_owner ): array;

	/**
	 * Records a consent given through a submission, as not verified: anyone can type an address.
	 *
	 * @param int    $contact_id    Internal contact id.
	 * @param int    $submission_id Internal submission id.
	 * @param int    $form_id       Form id.
	 * @param string $purpose       Purpose.
	 * @param string $text          Text the person saw.
	 * @param string $ip_hash       Hashed IP.
	 * @param string $utc           UTC datetime.
	 */
	public function add_consent( int $contact_id, int $submission_id, int $form_id, string $purpose, string $text, string $ip_hash, string $utc ): void;

	/**
	 * Deletes a submission.
	 *
	 * @param int $id Internal id.
	 */
	public function delete( int $id ): void;

	/**
	 * Deletes spam received before a moment.
	 *
	 * @param string $utc UTC datetime.
	 * @return int Number removed.
	 */
	public function delete_spam_before( string $utc ): int;

	/**
	 * Submissions of a contact, oldest first.
	 *
	 * @param int $contact_id Internal contact id.
	 * @return Submission[]
	 */
	public function for_contact( int $contact_id ): array;

	/**
	 * Submissions with exactly this email address as a value, oldest first (the same match as erase()).
	 *
	 * @param string $email Email address.
	 * @return Submission[]
	 */
	public function mentioning( string $email ): array;

	/**
	 * Deletes the submissions of a contact and any submission that contains the email address (also spam).
	 *
	 * @param int    $contact_id Internal contact id.
	 * @param string $email      Email address.
	 * @return Submission[] The removed submissions, as they were.
	 */
	public function erase( int $contact_id, string $email ): array;
}
