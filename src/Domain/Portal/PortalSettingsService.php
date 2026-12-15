<?php
/**
 * Settings → Portal (Fase 5c): path, access and security, logo and "Powered by Kwazi".
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Portal;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Portal settings use cases.
 */
final class PortalSettingsService {

	public const IDLE_HOURS = array( 1, 8, 24 );

	/**
	 * The WordPress right for the portal address and two-factor login.
	 */
	public const SITE_ADMIN = 'manage_options';

	private const BOOLEANS = array( 'staff_out', 'require_2fa', 'powered_by', 'booking_page' );

	/**
	 * Wires the service.
	 *
	 * @param PortalStore       $store       Storage.
	 * @param PortalEnvironment $site        The site around the portal.
	 * @param Permissions       $permissions Permission checks.
	 * @param Events            $events      Event bus.
	 */
	public function __construct(
		private readonly PortalStore $store,
		private readonly PortalEnvironment $site,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The settings and what the site offers.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array<string, mixed>
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		$settings = $this->store->settings();
		// The host only counts once the check passed: before that the portal stays on the path.
		$active = '' !== $settings['host'] && $settings['host_reachable'] && $settings['host_https'];
		return $settings + array(
			'host_active'      => $active,
			// Plain permalinks: the path does nothing until the site switches (Settings says so).
			'pretty_urls'      => $this->site->pretty_urls(),
			'url'              => $active ? 'https://' . $settings['host'] . '/' : $this->site->url( $settings['path'] ),
			'booking_url'      => $this->booking_url( $settings ),
			// A page that later took the path wins: Settings shows why the portal does not open.
			'path_status'      => 'in_use' === $this->site->collision( $settings['path'] ) ? 'in_use' : null,
			'logo_url'         => null === $settings['logo_id'] ? null : $this->site->image_url( $settings['logo_id'] ),
			'two_factor'       => $this->site->two_factor(),
			'login_protection' => $this->site->login_protection(),
			// Whether this user may change the address and two-factor login (only a site administrator).
			'site_admin'       => $this->permissions->can( $actor, self::SITE_ADMIN ),
		);
	}

	/**
	 * Where visitors book on the booking page on its own, or null while it is off. Public: the page is.
	 */
	public function booking_page(): ?string {
		$settings = $this->store->settings();
		return $settings['booking_page'] ? $this->booking_url( $settings ) : null;
	}

	/**
	 * The address of the booking page on its own: on the portal host once its check passed.
	 *
	 * @param array<string, mixed> $settings Stored settings.
	 */
	private function booking_url( array $settings ): string {
		$active = '' !== $settings['host'] && $settings['host_reachable'] && $settings['host_https'];
		return $active ? 'https://' . $settings['host'] . '/book' : $this->site->booking_url( $settings['path'] );
	}

	/**
	 * Whether a path is free, for the live check while typing.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $path  Path.
	 * @return array{path: string, status: string|null, url: string}
	 */
	public function check_path( Actor $actor, string $path ): array {
		$this->require( $actor );
		return array(
			'path'   => $path,
			'status' => $this->site->collision( $path ),
			'url'    => $this->site->url( $path ),
		);
	}

	/**
	 * Checks that the host reaches this site and has valid HTTPS; the portal moves there when both pass.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array<string, mixed> As get(); without a host nothing is checked.
	 */
	public function check_host( Actor $actor ): array {
		ForbiddenException::unless_in_person( $actor, 'portal' );
		$this->require( $actor );
		$this->require_site_admin( $actor );
		$settings = $this->store->settings();
		if ( '' === $settings['host'] ) {
			return $this->get( $actor );
		}
		$result                      = $this->site->probe( $settings['host'] );
		$settings['host_reachable']  = $result['reachable'];
		$settings['host_https']      = $result['reachable'] && $result['https'];
		$settings['host_checked_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		$this->store->save( $settings );
		return $this->get( $actor );
	}

	/**
	 * Changes the settings that are given.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  path, staff_out, require_2fa, idle_hours, logo_id, powered_by, booking_page, host.
	 * @return array<string, mixed> As get().
	 *
	 * @throws ValidationException Errors by key.
	 */
	public function update( Actor $actor, array $data ): array {
		ForbiddenException::unless_in_person( $actor, 'portal' );
		$this->require( $actor );
		// The address (every login and redirect goes there) and two-factor login are the site's security.
		if ( array_key_exists( 'host', $data ) || array_key_exists( 'require_2fa', $data ) ) {
			$this->require_site_admin( $actor );
		}
		$before   = $this->store->settings();
		$settings = $before;
		$errors   = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, self::BOOLEANS, true ) ) {
				if ( is_bool( $value ) ) {
					$settings[ $key ] = $value;
				} else {
					$errors[ $key ] = 'invalid';
				}
			} elseif ( 'path' === $key ) {
				$reason = is_string( $value ) ? ( $value === $before['path'] ? null : $this->site->collision( $value ) ) : 'invalid';
				if ( null === $reason ) {
					$settings['path'] = (string) $value;
				} else {
					$errors['path'] = $reason;
				}
			} elseif ( 'idle_hours' === $key ) {
				if ( is_int( $value ) && in_array( $value, self::IDLE_HOURS, true ) ) {
					$settings['idle_hours'] = $value;
				} else {
					$errors['idle_hours'] = 'invalid';
				}
			} elseif ( 'host' === $key ) {
				$host  = is_string( $value ) ? self::bare_host( $value ) : null;
				$error = null === $host ? 'invalid' : $this->host_error( $host );
				if ( null !== $error ) {
					$errors['host'] = $error;
				} elseif ( $host !== $before['host'] ) {
					// Another host is checked again before the portal moves there.
					$settings['host']            = (string) $host;
					$settings['host_reachable']  = false;
					$settings['host_https']      = false;
					$settings['host_checked_at'] = null;
				}
			} elseif ( 'logo_id' === $key ) {
				if ( null === $value ) {
					$settings['logo_id'] = null;
				} elseif ( is_int( $value ) && null !== $this->site->image_url( $value ) ) {
					$settings['logo_id'] = $value;
				} else {
					$errors['logo_id'] = 'invalid';
				}
			} else {
				$errors[ $key ] = 'unknown_field';
			}//end if
		}//end foreach
		// Without a 2FA plugin nobody could set it up, so nobody could log in any more.
		if ( ! isset( $errors['require_2fa'] ) && $settings['require_2fa'] && ! $before['require_2fa'] && null === $this->site->two_factor() ) {
			$errors['require_2fa'] = 'no_two_factor_plugin';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$changed = array_keys( array_filter( $settings, static fn( $value, string $key ) => $value !== $before[ $key ], ARRAY_FILTER_USE_BOTH ) );
		if ( array() !== $changed ) {
			$this->store->save( $settings );
			$this->events->dispatch( 'portal_settings_updated', array( $settings, $changed, $actor ) );
		}
		return $this->get( $actor );
	}

	/**
	 * Why a host cannot be the portal host, or null ('' clears it).
	 *
	 * @param string $host Lower-case host name.
	 */
	private function host_error( string $host ): ?string {
		if ( '' === $host ) {
			return null;
		}
		if ( strtolower( $this->site->site_host() ) === $host ) {
			return 'same_as_site';
		}
		// A name with a certificate: an IP address is not a host name here.
		return false === filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) || false !== filter_var( $host, FILTER_VALIDATE_IP ) || ! str_contains( $host, '.' ) || strlen( $host ) > 253 ? 'invalid_host' : null;
	}

	/**
	 * Only the address, also when pasted from the address bar: no https://, path or final dot.
	 * A port stays, and is refused: the portal runs on the standard https port.
	 *
	 * @param string $value As typed or pasted.
	 */
	private static function bare_host( string $value ): string {
		$host = strtolower( trim( $value ) );
		$host = (string) preg_replace( '#^https?://#', '', $host );
		$host = explode( '/', $host, 2 )[0];
		return rtrim( $host, '.' );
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

	/**
	 * Requires the WordPress right to manage the site (security pass 2026-10-16): a Kwazi manager
	 * who is not a site administrator must not move every login to another domain.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Not a site administrator.
	 */
	private function require_site_admin( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, self::SITE_ADMIN ) ) {
			ForbiddenException::raise( self::SITE_ADMIN );
		}
	}
}
