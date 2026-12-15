/**
 * Small helpers for the booking screens (no WordPress API, so they run in Vitest).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

export const WEEKDAYS = [
	[ 1, __( 'Monday', 'kwazi' ) ],
	[ 2, __( 'Tuesday', 'kwazi' ) ],
	[ 3, __( 'Wednesday', 'kwazi' ) ],
	[ 4, __( 'Thursday', 'kwazi' ) ],
	[ 5, __( 'Friday', 'kwazi' ) ],
	[ 6, __( 'Saturday', 'kwazi' ) ],
	[ 7, __( 'Sunday', 'kwazi' ) ],
];

export const APPOINTMENT_STATUS = {
	pending: __( 'Waiting for approval', 'kwazi' ),
	confirmed: __( 'Confirmed', 'kwazi' ),
	declined: __( 'Declined', 'kwazi' ),
	cancelled: __( 'Cancelled', 'kwazi' ),
	completed: __( 'Completed', 'kwazi' ),
	no_show: __( 'Didn’t show up', 'kwazi' ),
};

export const LOCATION_LABELS = {
	in_person: __( 'At our place', 'kwazi' ),
	client: __( 'At the client’s address', 'kwazi' ),
	phone: __( 'By phone', 'kwazi' ),
	online: __( 'Online (video call)', 'kwazi' ),
};

export const DURATIONS = [
	5, 10, 15, 20, 30, 45, 60, 75, 90, 120, 150, 180, 240, 300, 360, 480,
];
export const BUFFERS = [ 0, 5, 10, 15, 20, 30, 45, 60 ];
export const NOTICE_OPTIONS = [ null, 0, 60, 120, 240, 720, 1440, 2880 ];
export const ADVANCE_OPTIONS = [ null, 7, 14, 30, 60, 90, 180, 365 ];
export const STEP_OPTIONS = [ 0, 5, 10, 15, 20, 30, 45, 60 ];

/**
 * "30 min", "1 h", "1 h 30 min", or "None" for 0.
 *
 * @param {number} minutes Minutes.
 * @return {string} Label.
 */
export function durationLabel( minutes ) {
	if ( ! minutes ) {
		return __( 'None', 'kwazi' );
	}
	const hours = Math.floor( minutes / 60 );
	const rest = minutes % 60;
	/* translators: %d: minutes */
	const min = sprintf( __( '%d min', 'kwazi' ), rest );
	if ( ! hours ) {
		return min;
	}
	/* translators: %d: hours */
	const h = sprintf( __( '%d h', 'kwazi' ), hours );
	return rest ? `${ h } ${ min }` : h;
}

/**
 * A price in the currency of the business, in the language of the page (as the booking widget).
 *
 * @param {string|null} price    Decimal price, e.g. "180.00".
 * @param {string}      currency ISO 4217 code; without one the plain number.
 * @return {string} Price to show, '' without a price.
 */
export function formatPrice( price, currency ) {
	if ( null === price || undefined === price || '' === price ) {
		return '';
	}
	try {
		return new Intl.NumberFormat(
			globalThis.document?.documentElement.lang || undefined,
			{
				style: 'currency',
				currency,
			}
		).format( Number( price ) );
	} catch {
		return currency ? `${ price } ${ currency }` : price;
	}
}

/**
 * One line about a service: length, price, place and who does it.
 *
 * @param {Object} service  Service from the API.
 * @param {Object} names    Staff names by user id.
 * @param {string} currency ISO 4217 code of the business.
 * @return {string} Summary.
 */
export function serviceSummary( service, names, currency ) {
	const who = ( service.staff || [] )
		.map( ( id ) => names[ id ] )
		.filter( Boolean );
	return [
		durationLabel( service.duration_min ),
		formatPrice( service.price, currency ),
		LOCATION_LABELS[ service.location_type ],
		who.length ? who.join( ', ' ) : __( 'Nobody yet', 'kwazi' ),
	]
		.filter( Boolean )
		.join( ' · ' );
}

/**
 * Blocks by start time.
 *
 * @param {Array} blocks [start, end] pairs.
 * @return {Array} Sorted copy.
 */
export function sortBlocks( blocks ) {
	return [ ...blocks ].sort( ( a, b ) => a[ 0 ].localeCompare( b[ 0 ] ) );
}

/**
 * A copy of the week with Monday's blocks on Tuesday to Friday; the weekend stays.
 *
 * @param {Object} hours Blocks per weekday.
 * @return {Object} New hours.
 */
export function copyMondayToWeekdays( hours ) {
	const copy = { ...hours };
	const monday = hours[ 1 ] || [];
	[ 2, 3, 4, 5 ].forEach( ( day ) => {
		copy[ day ] = monday.map( ( block ) => [ ...block ] );
	} );
	return copy;
}

/**
 * "3 days a week" or a hint that nothing is set.
 *
 * @param {Object} hours Blocks per weekday.
 * @return {string} Summary.
 */
export function hoursSummary( hours ) {
	const days = Object.values( hours || {} ).filter(
		( blocks ) => blocks && blocks.length
	).length;
	return days
		? sprintf(
				/* translators: %d: number of days */
				_n( '%d day a week', '%d days a week', days, 'kwazi' ),
				days
			)
		: __( 'No working hours yet', 'kwazi' );
}

/**
 * A block to add after the last one: an hour later, four hours long (09:00–17:00 on an empty day).
 *
 * @param {Array} blocks Existing [start, end] blocks.
 * @return {Array} New [start, end].
 */
export function nextBlock( blocks ) {
	if ( ! blocks.length ) {
		return [ '09:00', '17:00' ];
	}
	const toMinutes = ( time ) => {
		const [ h, m ] = time.split( ':' ).map( Number );
		return h * 60 + m;
	};
	const toTime = ( minutes ) => {
		const capped = Math.min( minutes, 23 * 60 + 55 );
		return `${ String( Math.floor( capped / 60 ) ).padStart( 2, '0' ) }:${ String( capped % 60 ).padStart( 2, '0' ) }`;
	};
	const start =
		toMinutes( sortBlocks( blocks )[ blocks.length - 1 ][ 1 ] ) + 60;
	return [ toTime( start ), toTime( start + 240 ) ];
}

/**
 * Option text for the minimum notice.
 *
 * @param {number|null} minutes Minutes, or null for the default of the site.
 * @return {string} Label.
 */
export function noticeLabel( minutes ) {
	if ( null === minutes ) {
		return __( 'Same as the general setting', 'kwazi' );
	}
	if ( 0 === minutes ) {
		return __( 'No minimum', 'kwazi' );
	}
	/* translators: %s: duration, e.g. "2 h" */
	return sprintf( __( '%s ahead', 'kwazi' ), durationLabel( minutes ) );
}

/**
 * Forms that can be the details step: a required email field, so every booking has a contact to
 * mail. The chosen form stays in the list even if it no longer qualifies, so the choice shows truthfully.
 *
 * @param {Array}       forms  Forms from the API.
 * @param {number|null} chosen Id of the chosen form.
 * @return {Array} Forms to offer.
 */
export function bookingForms( forms, chosen ) {
	return ( forms || [] ).filter(
		( form ) =>
			form.id === chosen ||
			( form.definition?.elements || [] ).some(
				( element ) =>
					'field' === element.type &&
					'contact.email' === element.target &&
					element.required
			)
	);
}

/**
 * Hours as GET /staff/{id}/hours gives them (every ISO weekday, an empty list for a day off), as
 * one block per day for the setup guide. Without any hours yet: Monday to Friday, 9 to 5.
 *
 * @param {Object|Array|null} hours Blocks by ISO weekday.
 * @return {Object} Weekday "1"…"7" → {on, from, to}.
 */
export function weekForm( hours ) {
	const known = hours && ! Array.isArray( hours ) ? hours : {};
	const any = Object.values( known ).some(
		( blocks ) => Array.isArray( blocks ) && blocks.length > 0
	);
	return Object.fromEntries(
		[ '1', '2', '3', '4', '5', '6', '7' ].map( ( day ) => {
			const block = known[ day ]?.[ 0 ];
			return [
				day,
				block
					? { on: true, from: block[ 0 ], to: block[ 1 ] }
					: {
							on: ! any && Number( day ) <= 5,
							from: '09:00',
							to: '17:00',
						},
			];
		} )
	);
}
