/**
 * Helpers for the Integrations screens (Fase 4): webhook events by app and the result of a delivery.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

const APPS = [
	[ 'contacts', [ 'contact', 'organization', 'marketing', 'note' ] ],
	[ 'forms', [ 'form', 'submission' ] ],
	[ 'appointments', [ 'appointment' ] ],
];

/**
 * Events grouped by app, in a fixed order; groups without events are left out.
 *
 * @param {string[]} events Public event names (contact.created, …).
 * @return {Array} [ [ app, events ] ].
 */
export function groupEvents( events ) {
	return APPS.map( ( [ app, prefixes ] ) => [
		app,
		events.filter( ( event ) =>
			prefixes.includes( event.split( '.' )[ 0 ] )
		),
	] ).filter( ( [ , list ] ) => list.length > 0 );
}

const ERRORS = {
	not_allowed: () => __( 'Address not allowed', 'kwazi' ),
	secret_unreadable: () => __( 'Secret needs renewing', 'kwazi' ),
};

/**
 * What happened to a delivery, as a short label and a tone for its pill.
 *
 * @param {Object} delivery Delivery from the API.
 * @return {{label: string, tone: string}} Result.
 */
export function deliveryResult( delivery ) {
	if ( 'delivered' === delivery.status ) {
		return {
			/* translators: %d: HTTP status code */
			label: sprintf( __( '%d OK', 'kwazi' ), delivery.response_code ),
			tone: 'ok',
		};
	}
	if ( 'failed' === delivery.status ) {
		return {
			label: sprintf(
				/* translators: %d: number of attempts */
				_n(
					'Failed after %d try',
					'Failed after %d tries',
					delivery.attempts,
					'kwazi'
				),
				delivery.attempts
			),
			tone: 'fail',
		};
	}
	if ( 'retrying' === delivery.status ) {
		const reason =
			delivery.response_code ||
			( ERRORS[ delivery.error ] || ( () => delivery.error ) )();
		return {
			/* translators: %s: HTTP status code or error */
			label: sprintf( __( '%s · trying again', 'kwazi' ), reason ),
			tone: 'retry',
		};
	}
	return { label: __( 'Waiting to send', 'kwazi' ), tone: 'retry' };
}

const CHANNELS = {
	app: () => __( 'Kwazi app', 'kwazi' ),
	portal: () => __( 'Portal', 'kwazi' ),
	api: () => __( 'Connected app', 'kwazi' ),
	ability: () => __( 'AI assistant', 'kwazi' ),
	import: () => __( 'Import', 'kwazi' ),
	system: () => __( 'System', 'kwazi' ),
	form: () => __( 'Form', 'kwazi' ),
	booking: () => __( 'Booking', 'kwazi' ),
	email: () => __( 'Email', 'kwazi' ),
};

/**
 * Readable name of an actor channel.
 *
 * @param {string} channel Channel.
 * @return {string} Label.
 */
export function channelLabel( channel ) {
	return ( CHANNELS[ channel ] || ( () => channel ) )();
}

/**
 * Who did it: the key or agent with the person behind it, the person, or the system.
 *
 * @param {Object} entry Audit entry from the API.
 * @return {string} Who.
 */
export function auditWho( entry ) {
	if ( ! entry.user ) {
		return entry.credential || __( 'System', 'kwazi' );
	}
	return entry.credential
		? `${ entry.credential } (${ entry.user.name })`
		: entry.user.name;
}

/**
 * What an entry was about, in one line: the object and the names of changed fields, a count, or
 * from → to. Values are never in an entry.
 *
 * @param {Object} entry Audit entry from the API.
 * @return {string} Summary.
 */
export function auditSummary( entry ) {
	const details = entry.details || {};
	let what = '';
	if ( entry.object ) {
		what =
			entry.object.label ||
			( 'contact' === entry.object.type
				? __( 'Erased contact', 'kwazi' )
				: entry.object.id || '' );
	}
	const list = ( value ) =>
		Array.isArray( value ) ? value.join( ', ' ) : String( value );
	let more = '';
	if ( Array.isArray( details.changed ) && details.changed.length ) {
		more = details.changed.join( ', ' );
	} else if ( undefined !== details.count ) {
		more = sprintf(
			/* translators: %d: number of rows */
			_n( '%d row', '%d rows', details.count, 'kwazi' ),
			details.count
		);
	} else if ( undefined !== details.to ) {
		more = `${ list( details.from ) } → ${ list( details.to ) }`;
	}
	return [ what, more ].filter( Boolean ).join( ': ' );
}
