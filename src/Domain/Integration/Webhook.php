<?php
/**
 * A webhook: a URL that gets the chosen public events, signed with its own secret.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook record. The secret is only here as stored (encrypted); the service never returns it.
 */
final class Webhook {

	public const PAUSED = array( '', 'failures', 'secret' );

	public ?int $id = null;

	public string $uuid = '';

	public string $name = '';

	public string $url = '';

	/**
	 * Public event names.
	 *
	 * @var string[]
	 */
	public array $events = array();

	/**
	 * The secret as stored (encrypted).
	 *
	 * @var string
	 */
	public string $sealed_secret = '';

	/**
	 * Last 4 characters of the secret, to recognise it.
	 *
	 * @var string
	 */
	public string $secret_hint = '';

	public bool $active = true;

	/**
	 * Why it stopped sending: '' (it did not), failures (20 in a row) or secret (unreadable).
	 *
	 * @var string
	 */
	public string $paused = '';

	/**
	 * Failed attempts in a row.
	 *
	 * @var int
	 */
	public int $failures = 0;

	public ?int $created_by = null;

	public string $created_at = '';

	public string $updated_at = '';
}
