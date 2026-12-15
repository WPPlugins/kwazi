<?php
/**
 * Webhook abilities (Fase 4b, B11). Creating or changing a webhook, or making a new secret, is
 * hidden from MCP by default: a webhook to a foreign address would let an agent send every new
 * contact away. Reading, testing and resending stay available.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Integrations\AiStatus;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\Rest\ApiAccessController;
use Kwazi\Infrastructure\WordPress\Rest\ApiKeysController;
use Kwazi\Infrastructure\WordPress\Rest\WebhooksController;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class IntegrationAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id     = array( 'id' => S::id() );
		$fields = array(
			'name'   => S::string( 190 ),
			'url'    => array(
				'type'        => 'string',
				'maxLength'   => 500,
				'description' => 'https address on port 443 of a public host.',
			),
			'events' => S::list( S::event() ),
			'active' => array( 'type' => 'boolean' ),
		);
		$manage = Capability::MANAGE_INTEGRATIONS;

		$access = S::object(
			array(
				'roles'     => S::list( S::string() ),
				'available' => S::list(
					S::object(
						array(
							'role' => S::string(),
							'name' => S::string(),
						)
					)
				),
			)
		);

		return array(
			'kwazi/get-api-access'            => array(
				'label'       => __( 'Get who may make API keys', 'kwazi' ),
				'description' => __( 'Returns the roles that may make and use a Kwazi API key (a key skips two-factor login), and the roles to choose from. A key only opens Kwazi.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => $access,
				'run'         => static fn( array $in, Actor $actor ) => ApiAccessController::shape( Plugin::services()->api_access()->get( $actor ) ),
			),
			'kwazi/get-ai-status'             => array(
				'label'       => __( 'Get the status for AI assistants', 'kwazi' ),
				'description' => __( 'Whether the Abilities API and the MCP Adapter are there (with the address of Kwazi’s MCP server), which roles may connect with a Kwazi API key, whether the reader may make one, and every Kwazi ability with whether an assistant may use it (mcp) and whether it only reads.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::object(
					array(
						'abilities_api' => array( 'type' => 'boolean' ),
						'adapter'       => S::object(
							array(
								'installed'  => array( 'type' => 'boolean' ),
								'active'     => array( 'type' => 'boolean' ),
								'version'    => array( 'type' => array( 'string', 'null' ) ),
								'server_url' => S::string(),
								'get_url'    => S::string(),
							)
						),
						'connect_roles' => S::list(
							S::object(
								array(
									'role' => S::string(),
									'name' => S::string(),
								)
							)
						),
						'abilities'     => S::list(
							S::object(
								array(
									'name'     => S::string(),
									'label'    => S::string(),
									'mcp'      => array( 'type' => 'boolean' ),
									'readonly' => array( 'type' => 'boolean' ),
								)
							)
						),
						// Administration that is no action of an assistant at all (kwazi/explain-admin-task).
						'in_person'     => S::list( S::string() ),
						'connect'       => S::object(
							array(
								'site'    => S::string(),
								'allowed' => array( 'type' => 'boolean' ),
							)
						),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => AiStatus::get( $actor ),
			),
			'kwazi/list-api-keys'             => array(
				'label'       => __( 'List my API keys', 'kwazi' ),
				'description' => __( 'Lists your Kwazi API keys (mine) and, for who manages integrations, every key on the site (all) with its owner: name, last 4 characters, when made and last used. Keys themselves are never returned; a person makes one in Kwazi itself.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::object(
					array(
						'mine' => S::list( S::api_key() ),
						'all'  => array(
							'type'  => array( 'array', 'null' ),
							'items' => S::api_key(),
						),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => ApiKeysController::listing( Plugin::services()->api_keys()->list( $actor ) ),
			),
			'kwazi/revoke-api-key'            => array(
				'label'       => __( 'Revoke an API key', 'kwazi' ),
				'description' => __( 'Revokes a Kwazi API key: your own, or any key for who manages integrations. The app that uses it can no longer reach Kwazi.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'id'      => S::id(),
						'revoked' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					Plugin::services()->api_keys()->revoke( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'revoked' => true,
					);
				},
			),
			'kwazi/list-webhook-events'       => array(
				'label'       => __( 'List webhook events', 'kwazi' ),
				'description' => __( 'Lists the public events a webhook can subscribe to on this site, such as contact.created or appointment.booked. Events of apps that are switched off are not listed.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::string() ),
				'run'         => static fn( array $in, Actor $actor ) => self::webhooks()->events( $actor ),
			),
			'kwazi/list-webhooks'             => array(
				'label'       => __( 'List webhooks', 'kwazi' ),
				'description' => __( 'Lists every webhook with its address, events, whether it is on, and why it paused (20 failures in a row, or an unreadable secret). Secrets are never returned.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::webhook() ),
				'run'         => static fn( array $in, Actor $actor ) => array_map( array( Json::class, 'webhook' ), self::webhooks()->all( $actor ) ),
			),
			'kwazi/get-webhook'               => array(
				'label'       => __( 'Get a webhook', 'kwazi' ),
				'description' => __( 'Returns one webhook: address, events, on or off, pause reason and the last 4 characters of its secret.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::webhook(),
				'run'         => static fn( array $in, Actor $actor ) => Json::webhook( self::webhooks()->get( $actor, $in['id'] ) ),
			),
			'kwazi/create-webhook'            => array(
				'label'       => __( 'Create a webhook', 'kwazi' ),
				'description' => __( 'Subscribes an https address to public events. Returns the signing secret once. Hidden from MCP by default: only run it when the site owner asks for this exact address.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'mcp'         => false,
				'input'       => S::input( $fields, array( 'name', 'url', 'events' ) ),
				'output'      => S::webhook_with_secret(),
				'run'         => static fn( array $in, Actor $actor ) => WebhooksController::with_secret( self::webhooks()->create( $actor, $in ) ),
			),
			'kwazi/update-webhook'            => array(
				'label'       => __( 'Update a webhook', 'kwazi' ),
				'description' => __( 'Changes the name, address, events or on/off of a webhook. Switching a webhook paused for failures on again resumes it. Hidden from MCP by default.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'mcp'         => false,
				'input'       => S::input( $id + $fields, array( 'id' ) ),
				'output'      => S::webhook(),
				'run'         => static fn( array $in, Actor $actor ) => Json::webhook( self::webhooks()->update( $actor, $in['id'], array_diff_key( $in, $id ) ) ),
			),
			'kwazi/regenerate-webhook-secret' => array(
				'label'       => __( 'Make a new webhook secret', 'kwazi' ),
				'description' => __( 'Replaces the signing secret of a webhook; the old one stops working at once. Returns the new secret once. Hidden from MCP by default.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'mcp'         => false,
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::webhook_with_secret(),
				'run'         => static fn( array $in, Actor $actor ) => WebhooksController::with_secret( self::webhooks()->regenerate( $actor, $in['id'] ) ),
			),
			'kwazi/delete-webhook'            => array(
				'label'       => __( 'Delete a webhook', 'kwazi' ),
				'description' => __( 'Deletes a webhook and its delivery log. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'delete',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'id'      => S::id(),
						'deleted' => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					self::webhooks()->delete( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/test-webhook'              => array(
				'label'       => __( 'Send a test event to a webhook', 'kwazi' ),
				'description' => __( 'Sends a signed webhook.test event right away and returns the delivery with the HTTP status of the receiver.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::webhook_delivery(),
				'run'         => static fn( array $in, Actor $actor ) => Json::webhook_delivery( self::webhooks()->test( $actor, $in['id'] ) ),
			),
			'kwazi/find-webhook-deliveries'   => array(
				'label'       => __( 'Find webhook deliveries', 'kwazi' ),
				'description' => __( 'Lists the deliveries of a webhook (kept 30 days), newest first, optionally by status: queued, retrying, delivered or failed. Returns at most `limit` items and a `next_cursor`.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input(
					$id + array(
						'status' => array(
							'type' => 'string',
							'enum' => WebhookDelivery::STATUSES,
						),
						'limit'  => S::limit(),
						'cursor' => S::string( 64 ),
					),
					array( 'id' )
				),
				'output'      => S::page( S::webhook_delivery() ),
				'run'         => static fn( array $in, Actor $actor ) => Json::page( self::webhooks()->deliveries( $actor, $in['id'], array_diff_key( $in, $id ) ), array( Json::class, 'webhook_delivery' ) ),
			),
			'kwazi/get-webhook-delivery'      => array(
				'label'       => __( 'Get a webhook delivery', 'kwazi' ),
				'description' => __( 'Returns one delivery: the body as sent, its status, attempts, last HTTP status and error, and when it is tried again.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::webhook_delivery(),
				'run'         => static fn( array $in, Actor $actor ) => Json::webhook_delivery( self::webhooks()->delivery( $actor, $in['id'] ) ),
			),
			'kwazi/resend-webhook-delivery'   => array(
				'label'       => __( 'Resend a webhook delivery', 'kwazi' ),
				'description' => __( 'Tries a delivery again right away, with a fresh signature, and returns the result.', 'kwazi' ),
				'capability'  => $manage,
				'kind'        => 'write',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => S::webhook_delivery(),
				'run'         => static fn( array $in, Actor $actor ) => Json::webhook_delivery( self::webhooks()->resend( $actor, $in['id'] ) ),
			),
		);
	}

	/**
	 * The service.
	 */
	private static function webhooks(): WebhookService {
		return Plugin::services()->webhooks();
	}
}
