<?php
/**
 * Settings → Privacy & data (Fase 6e): how long Kwazi keeps what (fixed in 1.0, Q5) and whether
 * deleting the plugin deletes the data too (off: reinstalling keeps everything).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Privacy;

use Kwazi\Domain\Audit\AuditService;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Domain\Submission\SubmissionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy settings use cases.
 */
final class PrivacySettingsService {

	/**
	 * Wires the service.
	 *
	 * @param PrivacySettingsStore $store       Storage.
	 * @param Permissions          $permissions Permission checks.
	 * @param Events               $events      Event bus.
	 */
	public function __construct(
		private readonly PrivacySettingsStore $store,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The choice and the retention periods, from the same constants the clean-up uses.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm.
	 * @return array{delete_on_uninstall: bool, retention: array{spam_days: int, webhook_log_days: int, audit_log_days: int, trash_days: int}}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		return array(
			'delete_on_uninstall' => $this->store->delete_on_uninstall(),
			'retention'           => array(
				'spam_days'        => SubmissionService::SPAM_KEEP_DAYS,
				'webhook_log_days' => WebhookService::KEEP_DAYS,
				'audit_log_days'   => AuditService::KEEP_DAYS,
				'trash_days'       => ContactService::TRASH_KEEP_DAYS,
			),
		);
	}

	/**
	 * Changes the choice.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param array<string, mixed> $data  delete_on_uninstall.
	 * @return array<string, mixed> As get().
	 *
	 * @throws ValidationException Not a boolean, or an unknown key.
	 */
	public function update( Actor $actor, array $data ): array {
		ForbiddenException::unless_in_person( $actor, 'privacy' );
		$this->require( $actor );
		$errors = array();
		foreach ( $data as $key => $value ) {
			if ( 'delete_on_uninstall' !== $key ) {
				$errors[ (string) $key ] = 'unknown_field';
			} elseif ( ! is_bool( $value ) ) {
				$errors[ $key ] = 'invalid';
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		if ( array_key_exists( 'delete_on_uninstall', $data ) && $data['delete_on_uninstall'] !== $this->store->delete_on_uninstall() ) {
			$this->store->save_delete_on_uninstall( (bool) $data['delete_on_uninstall'] );
			$this->events->dispatch( 'privacy_settings_updated', array( $this->get( $actor ), array( 'delete_on_uninstall' ), $actor ) );
		}
		return $this->get( $actor );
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
