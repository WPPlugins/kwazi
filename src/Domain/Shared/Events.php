<?php
/**
 * Port: domain events (WordPress actions today, webhooks listen to them in Fase 4).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publishes something that happened.
 */
interface Events {

	/**
	 * Publishes an event such as "contact_created".
	 *
	 * @param string  $name    Event name without prefix.
	 * @param mixed[] $payload Positional arguments for listeners.
	 */
	public function dispatch( string $name, array $payload ): void;
}
