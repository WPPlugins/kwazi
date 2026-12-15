/**
 * Readable names for where contacts come from (docs/specs/herkomst.md).
 */
import { __, sprintf } from '@wordpress/i18n';

const ADS = {
	'google/cpc': 'Google Ads',
	'meta/paid-social': 'Meta ads',
	'microsoft/cpc': 'Microsoft Ads',
};

const capital = ( text ) => text.charAt( 0 ).toUpperCase() + text.slice( 1 );

/**
 * A source and medium as people say it: "Google Ads", "Google (search)", "Direct".
 *
 * @param {string} source Source ('' = unknown).
 * @param {string} medium Medium.
 * @return {string} Label.
 */
export function sourceLabel( source, medium ) {
	if ( ! source ) {
		return __( 'Unknown', 'kwazi' );
	}
	if ( '(direct)' === source ) {
		return __( 'Direct', 'kwazi' );
	}
	if ( ADS[ `${ source }/${ medium }` ] ) {
		return ADS[ `${ source }/${ medium }` ];
	}
	if ( 'organic' === medium ) {
		/* translators: %s: search engine, e.g. Google */
		return sprintf( __( '%s (search)', 'kwazi' ), capital( source ) );
	}
	if ( 'referral' === medium ) {
		/* translators: %s: host name of the website that linked, e.g. blog.example.org */
		return sprintf( __( '%s (link)', 'kwazi' ), source );
	}
	return medium ? `${ source } / ${ medium }` : source;
}

/**
 * Label of a touch, or of none.
 *
 * @param {Object|null} touch Touch from the API.
 * @return {string} Label.
 */
export function touchLabel( touch ) {
	return touch ? sourceLabel( touch.source, touch.medium ) : __( 'Unknown', 'kwazi' );
}
