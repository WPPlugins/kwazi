<?php
/**
 * The actor lacks a capability.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Not allowed.
 */
final class ForbiddenException extends KwaziException {

	/**
	 * Throws because the actor lacks a capability or may not make this specific change.
	 *
	 * @param string $reason Capability name or short reason code.
	 *
	 * @throws self Always.
	 */
	public static function raise( string $reason ): never {
		throw new self( 'You are not allowed to do this.', array( 'reason' => $reason ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Throws unless a person does this in Kwazi itself: administration is never done through an
	 * API key or an AI agent. The task names the manual steps (kwazi/explain-admin-task).
	 *
	 * @param Actor  $actor Actor.
	 * @param string $task  Task key, e.g. invite_staff.
	 *
	 * @throws self When the actor is not a person in Kwazi.
	 */
	public static function unless_in_person( Actor $actor, string $task ): void {
		if ( ! $actor->in_person() ) {
			$details = array(
				'reason' => 'in_person',
				'task'   => $task,
			);
			throw new self( 'You are not allowed to do this.', $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data.
		}
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_forbidden';
	}
}
