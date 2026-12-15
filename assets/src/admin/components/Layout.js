/**
 * The Kwazi app frame: logo, app navigation and the current screen. On a phone the navigation is a
 * bar at the bottom with the daily screens and "More" for the rest (mockup Mobiel).
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { href } from '../lib/router';
import config, { appOn } from '../lib/config';
import logo from '../../../images/kwazi-logo.png';

const ICONS = {
	overview: (
		<>
			<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
			<polyline points="9 22 9 12 15 12 15 22" />
		</>
	),
	contacts: (
		<>
			<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
			<circle cx="9" cy="7" r="4" />
			<path d="M22 21v-2a4 4 0 0 0-3-3.87" />
			<path d="M16 3.13a4 4 0 0 1 0 7.75" />
		</>
	),
	organizations: (
		<>
			<rect x="3" y="3" width="18" height="18" rx="2" />
			<path d="M9 3v18" />
		</>
	),
	calendar: (
		<>
			<rect x="3" y="4" width="18" height="18" rx="2" />
			<line x1="16" y1="2" x2="16" y2="6" />
			<line x1="8" y1="2" x2="8" y2="6" />
			<line x1="3" y1="10" x2="21" y2="10" />
		</>
	),
	services: (
		<>
			<rect x="2" y="7" width="20" height="14" rx="2" />
			<path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" />
		</>
	),
	forms: (
		<>
			<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
			<polyline points="14 2 14 8 20 8" />
			<line x1="16" y1="13" x2="8" y2="13" />
			<line x1="16" y1="17" x2="8" y2="17" />
		</>
	),
	apps: (
		<>
			<rect x="3" y="3" width="7" height="7" rx="1" />
			<rect x="14" y="3" width="7" height="7" rx="1" />
			<rect x="3" y="14" width="7" height="7" rx="1" />
			<rect x="14" y="14" width="7" height="7" rx="1" />
		</>
	),
	more: (
		<>
			<circle cx="5" cy="12" r="1" />
			<circle cx="12" cy="12" r="1" />
			<circle cx="19" cy="12" r="1" />
		</>
	),
	integrations: (
		<>
			<path d="M9 17H7A5 5 0 0 1 7 7h2" />
			<path d="M15 7h2a5 5 0 1 1 0 10h-2" />
			<line x1="8" y1="12" x2="16" y2="12" />
		</>
	),
	support: (
		<>
			<circle cx="12" cy="12" r="10" />
			<path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
			<line x1="12" y1="17" x2="12.01" y2="17" />
		</>
	),
	settings: (
		<>
			<line x1="4" y1="21" x2="4" y2="14" />
			<line x1="4" y1="10" x2="4" y2="3" />
			<line x1="12" y1="21" x2="12" y2="12" />
			<line x1="12" y1="8" x2="12" y2="3" />
			<line x1="20" y1="21" x2="20" y2="16" />
			<line x1="20" y1="12" x2="20" y2="3" />
			<line x1="1" y1="14" x2="7" y2="14" />
			<line x1="9" y1="8" x2="15" y2="8" />
			<line x1="17" y1="16" x2="23" y2="16" />
		</>
	),
};

/**
 * App frame.
 *
 * @param {Object} props          Props.
 * @param {string} props.section  Active section.
 * @param {*}      props.children Screen.
 * @return {Element} Layout.
 */
export default function Layout( { section, children } ) {
	const [ menu, setMenu ] = useState( false );
	// A new screen closes the menu of a phone.
	useEffect( () => setMenu( false ), [ section ] );
	const booking = appOn( 'booking' );
	// The work of every day, then what is set up once (mockup Main).
	const groups = [
		[
			[ 'overview', __( 'Overview', 'kwazi' ), true ],
			[ 'contacts', config.terms.contacts, true ],
			[ 'organizations', __( 'Organizations', 'kwazi' ), true ],
			[ 'calendar', __( 'Calendar', 'kwazi' ), booking ],
			[
				'services',
				booking
					? sprintf(
							/* translators: %s: the word for services, e.g. Services */
							__( '%s & team', 'kwazi' ),
							config.terms.services
						)
					: __( 'Team', 'kwazi' ),
				// The team stays without Booking (B87); only services and hours go.
				true,
			],
			[ 'forms', __( 'Forms', 'kwazi' ), appOn( 'forms' ) ],
		],
		[
			[ 'apps', __( 'Apps', 'kwazi' ), config.can.manage ],
			[
				'integrations',
				__( 'Integrations', 'kwazi' ),
				config.can.integrations,
			],
			[ 'settings', __( 'Settings', 'kwazi' ), config.can.manage ],
			[ 'support', __( 'Help & support', 'kwazi' ), true ],
		],
	].map( ( group ) => group.filter( ( [ , , visible ] ) => visible ) );
	const link = ( key ) =>
		href(
			{
				settings: 'settings/general',
				integrations: 'integrations/apps',
				services: booking ? 'services' : 'services/team',
			}[ key ] || key
		);
	const icon = ( key ) => (
		<svg
			aria-hidden="true"
			width="18"
			height="18"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
		>
			{ ICONS[ key ] }
		</svg>
	);
	const bar = [
		[ 'overview', __( 'Today', 'kwazi' ) ],
		...( booking ? [ [ 'calendar', __( 'Calendar', 'kwazi' ) ] ] : [] ),
		[ 'contacts', config.terms.contacts ],
	];

	return (
		<div className={ `kw-frame${ menu ? ' is-menu-open' : '' }` }>
			<nav
				id="kw-nav"
				className="kw-nav"
				aria-label={ __( 'Kwazi navigation', 'kwazi' ) }
			>
				<img className="kw-nav__logo" src={ logo } alt="Kwazi" />
				{ groups.map( ( group, index ) => (
					<div key={ index } className="kw-nav__group">
						{ group.map( ( [ key, label ] ) => (
							<a
								key={ key }
								href={ link( key ) }
								className={ `kw-nav__item${ section === key ? ' is-active' : '' }` }
								aria-current={
									section === key ? 'page' : undefined
								}
							>
								{ icon( key ) }
								{ label }
							</a>
						) ) }
					</div>
				) ) }
			</nav>
			<main className="kw-main" tabIndex={ -1 }>
				{ children }
			</main>
			<nav
				className="kw-tabbar"
				aria-label={ __( 'Kwazi navigation', 'kwazi' ) }
			>
				{ bar.map( ( [ key, label ] ) => (
					<a
						key={ key }
						href={ link( key ) }
						className={ section === key ? 'is-active' : '' }
						aria-current={ section === key ? 'page' : undefined }
					>
						{ icon( key ) }
						{ label }
					</a>
				) ) }
				<button
					type="button"
					aria-expanded={ menu }
					aria-controls="kw-nav"
					className={
						menu || ! bar.some( ( [ key ] ) => key === section )
							? 'is-active'
							: ''
					}
					onClick={ () => setMenu( ! menu ) }
				>
					{ icon( 'more' ) }
					{ __( 'More', 'kwazi' ) }
				</button>
			</nav>
		</div>
	);
}
