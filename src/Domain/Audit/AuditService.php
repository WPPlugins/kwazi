<?php
/**
 * The audit log (Fase 4c, A3): everything done with an API key, by an AI agent or by the system; an
 * import as a summary; and sensitive actions from anywhere (exports, erasure, settings, rights,
 * application passwords, webhooks). Ordinary work in the app is in the timeline of the record.
 * Read-only for managers of integrations, kept 12 months.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Audit;

use Kwazi\Domain\Import\Csv;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit log use cases.
 */
final class AuditService {

	public const KEEP_DAYS = 365;

	/**
	 * Channels whose every action is recorded.
	 */
	public const AUTOMATED = array( 'api', 'ability', 'system' );

	/**
	 * Actions recorded from any channel, the app included.
	 */
	public const SENSITIVE = array(
		'contacts.exported',
		'organizations.exported',
		'submissions.exported',
		'personal_data.exported',
		'audit_log.exported',
		'contact.erased',
		'booking.settings_updated',
		'portal.settings_updated',
		'form.style_updated',
		'field.created',
		'field.updated',
		'field_group.created',
		'field_group.updated',
		'field_group.deleted',
		'settings.visibility',
		'role.updated',
		'app.updated',
		'general.settings_updated',
		'telemetry.settings_updated',
		'privacy.settings_updated',
		'support.request_sent',
		'user.role_changed',
		'staff.invited',
		'staff.role_changed',
		'staff.updated',
		'staff.removed',
		'staff.invitation_revoked',
		'staff.invitation_resent',
		'contact.claimed',
		'tag.renamed',
		'tag.deleted',
		'staff.invitation_accepted',
		'app_password.created',
		'app_password.revoked',
		'app_password.used',
		'app_password.roles_updated',
		'api_key.created',
		'api_key.revoked',
		'api_key.used',
		'webhook.created',
		'webhook.updated',
		'webhook.deleted',
		'webhook.secret_regenerated',
		'webhook.tested',
		'webhook.delivery_resent',
		'import.created',
		'import.started',
		'import.finished',
	);

	/**
	 * Names of two words, so field_group_created becomes field_group.created.
	 */
	private const COMPOUND = array( 'personal_data', 'audit_log', 'field_group', 'app_password', 'api_key', 'booking_widget', 'schedule_exception' );

	/**
	 * Rows an export holds at most.
	 */
	private const EXPORT_MAX = 50000;

	/**
	 * Wires the service.
	 *
	 * @param AuditStore  $store       Storage.
	 * @param Permissions $permissions Permission checks.
	 * @param Events      $events      Event bus.
	 */
	public function __construct(
		private readonly AuditStore $store,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Whether an action through a channel belongs in the audit log.
	 *
	 * @param string      $action  Dotted action.
	 * @param string|null $channel Actor channel, or null without an actor.
	 */
	public static function should_record( string $action, ?string $channel ): bool {
		return in_array( $action, self::SENSITIVE, true ) || in_array( $channel, self::AUTOMATED, true );
	}

	/**
	 * The action of a domain event: the noun, a dot, the rest (contacts_exported → contacts.exported,
	 * field_group_created → field_group.created).
	 *
	 * @param string $event Domain event name.
	 */
	public static function action( string $event ): string {
		foreach ( self::COMPOUND as $noun ) {
			if ( str_starts_with( $event, $noun . '_' ) ) {
				return $noun . '.' . substr( $event, strlen( $noun ) + 1 );
			}
		}
		return (string) preg_replace( '/_/', '.', $event, 1 );
	}

	/**
	 * Adds an entry (system: the listeners). Daily entries (an application password in use) are
	 * kept once per UTC day.
	 *
	 * @param AuditEntry $entry Entry.
	 * @param bool       $daily At most once a day for this action and object.
	 */
	public function record( AuditEntry $entry, bool $daily = false ): void {
		if ( $daily && $this->store->exists_since( $entry->action, $entry->object_id, gmdate( 'Y-m-d 00:00:00' ) ) ) {
			return;
		}
		$entry->uuid       = Uuid::v7();
		$entry->created_at = '' === $entry->created_at ? gmdate( 'Y-m-d H:i:s' ) : $entry->created_at;
		$this->store->insert( $entry );
	}

	/**
	 * Entries, newest first.
	 *
	 * @param Actor                $actor   Actor; needs kwazi_manage_integrations.
	 * @param array<string, mixed> $filters channel, action, cursor, limit.
	 * @phpstan-return Page<AuditEntry>
	 */
	public function find( Actor $actor, array $filters ): Page {
		$this->require( $actor );
		$clean          = $this->filters( $filters );
		$clean['limit'] = max( 1, min( 100, (int) ( $filters['limit'] ?? 25 ) ) );
		return $this->store->find( $clean );
	}

	/**
	 * The entries as CSV (formula-safe); the export is recorded too.
	 *
	 * @param Actor                $actor   Actor; needs kwazi_manage_integrations.
	 * @param array<string, mixed> $filters channel, action.
	 */
	public function export( Actor $actor, array $filters ): string {
		$this->require( $actor );
		$rows   = array( array( 'When (UTC)', 'Who', 'Channel', 'Key or agent', 'Action', 'Object', 'Object id', 'Details' ) );
		$clean  = $this->filters( $filters ) + array( 'limit' => 1000 );
		$cursor = null;
		$count  = 0;
		do {
			$page = $this->store->find( array( 'cursor' => $cursor ) + $clean );
			foreach ( $page->items as $entry ) {
				++$count;
				$rows[] = array(
					$entry->created_at,
					$entry->user_name,
					$entry->channel,
					$entry->credential,
					$entry->action,
					trim( $entry->object_type . ' ' . $entry->object_label ),
					$entry->object_id,
					array() === $entry->details ? '' : (string) json_encode( $entry->details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain code uses no WordPress (B13).
				);
			}
			$cursor = $page->next_cursor;
		} while ( null !== $cursor && $count < self::EXPORT_MAX );
		$this->events->dispatch( 'audit_log_exported', array( $count, $actor ) );
		return Csv::write( $rows );
	}

	/**
	 * Removes entries older than KEEP_DAYS (system: the daily cron).
	 *
	 * @param int $now Unix time.
	 * @return int Removed.
	 */
	public function purge( int $now ): int {
		return $this->store->purge( gmdate( 'Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400 ) );
	}

	/**
	 * Valid filters only.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 *
	 * @throws ValidationException Unknown channel or malformed action.
	 */
	private function filters( array $filters ): array {
		$clean = array();
		if ( isset( $filters['channel'] ) && '' !== $filters['channel'] ) {
			if ( ! in_array( $filters['channel'], Actor::CHANNELS, true ) ) {
				ValidationException::raise( array( 'channel' => 'invalid' ) );
			}
			$clean['channel'] = $filters['channel'];
		}
		if ( isset( $filters['action'] ) && '' !== $filters['action'] ) {
			if ( ! is_string( $filters['action'] ) || 1 !== preg_match( '/^[a-z_]+(\.[a-z_]+)?$/', $filters['action'] ) ) {
				ValidationException::raise( array( 'action' => 'invalid' ) );
			}
			$clean['action'] = $filters['action'];
		}
		if ( isset( $filters['cursor'] ) && is_string( $filters['cursor'] ) ) {
			$clean['cursor'] = $filters['cursor'];
		}
		return $clean;
	}

	/**
	 * Requires kwazi_manage_integrations.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) {
			ForbiddenException::raise( Capability::MANAGE_INTEGRATIONS );
		}
	}
}
