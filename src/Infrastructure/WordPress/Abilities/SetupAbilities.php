<?php
/**
 * Abilities of the setup guide, of what may be shared with Kwazi (Fase 6d) and of Settings →
 * Privacy & data (6e) and of Help & support. Consent and sending a support request have no
 * ability: they come from a person in the app.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Telemetry\TelemetryService;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup and telemetry abilities.
 */
final class SetupAbilities {

	/**
	 * Definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$state   = S::object(
			array(
				'done'      => array( 'type' => 'boolean' ),
				'dismissed' => array(
					'type'        => 'boolean',
					'description' => 'Skipped or done: the guide no longer opens by itself. Done is always dismissed: reopen with done and dismissed both false.',
				),
			)
		);
		$days    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$privacy = S::object(
			array(
				'delete_on_uninstall' => array( 'type' => 'boolean' ),
				'retention'           => S::object(
					array(
						'spam_days'        => $days,
						'webhook_log_days' => $days,
						'audit_log_days'   => $days,
						'trash_days'       => $days,
					)
				),
			)
		);
		return array(
			'kwazi/get-setup'            => array(
				'label'       => __( 'Get the state of the setup guide', 'kwazi' ),
				'description' => __( 'Whether the setup guide (opening hours, a first service, a booking page and the choices about sharing) is done or skipped.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => $state,
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->setup()->get( $actor ),
			),
			'kwazi/update-setup'         => array(
				'label'       => __( 'Mark the setup guide done or skipped', 'kwazi' ),
				'description' => __( 'Marks the setup guide done and/or skipped, so it no longer opens by itself. The steps themselves are the abilities for hours, services and the booking page.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'done'      => array( 'type' => 'boolean' ),
						'dismissed' => array( 'type' => 'boolean' ),
					)
				),
				'output'      => $state,
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->setup()->update( $actor, $in ),
			),
			'kwazi/get-privacy-settings' => array(
				'label'       => __( 'Get the privacy settings', 'kwazi' ),
				'description' => __( 'Returns how long Kwazi keeps spam, the webhook log, the audit log and deleted contacts (in days), and whether deleting the plugin deletes all Kwazi data too.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => $privacy,
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->privacy_settings()->get( $actor ),
			),
			'kwazi/get-telemetry'        => array(
				'label'       => __( 'Get what is shared with Kwazi', 'kwazi' ),
				'description' => __( 'Whether anonymous usage statistics and the company profile are shared with Kwazi (both off unless the site owner turned them on in the app), and exactly what the statistics would send. Consent can only be given or taken by a person in the app.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::object(
					array(
						'stats'        => array( 'type' => 'boolean' ),
						'profile'      => array( 'type' => 'boolean' ),
						'profile_data' => S::object(
							array(
								'company'   => S::string(),
								'website'   => S::string(),
								'name'      => S::string(),
								'email'     => S::string(),
								'sector'    => array(
									'type' => 'string',
									'enum' => array_merge( array( '' ), TelemetryService::SECTORS ),
								),
								'team_size' => array(
									'type' => 'string',
									'enum' => array_merge( array( '' ), TelemetryService::TEAM_SIZES ),
								),
							)
						),
						'last_sent'    => array( 'type' => array( 'string', 'null' ) ),
						'live'         => array(
							'type'        => 'boolean',
							'description' => 'Whether Kwazi\'s statistics service has an address; until then nothing is sent.',
						),
						'payload'      => array(
							'type'        => 'object',
							'description' => 'Exactly what the statistics would send.',
						),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->telemetry()->get( $actor ),
			),
			'kwazi/get-support'          => array(
				'label'       => __( 'Get the support status', 'kwazi' ),
				'description' => __( 'Whether Kwazi support can be reached from the app, and exactly what technical info a support request carries when the person ticks it. Sending a request can only be done by a person in the app.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::object(
					array(
						'live'        => array(
							'type'        => 'boolean',
							'description' => 'Whether Kwazi support has an address; until then the app points to the help form on kwazi.eu.',
						),
						'environment' => array(
							'type'        => 'object',
							'description' => 'Versions, locale, multisite and apps: exactly what a request carries when the technical info is ticked.',
						),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->support()->get( $actor ),
			),
		);
	}
}
