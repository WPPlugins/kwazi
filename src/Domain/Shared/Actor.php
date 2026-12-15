<?php
/**
 * Who performs an action, and through which channel. Every service call receives one,
 * so permissions and the timeline/audit trail always know the source.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The acting user or system process.
 */
final class Actor {

	public const CHANNELS = array( 'app', 'portal', 'api', 'ability', 'form', 'booking', 'import', 'email', 'system' );

	/**
	 * Use the named constructors.
	 *
	 * @param int|null $user_id WordPress user id, null for a system process.
	 * @param string   $channel One of CHANNELS.
	 * @param string   $label   Extra context, e.g. "Zapier" or "Claude via MCP".
	 *
	 * @throws \InvalidArgumentException On an unknown channel.
	 */
	private function __construct(
		public readonly ?int $user_id,
		public readonly string $channel,
		public readonly string $label
	) {
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown channel.' );
		}
	}

	/**
	 * A logged-in user.
	 *
	 * @param int    $user_id WordPress user id.
	 * @param string $channel Channel.
	 * @param string $label   Optional context label.
	 */
	public static function user( int $user_id, string $channel, string $label = '' ): self {
		return new self( $user_id, $channel, $label );
	}

	/**
	 * Kwazi itself, e.g. a public form submission or a cron job. Trusted, no user permissions.
	 *
	 * @param string $channel Channel.
	 * @param string $label   Optional context label.
	 */
	public static function system( string $channel, string $label = '' ): self {
		return new self( null, $channel, $label );
	}

	/**
	 * Whether a person does this in Kwazi itself (the app in wp-admin or the staff portal), not
	 * through an API key or an AI agent. Administration needs this (wp.org review
	 * 2026-10-25: no remote administration).
	 */
	public function in_person(): bool {
		return in_array( $this->channel, array( 'app', 'portal' ), true );
	}

	/**
	 * Whether this is a system process rather than a person.
	 */
	public function is_system(): bool {
		return null === $this->user_id;
	}
}
