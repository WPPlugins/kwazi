<?php
/**
 * Abilities of Settings → Portal (Fase 5c).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Portal abilities.
 */
final class PortalAbilities {

	/**
	 * Definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		return array(
			'kwazi/get-portal-settings' => array(
				'label'       => __( 'Get portal settings', 'kwazi' ),
				'description' => __( 'Returns the staff portal settings: its path and address, whether staff stay out of wp-admin, required two-factor login, sign-out after inactivity, logo and "Powered by Kwazi", plus the active 2FA plugin and login protection.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::portal_settings(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->portal_settings()->get( $actor ),
			),
			'kwazi/check-portal-path'   => array(
				'label'       => __( 'Check a portal path', 'kwazi' ),
				'description' => __( 'Whether a path can be the address of the staff portal: null when free, otherwise invalid, reserved (a WordPress path) or in_use (a page, post or other route).', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array( 'path' => S::string( 100 ) ), array( 'path' ) ),
				'output'      => S::portal_path(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->portal_settings()->check_path( $actor, (string) $in['path'] ),
			),
		);
	}
}
