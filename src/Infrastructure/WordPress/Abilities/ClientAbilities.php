<?php
/**
 * Abilities of a logged-in client for their own appointments (kwazi/v1/me): the same rights and
 * contact check as the routes. The contact never comes from input.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Booking\PublicBooking;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\ClientContact;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class ClientAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id         = array( 'id' => S::id() );
		$date       = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$permission = static fn() => true === Rest::allow( current_user_can( Capability::PORTAL_CLIENT ), false ) && ClientContact::allowed();
		$common     = array(
			'capability' => Capability::PORTAL_CLIENT,
			'permission' => $permission,
		);
		return array(
			'kwazi/get-own-details'            => $common + array(
				'label'       => __( 'Get my details', 'kwazi' ),
				'description' => __( 'For a logged-in client: the details a form fills in for them (first and last name, email, phone, organization name), keyed by form target such as contact.email.', 'kwazi' ),
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::object(
					array(
						'contact.first_name' => S::string(),
						'contact.last_name'  => S::string(),
						'contact.email'      => S::string(),
						'contact.phone'      => S::string(),
						'organization.name'  => S::string(),
					),
					array()
				),
				'run'         => static fn() => (object) ClientContact::details(),
			),
			'kwazi/list-own-appointments'      => $common + array(
				'label'       => __( 'List my appointments', 'kwazi' ),
				'description' => __( 'For a logged-in client: their own appointments, upcoming first (soonest on top), then the ones that are over. Each says whether it can still be moved or cancelled online and until when.', 'kwazi' ),
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::own_appointment() ),
				'run'         => static fn() => array_map( array( Json::class, 'own_appointment' ), self::booking()->own( ClientContact::current() ) ),
			),
			'kwazi/get-own-free-times'         => $common + array(
				'label'       => __( 'Free times to move my appointment to', 'kwazi' ),
				'description' => __( 'For a logged-in client: free times of the same staff member to move one of their own appointments to, from and to are local days (Y-m-d, at most 31 days apart); the appointment\'s own time counts as free.', 'kwazi' ),
				'kind'        => 'read',
				'input'       => S::input(
					$id + array(
						'from' => $date,
						'to'   => $date,
					),
					array( 'id' )
				),
				'output'      => S::object(
					array(
						'timezone' => S::string(),
						'slots'    => S::list( S::slot() ),
					)
				),
				'run'         => static function ( array $in ) {
					$from = $in['from'] ?? wp_date( 'Y-m-d' );
					return array(
						'timezone' => wp_timezone_string(),
						'slots'    => array_map( array( Json::class, 'slot' ), self::booking()->move_slots_own( ClientContact::current(), $in['id'], $from, $in['to'] ?? $from ) ),
					);
				},
			),
			'kwazi/reschedule-own-appointment' => $common + array(
				'label'       => __( 'Move my appointment', 'kwazi' ),
				'description' => __( 'For a logged-in client: moves one of their own appointments to another free time of the same staff member (starts_at, ISO 8601), with the rules of the manage link. Both sides get an email.', 'kwazi' ),
				'kind'        => 'write',
				'input'       => S::input( $id + array( 'starts_at' => S::string( 40 ) ), array( 'id', 'starts_at' ) ),
				'output'      => S::own_appointment(),
				'run'         => static fn( array $in ) => Json::own_appointment( self::booking()->reschedule_own( ClientContact::current(), $in['id'], $in['starts_at'] ) ),
			),
			'kwazi/cancel-own-appointment'     => $common + array(
				'label'       => __( 'Cancel my appointment', 'kwazi' ),
				'description' => __( 'For a logged-in client: cancels one of their own appointments with the rules of the manage link, until the cancellation deadline. Both sides get an email. It cannot be undone.', 'kwazi' ),
				'kind'        => 'write',
				'destructive' => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::own_appointment(),
				'run'         => static fn( array $in ) => Json::own_appointment( self::booking()->cancel_own( ClientContact::current(), $in['id'] ) ),
			),
		);
	}

	/**
	 * Public booking.
	 */
	private static function booking(): PublicBooking {
		return Plugin::services()->public_booking();
	}
}
