<?php
/**
 * Filters for the organization list.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Organization list filters. Unset filters are ignored.
 */
final class OrganizationQuery {

	public ?string $search        = null;
	public ?string $updated_since = null;
	public ?int $owner_user_id    = null;
	public int $limit             = 25;
	public ?string $cursor        = null;
}
