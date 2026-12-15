<?php
/**
 * Kwazi API keys in kwazi_api_keys (hashes only).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Integration\ApiKey;
use Kwazi\Domain\Integration\ApiKeyStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table, always through $wpdb->prepare().

/**
 * WordPress implementation of the API key store.
 */
final class WpApiKeyStore implements ApiKeyStore {

	/**
	 * Active keys, newest first.
	 *
	 * @param int|null $user_id Owner, or null for all.
	 * @return ApiKey[]
	 */
	public function active( ?int $user_id ): array {
		global $wpdb;
		$rows = null === $user_id
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE revoked_at IS NULL ORDER BY id DESC', $this->table() ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE revoked_at IS NULL AND user_id = %d ORDER BY id DESC', $this->table(), $user_id ), ARRAY_A );
		return array_map( array( $this, 'key' ), (array) $rows );
	}

	/**
	 * A key by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?ApiKey {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $this->table(), $uuid ), ARRAY_A );
		return $row ? $this->key( $row ) : null;
	}

	/**
	 * A key by the public part of the key.
	 *
	 * @param string $key_id Public part.
	 */
	public function by_key_id( string $key_id ): ?ApiKey {
		global $wpdb;
		// BINARY: the key is case-sensitive, the table collation is not.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE key_id = BINARY %s', $this->table(), $key_id ), ARRAY_A );
		return $row ? $this->key( $row ) : null;
	}

	/**
	 * Stores a new key.
	 *
	 * @param ApiKey $key Key.
	 */
	public function insert( ApiKey $key ): void {
		global $wpdb;
		$wpdb->insert(
			$this->table(),
			array(
				'uuid'         => $key->uuid,
				'user_id'      => $key->user_id,
				'name'         => $key->name,
				'key_id'       => $key->key_id,
				'hash'         => $key->hash,
				'last4'        => $key->last4,
				'created_at'   => $key->created_at,
				'last_used_at' => $key->last_used_at,
				'revoked_at'   => $key->revoked_at,
			)
		);
		$key->id = (int) $wpdb->insert_id;
	}

	/**
	 * Saves last use and revocation.
	 *
	 * @param ApiKey $key Key.
	 */
	public function update( ApiKey $key ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'last_used_at' => $key->last_used_at,
				'revoked_at'   => $key->revoked_at,
			),
			array( 'id' => (int) $key->id )
		);
	}

	/**
	 * Removes all keys of a person.
	 *
	 * @param int $user_id Owner.
	 */
	public function delete_for_user( int $user_id ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'user_id' => $user_id ) );
	}

	/**
	 * Row to record.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function key( array $row ): ApiKey {
		$key               = new ApiKey();
		$key->id           = (int) $row['id'];
		$key->uuid         = (string) $row['uuid'];
		$key->user_id      = (int) $row['user_id'];
		$key->name         = (string) $row['name'];
		$key->key_id       = (string) $row['key_id'];
		$key->hash         = (string) $row['hash'];
		$key->last4        = (string) $row['last4'];
		$key->created_at   = (string) $row['created_at'];
		$key->last_used_at = null === $row['last_used_at'] ? null : (string) $row['last_used_at'];
		$key->revoked_at   = null === $row['revoked_at'] ? null : (string) $row['revoked_at'];
		return $key;
	}

	/**
	 * Table name.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kwazi_api_keys';
	}
}
