<?php
/**
 * Booking settings and the details of the business (name, address, phone, email for mails,
 * the .ics and the manage page). Everyone on the team reads them, managers change them.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Form\FormRepository;
use Kwazi\Domain\Form\FormService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking settings use cases.
 */
final class BookingSetup {

	/**
	 * Allowed range per number setting.
	 */
	private const RANGES = array(
		'slot_step'           => array( 0, 240 ),
		'min_notice_min'      => array( 0, 43200 ),
		'max_advance_days'    => array( 1, 730 ),
		'cancel_notice_hours' => array( 0, 720 ),
		'reminder_hours'      => array( 1, 168 ),
		'max_open_bookings'   => array( 0, 50 ),
	);

	private const BUSINESS = array( 'name', 'address', 'phone', 'email', 'vat' );

	/**
	 * Wires the service.
	 *
	 * @param BookingSettingsStore $store       Storage.
	 * @param FormRepository       $forms       Forms, to check the chosen one.
	 * @param FormService          $form_service Forms, to make the booking form.
	 * @param Permissions          $permissions Permission checks.
	 * @param Events               $events      Event bus.
	 */
	public function __construct(
		private readonly BookingSettingsStore $store,
		private readonly FormRepository $forms,
		private readonly FormService $form_service,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The booking settings (the business details are in Settings → General); makes the booking
	 * form when there is none.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array<string, mixed>
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$this->booking_form_id();
		return $this->current();
	}

	/**
	 * Changes the booking settings that are sent; the rest stays.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  slot_step, min_notice_min, max_advance_days, cancel_notice_hours,
	 *                                    late_cancel_text, reminder_enabled, reminder_hours, terms_text,
	 *                                    default_confirmation, client_changes, max_open_bookings, form_id.
	 * @return array<string, mixed>
	 *
	 * @throws ValidationException Errors by key, e.g. slot_step: invalid.
	 */
	public function update( Actor $actor, array $data ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		$booking = BookingSettings::from( $this->store->booking() )->to_array();
		$errors  = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( isset( self::RANGES[ $key ] ) ) {
				[ $min, $max ] = self::RANGES[ $key ];
				$number        = is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : null;
				// A grid finer than 5 minutes only makes the list of times unreadable.
				if ( null === $number || $number < $min || $number > $max || ( 'slot_step' === $key && $number > 0 && $number < 5 ) ) {
					$errors[ $key ] = 'invalid';
				} else {
					$booking[ $key ] = $number;
				}
			} elseif ( 'reminder_enabled' === $key || 'client_changes' === $key ) {
				if ( is_bool( $value ) ) {
					$booking[ $key ] = $value;
				} else {
					$errors[ $key ] = 'invalid';
				}
			} elseif ( 'default_confirmation' === $key ) {
				if ( in_array( $value, array( 'auto', 'review' ), true ) ) {
					$booking[ $key ] = $value;
				} else {
					$errors[ $key ] = 'invalid';
				}
			} elseif ( 'late_cancel_text' === $key || 'terms_text' === $key ) {
				try {
					$booking[ $key ] = Input::text( $value, 1000 );
				} catch ( \InvalidArgumentException $e ) {
					$errors[ $key ] = $e->getMessage();
				}
			} elseif ( 'form_id' === $key ) {
				$error = is_int( $value ) ? $this->form_error( $value ) : 'invalid';
				if ( null === $error ) {
					$booking[ $key ] = $value;
				} else {
					$errors[ $key ] = $error;
				}
			} else {
				$errors[ $key ] = 'unknown_field';
			}//end if
		}//end foreach
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$this->store->save_booking( $booking );
		$this->events->dispatch( 'booking_settings_updated', array( $this->current(), $actor ) );
		return $this->current();
	}

	/**
	 * Changes the business details that are sent (Settings → General); the rest stays.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @param mixed $data  name, address, phone, email, vat.
	 * @return array{name: string, address: string, phone: string, email: string, vat: string}
	 *
	 * @throws ForbiddenException  Missing capability, or an AI agent changing the reply address.
	 * @throws ValidationException Errors by key, e.g. business.email: invalid_email.
	 */
	public function update_business( Actor $actor, mixed $data ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		if ( ! is_array( $data ) ) {
			ValidationException::raise( array( 'business' => 'invalid' ) );
		}
		$business = $this->business();
		$errors   = array();
		foreach ( $data as $field => $text ) {
			$field = (string) $field;
			if ( ! in_array( $field, self::BUSINESS, true ) ) {
				$errors[ 'business.' . $field ] = 'unknown_field';
				continue;
			}
			try {
				$business[ $field ] = match ( $field ) {
					'name' => Input::line( $text, 190 ),
					'address' => Input::line( $text, 255 ),
					'phone' => Input::phone( $text ),
					'vat' => Input::line( $text, 50 ),
					default => Input::email( $text ),
				};
			} catch ( \InvalidArgumentException $e ) {
				$errors[ 'business.' . $field ] = $e->getMessage();
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		// Client mails reply to this address; an AI agent (steerable by what it reads) cannot change it.
		if ( 'ability' === $actor->channel && $business['email'] !== $this->business()['email'] ) {
			ForbiddenException::raise( 'business_email' );
		}
		$this->store->save_business( $business );
		return $this->business();
	}

	/**
	 * The default form for the details step. Made from the "Booking details" template (published)
	 * when none is set or the set one is gone or no longer asks for an email address, so booking
	 * also works on a site that never opened the settings.
	 * ponytail: two first requests at the same moment can each make a form; the second one wins and the other stays as a spare form.
	 */
	public function booking_form_id(): int {
		$current = BookingSettings::from( $this->store->booking() );
		if ( null !== $current->form_id && null === $this->form_error( $current->form_id ) ) {
			return $current->form_id;
		}
		$actor = Actor::system( 'booking', 'setup' );
		$form  = $this->form_service->create(
			$actor,
			array(
				'name'     => array_column( $this->form_service->templates( $actor ), 'name', 'key' )['booking'],
				'template' => 'booking',
				'status'   => 'publish',
			)
		);
		$this->store->save_booking( array( 'form_id' => (int) $form->id ) + $current->to_array() );
		return (int) $form->id;
	}

	/**
	 * The terms above the book button (plain text), or ''. Public: they are on the website.
	 */
	public function terms(): string {
		return BookingSettings::from( $this->store->booking() )->terms_text;
	}

	/**
	 * Business details, with the site name when no name is set.
	 *
	 * @return array{name: string, address: string, phone: string, email: string, vat: string}
	 */
	public function business(): array {
		$stored = $this->store->business();
		$out    = array();
		foreach ( self::BUSINESS as $key ) {
			$out[ $key ] = is_array( $stored ) && is_string( $stored[ $key ] ?? null ) ? $stored[ $key ] : '';
		}
		if ( '' === $out['name'] ) {
			$out['name'] = $this->store->site_name();
		}
		return $out;
	}

	/**
	 * Where replies of clients to their mails go: the business email, or nowhere. Never the email of
	 * the site (B62, Boyd 2026-10-29): the app asks the owner to enter a business email instead.
	 */
	public function reply_to(): string {
		return $this->business()['email'];
	}

	/**
	 * Why a form cannot be used for booking, or null when it can: it must exist and ask for an
	 * email address (required), so every booking has a contact to mail.
	 *
	 * @param int $form_id Form id.
	 */
	public function form_error( int $form_id ): ?string {
		$form = $form_id > 0 ? $this->forms->by_id( $form_id ) : null;
		if ( null === $form ) {
			return 'not_found';
		}
		return $form->asks_email() ? null : 'needs_email';
	}

	/**
	 * Settings as returned to clients.
	 *
	 * @return array<string, mixed>
	 */
	private function current(): array {
		return BookingSettings::from( $this->store->booking() )->to_array();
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
