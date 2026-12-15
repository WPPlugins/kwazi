<?php
/**
 * Integrations → AI assistants (Fase 6f): whether the Abilities API and the MCP Adapter are there,
 * where an assistant connects (Kwazi's own MCP server, with a Kwazi API key: wp.org review 4.7),
 * which roles may connect, what the one-prompt connection needs (docs/specs/ai-koppelen.md), and which
 * Kwazi abilities an assistant may use. Facts of the site, no business rules.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Infrastructure\WordPress\AdminTasks;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status for the AI assistants screen.
 */
final class AiStatus {

	private const ADAPTER = 'mcp-adapter/mcp-adapter.php';

	/**
	 * The status.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_integrations.
	 * @return array<string, mixed>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public static function get( Actor $actor ): array {
		if ( ! user_can( (int) $actor->user_id, Capability::MANAGE_INTEGRATIONS ) ) {
			ForbiddenException::raise( Capability::MANAGE_INTEGRATIONS );
		}
		$file      = WP_PLUGIN_DIR . '/' . self::ADAPTER;
		$installed = file_exists( $file );
		$active    = class_exists( \WP\MCP\Plugin::class );
		$access    = Plugin::services()->api_access()->get( $actor );
		$user      = new \WP_User( (int) $actor->user_id );
		$abilities = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! str_starts_with( $ability->get_name(), 'kwazi/' ) ) {
				continue;
			}
			$abilities[] = array(
				'name'     => $ability->get_name(),
				'label'    => $ability->get_label(),
				'mcp'      => true === ( ( (array) $ability->get_meta_item( 'mcp', array() ) )['public'] ?? false ),
				'readonly' => true === ( ( (array) $ability->get_meta_item( 'annotations', array() ) )['readonly'] ?? false ),
			);
		}
		usort( $abilities, static fn( array $a, array $b ): int => strcmp( $a['label'], $b['label'] ) );
		return array(
			'abilities_api' => function_exists( 'wp_register_ability' ),
			'adapter'       => array(
				'installed'  => $installed,
				'active'     => $active,
				'version'    => $installed ? (string) get_file_data( $file, array( 'Version' => 'Version' ) )['Version'] : null,
				'server_url' => McpServer::url(),
				// Kwazi never installs it: a link for who may, to WordPress' own screen.
				'get_url'    => self::get_url( $installed ),
			),
			'connect_roles' => array_values(
				array_map(
					static fn( string $role ) => array(
						'role' => $role,
						'name' => $access['available'][ $role ] ?? $role,
					),
					$access['roles']
				)
			),
			'abilities'     => $abilities,
			// Administration only a person does in Kwazi itself; an assistant explains the steps.
			'in_person'     => array_map( static fn( string $task ) => (string) AdminTasks::explain( $task )['title'], AdminTasks::KEYS ),
			// Connect with a prompt: whether this person's role may make a Kwazi API key (API & keys).
			'connect'       => array(
				'site'    => home_url(),
				'allowed' => Plugin::services()->api_access()->allows( $user->roles ),
			),
		);
	}

	/**
	 * Where to get or turn on the adapter, for who may; '' otherwise.
	 *
	 * @param bool $installed Installed.
	 */
	private static function get_url( bool $installed ): string {
		if ( $installed ) {
			return current_user_can( 'activate_plugins' ) ? admin_url( 'plugins.php' ) : '';
		}
		return current_user_can( 'install_plugins' ) ? admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) : '';
	}
}
