<?php
/**
 * The setup guide (Fase 6d): it opens until it is done or skipped. The steps themselves use the
 * services of hours, services and pages; this only keeps where the guide is.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Setup;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup guide use cases.
 */
final class SetupService {

	/**
	 * Wires the service.
	 *
	 * @param SetupStore  $store       State.
	 * @param Permissions $permissions Permission checks.
	 */
	public function __construct(
		private readonly SetupStore $store,
		private readonly Permissions $permissions
	) {
	}

	/**
	 * Whether the guide is done or skipped.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array{done: bool, dismissed: bool}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		return $this->store->state();
	}

	/**
	 * Marks the guide done and/or skipped. Done also counts as skipped: it does not open again.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  done, dismissed (booleans).
	 * @return array{done: bool, dismissed: bool}
	 *
	 * @throws ValidationException Not a boolean, or an unknown key.
	 */
	public function update( Actor $actor, array $data ): array {
		$this->require( $actor );
		$state  = $this->store->state();
		$errors = array();
		foreach ( $data as $key => $value ) {
			if ( ! array_key_exists( (string) $key, $state ) ) {
				$errors[ (string) $key ] = 'unknown_field';
			} elseif ( ! is_bool( $value ) ) {
				$errors[ (string) $key ] = 'invalid';
			} else {
				$state[ (string) $key ] = $value;
			}
		}
		// Done is always dismissed: asking for less is refused, not ignored (reopen with done false too).
		if ( ! $errors && false === ( $data['dismissed'] ?? null ) && $state['done'] ) {
			$errors['dismissed'] = 'invalid';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		$state['dismissed'] = $state['dismissed'] || $state['done'];
		$this->store->save( $state );
		return $state;
	}

	/**
	 * Requires kwazi_manage_crm.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
	}
}
