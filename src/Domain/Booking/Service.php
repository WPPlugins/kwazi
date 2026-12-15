<?php
/**
 * A bookable service: length, buffers, place, who does it and how it is confirmed.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Service entity.
 */
final class Service {

	public const LOCATIONS     = array( 'in_person', 'client', 'phone', 'online' );
	public const CONFIRMATIONS = array( 'auto', 'review' );

	public ?int $id                 = null;
	public string $uuid             = '';
	public string $name             = '';
	public string $description      = '';
	public int $duration_min        = 30;
	public int $buffer_before       = 0;
	public int $buffer_after        = 0;
	public ?string $price           = null;
	public string $location_type    = 'in_person';
	public string $location_details = '';
	public string $confirmation     = 'auto';
	public bool $bookable_online    = true;
	public ?int $min_notice_min     = null;
	public ?int $max_advance_days   = null;
	public ?int $form_id            = null;
	public int $sort_order          = 0;
	public ?string $archived_at     = null;
	public string $created_at       = '';
	public string $updated_at       = '';

	/**
	 * User ids of the staff members who do this service.
	 *
	 * @var int[]
	 */
	public array $staff = array();
}
