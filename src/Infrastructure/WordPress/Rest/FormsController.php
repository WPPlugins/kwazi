<?php
/**
 * /kwazi/v1/forms: forms, embed codes, "Put on page", and the public submit endpoint.
 * Translation only: every rule lives in FormService and SubmissionService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Form\FormService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Infrastructure\WordPress\ClientIp;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form routes.
 */
final class FormsController {

	private const ID = '(?P<id>\d+)';

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id = self::ID;
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/form-style',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'style' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_style' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/forms',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/forms/templates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'templates' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id/duplicate",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id/embed",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'embed' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id/embed-in-page",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'embed_in_page' ),
				// The right to edit that page is checked in FormService.
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				'args'                => array(
					'page_id'        => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'new_page_title' => Rest::text_arg( 190 ),
				),
			)
		);
		// Public: a new time token for a page that came from a cache. Tokens are no secret (every form page shows one).
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id/token",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		// Public on purpose: website visitors. Honeypot, time token, rate limit per hashed IP and
		// server-side validation protect it (SubmissionService); it always acts as the form, never as a user.
		register_rest_route(
			Rest::NAMESPACE,
			"/forms/$id/submit",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /forms, with received submissions of the last 30 days.
	 */
	public function index(): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () {
				$actor  = Rest::actor();
				$counts = Plugin::services()->submissions()->counts( $actor, 30 );
				return Rest::respond(
					array_map(
						static fn( $form ) => Json::form(
							$form,
							$counts[ (int) $form->id ] ?? array(
								'received' => 0,
								'spam'     => 0,
							)
						),
						$this->forms()->all( $actor )
					)
				);
			}
		);
	}

	/**
	 * GET /forms/templates: ready-made forms to start from (POST /forms with template).
	 */
	public function templates(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->forms()->templates( Rest::actor() ) ) );
	}

	/**
	 * POST /forms with name and definition, or name and template.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::form( $this->forms()->create( Rest::actor(), Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * GET /forms/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::form( $this->forms()->get( Rest::actor(), (int) $request['id'] ) ) ) );
	}

	/**
	 * PATCH /forms/{id} with name, status and/or definition.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::form( $this->forms()->update( Rest::actor(), (int) $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * DELETE /forms/{id}: to the trash; submissions stay.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->forms()->delete( Rest::actor(), (int) $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * POST /forms/{id}/duplicate: a draft copy.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::form( $this->forms()->duplicate( Rest::actor(), (int) $request['id'] ) ), 201 ) );
	}

	/**
	 * GET /forms/{id}/embed: shortcode and block markup.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function embed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->forms()->embed( Rest::actor(), (int) $request['id'] ) ) );
	}

	/**
	 * POST /forms/{id}/embed-in-page with page_id, or new_page_title for a new draft page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function embed_in_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$result = $this->forms()->embed_in_page(
					Rest::actor(),
					(int) $request['id'],
					null === $request['page_id'] ? null : (int) $request['page_id'],
					null === $request['new_page_title'] ? null : (string) $request['new_page_title']
				);
				return Rest::respond( $result, $result['created'] ? 201 : 200 );
			}
		);
	}

	/**
	 * POST /forms/{id}/submit (public): fields, consents, honeypot, token and page.
	 * Spam gets the same answer as a real submission.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				// Every attempt counts, also one with errors: those store nothing in the database.
				if ( ! PublicRateLimit::allow( 'form' ) ) {
					RateLimitedException::raise();
				}
				$id          = (int) $request['id'];
				$page        = is_string( $body['page'] ?? null ) ? $body['page'] : (string) $request->get_header( 'referer' );
				$submissions = Plugin::services()->submissions();
				$submissions->submit(
					$id,
					array(
						'fields'   => is_array( $body['fields'] ?? null ) ? $body['fields'] : array(),
						'consents' => is_array( $body['consents'] ?? null ) ? $body['consents'] : array(),
						'honeypot' => is_string( $body['honeypot'] ?? null ) ? $body['honeypot'] : '',
						'token'    => is_string( $body['token'] ?? null ) ? $body['token'] : '',
					),
					array(
						'ip_hash'     => ClientIp::hash(),
						// Only a page of this site, as for a submission without JavaScript.
						'page_url'    => wp_validate_redirect( esc_url_raw( $page ), '' ),
						'now'         => time(),
						'attribution' => \Kwazi\Infrastructure\WordPress\Frontend\Attribution::cookie(),
					)
				);
				$after = $submissions->confirmation( $id );
				if ( 'message' === $after['type'] && '' === $after['message'] ) {
					$after['message'] = __( 'Thank you! We received your message.', 'kwazi' );
				}
				return Rest::respond(
					array(
						'status'       => 'ok',
						'after_submit' => $after,
					)
				);
			}
		);
	}

	/**
	 * GET /forms/{id}/token (public).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function token( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$response = Rest::respond( array( 'token' => Plugin::services()->submissions()->fresh_token( (int) $request['id'], time() ) ) );
				$response->header( 'Cache-Control', 'no-store' );
				return $response;
			}
		);
	}

	/**
	 * Form service.
	 */
	private function forms(): FormService {
		return Plugin::services()->forms();
	}

	/**
	 * GET /settings/form-style: the site style of forms (V8).
	 */
	public function style(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( (object) Plugin::services()->form_style()->get( Rest::actor() ) ) );
	}

	/**
	 * PATCH /settings/form-style: '' or null removes a value.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_style( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( (object) Plugin::services()->form_style()->update( Rest::actor(), Rest::body( $request ) ) ) );
	}
}
