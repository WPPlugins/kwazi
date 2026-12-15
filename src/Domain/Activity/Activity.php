<?php
/**
 * One timeline entry: a change, a note, a form submission, a booking...
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Activity;

use Kwazi\Domain\Shared\Actor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Timeline entry on a contact and/or organization.
 */
final class Activity {

	public ?int $id              = null;
	public ?int $contact_id      = null;
	public ?int $organization_id = null;
	public string $type          = '';
	public string $subject       = '';
	public string $body          = '';
	/**
	 * Structured details, e.g. changes => [field => [old, new]].
	 *
	 * @var array<string, mixed>
	 */
	public array $data         = array();
	public ?int $user_id       = null;
	public string $channel     = 'system';
	public string $actor_label = '';
	public string $created_at  = '';
	/**
	 * The contact it is about, in organization timelines: id, name. Read-only.
	 *
	 * @var array{id: string, name: string}|null
	 */
	public ?array $contact = null;

	/**
	 * A new entry performed by an actor, now.
	 *
	 * @param Actor                $actor           Who did it, through which channel.
	 * @param string               $type            created, updated, deleted, restored, note, linked...
	 * @param int|null             $contact_id      Contact it belongs to.
	 * @param int|null             $organization_id Organization it belongs to.
	 * @param array<string, mixed> $data            Structured details.
	 * @param string               $body            Free text (notes).
	 */
	public static function by( Actor $actor, string $type, ?int $contact_id, ?int $organization_id = null, array $data = array(), string $body = '' ): self {
		$activity                  = new self();
		$activity->type            = $type;
		$activity->contact_id      = $contact_id;
		$activity->organization_id = $organization_id;
		$activity->data            = $data;
		$activity->body            = $body;
		$activity->user_id         = $actor->user_id;
		$activity->channel         = $actor->channel;
		$activity->actor_label     = $actor->label;
		$activity->created_at      = gmdate( 'Y-m-d H:i:s' );
		return $activity;
	}
}
