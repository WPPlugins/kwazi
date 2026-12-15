<?php
/**
 * Filters for the contact list.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact list filters. Unset filters are ignored.
 */
final class ContactQuery {

	public ?string $search        = null;
	public ?string $status        = null;
	public ?string $marketing     = null;
	public ?string $tag           = null;
	public ?int $owner_user_id    = null;
	public ?string $organization  = null;
	public ?string $updated_since = null;
	public ?string $created_since = null;
	public ?string $source        = null;

	/**
	 * Origin (herkomst): which touch, first or last, has to match origin_source and origin_medium.
	 *
	 * @var string
	 */
	public string $origin_touch = 'first';

	/**
	 * Origin: contacts whose touch has this source (null = any).
	 *
	 * @var string|null
	 */
	public ?string $origin_source = null;

	/**
	 * Origin: and this medium (null = any).
	 *
	 * @var string|null
	 */
	public ?string $origin_medium = null;

	/**
	 * With an appointment (not cancelled or declined) starting at or after this moment (UTC).
	 *
	 * @var string|null
	 */
	public ?string $appointment_from = null;

	/**
	 * With an appointment starting before this moment (UTC); either end of the period may be open.
	 *
	 * @var string|null
	 */
	public ?string $appointment_to = null;

	/**
	 * Without an appointment (not cancelled or declined) starting at or after this moment (UTC),
	 * also who never had one: "who hasn't been in since…".
	 *
	 * @var string|null
	 */
	public ?string $no_appointment_since = null;

	/**
	 * Only these contacts (public ids), e.g. a selection in the list.
	 *
	 * @var string[]|null
	 */
	public ?array $ids           = null;
	public bool $include_deleted = false;
	public int $limit            = 25;
	public ?string $cursor       = null;
}
