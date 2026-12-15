<?php
/**
 * The OpenAPI 3.1 description of this installation (Fase 4e): every kwazi/v1 route, documented by
 * the ability that does the same (label, description, capability, input and output schemas), the
 * custom fields of the site and the webhook events. GET /openapi.json; the docs site builds its
 * API reference from it (4f).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Integration\EventCatalog;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Integrations\McpServer;
use Kwazi\Plugin;
use WP_Ability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAPI document builder.
 */
final class OpenApi {

	/**
	 * Every route: "METHOD /path" → the ability with the same input and output (a string), or a
	 * description: related ability (same domain action, other shape; `schema` names the JsonSchema
	 * method of the answer, list_answer() the item of a bare list), public (website visitors, no
	 * login) or csv (a file instead of JSON). `body` and `answer` name a method of this class with the
	 * JSON body and the answer of a route that has no ability with the same shape (public routes,
	 * DELETE with a body).
	 * Every documented read is executed by a test and checked against its schema.
	 *
	 * @var array<string, string|array<string, string>>
	 */
	public const MAP = array(
		'GET /apps'                                        => 'list-apps',
		'PATCH /apps/{app}'                                => array(
			'summary'    => 'Turn an app on or off (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /appointments'                                => 'find-appointments',
		'POST /appointments'                               => 'book-appointment',
		'GET /appointments/{id}'                           => 'get-appointment',
		'PATCH /appointments/{id}'                         => 'update-appointment-note',
		'POST /appointments/{id}/cancel'                   => 'cancel-appointment',
		'POST /appointments/{id}/complete'                 => 'complete-appointment',
		'POST /appointments/{id}/confirm'                  => 'confirm-appointment',
		'POST /appointments/{id}/decline'                  => 'decline-appointment',
		'POST /appointments/{id}/no-show'                  => 'mark-no-show',
		'POST /appointments/{id}/place'                    => 'change-appointment-place',
		'POST /appointments/{id}/reschedule'               => 'reschedule-appointment',
		'GET /audit-log'                                   => 'find-audit-entries',
		'GET /booking-widget/embed'                        => 'get-booking-embed',
		'POST /booking-widget/embed-in-page'               => 'embed-booking-in-page',
		'POST /booking/book'                               => array(
			'public' => 'Book an appointment as a website visitor (honeypot, time token, rate limit).',
			'body'   => 'public_booking',
			'answer' => 'public_booking_result',
		),
		'POST /booking/manage'                             => array(
			'public' => 'Open an appointment with the token from its manage link.',
			'body'   => 'manage_token',
			'answer' => 'manage_view',
		),
		'POST /booking/manage/cancel'                      => array(
			'public' => 'Cancel an appointment with the token from its manage link.',
			'body'   => 'manage_token',
			'answer' => 'manage_view',
		),
		'POST /booking/manage/reschedule'                  => array(
			'public' => 'Move an appointment with the token from its manage link.',
			'body'   => 'manage_reschedule',
			'answer' => 'manage_view',
		),
		'POST /booking/manage/slots'                       => array(
			'public' => 'Free times to move an appointment to, with the token from its manage link; its own time counts as free.',
			'body'   => 'manage_slots',
			'answer' => 'manage_slots_answer',
		),
		'GET /booking/services'                            => array( 'public' => 'Services that can be booked online, for the booking widget.' ),
		'GET /booking/slots'                               => array( 'public' => 'Free times of a service, for the booking widget.' ),
		'GET /me/details'                                  => 'get-own-details',
		'GET /me/appointments'                             => 'list-own-appointments',
		'GET /me/appointments/{id}/slots'                  => 'get-own-free-times',
		'POST /me/appointments/{id}/reschedule'            => 'reschedule-own-appointment',
		'POST /me/appointments/{id}/cancel'                => 'cancel-own-appointment',
		'GET /calendar'                                    => 'get-calendar',
		'GET /closures'                                    => 'list-closures',
		'POST /closures'                                   => array(
			'related' => 'add-time-off',
			'summary' => 'Close the business for a day or a period',
		),
		'GET /contacts'                                    => 'find-contacts',
		'POST /contacts'                                   => 'create-contact',
		'GET /contacts/{id}'                               => array(
			'related' => 'get-contact',
			'summary' => 'Get a contact',
			'schema'  => 'contact',
		),
		'PATCH /contacts/{id}'                             => array(
			'related' => 'update-contact',
			'summary' => 'Update a contact (fills empty values; ?mode=overwrite overwrites)',
		),
		'DELETE /contacts/{id}'                            => 'delete-contact',
		'GET /contacts/{id}/activities'                    => 'get-contact-timeline',
		'GET /contacts/{id}/consents'                      => 'get-contact-consents',
		'POST /contacts/{id}/marketing/request'            => 'request-marketing-consent',
		'POST /contacts/{id}/marketing/unsubscribe'        => 'unsubscribe-contact',
		'POST /contacts/{id}/merge'                        => 'merge-contacts',
		'POST /contacts/{id}/notes'                        => 'add-note',
		'GET /contacts/{id}/organizations'                 => array(
			'related' => 'get-contact',
			'summary' => 'Organizations a contact belongs to, with the role',
		),
		'POST /contacts/{id}/restore'                      => 'restore-contact',
		'POST /contacts/duplicates'                        => 'find-duplicates',
		'DELETE /exceptions/{id}'                          => 'remove-time-off',
		'GET /exports/audit-log.csv'                       => array( 'csv' => 'export-audit-log' ),
		'GET /exports/contacts.csv'                        => array( 'csv' => 'export-contacts' ),
		'GET /exports/organizations.csv'                   => array( 'csv' => 'export-organizations' ),
		'GET /exports/submissions.csv'                     => array( 'csv' => 'export-submissions' ),
		'GET /field-groups'                                => array(
			'related' => 'list-fields',
			'summary' => 'Groups of custom fields',
		),
		'POST /field-groups'                               => 'create-field-group',
		'PATCH /field-groups/{id}'                         => 'update-field-group',
		'DELETE /field-groups/{id}'                        => 'delete-field-group',
		'GET /fields'                                      => array(
			'related' => 'list-fields',
			'summary' => 'Custom fields of contacts or organizations',
		),
		'POST /fields'                                     => 'create-field',
		'PATCH /fields/{id}'                               => 'update-field',
		'DELETE /fields/{id}'                              => array(
			'related' => 'update-field',
			'summary' => 'Archive a custom field (its values are kept)',
		),
		'GET /forms'                                       => 'list-forms',
		'POST /forms'                                      => 'create-form',
		'GET /forms/templates'                             => 'list-form-templates',
		'GET /forms/{id}'                                  => 'get-form',
		'PATCH /forms/{id}'                                => 'update-form',
		'DELETE /forms/{id}'                               => 'delete-form',
		'POST /forms/{id}/duplicate'                       => 'duplicate-form',
		'GET /forms/{id}/embed'                            => 'get-embed',
		'POST /forms/{id}/embed-in-page'                   => 'embed-in-page',
		'POST /forms/{id}/submit'                          => array(
			'public' => 'Submit a published form as a website visitor (honeypot, time token, rate limit).',
			'body'   => 'form_submit',
			'answer' => 'form_submit_answer',
		),
		'GET /forms/{id}/token'                            => array(
			'public' => 'A fresh time token for a published form (pages served from a cache).',
			'answer' => 'form_token',
		),
		'POST /imports'                                    => 'create-import',
		'GET /imports/{id}'                                => 'get-import',
		'PATCH /imports/{id}'                              => array(
			'related' => 'start-import',
			'summary' => 'Correct the column mapping and options of an import',
		),
		'GET /imports/{id}/errors.csv'                     => array(
			'csv'     => 'get-import',
			'summary' => 'The rows of an import that failed, with the reason',
		),
		'POST /imports/{id}/start'                         => 'start-import',
		'POST /marketing/confirm'                          => array( 'public' => 'Confirm a marketing subscription with the token from the email (double opt-in).' ),
		'POST /marketing/unsubscribe'                      => array( 'public' => 'Unsubscribe from marketing with the token from an email.' ),
		'GET /openapi.json'                                => array(
			'capability' => Capability::VIEW_CONTACTS,
			'summary'    => 'This document: the OpenAPI 3.1 description of this installation',
		),
		'GET /organizations'                               => 'find-organizations',
		'POST /organizations'                              => 'create-organization',
		'POST /organizations/duplicates'                   => 'find-organization-duplicates',
		'GET /organizations/possible-duplicates'           => 'list-organization-duplicates',
		'GET /organizations/{id}'                          => array(
			'related' => 'get-organization',
			'summary' => 'Get an organization',
			'schema'  => 'organization',
		),
		'PATCH /organizations/{id}'                        => array(
			'related' => 'update-organization',
			'summary' => 'Update an organization (fills empty values; ?mode=overwrite overwrites)',
		),
		'DELETE /organizations/{id}'                       => 'delete-organization',
		'GET /organizations/{id}/activities'               => 'get-organization-timeline',
		'GET /organizations/{id}/contacts'                 => array(
			'related' => 'get-organization',
			'summary' => 'People linked to an organization, with their role',
		),
		'PUT /organizations/{id}/contacts/{contact_id}'    => array(
			'related' => 'link-contact-organization',
			'summary' => 'Link a contact to an organization, with a role',
		),
		'DELETE /organizations/{id}/contacts/{contact_id}' => array(
			'related' => 'unlink-contact-organization',
			'summary' => 'Unlink a contact from an organization',
		),
		'POST /organizations/{id}/merge'                   => 'merge-organizations',
		'POST /organizations/{id}/not-duplicate'           => 'dismiss-organization-duplicate',
		'POST /organizations/{id}/restore'                 => 'restore-organization',
		'GET /overview'                                    => 'get-overview',
		'POST /privacy/personal-data'                      => 'export-personal-data',
		'POST /privacy/erase'                              => 'erase-personal-data',
		'GET /services'                                    => 'list-services',
		'POST /services'                                   => 'create-service',
		'GET /services/{id}'                               => 'get-service',
		'PATCH /services/{id}'                             => 'update-service',
		'DELETE /services/{id}'                            => 'archive-service',
		'GET /settings/api-access'                         => 'get-api-access',
		'PATCH /settings/api-access'                       => array(
			'summary'    => 'Choose which roles may make and use API keys (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_integrations',
		),
		'GET /settings/booking'                            => 'get-booking-settings',
		'PATCH /settings/booking'                          => 'update-booking-settings',
		'GET /settings/form-style'                         => 'get-form-style',
		'GET /settings/general'                            => 'get-general-settings',
		'GET /settings/telemetry'                          => 'get-telemetry',
		'PATCH /settings/telemetry'                        => array(
			'summary'    => 'Give or take consent to share with Kwazi (only from the app: consent comes from a person, not an integration or AI assistant)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /setup'                                       => 'get-setup',
		'GET /support'                                     => 'get-support',
		'POST /support/requests'                           => array(
			'summary'    => 'Send a question, bug or idea to Kwazi support (only from the app: a person sends it, not an integration or AI assistant)',
			'capability' => 'kwazi_view_contacts',
		),
		'GET /integrations/ai'                             => 'get-ai-status',
		'GET /api-keys'                                    => 'list-api-keys',
		'POST /api-keys'                                   => array(
			'summary'    => 'Make a Kwazi API key for yourself; the key is returned once (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_integrations',
		),
		'DELETE /api-keys/{id}'                            => 'revoke-api-key',
		'GET /settings/privacy'                            => 'get-privacy-settings',
		'PATCH /settings/privacy'                          => array(
			'summary'    => 'Choose what happens to the data when the plugin is deleted (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'POST /feedback/deactivate'                        => array(
			'summary'    => 'Send why the plugin is deactivated (the plugins screen asks; only the reason, the text and the versions go to Kwazi)',
			'capability' => 'activate_plugins',
		),
		'PATCH /setup'                                     => 'update-setup',
		'PATCH /settings/general'                          => 'update-general-settings',
		'PUT /settings/general/ip-header'                  => array(
			'summary'    => 'Choose which proxy header Kwazi trusts for visitor addresses (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /settings/portal'                             => 'get-portal-settings',
		'PATCH /settings/portal'                           => array(
			'summary'    => 'Change the team portal: address, two-factor login, access, logo (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /settings/roles'                              => 'get-roles',
		'PATCH /settings/roles/{role}'                     => array(
			'summary'    => 'Change the rights of a Kwazi role (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /settings/portal/path'                        => 'check-portal-path',
		'POST /settings/portal/check-host'                 => array(
			'summary'    => 'Check the own address of the team portal (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'PATCH /settings/form-style'                       => 'update-form-style',
		'GET /slots'                                       => 'get-available-slots',
		'GET /staff'                                       => 'list-staff',
		'POST /staff'                                      => array(
			'summary'    => 'Invite a team member (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'PATCH /staff/{user}'                              => 'update-staff',
		'DELETE /staff/{user}'                             => array(
			'summary'    => 'Remove a team member (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
			'body'       => 'remove_staff',
		),
		'GET /invitations'                                 => 'list-invitations',
		'DELETE /invitations/{id}'                         => array(
			'summary'    => 'Revoke a pending invitation (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'POST /invitations/{id}/resend'                    => array(
			'summary'    => 'Send a pending invitation again with a new link (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'POST /staff/{user}/invitation'                    => array(
			'summary'    => 'Send a new team member who never signed in the link to choose a password again (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'PUT /staff/{user}/name'                           => array(
			'summary'    => 'Change the name clients see of a team member, also your own: it is the WordPress display name (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_bookings',
		),
		'PUT /staff/{user}/role'                           => array(
			'summary'    => 'Change the role of a team member (only in Kwazi itself: a person does this, not an API key or AI assistant; kwazi/explain-admin-task gives the steps)',
			'capability' => 'kwazi_manage_crm',
		),
		'GET /staff/{user}/hours'                          => array(
			'related' => 'get-staff-schedule',
			'summary' => 'Weekly hours of a staff member',
		),
		'PUT /staff/{user}/hours'                          => 'update-staff-hours',
		'GET /staff/{user}/exceptions'                     => array(
			'related' => 'get-staff-schedule',
			'summary' => 'Time off and extra hours of a staff member',
		),
		'POST /staff/{user}/exceptions'                    => 'add-time-off',
		'GET /submissions'                                 => 'find-submissions',
		'GET /submissions/{id}'                            => 'get-submission',
		'DELETE /submissions/{id}'                         => 'delete-submission',
		'POST /submissions/{id}/not-spam'                  => 'mark-submission-not-spam',
		'GET /tags'                                        => 'list-tags',
		'PATCH /tags/{slug}'                               => 'rename-tag',
		'DELETE /tags/{slug}'                              => 'delete-tag',
		'GET /contacts/sources'                            => 'list-contact-sources',
		'POST /tags'                                       => array(
			'related' => 'create-tag',
			'summary' => 'Create a tag (or get the existing one with the same slug)',
			'schema'  => 'tag',
		),
		'GET /team'                                        => 'list-team',
		'GET /webhooks'                                    => 'list-webhooks',
		'POST /webhooks'                                   => 'create-webhook',
		'GET /webhooks/events'                             => 'list-webhook-events',
		'GET /webhooks/{id}'                               => 'get-webhook',
		'PATCH /webhooks/{id}'                             => 'update-webhook',
		'DELETE /webhooks/{id}'                            => 'delete-webhook',
		'POST /webhooks/{id}/secret'                       => 'regenerate-webhook-secret',
		'POST /webhooks/{id}/test'                         => 'test-webhook',
		'GET /webhooks/{id}/deliveries'                    => 'find-webhook-deliveries',
		'GET /webhook-deliveries/{id}'                     => 'get-webhook-delivery',
		'POST /webhook-deliveries/{id}/resend'             => 'resend-webhook-delivery',
	);

	/**
	 * Routes that answer 201 Created.
	 */
	private const CREATED = array( 'POST /appointments', 'POST /booking/book', 'POST /closures', 'POST /contacts', 'POST /contacts/{id}/notes', 'POST /field-groups', 'POST /fields', 'POST /forms', 'POST /forms/{id}/duplicate', 'POST /imports', 'POST /organizations', 'POST /services', 'POST /staff/{user}/exceptions', 'POST /webhooks' );

	/**
	 * Routes that answer 201 when they made something new and 200 when it already existed.
	 */
	private const CREATED_OR_OK = array( 'POST /tags', 'POST /staff', 'POST /forms/{id}/embed-in-page', 'POST /booking-widget/embed-in-page' );

	/**
	 * Routes that answer 204 No Content.
	 */
	private const NO_CONTENT = array( 'DELETE /contacts/{id}', 'DELETE /exceptions/{id}', 'DELETE /invitations/{id}', 'POST /invitations/{id}/resend', 'POST /staff/{user}/invitation', 'DELETE /field-groups/{id}', 'DELETE /forms/{id}', 'DELETE /organizations/{id}', 'DELETE /organizations/{id}/contacts/{contact_id}', 'PUT /organizations/{id}/contacts/{contact_id}', 'POST /organizations/{id}/not-duplicate', 'DELETE /submissions/{id}', 'DELETE /webhooks/{id}' );

	/**
	 * Route argument keywords copied into a parameter schema.
	 */
	private const SCHEMA_KEYS = array( 'type', 'format', 'enum', 'items', 'minimum', 'maximum', 'maxLength', 'minLength', 'maxItems', 'default', 'description' );

	/**
	 * The document.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		$paths = array();
		foreach ( rest_get_server()->get_routes( Rest::NAMESPACE ) as $pattern => $handlers ) {
			$path = substr( $pattern, strlen( '/' . Rest::NAMESPACE ) );
			// The MCP server (McpServer) is a JSON-RPC transport, not a REST resource: its tools are the abilities described here.
			if ( '' === $path || '/' . McpServer::ROUTE === $path ) {
				continue;
			}
			$params = self::path_parameters( $path );
			$path   = (string) preg_replace( '/\(\?P<(\w+)>[^)]+\)/', '{$1}', $path );
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( $handler['methods'] ) as $method ) {
					$paths[ $path ][ strtolower( $method ) ] = self::operation( $method, $path, $params, (array) ( $handler['args'] ?? array() ) );
				}
			}
		}
		ksort( $paths );

		return array(
			'openapi'    => '3.1.0',
			'info'       => array(
				'title'       => 'Kwazi API',
				'version'     => KWAZI_VERSION,
				'license'     => array(
					'name'       => 'GPL-2.0-or-later',
					'identifier' => 'GPL-2.0-or-later',
				),
				'description' => 'Contacts, forms and appointments of this WordPress site. Authenticate with a Kwazi API key (Kwazi → Integrations → API & keys) in the header Authorization: Bearer kwz_… (or X-Kwazi-Key). A key only opens these routes, never the rest of WordPress; application passwords are not accepted. Lists return { items, next_cursor, total }; pass next_cursor as cursor for the next page and updated_since to poll. Errors return { code, message, details }.',
			),
			'servers'    => array( array( 'url' => rest_url( Rest::NAMESPACE ) ) ),
			'security'   => array( array( 'apiKey' => array() ) ),
			'paths'      => $paths,
			'webhooks'   => self::webhooks(),
			'components' => array(
				'securitySchemes' => array(
					'apiKey' => array(
						'type'         => 'http',
						'scheme'       => 'bearer',
						'bearerFormat' => 'kwz_<12 characters>_<40 characters>',
						'description'  => 'A Kwazi API key, made by a person in Kwazi → Integrations → API & keys and shown once. It has the Kwazi rights of the person who made it.',
					),
				),
				'schemas'         => array(
					'Error'              => array(
						'type'       => 'object',
						'required'   => array( 'code', 'message' ),
						'properties' => array(
							'code'    => array( 'type' => 'string' ),
							'message' => array( 'type' => 'string' ),
							'details' => array(
								'type'        => 'object',
								'description' => 'Per field the error code, e.g. { "email": "invalid_email" }.',
							),
						),
					),
					'ContactFields'      => self::custom_fields( 'contact' ),
					'OrganizationFields' => self::custom_fields( 'organization' ),
				),
			),
		);
	}

	/**
	 * One operation.
	 *
	 * @param string                              $method Method.
	 * @param string                              $path   OpenAPI path.
	 * @param array<int, array<string, mixed>>    $params Path parameters.
	 * @param array<string, array<string, mixed>> $args   Route arguments.
	 * @return array<string, mixed>
	 */
	private static function operation( string $method, string $path, array $params, array $args ): array {
		$entry     = self::MAP[ "$method $path" ] ?? null;
		$ability   = null;
		$same      = is_string( $entry );
		$operation = array(
			'operationId' => strtolower( $method ) . str_replace( ' ', '', ucwords( (string) preg_replace( '/[^a-z0-9]+/i', ' ', $path ) ) ),
			'summary'     => '',
			'parameters'  => $params,
		);
		if ( is_string( $entry ) || isset( $entry['related'] ) || isset( $entry['csv'] ) ) {
			$name    = 'kwazi/' . ( is_string( $entry ) ? $entry : ( $entry['related'] ?? $entry['csv'] ) );
			$ability = wp_get_ability( $name );
		}
		if ( $ability instanceof WP_Ability ) {
			$capability                      = (string) $ability->get_meta_item( 'kwazi_capability', '' );
			$operation['summary']            = is_array( $entry ) && isset( $entry['summary'] ) ? $entry['summary'] : $ability->get_label();
			$operation['description']        = $ability->get_description() . ( '' === $capability ? '' : "\n\nPermission: `$capability` · Ability: `" . $ability->get_name() . '`' );
			$operation['x-kwazi-ability']    = $ability->get_name();
			$operation['x-kwazi-capability'] = $capability;
		}
		if ( is_array( $entry ) && isset( $entry['capability'] ) ) {
			$operation['summary']            = $entry['summary'];
			$operation['x-kwazi-capability'] = $entry['capability'];
		}
		if ( is_array( $entry ) && isset( $entry['public'] ) ) {
			$operation['summary']        = $entry['public'];
			$operation['x-kwazi-public'] = true;
			$operation['security']       = array();
		}

		// Query parameters from the route; a body for writing methods.
		$in = $ability instanceof WP_Ability && $same ? (array) $ability->get_input_schema() : array();
		if ( is_array( $entry ) && isset( $entry['body'] ) ) {
			$operation['requestBody'] = array(
				'required' => true,
				'content'  => array( 'application/json' => array( 'schema' => self::{$entry['body']}() ) ),
			);
		} elseif ( in_array( $method, array( 'GET', 'DELETE' ), true ) ) {
			foreach ( $args as $name => $arg ) {
				$operation['parameters'][] = array(
					'name'     => (string) $name,
					'in'       => 'query',
					'required' => ! empty( $arg['required'] ),
					'schema'   => array_intersect_key( $arg, array_flip( self::SCHEMA_KEYS ) ) + array( 'type' => 'string' ),
				);
			}
		} else {
			$body = isset( $in['properties'] ) ? array_diff_key( $in['properties'], array_flip( array_merge( array( 'id', 'user_id', 'contact_id' ), array_column( $params, 'name' ) ) ) ) : array();
			foreach ( $args as $name => $arg ) {
				$body[ $name ] ??= array_intersect_key( $arg, array_flip( self::SCHEMA_KEYS ) );
			}
			$operation['requestBody'] = array(
				'required' => false,
				'content'  => array(
					'application/json' => array(
						'schema' => array(
							'type'       => 'object',
							'properties' => (object) $body,
						),
					),
				),
			);
		}//end if

		// Responses.
		$key     = "$method $path";
		$success = in_array( $key, self::CREATED, true ) ? '201' : ( in_array( $key, self::NO_CONTENT, true ) ? '204' : '200' );
		if ( is_array( $entry ) && isset( $entry['csv'] ) ) {
			$response = array(
				'description' => 'The CSV file as JSON: csv is UTF-8 with BOM, header row first, formula-safe.',
				'content'     => array(
					'application/json' => array(
						'schema' => array(
							'type'       => 'object',
							'required'   => array( 'file_name', 'csv' ),
							'properties' => array(
								'file_name' => array( 'type' => 'string' ),
								'csv'       => array( 'type' => 'string' ),
							),
						),
					),
				),
			);
		} elseif ( '204' === $success ) {
			$response = array( 'description' => 'Done.' );
		} else {
			$out  = array( 'type' => 'object' );
			$list = self::list_answer( $key );
			if ( null !== $list ) {
				$out = self::with_fields( JsonSchema::list( $list ) );
			} elseif ( is_array( $entry ) && isset( $entry['answer'] ) ) {
				$out = self::{$entry['answer']}();
			} elseif ( is_array( $entry ) && isset( $entry['schema'] ) ) {
				$out = self::with_fields( JsonSchema::{$entry['schema']}() );
			} elseif ( $ability instanceof WP_Ability && $same ) {
				$out = self::with_fields( (array) $ability->get_output_schema() );
			}
			$response = array(
				'description' => 'OK',
				'content'     => array( 'application/json' => array( 'schema' => $out ) ),
			);
		}//end if
		$operation['responses'] = array(
			$success => $response,
		);
		if ( in_array( $key, self::CREATED_OR_OK, true ) ) {
			$operation['responses']['201'] = array( 'description' => 'Made new.' ) + $response;
			$response['description']       = 'It already existed.';
			$operation['responses']['200'] = $response;
		}
		$operation['responses'] += array(
			'4XX' => array(
				'description' => 'Error: 400 invalid input (details per field), 401 not logged in, 403 no permission, 404 not found, 409 conflict, 429 too many requests.',
				'content'     => array( 'application/json' => array( 'schema' => array( '$ref' => '#/components/schemas/Error' ) ) ),
			),
		);
		if ( array() === $operation['parameters'] ) {
			unset( $operation['parameters'] );
		}
		return $operation;
	}

	/**
	 * Body of DELETE /staff/{user}.
	 *
	 * @return array<string, mixed>
	 */
	private static function remove_staff(): array {
		return JsonSchema::object(
			array(
				'successor' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'User id of the team member who takes over the contacts and future appointments.',
				),
			)
		);
	}

	/**
	 * Body of POST /forms/{id}/submit.
	 *
	 * @return array<string, mixed>
	 */
	private static function form_submit(): array {
		return JsonSchema::object(
			array(
				'fields'   => array(
					'type'        => 'object',
					'description' => 'Values by target of the form element, e.g. { "contact.email": "nina@example.com" } (see GET /forms/{id}).',
				),
				'consents' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'Purposes of the ticked consents.',
				),
				'honeypot' => array(
					'type'        => 'string',
					'description' => 'The hidden field of the form; must stay empty.',
				),
				'token'    => array(
					'type'        => 'string',
					'description' => 'Time token of the form page (GET /forms/{id}/token).',
				),
				'page'     => array(
					'type'        => 'string',
					'description' => 'Address of the page on this site the form was sent from.',
				),
			),
			array( 'token' )
		);
	}

	/**
	 * Answer of POST /forms/{id}/submit (spam gets the same answer).
	 *
	 * @return array<string, mixed>
	 */
	private static function form_submit_answer(): array {
		return JsonSchema::object(
			array(
				'status'       => array(
					'type' => 'string',
					'enum' => array( 'ok' ),
				),
				'after_submit' => array(
					'type'        => 'object',
					'description' => 'What the page shows next: { type: "message", message } or { type: "redirect", url }.',
				),
			)
		);
	}

	/**
	 * Answer of GET /forms/{id}/token.
	 *
	 * @return array<string, mixed>
	 */
	private static function form_token(): array {
		return JsonSchema::object( array( 'token' => array( 'type' => 'string' ) ) );
	}

	/**
	 * Body of POST /booking/book.
	 *
	 * @return array<string, mixed>
	 */
	private static function public_booking(): array {
		$form = self::form_submit()['properties'];
		return JsonSchema::object(
			array(
				'service'   => JsonSchema::id(),
				'staff'     => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'User id; null for anyone free.',
				),
				'starts_at' => array(
					'type'        => 'string',
					'format'      => 'date-time',
					'description' => 'A free start time from GET /booking/slots.',
				),
				'location'  => array(
					'type'        => 'string',
					'maxLength'   => 255,
					'description' => 'The client\'s address, for a service held at the client.',
				),
				'fields'    => array(
					'type'        => 'object',
					'description' => 'Values of the booking form of the service, by target.',
				),
			) + array_intersect_key( $form, array_flip( array( 'consents', 'honeypot', 'token', 'page' ) ) ),
			array( 'service', 'starts_at', 'token' )
		);
	}

	/**
	 * Answer of POST /booking/book (spam gets the same answer).
	 *
	 * @return array<string, mixed>
	 */
	private static function public_booking_result(): array {
		return JsonSchema::object(
			array(
				'status'    => array(
					'type'        => 'string',
					'description' => 'confirmed, or pending while the team reviews it.',
				),
				'service'   => array( 'type' => 'string' ),
				'starts_at' => JsonSchema::time(),
				'ends_at'   => JsonSchema::time(),
			)
		);
	}

	/**
	 * Body with the token of a manage link.
	 *
	 * @return array<string, mixed>
	 */
	private static function manage_token(): array {
		return JsonSchema::object(
			array(
				'token' => array(
					'type'        => 'string',
					'description' => 'The token from the manage link in the mail (in the body, never in an address).',
				),
			)
		);
	}

	/**
	 * Body of POST /booking/manage/reschedule.
	 *
	 * @return array<string, mixed>
	 */
	private static function manage_reschedule(): array {
		$schema                            = self::manage_token();
		$schema['properties']['starts_at'] = array(
			'type'        => 'string',
			'format'      => 'date-time',
			'description' => 'A free start time from POST /booking/manage/slots.',
		);
		$schema['required'][]              = 'starts_at';
		return $schema;
	}

	/**
	 * Body of POST /booking/manage/slots.
	 *
	 * @return array<string, mixed>
	 */
	private static function manage_slots(): array {
		$day                          = array(
			'type'    => 'string',
			'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
		);
		$schema                       = self::manage_token();
		$schema['properties']['from'] = $day + array( 'description' => 'First local day; today when left out.' );
		$schema['properties']['to']   = $day + array( 'description' => 'Last local day; from when left out.' );
		return $schema;
	}

	/**
	 * Answer of POST /booking/manage/slots.
	 *
	 * @return array<string, mixed>
	 */
	private static function manage_slots_answer(): array {
		return JsonSchema::object(
			array(
				'timezone' => array( 'type' => 'string' ),
				'slots'    => JsonSchema::list( JsonSchema::slot() ),
			)
		);
	}

	/**
	 * What a manage link shows (Json::manage_view()): an own appointment without its id.
	 *
	 * @return array<string, mixed>
	 */
	private static function manage_view(): array {
		$schema = JsonSchema::own_appointment();
		unset( $schema['properties']['id'] );
		$schema['required'] = array_values( array_diff( $schema['required'], array( 'id' ) ) );
		return $schema;
	}

	/**
	 * Path parameters from a route pattern: a public id, a number or a slug.
	 *
	 * @param string $pattern Route pattern.
	 * @return array<int, array<string, mixed>>
	 */
	private static function path_parameters( string $pattern ): array {
		preg_match_all( '/\(\?P<(\w+)>([^)]+)\)/', $pattern, $matches, PREG_SET_ORDER );
		return array_map(
			static fn( array $found ) => array(
				'name'     => $found[1],
				'in'       => 'path',
				'required' => true,
				'schema'   => match ( true ) {
					str_contains( $found[2], '\d' )  => array( 'type' => 'integer' ),
					str_contains( $found[2], '{8}' ) => array(
						'type'   => 'string',
						'format' => 'uuid',
					),
					// A slug, such as a role.
					default                          => array(
						'type'    => 'string',
						'pattern' => '^' . $found[2] . '$',
					),
				},
			),
			$matches
		);
	}

	/**
	 * The webhook events of the apps that are on.
	 *
	 * @return array<string, mixed>
	 */
	private static function webhooks(): array {
		$out = array();
		foreach ( array_merge( EventCatalog::available( Plugin::apps() ), array( WebhookService::TEST_EVENT ) ) as $event ) {
			$out[ $event ] = array(
				'post' => array(
					'operationId' => 'webhook' . str_replace( ' ', '', ucwords( (string) preg_replace( '/[^a-z0-9]+/', ' ', $event ) ) ),
					'summary'     => $event,
					'description' => 'Sent to every webhook subscribed to this event. Verify X-Kwazi-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "t.body" with the signing secret>; X-Kwazi-Event and X-Kwazi-Delivery name the event and the delivery.',
					'requestBody' => array(
						'content' => array(
							'application/json' => array(
								'schema' => array(
									'type'       => 'object',
									'required'   => array( 'event', 'id', 'occurred_at', 'data' ),
									'properties' => array(
										'event'       => array(
											'type' => 'string',
											'enum' => array( $event ),
										),
										'id'          => array(
											'type'        => 'string',
											'description' => 'evt_<uuid>: the same id on every retry, to ignore duplicates.',
										),
										'occurred_at' => array(
											'type'   => 'string',
											'format' => 'date-time',
										),
										'data'        => self::webhook_data( $event ),
									),
								),
							),
						),
					),
					'responses'   => array(
						'2XX' => array( 'description' => 'Received. Anything else is retried up to 6 times.' ),
					),
				),
			);
		}//end foreach
		return $out;
	}

	/**
	 * The shape of data per group of events (B80), from the schemas of the REST answers, without
	 * what a webhook never carries (meeting link, internal notes and reasons, spam diagnostics).
	 *
	 * @param string $event Public event name.
	 * @return array<string, mixed>
	 */
	private static function webhook_data( string $event ): array {
		$id     = array(
			'type'       => 'object',
			'properties' => array( 'id' => array( 'type' => 'string' ) ),
		);
		$extra  = array(
			'changed'   => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'On *.updated: the properties that changed.',
			),
			'merged_id' => array(
				'type'        => 'string',
				'description' => 'On *.merged: the id of the record that merged in and is gone.',
			),
			'tags'      => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'On contact.tagged and contact.untagged: exactly the tags that came or went (contact.tags has the full list).',
			),
		);
		$strip  = static function ( array $schema, array $keys ): array {
			foreach ( $keys as $key ) {
				unset( $schema['properties'][ $key ] );
			}
			if ( isset( $schema['required'] ) ) {
				$schema['required'] = array_values( array_diff( $schema['required'], $keys ) );
			}
			return $schema;
		};
		$group  = strtok( $event, '.' );
		$fields = match ( true ) {
			'contact.erased' === $event => array( 'contact' => $id + array( 'description' => 'Only the id: everything else is erased.' ) ),
			'contact' === $group, 'marketing' === $group => array( 'contact' => JsonSchema::contact() ) + $extra,
			'organization' === $group => array( 'organization' => JsonSchema::organization() ) + $extra,
			'note' === $group => array(
				'note'    => JsonSchema::activity(),
				'contact' => $id,
			),
			'submission.deleted' === $event => array(
				'submission' => $id,
				'form'       => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer' ) ),
				),
			),
			'form' === $group => array(
				'submission' => $strip( JsonSchema::submission(), array( 'spam_reason', 'error' ) ),
				'form'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'   => array( 'type' => 'integer' ),
						'name' => array( 'type' => 'string' ),
					),
				),
			),
			'appointment' === $group => array( 'appointment' => $strip( JsonSchema::appointment(), array( 'meeting_url', 'notes', 'cancel_reason' ) ) ),
			default => array(
				'webhook' => array(
					'type'       => 'object',
					'properties' => array(
						'id'   => array( 'type' => 'string' ),
						'name' => array( 'type' => 'string' ),
					),
				),
			),
		};//end match
		return array(
			'type'       => 'object',
			'properties' => $fields,
		);
	}

	/**
	 * The item of a read that answers with a bare list, where its related ability wraps the list in
	 * an object (for example { fields: [...] }).
	 *
	 * @param string $key "METHOD /path".
	 * @return array<string, mixed>|null
	 */
	private static function list_answer( string $key ): ?array {
		return match ( $key ) {
			'GET /fields'                      => JsonSchema::field(),
			'GET /field-groups'                => JsonSchema::group(),
			'GET /contacts/{id}/organizations' => JsonSchema::link( 'organization', JsonSchema::organization() ),
			'GET /organizations/{id}/contacts' => JsonSchema::link( 'contact', JsonSchema::contact() ),
			'GET /staff/{user}/exceptions'     => JsonSchema::schedule_exception(),
			'GET /booking/services'            => JsonSchema::public_service(),
			default                            => null,
		};
	}

	/**
	 * Points the `fields` object of every contact and organization in a schema at the custom fields
	 * of this site.
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return array<string, mixed>
	 */
	private static function with_fields( array $schema ): array {
		$properties = $schema['properties'] ?? null;
		if ( is_array( $properties ) && isset( $properties['fields'] ) ) {
			if ( isset( $properties['first_name'] ) ) {
				$schema['properties']['fields'] = array( '$ref' => '#/components/schemas/ContactFields' );
			} elseif ( isset( $properties['vat_number'] ) ) {
				$schema['properties']['fields'] = array( '$ref' => '#/components/schemas/OrganizationFields' );
			}
		}
		foreach ( $schema as $key => $value ) {
			if ( is_array( $value ) && 'fields' !== $key ) {
				$schema[ $key ] = self::with_fields( $value );
			}
		}
		return $schema;
	}

	/**
	 * The custom fields of an entity on this site, as the `fields` object of a record.
	 *
	 * @param string $entity contact or organization.
	 * @return array<string, mixed>
	 */
	private static function custom_fields( string $entity ): array {
		$properties = array();
		foreach ( Plugin::services()->fields()->for_entity( Actor::system( 'system' ), $entity ) as $field ) {
			// Read back as stored: a number as text ("12.5"), a checkbox as "1" or "0".
			$schema = match ( $field->type ) {
				'number'   => array(
					'type'        => array( 'string', 'number' ),
					'description' => $field->label . ' (read as text, e.g. "12.5"; writing also takes a number)',
				),
				'checkbox' => array(
					'type'        => array( 'string', 'boolean' ),
					'description' => $field->label . ' (read as "1" or "0"; writing also takes true or false)',
				),
				'choices'  => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
						'enum' => $field->options,
					),
				),
				'dropdown' => array(
					'type' => 'string',
					'enum' => $field->options,
				),
				'date'     => array(
					'type'   => 'string',
					'format' => 'date',
				),
				default    => array( 'type' => 'string' ),
			};//end match
			$properties[ $field->field_key ] = $schema + array( 'description' => $field->label );
		}//end foreach
		return array(
			'type'        => 'object',
			'description' => "The custom fields of a $entity on this site (the `fields` object), by key.",
			'properties'  => (object) $properties,
		);
	}

	/**
	 * GET /openapi.json: for everyone on the team (it holds no records, only the shape of the API
	 * and the names of custom fields).
	 */
	public static function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/openapi.json',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => Rest::respond( self::build() ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
	}
}
