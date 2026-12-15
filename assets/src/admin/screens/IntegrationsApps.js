/**
 * Integrations → Connect apps (docs/specs/app-directory.md): the apps Kwazi works with through
 * Zapier, with ideas of what to automate. Only links: nothing is loaded from another server.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import IntegrationsNav from '../components/IntegrationsNav';
import { SearchBox } from '../components/ui';
import { href } from '../lib/router';
import {
	apps,
	categories,
	zapierLink,
	ALL_APPS,
	KWAZI_ZAPIER_SLUG,
} from '../lib/app-directory';
import logos from '../lib/app-logos.json';

/**
 * Whether a colour is light, so the logo on it is black instead of white.
 *
 * @param {string} hex Colour without #.
 * @return {boolean} Light.
 */
const light = ( hex ) => {
	const [ r, g, b ] = [ 0, 2, 4 ].map( ( at ) =>
		parseInt( hex.slice( at, at + 2 ), 16 )
	);
	return 0.299 * r + 0.587 * g + 0.114 * b > 170;
};

/**
 * The logo of an app on a tile in its brand colour, or its first letter.
 *
 * @param {Object} props     Props.
 * @param {Object} props.app App.
 * @return {Element} Logo.
 */
export function AppLogo( { app } ) {
	const logo = app.logo && logos[ app.logo ];
	const hex = logo ? logo.hex : app.color || '6B7280';
	return (
		<span
			className={ `kw-app-logo${ light( hex ) ? ' is-light' : '' }` }
			style={ { background: `#${ hex }` } }
			aria-hidden="true"
		>
			{ logo ? (
				<svg viewBox="0 0 24 24" width="24" height="24">
					<path d={ logo.path } fill="currentColor" />
				</svg>
			) : (
				app.name.charAt( 0 )
			) }
		</span>
	);
}

/**
 * Connect apps screen.
 *
 * @return {Element} Screen.
 */
export default function IntegrationsApps() {
	const [ search, setSearch ] = useState( '' );
	const [ topic, setTopic ] = useState( '' );
	const names = categories();
	const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
	const shown = apps().filter(
		( app ) =>
			( ! topic || app.category === topic ) &&
			words.every( ( word ) =>
				`${ app.name } ${ names[ app.category ] } ${ app.ideas.join( ' ' ) }`
					.toLowerCase()
					.includes( word )
			)
	);

	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="apps" />
			<div className="kw-settings__body kw-connect">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Connect apps', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'Kwazi works with thousands of apps through Zapier: send new contacts to your email tool, put bookings in your accounting, get a message for every form… without writing code.',
								'kwazi'
							) }
						</p>
					</div>
				</header>

				<section className="kw-card kw-card--tip kw-connect__how">
					<h2>{ __( 'How it works', 'kwazi' ) }</h2>
					<ol>
						{ KWAZI_ZAPIER_SLUG ? (
							<>
								<li>
									{ __(
										'Make an API key for Zapier in API & keys. It works for Kwazi only, with your Kwazi rights.',
										'kwazi'
									) }{ ' ' }
									<a href={ href( 'integrations/api' ) }>
										{ __( 'Open API & keys', 'kwazi' ) }
									</a>
								</li>
								<li>
									{ __(
										'In Zapier, make a Zap and choose Kwazi: connect it with your website address and that key.',
										'kwazi'
									) }
								</li>
							</>
						) : (
							// Until the Kwazi app is public in Zapier: its own webhooks, as in the help article.
							<li>
								{ __(
									'In Zapier, start a Zap with “Webhooks by Zapier” → “Catch Hook”, and add its address as a webhook in Kwazi with the events you want.',
									'kwazi'
								) }{ ' ' }
								<a href={ href( 'integrations/webhooks' ) }>
									{ __( 'Open Webhooks', 'kwazi' ) }
								</a>
							</li>
						) }
						<li>
							{ KWAZI_ZAPIER_SLUG
								? __(
										'Choose the other app below, and what should happen, for example “New Form Submission” in Kwazi → “Add Subscriber” in your email tool.',
										'kwazi'
									)
								: __(
										'Choose the other app below, and what should happen, for example “Add Subscriber” in your email tool.',
										'kwazi'
									) }
						</li>
					</ol>
					<p className="kw-muted">
						{ __(
							'Zapier is a separate service with its own account and plans.',
							'kwazi'
						) }{ ' ' }
						<a href={ href( 'support/connect-other-apps' ) }>
							{ __( 'Step-by-step help', 'kwazi' ) }
						</a>
					</p>
				</section>

				<div className="kw-connect__filters">
					<SearchBox
						value={ search }
						onChange={ ( e ) => setSearch( e.target.value ) }
						placeholder={ __( 'Search apps…', 'kwazi' ) }
						aria-label={ __( 'Search apps', 'kwazi' ) }
					/>
					<div
						className="kw-connect__topics"
						role="group"
						aria-label={ __( 'Kind of app', 'kwazi' ) }
					>
						{ [
							[ '', __( 'All', 'kwazi' ) ],
							...Object.entries( names ),
						].map( ( [ key, label ] ) => (
							<button
								key={ key || 'all' }
								type="button"
								className={ `kw-connect__topic${ topic === key ? ' is-active' : '' }` }
								aria-pressed={ topic === key }
								onClick={ () => setTopic( key ) }
							>
								{ label }
							</button>
						) ) }
					</div>
				</div>

				{ shown.length ? (
					<ul className="kw-connect__grid">
						{ shown.map( ( app ) => (
							<li key={ app.slug }>
								<a
									className="kw-connect__app"
									href={ zapierLink( app ) }
									target="_blank"
									rel="noreferrer"
								>
									<span className="kw-connect__head">
										<AppLogo app={ app } />
										<span>
											<span className="kw-connect__name">
												{ app.name }
											</span>
											<span className="kw-connect__topic-name">
												{ names[ app.category ] }
											</span>
										</span>
									</span>
									<span className="kw-connect__description">
										{ app.description }
									</span>
									<span className="kw-connect__go">
										{ sprintf(
											/* translators: %s: app name, e.g. Mailchimp */
											__(
												'Connect %s in Zapier',
												'kwazi'
											),
											app.name
										) }{ ' ' }
										<span aria-hidden="true">↗</span>
										<span className="screen-reader-text">
											{ __(
												'(opens in a new tab)',
												'kwazi'
											) }
										</span>
									</span>
								</a>
							</li>
						) ) }
					</ul>
				) : (
					<p className="kw-muted">
						{ __( 'No app matches.', 'kwazi' ) }
					</p>
				) }

				<p className="kw-connect__more">
					{ __( 'Not in the list?', 'kwazi' ) }{ ' ' }
					<a href={ ALL_APPS } target="_blank" rel="noreferrer">
						{ __( 'Search all apps on Zapier', 'kwazi' ) }
					</a>
				</p>
				<p className="kw-muted kw-connect__legal">
					{ __(
						'Product names and logos are trademarks of their owners. Kwazi is not affiliated with them or with Zapier.',
						'kwazi'
					) }
				</p>
			</div>
		</div>
	);
}
