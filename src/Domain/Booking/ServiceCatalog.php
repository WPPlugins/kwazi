<?php
/**
 * Services: everyone with access reads them, managers change them. A service is never deleted,
 * only archived, so its history stays readable.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Form\FormRepository;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Service use cases.
 */
final class ServiceCatalog {

	private const WRITABLE = array( 'name', 'description', 'duration_min', 'buffer_before', 'buffer_after', 'price', 'location_type', 'location_details', 'confirmation', 'bookable_online', 'min_notice_min', 'max_advance_days', 'form_id', 'sort_order', 'staff', 'archived' );

	/**
	 * Wires the service.
	 *
	 * @param ServiceRepository    $services    Storage.
	 * @param Permissions          $permissions Permission checks.
	 * @param Events               $events      Event bus.
	 * @param FormRepository       $forms       Forms, for the details step.
	 * @param BookingSettingsStore $settings    Booking settings, for the mode of a new service.
	 */
	public function __construct(
		private readonly ServiceRepository $services,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly FormRepository $forms,
		private readonly BookingSettingsStore $settings
	) {
	}

	/**
	 * Services in display order.
	 *
	 * @param Actor $actor            Actor; needs kwazi_view_contacts.
	 * @param bool  $include_archived Include archived services.
	 * @return Service[]
	 */
	public function all( Actor $actor, bool $include_archived = false ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->services->all( $include_archived );
	}

	/**
	 * One service, archived or not.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $uuid  Public id.
	 */
	public function get( Actor $actor, string $uuid ): Service {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->services->by_uuid( $uuid ) ?? NotFoundException::raise( 'service' );
	}

	/**
	 * Creates a service.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  See WRITABLE; name and duration_min are required. Without
	 *                                    confirmation the default mode of the booking settings applies.
	 */
	public function create( Actor $actor, array $data ): Service {
		$this->require( $actor, Capability::MANAGE_CRM );
		$service               = new Service();
		$service->confirmation = BookingSettings::from( $this->settings->booking() )->default_confirmation;
		$this->apply( $service, $data, true );
		$service->uuid       = Uuid::v7();
		$service->created_at = gmdate( 'Y-m-d H:i:s' );
		$service->updated_at = $service->created_at;
		$this->services->insert( $service );
		$this->events->dispatch( 'service_created', array( $service, $actor ) );
		return $service;
	}

	/**
	 * Changes what is sent; archived: true archives, false restores.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param string               $uuid  Public id.
	 * @param array<string, mixed> $data  See WRITABLE.
	 */
	public function update( Actor $actor, string $uuid, array $data ): Service {
		$this->require( $actor, Capability::MANAGE_CRM );
		$service = $this->services->by_uuid( $uuid ) ?? NotFoundException::raise( 'service' );
		$this->apply( $service, $data, false );
		$service->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->services->update( $service );
		$this->events->dispatch( 'service_updated', array( $service, $actor ) );
		return $service;
	}

	/**
	 * Archives a service: not bookable any more, history stays.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $uuid  Public id.
	 */
	public function archive( Actor $actor, string $uuid ): Service {
		return $this->update( $actor, $uuid, array( 'archived' => true ) );
	}

	/**
	 * Validates input and writes it onto the service.
	 *
	 * @param Service              $service  Service.
	 * @param array<string, mixed> $data     Input.
	 * @param bool                 $creating Whether name and duration are required.
	 *
	 * @throws ValidationException Errors by field.
	 */
	private function apply( Service $service, array $data, bool $creating ): void {
		$errors = array();
		foreach ( array_diff( array_keys( $data ), self::WRITABLE ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		if ( $creating ) {
			$data += array(
				'name'         => '',
				'duration_min' => null,
			);
		}
		$int = static function ( mixed $value, int $min, int $max ): ?int {
			$number = is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^-?\d+$/', $value ) ) ? (int) $value : null;
			return null !== $number && $number >= $min && $number <= $max ? $number : null;
		};

		foreach ( $data as $key => $value ) {
			switch ( $key ) {
				case 'name':
				case 'location_details':
				case 'description':
					if ( 'name' === $key && is_string( $value ) ) {
						// A name is plain text in mails, calendars and the widget (B66); only tag-shaped parts go, so "< 12" stays.
						$value = (string) preg_replace( '/<[^<>]*>/', '', $value );
					}
					try {
						$text = 'description' === $key ? Input::text( $value, 2000 ) : Input::line( $value, 'name' === $key ? 190 : 255 );
					} catch ( \InvalidArgumentException $e ) {
						$errors[ $key ] = $e->getMessage();
						break;
					}
					if ( 'name' === $key && '' === $text ) {
						$errors[ $key ] = 'required';
						break;
					}
					$service->$key = $text;
					break;
				case 'duration_min':
				case 'buffer_before':
				case 'buffer_after':
				case 'sort_order':
					$limits = array(
						'duration_min'  => array( 1, 1440 ),
						'buffer_before' => array( 0, 480 ),
						'buffer_after'  => array( 0, 480 ),
						'sort_order'    => array( -99999, 99999 ),
					)[ $key ];
					$number = $int( $value, $limits[0], $limits[1] );
					if ( null === $number ) {
						$errors[ $key ] = 'invalid';
					} else {
						$service->$key = $number;
					}
					break;
				case 'min_notice_min':
				case 'max_advance_days':
					$number = null === $value || '' === $value ? null : $int( $value, 'min_notice_min' === $key ? 0 : 1, 'min_notice_min' === $key ? 43200 : 730 );
					if ( null !== $value && '' !== $value && null === $number ) {
						$errors[ $key ] = 'invalid';
					} else {
						$service->$key = $number;
					}
					break;
				case 'price':
					$price = is_int( $value ) || is_float( $value ) ? (string) $value : $value;
					if ( null === $price || '' === $price ) {
						$service->price = null;
					} elseif ( is_string( $price ) && 1 === preg_match( '/^\d{1,8}([.,]\d{1,2})?$/', $price ) ) {
						$service->price = number_format( (float) str_replace( ',', '.', $price ), 2, '.', '' );
					} else {
						$errors[ $key ] = 'invalid';
					}
					break;
				case 'location_type':
				case 'confirmation':
					if ( in_array( $value, 'location_type' === $key ? Service::LOCATIONS : Service::CONFIRMATIONS, true ) ) {
						$service->$key = $value;
					} else {
						$errors[ $key ] = 'invalid_option';
					}
					break;
				case 'bookable_online':
				case 'archived':
					if ( ! is_bool( $value ) ) {
						$errors[ $key ] = 'invalid';
					} elseif ( 'archived' === $key ) {
						$service->archived_at = $value ? ( $service->archived_at ?? gmdate( 'Y-m-d H:i:s' ) ) : null;
					} else {
						$service->bookable_online = $value;
					}
					break;
				case 'form_id':
					$form = null === $value ? null : $int( $value, 1, PHP_INT_MAX );
					if ( null !== $value && null === $form ) {
						$errors[ $key ] = 'invalid';
					} elseif ( null !== $form && null !== $this->form_error( $form ) ) {
						$errors[ $key ] = $this->form_error( $form );
					} else {
						$service->form_id = $form;
					}
					break;
				case 'staff':
					$staff = is_array( $value ) ? array_values( array_unique( array_map( static fn( $id ) => is_numeric( $id ) ? (int) $id : 0, $value ) ) ) : null;
					if ( null === $staff || array() !== array_filter( $staff, fn( int $id ) => ! $this->permissions->is_staff( $id ) ) ) {
						$errors[ $key ] = 'invalid_staff';
					} else {
						$service->staff = $staff;
					}
					break;
			}//end switch
		}//end foreach
		// A phone appointment needs a number, so its form needs a phone field (B13, Boyd 2026-10-29).
		$form_id = $service->form_id ?? BookingSettings::from( $this->settings->booking() )->form_id;
		$form    = 'phone' === $service->location_type && null !== $form_id && ! isset( $errors['form_id'] ) ? $this->forms->by_id( $form_id ) : null;
		if ( null !== $form && ! $form->asks_phone() ) {
			$errors['form_id'] = 'needs_phone';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
	}

	/**
	 * Why a form cannot be the details step, or null: it must exist and ask for an email address
	 * (required), so every booking has a contact to mail.
	 *
	 * @param int $form_id Form id.
	 */
	private function form_error( int $form_id ): ?string {
		$form = $this->forms->by_id( $form_id );
		if ( null === $form ) {
			return 'not_found';
		}
		return $form->asks_email() ? null : 'needs_email';
	}

	/**
	 * Requires a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}
}
