<?php
/**
 * REST routes of the setup guide (Fase 6d), of what may be shared with Kwazi, of Settings →
 * Privacy & data, of the question when the plugin is deactivated (6e) and of Help & support.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Domain\Support\SupportService;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup and telemetry routes.
 */
final class SetupController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/setup',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->setup()->get( Rest::actor() ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->setup()->update( Rest::actor(), Rest::body( $request ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/telemetry',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->telemetry()->get( Rest::actor() ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->telemetry()->update( Rest::actor(), Rest::body( $request ) ) ) ),
					// Consent to share with Kwazi only from a person in Kwazi (never through an integration).
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'telemetry' ),
					'args'                => array(
						'stats'        => array(
							'type'        => 'boolean',
							'description' => 'Share anonymous usage statistics once a week.',
						),
						'profile'      => array(
							'type'        => 'boolean',
							'description' => 'Share the company profile for product news (a confirmation email comes first).',
						),
						'profile_data' => array(
							'type'        => 'object',
							'description' => 'company, website, name, email, sector, team_size.',
						),
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/privacy',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->privacy_settings()->get( Rest::actor() ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->privacy_settings()->update( Rest::actor(), Rest::body( $request ) ) ) ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'privacy' ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/feedback/deactivate',
			array(
				'methods'             => 'POST',
				'callback'            => function ( WP_REST_Request $request ) {
					$body = Rest::body( $request );
					return Rest::handle(
						function () use ( $body ) {
							$unknown = array_diff( array_map( 'strval', array_keys( $body ) ), array( 'reason', 'text' ) );
							if ( array() !== $unknown ) {
								ValidationException::raise( array_fill_keys( $unknown, 'unknown_field' ) );
							}
							return Rest::respond( Plugin::services()->telemetry()->feedback( Rest::actor(), is_string( $body['reason'] ?? null ) ? $body['reason'] : '', $body['text'] ?? '' ) );
						}
					);
				},
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( 'activate_plugins' ), 'feedback' ),
				'args'                => array(
					'reason' => array(
						'type'        => 'string',
						'description' => 'temporary, missing_feature, too_hard, not_working, other_tool or other.',
					),
					'text'   => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/support',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->support()->get( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/support/requests',
			array(
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle(
					function () use ( $request ) {
						// A few messages per person at a time; only what reached Kwazi counts, so typos don't lock anyone out.
						$bucket = 'support|' . get_current_user_id();
						if ( PublicRateLimit::over( $bucket, 5 ) ) {
							RateLimitedException::raise();
						}
						$sent = Plugin::services()->support()->send( Rest::actor(), Rest::body( $request ) );
						PublicRateLimit::count( $bucket );
						return Rest::respond( $sent, 201 );
					}
				),
				// A question to Kwazi only from a person in Kwazi (never through an integration).
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::VIEW_CONTACTS ), 'support' ),
				// The service checks the values, so the app gets its errors per field.
				'args'                => array(
					'type'                => array(
						'type'        => 'string',
						'description' => implode( ', ', SupportService::TYPES ) . '.',
					),
					'subject'             => array(
						'type'        => 'string',
						'description' => 'One line, at most 150 characters.',
					),
					'message'             => array(
						'type'        => 'string',
						'description' => 'At most 5000 characters.',
					),
					'reply_to'            => array(
						'type'        => 'string',
						'description' => 'Where Kwazi replies.',
					),
					'include_environment' => array(
						'type'        => 'boolean',
						'description' => 'Send the technical info of GET /support along.',
					),
				),
			)
		);
	}
}
