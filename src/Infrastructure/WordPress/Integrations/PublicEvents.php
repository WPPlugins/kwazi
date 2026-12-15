<?php
/**
 * Public events (Fase 4a): every domain event of the catalogue becomes one kwazi_public_event with
 * { event, id, occurred_at, data } in the shapes of the REST API. Webhooks send it, the audit log
 * reads it. Never in it: the manage-token hash, the meeting link, an appointment's internal note
 * and reasons, the hashed IP, internal diagnostics, or anything of an erased contact but its id.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Integration\EventCatalog;
use Kwazi\Domain\Organization\Organization;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domain events → public events.
 */
final class PublicEvents {

	/**
	 * Listens to the domain events of the catalogue.
	 */
	public static function register(): void {
		foreach ( self::actions() as $action ) {
			add_action(
				'kwazi_' . $action, // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Event names are snake_case constants.
				static function ( ...$args ) use ( $action ): void {
					self::fire( $action, $args );
				},
				10,
				3
			);
		}
	}

	/**
	 * The domain events that have a public name.
	 *
	 * @return string[]
	 */
	public static function actions(): array {
		return array_map( array( EventCatalog::class, 'action' ), array_keys( EventCatalog::EVENTS ) );
	}

	/**
	 * Fires kwazi_public_event( $event, $actor ); the actor is for the audit log, not the body.
	 *
	 * @param string       $action Domain event.
	 * @param array<mixed> $args   Its arguments.
	 */
	private static function fire( string $action, array $args ): void {
		$actor = null;
		foreach ( $args as $arg ) {
			if ( $arg instanceof Actor ) {
				$actor = $arg;
			}
		}
		$event = array(
			'event'       => (string) EventCatalog::from_action( $action ),
			'id'          => 'evt_' . Uuid::v7(),
			'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'data'        => self::data( $action, $args ),
		);

		/**
		 * A public event happened (Fase 4): webhooks and the audit log listen.
		 *
		 * @param array<string, mixed> $event { event, id, occurred_at, data }.
		 * @param Actor|null           $actor Who did it; null for a visitor's form submission.
		 */
		do_action( 'kwazi_public_event', $event, $actor );
	}

	/**
	 * The data of an event.
	 *
	 * @param string       $action Domain event.
	 * @param array<mixed> $args   Its arguments.
	 * @return array<string, mixed>
	 */
	private static function data( string $action, array $args ): array {
		$subject = $args[0] ?? null;
		if ( 'contact_erased' === $action ) {
			return array( 'contact' => array( 'id' => (string) $subject ) );
		}
		if ( $subject instanceof Contact ) {
			return array( 'contact' => Json::contact( $subject ) ) + self::extra( $action, $args );
		}
		if ( $subject instanceof Organization ) {
			return array( 'organization' => Json::organization( $subject ) ) + self::extra( $action, $args );
		}
		if ( $subject instanceof Appointment ) {
			$appointment = Json::appointment( self::read( static fn() => Plugin::services()->appointments()->get( Actor::system( 'system' ), $subject->uuid ), $subject ) );
			// Only for the team, shown by the REST API: the meeting link (decision 2026-10-13), the
			// internal note and the internal reason for cancelling or declining (never in a client mail).
			unset( $appointment['meeting_url'], $appointment['notes'], $appointment['cancel_reason'] );
			return array( 'appointment' => $appointment );
		}
		if ( 'note_added' === $action && $subject instanceof Activity && ( $args[1] ?? null ) instanceof Contact ) {
			// The note as POST /contacts/{id}/notes answers it, with only the id of its contact.
			return array(
				'note'    => Json::activity( $subject ),
				'contact' => array( 'id' => $args[1]->uuid ),
			);
		}
		if ( 'submission_deleted' === $action && $subject instanceof Submission ) {
			// The values were personal data and are gone: only which submission of which form.
			return array(
				'submission' => array( 'id' => $subject->uuid ),
				'form'       => array( 'id' => $subject->form_id ),
			);
		}
		if ( $subject instanceof Submission && ( $args[1] ?? null ) instanceof Form ) {
			$submission = Json::submission( self::read( static fn() => Plugin::services()->submissions()->get( Actor::system( 'system' ), $subject->uuid ), $subject ) );
			// Internal diagnostics (spam check, processing error) stay inside Kwazi.
			unset( $submission['spam_reason'], $submission['error'] );
			return array(
				'submission' => $submission,
				'form'       => array(
					'id'   => $args[1]->id,
					'name' => $args[1]->name,
				),
			);
		}
		return array();
	}

	/**
	 * The record as the REST API reads it, with its client, organization and booking form (only
	 * filled on reading); the event's own copy when it can no longer be read.
	 *
	 * @param callable $read    Reads the record.
	 * @param object   $subject The event's copy.
	 * @return object
	 *
	 * @phpstan-template T of object
	 * @phpstan-param callable(): T $read
	 * @phpstan-param T $subject
	 * @phpstan-return T
	 */
	private static function read( callable $read, object $subject ): object {
		try {
			return $read();
		} catch ( KwaziException $e ) {
			return $subject;
		}
	}

	/**
	 * What changed on an update, or which record a merge removed.
	 *
	 * @param string       $action Domain event.
	 * @param array<mixed> $args   Its arguments.
	 * @return array<string, mixed>
	 */
	private static function extra( string $action, array $args ): array {
		if ( str_ends_with( $action, '_updated' ) && is_array( $args[1] ?? null ) ) {
			return array( 'changed' => array_map( 'strval', array_keys( $args[1] ) ) );
		}
		if ( str_ends_with( $action, '_merged' ) && is_string( $args[1] ?? null ) ) {
			return array( 'merged_id' => $args[1] );
		}
		if ( in_array( $action, array( 'contact_tagged', 'contact_untagged' ), true ) && is_array( $args[1] ?? null ) ) {
			return array( 'tags' => array_values( array_map( 'strval', $args[1] ) ) );
		}
		return array();
	}
}
