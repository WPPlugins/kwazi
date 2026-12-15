<?php
/**
 * Registers Kwazi's abilities (WordPress Abilities API) so AI agents can use the CRM through MCP.
 * Every ability calls the same service as the REST API: one set of rules, three clients.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Infrastructure\WordPress\AppGate;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ability registration.
 */
final class Abilities {

	public const CATEGORY = 'kwazi-crm';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'categories' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
		add_filter( 'wp_ability_validate_input', array( self::class, 'structures' ), 10, 3 );
	}

	/**
	 * Like Rest::structure(): an object or list argument that is not one is refused. Since 7.2
	 * WordPress sanitizes "" to an empty one before the ability runs, so an empty field from a
	 * no-code tool would quietly reset a setting, such as the week of kwazi/update-staff-hours.
	 *
	 * @param true|WP_Error $is_valid Result so far.
	 * @param mixed         $input    Input as sent.
	 * @param string        $name     Ability name.
	 * @return true|WP_Error
	 */
	public static function structures( $is_valid, $input, string $name ) {
		$ability = true === $is_valid && is_array( $input ) && str_starts_with( $name, 'kwazi/' ) ? wp_get_ability( $name ) : null;
		foreach ( $ability ? (array) ( $ability->get_input_schema()['properties'] ?? array() ) : array() as $key => $schema ) {
			if ( isset( $input[ $key ] ) && ! is_array( $input[ $key ] ) && ! is_object( $input[ $key ] ) && in_array( $schema['type'] ?? null, array( 'object', 'array' ), true ) ) {
				/* translators: %s: name of the argument, such as hours */
				return new WP_Error( 'ability_invalid_input', sprintf( __( '%s must be an object or a list.', 'kwazi' ), $key ) );
			}
		}
		return $is_valid;
	}

	/**
	 * Registers the category.
	 */
	public static function categories(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Kwazi CRM', 'kwazi' ),
				'description' => __( 'Contacts, organizations, tags, custom fields, forms, submissions, services, staff schedules and appointments in Kwazi.', 'kwazi' ),
			)
		);
	}

	/**
	 * Registers every ability.
	 */
	public static function abilities(): void {
		$definitions = ContactAbilities::definitions() + OrganizationAbilities::definitions() + FieldAbilities::definitions() + ImportAbilities::definitions() + PrivacyAbilities::definitions() + AppGate::abilities( 'forms', FormAbilities::definitions() ) + AppGate::abilities( 'booking', BookingAbilities::definitions() ) + IntegrationAbilities::definitions() + AuditAbilities::definitions() + PortalAbilities::definitions() + RoleAbilities::definitions() + AppAbilities::definitions() + GeneralAbilities::definitions() + SetupAbilities::definitions() + AppGate::abilities( 'booking', ClientAbilities::definitions() );
		foreach ( $definitions as $name => $definition ) {
			self::add( $name, $definition );
		}
	}

	/**
	 * Registers one ability from a definition.
	 *
	 * Definition keys: label, description, capability, input, output, run (callable: input, actor),
	 * kind (read, write or delete) and optionally idempotent, destructive, mcp and permission (a
	 * callback that replaces the capability check, e.g. for the own appointments of a client).
	 * Deleting abilities are destructive and hidden from MCP until the owner allows them.
	 *
	 * @param string               $name       Ability name, e.g. kwazi/find-contacts.
	 * @param array<string, mixed> $definition Definition.
	 */
	private static function add( string $name, array $definition ): void {
		$read   = 'read' === $definition['kind'];
		$delete = 'delete' === $definition['kind'];
		$run    = $definition['run'];

		wp_register_ability(
			$name,
			array(
				'label'               => $definition['label'],
				'description'         => $definition['description'],
				'category'            => self::CATEGORY,
				'input_schema'        => $definition['input'],
				'output_schema'       => $definition['output'],
				'permission_callback' => $definition['permission'] ?? static fn() => Rest::allow( current_user_can( $definition['capability'] ), false ),
				'execute_callback'    => static function ( $input ) use ( $run ) {
					try {
						return $run( (array) $input, Rest::actor( 'ability' ) );
					} catch ( KwaziException $e ) {
						return Rest::error( $e, true );
					}
				},
				'meta'                => array(
					'annotations'      => array(
						'readonly'    => $read,
						'destructive' => $definition['destructive'] ?? $delete,
						'idempotent'  => $definition['idempotent'] ?? $read,
					),
					'show_in_rest'     => true,
					// For the OpenAPI document ("Permission: …").
					'kwazi_capability' => $definition['capability'],
					'mcp'              => array( 'public' => $definition['mcp'] ?? ! $delete ),
				),
			)
		);
	}
}
