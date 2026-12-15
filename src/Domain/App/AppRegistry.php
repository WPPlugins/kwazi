<?php
/**
 * Keeps track of which apps exist and which are switched on.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\App;

use InvalidArgumentException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of all apps and their on/off state.
 */
final class AppRegistry {

	/**
	 * Registered apps by id.
	 *
	 * @var array<string, AppDefinition>
	 */
	private array $apps = array();

	/**
	 * Apps are on unless listed here, so a newly installed app works right away.
	 *
	 * @param string[] $disabled_ids Ids the site owner switched off.
	 */
	public function __construct( private readonly array $disabled_ids = array() ) {
	}

	/**
	 * Adds an app.
	 *
	 * @param AppDefinition $app App to add.
	 *
	 * @throws InvalidArgumentException When an app with the same id exists.
	 */
	public function register( AppDefinition $app ): void {
		if ( isset( $this->apps[ $app->id ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer-facing message, never printed to the browser; Domain may not call esc_html() (B13).
			throw new InvalidArgumentException( "App '{$app->id}' is already registered." );
		}
		$this->apps[ $app->id ] = $app;
	}

	/**
	 * All registered apps, in registration order.
	 *
	 * @return array<string, AppDefinition>
	 */
	public function all(): array {
		return $this->apps;
	}

	/**
	 * Whether an app exists and is switched on.
	 *
	 * @param string $id App id.
	 */
	public function is_enabled( string $id ): bool {
		if ( ! isset( $this->apps[ $id ] ) ) {
			return false;
		}
		return $this->apps[ $id ]->always_on || ! in_array( $id, $this->disabled_ids, true );
	}
}
