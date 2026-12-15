/**
 * Text for people: names, times, timeline entries, error codes.
 */
import { __, sprintf } from '@wordpress/i18n';
import { touchLabel } from './attribution';
import '../../../public/date.js';
import { dates as site } from './config';

/**
 * A number in the language of the site (not the browser's).
 *
 * @param {number|null|undefined} n Number.
 * @return {string} Formatted number.
 */
export const formatNumber = ( n ) =>
	new Intl.NumberFormat( site.locale ).format( n ?? 0 );

/**
 * Up to two initials, e.g. "KM" for Koen Moens.
 *
 * @param {string} name Name.
 * @return {string} Initials.
 */
export function initials( name ) {
	const words = String( name || '' )
		.replace( /[^\p{L}\p{N} ]/gu, '' )
		.split( ' ' )
		.filter( Boolean );
	if ( ! words.length ) {
		return '?';
	}
	const last = words.length > 1 ? words[ words.length - 1 ][ 0 ] : '';
	return ( words[ 0 ][ 0 ] + last ).toUpperCase();
}

/**
 * Name to show for a contact: full name, else email, else phone.
 *
 * @param {Object} contact Contact.
 * @return {string} Name.
 */
export function contactName( contact ) {
	const name = [ contact.first_name, contact.last_name ]
		.filter( Boolean )
		.join( ' ' )
		.trim();
	return name || contact.email || contact.phone || __( '(no name)', 'kwazi' );
}

/**
 * Calendar day of a moment in a time zone, as YYYY-MM-DD.
 *
 * @param {Date}   date     Moment.
 * @param {string} timeZone IANA zone; falls back to the browser's.
 * @return {string} Day key.
 */
function dayKey( date, timeZone ) {
	let format;
	try {
		format = new Intl.DateTimeFormat( 'en-CA', {
			timeZone: timeZone || undefined,
		} );
	} catch {
		format = new Intl.DateTimeFormat( 'en-CA' );
	}
	return format.format( date );
}

/**
 * "today", "yesterday", "3 days ago", "last week", "8 months ago".
 *
 * @param {string} iso              ISO time.
 * @param {Object} options          Options.
 * @param {Date}   options.now      Reference moment (tests).
 * @param {string} options.locale   Locale.
 * @param {string} options.timeZone Site time zone.
 * @return {string} Relative day.
 */
export function relativeTime(
	iso,
	{ now = new Date(), locale = site.locale, timeZone = site.timeZone } = {}
) {
	if ( ! iso ) {
		return '';
	}
	const days = Math.round(
		( Date.parse( dayKey( now, timeZone ) ) -
			Date.parse( dayKey( new Date( iso ), timeZone ) ) ) /
			86400000
	);
	const format = new Intl.RelativeTimeFormat( locale, { numeric: 'auto' } );
	if ( days < 7 ) {
		return format.format( -days, 'day' );
	}
	if ( days < 30 ) {
		return format.format( -Math.floor( days / 7 ), 'week' );
	}
	if ( days < 365 ) {
		return format.format( -Math.floor( days / 30 ), 'month' );
	}
	return format.format( -Math.floor( days / 365 ), 'year' );
}

/**
 * Items under a heading per relative day ("Today", "Yesterday", "2 days ago", "Last week", "2 weeks
 * ago", "Last month"…), in the order they come (newest first in the timeline).
 *
 * @param {Array}                    items   Items.
 * @param {(item: Object) => string} date    Item → ISO time.
 * @param {Object}                   options Options for relativeTime().
 * @return {Array<{label: string, items: Array}>} Groups.
 */
export function groupByRelativeDay( items, date, options = {} ) {
	const groups = [];
	for ( const item of items ) {
		const words = relativeTime( date( item ), options );
		const label =
			words.charAt( 0 ).toLocaleUpperCase( options.locale ) +
			words.slice( 1 );
		if ( groups.length && groups[ groups.length - 1 ].label === label ) {
			groups[ groups.length - 1 ].items.push( item );
		} else {
			groups.push( { label, items: [ item ] } );
		}
	}
	return groups;
}

/**
 * Date (and optionally time) as the site writes them (Settings → General of WordPress), in its time
 * zone. Options that are left out come from the site.
 *
 * @param {string}  iso                ISO time.
 * @param {Object}  options            Options.
 * @param {boolean} options.time       Include the time.
 * @param {boolean} options.weekday    Start with the name of the day, as the site's mails do.
 * @param {string}  options.locale     Locale.
 * @param {string}  options.timeZone   Site time zone.
 * @param {string}  options.dateFormat PHP date format, e.g. "d/m/Y".
 * @param {string}  options.timeFormat PHP time format, e.g. "H:i".
 * @return {string} Formatted date.
 */
export function formatDate( iso, options = {} ) {
	if ( ! iso ) {
		return '';
	}
	const {
		time = false,
		weekday = false,
		locale,
		timeZone,
		dateFormat,
		timeFormat,
	} = {
		...site,
		...Object.fromEntries(
			Object.entries( options ).filter( ( [ , v ] ) => undefined !== v )
		),
	};
	if ( dateFormat ) {
		const day = weekday ? `l ${ dateFormat }` : dateFormat;
		return globalThis.kwaziDate.format(
			time ? `${ day }${ weekday ? ',' : '' } ${ timeFormat }` : day,
			new Date( iso ),
			{ timeZone, locale }
		);
	}
	const intl = {
		dateStyle: weekday ? 'full' : 'medium',
		...( time ? { timeStyle: 'short' } : {} ),
	};
	try {
		return new Intl.DateTimeFormat( locale, {
			...intl,
			timeZone: timeZone || undefined,
		} ).format( new Date( iso ) );
	} catch {
		return new Intl.DateTimeFormat( locale, intl ).format(
			new Date( iso )
		);
	}
}

/**
 * "first_name" → "First name"; "fields.team_size" uses the field label when known.
 *
 * @param {string} key    Property or "fields.key".
 * @param {Object} labels Field labels by key.
 * @return {string} Label.
 */
export function fieldLabel( key, labels = {} ) {
	const standard = {
		first_name: __( 'First name', 'kwazi' ),
		last_name: __( 'Last name', 'kwazi' ),
		email: __( 'Email', 'kwazi' ),
		phone: __( 'Phone', 'kwazi' ),
		status: __( 'Status', 'kwazi' ),
		source: __( 'Source', 'kwazi' ),
		owner_user_id: __( 'Owner', 'kwazi' ),
		tags: __( 'Tags', 'kwazi' ),
		name: __( 'Name', 'kwazi' ),
		vat_number: __( 'VAT number', 'kwazi' ),
		website: __( 'Website', 'kwazi' ),
		address_line: __( 'Address', 'kwazi' ),
		postal_code: __( 'Postal code', 'kwazi' ),
		city: __( 'City', 'kwazi' ),
		country: __( 'Country', 'kwazi' ),
	};
	if ( standard[ key ] ) {
		return standard[ key ];
	}
	const bare = key.replace( /^fields\./, '' );
	if ( labels[ bare ] ) {
		return labels[ bare ];
	}
	const words = bare.replace( /_/g, ' ' );
	return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
}

export const STATUS_LABELS = {
	lead: __( 'Lead', 'kwazi' ),
	customer: __( 'Customer', 'kwazi' ),
	inactive: __( 'Inactive', 'kwazi' ),
};

export const MARKETING_LABELS = {
	none: __( 'Not asked', 'kwazi' ),
	pending: __( 'Waiting for confirmation', 'kwazi' ),
	subscribed: __( 'Subscribed', 'kwazi' ),
	unsubscribed: __( 'Unsubscribed', 'kwazi' ),
};

const TYPE_LABELS = {
	created: __( 'Created', 'kwazi' ),
	updated: __( 'Updated', 'kwazi' ),
	note: __( 'Note', 'kwazi' ),
	linked: __( 'Linked', 'kwazi' ),
	unlinked: __( 'Unlinked', 'kwazi' ),
	deleted: __( 'Deleted', 'kwazi' ),
	restored: __( 'Restored', 'kwazi' ),
	merged: __( 'Merged', 'kwazi' ),
	form_submitted: __( 'Form submitted', 'kwazi' ),
	appointment_booked: __( 'Appointment booked', 'kwazi' ),
	appointment_confirmed: __( 'Appointment confirmed', 'kwazi' ),
	appointment_declined: __( 'Appointment declined', 'kwazi' ),
	appointment_cancelled: __( 'Appointment cancelled', 'kwazi' ),
	appointment_rescheduled: __( 'Appointment moved', 'kwazi' ),
	appointment_place_changed: __( 'Location changed', 'kwazi' ),
	appointment_completed: __( 'Appointment completed', 'kwazi' ),
	appointment_no_show: __( 'Didn’t show up', 'kwazi' ),
	marketing_requested: __( 'Consent requested', 'kwazi' ),
	marketing_subscribed: __( 'Subscribed', 'kwazi' ),
	marketing_unsubscribed: __( 'Unsubscribed', 'kwazi' ),
};

/**
 * Who did it: the integration or AI label when there is one, else the user.
 *
 * @param {Object} activity Activity.
 * @param {Object} team     User names by id.
 * @return {string} Actor.
 */
function actorName( activity, team = {} ) {
	if ( activity.actor_label ) {
		return activity.actor_label;
	}
	if ( 'ability' === activity.channel ) {
		return __( 'an AI assistant', 'kwazi' );
	}
	if ( activity.user_id && team[ activity.user_id ] ) {
		return team[ activity.user_id ];
	}
	const channels = {
		form: __( 'a form', 'kwazi' ),
		booking: __( 'an online booking', 'kwazi' ),
		import: __( 'an import', 'kwazi' ),
		api: __( 'an integration', 'kwazi' ),
	};
	return channels[ activity.channel ] || __( 'Kwazi', 'kwazi' );
}

/**
 * Title of a timeline entry, e.g. "Note by Lien" or "Updated by Claude".
 *
 * @param {Object} activity Activity.
 * @param {Object} team     User names by id.
 * @param {Object} dates    Locale and time zone for dates in the title.
 * @return {string} Title.
 */
export function activityTitle( activity, team = {}, dates = {} ) {
	const who = () => actorName( activity, team );
	const organization = activity.data?.organization?.name || '';
	switch ( activity.type ) {
		case 'created':
			return __( 'Created', 'kwazi' );
		case 'updated':
			/* translators: %s: who made the change */
			return sprintf( __( 'Updated by %s', 'kwazi' ), who() );
		case 'note':
			/* translators: %s: who wrote the note */
			return sprintf( __( 'Note by %s', 'kwazi' ), who() );
		case 'linked':
			/* translators: %s: organization name */
			return sprintf( __( 'Linked to %s', 'kwazi' ), organization );
		case 'unlinked':
			/* translators: %s: organization name */
			return sprintf( __( 'Unlinked from %s', 'kwazi' ), organization );
		case 'deleted':
			/* translators: %s: who deleted it */
			return sprintf( __( 'Moved to the trash by %s', 'kwazi' ), who() );
		case 'restored':
			/* translators: %s: who restored it */
			return sprintf( __( 'Restored by %s', 'kwazi' ), who() );
		case 'form_submitted':
			return sprintf(
				/* translators: %s: form name */
				__( 'Form “%s” submitted', 'kwazi' ),
				activity.data?.form || ''
			);
		case 'appointment_booked':
		case 'appointment_confirmed':
		case 'appointment_declined':
		case 'appointment_cancelled':
		case 'appointment_rescheduled':
		case 'appointment_place_changed':
		case 'appointment_completed':
		case 'appointment_no_show': {
			const service = activity.data?.service || '';
			const when = formatDate( activity.data?.starts_at, {
				...dates,
				time: true,
			} );
			const titles = {
				appointment_booked: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Appointment booked: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_confirmed: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Appointment confirmed: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_declined: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Request declined: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_cancelled: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Appointment cancelled: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_rescheduled: () =>
					sprintf(
						/* translators: 1: service, 2: new date and time */
						__( 'Appointment moved: %1$s, now %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_place_changed: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Location changed: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_completed: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Appointment completed: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
				appointment_no_show: () =>
					sprintf(
						/* translators: 1: service, 2: date and time */
						__( 'Didn’t show up: %1$s, %2$s', 'kwazi' ),
						service,
						when
					),
			};
			return titles[ activity.type ]();
		}
		case 'marketing_requested':
			return sprintf(
				/* translators: %s: who asked */
				__( '%s asked permission for marketing emails', 'kwazi' ),
				who()
			);
		case 'marketing_subscribed':
			return __(
				'Subscribed to marketing emails (confirmed by email)',
				'kwazi'
			);
		case 'marketing_unsubscribed':
			return 'email' === activity.channel
				? __(
						'Unsubscribed from marketing emails (with the link in an email)',
						'kwazi'
					)
				: sprintf(
						/* translators: %s: who unsubscribed the contact */
						__(
							'Unsubscribed from marketing emails by %s',
							'kwazi'
						),
						who()
					);
		case 'merged':
			return sprintf(
				/* translators: 1: name of the record that was merged into this one, 2: who merged */
				__( 'Merged with %1$s by %2$s', 'kwazi' ),
				activity.data?.other?.name || __( 'another contact', 'kwazi' ),
				who()
			);
		default:
			return TYPE_LABELS[ activity.type ] || activity.type;
	}
}

/**
 * Where it came from: "via AI · on behalf of Lien", "via API · on behalf of Lien".
 *
 * @param {Object} activity Activity.
 * @param {Object} team     User names by id.
 * @return {string} Source text, empty for changes in the app.
 */
export function activitySource( activity, team = {} ) {
	const user = team[ activity.user_id ];
	// Forms and imports carry their name as label: say which one.
	if ( 'form' === activity.channel && activity.actor_label ) {
		/* translators: %s: form name */
		return sprintf( __( 'via form “%s”', 'kwazi' ), activity.actor_label );
	}
	if ( 'import' === activity.channel && activity.actor_label ) {
		return sprintf(
			/* translators: %s: file name */
			__( 'via import “%s”', 'kwazi' ),
			activity.actor_label
		);
	}
	const via = {
		ability: __( 'via an AI assistant', 'kwazi' ),
		api: __( 'via a connected app', 'kwazi' ),
		form: __( 'via a form', 'kwazi' ),
		booking: __( 'via online booking', 'kwazi' ),
		import: __( 'via import', 'kwazi' ),
		portal: __( 'via the portal', 'kwazi' ),
	}[ activity.channel ];
	if ( ! via ) {
		return '';
	}
	return user && activity.actor_label
		? /* translators: 1: "via AI" etc., 2: user name */
			sprintf( __( '%1$s · on behalf of %2$s', 'kwazi' ), via, user )
		: via;
}

/**
 * Body of a timeline entry: the note, or the changes as "Field: old → new" lines.
 *
 * @param {Object} activity Activity.
 * @param {Object} labels   Custom field labels by key.
 * @return {string[]} Lines.
 */
export function activityBody( activity, labels = {} ) {
	if ( activity.body ) {
		return [ activity.body ];
	}
	const show = ( value ) => {
		// Choices logged before 1.0.1 are JSON text ("[\"A\",\"B\"]"): show them as a list too.
		if ( 'string' === typeof value && value.startsWith( '[' ) ) {
			try {
				const list = JSON.parse( value );
				value = Array.isArray( list ) ? list : value;
			} catch {}
		}
		if ( Array.isArray( value ) ) {
			return value.length ? value.join( ', ' ) : '—';
		}
		return value === null || value === undefined || value === ''
			? '—'
			: String( value );
	};
	if ( 'form_submitted' === activity.type ) {
		const results = {
			created: __( 'New contact created', 'kwazi' ),
			// Since 1.0.13 a form only links (mode linked); older entries keep their own text.
			matched:
				'linked' === activity.data?.mode
					? __(
							'Linked to this contact; their details stayed as they were',
							'kwazi'
						)
					: 'overwrite' === activity.data?.mode
					? __(
							'Existing contact updated with these details',
							'kwazi'
						)
					: __(
							'Missing details added to the existing contact; nothing was replaced',
							'kwazi'
						),
		};
		return results[ activity.data?.result ]
			? [ results[ activity.data.result ] ]
			: [];
	}
	if ( activity.data?.reason ) {
		/* translators: %s: reason given by the team */
		return [ sprintf( __( 'Reason: %s', 'kwazi' ), activity.data.reason ) ];
	}
	const differences = activity.data?.differences;
	if ( differences ) {
		return Object.entries( differences ).map( ( [ key, value ] ) =>
			sprintf(
				/* translators: 1: field label, 2: value of the merged record that was not kept */
				__( 'Not saved · %1$s: %2$s', 'kwazi' ),
				fieldLabel( key, labels ),
				show( value )
			)
		);
	}
	const changes = activity.data?.changes;
	if ( ! changes ) {
		return [];
	}
	const touches = {
		first: __( 'First source', 'kwazi' ),
		last: __( 'Last source', 'kwazi' ),
	};
	return Object.entries( changes ).flatMap( ( [ key, [ before, after ] ] ) =>
		'attribution' === key
			? Object.keys( touches )
					.filter(
						( touch ) =>
							JSON.stringify( before?.[ touch ] ?? null ) !==
							JSON.stringify( after?.[ touch ] ?? null )
					)
					.map(
						( touch ) =>
							`${ touches[ touch ] }: ${ touchLabel(
								before?.[ touch ]
							) } → ${ touchLabel( after?.[ touch ] ) }`
					)
			: [
					`${ fieldLabel( key, labels ) }: ${ show(
						before
					) } → ${ show( after ) }`,
				]
	);
}

/**
 * Why two organizations may be the same: "same name, same VAT number".
 *
 * @param {string[]} reasons name, vat_number and/or email.
 * @return {string} Text.
 */
export function duplicateReasons( reasons ) {
	const labels = {
		name: __( 'same name', 'kwazi' ),
		vat_number: __( 'same VAT number', 'kwazi' ),
		email: __( 'same email address', 'kwazi' ),
	};
	return reasons.map( ( reason ) => labels[ reason ] || reason ).join( ', ' );
}

/**
 * "Note · 3 days ago" for list columns.
 *
 * @param {Object|null} last    { type, created_at }.
 * @param {Object}      options Options for relativeTime().
 * @return {string} Label.
 */
export function lastActivityLabel( last, options = {} ) {
	if ( ! last ) {
		return '—';
	}
	return `${ TYPE_LABELS[ last.type ] || last.type } · ${ relativeTime( last.created_at, options ) }`;
}

/**
 * Message for a field error code from the API.
 *
 * @param {string} code Error code.
 * @return {string} Message.
 */
export function errorMessage( code ) {
	const messages = {
		required: __( 'This field is required.', 'kwazi' ),
		too_long: __( 'This is too long.', 'kwazi' ),
		below_minimum: __( 'This number is too small.', 'kwazi' ),
		above_maximum: __( 'This number is too large.', 'kwazi' ),
		below_min: __( 'The highest number is below the lowest.', 'kwazi' ),
		not_a_number_field: __(
			'Only number fields can have a lowest and highest number.',
			'kwazi'
		),
		invalid: __( 'This value is not valid.', 'kwazi' ),
		invalid_email: __( 'Enter a valid email address.', 'kwazi' ),
		invalid_phone: __(
			'Use digits, spaces and + ( ) . / - only.',
			'kwazi'
		),
		invalid_url: __( 'Enter a valid web address.', 'kwazi' ),
		invalid_number: __( 'Enter a number.', 'kwazi' ),
		invalid_color: __( 'Choose a colour.', 'kwazi' ),
		out_of_range: __(
			'This number is outside the allowed range.',
			'kwazi'
		),
		invalid_date: __( 'Enter a date as YYYY-MM-DD.', 'kwazi' ),
		invalid_option: __( 'Choose one of the options.', 'kwazi' ),
		invalid_country: __(
			'Use a two-letter country code, e.g. BE.',
			'kwazi'
		),
		invalid_vat: __(
			'Start with the country code, e.g. BE0123456789.',
			'kwazi'
		),
		invalid_owner: __(
			'This person can’t be the owner of contacts.',
			'kwazi'
		),
		name_email_or_phone_required: __(
			'Add a name, an email address or a phone number.',
			'kwazi'
		),
		unknown_field: __( 'This field doesn’t exist.', 'kwazi' ),
		duplicate: __( 'This is already on the form.', 'kwazi' ),
		too_many: __( 'There are too many.', 'kwazi' ),
		immutable: __( 'This can’t be changed anymore.', 'kwazi' ),
		too_large: __( 'The file is larger than 5 MB.', 'kwazi' ),
		empty: __( 'The file has no rows below the column names.', 'kwazi' ),
		too_many_columns: __( 'The file has more than 100 columns.', 'kwazi' ),
		in_use: __( 'Something else already uses this.', 'kwazi' ),
		reserved: __(
			'WordPress already uses this address. Choose another one.',
			'kwazi'
		),
		invalid_host: __(
			'Use only the address, for example team.yourdomain.com (without https:// or a port).',
			'kwazi'
		),
		same_as_site: __(
			'This is your website’s own address. Use another one, like team.yourdomain.com.',
			'kwazi'
		),
		no_two_factor_plugin: __(
			'Install and activate a two-factor plugin first.',
			'kwazi'
		),
		too_many_rows: __(
			'The file has more than 50,000 rows. Split it into smaller files.',
			'kwazi'
		),
		invalid_time: __( 'Use a start time before the end time.', 'kwazi' ),
		overlap: __( 'These hours overlap.', 'kwazi' ),
		invalid_staff: __(
			'Choose team members who have access to Kwazi.',
			'kwazi'
		),
		in_past: __( 'Choose a time in the future.', 'kwazi' ),
		not_found: __( 'This no longer exists.', 'kwazi' ),
		needs_email: __(
			'Choose a form with a required email field.',
			'kwazi'
		),
		needs_phone: __(
			'An appointment by phone needs a form with a phone field.',
			'kwazi'
		),
		not_allowed: __(
			'Use a public web address that starts with https://.',
			'kwazi'
		),
		unknown_event: __( 'Choose events from the list.', 'kwazi' ),
		exists_not_visible: __(
			'A contact with this email address exists, but you can’t see it.',
			'kwazi'
		),
	};
	return messages[ code ] || code;
}

/**
 * A web address that is safe to use as a link: http(s) only, never javascript: or data:.
 * The server already refuses other schemes; this guards data that got in another way.
 *
 * @param {string} url Stored address.
 * @return {string|null} The address, or null when it must not become a link.
 */
export function safeUrl( url ) {
	return /^https?:\/\//i.test( String( url || '' ).trim() )
		? url.trim()
		: null;
}

/**
 * What "Undo" sends for a change made by a form or online booking: the old values, but only for
 * fields that still hold the value that change wrote (a later edit is never undone by accident).
 * Email, tags, the marketing status and the origin are never part of it.
 *
 * @param {Object} changes Changes of an "updated" activity: key => [old, new].
 * @param {Object} contact The contact as it is now.
 * @return {Object|null} Body for PATCH /contacts/{id}?mode=overwrite, or null when nothing can be undone.
 */
export function revertPatch( changes, contact ) {
	const same = ( a, b ) =>
		JSON.stringify( a ?? '' ) === JSON.stringify( b ?? '' );
	const patch = {};
	const fields = {};
	Object.entries( changes || {} ).forEach( ( [ key, [ before, after ] ] ) => {
		if ( [ 'email', 'tags', 'marketing', 'attribution' ].includes( key ) ) {
			return;
		}
		if ( key.startsWith( 'fields.' ) ) {
			const field = key.slice( 7 );
			if ( same( contact.fields?.[ field ], after ) ) {
				fields[ field ] = before ?? '';
			}
		} else if ( same( contact[ key ], after ) ) {
			patch[ key ] = before ?? '';
		}
	} );
	if ( Object.keys( fields ).length ) {
		patch.fields = fields;
	}
	return Object.keys( patch ).length ? patch : null;
}
