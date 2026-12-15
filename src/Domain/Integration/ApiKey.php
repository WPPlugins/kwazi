<?php
/**
 * A Kwazi API key (wp.org review 4.7, 2026-12-09): opens Kwazi's own routes for one person, never
 * the rest of WordPress. Only a hash of the secret is stored.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key record.
 */
final class ApiKey {

	public ?int $id = null;

	public string $uuid = '';

	/**
	 * Owner: the key does in Kwazi what this person may do.
	 *
	 * @var int
	 */
	public int $user_id = 0;

	public string $name = '';

	/**
	 * Public part of the key, to look it up (12 characters).
	 *
	 * @var string
	 */
	public string $key_id = '';

	/**
	 * SHA-256 of the secret part.
	 *
	 * @var string
	 */
	public string $hash = '';

	/**
	 * Last 4 characters of the key, to recognise it.
	 *
	 * @var string
	 */
	public string $last4 = '';

	public string $created_at = '';

	public ?string $last_used_at = null;

	public ?string $revoked_at = null;
}
