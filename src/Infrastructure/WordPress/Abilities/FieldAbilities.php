<?php
/**
 * Field library abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Field\FieldService;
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
final class FieldAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id       = array( 'id' => S::id() );
		$settings = array(
			'label'        => S::string( 190 ),
			'options'      => array(
				'type'        => 'array',
				'items'       => S::string( 190 ),
				'description' => 'Choices, for dropdown and choices fields.',
			),
			'group'        => S::nullable_id(),
			'show_in_list' => array( 'type' => 'boolean' ),
		);

		return array(
			'kwazi/list-fields'        => array(
				'label'       => __( 'List custom fields', 'kwazi' ),
				'description' => __( 'Lists the custom fields of contacts or organizations (key, label, type, choices) and their groups. Use the keys in the `fields` object of create and update abilities.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'entity'           => S::entity(),
						'include_archived' => array( 'type' => 'boolean' ),
					),
					array( 'entity' )
				),
				'output'      => S::object(
					array(
						'fields' => S::list( S::field() ),
						'groups' => S::list( S::group() ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => array(
					'fields' => array_map( array( Json::class, 'field' ), self::fields()->for_entity( $actor, $in['entity'], (bool) ( $in['include_archived'] ?? false ) ) ),
					'groups' => array_map( array( Json::class, 'group' ), self::fields()->groups( $actor, $in['entity'] ) ),
				),
			),
			'kwazi/create-field'       => array(
				'label'       => __( 'Create a custom field', 'kwazi' ),
				'description' => __( 'Adds a custom field to contacts or organizations. The key is derived from the label and never changes. Types: text, long_text, email, phone, url, number, date, dropdown, choices, checkbox. Dropdown and choices need options. A label is unique per entity (case does not count, archived fields included): kwazi_duplicate gives the id of the field that has it.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'entity' => S::entity(),
						'type'   => S::field()['properties']['type'],
					) + $settings,
					array( 'entity', 'label', 'type' )
				),
				'output'      => S::field(),
				'run'         => static function ( array $in, Actor $actor ) {
					$settings = array_diff_key( $in, array_flip( array( 'entity', 'label', 'type' ) ) );
					return Json::field( self::fields()->create_field( $actor, $in['entity'], $in['label'], $in['type'], $settings ) );
				},
			),
			'kwazi/update-field'       => array(
				'label'       => __( 'Update a custom field', 'kwazi' ),
				'description' => __( 'Changes the label, choices, group, order or list visibility of a custom field, or archives it (archived: true). Archiving hides the field but keeps its values; archived: false brings it back. Key and type never change. An option that records still hold cannot be removed (kwazi_in_use with options and count); a label another field has gives kwazi_duplicate.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					$id + $settings + array(
						'sort_order' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'archived'   => array( 'type' => 'boolean' ),
					),
					array( 'id' )
				),
				'output'      => S::field(),
				'run'         => static fn( array $in, Actor $actor ) => Json::field( self::fields()->update_field( $actor, $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/create-field-group' => array(
				'label'       => __( 'Create a field group', 'kwazi' ),
				'description' => __( 'Adds a group, e.g. "Billing", to show related custom fields together on screens.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'entity' => S::entity(),
						'label'  => S::string( 190 ),
					),
					array( 'entity', 'label' )
				),
				'output'      => S::group(),
				'run'         => static fn( array $in, Actor $actor ) => Json::group( self::fields()->create_group( $actor, $in['entity'], $in['label'] ) ),
			),
			'kwazi/update-field-group' => array(
				'label'       => __( 'Update a field group', 'kwazi' ),
				'description' => __( 'Renames a field group or changes its position among the other groups.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'label'      => S::string( 190 ),
						'sort_order' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
					array( 'id' )
				),
				'output'      => S::group(),
				'run'         => static fn( array $in, Actor $actor ) => Json::group( self::fields()->update_group( $actor, $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/delete-field-group' => array(
				'label'       => __( 'Delete a field group', 'kwazi' ),
				'description' => __( 'Deletes a field group. Its fields stay and simply lose their group. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'delete',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'id'      => S::id(),
						'deleted' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					self::fields()->delete_group( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
		);
	}

	/**
	 * Field service.
	 */
	private static function fields(): FieldService {
		return Plugin::services()->fields();
	}
}
