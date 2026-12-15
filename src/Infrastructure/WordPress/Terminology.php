<?php
/**
 * The words for the main things in Kwazi (Fase 6c, Q3). Core stays neutral; sector add-ons call
 * them otherwise through kwazi_terminology (a client, a viewing…).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Words used in menus, navigation and page titles.
 */
final class Terminology {

	/**
	 * The words, after the filter: plain text of at most 40 characters, the default when empty.
	 *
	 * @return array<string, string>
	 */
	public static function get(): array {
		$defaults = array(
			'contact'      => __( 'Contact', 'kwazi' ),
			'contacts'     => __( 'Contacts', 'kwazi' ),
			'appointment'  => __( 'Appointment', 'kwazi' ),
			'appointments' => __( 'Appointments', 'kwazi' ),
			'service'      => __( 'Service', 'kwazi' ),
			'services'     => __( 'Services', 'kwazi' ),
		);
		/**
		 * Renames the main things in Kwazi. Return the same keys with translated words.
		 *
		 * @param array<string, string> $terms contact, contacts, appointment, appointments, service, services.
		 */
		// A filter can return anything: keep only strings of the known keys.
		$filtered = (array) apply_filters( 'kwazi_terminology', $defaults );
		$out      = array();
		foreach ( $defaults as $key => $default ) {
			$word        = is_string( $filtered[ $key ] ?? null ) ? mb_substr( sanitize_text_field( $filtered[ $key ] ), 0, 40 ) : '';
			$out[ $key ] = '' === $word ? $default : $word;
		}
		return $out;
	}
}
