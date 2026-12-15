<?php
/**
 * Database schema. The only place where tables are defined or changed:
 * raise VERSION with every change, dbDelta does the rest.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Install;

use Kwazi\Domain\Organization\OrganizationName;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Infrastructure\WordPress\HashKey;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, upgrades and removes the Kwazi tables.
 */
final class Schema {

	// v16: Kwazi API keys (api_keys; docs/specs/kwazi-api-sleutels.md).
	public const VERSION        = '16';
	public const VERSION_OPTION = 'kwazi_schema_version';

	private const TABLES = array(
		'contacts',
		'organizations',
		'contact_organizations',
		'tags',
		'contact_tags',
		'contact_attribution',
		'activities',
		'consents',
		'services',
		'staff_services',
		'availability',
		'availability_exceptions',
		'appointments',
		'webhooks',
		'webhook_deliveries',
		'field_groups',
		'fields',
		'field_values',
		'imports',
		'submissions',
		'organization_pairs',
		'marketing_blocklist',
		'audit_log',
		'api_keys',
	);

	/**
	 * Full table names, including the WordPress table prefix.
	 *
	 * @param string|null $prefix Table prefix of a site; null for the current one.
	 * @return string[]
	 */
	public static function table_names( ?string $prefix = null ): array {
		global $wpdb;
		$prefix ??= $wpdb->prefix;
		return array_map( static fn( string $table ): string => $prefix . 'kwazi_' . $table, self::TABLES );
	}

	/**
	 * Deleting a site of a network drops its Kwazi tables too (security pass 2026-10-16).
	 */
	public static function register(): void {
		add_filter(
			'wpmu_drop_tables',
			static function ( $tables, $site_id = 0 ): array {
				global $wpdb;
				return array_merge( (array) $tables, self::table_names( $wpdb->get_blog_prefix( (int) $site_id ) ) );
			},
			10,
			2
		);
	}

	/**
	 * Creates or upgrades all tables and stores the schema version.
	 *
	 * @param string $from Schema version before this run, '0' on a fresh install.
	 */
	public static function install( string $from ): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::statements( $wpdb->prefix . 'kwazi_', $wpdb->get_charset_collate() ) );
		self::migrate( $from );
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Changes dbDelta cannot make: dropping tables, changing NULL-ability, filling new columns.
	 *
	 * @param string $from Schema version before this run.
	 */
	private static function migrate( string $from ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Versioned schema migration.
		if ( version_compare( $from, '2', '<' ) ) {
			// v2: custom fields replace contact_meta (never used); activities can belong to an organization only.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'kwazi_contact_meta' ) );
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY contact_id bigint(20) unsigned DEFAULT NULL', $wpdb->prefix . 'kwazi_activities' ) );
		}
		if ( version_compare( $from, '6', '<' ) ) {
			// v6: comparison key for organization names (possible duplicates, form matching).
			$table = $wpdb->prefix . 'kwazi_organizations';
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM %i WHERE name_key = ''", $table ) ) as $row ) {
				$wpdb->update( $table, array( 'name_key' => OrganizationName::key( (string) $row->name ) ), array( 'id' => (int) $row->id ) );
			}
		}
		if ( version_compare( $from, '8', '<' ) ) {
			// v8: services are archived instead of switched off; rows from before get a public id.
			$services = $wpdb->prefix . 'kwazi_services';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $services, 'active' ) ) ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET archived_at = %s WHERE active = 0 AND archived_at IS NULL', $services, gmdate( 'Y-m-d H:i:s' ) ) );
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN active', $services ) );
			}
			foreach ( array( $services, $wpdb->prefix . 'kwazi_availability_exceptions' ) as $table ) {
				foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE uuid = ''", $table ) ) as $id ) {
					$wpdb->update( $table, array( 'uuid' => Uuid::v7() ), array( 'id' => (int) $id ) );
				}
			}
		}
		if ( version_compare( $from, '10', '<' ) ) {
			// v10: webhooks (Fase 4b) get public ids; rows from before (none in practice) get one too.
			foreach ( array( $wpdb->prefix . 'kwazi_webhooks', $wpdb->prefix . 'kwazi_webhook_deliveries' ) as $table ) {
				foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE uuid = ''", $table ) ) as $id ) {
					$wpdb->update( $table, array( 'uuid' => Uuid::v7() ), array( 'id' => (int) $id ) );
				}
			}
		}
		if ( version_compare( $from, '15', '<' ) ) {
			// v15 (B14): the calendar SEQUENCE gets its own counter; it goes on from the seconds-based
			// value calendars already saw, so the next update is still newer.
			// Counted in PHP: TIMESTAMPDIFF() does not exist on SQLite (WordPress Playground).
			$table = $wpdb->prefix . 'kwazi_appointments';
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, updated_at FROM %i WHERE updated_at IS NOT NULL AND ics_sequence = 0', $table ) ) as $row ) {
				$seconds = strtotime( $row->updated_at . ' UTC' ) - strtotime( $row->created_at . ' UTC' );
				if ( $seconds > 0 ) {
					$wpdb->update( $table, array( 'ics_sequence' => $seconds ), array( 'id' => (int) $row->id ) );
				}
			}
		}
		if ( version_compare( $from, '12', '<' ) ) {
			// v12: indexes that match the queries; dbDelta adds the new ones but never drops an old one.
			foreach ( array(
				'organizations'      => array( 'name' ),
				'activities'         => array( 'contact_created' ),
				'consents'           => array( 'submission_id' ),
				'appointments'       => array( 'status' ),
				'webhook_deliveries' => array( 'webhook_created' ),
				'audit_log'          => array( 'action_created', 'channel_created' ),
				'field_values'       => array( 'field_id' ),
				'imports'            => array( 'user_status' ),
				'submissions'        => array( 'form_status_created' ),
			) as $table => $keys ) {
				foreach ( $keys as $key ) {
					if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $wpdb->prefix . 'kwazi_' . $table, $key ) ) ) {
						$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $wpdb->prefix . 'kwazi_' . $table, $key ) );
					}
				}
			}
			// Read by every public form: autoloaded, it costs no query.
			wp_set_option_autoload( HashKey::OPTION, true );
		}//end if
		// phpcs:enable
	}

	/**
	 * Drops all tables. Only used by uninstall.php after opt-in.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( self::table_names() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall only; no caching layer applies to DDL.
		}
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * CREATE TABLE statements in the exact format dbDelta expects
	 * (two spaces before PRIMARY KEY, one column per line). Times are UTC.
	 *
	 * @param string $p       Table prefix, e.g. wp_kwazi_.
	 * @param string $collate Charset and collation clause.
	 * @return string[]
	 */
	private static function statements( string $p, string $collate ): array {
		return array(
			"CREATE TABLE {$p}contacts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  email varchar(190) DEFAULT NULL,
  phone varchar(50) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'lead',
  source varchar(50) NOT NULL DEFAULT '',
  owner_user_id bigint(20) unsigned DEFAULT NULL,
  wp_user_id bigint(20) unsigned DEFAULT NULL,
  marketing varchar(20) NOT NULL DEFAULT 'none',
  marketing_updated_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  deleted_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  UNIQUE KEY email (email),
  KEY status (status),
  KEY marketing (marketing),
  KEY owner_user_id (owner_user_id),
  KEY created_at (created_at),
  KEY updated_at (updated_at),
  KEY deleted_at (deleted_at)
) {$collate};",
			"CREATE TABLE {$p}organizations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  name varchar(190) NOT NULL,
  name_key varchar(190) NOT NULL DEFAULT '',
  vat_number varchar(30) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(50) NOT NULL DEFAULT '',
  website varchar(255) NOT NULL DEFAULT '',
  address_line varchar(255) NOT NULL DEFAULT '',
  postal_code varchar(20) NOT NULL DEFAULT '',
  city varchar(100) NOT NULL DEFAULT '',
  country char(2) NOT NULL DEFAULT '',
  owner_user_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  deleted_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY name_key (name_key),
  KEY vat_number (vat_number),
  KEY email (email),
  KEY updated_at (updated_at)
) {$collate};",
			"CREATE TABLE {$p}contact_organizations (
  contact_id bigint(20) unsigned NOT NULL,
  organization_id bigint(20) unsigned NOT NULL,
  role varchar(100) DEFAULT NULL,
  is_primary tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (contact_id,organization_id),
  KEY organization_id (organization_id)
) {$collate};",
			"CREATE TABLE {$p}tags (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  slug varchar(100) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {$collate};",
			"CREATE TABLE {$p}contact_tags (
  contact_id bigint(20) unsigned NOT NULL,
  tag_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (contact_id,tag_id),
  KEY tag_id (tag_id)
) {$collate};",
			"CREATE TABLE {$p}activities (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  contact_id bigint(20) unsigned DEFAULT NULL,
  organization_id bigint(20) unsigned DEFAULT NULL,
  type varchar(30) NOT NULL,
  subject varchar(255) NOT NULL DEFAULT '',
  body longtext,
  data longtext,
  user_id bigint(20) unsigned DEFAULT NULL,
  channel varchar(20) NOT NULL DEFAULT 'system',
  actor_label varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY contact_id (contact_id),
  KEY organization_id (organization_id),
  KEY type (type)
) {$collate};",
			"CREATE TABLE {$p}consents (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  contact_id bigint(20) unsigned NOT NULL,
  purpose varchar(100) NOT NULL,
  granted tinyint(1) NOT NULL,
  verified tinyint(1) NOT NULL DEFAULT 0,
  text_snapshot text NOT NULL,
  ip_hash char(64) NOT NULL DEFAULT '',
  form_id bigint(20) unsigned DEFAULT NULL,
  submission_id bigint(20) unsigned DEFAULT NULL,
  note varchar(255) NOT NULL DEFAULT '',
  email_hash char(64) NOT NULL DEFAULT '',
  token_hash char(64) DEFAULT NULL,
  expires_at datetime DEFAULT NULL,
  verified_at datetime DEFAULT NULL,
  verified_ip_hash char(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY contact_purpose (contact_id,purpose),
  UNIQUE KEY token_hash (token_hash)
) {$collate};",
			"CREATE TABLE {$p}services (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL,
  description text,
  duration_min smallint(5) unsigned NOT NULL,
  buffer_before smallint(5) unsigned NOT NULL DEFAULT 0,
  buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
  price decimal(10,2) DEFAULT NULL,
  location_type varchar(20) NOT NULL DEFAULT 'in_person',
  location_details varchar(255) DEFAULT NULL,
  confirmation varchar(10) NOT NULL DEFAULT 'auto',
  bookable_online tinyint(1) NOT NULL DEFAULT 1,
  min_notice_min int(10) unsigned DEFAULT NULL,
  max_advance_days smallint(5) unsigned DEFAULT NULL,
  form_id bigint(20) unsigned DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  archived_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY uuid (uuid)
) {$collate};",
			"CREATE TABLE {$p}staff_services (
  user_id bigint(20) unsigned NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (user_id,service_id),
  KEY service_id (service_id)
) {$collate};",
			"CREATE TABLE {$p}availability (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  weekday tinyint(1) unsigned NOT NULL,
  start_time time NOT NULL,
  end_time time NOT NULL,
  PRIMARY KEY  (id),
  KEY user_weekday (user_id,weekday)
) {$collate};",
			"CREATE TABLE {$p}availability_exceptions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned DEFAULT NULL,
  date date NOT NULL,
  end_date date DEFAULT NULL,
  start_time time DEFAULT NULL,
  end_time time DEFAULT NULL,
  type varchar(10) NOT NULL,
  label varchar(190) NOT NULL DEFAULT '',
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY uuid (uuid),
  KEY user_date (user_id,date)
) {$collate};",
			"CREATE TABLE {$p}appointments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  contact_id bigint(20) unsigned NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  service_name varchar(190) NOT NULL DEFAULT '',
  staff_user_id bigint(20) unsigned NOT NULL,
  starts_at datetime NOT NULL,
  ends_at datetime NOT NULL,
  buffer_before smallint(5) unsigned NOT NULL DEFAULT 0,
  buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  hold_expires_at datetime DEFAULT NULL,
  notes text,
  location_type varchar(20) NOT NULL DEFAULT 'in_person',
  location_snapshot varchar(255) DEFAULT NULL,
  meeting_url varchar(500) DEFAULT NULL,
  manage_token_hash char(64) DEFAULT NULL,
  source varchar(20) NOT NULL DEFAULT '',
  submission_id bigint(20) unsigned DEFAULT NULL,
  cancel_reason varchar(500) DEFAULT NULL,
  cancelled_at datetime DEFAULT NULL,
  reminder_sent_at datetime DEFAULT NULL,
  ics_sequence int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY staff_starts (staff_user_id,starts_at),
  KEY starts_at (starts_at),
  KEY contact_id (contact_id),
  KEY manage_token (manage_token_hash),
  KEY updated_at (updated_at)
) {$collate};",
			"CREATE TABLE {$p}webhooks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL,
  url varchar(500) NOT NULL,
  events text NOT NULL,
  secret text NOT NULL,
  secret_hint varchar(8) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  paused varchar(20) NOT NULL DEFAULT '',
  failures int(10) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY uuid (uuid)
) {$collate};",
			"CREATE TABLE {$p}webhook_deliveries (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL DEFAULT '',
  webhook_id bigint(20) unsigned NOT NULL,
  event varchar(100) NOT NULL,
  event_id varchar(60) NOT NULL DEFAULT '',
  payload longtext NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'queued',
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  response_code smallint(5) unsigned DEFAULT NULL,
  error varchar(200) NOT NULL DEFAULT '',
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  next_attempt_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  delivered_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY uuid (uuid),
  KEY webhook_id (webhook_id),
  KEY status_next (status,next_attempt_at),
  KEY created_at (created_at)
) {$collate};",
			"CREATE TABLE {$p}audit_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  user_name varchar(190) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL,
  credential varchar(100) NOT NULL DEFAULT '',
  action varchar(60) NOT NULL,
  object_type varchar(30) NOT NULL DEFAULT '',
  object_id varchar(60) NOT NULL DEFAULT '',
  object_label varchar(190) NOT NULL DEFAULT '',
  details text NOT NULL,
  PRIMARY KEY  (id),
  KEY created (created_at),
  KEY action (action),
  KEY channel (channel),
  KEY object (object_id)
) {$collate};",
			"CREATE TABLE {$p}field_groups (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  entity varchar(20) NOT NULL,
  label varchar(190) NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY entity (entity)
) {$collate};",
			"CREATE TABLE {$p}fields (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  entity varchar(20) NOT NULL,
  field_key varchar(64) NOT NULL,
  label varchar(190) NOT NULL,
  type varchar(20) NOT NULL,
  options longtext,
  group_id bigint(20) unsigned DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  source varchar(64) NOT NULL DEFAULT 'core',
  show_in_list tinyint(1) NOT NULL DEFAULT 0,
  archived_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  UNIQUE KEY entity_key (entity,field_key)
) {$collate};",
			"CREATE TABLE {$p}field_values (
  entity varchar(20) NOT NULL,
  entity_id bigint(20) unsigned NOT NULL,
  field_id bigint(20) unsigned NOT NULL,
  value longtext NOT NULL,
  PRIMARY KEY  (entity,entity_id,field_id)
) {$collate};",
			"CREATE TABLE {$p}imports (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'uploaded',
  file_name varchar(255) NOT NULL DEFAULT '',
  csv longtext,
  mapping longtext,
  options longtext,
  totals longtext,
  errors longtext,
  created_at datetime NOT NULL,
  finished_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid)
) {$collate};",
			"CREATE TABLE {$p}submissions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  contact_id bigint(20) unsigned DEFAULT NULL,
  organization_id bigint(20) unsigned DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'received',
  result varchar(20) DEFAULT NULL,
  data longtext,
  meta longtext,
  ip_hash char(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY form_status (form_id,status),
  KEY contact_id (contact_id),
  KEY organization_id (organization_id),
  KEY ip_created (ip_hash,created_at),
  KEY created_at (created_at)
) {$collate};",
			"CREATE TABLE {$p}marketing_blocklist (
  email_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (email_hash)
) {$collate};",
			"CREATE TABLE {$p}contact_attribution (
  contact_id bigint(20) unsigned NOT NULL,
  touch varchar(5) NOT NULL,
  source varchar(100) NOT NULL DEFAULT '',
  medium varchar(100) NOT NULL DEFAULT '',
  campaign varchar(150) NOT NULL DEFAULT '',
  content varchar(150) NOT NULL DEFAULT '',
  term varchar(150) NOT NULL DEFAULT '',
  click varchar(20) NOT NULL DEFAULT '',
  landing_path varchar(255) NOT NULL DEFAULT '',
  referrer_domain varchar(255) NOT NULL DEFAULT '',
  touched_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (contact_id,touch),
  KEY touch_source (touch,source,medium)
) {$collate};",
			"CREATE TABLE {$p}api_keys (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  name varchar(60) NOT NULL,
  key_id char(12) NOT NULL,
  hash char(64) NOT NULL,
  last4 char(4) NOT NULL,
  created_at datetime NOT NULL,
  last_used_at datetime DEFAULT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY key_id (key_id),
  KEY uuid (uuid),
  KEY user_id (user_id)
) {$collate};",
			"CREATE TABLE {$p}organization_pairs (
  first_id bigint(20) unsigned NOT NULL,
  second_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (first_id,second_id),
  KEY second_id (second_id)
) {$collate};",
		);
	}
}
