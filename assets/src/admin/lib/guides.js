/**
 * Help articles of Help & support (docs/specs/support.md; Boyd, 2026-10-16: in the plugin, one page
 * per guide with screenshots, so people find the answer themselves). Labels in the steps are the
 * exact words on the screens; change them together. Screenshots come from npm run guides:shots.
 *
 * A step: { text, shot?, mark?, code?, tip?, links? }. shot is a screenshot id, mark the element on it
 * that gets a frame with the step's number, code something to copy, tip extra advice, links help
 * pages of other apps ({ label, url }, https only; they open in a new tab).
 */
import { __, sprintf } from '@wordpress/i18n';
import config, { appOn } from './config';

/**
 * Topics, in the order of the overview.
 *
 * @return {Object<string, string>} Topic id → name.
 */
export const topics = () => ( {
	contacts: config.terms.contacts,
	forms: __( 'Forms', 'kwazi' ),
	website: __( 'Your website', 'kwazi' ),
	booking: __( 'Booking', 'kwazi' ),
	team: __( 'Team and access', 'kwazi' ),
	connect: __( 'Other apps', 'kwazi' ),
} );

/**
 * The articles this person can follow: only for apps that are on and things they may do.
 *
 * @return {Array<Object>} Articles: id, topic, title, summary, cover, link, linkLabel, steps.
 */
export function guides() {
	const { contacts, services } = config.terms;
	// Articles about forms or booking only for who may set them up.
	const forms = appOn( 'forms' ) && config.can.forms;
	const booking = appOn( 'booking' ) && config.can.manage;
	// Articles about the daily work, for everyone who does it (team members too).
	const appointments = appOn( 'booking' ) && config.can.bookings;
	return [
		{
			id: 'import-contacts',
			topic: 'contacts',
			show: config.can.import,
			title: __( 'Import your contact list', 'kwazi' ),
			summary: __(
				'Bring the contacts you already have into Kwazi from Excel, Google Sheets or another program, without creating doubles.',
				'kwazi'
			),
			cover: 'import-map',
			link: 'contacts/import',
			linkLabel: __( 'Import contacts', 'kwazi' ),
			steps: [
				{
					text: __(
						'Save your list as a CSV file. In Excel: File → Save As → “CSV UTF-8”. In Google Sheets: File → Download → “Comma-separated values”. Put the column names (First name, Email…) in the first row, one person per row.',
						'kwazi'
					),
					tip: __(
						'The file can be up to 5 MB, which is tens of thousands of contacts. Columns may be in any order, separated by commas or semicolons.',
						'kwazi'
					),
				},
				{
					text: sprintf(
						/* translators: %s: the word for contacts, e.g. Contacts */
						__( 'Go to %s and choose “Import CSV”.', 'kwazi' ),
						contacts
					),
					shot: 'contacts-list',
					mark: 'import',
				},
				{
					text: __(
						'Choose “Choose a CSV file” and pick your file. Kwazi reads it right away.',
						'kwazi'
					),
					shot: 'import-file',
					mark: 'file',
				},
				{
					text: __(
						'Check under “Save as” where each column goes. When the column names are clear, Kwazi has already chosen for you. Columns you don’t need: “— Don’t import —”. You can also save a column in a field of your own.',
						'kwazi'
					),
					shot: 'import-map',
					mark: 'saveas',
				},
				{
					text: __(
						'The examples next to each column show the first rows of your file, so you can see whether it fits. Then choose “Next”.',
						'kwazi'
					),
					shot: 'import-map',
					mark: 'next',
				},
				{
					text: __(
						'Choose what happens when someone with the same email address is already in Kwazi. “Only fill in what’s missing” never overwrites what you have: the safe choice.',
						'kwazi'
					),
					shot: 'import-existing',
					mark: 'choices',
				},
				{
					text: __(
						'Optional: add a tag to every imported contact, for example the name of the event where you met them. You can then find them all at once.',
						'kwazi'
					),
					shot: 'import-existing',
					mark: 'tag',
				},
				{
					text: __(
						'Choose “Import”: the button shows how many rows go in. You can leave the page while it runs.',
						'kwazi'
					),
					shot: 'import-existing',
					mark: 'import',
				},
				{
					text: __(
						'At the end you see how many contacts are new, updated or skipped.',
						'kwazi'
					),
					shot: 'import-done',
					mark: 'result',
				},
				{
					text: __(
						'Rows with a problem (for example an email address without a domain) are listed. “Download the list of problems” gives you those rows: fix them and import that file again.',
						'kwazi'
					),
					shot: 'import-done',
					mark: 'problems',
					tip: __(
						'Marketing permissions are never imported: people in a file haven’t said yes through Kwazi. Ask them with a form with a consent checkbox.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'make-a-form',
			topic: 'forms',
			show: forms,
			title: __( 'Make a form', 'kwazi' ),
			summary: __(
				'A contact, quote or newsletter form whose answers go straight into your contacts, with the email you want to receive.',
				'kwazi'
			),
			cover: 'form-fields',
			link: 'forms/new',
			linkLabel: __( 'New form', 'kwazi' ),
			steps: [
				{
					text: __(
						'Go to Forms and choose “+ New form”. Start from “Blank form”…',
						'kwazi'
					),
					shot: 'forms-new',
					mark: 'blank',
				},
				{
					text: __(
						'…or from a ready-made form (Contact, Quote request, Callback request, Booking details, Newsletter). You can change everything afterwards.',
						'kwazi'
					),
					shot: 'forms-new',
					mark: 'templates',
				},
				{
					text: __(
						'Give the form a name. Visitors don’t see it; it helps you find the form and its answers.',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'name',
				},
				{
					text: __(
						'Add fields from the panel on the left. Drag them, or use the arrows, to change the order. Click a field in the middle to change its question, make it required or set its width.',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'add',
				},
				{
					text: __(
						'Need a question that isn’t in the list? Choose “+ New field…”. The answer is then saved with the contact, so you see it later too.',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'newfield',
				},
				{
					text: __(
						'Want to send people news or offers? Add “+ Consent checkbox” and tick that it is for marketing emails. The visitor then confirms by email before being subscribed, as the law asks.',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'consent',
				},
				{
					text: __(
						'The tabs at the top hold the rest: what happens after sending, the style, spam and privacy, and how to put the form on your website.',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'tabs',
				},
				{
					text: __(
						'After sending: choose the text of the button…',
						'kwazi'
					),
					shot: 'form-after',
					mark: 'button',
				},
				{
					text: __(
						'…and show a thank-you message or send the visitor to a page of your website, for example a page with a discount code.',
						'kwazi'
					),
					shot: 'form-after',
					mark: 'after',
				},
				{
					text: __(
						'Spam & privacy: choose what a new contact gets, for example the status Lead, an owner and a tag.',
						'kwazi'
					),
					shot: 'form-privacy',
					mark: 'contacts',
				},
				{
					text: __(
						'Fill in who gets an email for every new answer. Without an address, answers only show in Kwazi.',
						'kwazi'
					),
					shot: 'form-privacy',
					mark: 'notify',
				},
				{
					text: __(
						'Style: match the colours and fonts of your website, with a live preview. Then choose “Save and publish” (for a form that is already live: “Save changes”).',
						'kwazi'
					),
					shot: 'form-fields',
					mark: 'save',
					tip: __(
						'Spam is filtered without puzzles for your visitors. Blocked answers stay 30 days under Submissions (“Blocked as spam”), in case one was real.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'form-on-website',
			topic: 'website',
			show: forms,
			title: __( 'Put a form on your website', 'kwazi' ),
			summary: __(
				'Add a form to a new or existing page in two clicks, with the block editor, or with a shortcode in any page builder.',
				'kwazi'
			),
			cover: 'form-add-page',
			link: 'forms',
			linkLabel: __( 'Open Forms', 'kwazi' ),
			steps: [
				{
					text: __(
						'Open the form and go to the “On your website” tab. The form must be published: a draft shows nothing to visitors.',
						'kwazi'
					),
					shot: 'form-embed',
				},
				{
					text: __(
						'The easiest way: choose “Add to a page…”.',
						'kwazi'
					),
					shot: 'form-embed',
					mark: 'add',
				},
				{
					text: __(
						'“New page” makes a page with the form, saved as a draft: check it, then publish it in WordPress.',
						'kwazi'
					),
					shot: 'form-add-page',
					mark: 'new',
				},
				{
					text: __(
						'“Existing page” adds the form at the bottom of a page you choose. WordPress keeps the old version, so you can undo it.',
						'kwazi'
					),
					shot: 'form-add-page',
					mark: 'existing',
				},
				{
					text: __(
						'Then choose “Add the form to a page”.',
						'kwazi'
					),
					shot: 'form-add-page',
					mark: 'confirm',
				},
				{
					text: __(
						'Building the page yourself in the block editor? Add the block “Kwazi form” and choose the form.',
						'kwazi'
					),
					shot: 'form-embed',
					mark: 'block',
				},
				{
					text: __(
						'Another editor or page builder (Elementor, Divi…)? Copy the shortcode and paste it in a text or shortcode element.',
						'kwazi'
					),
					shot: 'form-embed',
					mark: 'shortcode',
					code: '[kwazi_form id="12"]',
				},
				{
					text: __(
						'“On these pages” shows where the form is used, so you can always find it back.',
						'kwazi'
					),
					shot: 'form-embed',
					mark: 'pages',
				},
			],
		},
		{
			id: 'shortcodes-and-blocks',
			topic: 'website',
			show: forms || booking,
			title: __( 'Shortcodes and blocks', 'kwazi' ),
			summary: __(
				'What shortcodes are, which ones Kwazi has, where to find them and what to check when nothing shows.',
				'kwazi'
			),
			cover: forms ? 'form-embed' : 'services-website',
			link: forms ? 'forms' : 'services/website',
			linkLabel: forms
				? __( 'Open Forms', 'kwazi' )
				: __( 'Open the Website tab', 'kwazi' ),
			steps: [
				{
					text: __(
						'A shortcode is a short code between square brackets. Paste it into a page and WordPress shows the form or booking calendar in its place. It works in every editor and page builder. In the block editor, the Kwazi blocks do the same with a menu instead of a code.',
						'kwazi'
					),
				},
				...( forms
					? [
							{
								text: __(
									'A form: block “Kwazi form”, or this shortcode. The number is the form’s own: copy it from the “On your website” tab of the form.',
									'kwazi'
								),
								shot: 'form-embed',
								mark: 'shortcode',
								code: '[kwazi_form id="12"]',
							},
						]
					: [] ),
				...( booking
					? [
							{
								text: sprintf(
									/* translators: %s: the word for services, e.g. Services */
									__(
										'The booking calendar with all services and the whole team: block “Kwazi booking”, or this shortcode (also on the “Website” tab of %s & team).',
										'kwazi'
									),
									services
								),
								shot: 'services-website',
								mark: 'shortcode',
								code: '[kwazi_booking]',
							},
							{
								text: __(
									'Only one service or one team member, for example on the page about that service: choose them here and copy the code it makes for you.',
									'kwazi'
								),
								shot: 'services-website',
								mark: 'choose',
								code: '[kwazi_booking service="…" staff="…"]',
							},
						]
					: [] ),
				{
					text: __(
						'Nothing shows on the page? Check that the form is published, that at least one service is bookable online, and that the app is on (Apps). Check the page logged out, or in a private window: some page builders only show shortcodes in the preview.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'online-booking',
			topic: 'website',
			show: booking,
			title: __( 'Let visitors book on your website', 'kwazi' ),
			summary: __(
				'Put the booking calendar on a page, on a separate booking page, and set the rules: how far ahead, reminders, cancelling.',
				'kwazi'
			),
			cover: 'services-website',
			link: 'services/website',
			linkLabel: __( 'Open the Website tab', 'kwazi' ),
			steps: [
				{
					text: __(
						'First make sure at least one service can be booked online and your team has working hours (see “Set up services and working hours”).',
						'kwazi'
					),
				},
				{
					text: sprintf(
						/* translators: %s: the word for services, e.g. Services */
						__(
							'Go to %s & team, “Website” tab. Choose all services or one, and anyone or one team member.',
							'kwazi'
						),
						services
					),
					shot: 'services-website',
					mark: 'choose',
				},
				{
					text: __(
						'Choose “Add to a page…”, pick a new or existing page and confirm. A new page is a draft: publish it in WordPress.',
						'kwazi'
					),
					shot: 'services-website',
					mark: 'add',
				},
				{
					text: __(
						'Or copy the shortcode, or add the block “Kwazi booking” in the block editor.',
						'kwazi'
					),
					shot: 'services-website',
					mark: 'shortcode',
				},
				{
					text: __(
						'Prefer a page with only the booking calendar and your logo, for example to link from social media or an email? Next to “Separate booking page”, choose “Settings”…',
						'kwazi'
					),
					shot: 'services-website',
					mark: 'separate',
				},
				{
					text: __(
						'…and tick “Give booking its own page”. Then “Save settings”.',
						'kwazi'
					),
					shot: 'portal-booking-page',
					mark: 'own',
				},
				{
					text: __(
						'The rules are in Settings → Booking: how often a start time is shown, how soon and how far ahead people can book, reminders, cancelling and moving, and your terms.',
						'kwazi'
					),
					shot: 'settings-booking',
					mark: 'times',
					tip: __(
						'Test it yourself: book an appointment on your website in a private window. You get the same emails as a client.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'services-and-hours',
			topic: 'booking',
			show: booking,
			title: __( 'Set up services and working hours', 'kwazi' ),
			summary: __(
				'What people can book, how long it takes, who does it and when your team works, including time off and closed days.',
				'kwazi'
			),
			cover: 'team-hours',
			link: 'services',
			linkLabel: sprintf(
				/* translators: %s: the word for services, e.g. Services */
				__( 'Open %s & team', 'kwazi' ),
				services
			),
			steps: [
				{
					text: sprintf(
						/* translators: %s: the word for services, e.g. Services */
						__(
							'Go to %s & team and choose “+ New service”.',
							'kwazi'
						),
						services
					),
					shot: 'services-list',
					mark: 'new',
				},
				{
					text: __(
						'Give it a name and, if you like, a price and a description: clients see them when they book. Kwazi doesn’t take payments; the price is only shown.',
						'kwazi'
					),
					shot: 'service-form',
					mark: 'name',
				},
				{
					text: __(
						'Choose the location and how long it takes. Need time between appointments to tidy up or travel? Add free time before or after.',
						'kwazi'
					),
					shot: 'service-form',
					mark: 'duration',
				},
				{
					text: __(
						'Choose whether online bookings are confirmed right away, or whether you approve each one first. Approving first means the client waits for your answer.',
						'kwazi'
					),
					shot: 'service-form',
					mark: 'confirm',
				},
				{
					text: __(
						'Tick who offers this service. Clients can then choose one of them, or anyone.',
						'kwazi'
					),
					shot: 'service-form-team',
					mark: 'who',
				},
				{
					text: __(
						'Tick “Bookable online” to show it in the booking calendar on your website.',
						'kwazi'
					),
					shot: 'service-form-team',
					mark: 'online',
				},
				{
					text: __( 'Choose “Save service”.', 'kwazi' ),
					shot: 'service-form-team',
					mark: 'save',
				},
				{
					text: __(
						'Team tab: pick a team member on the left. At the top, “Name clients see” is the name in emails and the booking calendar. Without one, clients see “Team member”.',
						'kwazi'
					),
					shot: 'team-hours',
					mark: 'name',
				},
				{
					text: __(
						'Below it, set their working hours per day. “+ Add hours” adds a second block, for example after lunch.',
						'kwazi'
					),
					shot: 'team-hours',
					mark: 'add',
				},
				{
					text: __(
						'Same hours every weekday? Fill in Monday and choose “Use Monday’s hours for every weekday”.',
						'kwazi'
					),
					shot: 'team-hours',
					mark: 'copy',
				},
				{
					text: __( 'Choose “Save working hours”.', 'kwazi' ),
					shot: 'team-hours',
					mark: 'save',
					tip: __(
						'Time off or a day with extra hours: add it lower on the same page, under “Time off and extra hours”.',
						'kwazi'
					),
				},
				{
					text: __(
						'Public holidays and other days your business is closed: “Closed days”. Nobody can book on those days.',
						'kwazi'
					),
					shot: 'team-hours',
					mark: 'closed',
				},
			],
		},
		{
			id: 'meeting-links',
			topic: 'booking',
			show: booking,
			title: __(
				'Set up meeting links for online appointments',
				'kwazi'
			),
			summary: __(
				'Which link to fill in for a video call with Zoom, Google Meet or Teams, and where: once per team member or per appointment.',
				'kwazi'
			),
			cover: 'team-meeting-link',
			link: 'services/team',
			linkLabel: sprintf(
				/* translators: %s: the word for services, e.g. Services */
				__( 'Open %s & team', 'kwazi' ),
				services
			),
			steps: [
				{
					text: __(
						'An online appointment needs a link to the video call. The client gets it by email once the appointment is confirmed. Kwazi uses the team member’s own meeting link, or the link you fill in on the appointment itself.',
						'kwazi'
					),
				},
				{
					text: sprintf(
						/* translators: %s: the word for services, e.g. Services */
						__(
							'A link that stays the same for every meeting: open %s & team → Team and choose the team member. Under “Online meetings”, paste the link and choose “Save link”.',
							'kwazi'
						),
						services
					),
					shot: 'team-meeting-link',
					mark: 'link',
				},
				{
					text: __(
						'A link that stays the same is the personal meeting room in Zoom, a Google Meet link you reuse, or a fixed room in Whereby or Jitsi. The help pages of Zoom and Google Meet show where to find it.',
						'kwazi'
					),
					links: [
						{
							label: __(
								'Zoom: your personal meeting room',
								'kwazi'
							),
							url: 'https://support.zoom.com/hc/en/article?id=zm_kb&sysparm_article=KB0066271',
						},
						{
							label: __(
								'Google Meet: create a meeting link',
								'kwazi'
							),
							url: 'https://support.google.com/meet/answer/9302870',
						},
					],
				},
				{
					text: __(
						'With Microsoft Teams, or a new Google Meet for each meeting, you only get the link once you plan the meeting there. Then fill in the link on the appointment: open it, choose “Change” next to the location, pick “Online (video call)”, paste the link and choose “Save and email the client”.',
						'kwazi'
					),
					shot: 'appointment-meeting-link',
					mark: 'link',
					links: [
						{
							label: __(
								'Teams: schedule a meeting and copy the link',
								'kwazi'
							),
							url: 'https://support.microsoft.com/en-us/teams/meetings/schedule-a-meeting-in-microsoft-teams',
						},
					],
				},
				{
					text: __(
						'Fill in the link before you confirm the appointment, so the confirmation email has it. Change it later and the client gets an email with the new link.',
						'kwazi'
					),
					tip: __(
						'Only clients with a booking get the link. It never shows on your website.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'team-and-access',
			topic: 'team',
			show: config.can.manage,
			title: __(
				'Invite a team member and choose what they see',
				'kwazi'
			),
			summary: __(
				'Give colleagues their own login, and decide per role what they may do and whether they see all contacts or only their own.',
				'kwazi'
			),
			cover: 'roles',
			link: 'settings/roles',
			linkLabel: __( 'Open Roles & access', 'kwazi' ),
			steps: [
				...( booking
					? [
							{
								text: sprintf(
									/* translators: %s: the word for services, e.g. Services */
									__(
										'Go to %s & team, “Team” tab, and choose “+ Invite team member”.',
										'kwazi'
									),
									services
								),
								shot: 'team-hours',
								mark: 'invite',
							},
							{
								text: __(
									'Fill in their name and email address and choose “Invite”. They get an email to choose their own password: you never need to know it.',
									'kwazi'
								),
								shot: 'team-invite',
								mark: 'invite',
							},
							{
								text: __(
									'Click someone in the team to change their role: Team member (what you allow below), Kwazi admin (everything in Kwazi, nothing else on your website) or Website admin. “Remove from team” asks who takes over their contacts and appointments. Inviting, roles, removing and names follow your own WordPress user rights, so a website admin does these.',
									'kwazi'
								),
								shot: 'team-hours',
								mark: 'role',
							},
						]
					: [
							{
								text: __(
									'Add the person as a WordPress user (Users → Add New) with the role Kwazi staff. They get an email to choose their password.',
									'kwazi'
								),
							},
						] ),
				{
					text: __(
						'Settings → Roles & access, “What each role can see”: all contacts and appointments, or only their own (contacts they own and appointments assigned to them).',
						'kwazi'
					),
					shot: 'roles',
					mark: 'see',
				},
				{
					text: __(
						'“What each role can do”: tick per role what people may do, for example import, export or manage forms. Then “Save settings”.',
						'kwazi'
					),
					shot: 'roles',
					mark: 'can',
					tip: __(
						'Team members can also use Kwazi on their phone, in the portal, without the rest of WordPress (Settings → Portal).',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'export-and-personal-data',
			topic: 'contacts',
			show: config.can.export,
			title: __(
				'Export contacts and answer a request about personal data',
				'kwazi'
			),
			summary: __(
				'Download your contacts for Excel, and what to do when someone asks to see or delete their data (GDPR).',
				'kwazi'
			),
			cover: 'contacts-export',
			link: 'contacts',
			linkLabel: sprintf(
				/* translators: %s: the word for contacts, e.g. Contacts */
				__( 'Open %s', 'kwazi' ),
				contacts
			),
			steps: [
				{
					text: sprintf(
						/* translators: %s: the word for contacts, e.g. Contacts */
						__(
							'Go to %s. Want only some of them? Search or filter first, or tick them. Then choose “Export”.',
							'kwazi'
						),
						contacts
					),
					shot: 'contacts-list',
					mark: 'export',
				},
				{
					text: __(
						'Choose how columns are separated. Opening it in Excel in Europe? Choose the semicolon, otherwise everything lands in one column.',
						'kwazi'
					),
					shot: 'contacts-export',
					mark: 'separator',
				},
				{
					text: __( 'Choose “Download CSV”.', 'kwazi' ),
					shot: 'contacts-export',
					mark: 'download',
				},
				{
					text: __(
						'Someone asks which data you keep, or to delete it? Use the privacy tools of WordPress: Tools → Export Personal Data (or Erase Personal Data). Fill in their email address.',
						'kwazi'
					),
					shot: 'wp-privacy-export',
					mark: 'email',
				},
				{
					text: __(
						'Choose “Send Request”: the person confirms by email, and you then download or erase everything, Kwazi’s data included (contact, submissions, appointments, permissions and timeline).',
						'kwazi'
					),
					shot: 'wp-privacy-export',
					mark: 'send',
					tip: __(
						'Moving a contact to the trash is not the same: you can restore it for 30 days. For a request to delete, use Erase Personal Data.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'connect-other-apps',
			topic: 'connect',
			show: config.can.integrations,
			title: __( 'Connect Zapier, Make or another app', 'kwazi' ),
			summary: __(
				'Let other apps add contacts to Kwazi, and let Kwazi tell them when something happens, like a new booking.',
				'kwazi'
			),
			cover: 'webhook-new',
			link: 'integrations/api',
			linkLabel: __( 'Open Integrations', 'kwazi' ),
			steps: [
				{
					text: __(
						'To let another app send data to Kwazi, make a Kwazi API key: Integrations → API & keys, “+ New API key”. Name it after the app (for example Zapier) and copy the key right away: you won’t see it again. The key works for Kwazi only, with your Kwazi rights, and can’t change anything else on this website.',
						'kwazi'
					),
					shot: 'api-keys',
					mark: 'new',
				},
				{
					text: __(
						'In the other app, fill in the address of your website and paste the key.',
						'kwazi'
					),
					shot: 'api-keys',
					mark: 'address',
				},
				{
					text: __(
						'To let Kwazi tell another app when something happens: Integrations → Webhooks, “+ New webhook”. Paste the address the other app gives you (in Zapier: “Catch Hook”, in Make: “Custom webhook”).',
						'kwazi'
					),
					shot: 'webhook-new',
					mark: 'address',
				},
				{
					text: __(
						'Choose the events, for example a new contact or a booked appointment.',
						'kwazi'
					),
					shot: 'webhook-new',
					mark: 'events',
				},
				{
					text: __(
						'Choose “Create webhook”, then “Send test event”: the other app should receive it within seconds.',
						'kwazi'
					),
					shot: 'webhook-new',
					mark: 'create',
					tip: __(
						'Stop a connection by revoking its key under API & keys, or by deleting its webhook. Every action of a connected app is in the audit log.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'connect-an-assistant',
			topic: 'connect',
			show: config.can.integrations,
			title: __(
				'Connect Claude, Codex, Cursor or another AI assistant',
				'kwazi'
			),
			summary: __(
				'Let an AI assistant work in Kwazi for you: make one prompt, paste it, and ask it to look up contacts or book appointments.',
				'kwazi'
			),
			cover: 'ai-connect',
			link: 'integrations/ai',
			linkLabel: __( 'Open AI assistants', 'kwazi' ),
			steps: [
				{
					text: __(
						'Go to Integrations → AI assistants. Under “What’s ready” you see whether the free MCP Adapter plugin is on. If it isn’t, install it there first.',
						'kwazi'
					),
				},
				{
					text: __(
						'Under “Connect your assistant”, choose your program: Claude Code, Claude Desktop, Codex, Cursor, or Other.',
						'kwazi'
					),
					shot: 'ai-connect',
					mark: 'tabs',
				},
				{
					text: __(
						'Choose “Make key and prompt”. Kwazi makes an API key named after the program: it works for Kwazi only, with your Kwazi rights, and can’t change anything else on this website.',
						'kwazi'
					),
					shot: 'ai-connect',
					mark: 'make',
				},
				{
					text: __(
						'Choose “Copy” and paste the text into your assistant. Claude Code, Codex and Cursor then set up the connection themselves. For Claude Desktop, the text says which settings file to paste it in.',
						'kwazi'
					),
					shot: 'ai-prompt',
					mark: 'copy',
				},
				{
					text: __(
						'Try it: ask something like “Which contacts haven’t booked anything in the last 6 months?”',
						'kwazi'
					),
					shot: 'ai-prompt',
					mark: 'text',
					tip: __(
						'The text holds the key: paste it only into your own assistant. Stop a connection any time by revoking its key under API & keys.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'sign-in',
			topic: 'team',
			show: config.can.view,
			title: __( 'Sign in to Kwazi', 'kwazi' ),
			summary: __(
				'Choose your password from the invitation, sign in, and what to do when you forgot it.',
				'kwazi'
			),
			cover: 'portal-login',
			link: 'overview',
			linkLabel: __( 'Open the overview', 'kwazi' ),
			steps: [
				{
					text: __(
						'When you join the team, you get an email that you were added. Choose “Choose your password” and pick one. The link works for a limited time (usually 24 hours).',
						'kwazi'
					),
				},
				{
					text: __(
						'The same email says where to sign in and gives your username. Fill in your username or email address and your password.',
						'kwazi'
					),
					shot: 'portal-login',
					mark: 'user',
				},
				{
					text: __( 'Choose “Log In”.', 'kwazi' ),
					shot: 'portal-login',
					mark: 'signin',
				},
				{
					text: __(
						'Forgot your password, or the link in the email expired? Choose “Lost your password?” and fill in your username or email address. You get an email to choose a new one.',
						'kwazi'
					),
					shot: 'portal-login',
					mark: 'lost',
				},
				{
					text: __(
						'Your name is at the top right. Done? Choose “Sign out”.',
						'kwazi'
					),
					shot: 'portal-header',
					mark: 'signout',
					tip: __(
						'When you don’t use Kwazi for a while, it signs you out by itself. Your manager chooses after how long.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'your-appointments',
			topic: 'booking',
			show: appointments,
			title: __( 'Confirm and manage appointments', 'kwazi' ),
			summary: __(
				'Approve requests, move, decline or cancel an appointment, and book one yourself.',
				'kwazi'
			),
			cover: 'staff-overview',
			link: 'calendar',
			linkLabel: __( 'Open the calendar', 'kwazi' ),
			steps: [
				{
					text: __(
						'On the overview, “To approve” shows how many requests wait for your answer. The first ones are listed there too. Choose the tile to see them all.',
						'kwazi'
					),
					shot: 'staff-overview',
					mark: 'requests',
				},
				{
					text: __(
						'“To approve” lists every request, soonest first. Choose “Confirm”: the client gets an email.',
						'kwazi'
					),
					shot: 'staff-requests',
					mark: 'confirm',
				},
				{
					text: __(
						'Want to look at it first, or does the time not suit? Choose “Suggest another time”: the appointment opens in the calendar.',
						'kwazi'
					),
					shot: 'staff-requests',
					mark: 'suggest',
				},
				{
					text: __(
						'There you can still confirm it, and the client gets an email.',
						'kwazi'
					),
					shot: 'staff-appointment',
					mark: 'confirm',
				},
				{
					text: __(
						'“Move to another time”: pick a new day and time, then “Save and email the client”.',
						'kwazi'
					),
					shot: 'staff-appointment',
					mark: 'move',
				},
				{
					text: __(
						'Can’t take it at all? “Decline” frees the time and tells the client by email. Your reason stays with your team.',
						'kwazi'
					),
					shot: 'staff-appointment',
					mark: 'decline',
				},
				{
					text: __(
						'Under “Note for your team” you write something only your team sees. The client never does.',
						'kwazi'
					),
					shot: 'staff-appointment',
					mark: 'note',
				},
				{
					text: __(
						'In the calendar you switch between a day and a week. “+ New appointment” books one yourself, for example after a phone call.',
						'kwazi'
					),
					shot: 'staff-calendar',
					mark: 'add',
					tip: __(
						'Click an appointment in the calendar to open it. A confirmed one you can also cancel there: “Cancel appointment”.',
						'kwazi'
					),
				},
			],
		},
		{
			id: 'look-up-contacts',
			topic: 'contacts',
			show: config.can.edit,
			title: sprintf(
				/* translators: %s: the word for contacts, e.g. Contacts */
				__( 'Look up and update %s', 'kwazi' ),
				contacts.toLowerCase()
			),
			summary: __(
				'Find someone, update their details, write a note and book an appointment.',
				'kwazi'
			),
			cover: 'staff-contacts',
			link: 'contacts',
			linkLabel: sprintf(
				/* translators: %s: the word for contacts, e.g. Contacts */
				__( 'Open %s', 'kwazi' ),
				contacts
			),
			steps: [
				{
					text: sprintf(
						/* translators: %s: the word for contacts, e.g. Contacts */
						__(
							'Go to %s and search by name, email address or phone number.',
							'kwazi'
						),
						contacts
					),
					shot: 'staff-contacts',
					mark: 'search',
				},
				{
					text: __(
						'Someone who isn’t there yet? Choose “+ New contact”.',
						'kwazi'
					),
					shot: 'staff-contacts',
					mark: 'add',
				},
				{
					text: __(
						'Click a name to open it. “Edit” changes the details, such as the phone number.',
						'kwazi'
					),
					shot: 'staff-contact',
					mark: 'edit',
				},
				{
					text: __(
						'Under “Timeline”, write a note, for example after a call, and choose “Save note”. Your team sees it too.',
						'kwazi'
					),
					shot: 'staff-contact',
					mark: 'note',
				},
				...( appointments
					? [
							{
								text: __(
									'“Book appointment” books one for this person right away.',
									'kwazi'
								),
								shot: 'staff-contact',
								mark: 'book',
							},
						]
					: [] ),
			],
		},
		{
			id: 'your-hours',
			topic: 'booking',
			// Who manages the team has “Set up services and working hours”.
			show: appointments && ! config.can.manage,
			title: __( 'Set your working hours and time off', 'kwazi' ),
			summary: __(
				'Keep your weekly hours up to date and add days off or extra hours, so clients only book when you work.',
				'kwazi'
			),
			cover: 'staff-hours',
			link: 'services/team',
			linkLabel: sprintf(
				/* translators: %s: the word for services, e.g. Services */
				__( 'Open %s & team', 'kwazi' ),
				services
			),
			steps: [
				{
					text: sprintf(
						/* translators: %s: the word for services, e.g. Services */
						__(
							'Go to %s & team, “Team” tab. Your own name is selected.',
							'kwazi'
						),
						services
					),
					shot: 'staff-hours',
				},
				{
					text: __(
						'Per day, fill in from what time until what time you work. “+ Add hours” adds a second block, for example after a lunch break.',
						'kwazi'
					),
					shot: 'staff-hours',
					mark: 'add',
				},
				{
					text: __( 'Choose “Save working hours”.', 'kwazi' ),
					shot: 'staff-hours',
					mark: 'save',
				},
				{
					text: __(
						'Days off, or working on a day you usually don’t? Under “Time off and extra hours”, fill in “From”, and “Until” for more than one day.',
						'kwazi'
					),
					shot: 'staff-timeoff',
					mark: 'from',
				},
				{
					text: __(
						'Choose “Time off” or “Extra hours” under “Type”. Leave the times empty for whole days.',
						'kwazi'
					),
					shot: 'staff-timeoff',
					mark: 'type',
				},
				{
					text: __(
						'Choose “Add”. Clients can’t book in your time off anymore. Appointments that were already planned then are shown, so you can move them.',
						'kwazi'
					),
					shot: 'staff-timeoff',
					mark: 'add',
					tip: __(
						'Days the whole business is closed, such as public holidays, are set by your manager (“Closed days”).',
						'kwazi'
					),
				},
			],
		},
	].filter( ( guide ) => guide.show );
}
