<?php
/**
 * The single "Kwazi" admin menu. Every shortcut opens the same React app on a different route.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Admin;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Portal\TwoFactor;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Kwazi menu and loads the React app on its screens.
 */
final class AdminApp {

	public const SLUG = 'kwazi';

	/**
	 * The Kwazi "k" from .wordpress-org/icon.svg, one colour so WordPress paints it in the menu colours.
	 */
	public const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjE1MCAxNTAgOTAwIDkwMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0zMTggMjA0SDQ2MlY2MDJMMzc5IDY5NUw0NjIgNzg2Vjk5NkgzMThaIi8+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik02NzMgNDI0SDg1M0w2MDcgNjk3TDg4MiA5OTZINzA1TDQzMCA2OTVaIi8+PC9zdmc+';

	/**
	 * Route => app that must be enabled for the shortcut to show (null = always).
	 */
	private const ROUTES = array(
		'dashboard' => null,
		'contacts'  => 'contacts',
		'calendar'  => 'booking',
		'forms'     => 'forms',
		'settings'  => null,
		'support'   => null,
	);

	/**
	 * Hook suffixes of our own screens, so assets load nowhere else.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Kwazi menu and its shortcuts.
	 */
	public function add_menu(): void {
		$this->hooks[] = add_menu_page(
			__( 'Kwazi', 'kwazi' ),
			__( 'Kwazi', 'kwazi' ),
			Capability::VIEW_CONTACTS,
			self::SLUG,
			array( $this, 'render' ),
			self::MENU_ICON,
			26
		);

		$labels = array(
			'dashboard' => __( 'Dashboard', 'kwazi' ),
			'contacts'  => \Kwazi\Infrastructure\WordPress\Terminology::get()['contacts'],
			'calendar'  => __( 'Calendar', 'kwazi' ),
			'forms'     => __( 'Forms', 'kwazi' ),
			'settings'  => __( 'Settings', 'kwazi' ),
			'support'   => __( 'Help & support', 'kwazi' ),
		);
		foreach ( self::ROUTES as $route => $app ) {
			if ( null !== $app && ! Plugin::apps()->is_enabled( $app ) ) {
				continue;
			}
			$capability    = 'settings' === $route ? Capability::MANAGE_CRM : Capability::VIEW_CONTACTS;
			$this->hooks[] = add_submenu_page( self::SLUG, $labels[ $route ], $labels[ $route ], $capability, $this->page_slug( $route ), array( $this, 'render' ) );
		}
	}

	/**
	 * Prints the element the React app mounts on.
	 */
	public function render(): void {
		if ( TwoFactor::blocks( wp_get_current_user() ) ) {
			\Kwazi\Infrastructure\WordPress\PageHtml::print( TwoFactor::setup_message() );
			return;
		}
		echo '<div id="kwazi-app" class="kwazi-app"></div>';
	}

	/**
	 * Loads the app on Kwazi screens only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) || TwoFactor::blocks( wp_get_current_user() ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing, no state change.
		self::assets( self::SLUG === $page ? 'dashboard' : substr( $page, strlen( self::SLUG ) + 1 ) );
	}

	/**
	 * Enqueues the app with its styles and configuration; wp-admin and the portal share it.
	 *
	 * @param string $route Start route (the hash in the URL wins).
	 * @return string[] Handles of the styles it needs.
	 */
	public static function assets( string $route ): array {
		$asset_file = KWAZI_DIR . '/build/index.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			// Not built yet: run `npm run build`.
			return array();
		}
		$asset = require $asset_file;

		wp_enqueue_script( 'kwazi-admin', plugins_url( 'build/index.js', KWAZI_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'kwazi-admin', 'kwazi' );
		// Its own version: a change in the styles only must reach the browser too.
		wp_enqueue_style( 'kwazi-admin', plugins_url( 'build/index.css', KWAZI_FILE ), array( 'wp-components' ), (string) filemtime( KWAZI_DIR . '/build/index.css' ) );
		wp_style_add_data( 'kwazi-admin', 'rtl', 'replace' );
		// The website styles of forms and the booking widget (which loads form.css too) and the
		// bundled fonts, for the live previews (V9, V12); a font file only downloads when used.
		wp_enqueue_style( 'kwazi-booking' );
		foreach ( array_keys( \Kwazi\Domain\Form\FormStyle::KWAZI_FONTS ) as $font ) {
			wp_enqueue_style( 'kwazi-font-' . $font );
		}

		$apps = array();
		foreach ( Plugin::apps()->all() as $id => $app ) {
			$apps[] = array(
				'id'      => $id,
				'name'    => $app->name,
				'enabled' => Plugin::apps()->is_enabled( $id ),
			);
		}

		wp_add_inline_script(
			'kwazi-admin',
			'window.kwaziAdmin = ' . wp_json_encode(
				array(
					'route'          => array_key_exists( $route, self::ROUTES ) ? $route : 'dashboard',
					'apps'           => $apps,
					'terms'          => \Kwazi\Infrastructure\WordPress\Terminology::get(),
					'currency'       => ( new \Kwazi\Infrastructure\WordPress\WpGeneralSettings() )->currency(),
					// The setup guide, for who manages Kwazi: opens by itself until done or skipped.
					'setup'          => current_user_can( Capability::MANAGE_CRM ) ? ( new \Kwazi\Infrastructure\WordPress\WpSetup() )->state() : null,
					// Settings → General of WordPress (time zone, week start), for who may change them.
					'wpSettings'     => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php' ) : '',
					// WordPress' tools for requests from people (Settings → Privacy & data).
					'privacyTools'   => current_user_can( 'export_others_personal_data' ) ? admin_url( 'export-personal-data.php' ) : '',
					'version'        => KWAZI_VERSION,
					// A zone every browser's Intl knows, also for a site set to a fixed UTC offset.
					'timeZone'       => \Kwazi\Infrastructure\WordPress\Frontend\BookingWidget::timezone()['timezone'],
					// Date and time formats of Settings → General of WordPress.
					'dateFormat'     => (string) get_option( 'date_format', 'F j, Y' ),
					'timeFormat'     => (string) get_option( 'time_format', 'g:i a' ),
					// Countries for phone numbers (ISO => [ code, trunk 0 ]) and the default of the business.
					'phoneCountries' => \Kwazi\Domain\Shared\PhoneNumber::COUNTRIES,
					'defaultCountry' => ( new \Kwazi\Infrastructure\WordPress\WpGeneralSettings() )->country(),
					// Fonts of the theme, for the style of forms (V11).
					'themeFonts'     => \Kwazi\Infrastructure\WordPress\Frontend\ThemeFonts::all(),
					// Font stacks and the preview link, for the live preview of forms (V9).
					'fontStacks'     => \Kwazi\Domain\Form\FormStyle::SYSTEM_FONTS + array_combine(
						array_map( static fn( string $font ) => 'kwazi:' . $font, array_keys( \Kwazi\Domain\Form\FormStyle::KWAZI_FONTS ) ),
						\Kwazi\Domain\Form\FormStyle::KWAZI_FONTS
					),
					// Integrations → API & keys: the base address of the API.
					'api'            => array(
						'base' => rest_url( \Kwazi\Infrastructure\WordPress\Rest\Rest::NAMESPACE ),
					),
					'previewUrl'     => current_user_can( \Kwazi\Domain\Shared\Capability::MANAGE_FORMS ) ? \Kwazi\Infrastructure\WordPress\FormPreview::url( 0 ) : '',
					'user'           => array(
						'id'    => get_current_user_id(),
						'name'  => wp_get_current_user()->display_name,
						// Help & support: where Kwazi replies, unless the person types another address.
						'email' => wp_get_current_user()->user_email,
					),
					// The same list as GET /team, with the same right: saves a request on every screen.
					'team'           => current_user_can( Capability::VIEW_CONTACTS ) ? \Kwazi\Infrastructure\WordPress\Team::members() : array(),
					// UI hints only: every request is checked again by the services.
					'can'            => array(
						'view'         => current_user_can( Capability::VIEW_CONTACTS ),
						'edit'         => current_user_can( Capability::EDIT_CONTACTS ),
						'delete'       => current_user_can( Capability::DELETE_CONTACTS ),
						'import'       => current_user_can( Capability::IMPORT_CONTACTS ),
						'export'       => current_user_can( Capability::EXPORT_CONTACTS ),
						'manage'       => current_user_can( Capability::MANAGE_CRM ),
						'forms'        => current_user_can( Capability::MANAGE_FORMS ),
						'bookings'     => current_user_can( Capability::MANAGE_BOOKINGS ),
						'integrations' => current_user_can( Capability::MANAGE_INTEGRATIONS ),
						// Inviting makes a WordPress account: only with WordPress' create_users.
						'invite'       => current_user_can( Capability::MANAGE_CRM ) && current_user_can( 'create_users' ),
						// A Kwazi admin reads the rights of the roles; changing them needs WordPress' promote_users.
						'roles'        => current_user_can( Capability::MANAGE_CRM ) && ( current_user_can( 'promote_users' ) || in_array( \Kwazi\Infrastructure\WordPress\Install\Capabilities::MANAGER_ROLE, (array) wp_get_current_user()->roles, true ) ),
						// Putting the booking widget on a page of the website (a Kwazi admin has no WordPress rights).
						'pages'        => current_user_can( 'edit_pages' ),
					),
				)
			) . ';',
			'before'
		);
		return array_merge( array( 'kwazi-admin', 'kwazi-booking' ), array_map( static fn( string $font ) => 'kwazi-font-' . $font, array_keys( \Kwazi\Domain\Form\FormStyle::KWAZI_FONTS ) ) );
	}

	/**
	 * Admin page slug for a route.
	 *
	 * @param string $route Route name.
	 */
	private function page_slug( string $route ): string {
		return 'dashboard' === $route ? self::SLUG : self::SLUG . '-' . $route;
	}
}
