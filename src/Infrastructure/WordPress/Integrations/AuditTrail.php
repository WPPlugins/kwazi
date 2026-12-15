<?php
/**
 * Feeds the audit log (Fase 4c): every domain event (via kwazi_domain_event) that the policy wants,
 * plus what happens outside Kwazi's services but matters for its data: application passwords
 * (created, revoked, first use per day), role changes and the visibility setting. The rights and
 * visibility of a role (Fase 6a) come in as a domain event.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Audit\AuditEntry;
use Kwazi\Domain\Audit\AuditService;
use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\Service;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Field\Field;
use Kwazi\Domain\Field\FieldGroup;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Import\Import;
use Kwazi\Domain\Integration\ApiKey;
use Kwazi\Domain\Integration\Webhook;
use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Organization\Organization;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\WpPermissions;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listeners that write audit entries.
 */
final class AuditTrail {

	/**
	 * Hooks into Kwazi and WordPress.
	 */
	public static function register(): void {
		add_action( 'kwazi_domain_event', array( self::class, 'domain' ), 10, 2 );
		add_action( 'wp_create_application_password', array( self::class, 'password_created' ), 10, 2 );
		add_action( 'wp_delete_application_password', array( self::class, 'password_revoked' ), 10, 2 );
		add_action( 'application_password_did_authenticate', array( self::class, 'password_used' ), 10, 2 );
		add_action( 'set_user_role', array( self::class, 'role_changed' ), 10, 3 );
		add_action( 'add_user_role', array( self::class, 'role_added' ), 10, 2 );
		add_action( 'remove_user_role', array( self::class, 'role_removed' ), 10, 2 );
		add_action( 'update_option_' . WpPermissions::VISIBILITY_OPTION, array( self::class, 'visibility_changed' ), 10, 2 );
		add_action(
			'add_option_' . WpPermissions::VISIBILITY_OPTION,
			static function ( $option, $value ): void {
				self::visibility_changed( 'all', $value );
			},
			10,
			2
		);
	}

	/**
	 * A domain event.
	 *
	 * @param string       $name    Event name (contact_created…).
	 * @param array<mixed> $payload Its arguments.
	 */
	public static function domain( string $name, array $payload ): void {
		$actor = null;
		foreach ( $payload as $arg ) {
			if ( $arg instanceof Actor ) {
				$actor = $arg;
			}
		}
		$action = AuditService::action( $name );
		if ( ! AuditService::should_record( $action, $actor?->channel ) ) {
			return;
		}
		$entry         = self::by( $actor );
		$entry->action = $action;
		self::subject( $entry, $payload[0] ?? null );
		if ( 'app_updated' === $name ) {
			$entry->object_type  = 'app';
			$entry->object_id    = (string) ( $payload[0] ?? '' );
			$entry->object_label = isset( Plugin::apps()->all()[ $entry->object_id ] ) ? Plugin::apps()->all()[ $entry->object_id ]->name : '';
		}
		if ( 'role_updated' === $name ) {
			$entry->object_type  = 'role';
			$entry->object_id    = (string) ( $payload[0] ?? '' );
			$entry->object_label = translate_user_role( (string) ( wp_roles()->get_names()[ $entry->object_id ] ?? '' ) );
		}
		if ( in_array( $name, array( 'staff_invited', 'staff_role_changed', 'staff_updated', 'staff_removed' ), true ) ) {
			$user               = get_userdata( (int) ( $payload[0] ?? 0 ) );
			$entry->object_type = 'user';
			$entry->object_id   = (string) (int) ( $payload[0] ?? 0 );
			// A deleted account has no name anymore: the one it had in Kwazi.
			$entry->object_label = $user ? (string) $user->display_name : ( 'staff_removed' === $name ? (string) ( $payload[1] ?? '' ) : '' );
		}
		$entry->details = self::details( $name, $payload );
		// A key in use is noted once a day per key, like an application password.
		Plugin::services()->audit()->record( $entry, 'api_key_used' === $name );
	}

	/**
	 * An application password was made.
	 *
	 * @param int                  $user_id Owner.
	 * @param array<string, mixed> $item    Password (uuid, name).
	 */
	public static function password_created( int $user_id, array $item ): void {
		self::password( 'app_password.created', $user_id, $item, self::current() );
	}

	/**
	 * An application password was revoked.
	 *
	 * @param int                  $user_id Owner.
	 * @param array<string, mixed> $item    Password.
	 */
	public static function password_revoked( int $user_id, array $item ): void {
		self::password( 'app_password.revoked', $user_id, $item, self::current() );
	}

	/**
	 * An application password signed a request in; recorded once a day per password.
	 *
	 * @param \WP_User             $user User.
	 * @param array<string, mixed> $item Password.
	 */
	public static function password_used( $user, array $item ): void {
		// WordPress keeps when the password was last used: earlier today means today's entry exists.
		if ( ! empty( $item['last_used'] ) && gmdate( 'Y-m-d', (int) $item['last_used'] ) === gmdate( 'Y-m-d' ) ) {
			return;
		}
		$id = (int) $user->ID;
		self::password( 'app_password.used', $id, $item, Actor::user( $id, 'api', mb_substr( sanitize_text_field( (string) ( $item['name'] ?? '' ) ), 0, 100 ) ), true );
	}

	/**
	 * A user got another role (set_role; '' empties the roles, as WordPress' REST users route does
	 * before it adds the new ones).
	 *
	 * @param int      $user_id   User.
	 * @param string   $role      New role.
	 * @param string[] $old_roles Roles before.
	 */
	public static function role_changed( int $user_id, string $role, array $old_roles ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature; the roles are read back.
		self::roles( $user_id, $old_roles );
	}

	/**
	 * A user got an extra role (add_role).
	 *
	 * @param int    $user_id User.
	 * @param string $role    Added role.
	 */
	public static function role_added( int $user_id, string $role ): void {
		self::roles( $user_id, array_diff( self::roles_of( $user_id ), array( $role ) ) );
	}

	/**
	 * A user lost a role (remove_role).
	 *
	 * @param int    $user_id User.
	 * @param string $role    Removed role.
	 */
	public static function role_removed( int $user_id, string $role ): void {
		self::roles( $user_id, array_merge( self::roles_of( $user_id ), array( $role ) ) );
	}

	/**
	 * Records the roles a user had and has now.
	 *
	 * @param int      $user_id User.
	 * @param string[] $from    Roles before.
	 */
	private static function roles( int $user_id, array $from ): void {
		$to   = self::roles_of( $user_id );
		$from = array_values( $from );
		if ( $from === $to ) {
			return;
		}
		$entry               = self::by( self::current() );
		$entry->action       = 'user.role_changed';
		$entry->object_type  = 'user';
		$entry->object_id    = (string) $user_id;
		$user                = get_userdata( $user_id );
		$entry->object_label = $user ? (string) $user->display_name : '';
		$entry->details      = array(
			'from' => $from,
			'to'   => $to,
		);
		Plugin::services()->audit()->record( $entry );
	}

	/**
	 * The roles a user has now.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	private static function roles_of( int $user_id ): array {
		// Read fresh: get_userdata() may hold the roles from before the change.
		return array_values( ( new \WP_User( $user_id ) )->roles );
	}

	/**
	 * Staff now see all records or only their own.
	 *
	 * @param mixed $old   Before.
	 * @param mixed $value After.
	 */
	public static function visibility_changed( $old, $value ): void {
		$entry          = self::by( self::current() );
		$entry->action  = 'settings.visibility';
		$entry->details = array(
			'from' => is_string( $old ) && '' !== $old ? $old : 'all',
			'to'   => is_string( $value ) ? $value : '',
		);
		Plugin::services()->audit()->record( $entry );
	}

	/**
	 * An entry for an application password.
	 *
	 * @param string               $action  Action.
	 * @param int                  $user_id Owner.
	 * @param array<string, mixed> $item    Password.
	 * @param Actor|null           $actor   Who.
	 * @param bool                 $daily   Once a day.
	 */
	private static function password( string $action, int $user_id, array $item, ?Actor $actor, bool $daily = false ): void {
		$entry               = self::by( $actor );
		$entry->action       = $action;
		$entry->object_type  = 'app_password';
		$entry->object_id    = (string) ( $item['uuid'] ?? '' );
		$entry->object_label = mb_substr( sanitize_text_field( (string) ( $item['name'] ?? '' ) ), 0, 190 );
		$entry->details      = array( 'user' => $user_id );
		Plugin::services()->audit()->record( $entry, $daily );
	}

	/**
	 * The current user as an actor (an application password makes it the API channel).
	 */
	private static function current(): ?Actor {
		return get_current_user_id() > 0 ? Rest::actor() : null;
	}

	/**
	 * A new entry with who did it.
	 *
	 * @param Actor|null $actor Who, or null for the system.
	 */
	private static function by( ?Actor $actor ): AuditEntry {
		$entry = new AuditEntry();
		if ( null === $actor || null === $actor->user_id ) {
			$entry->channel = null === $actor ? 'system' : $actor->channel;
			return $entry;
		}
		$user              = get_userdata( $actor->user_id );
		$entry->user_id    = $actor->user_id;
		$entry->user_name  = $user ? (string) $user->display_name : '';
		$entry->channel    = $actor->channel;
		$entry->credential = $actor->label;
		return $entry;
	}

	/**
	 * The object of an event: type, public id and a readable name.
	 *
	 * @param AuditEntry $entry   Entry.
	 * @param mixed      $subject First event argument.
	 */
	private static function subject( AuditEntry $entry, mixed $subject ): void {
		[ $type, $id, $label ] = match ( true ) {
			$subject instanceof Contact      => array( 'contact', $subject->uuid, trim( $subject->first_name . ' ' . $subject->last_name ) ),
			$subject instanceof Organization => array( 'organization', $subject->uuid, $subject->name ),
			$subject instanceof Appointment  => array( 'appointment', $subject->uuid, $subject->service_name ),
			$subject instanceof Submission   => array( 'submission', $subject->uuid, (string) ( $subject->meta['form'] ?? '' ) ),
			$subject instanceof Form         => array( 'form', (string) $subject->id, $subject->name ),
			$subject instanceof Webhook      => array( 'webhook', $subject->uuid, $subject->name ),
			$subject instanceof Service      => array( 'service', $subject->uuid, $subject->name ),
			$subject instanceof Field        => array( 'field', $subject->uuid, $subject->label ),
			$subject instanceof FieldGroup   => array( 'field_group', $subject->uuid, $subject->label ),
			$subject instanceof Import       => array( 'import', $subject->uuid, $subject->file_name ),
			$subject instanceof ApiKey       => array( 'api_key', $subject->uuid, $subject->name ),
			// An erased contact, or the person of a personal-data export: only the public id.
			is_string( $subject )            => array( 'contact', $subject, '' ),
			default                          => array( '', '', '' ),
		};
		$entry->object_type  = $type;
		$entry->object_id    = $id;
		$entry->object_label = $label;
	}

	/**
	 * Small details: names of changed fields, counts; never values.
	 *
	 * @param string       $name    Event name.
	 * @param array<mixed> $payload Its arguments.
	 * @return array<string, mixed>
	 */
	private static function details( string $name, array $payload ): array {
		if ( str_ends_with( $name, '_exported' ) && is_int( $payload[0] ?? null ) ) {
			return array( 'count' => $payload[0] );
		}
		$subject = $payload[0] ?? null;
		if ( str_ends_with( $name, '_updated' ) && ( $subject instanceof Contact || $subject instanceof Organization ) ) {
			return is_array( $payload[1] ?? null ) ? array( 'changed' => array_map( 'strval', array_keys( $payload[1] ) ) ) : array();
		}
		if ( in_array( $name, array( 'webhook_tested', 'webhook_delivery_resent' ), true ) && ( $payload[1] ?? null ) instanceof WebhookDelivery ) {
			return array(
				'delivery' => $payload[1]->uuid,
				'status'   => $payload[1]->status,
			);
		}
		if ( $subject instanceof Import ) {
			// The summary of an import: its counters, never values.
			return array_map( 'intval', $subject->totals );
		}
		if ( in_array( $name, array( 'webhook_updated', 'portal_settings_updated', 'general_settings_updated', 'telemetry_settings_updated', 'privacy_settings_updated' ), true ) && is_array( $payload[1] ?? null ) ) {
			return array( 'changed' => array_values( array_map( 'strval', $payload[1] ) ) );
		}
		if ( str_ends_with( $name, '_merged' ) && is_string( $payload[1] ?? null ) ) {
			return array( 'merged_id' => $payload[1] );
		}
		if ( 'app_password_roles_updated' === $name && is_array( $payload[0] ?? null ) && is_array( $payload[1] ?? null ) ) {
			return array(
				'added'   => array_values( array_diff( $payload[0], $payload[1] ) ),
				'removed' => array_values( array_diff( $payload[1], $payload[0] ) ),
			);
		}
		if ( 'app_updated' === $name ) {
			return array( 'enabled' => (bool) ( $payload[1] ?? false ) );
		}
		if ( $subject instanceof ApiKey ) {
			// Whose key: who made, revoked or used it is the actor.
			return array(
				'user'  => $subject->user_id,
				'last4' => $subject->last4,
			);
		}
		if ( 'role_updated' === $name && is_array( $payload[1] ?? null ) ) {
			// Names of rights and all/own; nothing about people.
			return $payload[1];
		}
		if ( 'support_request_sent' === $name && is_array( $subject ) ) {
			// Kind, ticket and whether the technical info went along; never the text.
			return $subject;
		}
		if ( 'staff_invited' === $name ) {
			return array(
				'user'        => (int) ( $payload[0] ?? 0 ),
				'new_account' => (bool) ( $payload[1] ?? false ),
			);
		}
		if ( 'staff_role_changed' === $name ) {
			return array(
				'from' => (string) ( $payload[1] ?? '' ),
				'to'   => (string) ( $payload[2] ?? '' ),
			);
		}
		if ( 'staff_updated' === $name && is_array( $payload[1] ?? null ) ) {
			return array( 'changed' => array_values( array_map( 'strval', $payload[1] ) ) );
		}
		if ( 'staff_removed' === $name ) {
			return array(
				'taken_over_by'   => (int) ( $payload[2] ?? 0 ),
				'account_deleted' => (bool) ( $payload[3] ?? false ),
			);
		}
		return array();
	}
}
