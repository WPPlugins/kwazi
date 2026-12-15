<?php
/**
 * Submissions in the Kwazi submissions table, and the consents they record.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Submission\SubmissionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the SubmissionRepository port.
 */
final class WpSubmissionRepository implements SubmissionRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Submission $submission New submission.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Submission $submission ): Submission {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_submissions', $this->row( $submission ) ) ) {
			throw new \RuntimeException( 'Could not save the submission.' );
		}
		$submission->id = (int) $wpdb->insert_id;
		return $submission;
	}

	/**
	 * Saves a submission.
	 *
	 * @param Submission $submission Existing submission.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update( Submission $submission ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_submissions', $this->row( $submission ), array( 'id' => $submission->id ) ) ) {
			throw new \RuntimeException( 'Could not save the submission.' );
		}
	}

	/**
	 * By internal id.
	 *
	 * @param int $id Internal id.
	 */
	public function by_id( int $id ): ?Submission {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'kwazi_submissions', $id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Submission {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_submissions', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Whether an appointment was booked with this submission (its answers).
	 *
	 * @param int $id Internal id.
	 */
	public function of_booking( int $id ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE submission_id = %d LIMIT 1', $wpdb->prefix . 'kwazi_appointments', $id ) );
	}

	/**
	 * Newest first.
	 *
	 * @param array<string, mixed> $filters    form_id, status, contact_id, created_since (UTC), limit, cursor.
	 * @param int|null             $only_owner Only submissions of contacts owned by this user (none without a contact).
	 * @return Page<Submission>
	 */
	public function find( array $filters, ?int $only_owner ): Page {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$where = array( '1=1' );
		$args  = array( $p . 'submissions' );
		$from  = 'FROM %i s';
		// The contacts only take part for "only own": MySQL does not drop an unused join by itself.
		if ( null !== $only_owner ) {
			$from   .= ' JOIN %i c ON c.id = s.contact_id';
			$args[]  = $p . 'contacts';
			$where[] = 'c.owner_user_id = %d';
			$args[]  = $only_owner;
		}
		foreach ( array(
			'form_id'    => '%d',
			'status'     => '%s',
			'contact_id' => '%d',
		) as $column => $placeholder ) {
			if ( isset( $filters[ $column ] ) ) {
				$where[] = "s.$column = $placeholder";
				$args[]  = $filters[ $column ];
			}
		}
		if ( isset( $filters['created_since'] ) ) {
			$where[] = 's.created_at >= %s';
			$args[]  = (string) $filters['created_since'];
		}
		$sql = $from . ' WHERE ' . implode( ' AND ', $where );
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $filters['cursor'] ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, ...$args ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$limit = max( 1, min( 100, (int) ( $filters['limit'] ?? 25 ) ) );
		$after = Page::after_id( $filters['cursor'] ?? null );
		if ( null !== $after ) {
			$sql   .= ' AND s.id < %d';
			$args[] = $after;
		}
		$args[] = $limit + 1;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT s.* ' . $sql . ' ORDER BY s.id DESC LIMIT %d', ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		$last = end( $rows );
		return new Page( array_map( array( $this, 'hydrate' ), $rows ), $more && $last ? Page::cursor_for( (int) $last['id'] ) : null, $total );
	}

	/**
	 * Submissions (any status) from an IP hash since a moment.
	 *
	 * @param string $ip_hash Hashed IP.
	 * @param string $utc     UTC datetime.
	 */
	public function count_since( string $ip_hash, string $utc ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_at >= %s', $wpdb->prefix . 'kwazi_submissions', $ip_hash, $utc ) );
	}

	/**
	 * Submissions per form and status since a moment, visible to the reader.
	 *
	 * @param string   $utc        UTC datetime.
	 * @param int|null $only_owner Only submissions of contacts owned by this user (none without a contact).
	 * @return array<int, array{received: int, spam: int}>
	 */
	public function counts_by_form( string $utc, ?int $only_owner ): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$where = array( 's.created_at >= %s' );
		$args  = array( $p . 'submissions', $utc );
		$from  = 'FROM %i s';
		// Same rules as find().
		if ( null !== $only_owner ) {
			$from   .= ' JOIN %i c ON c.id = s.contact_id';
			$args    = array( $p . 'submissions', $p . 'contacts', $utc );
			$where[] = 'c.owner_user_id = %d';
			$args[]  = $only_owner;
		}
		$counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT s.form_id, s.status, COUNT(*) AS n ' . $from . ' WHERE ' . implode( ' AND ', $where ) . ' GROUP BY s.form_id, s.status', ...$args ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.
			$counts[ (int) $row->form_id ]                        ??= array(
				'received' => 0,
				'spam'     => 0,
			);
			$counts[ (int) $row->form_id ][ (string) $row->status ] = (int) $row->n;
		}
		return $counts;
	}

	/**
	 * Records a consent given through a submission.
	 *
	 * @param int    $contact_id    Internal contact id.
	 * @param int    $submission_id Internal submission id.
	 * @param int    $form_id       Form id.
	 * @param string $purpose       Purpose.
	 * @param string $text          Text the person saw.
	 * @param string $ip_hash       Hashed IP.
	 * @param string $utc           UTC datetime.
	 */
	public function add_consent( int $contact_id, int $submission_id, int $form_id, string $purpose, string $text, string $ip_hash, string $utc ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'kwazi_consents',
			array(
				'contact_id'    => $contact_id,
				'purpose'       => $purpose,
				'granted'       => 1,
				'verified'      => 0,
				// A public form cannot prove who owns the email address.
				'text_snapshot' => $text,
				'ip_hash'       => $ip_hash,
				'form_id'       => $form_id,
				'submission_id' => $submission_id,
				'created_at'    => $utc,
			)
		);
	}

	/**
	 * Deletes a submission.
	 *
	 * @param int $id Internal id.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'kwazi_submissions', array( 'id' => $id ) );
	}

	/**
	 * Deletes spam received before a moment. Spam never has consents or a contact.
	 *
	 * @param string $utc UTC datetime.
	 * @return int Number removed.
	 */
	public function delete_spam_before( string $utc ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Daily clean-up.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'spam' AND created_at < %s", $wpdb->prefix . 'kwazi_submissions', $utc ) );
	}

	/**
	 * Submissions of a contact, oldest first.
	 *
	 * @param int $contact_id Internal contact id.
	 * @return Submission[]
	 */
	public function for_contact( int $contact_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d ORDER BY id', $wpdb->prefix . 'kwazi_submissions', $contact_id ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Submissions with exactly this email address as a value, matched like erase(), oldest first.
	 *
	 * @param string $email Email address.
	 * @return Submission[]
	 */
	public function mentioning( string $email ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE data LIKE %s ORDER BY id', $wpdb->prefix . 'kwazi_submissions', '%' . $wpdb->esc_like( (string) wp_json_encode( $email ) ) . '%' ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Deletes the submissions of a contact and any submission with exactly this email address as a value.
	 * The address is matched as a whole JSON string (with its quotes), so erasing ann@example.com leaves
	 * joann@example.com alone. Case-insensitive through the column collation, as visitors type it.
	 *
	 * @param int    $contact_id Internal contact id.
	 * @param string $email      Email address.
	 * @return Submission[]
	 */
	public function erase( int $contact_id, string $email ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_submissions';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d OR data LIKE %s', $table, $contact_id, '%' . $wpdb->esc_like( (string) wp_json_encode( $email ) ) . '%' ), ARRAY_A );
		$gone  = array_map( array( $this, 'hydrate' ), $rows );
		if ( array() !== $gone ) {
			$ids = array_map( static fn( Submission $submission ) => (int) $submission->id, $gone );
			$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($in)", $table, ...$ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- An IN() list of %d placeholders, built with its arguments.
		}
		return $gone;
	}

	/**
	 * Column values.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string, mixed>
	 */
	private function row( Submission $submission ): array {
		return array(
			'uuid'            => $submission->uuid,
			'form_id'         => $submission->form_id,
			'contact_id'      => $submission->contact_id,
			'organization_id' => $submission->organization_id,
			'status'          => $submission->status,
			'result'          => $submission->result,
			'data'            => wp_json_encode( (object) $submission->data ),
			'meta'            => wp_json_encode( (object) $submission->meta ),
			'ip_hash'         => $submission->ip_hash,
			'created_at'      => $submission->created_at,
		);
	}

	/**
	 * Row to submission.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Submission {
		$submission                  = new Submission();
		$submission->id              = (int) $row['id'];
		$submission->uuid            = $row['uuid'];
		$submission->form_id         = (int) $row['form_id'];
		$submission->contact_id      = null === $row['contact_id'] ? null : (int) $row['contact_id'];
		$submission->organization_id = null === $row['organization_id'] ? null : (int) $row['organization_id'];
		$submission->status          = $row['status'];
		$submission->result          = $row['result'];
		$submission->data            = (array) json_decode( (string) $row['data'], true );
		$submission->meta            = (array) json_decode( (string) $row['meta'], true );
		$submission->ip_hash         = $row['ip_hash'];
		$submission->created_at      = $row['created_at'];
		return $submission;
	}
}
