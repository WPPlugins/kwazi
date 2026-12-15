<?php
/**
 * Port: what else uses a form besides pages. Booking uses forms as its details step; forms only know
 * this interface, so the form app does not depend on the booking app.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Users of forms.
 */
interface FormUsers {

	/**
	 * Forms that booking uses, by form id: whether it is the default details form, and which
	 * (not archived) services use it.
	 *
	 * @return array<int, array{default: bool, services: array<int, array{id: string, name: string}>}>
	 */
	public function booking(): array;
}
