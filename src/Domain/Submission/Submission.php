<?php
/**
 * A form submission, kept as sent, before and regardless of what happens to the contact.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submission entity.
 */
final class Submission {

	public const STATUSES = array( 'received', 'spam' );
	public const RESULTS  = array( 'created', 'matched', 'no_contact', 'failed' );

	public ?int $id              = null;
	public string $uuid          = '';
	public int $form_id          = 0;
	public ?int $contact_id      = null;
	public ?int $organization_id = null;
	public string $status        = 'received';
	public ?string $result       = null;
	public string $ip_hash       = '';
	public string $created_at    = '';

	/**
	 * Submitted values by target (e.g. contact.email), and consents by purpose (text shown).
	 *
	 * @var array<string, mixed>
	 */
	public array $data = array();

	/**
	 * Context: form name, page URL, spam reason, error.
	 *
	 * @var array<string, mixed>
	 */
	public array $meta = array();

	/**
	 * Linked contact the reader may see, read-only: id, name.
	 *
	 * @var array{id: string, name: string}|null
	 */
	public ?array $contact = null;

	/**
	 * Linked organization, read-only: id, name.
	 *
	 * @var array{id: string, name: string}|null
	 */
	public ?array $organization = null;
}
