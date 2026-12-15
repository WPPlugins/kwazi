<?php
/**
 * Form use cases. Definitions are validated against the field library, so every input
 * on a form lands in a real field.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\DuplicateException;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\InUseException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forms.
 */
final class FormService {

	/**
	 * Wires the service.
	 *
	 * @param FormRepository $forms       Storage.
	 * @param FieldService   $fields      Field library.
	 * @param Permissions    $permissions Permission checks.
	 * @param Events         $events      Event bus.
	 * @param string         $site_host   Host of the site, for redirects after submit.
	 * @param PagePublisher  $pages       Pages and posts, for embed_in_page() and "used on".
	 * @param FormTemplates  $templates   Ready-made forms.
	 * @param FormUsers      $users       Other users of forms (booking).
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly FieldService $fields,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly string $site_host,
		private readonly PagePublisher $pages,
		private readonly FormTemplates $templates,
		private readonly FormUsers $users
	) {
	}

	/**
	 * Every form.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return Form[]
	 */
	public function all( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->with_usage( $actor, $this->forms->all() );
	}

	/**
	 * One form.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $id    Form id.
	 */
	public function get( Actor $actor, int $id ): Form {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->with_usage( $actor, array( $this->existing( $id ) ) )[0];
	}

	/**
	 * Ready-made forms. Fields a template needs are shown with the key they have or will get.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_forms.
	 * @return array<int, array{key: string, name: string, description: string, definition: array<string, mixed>}>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function templates( Actor $actor ): array {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$out = array();
		foreach ( $this->templates->all() as $key => $template ) {
			$out[] = array(
				'key'         => (string) $key,
				'name'        => $template['name'],
				'description' => $template['description'],
				'definition'  => $this->template( (string) $key, false ),
			);
		}
		return $out;
	}

	/**
	 * A published form, for showing it to visitors (no permission needed: it is public).
	 *
	 * @param int $id Form id.
	 */
	public function published( int $id ): ?Form {
		$form = $id > 0 ? $this->forms->by_id( $id ) : null;
		return null !== $form && 'publish' === $form->status ? $form : null;
	}

	/**
	 * Creates a form, as a draft unless another status is given.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_forms.
	 * @param array<string, mixed> $data  name, definition (or template: the key of a template) and optionally status.
	 */
	public function create( Actor $actor, array $data ): Form {
		return $this->insert( $actor, $data, array() );
	}

	/**
	 * Creates a form; an agent may keep the given addresses (a copy) but not add others.
	 *
	 * @param Actor                $actor     Actor; needs kwazi_manage_forms.
	 * @param array<string, mixed> $data      See create().
	 * @param string[]             $addresses Notification addresses that are not new.
	 */
	private function insert( Actor $actor, array $data, array $addresses ): Form {
		$this->require( $actor, Capability::MANAGE_FORMS );
		if ( array_key_exists( 'template', $data ) ) {
			$key                  = is_string( $data['template'] ) ? $data['template'] : '';
			$data['definition'] ??= $this->template( $key, true );
			unset( $data['template'] );
		}
		$form = new Form();
		$this->apply( $form, $data + array( 'status' => 'draft' ), true );
		$this->guard_recipients( $actor, $addresses, $form );
		$form->created_at = gmdate( 'Y-m-d H:i:s' );
		$form->updated_at = $form->created_at;
		$this->forms->insert( $form );
		$this->events->dispatch( 'form_created', array( $form, $actor ) );
		return $form;
	}

	/**
	 * Changes name, status and/or definition.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_forms.
	 * @param int                  $id    Form id.
	 * @param array<string, mixed> $data  name, status, definition.
	 */
	public function update( Actor $actor, int $id, array $data ): Form {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$form   = $this->existing( $id );
		$before = $form->definition['notify']['emails'] ?? array();
		$this->apply( $form, $data, false );
		$this->guard_recipients( $actor, $before, $form );
		$use = $this->users->booking()[ $id ] ?? null;
		if ( null !== $use && 'publish' !== $form->status ) {
			InUseException::raise( array( 'booking' => $use ) );
		}
		if ( null !== $use && ! $form->asks_email() ) {
			// Every booking needs a contact to mail.
			ValidationException::raise( array( 'definition' => 'needs_email' ) );
		}
		$form->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->forms->update( $form );
		$this->events->dispatch( 'form_updated', array( $form, $actor ) );
		return $form;
	}

	/**
	 * A draft copy with " (copy)" after the name.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_forms.
	 * @param int   $id    Form id.
	 */
	public function duplicate( Actor $actor, int $id ): Form {
		$source = $this->get( $actor, $id );
		return $this->insert(
			$actor,
			array(
				'name'       => mb_substr( $source->name, 0, 180 ) . ' (copy)',
				'definition' => $source->definition,
			),
			$source->definition['notify']['emails'] ?? array()
		);
	}

	/**
	 * Moves a form to the trash. Its submissions stay.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_forms.
	 * @param int   $id    Form id.
	 */
	public function delete( Actor $actor, int $id ): void {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$form = $this->existing( $id );
		$use  = $this->users->booking()[ $id ] ?? null;
		if ( null !== $use ) {
			InUseException::raise( array( 'booking' => $use ) );
		}
		$this->forms->delete( $id );
		$this->events->dispatch( 'form_deleted', array( $form, $actor ) );
	}

	/**
	 * Codes to put a form on a page: a shortcode for any editor and a block for the block editor.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $id    Form id.
	 * @return array{shortcode: string, block: string}
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown form.
	 */
	public function embed( Actor $actor, int $id ): array {
		$form = $this->get( $actor, $id );
		return array(
			'shortcode' => '[kwazi_form id="' . $form->id . '"]',
			'block'     => '<!-- wp:kwazi/form {"id":' . $form->id . '} /-->',
		);
	}

	/**
	 * Puts a form on an existing page or post (added at the end, once), or on a new page that is
	 * always a draft. Needs the right to edit that page or to create pages, besides kwazi_manage_forms,
	 * so an AI agent or integration can never change a page its user could not.
	 *
	 * @param Actor       $actor          Actor; needs kwazi_manage_forms and edit rights on the page.
	 * @param int         $id             Form id.
	 * @param int|null    $page_id        Existing page or post.
	 * @param string|null $new_page_title Title of a new page, when no page_id is given.
	 * @return array{page_id: int, status: string, edit_url: string, created: bool}
	 *
	 * @throws ForbiddenException  Missing capability or no right to edit or create the page.
	 * @throws NotFoundException   Unknown form, or not an existing page or post.
	 * @throws ValidationException No page and no title.
	 */
	public function embed_in_page( Actor $actor, int $id, ?int $page_id, ?string $new_page_title ): array {
		$this->require( $actor, Capability::MANAGE_FORMS );
		$result = ( new PageEmbedder( $this->pages ) )->put( $actor, $this->embed( $actor, $id )['block'], $page_id, $new_page_title );
		$this->events->dispatch( 'form_embedded', array( $id, $result['page_id'], $actor ) );
		return $result;
	}

	/**
	 * Targets a field element can use: standard fields plus active custom fields.
	 *
	 * @return array<string, string> Target => field type.
	 */
	public function targets(): array {
		$targets = array_fill_keys( FormDefinition::STANDARD_TARGETS, 'standard' );
		foreach ( array( 'contact', 'organization', 'submission' ) as $entity ) {
			foreach ( $this->fields->fields( $entity ) as $field ) {
				$targets[ $entity . '.fields.' . $field->field_key ] = $field->type;
			}
		}
		return $targets;
	}

	/**
	 * Adds the pages that show each form (with the booking widget for a form booking uses) and what
	 * booking does with it. A page anyone may read is listed for every reader; any
	 * other (draft, scheduled, private, or a published but not public type such as a synced pattern)
	 * only for whoever may edit it, so its title does not leak.
	 *
	 * @param Actor  $actor Reader.
	 * @param Form[] $forms Forms.
	 * @return Form[]
	 */
	private function with_usage( Actor $actor, array $forms ): array {
		$usages  = $this->pages->usages();
		$booking = $this->users->booking();
		foreach ( $forms as $form ) {
			$form->booking = $booking[ (int) $form->id ] ?? null;
			$pages         = $usages[ (int) $form->id ] ?? array();
			if ( null !== $form->booking ) {
				// ponytail: every page with the booking widget, also one fixed to a service with another form; filter per widget if it confuses.
				$pages = array_merge( $pages, $this->pages->booking_pages() );
			}
			$form->used_on = ( new PageEmbedder( $this->pages ) )->visible( $actor, $pages );
		}
		return $forms;
	}

	/**
	 * The definition of a template, with the real keys of the fields it needs.
	 *
	 * @param string $key    Template key.
	 * @param bool   $create Create missing fields (when making a form), or only predict their key (listing).
	 * @return array<string, mixed>
	 *
	 * @throws ValidationException Unknown template.
	 */
	private function template( string $key, bool $create ): array {
		$templates = $this->templates->all();
		if ( ! isset( $templates[ $key ] ) ) {
			ValidationException::raise( array( 'template' => 'invalid_option' ) );
		}
		$keys = array();
		foreach ( $templates[ $key ]['fields'] as $ref => $spec ) {
			$keys[ '{' . $ref . '}' ] = $this->template_field( (string) $ref, $spec, $create );
		}
		$definition = $templates[ $key ]['definition'];
		foreach ( $definition['elements'] as $index => $element ) {
			if ( isset( $element['target'] ) ) {
				$definition['elements'][ $index ]['target'] = strtr( $element['target'], $keys );
			}
		}
		return $definition;
	}

	/**
	 * The key of a field a template needs: the one a template made before (recognised by its source,
	 * since the team may rename it), else the team's own field with that key or label and type, else a new one.
	 *
	 * @param string                                             $ref    Reference in the template.
	 * @param array{entity: string, label: string, type: string} $spec   Field.
	 * @param bool                                               $create Create it when missing.
	 *
	 * @throws DuplicateException No free label up to "Label 20".
	 */
	private function template_field( string $ref, array $spec, bool $create ): string {
		// Stored as a slug by FieldService, so compared as one.
		$source = Input::slug( 'template-' . $ref );
		$key    = Input::slug( $spec['label'], '_' );
		$own    = null;
		foreach ( $this->fields->fields( $spec['entity'] ) as $field ) {
			if ( $source === $field->source ) {
				return $field->field_key;
			}
			if ( ( $key === $field->field_key || FieldService::same_label( $spec['label'], $field->label ) ) && $spec['type'] === $field->type ) {
				$own = $field->field_key;
			}
		}
		if ( null !== $own || ! $create ) {
			return $own ?? $key;
		}
		// Label and type are fixed in the code and the user chooses nothing, so kwazi_manage_crm is not needed.
		// An own field of another type may hold the label (B27): the template field then gets "Label 2".
		for ( $n = 1; ; $n++ ) {
			try {
				return $this->fields->create_field( Actor::system( 'form', 'template' ), $spec['entity'], 1 === $n ? $spec['label'] : $spec['label'] . ' ' . $n, $spec['type'], array( 'source' => $source ) )->field_key;
			} catch ( DuplicateException $e ) {
				if ( $n >= 20 ) {
					throw $e;
				}
			}
		}
	}

	/**
	 * An AI agent can be steered by text in what it reads (a submission, a note): it never adds an
	 * address that submissions are mailed to. Removing one is fine; people add them in the app or over REST.
	 *
	 * @param Actor    $actor  Actor.
	 * @param string[] $before Addresses before the change.
	 * @param Form     $form   Changed form.
	 *
	 * @throws ForbiddenException An agent adds an address.
	 */
	private function guard_recipients( Actor $actor, array $before, Form $form ): void {
		if ( 'ability' === $actor->channel && array_diff( $form->definition['notify']['emails'] ?? array(), $before ) ) {
			ForbiddenException::raise( 'notify_emails' );
		}
	}

	/**
	 * Validates and writes name, status and definition onto a form.
	 *
	 * @param Form                 $form     Form.
	 * @param array<string, mixed> $data     Input.
	 * @param bool                 $creating Whether name and definition are required.
	 */
	private function apply( Form $form, array $data, bool $creating ): void {
		$errors = array();
		foreach ( array_diff( array_keys( $data ), array( 'name', 'status', 'definition' ) ) as $key ) {
			$errors[ (string) $key ] = 'unknown_field';
		}
		if ( $creating || array_key_exists( 'name', $data ) ) {
			try {
				$form->name = Input::line( $data['name'] ?? '', 190 );
				if ( '' === $form->name ) {
					$errors['name'] = 'required';
				}
			} catch ( \InvalidArgumentException $e ) {
				$errors['name'] = $e->getMessage();
			}
		}
		if ( array_key_exists( 'status', $data ) ) {
			if ( in_array( $data['status'], Form::STATUSES, true ) ) {
				$form->status = $data['status'];
			} else {
				$errors['status'] = 'invalid_option';
			}
		}
		if ( $creating || array_key_exists( 'definition', $data ) ) {
			try {
				$form->definition = FormDefinition::normalize( is_array( $data['definition'] ?? null ) ? $data['definition'] : array(), $this->targets(), $this->site_host );
				$owner            = $form->definition['new_contacts']['owner_user_id'];
				if ( null !== $owner && ! $this->permissions->is_staff( $owner ) ) {
					$errors['new_contacts.owner_user_id'] = 'invalid_owner';
				}
			} catch ( ValidationException $e ) {
				$errors += $e->details;
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
	}

	/**
	 * A form that exists.
	 *
	 * @param int $id Form id.
	 */
	private function existing( int $id ): Form {
		return $this->forms->by_id( $id ) ?? NotFoundException::raise( 'form' );
	}

	/**
	 * Requires a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}
}
