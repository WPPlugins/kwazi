<?php
/**
 * Which forms booking uses: the default details form and the forms set on services.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Form\FormUsers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking as a user of forms.
 */
final class BookingFormUse implements FormUsers {

	/**
	 * Wires the helper.
	 *
	 * @param ServiceRepository    $services Services.
	 * @param BookingSettingsStore $store    Settings, for the default form.
	 */
	public function __construct(
		private readonly ServiceRepository $services,
		private readonly BookingSettingsStore $store
	) {
	}

	/**
	 * Forms that booking uses, by form id.
	 *
	 * @return array<int, array{default: bool, services: array<int, array{id: string, name: string}>}>
	 */
	public function booking(): array {
		$out     = array();
		$default = BookingSettings::from( $this->store->booking() )->form_id;
		if ( null !== $default ) {
			$out[ $default ] = array(
				'default'  => true,
				'services' => array(),
			);
		}
		foreach ( $this->services->all( false ) as $service ) {
			if ( null === $service->form_id ) {
				continue;
			}
			$out[ $service->form_id ]             ??= array(
				'default'  => false,
				'services' => array(),
			);
			$out[ $service->form_id ]['services'][] = array(
				'id'   => $service->uuid,
				'name' => $service->name,
			);
		}
		return $out;
	}
}
