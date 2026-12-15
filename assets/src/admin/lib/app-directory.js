/**
 * Apps Kwazi works with through Zapier (Integrations → Connect apps; docs/specs/app-directory.md).
 * slug: the app's address at Zapier, checked on 2026-10-16 (zapier.com/apps/<slug>/integrations).
 * logo: a Simple Icons slug (npm run app-logos), or none for a letter logo in color (Zapier's
 * color for the app). Ideas use Kwazi's triggers and actions in Zapier.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Kwazi's own address at Zapier, once the app is public; until then links go to the other app.
 */
export const KWAZI_ZAPIER_SLUG = '';

export const ALL_APPS = 'https://zapier.com/apps';

/**
 * Kinds of apps, in the order of the filter.
 *
 * @return {Object<string, string>} Key → name.
 */
export const categories = () => ( {
	email: __( 'Email marketing', 'kwazi' ),
	automation: __( 'Marketing automation', 'kwazi' ),
	crm: __( 'CRM', 'kwazi' ),
	accounting: __( 'Accounting & invoicing', 'kwazi' ),
	payments: __( 'Payments', 'kwazi' ),
	sheets: __( 'Spreadsheets & databases', 'kwazi' ),
	calendars: __( 'Calendars & meetings', 'kwazi' ),
	messages: __( 'Messages', 'kwazi' ),
	leads: __( 'Lead ads', 'kwazi' ),
	forms: __( 'WordPress forms', 'kwazi' ),
	tasks: __( 'Tasks & projects', 'kwazi' ),
	documents: __( 'Documents & signatures', 'kwazi' ),
} );

/**
 * Where a card leads: Kwazi + the app at Zapier once Kwazi is public there, else the app's page.
 *
 * @param {Object} app App.
 * @return {string} URL.
 */
export const zapierLink = ( app ) =>
	KWAZI_ZAPIER_SLUG
		? `https://zapier.com/apps/${ KWAZI_ZAPIER_SLUG }/integrations/${ app.slug }`
		: `https://zapier.com/apps/${ app.slug }/integrations`;

/**
 * The apps.
 *
 * @return {Array<{name: string, slug: string, logo: (string|undefined), color: (string|undefined), category: string, description: string}>} Apps.
 */
export function apps() {
	// One short sentence per kind of app. Email tools only get people who confirmed their yes to
	// marketing emails (Kwazi's trigger "New Marketing Subscriber"; GDPR).
	const kind = ( category, text ) => ( name, slug, logo, color ) => ( {
		name,
		slug,
		logo,
		color,
		category,
		description: sprintf( text, name ),
	} );
	const email = kind(
		'email',
		/* translators: %s: name of an email marketing app, e.g. Mailchimp */
		__(
			'Add people who confirmed your newsletter to a %s list, and unsubscribe them there too.',
			'kwazi'
		)
	);
	const automation = kind(
		'automation',
		/* translators: %s: name of a marketing automation app, e.g. ActiveCampaign */
		__(
			'Start a %s automation for new form submissions or confirmed newsletter subscribers.',
			'kwazi'
		)
	);
	const crm = kind(
		'crm',
		/* translators: %s: name of a CRM, e.g. Salesforce */
		__(
			'Keep contacts in Kwazi and %s the same, without doubles.',
			'kwazi'
		)
	);
	const accounting = kind(
		'accounting',
		/* translators: %s: name of an accounting app, e.g. Exact Online */
		__(
			'Create customers in %s, and a draft invoice when an appointment is done.',
			'kwazi'
		)
	);
	const leads = kind(
		'leads',
		/* translators: %s: name of a lead ads app, e.g. Facebook Lead Ads */
		__(
			'Add new leads from %s to Kwazi, with the campaign as source.',
			'kwazi'
		)
	);
	const forms = kind(
		'forms',
		/* translators: %s: name of a WordPress form plugin, e.g. Gravity Forms */
		__(
			'Add entries from %s to Kwazi as contacts, with the answers as a note.',
			'kwazi'
		)
	);
	const tasks = kind(
		'tasks',
		/* translators: %s: name of a task app, e.g. Trello */
		__(
			'Make a task in %s for every form submission, so nobody forgets to answer.',
			'kwazi'
		)
	);
	const payments = kind(
		'payments',
		/* translators: %s: name of a payment app, e.g. Stripe */
		__( 'Add customers who pay with %s to Kwazi, with a note.', 'kwazi' )
	);

	return [
		email( 'Mailchimp', 'mailchimp', 'mailchimp' ),
		email( 'Brevo', 'brevo', 'brevo' ),
		email( 'MailerLite', 'mailerlite', undefined, '09C269' ),
		email( 'Klaviyo', 'klaviyo', undefined, 'EF6351' ),
		email( 'Kit', 'kit', 'kit' ),
		email( 'Constant Contact', 'constant-contact', undefined, '124282' ),
		email( 'Campaign Monitor', 'campaign-monitor', 'campaignmonitor' ),

		automation( 'ActiveCampaign', 'activecampaign', undefined, '004CFF' ),
		automation( 'Customer.io', 'customerio', undefined, '0C353B' ),
		automation( 'Drip', 'drip', undefined, '9E3AB3' ),
		automation( 'Keap', 'keap', undefined, '35A649' ),

		crm( 'HubSpot', 'hubspot', 'hubspot' ),
		crm( 'Salesforce', 'salesforce', undefined, '1798C1' ),
		crm( 'Pipedrive', 'pipedrive', undefined, '017737' ),
		crm( 'Zoho CRM', 'zoho-crm', 'zoho' ),
		crm( 'Teamleader Focus', 'teamleader', undefined, '00ACA9' ),
		crm(
			'Microsoft Dynamics 365',
			'microsoft-dynamics-crm',
			undefined,
			'6152B1'
		),
		crm( 'Odoo', 'odoo', 'odoo' ),
		crm( 'Copper', 'copper', undefined, '2196F3' ),
		crm( 'Close', 'close', undefined, '2B6190' ),

		accounting( 'Exact Online', 'exact-online', undefined, 'D9242A' ),
		accounting( 'QuickBooks Online', 'quickbooks', 'quickbooks' ),
		accounting( 'Xero', 'xero', 'xero' ),
		accounting( 'Moneybird', 'moneybird', undefined, '3291F0' ),
		accounting( 'FreshBooks', 'freshbooks', undefined, '0D83DD' ),
		accounting( 'Sage Accounting', 'sage-accounting', 'sage' ),
		accounting( 'Zoho Books', 'zoho-books', 'zoho' ),

		payments( 'Stripe', 'stripe', 'stripe' ),
		payments( 'Mollie', 'mollie-1', undefined, '000000' ),
		payments( 'PayPal', 'paypal', 'paypal' ),
		payments( 'Square', 'square', 'square' ),

		{
			name: 'Google Sheets',
			slug: 'google-sheets',
			logo: 'googlesheets',
			category: 'sheets',
			description: __(
				'New appointment or form submission → add a row, for your own overviews.',
				'kwazi'
			),
		},
		{
			name: 'Microsoft Excel',
			slug: 'excel',
			color: '0E4F30',
			category: 'sheets',
			description: __(
				'New appointment or form submission → add a row to a table in Excel online.',
				'kwazi'
			),
		},
		{
			name: 'Airtable',
			slug: 'airtable',
			logo: 'airtable',
			category: 'sheets',
			description: __(
				'New contact or organization → add a record to your base.',
				'kwazi'
			),
		},
		{
			name: 'Notion',
			slug: 'notion',
			logo: 'notion',
			category: 'sheets',
			description: __(
				'New form submission → add an item to a Notion database.',
				'kwazi'
			),
		},

		{
			name: 'Google Calendar',
			slug: 'google-calendar',
			logo: 'googlecalendar',
			category: 'calendars',
			description: __(
				'New appointment → add it to a shared Google calendar.',
				'kwazi'
			),
		},
		{
			name: 'Microsoft Outlook',
			slug: 'microsoft-outlook',
			color: '2C47CD',
			category: 'calendars',
			description: __(
				'New appointment → add it to an Outlook calendar.',
				'kwazi'
			),
		},
		{
			name: 'Zoom',
			slug: 'zoom',
			logo: 'zoom',
			category: 'calendars',
			description: __(
				'New online appointment → create a Zoom meeting.',
				'kwazi'
			),
		},
		{
			name: 'Microsoft Teams',
			slug: 'microsoft-teams',
			color: '3021A7',
			category: 'messages',
			description: __(
				'New form submission → post it in a Teams channel.',
				'kwazi'
			),
		},
		{
			name: 'Slack',
			slug: 'slack',
			color: '510F4D',
			category: 'messages',
			description: __(
				'New form submission or booking → post it in a Slack channel.',
				'kwazi'
			),
		},
		{
			name: 'Gmail',
			slug: 'gmail',
			logo: 'gmail',
			category: 'messages',
			description: __(
				'Appointment cancelled → send yourself or a colleague an email.',
				'kwazi'
			),
		},
		{
			name: 'WhatsApp Business',
			slug: 'whatsapp-business',
			logo: 'whatsapp',
			category: 'messages',
			description: __(
				'New appointment → send the client a WhatsApp message from your business number.',
				'kwazi'
			),
		},
		{
			name: 'Twilio',
			slug: 'twilio',
			color: 'E22228',
			category: 'messages',
			description: __(
				'New appointment → send a text message (SMS).',
				'kwazi'
			),
		},

		forms( 'Gravity Forms', 'gravity-forms', undefined, '86BA44' ),
		forms( 'WPForms', 'wpforms', undefined, 'E27730' ),
		forms( 'Ninja Forms', 'ninjaforms', undefined, 'EF4748' ),
		forms( 'Formidable Forms', 'formidable', undefined, '4D4D4D' ),
		forms( 'Everest Forms', 'everest-forms', undefined, '7545BB' ),
		forms( 'HappyForms', 'happyforms', undefined, '000000' ),
		forms( 'WS Form', 'ws-form', undefined, '002E5D' ),
		{
			// No app of their own at Zapier (checked 2026-10-17): they send entries to a webhook.
			name: __( 'Other form plugins (webhook)', 'kwazi' ),
			slug: 'webhook',
			logo: 'zapier',
			category: 'forms',
			description: __(
				'Contact Form 7, Fluent Forms, Forminator, Elementor Forms and others: send entries to Webhooks by Zapier to add them to Kwazi.',
				'kwazi'
			),
		},

		leads( 'Facebook Lead Ads', 'facebook-lead-ads', 'facebook' ),
		leads( 'LinkedIn Ads', 'linkedin-ads', undefined, '0077B5' ),
		leads( 'Google Ads', 'google-ads', 'googleads' ),
		leads( 'TikTok Lead Generation', 'tiktok-lead-generation', 'tiktok' ),

		tasks( 'Trello', 'trello', 'trello' ),
		tasks( 'Asana', 'asana', 'asana' ),
		tasks( 'monday.com', 'monday', undefined, 'FAB715' ),
		tasks( 'ClickUp', 'clickup', 'clickup' ),
		tasks( 'Todoist', 'todoist', 'todoist' ),

		{
			name: 'Google Drive',
			slug: 'google-drive',
			logo: 'googledrive',
			category: 'documents',
			description: __(
				'New organization → make a folder for it.',
				'kwazi'
			),
		},
		{
			name: 'Dropbox',
			slug: 'dropbox',
			logo: 'dropbox',
			category: 'documents',
			description: __(
				'New organization → make a folder for it.',
				'kwazi'
			),
		},
		{
			name: 'Docusign',
			slug: 'docusign',
			color: 'E2F700',
			category: 'documents',
			description: __(
				'Quote request form → send a contract to sign.',
				'kwazi'
			),
		},
		{
			name: 'PandaDoc',
			slug: 'pandadoc',
			color: '68B678',
			category: 'documents',
			description: __(
				'Quote request form → make a quote from a template.',
				'kwazi'
			),
		},
	];
}
