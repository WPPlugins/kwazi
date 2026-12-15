<?php
/**
 * A company, association or other organization.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Organization record. Times are UTC (Y-m-d H:i:s).
 */
final class Organization {

	public ?int $id             = null;
	public string $uuid         = '';
	public string $name         = '';
	public string $vat_number   = '';
	public string $email        = '';
	public string $phone        = '';
	public string $website      = '';
	public string $address_line = '';
	public string $postal_code  = '';
	public string $city         = '';
	public string $country      = '';
	public ?int $owner_user_id  = null;
	public string $created_at   = '';
	public string $updated_at   = '';
	public ?string $deleted_at  = null;
	/**
	 * Custom field values by field key.
	 *
	 * @var array<string, mixed>
	 */
	public array $fields = array();
	/**
	 * Linked people the reader may see, read-only. Null when not counted.
	 *
	 * @var int|null
	 */
	public ?int $contacts_count = null;
	/**
	 * Most recent organization-level timeline entry, read-only: type, created_at.
	 *
	 * @var array{type: string, created_at: string}|null
	 */
	public ?array $last_activity = null;
}
