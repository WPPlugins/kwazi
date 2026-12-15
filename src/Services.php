<?php
/**
 * Builds the domain services with their WordPress adapters, once per request.
 *
 * @package Kwazi
 */

namespace Kwazi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Audit\AuditService;
use Kwazi\Domain\Booking\AppointmentService;
use Kwazi\Domain\Booking\BookingFormUse;
use Kwazi\Domain\Booking\BookingNotifier;
use Kwazi\Domain\Booking\Clients;
use Kwazi\Domain\Booking\BookingSettings;
use Kwazi\Domain\Booking\BookingSetup;
use Kwazi\Domain\Booking\PublicBooking;
use Kwazi\Domain\Booking\Reservations;
use Kwazi\Domain\Booking\ScheduleService;
use Kwazi\Domain\Booking\ServiceCatalog;
use Kwazi\Domain\Booking\WidgetEmbed;
use Kwazi\Domain\Contact\ContactExporter;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Form\FormService;
use Kwazi\Domain\Form\FormStyleService;
use Kwazi\Domain\Import\ImportService;
use Kwazi\Domain\Integration\ApiAccessService;
use Kwazi\Domain\Integration\ApiKeyService;
use Kwazi\Domain\Integration\EventCatalog;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Domain\Marketing\MarketingService;
use Kwazi\Domain\Organization\OrganizationExporter;
use Kwazi\Domain\Organization\OrganizationService;
use Kwazi\Domain\Overview\OverviewService;
use Kwazi\Domain\Portal\PortalSettingsService;
use Kwazi\Domain\Privacy\PrivacyService;
use Kwazi\Domain\Role\RoleService;
use Kwazi\Domain\App\AppService;
use Kwazi\Domain\Settings\GeneralSettingsService;
use Kwazi\Domain\Setup\SetupService;
use Kwazi\Domain\Privacy\PrivacySettingsService;
use Kwazi\Domain\Support\SupportService;
use Kwazi\Domain\Telemetry\TelemetryService;
use Kwazi\Domain\Shared\EmailHasher;
use Kwazi\Domain\Submission\SubmissionService;
use Kwazi\Infrastructure\WordPress\HashKey;
use Kwazi\Infrastructure\WordPress\Integrations\SodiumSecretBox;
use Kwazi\Infrastructure\WordPress\Integrations\WpApiAccess;
use Kwazi\Infrastructure\WordPress\Integrations\WpKeyOwners;
use Kwazi\Infrastructure\WordPress\Integrations\WpUrlGuard;
use Kwazi\Infrastructure\WordPress\Integrations\WpWebhookNotifier;
use Kwazi\Infrastructure\WordPress\Integrations\WpWebhookTransport;
use Kwazi\Infrastructure\WordPress\Persistence\WpActivityLog;
use Kwazi\Infrastructure\WordPress\Persistence\WpTransactions;
use Kwazi\Infrastructure\WordPress\Persistence\WpAppointmentRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpApiKeyStore;
use Kwazi\Infrastructure\WordPress\Persistence\WpInvitationStore;
use Kwazi\Infrastructure\WordPress\Persistence\WpAuditStore;
use Kwazi\Infrastructure\WordPress\Persistence\WpBookingLock;
use Kwazi\Infrastructure\WordPress\Persistence\WpBookingSettingsStore;
use Kwazi\Infrastructure\WordPress\Persistence\WpContactRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpFieldRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpFormRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpFormStyleStore;
use Kwazi\Infrastructure\WordPress\Persistence\WpImportRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpMarketingRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpOrganizationRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpScheduleRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpServiceRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpSubmissionRepository;
use Kwazi\Infrastructure\WordPress\Persistence\WpWebhookStore;
use Kwazi\Infrastructure\WordPress\Portal\WpPortal;
use Kwazi\Infrastructure\WordPress\WpRateLimiter;
use Kwazi\Infrastructure\WordPress\WpRoles;
use Kwazi\Infrastructure\WordPress\WpApps;
use Kwazi\Infrastructure\WordPress\WpGeneralSettings;
use Kwazi\Infrastructure\WordPress\WpSetup;
use Kwazi\Infrastructure\WordPress\Telemetry\WpTelemetry;
use Kwazi\Infrastructure\WordPress\Telemetry\WpUsage;
use Kwazi\Infrastructure\WordPress\Telemetry\WpTelemetryChannel;
use Kwazi\Infrastructure\WordPress\WpPrivacySettings;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Infrastructure\WordPress\WpBookingMailer;
use Kwazi\Infrastructure\WordPress\WpEvents;
use Kwazi\Infrastructure\WordPress\WpFormTemplates;
use Kwazi\Infrastructure\WordPress\WpMarketingMailer;
use Kwazi\Infrastructure\WordPress\WpPagePublisher;
use Kwazi\Infrastructure\WordPress\WpPermissions;
use Kwazi\Infrastructure\WordPress\WpStaffAccounts;
use Kwazi\Infrastructure\WordPress\WpSubmissionMailer;

/**
 * Service container. Admin screens, REST and abilities all get their services here.
 */
final class Services {

	private WpPermissions $permissions;
	private WpEvents $events;
	private ?ActivityLog $activities            = null;
	private ?FieldService $fields               = null;
	private ?ContactService $contacts           = null;
	private ?OrganizationService $organizations = null;
	private ?ImportService $imports             = null;
	private ?FormService $forms                 = null;
	private ?SubmissionService $submissions     = null;
	private ?MarketingService $marketing        = null;
	private ?ServiceCatalog $booking_services   = null;

	/**
	 * Creates the shared adapters.
	 */
	public function __construct() {
		$this->permissions = new WpPermissions();
		$this->events      = new WpEvents();
	}

	/**
	 * Timeline store.
	 */
	public function activities(): ActivityLog {
		return $this->activities ??= new WpActivityLog();
	}

	/**
	 * Field library.
	 */
	public function fields(): FieldService {
		return $this->fields ??= new FieldService( new WpFieldRepository(), $this->permissions, $this->events, new WpFormRepository() );
	}

	/**
	 * Contacts.
	 */
	public function contacts(): ContactService {
		return $this->contacts ??= new ContactService( new WpContactRepository(), $this->fields(), $this->activities(), $this->permissions, $this->events, new WpMarketingRepository(), $this->hasher(), new WpTransactions() );
	}

	/**
	 * Organizations.
	 */
	public function organizations(): OrganizationService {
		return $this->organizations ??= new OrganizationService( new WpOrganizationRepository(), $this->contacts(), $this->fields(), $this->activities(), $this->permissions, $this->events, new WpTransactions() );
	}

	/**
	 * CSV import. The country decides how local phone numbers become international.
	 */
	public function imports(): ImportService {
		return $this->imports ??= new ImportService( new WpImportRepository(), $this->contacts(), $this->fields(), $this->permissions, $this->events, $this->country() );
	}

	/**
	 * CSV export.
	 */
	public function exporter(): ContactExporter {
		return new ContactExporter( $this->contacts(), $this->fields(), $this->permissions, $this->events );
	}

	/**
	 * Organization export.
	 */
	public function organization_exporter(): OrganizationExporter {
		return new OrganizationExporter( $this->organizations(), $this->fields(), $this->permissions, $this->events );
	}

	/**
	 * Personal data requests.
	 */
	public function privacy(): PrivacyService {
		return new PrivacyService( new WpContactRepository(), new WpOrganizationRepository(), $this->fields(), $this->activities(), new WpImportRepository(), new WpSubmissionRepository(), $this->permissions, $this->events, new WpMarketingRepository(), $this->hasher(), new WpAppointmentRepository(), new WpWebhookStore(), new WpAuditStore() );
	}

	/**
	 * Forms.
	 */
	public function forms(): FormService {
		return $this->forms ??= new FormService( new WpFormRepository(), $this->fields(), $this->permissions, $this->events, (string) wp_parse_url( home_url(), PHP_URL_HOST ), new WpPagePublisher(), new WpFormTemplates(), new BookingFormUse( new WpServiceRepository(), new WpBookingSettingsStore() ) );
	}

	/**
	 * Form submissions.
	 */
	public function submissions(): SubmissionService {
		return $this->submissions ??= new SubmissionService(
			new WpSubmissionRepository(),
			new WpFormRepository(),
			$this->contacts(),
			new WpContactRepository(),
			$this->organizations(),
			new WpOrganizationRepository(),
			$this->fields(),
			$this->activities(),
			$this->permissions,
			$this->events,
			$this->marketing(),
			new WpSubmissionMailer(),
			$this->form_secret(),
			$this->country(),
			static fn(): bool => Plugin::apps()->is_enabled( 'forms' )
		);
	}

	/**
	 * Marketing consent (double opt-in) and unsubscribing.
	 */
	public function marketing(): MarketingService {
		return $this->marketing ??= new MarketingService(
			$this->contacts(),
			new WpContactRepository(),
			new WpMarketingRepository(),
			new WpMarketingMailer(),
			$this->activities(),
			$this->permissions,
			$this->events,
			$this->hasher(),
			$this->hash_key(),
			/* translators: %s: site name */
			sprintf( __( 'I want to receive news and offers from %s by email.', 'kwazi' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) )
		);
	}

	/**
	 * Bookable services.
	 */
	public function booking_services(): ServiceCatalog {
		return $this->booking_services ??= new ServiceCatalog( new WpServiceRepository(), $this->permissions, $this->events, new WpFormRepository(), new WpBookingSettingsStore() );
	}

	/**
	 * Booking settings and business details.
	 */
	public function booking_setup(): BookingSetup {
		return new BookingSetup( new WpBookingSettingsStore(), new WpFormRepository(), $this->forms(), $this->permissions, $this->events );
	}

	/**
	 * Working hours, time off, closures and meeting links.
	 */
	public function schedules(): ScheduleService {
		return new ScheduleService( new WpScheduleRepository(), new WpServiceRepository(), new Team(), $this->permissions, $this->events, new WpStaffAccounts(), new WpAppointmentRepository(), wp_timezone(), new WpInvitationStore() );
	}

	/**
	 * Free times and appointments by the team, in the time zone of the site.
	 */
	public function appointments(): AppointmentService {
		// Not kept: settings and time zone are read fresh, so a change applies at once.
		return new AppointmentService(
			new WpAppointmentRepository(),
			new WpServiceRepository(),
			$this->schedules(),
			$this->contacts(),
			new WpContactRepository(),
			$this->activities(),
			$this->permissions,
			$this->events,
			$this->reservations(),
			$this->notifier(),
			$this->booking_settings(),
			$this->clients()
		);
	}

	/**
	 * Booking by visitors.
	 */
	public function public_booking(): PublicBooking {
		return new PublicBooking(
			new WpServiceRepository(),
			new WpAppointmentRepository(),
			$this->appointments(),
			$this->reservations(),
			$this->submissions(),
			new WpContactRepository(),
			$this->booking_setup(),
			$this->notifier(),
			new Team(),
			$this->booking_settings(),
			new WpRateLimiter()
		);
	}

	/**
	 * Site style of forms and the booking widget.
	 */
	public function form_style(): FormStyleService {
		return new FormStyleService( new WpFormStyleStore(), $this->permissions, $this->events );
	}

	/**
	 * Who may use the Kwazi API with a Kwazi API key (Fase 4d, wp.org review 4.7).
	 */
	public function portal_settings(): PortalSettingsService {
		$wp = new WpPortal();
		return new PortalSettingsService( $wp, $wp, $this->permissions, $this->events );
	}

	/**
	 * Which roles may use Kwazi's API.
	 */
	public function api_access(): ApiAccessService {
		$wp = new WpApiAccess();
		return new ApiAccessService( $wp, $wp, $this->permissions, $this->events );
	}

	/**
	 * Kwazi's own API keys (wp.org review 4.7).
	 */
	public function api_keys(): ApiKeyService {
		return new ApiKeyService( new WpApiKeyStore(), new WpKeyOwners(), $this->api_access(), $this->permissions, $this->events );
	}

	/**
	 * The audit log (Fase 4c).
	 */
	public function audit(): AuditService {
		return new AuditService( new WpAuditStore(), $this->permissions, $this->events );
	}

	/**
	 * Webhooks (Fase 4b), for the public events of the apps that are on.
	 */
	public function webhooks(): WebhookService {
		return new WebhookService( new WpWebhookStore(), new SodiumSecretBox(), new WpUrlGuard(), new WpWebhookTransport(), new WpWebhookNotifier(), $this->permissions, $this->events, EventCatalog::available( Plugin::apps() ), new WpRateLimiter() );
	}

	/**
	 * The overview screen.
	 */
	public function overview(): OverviewService {
		return new OverviewService( $this->appointments(), $this->contacts(), $this->submissions(), $this->booking_services(), wp_timezone(), Plugin::apps()->is_enabled( 'booking' ), Plugin::apps()->is_enabled( 'forms' ) );
	}

	/**
	 * The setup guide.
	 */
	public function setup(): SetupService {
		return new SetupService( new WpSetup(), $this->permissions );
	}

	/**
	 * What may be shared with Kwazi.
	 */
	public function telemetry(): TelemetryService {
		return new TelemetryService( new WpTelemetry(), new WpUsage(), new WpTelemetryChannel(), $this->permissions, $this->events );
	}

	/**
	 * Help & support: questions and bugs to Kwazi.
	 */
	public function support(): SupportService {
		return new SupportService( new WpUsage(), new WpTelemetryChannel(), $this->permissions, $this->events );
	}

	/**
	 * Settings → Privacy & data.
	 */
	public function privacy_settings(): PrivacySettingsService {
		return new PrivacySettingsService( new WpPrivacySettings(), $this->permissions, $this->events );
	}

	/**
	 * Settings → General.
	 */
	public function general_settings(): GeneralSettingsService {
		return new GeneralSettingsService( new WpGeneralSettings(), $this->booking_setup(), $this->permissions, $this->events );
	}

	/**
	 * Apps: which are on.
	 */
	public function apps(): AppService {
		return new AppService( Plugin::apps(), new WpApps(), $this->permissions, $this->events );
	}

	/**
	 * Roles & visibility.
	 */
	public function roles(): RoleService {
		return new RoleService( new WpRoles(), $this->permissions, $this->events );
	}

	/**
	 * Embed codes of the booking widget.
	 */
	public function widget_embed(): WidgetEmbed {
		return new WidgetEmbed( new WpServiceRepository(), new WpPagePublisher(), $this->permissions, $this->events, $this->portal_settings() );
	}

	/**
	 * Free times and the lock against double booking.
	 */
	private function reservations(): Reservations {
		return new Reservations( new WpAppointmentRepository(), $this->schedules(), new WpBookingLock(), $this->booking_settings(), wp_timezone() );
	}

	/**
	 * Booking mails.
	 */
	private function notifier(): BookingNotifier {
		return new BookingNotifier( new WpContactRepository(), new Team(), new WpBookingMailer(), $this->booking_setup(), $this->booking_settings(), $this->clients(), new WpScheduleRepository() );
	}

	/**
	 * The client of an appointment as the reader may see it.
	 */
	private function clients(): Clients {
		return new Clients( new WpContactRepository(), new WpSubmissionRepository(), $this->permissions );
	}

	/**
	 * Booking settings as stored now.
	 */
	private function booking_settings(): BookingSettings {
		return BookingSettings::from( get_option( 'kwazi_booking' ) );
	}

	/**
	 * Email hashes for the marketing blocklist.
	 */
	public function hasher(): EmailHasher {
		return new EmailHasher( $this->hash_key() );
	}

	/**
	 * Secret key for email hashes and unsubscribe links.
	 */
	private function hash_key(): string {
		return HashKey::get();
	}

	/**
	 * Secret for the time tokens in forms; derived from the site's salts, never stored or shown.
	 */
	public function form_secret(): string {
		return hash_hmac( 'sha256', 'kwazi-form-token', wp_salt( 'auth' ) );
	}

	/**
	 * Country of the business, for phone numbers.
	 */
	private function country(): string {
		return ( new Infrastructure\WordPress\WpGeneralSettings() )->country();
	}
}
