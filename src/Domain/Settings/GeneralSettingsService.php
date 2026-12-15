<?php
/**
 * Settings → General (Fase 6c): business details, region, currency and the trusted proxy header.
 * Business details go through booking setup, so their checks and rules stay in one place.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Settings;

use Kwazi\Domain\Booking\BookingSetup;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\PhoneNumber;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General settings use cases.
 */
final class GeneralSettingsService {

	/**
	 * How the attribution script gets the visitor's consent: auto (the WP Consent API, the known cookie
	 * tools, Google Consent Mode or TCF; herkomst.md "Uitbreiding 1.0.6"), Tag Manager or own code.
	 */
	public const CONSENT_MODES = array( 'auto', 'gtm', 'custom' );

	/**
	 * The mode of 1.0.5, now part of auto (H5, Boyd, 2026-10-27).
	 */
	public const LEGACY_CONSENT = 'wp_consent_api';

	/**
	 * WP Consent API categories the script may wait for; marketing by default (H1, Boyd, 2026-10-27).
	 */
	public const CONSENT_CATEGORIES = array( 'marketing', 'statistics' );

	/**
	 * Wires the service.
	 *
	 * @param GeneralStore $store       Storage and the site.
	 * @param BookingSetup $booking     Business details.
	 * @param Permissions  $permissions Permission checks.
	 * @param Events       $events      Event bus.
	 */
	public function __construct(
		private readonly GeneralStore $store,
		private readonly BookingSetup $booking,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The settings and what the site decides.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array<string, mixed>
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		return array(
			'business'        => $this->booking->business(),
			'reply_to'        => $this->booking->reply_to(),
			'currency'        => $this->store->currency(),
			'country'         => $this->store->country(),
			'countries'       => array_keys( PhoneNumber::COUNTRIES ),
			'ip_header'       => $this->store->ip_header(),
			'ip_headers'      => $this->store->ip_headers(),
			'ip_headers_seen' => $this->store->ip_headers_seen(),
			'timezone'        => $this->store->timezone(),
			'week_start'      => $this->store->week_start(),
			'attribution'     => $this->store->attribution() + $this->store->attribution_site(),
		);
	}

	/**
	 * Changes the settings that are given.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  business (name, email, phone, vat, address), currency, country,
	 *                                    attribution (enabled, consent, category; any of them). The trusted
	 *                                    proxy header has its own call: set_ip_header().
	 * @return array<string, mixed> As get().
	 *
	 * @throws ValidationException Errors by key.
	 */
	public function update( Actor $actor, array $data ): array {
		$this->require( $actor );
		$errors = array();
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'business', 'currency', 'country', 'attribution' ), true ) ) {
				$errors[ (string) $key ] = 'unknown_field';
			}
		}
		if ( array_key_exists( 'currency', $data ) && ( ! is_string( $data['currency'] ) || 1 !== preg_match( '/^[A-Z]{3}$/', $data['currency'] ) ) ) {
			$errors['currency'] = 'invalid';
		}
		if ( array_key_exists( 'country', $data ) && ! ( '' === $data['country'] || isset( PhoneNumber::COUNTRIES[ $data['country'] ] ) ) ) {
			$errors['country'] = 'invalid';
		}
		$attribution = null;
		if ( array_key_exists( 'attribution', $data ) ) {
			$attribution = $this->attribution( $data['attribution'], $errors );
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$changed = array();
		if ( array_key_exists( 'business', $data ) ) {
			$before = $this->booking->business();
			// The audit log records which settings changed (the business email is the Reply-To of client mails).
			if ( $this->booking->update_business( $actor, $data['business'] ) !== $before ) {
				$changed[] = 'business';
			}
		}
		if ( array_key_exists( 'currency', $data ) && $data['currency'] !== $this->store->currency() ) {
			$this->store->save_currency( (string) $data['currency'] );
			$changed[] = 'currency';
		}
		if ( array_key_exists( 'country', $data ) && $data['country'] !== $this->store->country() ) {
			$this->store->save_country( (string) $data['country'] );
			$changed[] = 'country';
		}
		if ( null !== $attribution && $attribution !== $this->store->attribution() ) {
			$this->store->save_attribution( $attribution );
			$changed[] = 'attribution';
		}
		if ( $changed ) {
			$this->events->dispatch( 'general_settings_updated', array( $this->get( $actor ), $changed, $actor ) );
		}
		return $this->get( $actor );
	}

	/**
	 * Which proxy header Kwazi trusts for visitor addresses. Security configuration: only a person in
	 * Kwazi itself changes it, on its own route (wp.org review 2026-12-01).
	 *
	 * @param Actor $actor  Actor; needs kwazi_manage_crm, in person.
	 * @param mixed $header One of the known headers, or '' for none.
	 * @return array<string, mixed> As get().
	 *
	 * @throws ValidationException Unknown header (ip_header: invalid).
	 */
	public function set_ip_header( Actor $actor, mixed $header ): array {
		$this->require( $actor );
		ForbiddenException::unless_in_person( $actor, 'ip_header' );
		if ( ! is_string( $header ) || ! ( '' === $header || in_array( $header, $this->store->ip_headers(), true ) ) ) {
			ValidationException::raise( array( 'ip_header' => 'invalid' ) );
		}
		if ( $header !== $this->store->ip_header() ) {
			$this->store->save_ip_header( $header );
			$this->events->dispatch( 'general_settings_updated', array( $this->get( $actor ), array( 'ip_header' ), $actor ) );
		}
		return $this->get( $actor );
	}

	/**
	 * The attribution settings after a change of some of them, or null with errors added.
	 *
	 * @param mixed                 $value  enabled (bool), consent, category; any of them.
	 * @param array<string, string> $errors Errors by key, added to.
	 * @return array{enabled: bool, consent: string, category: string}|null
	 */
	private function attribution( mixed $value, array &$errors ): ?array {
		if ( ! is_array( $value ) ) {
			$errors['attribution'] = 'invalid';
			return null;
		}
		$settings = $this->store->attribution();
		foreach ( $value as $key => $item ) {
			$item  = 'consent' === $key && self::LEGACY_CONSENT === $item ? 'auto' : $item;
			$valid = match ( $key ) {
				'enabled'  => is_bool( $item ),
				'consent'  => in_array( $item, self::CONSENT_MODES, true ),
				'category' => in_array( $item, self::CONSENT_CATEGORIES, true ),
				default    => false,
			};
			if ( ! $valid ) {
				$errors[ 'attribution.' . $key ] = in_array( $key, array( 'enabled', 'consent', 'category' ), true ) ? 'invalid' : 'unknown_field';
				continue;
			}
			$settings[ $key ] = $item;
		}
		return $settings;
	}

	/**
	 * Requires kwazi_manage_crm.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
	}
}
