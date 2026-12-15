<?php
/**
 * Organization abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Organization\OrganizationQuery;
use Kwazi\Domain\Organization\OrganizationService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class OrganizationAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id      = array( 'id' => S::id() );
		$pair    = array(
			'organization_id' => S::id(),
			'contact_id'      => S::id(),
		);
		$other   = array(
			'id'       => S::id(),
			'other_id' => S::id(),
		);
		$reasons = S::list(
			array(
				'type' => 'string',
				'enum' => array( 'name', 'vat_number', 'email' ),
			)
		);

		return array(
			'kwazi/find-organizations'             => array(
				'label'       => __( 'Find organizations', 'kwazi' ),
				'description' => __( 'Searches organizations (companies, associations…) by name, VAT number, email or city. Returns at most `limit` organizations and a `next_cursor` for the next page.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'search'        => S::string( 100 ),
						'updated_since' => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'owner_user_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'limit'         => S::limit(),
						'cursor'        => S::string( 64 ),
					)
				),
				'output'      => S::page( S::organization() ),
				'run'         => static function ( array $in, Actor $actor ) {
					$query                = new OrganizationQuery();
					$query->search        = $in['search'] ?? null;
					$query->updated_since = Rest::utc( $in['updated_since'] ?? null );
					$query->owner_user_id = $in['owner_user_id'] ?? null;
					$query->limit         = (int) ( $in['limit'] ?? 25 );
					$query->cursor        = $in['cursor'] ?? null;
					return Json::page( self::organizations()->find( $actor, $query ), array( Json::class, 'organization' ) );
				},
			),
			'kwazi/get-organization'               => array(
				'label'       => __( 'Get an organization', 'kwazi' ),
				'description' => __( 'Returns one organization with its custom fields and the people linked to it (with their role). Only people the user may see are listed.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'organization' => S::organization(),
						'people'       => S::list( S::link( 'contact', S::contact() ) ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => array(
					'organization' => Json::organization( self::organizations()->get( $actor, $in['id'] ) ),
					'people'       => array_map( array( Json::class, 'contact_link' ), self::organizations()->people( $actor, $in['id'] ) ),
				),
			),
			'kwazi/get-organization-timeline'      => array(
				'label'       => __( 'Get the timeline of an organization', 'kwazi' ),
				'description' => __( 'Returns the timeline of an organization and of the people linked to it, newest first. Each entry about a person names that person. Use next_cursor to page back in time.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					$id + array(
						'limit'  => S::limit(),
						'cursor' => S::string( 64 ),
					),
					array( 'id' )
				),
				'output'      => S::page( S::activity() ),
				'run'         => static fn( array $in, Actor $actor ) => Json::page(
					self::organizations()->activities( $actor, $in['id'], (int) ( $in['limit'] ?? 25 ), $in['cursor'] ?? null ),
					array( Json::class, 'activity' )
				),
			),
			'kwazi/create-organization'            => array(
				'label'       => __( 'Create an organization', 'kwazi' ),
				'description' => __( 'Creates an organization. Needs a name. VAT numbers are stored without spaces or dots; a website without https:// gets it added.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::organization_input(),
				'output'      => S::organization(),
				'run'         => static fn( array $in, Actor $actor ) => Json::organization( self::organizations()->create( $actor, $in ) ),
			),
			'kwazi/update-organization'            => array(
				'label'       => __( 'Update an organization', 'kwazi' ),
				'description' => __( 'Enriches or corrects an organization. By default (mode fill_empty) only empty values are filled; existing values are never overwritten. Use mode overwrite only when the user asks to replace values.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'mode' => S::mode(),
						'data' => S::organization_input(),
					),
					array( 'id', 'data' )
				),
				'output'      => S::organization(),
				'run'         => static fn( array $in, Actor $actor ) => Json::organization( self::organizations()->update( $actor, $in['id'], (array) $in['data'], $in['mode'] ?? 'fill_empty' ) ),
			),
			'kwazi/delete-organization'            => array(
				'label'       => __( 'Delete an organization', 'kwazi' ),
				'description' => __( 'Moves an organization to the trash. Its people stay. It can be restored with kwazi/restore-organization. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'delete',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'id'      => S::id(),
						'deleted' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					self::organizations()->delete( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/restore-organization'           => array(
				'label'       => __( 'Restore an organization', 'kwazi' ),
				'description' => __( 'Takes an organization out of the trash, with its links to people and its custom fields.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::organization(),
				'run'         => static fn( array $in, Actor $actor ) => Json::organization( self::organizations()->restore( $actor, $in['id'] ) ),
			),
			'kwazi/find-organization-duplicates'   => array(
				'label'       => __( 'Find similar organizations', 'kwazi' ),
				'description' => __( 'Before creating an organization: lists existing ones with the same name (ignoring legal forms such as BV, NV, SRL or GmbH, case and punctuation), the same VAT number or the same email address, each with its reasons. Creating a similar one is still allowed, e.g. for a second branch.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'name'       => S::string( 190 ),
						'vat_number' => S::string( 30 ),
						'email'      => S::string( 190 ),
					)
				),
				'output'      => S::list(
					S::object(
						array(
							'organization' => S::organization(),
							'reasons'      => $reasons,
						)
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => array_map(
					array( Json::class, 'similar_organization' ),
					self::organizations()->find_duplicates( $actor, $in['name'] ?? '', $in['vat_number'] ?? '', $in['email'] ?? '' )
				),
			),
			'kwazi/list-organization-duplicates'   => array(
				'label'       => __( 'List possible duplicate organizations', 'kwazi' ),
				'description' => __( 'Lists pairs of organizations that may be the same (same name without legal form, VAT number or email address), oldest first, at most 100. Pairs marked with kwazi/dismiss-organization-duplicate are left out. Merge a real duplicate with kwazi/merge-organizations.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list(
					S::object(
						array(
							'first'   => S::organization(),
							'second'  => S::organization(),
							'reasons' => $reasons,
						)
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'organization_pair' ), self::organizations()->possible_duplicates( $actor ) ),
			),
			'kwazi/dismiss-organization-duplicate' => array(
				'label'       => __( 'Mark organizations as different', 'kwazi' ),
				'description' => __( 'Marks two organizations as not the same (e.g. two branches with one VAT number), so the pair no longer appears in kwazi/list-organization-duplicates.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $other, array( 'id', 'other_id' ) ),
				'output'      => S::object( $other + array( 'dismissed' => array( 'type' => 'boolean' ) ) ),
				'run'         => static function ( array $in, Actor $actor ) {
					self::organizations()->dismiss_duplicate( $actor, $in['id'], $in['other_id'] );
					return array(
						'id'        => $in['id'],
						'other_id'  => $in['other_id'],
						'dismissed' => true,
					);
				},
			),
			'kwazi/merge-organizations'            => array(
				'label'       => __( 'Merge two organizations', 'kwazi' ),
				'description' => __( 'Merges organization other_id into organization id when they are the same. id wins: only its empty values are filled from other_id. People, timeline and submissions move to id; values of other_id that differ are kept in the "merged" timeline entry. other_id is deleted for good. Only use this when the user explicitly asks to merge.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'delete',
				'input'       => S::input( $other, array( 'id', 'other_id' ) ),
				'output'      => S::organization(),
				'run'         => static fn( array $in, Actor $actor ) => Json::organization( self::organizations()->merge( $actor, $in['id'], $in['other_id'] ) ),
			),
			'kwazi/link-contact-organization'      => array(
				'label'       => __( 'Link a contact to an organization', 'kwazi' ),
				'description' => __( 'Links a person to an organization with an optional role (e.g. Owner, Accountant), or changes the role of an existing link. is_primary marks the main organization of that person.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input(
					$pair + array(
						'role'       => S::string( 100 ),
						'is_primary' => array( 'type' => 'boolean' ),
					),
					array( 'organization_id', 'contact_id' )
				),
				'output'      => S::object(
					$pair + array(
						'role'       => array( 'type' => array( 'string', 'null' ) ),
						'is_primary' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					$role    = isset( $in['role'] ) && '' !== $in['role'] ? $in['role'] : null;
					$primary = (bool) ( $in['is_primary'] ?? false );
					self::organizations()->link( $actor, $in['organization_id'], $in['contact_id'], $role, $primary );
					return array(
						'organization_id' => $in['organization_id'],
						'contact_id'      => $in['contact_id'],
						'role'            => $role,
						'is_primary'      => $primary,
					);
				},
			),
			'kwazi/unlink-contact-organization'    => array(
				'label'       => __( 'Unlink a contact from an organization', 'kwazi' ),
				'description' => __( 'Removes the link between a person and an organization. Both stay; the timeline keeps a record of the link.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'destructive' => true,
				'idempotent'  => true,
				'input'       => S::input( $pair, array( 'organization_id', 'contact_id' ) ),
				'output'      => S::object( $pair + array( 'linked' => array( 'type' => 'boolean' ) ) ),
				'run'         => static function ( array $in, Actor $actor ) {
					self::organizations()->unlink( $actor, $in['organization_id'], $in['contact_id'] );
					return array(
						'organization_id' => $in['organization_id'],
						'contact_id'      => $in['contact_id'],
						'linked'          => false,
					);
				},
			),
		);
	}

	/**
	 * Organization service.
	 */
	private static function organizations(): OrganizationService {
		return Plugin::services()->organizations();
	}
}
