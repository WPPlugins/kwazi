<?php
/**
 * Wires Kwazi into WordPress.
 *
 * @package Kwazi
 */

namespace Kwazi;

use Kwazi\Domain\App\AppDefinition;
use Kwazi\Domain\App\AppRegistry;
use Kwazi\Infrastructure\WordPress\Abilities\Abilities;
use Kwazi\Infrastructure\WordPress\Admin\AdminApp;
use Kwazi\Infrastructure\WordPress\Admin\DeactivateFeedback;
use Kwazi\Infrastructure\WordPress\AppGate;
use Kwazi\Infrastructure\WordPress\BookingPages;
use Kwazi\Infrastructure\WordPress\Frontend\BookingWidget;
use Kwazi\Infrastructure\WordPress\Integrations\AuditTrail;
use Kwazi\Infrastructure\WordPress\Integrations\ClaimMail;
use Kwazi\Infrastructure\WordPress\Integrations\PublicEvents;
use Kwazi\Infrastructure\WordPress\Integrations\WpWebhookTransport;
use Kwazi\Infrastructure\WordPress\Frontend\FormEmbeds;
use Kwazi\Infrastructure\WordPress\Install\Installer;
use Kwazi\Infrastructure\WordPress\Install\Schema;
use Kwazi\Infrastructure\WordPress\ImportRunner;
use Kwazi\Infrastructure\WordPress\Maintenance;
use Kwazi\Infrastructure\WordPress\InvitationPage;
use Kwazi\Infrastructure\WordPress\MarketingPages;
use Kwazi\Infrastructure\WordPress\Persistence\WpFormRepository;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\WpPagePublisher;
use Kwazi\Infrastructure\WordPress\WpStaffAccounts;
use Kwazi\Infrastructure\WordPress\FormPreview;
use Kwazi\Infrastructure\WordPress\Portal\Access;
use Kwazi\Infrastructure\WordPress\Portal\Idle;
use Kwazi\Infrastructure\WordPress\Portal\LoginScreen;
use Kwazi\Infrastructure\WordPress\Portal\LoginThrottle;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Infrastructure\WordPress\WpPrivacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entry point after WordPress has loaded the plugin.
 */
final class Plugin {

	public const DISABLED_APPS_OPTION = 'kwazi_disabled_apps';

	/**
	 * Built once per request.
	 *
	 * @var AppRegistry|null
	 */
	private static ?AppRegistry $apps = null;

	/**
	 * Built on first use.
	 *
	 * @var Services|null
	 */
	private static ?Services $services = null;

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot(): void {
		Installer::maybe_upgrade();
		Schema::register();
		( new AdminApp() )->register();
		DeactivateFeedback::register();
		Rest::register();
		AppGate::register();
		Abilities::register();
		ImportRunner::register();
		Maintenance::register();
		add_action( 'init', array( WpFormRepository::class, 'register_post_type' ) );
		WpPrivacy::register();
		MarketingPages::register();
		InvitationPage::register();
		FormEmbeds::register();
		\Kwazi\Infrastructure\WordPress\Frontend\Attribution::register();
		BookingWidget::register();
		PublicEvents::register();
		WpWebhookTransport::register();
		AuditTrail::register();
		\Kwazi\Infrastructure\WordPress\Integrations\McpServer::register();
		ClaimMail::register();
		BookingPages::register();
		WpPagePublisher::register();
		WpStaffAccounts::register();
		FormPreview::register();
		Portal::register();
		Access::register();
		LoginThrottle::register();
		LoginScreen::register();
		Idle::register();
	}

	/**
	 * Domain services wired to WordPress.
	 */
	public static function services(): Services {
		return self::$services ??= new Services();
	}

	/**
	 * Forgets the apps, so the next call reads which are on again (after a change).
	 */
	public static function reset_apps(): void {
		self::$apps = null;
	}

	/**
	 * Built-in apps plus every app that hooks into kwazi_register_apps.
	 */
	public static function apps(): AppRegistry {
		if ( null === self::$apps ) {
			$registry = new AppRegistry( (array) get_option( self::DISABLED_APPS_OPTION, array() ) );
			$registry->register( new AppDefinition( 'contacts', __( 'Contacts', 'kwazi' ), true, __( 'Everyone you work with, with notes, history, tags and your own fields. Import and export included.', 'kwazi' ) ) );
			$registry->register( new AppDefinition( 'forms', __( 'Forms', 'kwazi' ), false, __( 'Forms on your website that add people to your contacts. You see every submission in Kwazi.', 'kwazi' ) ) );
			$registry->register( new AppDefinition( 'booking', __( 'Booking', 'kwazi' ), false, __( 'Let people book appointments online, with your services, opening hours, a team calendar and reminder emails.', 'kwazi' ) ) );

			/**
			 * Lets other plugins register a Kwazi app.
			 *
			 * @param AppRegistry $registry Call $registry->register( new AppDefinition( ... ) ).
			 */
			do_action( 'kwazi_register_apps', $registry );
			self::$apps = $registry;
		}
		return self::$apps;
	}
}
