<?php
/**
 * Contact and tag abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class ContactAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id      = array( 'id' => S::id() );
		$deleted = S::object(
			array(
				'id'      => S::id(),
				'deleted' => array( 'type' => 'boolean' ),
			)
		);

		return array(
			'kwazi/find-contacts'             => array(
				'label'       => __( 'Find contacts', 'kwazi' ),
				'description' => __( 'Searches contacts (people) by name, email or phone, and filters by status, tag, owner, organization, source (see kwazi/list-contact-sources), last change, an appointment in a period, or no appointment since a moment (who has not been in since…). Returns at most `limit` contacts and a `next_cursor` for the next page. Only contacts the user may see are returned.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'search'               => S::string( 100 ),
						'status'               => S::contact()['properties']['status'],
						'marketing'            => S::contact()['properties']['marketing'],
						'tag'                  => array_merge( S::string( 100 ), array( 'description' => 'Tag slug, e.g. newsletter.' ) ),
						'owner_user_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'organization'         => S::id(),
						'updated_since'        => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'created_since'        => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'source'               => S::string( 50 ),
						'origin'               => array(
							'type'        => 'string',
							'enum'        => array( 'first', 'last' ),
							'description' => 'Which touch origin_source and origin_medium look at: first (default) or last.',
						),
						'origin_source'        => S::string( 100 ) + array( 'description' => 'Where the contact came from (attribution source, e.g. google; see kwazi/get-overview sources).' ),
						'origin_medium'        => S::string( 100 ) + array( 'description' => 'With origin_source: the medium too (e.g. cpc).' ),
						'appointment_from'     => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'With an appointment (not cancelled or declined) starting at or after this moment.',
						),
						'appointment_to'       => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'With an appointment starting before this moment.',
						),
						'no_appointment_since' => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'Without an appointment since this moment, also who never had one.',
						),
						'include_deleted'      => array( 'type' => 'boolean' ),
						'limit'                => S::limit(),
						'cursor'               => S::string( 64 ),
					)
				),
				'output'      => S::page( S::contact() ),
				'run'         => static function ( array $in, Actor $actor ) {
					$query                  = new ContactQuery();
					$query->search          = $in['search'] ?? null;
					$query->status          = $in['status'] ?? null;
					$query->marketing       = $in['marketing'] ?? null;
					$query->tag             = $in['tag'] ?? null;
					$query->owner_user_id   = $in['owner_user_id'] ?? null;
					$query->organization    = $in['organization'] ?? null;
					$query->updated_since   = Rest::utc( $in['updated_since'] ?? null );
					$query->created_since   = Rest::utc( $in['created_since'] ?? null );
					$query->source          = '' === (string) ( $in['source'] ?? '' ) ? null : (string) $in['source'];
					$query->origin_touch    = 'last' === ( $in['origin'] ?? null ) ? 'last' : 'first';
					$query->origin_source   = '' === (string) ( $in['origin_source'] ?? '' ) ? null : (string) $in['origin_source'];
					$query->origin_medium   = '' === (string) ( $in['origin_medium'] ?? '' ) ? null : (string) $in['origin_medium'];
					$query->appointment_from     = Rest::utc( $in['appointment_from'] ?? null );
					$query->appointment_to       = Rest::utc( $in['appointment_to'] ?? null );
					$query->no_appointment_since = Rest::utc( $in['no_appointment_since'] ?? null );
					$query->include_deleted = (bool) ( $in['include_deleted'] ?? false );
					$query->limit           = (int) ( $in['limit'] ?? 25 );
					$query->cursor          = $in['cursor'] ?? null;
					return Json::page( self::contacts()->find( $actor, $query ), array( Json::class, 'contact' ) );
				},
			),
			'kwazi/get-contact'               => array(
				'label'       => __( 'Get a contact', 'kwazi' ),
				'description' => __( 'Returns one contact with its custom fields, tags, the organizations it belongs to and its most recent timeline entries (notes, changes, bookings). Use the id from kwazi/find-contacts.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					$id + array(
						'timeline_limit' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 50,
							'default' => 10,
						),
					),
					array( 'id' )
				),
				'output'      => S::object(
					array(
						'contact'       => S::contact(),
						'organizations' => S::list( S::link( 'organization', S::organization() ) ),
						'timeline'      => S::list( S::activity() ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					$limit = (int) ( $in['timeline_limit'] ?? 10 );
					return array(
						'contact'       => Json::contact( self::contacts()->get( $actor, $in['id'] ) ),
						'organizations' => array_map( array( Json::class, 'organization_link' ), Plugin::services()->organizations()->of_contact( $actor, $in['id'] ) ),
						'timeline'      => $limit > 0 ? array_map( array( Json::class, 'activity' ), self::contacts()->activities( $actor, $in['id'], $limit )->items ) : array(),
					);
				},
			),
			'kwazi/get-contact-timeline'      => array(
				'label'       => __( 'Get the timeline of a contact', 'kwazi' ),
				'description' => __( 'Returns timeline entries of a contact, newest first: notes, changes (with old and new values, channel and actor), links with organizations. Use next_cursor to page back in time.', 'kwazi' ),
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
					self::contacts()->activities( $actor, $in['id'], (int) ( $in['limit'] ?? 25 ), $in['cursor'] ?? null ),
					array( Json::class, 'activity' )
				),
			),
			'kwazi/get-contact-consents'      => array(
				'label'       => __( 'Get the consents of a contact', 'kwazi' ),
				'description' => __( 'Returns what a contact agreed to, oldest first: purpose (e.g. privacy, newsletter), the text exactly as the person saw it, when, and whether it was verified (confirmed by email). Consent from a public form is not verified.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::list( S::consent() ),
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'consent' ), self::contacts()->consents( $actor, $in['id'] ) ),
			),
			'kwazi/find-duplicates'           => array(
				'label'       => __( 'Find duplicate contacts', 'kwazi' ),
				'description' => __( 'Checks whether a contact with this email address already exists, before creating one. Only the email address makes two contacts the same; names and phone numbers may repeat. A match the user may not see is reported without an id.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array( 'email' => S::string( 190 ) ) ),
				'output'      => S::list(
					S::object(
						array(
							'id'      => S::nullable_id(),
							'visible' => array( 'type' => 'boolean' ),
							'match'   => array(
								'type' => 'string',
								'enum' => array( 'email' ),
							),
						)
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => self::contacts()->find_duplicates( $actor, $in['email'] ?? null ),
			),
			'kwazi/create-contact'            => array(
				'label'       => __( 'Create a contact', 'kwazi' ),
				'description' => __( 'Creates a contact. Needs at least a name, an email address or a phone number. Fails with kwazi_duplicate and the existing id when the email address is already used: update that contact instead.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::contact_input(),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( self::contacts()->create( $actor, $in ) ),
			),
			'kwazi/update-contact'            => array(
				'label'       => __( 'Update a contact', 'kwazi' ),
				'description' => __( 'Enriches or corrects a contact. By default (mode fill_empty) only empty values are filled and tags are added; existing values are never overwritten. Use mode overwrite only when the user asks to replace values. Every change is logged with old and new values.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'mode'                => S::mode(),
						'data'                => S::contact_input(),
						'expected_updated_at' => array(
							'type'        => 'string',
							'description' => 'updated_at of the contact as you read it. When someone saved it since, nothing is saved and the call fails with kwazi_changed: read the contact again.',
						),
					),
					array( 'id', 'data' )
				),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( self::contacts()->update( $actor, $in['id'], (array) $in['data'], $in['mode'] ?? 'fill_empty', $in['expected_updated_at'] ?? null ) ),
			),
			'kwazi/add-note'                  => array(
				'label'       => __( 'Add a note to a contact', 'kwazi' ),
				'description' => __( 'Adds a plain-text note to the timeline of a contact, e.g. a call summary or a follow-up reminder.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'body' => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 65535,
						),
					),
					array( 'id', 'body' )
				),
				'output'      => S::activity(),
				'run'         => static fn( array $in, Actor $actor ) => Json::activity( self::contacts()->add_note( $actor, $in['id'], $in['body'] ) ),
			),
			'kwazi/delete-contact'            => array(
				'label'       => __( 'Delete a contact', 'kwazi' ),
				'description' => __( 'Moves a contact to the trash. It can be restored with kwazi/restore-contact until the trash is emptied. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'delete',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => $deleted,
				'run'         => static function ( array $in, Actor $actor ) {
					self::contacts()->delete( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/restore-contact'           => array(
				'label'       => __( 'Restore a contact', 'kwazi' ),
				'description' => __( 'Takes a contact out of the trash, with its fields, tags, links and timeline.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( self::contacts()->restore( $actor, $in['id'] ) ),
			),
			'kwazi/merge-contacts'            => array(
				'label'       => __( 'Merge two contacts', 'kwazi' ),
				'description' => __( 'Merges contact other_id into contact id when they are the same person. id wins: only its empty values are filled from other_id. Tags, organizations, timeline, consents, submissions and appointments move to id; values of other_id that differ are kept in the "merged" timeline entry. other_id is deleted for good. ask_marketing: true asks the address of id for marketing consent by mail when other_id had it (consent is never copied). Only use this when the user explicitly asks to merge.', 'kwazi' ),
				'capability'  => Capability::DELETE_CONTACTS,
				'kind'        => 'delete',
				'input'       => S::input(
					$id + array(
						'other_id'      => S::id(),
						'ask_marketing' => array( 'type' => 'boolean' ),
					),
					array( 'id', 'other_id' )
				),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( Plugin::services()->marketing()->merge( $actor, $in['id'], $in['other_id'], (bool) ( $in['ask_marketing'] ?? false ) ) ),
			),
			'kwazi/request-marketing-consent' => array(
				'label'       => __( 'Ask a contact for marketing consent', 'kwazi' ),
				'description' => __( 'Mails the contact a confirmation link; only after the person clicks it is the contact subscribed to marketing (double opt-in). Needs an email address; one mail per day at most. For an unsubscribed contact, a reason is required (e.g. "asked by phone on 14/10"). Never tell the user someone is subscribed before they confirmed.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array( 'reason' => S::string( 255 ) ),
					array( 'id' )
				),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( Plugin::services()->marketing()->request( $actor, $in['id'], $in['reason'] ?? null ) ),
			),
			'kwazi/unsubscribe-contact'       => array(
				'label'       => __( 'Unsubscribe a contact from marketing', 'kwazi' ),
				'description' => __( 'Unsubscribes the contact from all marketing, at once. The address is remembered (as a hash), also if the contact is deleted later, so it is never subscribed again without the person confirming by email.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::contact(),
				'run'         => static fn( array $in, Actor $actor ) => Json::contact( Plugin::services()->marketing()->unsubscribe( $actor, $in['id'] ) ),
			),
			'kwazi/list-tags'                 => array(
				'label'       => __( 'List tags', 'kwazi' ),
				'description' => __( 'Lists every tag with its slug. Use a slug to filter kwazi/find-contacts, or a name to tag a contact.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::tag() ),
				'run'         => static fn( array $in, Actor $actor ) => self::contacts()->tags( $actor ),
			),
			'kwazi/list-contact-sources'      => array(
				'label'       => __( 'List contact sources', 'kwazi' ),
				'description' => __( 'Lists where contacts came from (the source of each contact, e.g. a form, a fair or an import), alphabetically. Use one to filter kwazi/find-contacts.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'run'         => static fn( array $in, Actor $actor ) => self::contacts()->sources( $actor ),
			),
			'kwazi/list-team'                 => array(
				'label'       => __( 'List the team', 'kwazi' ),
				'description' => __( 'Lists the people who can own contacts (WordPress users with access to Kwazi), with their user id. Use the id as owner_user_id when assigning a contact.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::member() ),
				'run'         => static fn() => Team::members(),
			),
			'kwazi/create-tag'                => array(
				'label'       => __( 'Create a tag', 'kwazi' ),
				'description' => __( 'Creates a tag, or returns the existing tag with the same slug. Tags are also created automatically when you tag a contact.', 'kwazi' ),
				'capability'  => Capability::EDIT_CONTACTS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( array( 'name' => S::string( 100 ) ), array( 'name' ) ),
				'output'      => S::object(
					array(
						'tag'     => S::tag(),
						'created' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					[ $tag, $created ] = self::contacts()->create_tag( $actor, $in['name'] );
					return array(
						'tag'     => $tag,
						'created' => $created,
					);
				},
			),
			'kwazi/rename-tag'                => array(
				'label'       => __( 'Rename a tag', 'kwazi' ),
				'description' => __( 'Renames a tag on every contact that has it. The slug follows the new name; kwazi_duplicate when another tag already has that name. Managers only.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input(
					array(
						'slug' => S::string( 100 ),
						'name' => S::string( 100 ),
					),
					array( 'slug', 'name' )
				),
				'output'      => S::tag(),
				'run'         => static fn( array $in, Actor $actor ) => self::contacts()->rename_tag( $actor, $in['slug'], $in['name'] ),
			),
			'kwazi/delete-tag'                => array(
				'label'       => __( 'Delete a tag', 'kwazi' ),
				'description' => __( 'Takes a tag off every contact and deletes it; this cannot be undone. Answers how many contacts had it. Managers only. Only use this when the user explicitly asks to delete the tag.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'delete',
				'input'       => S::input( array( 'slug' => S::string( 100 ) ), array( 'slug' ) ),
				'output'      => S::object( array( 'contacts' => array( 'type' => 'integer' ) ) ),
				'run'         => static fn( array $in, Actor $actor ) => array( 'contacts' => self::contacts()->delete_tag( $actor, $in['slug'] ) ),
			),
		);
	}

	/**
	 * Contact service.
	 */
	private static function contacts(): ContactService {
		return Plugin::services()->contacts();
	}
}
