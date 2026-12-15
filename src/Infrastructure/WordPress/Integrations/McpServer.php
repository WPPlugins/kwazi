<?php
/**
 * Kwazi's own MCP server at /wp-json/kwazi/v1/mcp (wp.org review 4.7, docs/specs/kwazi-api-sleutels.md).
 * An AI assistant connects with a Kwazi API key, which only opens Kwazi's routes, and gets only the
 * Kwazi abilities an assistant may use: no WordPress abilities, no administration. It needs the MCP
 * Adapter plugin; without it nothing is registered.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Infrastructure\WordPress\Rest\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Kwazi MCP server with the MCP Adapter.
 */
final class McpServer {

	public const ID    = 'kwazi';
	public const ROUTE = 'mcp';

	/**
	 * Hooks into the MCP Adapter.
	 */
	public static function register(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The MCP Adapter's own hook.
		add_action( 'mcp_adapter_init', array( self::class, 'create' ) );
	}

	/**
	 * The address an assistant connects to.
	 */
	public static function url(): string {
		return rest_url( Rest::NAMESPACE . '/' . self::ROUTE );
	}

	/**
	 * Creates the server.
	 *
	 * @param object $adapter The MCP Adapter (WP\MCP\Core\McpAdapter).
	 */
	public static function create( object $adapter ): void {
		$transport = '\WP\MCP\Transport\HttpTransport';
		$errors    = '\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler';
		$observe   = '\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler';
		if ( ! method_exists( $adapter, 'create_server' ) || ! class_exists( $transport ) || ! class_exists( $errors ) ) {
			return;
		}
		$adapter->create_server(
			self::ID,
			Rest::NAMESPACE,
			self::ROUTE,
			'Kwazi',
			__( 'Contacts, appointments, forms and more in Kwazi, with the rights of the person whose API key connects.', 'kwazi' ),
			KWAZI_VERSION,
			array( $transport ),
			$errors,
			class_exists( $observe ) ? $observe : null,
			self::tools(),
			array(),
			array(),
			// The transport itself: a signed-in person, never an application password (Rest::allow).
			static fn() => true === Rest::allow( is_user_logged_in(), false )
		);
	}

	/**
	 * The Kwazi abilities an assistant may use (meta mcp.public).
	 *
	 * @return string[]
	 */
	public static function tools(): array {
		$tools = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( str_starts_with( $ability->get_name(), 'kwazi/' ) && true === ( ( (array) $ability->get_meta_item( 'mcp', array() ) )['public'] ?? false ) ) {
				$tools[] = $ability->get_name();
			}
		}
		return $tools;
	}
}
