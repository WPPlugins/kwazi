<?php
/**
 * Services and who does them, in the Kwazi tables.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\Service;
use Kwazi\Domain\Booking\ServiceRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the ServiceRepository port.
 */
final class WpServiceRepository implements ServiceRepository {

	/**
	 * Inserts with its staff.
	 *
	 * @param Service $service New service.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Service $service ): Service {
		global $wpdb;
		Transaction::run(
			function () use ( $service, $wpdb ) {
				Transaction::check( $wpdb->insert( $wpdb->prefix . 'kwazi_services', $this->row( $service ) ) );
				$service->id = (int) $wpdb->insert_id;
				$this->save_staff( $service );
			}
		);
		return $service;
	}

	/**
	 * Saves a service and its staff.
	 *
	 * @param Service $service Existing service.
	 */
	public function update( Service $service ): void {
		global $wpdb;
		Transaction::run(
			function () use ( $service, $wpdb ) {
				Transaction::check( $wpdb->update( $wpdb->prefix . 'kwazi_services', $this->row( $service ), array( 'id' => $service->id ) ) );
				$this->save_staff( $service );
			}
		);
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Service {
		global $wpdb;
		if ( '' === $uuid ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_services', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * In display order.
	 *
	 * @param bool $include_archived Include archived services.
	 * @return Service[]
	 */
	public function all( bool $include_archived ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE %d = 1 OR archived_at IS NULL ORDER BY sort_order, name, id',
				$wpdb->prefix . 'kwazi_services',
				(int) $include_archived
			),
			ARRAY_A
		);
		return $this->hydrate( $rows );
	}

	/**
	 * Replaces the services of a staff member.
	 *
	 * @param int   $user_id     Staff member.
	 * @param int[] $service_ids Internal ids.
	 */
	public function set_services_of( int $user_id, array $service_ids ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_staff_services';
		Transaction::run(
			static function () use ( $wpdb, $table, $user_id, $service_ids ) {
				Transaction::check( $wpdb->delete( $table, array( 'user_id' => $user_id ) ) );
				foreach ( $service_ids as $service_id ) {
					Transaction::check(
						$wpdb->insert(
							$table,
							array(
								'user_id'    => $user_id,
								'service_id' => (int) $service_id,
							)
						)
					);
				}
			}
		);
	}

	/**
	 * Replaces the staff of a service.
	 *
	 * @param Service $service Service with an id.
	 */
	private function save_staff( Service $service ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_staff_services';
		Transaction::check( $wpdb->delete( $table, array( 'service_id' => $service->id ) ) );
		foreach ( $service->staff as $user_id ) {
			Transaction::check(
				$wpdb->insert(
					$table,
					array(
						'user_id'    => $user_id,
						'service_id' => $service->id,
					)
				)
			);
		}
	}

	/**
	 * Column values.
	 *
	 * @param Service $service Service.
	 * @return array<string, mixed>
	 */
	private function row( Service $service ): array {
		return array(
			'uuid'             => $service->uuid,
			'name'             => $service->name,
			'description'      => $service->description,
			'duration_min'     => $service->duration_min,
			'buffer_before'    => $service->buffer_before,
			'buffer_after'     => $service->buffer_after,
			'price'            => $service->price,
			'location_type'    => $service->location_type,
			'location_details' => $service->location_details,
			'confirmation'     => $service->confirmation,
			'bookable_online'  => (int) $service->bookable_online,
			'min_notice_min'   => $service->min_notice_min,
			'max_advance_days' => $service->max_advance_days,
			'form_id'          => $service->form_id,
			'sort_order'       => $service->sort_order,
			'archived_at'      => $service->archived_at,
			'created_at'       => $service->created_at,
			'updated_at'       => $service->updated_at,
		);
	}

	/**
	 * Rows to services, with their staff in one query.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return Service[]
	 */
	private function hydrate( array $rows ): array {
		global $wpdb;
		if ( array() === $rows ) {
			return array();
		}
		$ids   = array_map( static fn( array $row ) => (int) $row['id'], $rows );
		$staff = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT service_id, user_id FROM %i WHERE service_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY user_id', $wpdb->prefix . 'kwazi_staff_services', ...$ids ) ) as $link ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders only.
			$staff[ (int) $link->service_id ][] = (int) $link->user_id;
		}
		return array_map(
			static function ( array $row ) use ( $staff ) {
				$service                   = new Service();
				$service->id               = (int) $row['id'];
				$service->uuid             = (string) $row['uuid'];
				$service->name             = (string) $row['name'];
				$service->description      = (string) $row['description'];
				$service->duration_min     = (int) $row['duration_min'];
				$service->buffer_before    = (int) $row['buffer_before'];
				$service->buffer_after     = (int) $row['buffer_after'];
				$service->price            = null === $row['price'] ? null : (string) $row['price'];
				$service->location_type    = (string) $row['location_type'];
				$service->location_details = (string) $row['location_details'];
				$service->confirmation     = (string) $row['confirmation'];
				$service->bookable_online  = (bool) $row['bookable_online'];
				$service->min_notice_min   = null === $row['min_notice_min'] ? null : (int) $row['min_notice_min'];
				$service->max_advance_days = null === $row['max_advance_days'] ? null : (int) $row['max_advance_days'];
				$service->form_id          = null === $row['form_id'] ? null : (int) $row['form_id'];
				$service->sort_order       = (int) $row['sort_order'];
				$service->archived_at      = $row['archived_at'];
				$service->created_at       = (string) $row['created_at'];
				$service->updated_at       = (string) $row['updated_at'];
				$service->staff            = $staff[ (int) $row['id'] ] ?? array();
				return $service;
			},
			$rows
		);
	}
}
