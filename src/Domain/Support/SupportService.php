<?php
/**
 * Help & support (docs/specs/support.md): a question, bug or idea goes to Kwazi's support service,
 * which answers with a ticket number; replies come by email. Only a person in the app can send:
 * an AI assistant reads visitors' text and must not be talked into sending data out. The technical
 * info goes along only when ticked, exactly as previewed.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Support;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\UnavailableException;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Domain\Telemetry\TelemetryChannel;
use Kwazi\Domain\Telemetry\UsageStats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Support requests.
 */
final class SupportService {

	public const TYPES = array( 'question', 'bug', 'idea' );

	/**
	 * Wires the service.
	 *
	 * @param UsageStats       $usage       Versions and apps for the technical info.
	 * @param TelemetryChannel $channel     The way to Kwazi (same service as the statistics).
	 * @param Permissions      $permissions Permission checks.
	 * @param Events           $events      Event bus.
	 */
	public function __construct(
		private readonly UsageStats $usage,
		private readonly TelemetryChannel $channel,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Whether a message can be sent, and the technical info it would carry.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array{live: bool, environment: array<string, mixed>}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		return array(
			'live'        => $this->channel->live(),
			'environment' => $this->environment(),
		);
	}

	/**
	 * Sends a question, bug or idea to Kwazi.
	 *
	 * @param Actor                $actor Actor; needs kwazi_view_contacts, in the app.
	 * @param array<string, mixed> $data  type, subject, message, reply_to, include_environment.
	 * @return array{ticket: string} The ticket number; empty when Kwazi gave none.
	 *
	 * @throws ForbiddenException   Not a person in the app.
	 * @throws ValidationException  Errors by field.
	 * @throws UnavailableException No address yet, or Kwazi did not accept it.
	 */
	public function send( Actor $actor, array $data ): array {
		$this->require( $actor );
		ForbiddenException::unless_in_person( $actor, 'support' );
		$body   = array( 'type' => $data['type'] ?? null );
		$errors = array_fill_keys( array_map( 'strval', array_keys( array_diff_key( $data, array_flip( array( 'type', 'subject', 'message', 'reply_to', 'include_environment' ) ) ) ) ), 'unknown_field' );
		if ( ! in_array( $body['type'], self::TYPES, true ) ) {
			$errors['type'] = 'invalid';
		}
		foreach ( array( 'subject', 'message', 'reply_to' ) as $field ) {
			try {
				$body[ $field ] = match ( $field ) {
					'subject' => Input::line( $data['subject'] ?? '', 150 ),
					'message' => Input::text( $data['message'] ?? '', 5000 ),
					default => Input::email( $data['reply_to'] ?? '' ),
				};
				if ( '' === $body[ $field ] ) {
					$errors[ $field ] = 'required';
				}
			} catch ( \InvalidArgumentException $e ) {
				$errors[ $field ] = $e->getMessage();
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		if ( ! $this->channel->live() ) {
			UnavailableException::raise( 'offline' );
		}
		$with = true === ( $data['include_environment'] ?? false );
		if ( $with ) {
			$body['environment'] = $this->environment();
		}
		$answer = $this->channel->request( 'support', $body );
		if ( null === $answer ) {
			UnavailableException::raise( 'failed' );
		}
		// Only a plain ticket number is used; the rest of the answer is ignored.
		$ticket = is_string( $answer['ticket'] ?? null ) && 1 === preg_match( '/^[A-Z0-9-]{1,32}$/', $answer['ticket'] ) ? $answer['ticket'] : '';
		$this->events->dispatch(
			'support_request_sent',
			array(
				array(
					'type'        => $body['type'],
					'ticket'      => $ticket,
					'environment' => $with,
				),
				$actor,
			)
		);
		return array( 'ticket' => $ticket );
	}

	/**
	 * The technical info: versions, locale, multisite and apps. Nothing about people or content.
	 *
	 * @return array<string, mixed>
	 */
	private function environment(): array {
		return $this->usage->environment() + $this->usage->apps();
	}

	/**
	 * Requires kwazi_view_contacts: everyone with access to Kwazi.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::VIEW_CONTACTS ) ) {
			ForbiddenException::raise( Capability::VIEW_CONTACTS );
		}
	}
}
