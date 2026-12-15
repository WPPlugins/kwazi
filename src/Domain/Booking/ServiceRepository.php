<?php
/**
 * Port: services and who does them.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Service persistence.
 */
interface ServiceRepository {

	/**
	 * Inserts with its staff and sets the id.
	 *
	 * @param Service $service New service.
	 */
	public function insert( Service $service ): Service;

	/**
	 * Saves a service and its staff.
	 *
	 * @param Service $service Existing service.
	 */
	public function update( Service $service ): void;

	/**
	 * By public id, archived ones included.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Service;

	/**
	 * Services in display order (sort order, then name).
	 *
	 * @param bool $include_archived Include archived services.
	 * @return Service[]
	 */
	public function all( bool $include_archived ): array;

	/**
	 * Replaces the services a staff member does.
	 *
	 * @param int   $user_id     Staff member.
	 * @param int[] $service_ids Internal service ids.
	 */
	public function set_services_of( int $user_id, array $service_ids ): void;
}
