/**
 * Hash routing, so the same app works in wp-admin and in the portal shell (no server routes).
 */
import { useEffect, useState } from '@wordpress/element';

/**
 * Whether a value from the address can go into a REST path: an id, a number or a slug, never
 * "..", "%2e" or a backslash (security pass 2026-10-16).
 *
 * @param {string} value Value.
 * @return {boolean} Safe.
 */
export const isRouteId = ( value ) => /^[A-Za-z0-9_-]+$/.test( value );

/**
 * Splits "#/contacts/123/edit" into parts; nothing when a part is not an id or a slug.
 *
 * @param {string} hash Location hash.
 * @return {string[]} Route parts.
 */
export function parseRoute( hash ) {
	const parts = hash
		.replace( /^#\/?/, '' )
		.split( '?' )[ 0 ]
		.split( '/' )
		.filter( Boolean );
	return parts.every( isRouteId ) ? parts : [];
}

/**
 * Parameters after "?" in the hash, e.g. "#/contacts?added=7" (initial filters of a list).
 *
 * @param {string} hash Location hash.
 * @return {URLSearchParams} Parameters.
 */
export function routeQuery( hash = window.location.hash ) {
	const at = hash.indexOf( '?' );
	return new URLSearchParams( at < 0 ? '' : hash.slice( at + 1 ) );
}

/**
 * Which screen a route shows.
 *
 * @param {string[]} parts Route parts, e.g. [ 'contacts', '<id>', 'edit' ].
 * @return {{section: string, screen: string, id: (string|undefined)}} Screen.
 */
export function resolveRoute( parts ) {
	const [ section, id, action ] = parts;
	if ( 'forms' === section ) {
		if ( 'submissions' === id || 'submissions' === action ) {
			return {
				section,
				screen: 'Submissions',
				id: 'submissions' === id ? undefined : id,
			};
		}
		return {
			section,
			screen: id ? 'FormBuilder' : 'FormsList',
			id: 'new' === id ? undefined : id,
		};
	}
	const entities = { contacts: 'Contact', organizations: 'Organization' };
	if ( entities[ section ] ) {
		const name = entities[ section ];
		if ( ! id ) {
			return { section, screen: `${ name }sList`, id: undefined };
		}
		if ( 'contacts' === section && 'import' === id ) {
			return { section, screen: 'ContactImport', id: undefined };
		}
		if ( 'organizations' === section && 'duplicates' === id ) {
			return { section, screen: 'OrganizationDuplicates', id: undefined };
		}
		if ( 'new' === id ) {
			return { section, screen: `${ name }Form`, id: undefined };
		}
		return {
			section,
			screen: 'edit' === action ? `${ name }Form` : `${ name }Detail`,
			id,
		};
	}
	if ( 'calendar' === section ) {
		return 'new' === id
			? { section, screen: 'NewAppointment', id: action }
			: { section, screen: 'Calendar', id: undefined };
	}
	if ( 'services' === section ) {
		return { section, screen: 'ServicesTeam', id };
	}
	// Apps has its own place in the menu (mockup Apps); the old address under Settings still works.
	if ( 'apps' === section || ( 'settings' === section && 'apps' === id ) ) {
		return { section: 'apps', screen: 'SettingsApps', id: undefined };
	}
	if ( 'settings' === section ) {
		return {
			section,
			screen:
				{
					booking: 'SettingsBooking',
					portal: 'SettingsPortal',
					roles: 'SettingsRoles',
					general: 'SettingsGeneral',
					privacy: 'SettingsPrivacy',
					appearance: 'SettingsAppearance',
					// The old address of Settings → Appearance.
					forms: 'SettingsAppearance',
				}[ id ] || 'SettingsFields',
			id: undefined,
		};
	}
	if ( 'integrations' === section ) {
		// #/integrations/apps (the start), #/integrations/api, #/integrations/audit-log,
		// #/integrations/webhooks/<id>/deliveries.
		const [ , page, webhook, more ] = parts;
		if ( 'audit-log' === page ) {
			return { section, screen: 'IntegrationsAudit', id: undefined };
		}
		if ( 'ai' === page ) {
			return { section, screen: 'IntegrationsAi', id: undefined };
		}
		if ( ! page || 'apps' === page ) {
			return { section, screen: 'IntegrationsApps', id: undefined };
		}
		if ( 'api' === page ) {
			return { section, screen: 'IntegrationsApi', id: undefined };
		}
		return {
			section,
			screen:
				'deliveries' === more
					? 'WebhookDeliveries'
					: 'IntegrationsWebhooks',
			id: webhook,
		};
	}
	if ( 'support' === section ) {
		// #/support (articles), #/support/ask (the form), #/support/<article>.
		if ( 'ask' === id ) {
			return { section, screen: 'SupportAsk', id: undefined };
		}
		return { section, screen: id ? 'HelpArticle' : 'Support', id };
	}
	if ( 'setup' === section ) {
		return { section, screen: 'Setup', id: undefined };
	}
	if ( 'overview' === section ) {
		return { section, screen: 'Overview', id: undefined };
	}
	if ( 'requests' === section ) {
		return { section: 'overview', screen: 'Requests', id: undefined };
	}
	return { section, screen: 'NotYet', id: undefined };
}

/**
 * Link target for a route.
 *
 * @param {string} path Route, e.g. "contacts/123".
 * @return {string} Href.
 */
export const href = ( path ) => '#/' + path;

/**
 * Goes to a route.
 *
 * @param {string} path Route.
 */
export function navigate( path ) {
	window.location.hash = '/' + path;
}

/**
 * Current route parts; re-renders on navigation.
 *
 * @return {string[]} Route parts.
 */
export function useRoute() {
	const [ hash, setHash ] = useState( window.location.hash );
	useEffect( () => {
		const onChange = () => setHash( window.location.hash );
		window.addEventListener( 'hashchange', onChange );
		return () => window.removeEventListener( 'hashchange', onChange );
	}, [] );
	return parseRoute( hash );
}
