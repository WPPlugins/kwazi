/**
 * Consents on the contact card: the newest per purpose, the older ones kept as history (GDPR
 * art. 7: which text was agreed to and when).
 */

/**
 * Groups consents per purpose.
 *
 * @param {Array} consents Consents, oldest first (as the API sends them).
 * @return {Array<{latest: Object, earlier: Array}>} One group per purpose; the most recently changed purpose first, history newest first.
 */
export function latestPerPurpose( consents ) {
	const groups = new Map();
	for ( const consent of consents.slice().reverse() ) {
		const group = groups.get( consent.purpose );
		if ( group ) {
			group.earlier.push( consent );
		} else {
			groups.set( consent.purpose, { latest: consent, earlier: [] } );
		}
	}
	return [ ...groups.values() ];
}
