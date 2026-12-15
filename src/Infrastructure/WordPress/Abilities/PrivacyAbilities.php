<?php
/**
 * Personal data request abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Privacy\PrivacyService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class PrivacyAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$email = S::input(
			array(
				'email' => array(
					'type'      => 'string',
					'format'    => 'email',
					'maxLength' => 190,
				),
			),
			array( 'email' )
		);

		return array(
			'kwazi/export-personal-data' => array(
				'label'       => __( 'Export personal data', 'kwazi' ),
				'description' => __( 'Returns everything Kwazi holds about the person with this email address (GDPR access request): contact details, custom fields, tags, organizations, timeline and consents, also from the trash, plus form submissions with that address. contact is null when only submissions hold the address. Returns null when there is nothing with that address.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => $email,
				'output'      => array( 'type' => array( 'object', 'null' ) ),
				'run'         => static function ( array $in, Actor $actor ) {
					$data = self::privacy()->export( $actor, $in['email'] );
					return null === $data ? null : Json::personal_data( $data );
				},
			),
			'kwazi/erase-personal-data'  => array(
				'label'       => __( 'Erase personal data', 'kwazi' ),
				'description' => __( 'Permanently erases the person with this email address and everything linked to them (GDPR erasure request). This cannot be undone and skips the trash. Only use this when the user explicitly asks to erase someone\'s data.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'delete',
				'input'       => $email,
				'output'      => S::object( array( 'erased' => array( 'type' => 'boolean' ) ) ),
				'run'         => static fn( array $in, Actor $actor ) => array( 'erased' => self::privacy()->erase( $actor, $in['email'] ) ),
			),
		);
	}

	/**
	 * Privacy service.
	 */
	private static function privacy(): PrivacyService {
		return Plugin::services()->privacy();
	}
}
