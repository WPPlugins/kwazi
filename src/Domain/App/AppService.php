<?php
/**
 * Apps (Fase 6b): which apps are on. An app that is off has no routes, abilities, public side or
 * reminders; its data stays, and turning it on again brings everything back.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\App;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * App use cases.
 */
final class AppService {

	/**
	 * Wires the service.
	 *
	 * @param AppRegistry $registry    Registered apps.
	 * @param AppStore    $store       Which apps are off.
	 * @param Permissions $permissions Permission checks.
	 * @param Events      $events      Event bus.
	 */
	public function __construct(
		private readonly AppRegistry $registry,
		private readonly AppStore $store,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Every app and whether it is on.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return list<array{id: string, name: string, description: string, always_on: bool, enabled: bool}>
	 */
	public function list( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$off = $this->store->disabled();
		$out = array();
		foreach ( $this->registry->all() as $app ) {
			$out[] = array(
				'id'          => $app->id,
				'name'        => $app->name,
				'description' => $app->description,
				'always_on'   => $app->always_on,
				'enabled'     => $app->always_on || ! in_array( $app->id, $off, true ),
			);
		}
		return $out;
	}

	/**
	 * Turns an app on or off.
	 *
	 * @param Actor  $actor   Actor; needs kwazi_manage_crm.
	 * @param string $id      App id.
	 * @param bool   $enabled On or off.
	 * @return list<array<string, mixed>> As list().
	 *
	 * @throws NotFoundException   Unknown app.
	 * @throws ValidationException An app that is always on.
	 */
	public function update( Actor $actor, string $id, bool $enabled ): array {
		ForbiddenException::unless_in_person( $actor, 'apps' );
		$this->require( $actor, Capability::MANAGE_CRM );
		$app = $this->registry->all()[ $id ] ?? null;
		if ( null === $app ) {
			NotFoundException::raise( 'app' );
		}
		if ( $app->always_on ) {
			ValidationException::raise( array( 'app' => 'always_on' ) );
		}
		$off   = $this->store->disabled();
		$after = $enabled ? array_values( array_diff( $off, array( $id ) ) ) : array_values( array_unique( array_merge( $off, array( $id ) ) ) );
		if ( $after !== $off ) {
			$this->store->save_disabled( $after );
			$this->events->dispatch( 'app_updated', array( $id, $enabled, $actor ) );
		}
		return $this->list( $actor );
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
