<?php
/**
 * Storage of Kwazi API keys.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key storage port.
 */
interface ApiKeyStore {

	/**
	 * Active keys (not revoked), newest first; of one person, or of everyone with null.
	 *
	 * @param int|null $user_id Owner, or null for all.
	 * @return ApiKey[]
	 */
	public function active( ?int $user_id ): array;

	/**
	 * A key by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?ApiKey;

	/**
	 * A key by the public part of the key.
	 *
	 * @param string $key_id Public part.
	 */
	public function by_key_id( string $key_id ): ?ApiKey;

	/**
	 * Stores a new key.
	 *
	 * @param ApiKey $key Key.
	 */
	public function insert( ApiKey $key ): void;

	/**
	 * Saves last use and revocation.
	 *
	 * @param ApiKey $key Key.
	 */
	public function update( ApiKey $key ): void;

	/**
	 * Removes all keys of a person (account deleted).
	 *
	 * @param int $user_id Owner.
	 */
	public function delete_for_user( int $user_id ): void;
}
