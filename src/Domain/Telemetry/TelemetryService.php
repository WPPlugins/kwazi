<?php
/**
 * What may be shared with Kwazi (Fase 6d, MVP "Gebruiksdata"): layer 1, anonymous usage statistics,
 * and layer 2, the company profile for product news. Both off until a person in the app turns them
 * on; every change of consent is in the audit log. payload() is what the statistics send: the
 * preview shows exactly that. Sending (6e) only happens while Kwazi's service has an address.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Telemetry;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent and payload.
 */
final class TelemetryService {

	public const SECTORS = array( 'beauty', 'health', 'fitness', 'coaching', 'consulting', 'education', 'real_estate', 'trades', 'hospitality', 'retail', 'creative', 'legal_finance', 'other' );

	public const TEAM_SIZES = array( '1', '2-5', '6-20', '21-50', '51+' );

	private const PROFILE = array( 'company', 'website', 'name', 'email', 'sector', 'team_size' );

	public const REASONS = array( 'temporary', 'missing_feature', 'too_hard', 'not_working', 'other_tool', 'other' );

	/**
	 * At least this long between two statistics (a week, with an hour of slack for cron).
	 */
	private const INTERVAL = 6 * 86400 + 23 * 3600;

	/**
	 * Wires the service.
	 *
	 * @param TelemetryStore   $store       Consent.
	 * @param UsageStats       $usage       Facts for the statistics.
	 * @param TelemetryChannel $channel     The way to Kwazi.
	 * @param Permissions      $permissions Permission checks.
	 * @param Events           $events      Event bus.
	 */
	public function __construct(
		private readonly TelemetryStore $store,
		private readonly UsageStats $usage,
		private readonly TelemetryChannel $channel,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The consent, the profile (filled in with suggestions) and what the statistics would send.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array{stats: bool, profile: bool, profile_data: array<string, string>, last_sent: string|null, live: bool, payload: array<string, mixed>}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		$settings = $this->store->settings();
		$defaults = $this->usage->profile_defaults( (int) $actor->user_id ) + array(
			'sector'    => '',
			'team_size' => '',
		);
		$profile  = array();
		foreach ( self::PROFILE as $key ) {
			$profile[ $key ] = '' !== ( $settings['profile_data'][ $key ] ?? '' ) ? $settings['profile_data'][ $key ] : $defaults[ $key ];
		}
		return array(
			'stats'        => $settings['stats'],
			'profile'      => $settings['profile'],
			'profile_data' => $profile,
			'last_sent'    => $settings['last_sent'],
			// Until Kwazi's service has an address, nothing is sent (Q1).
			'live'         => $this->channel->live(),
			'payload'      => $this->payload(),
		);
	}

	/**
	 * Gives or takes consent and/or changes the profile. Only a person in the app can: consent
	 * through an agent or an integration is no consent.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm, in the app.
	 * @param array<string, mixed> $data  stats, profile (booleans), profile_data.
	 * @return array<string, mixed> As get().
	 *
	 * @throws ForbiddenException  Not a person in the app.
	 * @throws ValidationException Errors by key.
	 */
	public function update( Actor $actor, array $data ): array {
		$this->require( $actor );
		// A person in the app, in wp-admin or in the staff portal.
		ForbiddenException::unless_in_person( $actor, 'telemetry' );
		$settings = $this->store->settings();
		$before   = $settings;
		$errors   = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( 'stats' === $key || 'profile' === $key ) {
				if ( is_bool( $value ) ) {
					$settings[ $key ] = $value;
				} else {
					$errors[ $key ] = 'invalid';
				}
			} elseif ( 'profile_data' === $key && is_array( $value ) ) {
				foreach ( $value as $field => $text ) {
					$field = (string) $field;
					try {
						$settings['profile_data'][ $field ] = $this->profile_value( $field, $text );
					} catch ( \InvalidArgumentException $e ) {
						$errors[ 'profile_data.' . $field ] = $e->getMessage();
					}
				}
			} else {
				$errors[ $key ] = 'profile_data' === $key ? 'invalid' : 'unknown_field';
			}
		}//end foreach
		if ( ! $errors && $settings['profile'] && '' === ( $settings['profile_data']['email'] ?? '' ) ) {
			$errors['profile'] = 'needs_email';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		// The id only exists while statistics are shared; withdrawing and agreeing again starts anew.
		if ( $settings['stats'] && null === $settings['install_id'] ) {
			$settings['install_id'] = Uuid::v4();
		} elseif ( ! $settings['stats'] ) {
			$settings['install_id'] = null;
			$settings['last_sent']  = null;
		}
		$changed = array_values(
			array_filter(
				array( 'stats', 'profile', 'profile_data' ),
				static fn( string $key ): bool => $settings[ $key ] !== $before[ $key ]
			)
		);
		if ( $changed ) {
			$this->store->save( $settings );
			$this->events->dispatch( 'telemetry_settings_updated', array( $settings['stats'], $changed, $actor ) );
			$this->tell( $before, $settings );
		}
		return $this->get( $actor );
	}

	/**
	 * Sends the statistics when they are due (system: the weekly cron).
	 *
	 * @param int $now Unix time.
	 */
	public function run( int $now ): void {
		$settings = $this->store->settings();
		if ( ! $settings['stats'] || ! $this->channel->live() ) {
			return;
		}
		$last = null === $settings['last_sent'] ? 0 : (int) strtotime( $settings['last_sent'] . ' UTC' );
		if ( $now - $last < self::INTERVAL ) {
			return;
		}
		if ( $this->channel->send( 'stats', $this->payload() ) ) {
			$settings['last_sent'] = gmdate( 'Y-m-d H:i:s', $now );
			$this->store->save( $settings );
		}
	}

	/**
	 * Why the plugin is deactivated, when the person chooses to send it: the reason, their text
	 * and the versions; never an address or an email. Not kept on the site.
	 *
	 * @param Actor  $actor  Actor; needs the WordPress right to deactivate plugins.
	 * @param string $reason One of REASONS.
	 * @param mixed  $text   Optional text.
	 * @return array{sent: bool}
	 *
	 * @throws ForbiddenException  Not allowed to deactivate plugins.
	 * @throws ValidationException Unknown reason or too long a text.
	 */
	public function feedback( Actor $actor, string $reason, mixed $text ): array {
		ForbiddenException::unless_in_person( $actor, 'feedback' );
		if ( ! $this->permissions->can( $actor, 'activate_plugins' ) ) {
			ForbiddenException::raise( 'activate_plugins' );
		}
		if ( ! in_array( $reason, self::REASONS, true ) ) {
			ValidationException::raise( array( 'reason' => 'invalid' ) );
		}
		try {
			$text = Input::text( $text ?? '', 1000 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'text' => $e->getMessage() ) );
		}
		if ( ! $this->channel->live() ) {
			return array( 'sent' => false );
		}
		$env = $this->usage->environment();
		return array(
			'sent' => $this->channel->send(
				'feedback',
				array(
					'reason'    => $reason,
					'text'      => $text,
					'kwazi'     => $env['kwazi'],
					'wordpress' => $env['wordpress'],
					'php'       => $env['php'],
				)
			),
		);
	}

	/**
	 * Tells Kwazi what changed: forget the statistics of a withdrawn id, the profile when agreed
	 * or changed, forget the profile when withdrawn. Also turns the weekly run on or off.
	 *
	 * @param array<string, mixed> $before Settings before.
	 * @param array<string, mixed> $after  Settings now.
	 */
	private function tell( array $before, array $after ): void {
		$this->channel->weekly( $after['stats'] );
		if ( ! $this->channel->live() ) {
			return;
		}
		if ( $before['stats'] && ! $after['stats'] && null !== $before['install_id'] ) {
			$this->channel->send( 'forget', array( 'install_id' => $before['install_id'] ) );
		}
		if ( $after['profile'] && ( ! $before['profile'] || $before['profile_data'] !== $after['profile_data'] ) ) {
			$profile = array();
			foreach ( self::PROFILE as $key ) {
				$profile[ $key ] = $after['profile_data'][ $key ] ?? '';
			}
			// Linked to the statistics only when both are on (MVP, layer 2).
			$this->channel->send( 'profile', $profile + ( $after['stats'] ? array( 'install_id' => $after['install_id'] ) : array() ) );
		}
		if ( $before['profile'] && ! $after['profile'] ) {
			$this->channel->send( 'forget-profile', array( 'email' => $before['profile_data']['email'] ?? '' ) );
		}
	}

	/**
	 * What the statistics send: versions, apps, numbers as ranges and features; the install id
	 * only while statistics are shared. Never an address, a name, an email or any content.
	 *
	 * @return array<string, mixed>
	 */
	public function payload(): array {
		$settings = $this->store->settings();
		$counts   = $this->usage->counts();
		$apps     = $this->usage->apps();
		$id       = $settings['stats'] && null !== $settings['install_id'] ? array( 'install_id' => $settings['install_id'] ) : array();
		return $id + $this->usage->environment() + array(
			'apps'               => $apps['apps'],
			'addons'             => $apps['addons'],
			'contacts'           => self::bucket( $counts['contacts'] ),
			'organizations'      => self::bucket( $counts['organizations'] ),
			'forms'              => self::bucket( $counts['forms'] ),
			'bookings_per_month' => self::bucket( $counts['bookings'] ),
			'staff'              => self::staff_bucket( $counts['staff'] ),
			'features'           => $this->usage->features(),
		);
	}

	/**
	 * A count as a range: 0, 1-10, 10-100, 100-1000, 1000-10000 or 10000+.
	 *
	 * @param int $count Count.
	 */
	public static function bucket( int $count ): string {
		if ( $count <= 0 ) {
			return '0';
		}
		foreach ( array( 10, 100, 1000, 10000 ) as $top ) {
			if ( $count <= $top ) {
				return ( $top / 10 > 1 ? $top / 10 : 1 ) . '-' . $top;
			}
		}
		return '10000+';
	}

	/**
	 * A team as a range: 1, 2-5, 6-20 or 21+.
	 *
	 * @param int $count Staff members.
	 */
	public static function staff_bucket( int $count ): string {
		return match ( true ) {
			$count <= 1  => '1',
			$count <= 5  => '2-5',
			$count <= 20 => '6-20',
			default      => '21+',
		};
	}

	/**
	 * One checked profile value.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 *
	 * @throws \InvalidArgumentException Code invalid, invalid_email, invalid_url, too_long or unknown_field.
	 */
	private function profile_value( string $field, mixed $value ): string {
		return match ( $field ) {
			'company', 'name' => Input::line( $value, 190 ),
			'website' => Input::url( $value ),
			'email' => Input::email( $value ),
			'sector' => self::one_of( $value, self::SECTORS ),
			'team_size' => self::one_of( $value, self::TEAM_SIZES ),
			default => throw new \InvalidArgumentException( 'unknown_field' ),
		};
	}

	/**
	 * A value from a list, or '' for none.
	 *
	 * @param mixed    $value   Value.
	 * @param string[] $choices Allowed values.
	 *
	 * @throws \InvalidArgumentException Code invalid.
	 */
	private static function one_of( mixed $value, array $choices ): string {
		if ( '' !== $value && ! in_array( $value, $choices, true ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return (string) $value;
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
