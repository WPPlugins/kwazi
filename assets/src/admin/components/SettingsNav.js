/**
 * Sections of the settings: General, Fields, Appearance (forms and the booking widget) and Booking when
 * those apps are on, Portal, Roles & visibility for who may give roles, Privacy & data, and Apps.
 */
import { __ } from '@wordpress/i18n';
import config, { appOn } from '../lib/config';
import { SubNav } from './ui';

/**
 * Side navigation of the settings.
 *
 * @param {Object} props         Props.
 * @param {string} props.current Current section: general, fields, appearance, booking, portal, roles, privacy or apps.
 * @return {Element} Navigation.
 */
export default function SettingsNav( { current } ) {
	// The order of the mockups: the business first, then what booking and forms look like.
	const sections = [
		[ 'general', __( 'General', 'kwazi' ), true ],
		[ 'booking', __( 'Booking', 'kwazi' ), appOn( 'booking' ) ],
		[
			'appearance',
			__( 'Appearance', 'kwazi' ),
			appOn( 'forms' ) || appOn( 'booking' ),
		],
		[ 'fields', __( 'Fields', 'kwazi' ), true ],
		[ 'portal', __( 'Portal', 'kwazi' ), true ],
		[ 'roles', __( 'Roles & access', 'kwazi' ), config.can.roles ],
		[ 'privacy', __( 'Privacy & data', 'kwazi' ), true ],
		[ 'apps', __( 'Apps', 'kwazi' ), true ],
	];
	return (
		<SubNav
			title={ __( 'Settings', 'kwazi' ) }
			label={ __( 'Settings sections', 'kwazi' ) }
			current={ current }
			items={ sections
				.filter( ( [ , , shown ] ) => shown )
				.map( ( [ key, label ] ) => [
					key,
					label,
					'apps' === key ? '#/apps' : `#/settings/${ key }`,
				] ) }
		/>
	);
}
