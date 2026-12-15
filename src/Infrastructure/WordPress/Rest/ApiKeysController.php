<?php
/**
 * REST routes for Kwazi API keys (wp.org review 4.7, docs/specs/kwazi-api-sleutels.md). Making a key
 * is done by a person in Kwazi itself; listing and revoking may also happen through the API.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Integration\ApiKey;
use Kwazi\Domain\Integration\ApiKeyService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key routes.
 */
final class ApiKeysController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/api-keys',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( self::listing( self::keys()->list( Rest::actor() ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( self::made( self::keys()->create( Rest::actor(), Rest::body( $request )['name'] ?? null ) ), 201 ) ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_INTEGRATIONS ), 'api_key' ),
					'args'                => array(
						'name' => array(
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 60,
						),
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/api-keys/' . Rest::ID,
			array(
				'methods'             => 'DELETE',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle(
					function () use ( $request ) {
						self::keys()->revoke( Rest::actor(), (string) $request['id'] );
						return Rest::respond(
							array(
								'id'      => (string) $request['id'],
								'revoked' => true,
							)
						);
					}
				),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
	}

	/**
	 * The list: your keys, and every key for whoever manages integrations.
	 *
	 * @param array{mine: ApiKey[], all: ApiKey[]|null} $list Keys.
	 * @return array<string, mixed>
	 */
	public static function listing( array $list ): array {
		return array(
			'mine' => array_map( array( self::class, 'one' ), $list['mine'] ),
			'all'  => null === $list['all'] ? null : array_map( array( self::class, 'one' ), $list['all'] ),
		);
	}

	/**
	 * A new key with the full key, shown once.
	 *
	 * @param array{key: ApiKey, token: string} $made Key and token.
	 * @return array<string, mixed>
	 */
	public static function made( array $made ): array {
		return array(
			'api_key' => self::one( $made['key'] ),
			'key'     => $made['token'],
		);
	}

	/**
	 * One key as JSON.
	 *
	 * @param ApiKey $key Key.
	 * @return array<string, mixed>
	 */
	public static function one( ApiKey $key ): array {
		return Json::api_key( $key, self::keys()->owner_name( $key ) );
	}

	/**
	 * The service.
	 */
	private static function keys(): ApiKeyService {
		return Plugin::services()->api_keys();
	}
}
