/**
 * Contact filters on appointments (decided 2026-10-16): a choice in the list → the query of
 * GET /contacts and the export. Moments in ISO 8601 UTC, from now.
 */

const iso = ( time ) =>
	new Date( time ).toISOString().replace( /\.\d{3}Z$/, 'Z' );
const DAY = 86400000;

export const APPOINTMENT_CHOICES = [
	'recent30',
	'upcoming',
	'none90',
	'none180',
	'none365',
];

/**
 * The query of an appointment choice.
 *
 * @param {string} choice One of APPOINTMENT_CHOICES, or '' for any.
 * @param {number} now    Now, in ms.
 * @return {{appointment_from: string, appointment_to: string, no_appointment_since: string}} Query; unused keys are ''.
 */
export function appointmentFilter( choice, now = Date.now() ) {
	const out = {
		appointment_from: '',
		appointment_to: '',
		no_appointment_since: '',
	};
	if ( 'recent30' === choice ) {
		out.appointment_from = iso( now - 30 * DAY );
		out.appointment_to = iso( now );
	} else if ( 'upcoming' === choice ) {
		out.appointment_from = iso( now );
	} else if ( /^none\d+$/.test( choice ) ) {
		out.no_appointment_since = iso(
			now - Number( choice.slice( 4 ) ) * DAY
		);
	}
	return out;
}
