<?php
/**
 * One line of the audit log: who did what, through which channel, to which object.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit log entry. Details hold names and counts, never values of a contact.
 */
final class AuditEntry {

	public ?int $id = null;

	public string $uuid = '';

	public string $created_at = '';

	public ?int $user_id = null;

	/**
	 * Name of the user at that moment (a deleted user stays readable).
	 *
	 * @var string
	 */
	public string $user_name = '';

	/**
	 * Actor channel: app, api, ability, system…
	 *
	 * @var string
	 */
	public string $channel = '';

	/**
	 * Name of the API key or the agent, when there is one.
	 *
	 * @var string
	 */
	public string $credential = '';

	/**
	 * Dotted action, e.g. contact.created or contacts.exported.
	 *
	 * @var string
	 */
	public string $action = '';

	public string $object_type = '';

	/**
	 * Public id of the object ('' when there is none, e.g. an export).
	 *
	 * @var string
	 */
	public string $object_id = '';

	/**
	 * Readable name of the object at that moment; emptied when the person is erased.
	 *
	 * @var string
	 */
	public string $object_label = '';

	/**
	 * Small details: names of changed fields, counts, from/to.
	 *
	 * @var array<string, mixed>
	 */
	public array $details = array();
}
