/**
 * Helpers for the calendar (no WordPress API, so they run in Vitest). Days are Y-m-d strings in the
 * time zone of the business; positions are minutes since midnight in that time zone.
 */
import '../../../public/date.js';
import { dates } from './config';

/**
 * A day plus a number of days.
 *
 * @param {string} day  Y-m-d.
 * @param {number} days Days to add (may be negative).
 * @return {string} Y-m-d.
 */
export function addDays( day, days ) {
	const date = new Date( day + 'T00:00:00Z' );
	date.setUTCDate( date.getUTCDate() + days );
	return date.toISOString().slice( 0, 10 );
}

/**
 * The Monday of the week of a day.
 *
 * @param {string} day Y-m-d.
 * @return {string} Y-m-d.
 */
export function weekStart( day ) {
	const weekday = ( new Date( day + 'T00:00:00Z' ).getUTCDay() + 6 ) % 7;
	return addDays( day, -weekday );
}

/**
 * Day and minutes since midnight of a moment, in a time zone.
 *
 * @param {string} iso      ISO 8601 moment.
 * @param {string} timeZone Time zone of the business.
 * @return {{day: string, minutes: number}} Position.
 */
export function zoned( iso, timeZone ) {
	const parts = {};
	new Intl.DateTimeFormat( 'en-US', {
		timeZone,
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
		hourCycle: 'h23',
	} )
		.formatToParts( new Date( iso ) )
		.forEach( ( part ) => ( parts[ part.type ] = part.value ) );
	return {
		day: `${ parts.year }-${ parts.month }-${ parts.day }`,
		minutes: Number( parts.hour ) * 60 + Number( parts.minute ),
	};
}

/**
 * Minutes since midnight of "H:i".
 *
 * @param {string} time H:i.
 * @return {number} Minutes.
 */
export function minutesOf( time ) {
	const [ hours, minutes ] = time.split( ':' ).map( Number );
	return hours * 60 + minutes;
}

/**
 * Side by side: each event gets a lane, and the number of lanes of its group of overlapping events.
 *
 * @param {Array} events Events with start and end in minutes.
 * @return {Array} The same events with lane and lanes.
 */
export function layout( events ) {
	const sorted = [ ...events ].sort(
		( a, b ) => a.start - b.start || b.end - a.end
	);
	const out = [];
	let group = [];
	let groupEnd = -1;
	const close = () => {
		const lanes = Math.max( 1, ...group.map( ( e ) => e.lane + 1 ) );
		group.forEach( ( e ) => out.push( { ...e, lanes } ) );
		group = [];
	};
	sorted.forEach( ( event ) => {
		if ( group.length && event.start >= groupEnd ) {
			close();
			groupEnd = -1;
		}
		const taken = group
			.filter( ( e ) => e.end > event.start )
			.map( ( e ) => e.lane );
		let lane = 0;
		while ( taken.includes( lane ) ) {
			lane++;
		}
		group.push( { ...event, lane } );
		groupEnd = Math.max( groupEnd, event.end );
	} );
	if ( group.length ) {
		close();
	}
	return out;
}

/**
 * The hours to show: from 8 to 18, widened to the working hours and the events.
 *
 * @param {Array} blocks Working blocks as [ "H:i", "H:i" ].
 * @param {Array} events Events with start and end in minutes.
 * @return {Array} [ first hour, last hour ].
 */
export function hourRange( blocks, events ) {
	let from = 8 * 60;
	let to = 18 * 60;
	blocks.forEach( ( [ start, end ] ) => {
		from = Math.min( from, minutesOf( start ) );
		to = Math.max( to, minutesOf( end ) );
	} );
	events.forEach( ( event ) => {
		from = Math.min( from, event.start );
		to = Math.max( to, event.end );
	} );
	return [ Math.floor( from / 60 ), Math.min( 24, Math.ceil( to / 60 ) ) ];
}

/**
 * A color per staff member, in the order of the team.
 *
 * @param {number} index Position in the team.
 * @return {string} Color class suffix 0..5.
 */
export function staffColor( index ) {
	return String( index % 6 );
}

/**
 * The UTC moment of a local day and time in the time zone of the business (also across summer and
 * winter time), as ISO 8601 for the API.
 *
 * @param {string} day      Y-m-d.
 * @param {string} time     H:i.
 * @param {string} timeZone Time zone.
 * @return {string} ISO 8601 UTC, e.g. 2026-10-26T09:00:00Z.
 */
export function toUtc( day, time, timeZone ) {
	const wanted = minutesOf( time );
	let guess = Date.parse( `${ day }T${ time }:00Z` );
	// Twice: the second pass corrects when the first guess crossed a change of offset.
	for ( let i = 0; i < 2; i++ ) {
		const shown = zoned( new Date( guess ).toISOString(), timeZone );
		let shift = 0;
		if ( shown.day > day ) {
			shift = 1440;
		} else if ( shown.day < day ) {
			shift = -1440;
		}
		guess -= ( shown.minutes + shift - wanted ) * 60000;
	}
	return new Date( guess ).toISOString().replace( '.000Z', 'Z' );
}

/**
 * The time of a moment in the time zone of the business, as the site writes times (Settings →
 * General of WordPress).
 *
 * @param {string} iso        ISO 8601.
 * @param {string} locale     Language.
 * @param {string} tz         Time zone.
 * @param {string} timeFormat PHP time format; the site's by default.
 * @return {string} Time.
 */
export function formatTime( iso, locale, tz, timeFormat = dates.timeFormat ) {
	if ( timeFormat ) {
		return globalThis.kwaziDate.format( timeFormat, new Date( iso ), {
			timeZone: tz || dates.timeZone,
			locale: locale || dates.locale,
		} );
	}
	return new Intl.DateTimeFormat( locale, {
		timeZone: tz,
		hour: '2-digit',
		minute: '2-digit',
	} ).format( new Date( iso ) );
}

/**
 * Appointments of a contact in two groups: still coming (pending or confirmed, soonest first) and
 * everything else (past, cancelled, declined; latest first).
 *
 * @param {Array} list Appointments.
 * @param {Date}  now  Now.
 * @return {{upcoming: Array, earlier: Array}} Groups.
 */
export function splitAppointments( list, now = new Date() ) {
	const time = ( a ) => Date.parse( a.starts_at );
	const coming = ( a ) =>
		[ 'pending', 'confirmed' ].includes( a.status ) &&
		time( a ) >= now.getTime();
	return {
		upcoming: list
			.filter( coming )
			.sort( ( a, b ) => time( a ) - time( b ) ),
		earlier: list
			.filter( ( a ) => ! coming( a ) )
			.sort( ( a, b ) => time( b ) - time( a ) ),
	};
}
