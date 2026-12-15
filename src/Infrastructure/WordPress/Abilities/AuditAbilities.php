<?php
/**
 * Audit log abilities (Fase 4c, B11): read and export only.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class AuditAbilities {

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$filters = array(
			// Empty is no filter, as for action.
			'channel' => array(
				'type'        => 'string',
				'enum'        => array_merge( Actor::CHANNELS, array( '' ) ),
				'description' => 'Empty for every channel.',
			),
			'action'  => array(
				'type'        => 'string',
				'maxLength'   => 60,
				'description' => 'Dotted action, e.g. contact.created or contacts.exported.',
			),
		);
		return array(
			'kwazi/find-audit-entries' => array(
				'label'       => __( 'Find audit log entries', 'kwazi' ),
				'description' => __( 'Lists the audit log, newest first: who did what through which channel (app, API key, AI agent, system), with the key or agent by name. Kept 12 months. Returns at most `limit` items and a `next_cursor`.', 'kwazi' ),
				'capability'  => Capability::MANAGE_INTEGRATIONS,
				'kind'        => 'read',
				'input'       => S::input(
					$filters + array(
						'limit'  => S::limit(),
						'cursor' => S::string( 64 ),
					)
				),
				'output'      => S::page( S::audit_entry() ),
				'run'         => static fn( array $in, Actor $actor ) => Json::page( Plugin::services()->audit()->find( $actor, $in ), array( Json::class, 'audit_entry' ) ),
			),
			'kwazi/export-audit-log'   => array(
				'label'       => __( 'Export the audit log', 'kwazi' ),
				'description' => __( 'Exports the audit log as CSV text (UTF-8, header row first), optionally for one channel or action. The export itself is recorded in the audit log.', 'kwazi' ),
				'capability'  => Capability::MANAGE_INTEGRATIONS,
				'kind'        => 'read',
				'input'       => S::input( $filters ),
				'output'      => S::object( array( 'csv' => S::string() ) ),
				'run'         => static fn( array $in, Actor $actor ) => array( 'csv' => Plugin::services()->audit()->export( $actor, $in ) ),
			),
		);
	}
}
