<?php
/**
 * The site style of forms and the booking widget (V8). Everyone on the team reads it (the builder
 * shows what a form inherits), managers change it.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site style use cases.
 */
final class FormStyleService {

	/**
	 * Wires the service.
	 *
	 * @param FormStyleStore $store       Storage.
	 * @param Permissions    $permissions Permission checks.
	 * @param Events         $events      Event bus.
	 */
	public function __construct(
		private readonly FormStyleStore $store,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The site style.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array<string, int|string>
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->site();
	}

	/**
	 * Changes what is sent; '' or null removes a value (back to the theme).
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  Style properties.
	 * @return array<string, int|string>
	 *
	 * @throws ValidationException Errors by key.
	 */
	public function update( Actor $actor, array $data ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		$changes = FormStyle::clean( $data );
		$before  = $this->site();
		$style   = array_diff_key( $before, array_filter( $data, static fn( $value ) => null === $value || '' === $value ) );
		$style   = FormStyle::merge( $style, $changes );
		// Nothing changed: no save and no audit entry.
		ksort( $before );
		$sorted = $style;
		ksort( $sorted );
		if ( $sorted !== $before ) {
			$this->store->save( $style );
			$this->events->dispatch( 'form_style_updated', array( $style, $actor ) );
		}
		return $style;
	}

	/**
	 * The site style for the website (no reader: it is public styling).
	 *
	 * @return array<string, int|string>
	 */
	public function site(): array {
		try {
			$stored = $this->store->get();
			return FormStyle::clean( is_array( $stored ) ? $stored : array() );
		} catch ( ValidationException $e ) {
			// A damaged option never breaks the website: fall back to the theme.
			return array();
		}
	}

	/**
	 * Requires a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}
}
