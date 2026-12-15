/**
 * Settings printed by PHP (AdminApp). The portal shell will print the same object.
 */
const defaults = {
	route: 'dashboard',
	apps: [],
	version: '',
	user: { id: 0, name: '' },
	themeFonts: [],
	currency: 'EUR',
	terms: {
		contact: 'Contact',
		contacts: 'Contacts',
		appointment: 'Appointment',
		appointments: 'Appointments',
		service: 'Service',
		services: 'Services',
	},
	can: {
		view: false,
		edit: false,
		delete: false,
		import: false,
		export: false,
		manage: false,
		forms: false,
		bookings: false,
		pages: false,
	},
};

const config = { ...defaults, ...( globalThis.kwaziAdmin || {} ) };

/**
 * How the site writes dates and times (Settings → General of WordPress), in its time zone and in
 * the language of the page. Without formats (unit tests) the browser's own notation is used.
 */
export const dates = {
	locale: globalThis.document?.documentElement.lang || undefined,
	timeZone: config.timeZone,
	dateFormat: config.dateFormat,
	timeFormat: config.timeFormat,
};

/**
 * Whether an app is on.
 *
 * @param {string} id App id.
 * @return {boolean} On.
 */
export const appOn = ( id ) =>
	config.apps.some( ( app ) => id === app.id && app.enabled );

export default config;
