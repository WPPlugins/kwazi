<?php
/**
 * Abilities of Settings → General (Fase 6c).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\AdminTasks;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General settings abilities.
 */
final class GeneralAbilities {

	/**
	 * Definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$input = S::general_settings( true );
		// Which proxy header Kwazi trusts is security configuration: only in Kwazi itself.
		unset( $input['properties']['ip_header'] );
		$task = S::object(
			array(
				'task'  => S::string(),
				'title' => S::string(),
				'why'   => S::string(),
				'steps' => S::list( S::string() ),
				'url'   => S::string(),
			)
		);
		return array(
			'kwazi/explain-admin-task'      => array(
				'label'       => __( 'Explain how to do an administrative task', 'kwazi' ),
				'description' => __( 'Managing team accounts and roles, the rights of roles, who may use the API, turning apps on or off, the team portal, data deletion on uninstall, the trusted proxy header and API keys are done by a person in Kwazi itself, never by an AI assistant or app. When the user asks for one of these, call this and tell them the steps and the link. Without task: all of them.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'task' => array(
							'type' => 'string',
							'enum' => AdminTasks::KEYS,
						),
					)
				),
				'output'      => S::object( array( 'tasks' => S::list( $task ) ) ),
				'run'         => static fn( array $in ) => array(
					'tasks' => array_values( array_filter( array_map( array( AdminTasks::class, 'explain' ), isset( $in['task'] ) ? array( (string) $in['task'] ) : AdminTasks::KEYS ) ) ),
				),
			),
			'kwazi/get-general-settings'    => array(
				'label'       => __( 'Get the general settings', 'kwazi' ),
				'description' => __( 'Returns the business details (name, email for clients, phone, VAT number, address), the currency of prices, the trusted proxy header, and the time zone and first day of the week of WordPress.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::general_settings(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->general_settings()->get( $actor ),
			),
			'kwazi/update-general-settings' => array(
				'label'       => __( 'Change the general settings', 'kwazi' ),
				'description' => __( 'Changes the business details, the currency and/or the country for phone numbers that are given. The email for clients and the trusted proxy header cannot be changed this way (kwazi/explain-admin-task, task ip_header).', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'mcp'         => false,
				'input'       => $input,
				'output'      => S::general_settings(),
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->general_settings()->update( $actor, $in ),
			),
		);
	}
}
