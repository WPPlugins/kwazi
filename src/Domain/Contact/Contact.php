<?php
/**
 * A person.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact record. Times are UTC (Y-m-d H:i:s).
 */
final class Contact {

	public const STATUSES = array( 'lead', 'customer', 'inactive' );

	public ?int $id            = null;
	public string $uuid        = '';
	public string $first_name  = '';
	public string $last_name   = '';
	public ?string $email      = null;
	public string $phone       = '';
	public string $status      = 'lead';
	public string $source      = '';
	public ?int $owner_user_id = null;
	public ?int $wp_user_id    = null;
	/**
	 * Marketing consent: none, pending, subscribed or unsubscribed. Only MarketingService changes it.
	 *
	 * @var string
	 */
	public string $marketing             = 'none';
	public ?string $marketing_updated_at = null;
	public string $created_at            = '';
	public string $updated_at            = '';
	public ?string $deleted_at           = null;
	/**
	 * Tag names.
	 *
	 * @var string[]
	 */
	public array $tags = array();
	/**
	 * Custom field values by field key.
	 *
	 * @var array<string, mixed>
	 */
	public array $fields = array();
	/**
	 * Primary (or first) organization, read-only: id, name, role.
	 *
	 * @var array{id: string, name: string, role: string|null}|null
	 */
	public ?array $organization = null;
	/**
	 * Where the contact came from, read-only here: written through ContactService (docs/specs/herkomst.md).
	 *
	 * @var array{first: Touch|null, last: Touch|null}
	 */
	public array $attribution = array(
		'first' => null,
		'last'  => null,
	);
	/**
	 * Most recent timeline entry, read-only: type, created_at.
	 *
	 * @var array{type: string, created_at: string}|null
	 */
	public ?array $last_activity = null;

	/**
	 * Name to show: full name, else email, else phone.
	 */
	public function display_name(): string {
		$name = trim( $this->first_name . ' ' . $this->last_name );
		return '' !== $name ? $name : ( $this->email ?? $this->phone );
	}
}
