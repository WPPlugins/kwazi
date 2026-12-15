<?php
/**
 * Abilities of Settings → Apps (Fase 6b).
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
 * App abilities.
 */
final class AppAbilities {

	/**
	 * Definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$apps = S::list(
			S::object(
				array(
					'id'          => S::string(),
					'name'        => S::string(),
					'description' => S::string(),
					'always_on'   => array(
						'type'        => 'boolean',
						'description' => 'Contacts: cannot be turned off.',
					),
					'enabled'     => array( 'type' => 'boolean' ),
				)
			)
		);
		return array(
			'kwazi/list-apps' => array(
				'label'       => __( 'List apps', 'kwazi' ),
				'description' => __( 'Lists the Kwazi apps (Contacts, Forms, Booking and installed add-ons) and whether each is on. The abilities of an app that is off do not exist.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => $apps,
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->apps()->list( $actor ),
			),
		);
	}
}
