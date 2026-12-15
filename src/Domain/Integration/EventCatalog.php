<?php
/**
 * The public events (Fase 4a): a stable, dotted name per domain event, as webhooks and the API
 * docs show them, with the app that produces it. The WordPress actions stay kwazi_<name>.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

use Kwazi\Domain\App\AppRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event names and their apps.
 */
final class EventCatalog {

	/**
	 * Public name → app. An internal change (such as a note on an appointment) is not listed.
	 */
	public const EVENTS = array(
		'contact.created'           => 'contacts',
		'contact.updated'           => 'contacts',
		'contact.deleted'           => 'contacts',
		'contact.restored'          => 'contacts',
		'contact.merged'            => 'contacts',
		'contact.erased'            => 'contacts',
		// Exactly which tags came or went, so a webhook can follow one tag (Boyd, 2026-10-29).
		'contact.tagged'            => 'contacts',
		'contact.untagged'          => 'contacts',
		'organization.created'      => 'contacts',
		'organization.updated'      => 'contacts',
		'organization.deleted'      => 'contacts',
		'organization.restored'     => 'contacts',
		'organization.merged'       => 'contacts',
		// A yes or no to marketing emails, so email tools stay in step (Boyd, 2026-10-16).
		'marketing.subscribed'      => 'contacts',
		'marketing.unsubscribed'    => 'contacts',
		// A note on a contact's timeline (Boyd, 2026-10-24, B11).
		'note.added'                => 'contacts',
		'form.submitted'            => 'forms',
		// So a mirror of form.submitted can let go of personal data (B11).
		'submission.deleted'        => 'forms',
		'appointment.booked'        => 'booking',
		'appointment.confirmed'     => 'booking',
		'appointment.declined'      => 'booking',
		'appointment.rescheduled'   => 'booking',
		'appointment.place_changed' => 'booking',
		'appointment.cancelled'     => 'booking',
		'appointment.completed'     => 'booking',
		'appointment.no_show'       => 'booking',
	);

	/**
	 * The public name of a domain event (contact_created → contact.created), or null.
	 *
	 * @param string $action Event name without the kwazi_ prefix.
	 */
	public static function from_action( string $action ): ?string {
		$name = (string) preg_replace( '/_/', '.', $action, 1 );
		return isset( self::EVENTS[ $name ] ) ? $name : null;
	}

	/**
	 * The domain event of a public name (contact.created → contact_created).
	 *
	 * @param string $name Public name.
	 */
	public static function action( string $name ): string {
		return str_replace( '.', '_', $name );
	}

	/**
	 * The public events of the apps that are on.
	 *
	 * @param AppRegistry $apps Apps.
	 * @return string[]
	 */
	public static function available( AppRegistry $apps ): array {
		return array_keys( array_filter( self::EVENTS, array( $apps, 'is_enabled' ) ) );
	}
}
