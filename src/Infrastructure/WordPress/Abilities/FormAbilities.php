<?php
/**
 * Form and submission abilities. There is no ability to submit a form: an agent creates
 * contacts with kwazi/create-contact.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Form\FormService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Submission\SubmissionService;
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
final class FormAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$form_id    = array( 'id' => array( 'type' => 'integer' ) );
		$submission = array( 'id' => S::id() );
		$definition = S::form()['properties']['definition'];
		$status     = array(
			'type' => 'string',
			'enum' => Form::STATUSES,
		);
		$filters    = array(
			'form'   => array( 'type' => 'integer' ),
			'status' => array(
				'type' => 'string',
				'enum' => Submission::STATUSES,
			),
		);
		$deleted    = static fn( $id ) => S::object(
			array(
				'id'      => $id,
				'deleted' => array( 'type' => 'boolean' ),
			)
		);

		return array(
			'kwazi/list-forms'               => array(
				'label'       => __( 'List forms', 'kwazi' ),
				'description' => __( 'Lists every form with its status (publish or draft), its definition, the pages that show it and the number of submissions received and blocked as spam in the last 30 days.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::form() ),
				'run'         => static function ( array $in, Actor $actor ) {
					$counts = self::submissions()->counts( $actor, 30 );
					return array_map(
						static fn( Form $form ) => Json::form(
							$form,
							$counts[ (int) $form->id ] ?? array(
								'received' => 0,
								'spam'     => 0,
							)
						),
						self::forms()->all( $actor )
					);
				},
			),
			'kwazi/get-form-style'           => array(
				'label'       => __( 'Get the style of forms', 'kwazi' ),
				'description' => __( 'Returns the site style of forms and the booking widget: font, sizes, weights, colours (hex), radius and the submit button (icon, width). A property that is missing follows the theme. A form can override any property in its definition (style).', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::form_style(),
				'run'         => static fn( array $in, Actor $actor ) => (object) Plugin::services()->form_style()->get( $actor ),
			),
			'kwazi/update-form-style'        => array(
				'label'       => __( 'Change the style of forms', 'kwazi' ),
				'description' => __( 'Changes the site style of forms and the booking widget; only the properties sent change, "" or null puts one back to the theme. Colours are hex (#rrggbb), sizes whole pixels. Mind the contrast between text and background.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'write',
				'input'       => S::form_style( true ),
				'output'      => S::form_style(),
				'run'         => static fn( array $in, Actor $actor ) => (object) Plugin::services()->form_style()->update( $actor, $in ),
			),
			'kwazi/list-form-templates'      => array(
				'label'       => __( 'List form templates', 'kwazi' ),
				'description' => __( 'Lists ready-made forms (contact, quote request, callback request, newsletter) with their definition. Create one with kwazi/create-form and the template key.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => S::list( S::form_template() ),
				'run'         => static fn( array $in, Actor $actor ) => self::forms()->templates( $actor ),
			),
			'kwazi/get-form'                 => array(
				'label'       => __( 'Get a form', 'kwazi' ),
				'description' => __( 'Returns one form with its full definition: elements (fields linked to contact, organization or submission fields, headings, paragraphs, consents), the button text, what happens after sending and who is notified.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $form_id, array( 'id' ) ),
				'output'      => S::form(),
				'run'         => static fn( array $in, Actor $actor ) => Json::form( self::forms()->get( $actor, (int) $in['id'] ) ),
			),
			'kwazi/create-form'              => array(
				'label'       => __( 'Create a form', 'kwazi' ),
				'description' => __( 'Creates a form, as a draft unless status is publish. Give a definition, or a template key from kwazi/list-form-templates (fields the template needs are created). Each field element needs a target from the field library (e.g. contact.first_name, contact.email, submission.fields.message; see kwazi/list-fields). A consent element with marketing: true asks the visitor to confirm by email before they are subscribed. Put it on a page with kwazi/embed-in-page. Leave notify.emails empty: the user adds notification addresses in the app.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'name'       => S::string( 190 ),
						'status'     => $status,
						'definition' => $definition,
						'template'   => S::string( 50 ),
					),
					array( 'name' )
				),
				'output'      => S::form(),
				'run'         => static fn( array $in, Actor $actor ) => Json::form( self::forms()->create( $actor, $in ) ),
			),
			'kwazi/update-form'              => array(
				'label'       => __( 'Update a form', 'kwazi' ),
				'description' => __( 'Changes the name, the status (publish or draft) and/or the definition of a form. A definition replaces the whole previous one: send every element again. Notification addresses (notify.emails) can be kept or removed here, not added: the user adds those in the app.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input(
					$form_id + array(
						'name'       => S::string( 190 ),
						'status'     => $status,
						'definition' => $definition,
					),
					array( 'id' )
				),
				'output'      => S::form(),
				'run'         => static fn( array $in, Actor $actor ) => Json::form( self::forms()->update( $actor, (int) $in['id'], array_diff_key( $in, array( 'id' => true ) ) ) ),
			),
			'kwazi/duplicate-form'           => array(
				'label'       => __( 'Duplicate a form', 'kwazi' ),
				'description' => __( 'Makes a draft copy of a form, with " (copy)" after the name.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'write',
				'input'       => S::input( $form_id, array( 'id' ) ),
				'output'      => S::form(),
				'run'         => static fn( array $in, Actor $actor ) => Json::form( self::forms()->duplicate( $actor, (int) $in['id'] ) ),
			),
			'kwazi/delete-form'              => array(
				'label'       => __( 'Delete a form', 'kwazi' ),
				'description' => __( 'Moves a form to the trash; its submissions stay. Pages that show it will no longer show a form. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'delete',
				'input'       => S::input( $form_id, array( 'id' ) ),
				'output'      => $deleted( array( 'type' => 'integer' ) ),
				'run'         => static function ( array $in, Actor $actor ) {
					self::forms()->delete( $actor, (int) $in['id'] );
					return array(
						'id'      => (int) $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/get-embed'                => array(
				'label'       => __( 'Get the embed codes of a form', 'kwazi' ),
				'description' => __( 'Returns a shortcode (works in any editor) and block markup (block editor) to show a form on a page.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $form_id, array( 'id' ) ),
				'output'      => S::object(
					array(
						'shortcode' => S::string(),
						'block'     => S::string(),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => self::forms()->embed( $actor, (int) $in['id'] ),
			),
			'kwazi/embed-in-page'            => array(
				'label'       => __( 'Put a form on a page', 'kwazi' ),
				'description' => __( 'Adds the form at the end of an existing page or post (page_id), or creates a new page with it (new_page_title). A new page is always a draft: tell the user to review and publish it (edit_url). Only works for pages the user may edit.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'write',
				// Not idempotent: every call with new_page_title makes another page.
				'idempotent'  => false,
				'input'       => S::input(
					$form_id + array(
						'page_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'new_page_title' => S::string( 190 ),
					),
					array( 'id' )
				),
				'output'      => S::object(
					array(
						'page_id'  => array( 'type' => 'integer' ),
						'status'   => S::string(),
						'edit_url' => S::string(),
						'created'  => array( 'type' => 'boolean' ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => self::forms()->embed_in_page( $actor, (int) $in['id'], isset( $in['page_id'] ) ? (int) $in['page_id'] : null, $in['new_page_title'] ?? null ),
			),
			'kwazi/find-submissions'         => array(
				'label'       => __( 'Find form submissions', 'kwazi' ),
				'description' => __( 'Lists form submissions, newest first, filtered by form and status (received or spam). Only submissions of contacts the user may see are returned. Returns at most `limit` items and a `next_cursor`.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					$filters + array(
						'contact'       => S::id(),
						'created_since' => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'Only submissions received at or after this moment (ISO 8601). Submissions do not change after they are sent, so poll on this.',
						),
						'limit'         => S::limit(),
						'cursor'        => S::string( 64 ),
					)
				),
				'output'      => S::page( S::submission() ),
				'run'         => static fn( array $in, Actor $actor ) => Json::page( self::submissions()->find( $actor, self::filters( $in ) + array( 'limit' => (int) ( $in['limit'] ?? 25 ) ) ), array( Json::class, 'submission' ) ),
			),
			'kwazi/get-submission'           => array(
				'label'       => __( 'Get a form submission', 'kwazi' ),
				'description' => __( 'Returns one form submission: the values as sent, the linked contact and organization, the page it came from and, for spam, why it was blocked.', 'kwazi' ),
				'capability'  => Capability::VIEW_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $submission, array( 'id' ) ),
				'output'      => S::submission(),
				'run'         => static fn( array $in, Actor $actor ) => Json::submission( self::submissions()->get( $actor, $in['id'] ) ),
			),
			'kwazi/mark-submission-not-spam' => array(
				'label'       => __( 'Mark a submission as not spam', 'kwazi' ),
				'description' => __( 'Takes a submission out of spam and processes it as if it came in normally: the contact is created or filled in.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => S::input( $submission, array( 'id' ) ),
				'output'      => S::submission(),
				'run'         => static fn( array $in, Actor $actor ) => Json::submission( self::submissions()->not_spam( $actor, $in['id'] ) ),
			),
			'kwazi/delete-submission'        => array(
				'label'       => __( 'Delete a form submission', 'kwazi' ),
				'description' => __( 'Permanently deletes a form submission. The contact it created stays. Only use this when the user explicitly asks to delete.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'delete',
				'input'       => S::input( $submission, array( 'id' ) ),
				'output'      => $deleted( S::id() ),
				'run'         => static function ( array $in, Actor $actor ) {
					self::submissions()->delete( $actor, $in['id'] );
					return array(
						'id'      => $in['id'],
						'deleted' => true,
					);
				},
			),
			'kwazi/export-submissions'       => array(
				'label'       => __( 'Export form submissions', 'kwazi' ),
				'description' => __( 'Exports the form submissions the user may see as CSV, one column per submitted value, filtered by form and status.', 'kwazi' ),
				'capability'  => Capability::MANAGE_FORMS,
				'kind'        => 'read',
				'input'       => S::input(
					$filters + array(
						'separator' => array(
							'type' => 'string',
							'enum' => array( ',', ';' ),
						),
					)
				),
				'output'      => S::object(
					array(
						'csv'   => S::string(),
						'count' => array( 'type' => 'integer' ),
					)
				),
				'run'         => static fn( array $in, Actor $actor ) => self::submissions()->csv( $actor, self::filters( $in ), (string) ( $in['separator'] ?? ',' ) ),
			),
		);
	}

	/**
	 * Service filters from ability input.
	 *
	 * @param array<string, mixed> $in Input.
	 * @return array<string, mixed>
	 */
	private static function filters( array $in ): array {
		return array_filter(
			array(
				'form_id'       => isset( $in['form'] ) ? (int) $in['form'] : null,
				'status'        => $in['status'] ?? null,
				'contact'       => $in['contact'] ?? null,
				'created_since' => Rest::utc( $in['created_since'] ?? null ),
				'cursor'        => $in['cursor'] ?? null,
			),
			static fn( $value ) => null !== $value
		);
	}

	/**
	 * Form service.
	 */
	private static function forms(): FormService {
		return Plugin::services()->forms();
	}

	/**
	 * Submission service.
	 */
	private static function submissions(): SubmissionService {
		return Plugin::services()->submissions();
	}
}
