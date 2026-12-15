/**
 * Settings → General (mockup Algemeen): business details, region (WordPress's time zone and week
 * start, Kwazi's currency) and the trusted proxy header. The words for contacts, appointments and
 * services come from the kwazi_terminology filter (sector add-ons), not from this screen.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { countryName } from '../lib/phone';
import config from '../lib/config';
import SettingsNav from '../components/SettingsNav';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	Loading,
	Notice,
	TitleHelp,
} from '../components/ui';

const BUSINESS = [
	[ 'name', __( 'Business name', 'kwazi' ), 'text' ],
	[
		'email',
		__( 'Business email', 'kwazi' ),
		'email',
		__(
			'Where clients can reach you, for example info@yourbusiness.com. When a client replies to a booking email, the reply goes here, and calendar invitations come from it. Left empty, clients can’t reply to booking emails.',
			'kwazi'
		),
	],
	[ 'phone', __( 'Phone', 'kwazi' ), 'tel' ],
	[ 'vat', __( 'VAT number', 'kwazi' ), 'text' ],
	[ 'address', __( 'Address', 'kwazi' ), 'text' ],
];

const CURRENCIES = [
	'EUR',
	'USD',
	'GBP',
	'CHF',
	'CAD',
	'AUD',
	'NZD',
	'SEK',
	'NOK',
	'DKK',
	'PLN',
	'CZK',
	'HUF',
	'RON',
	'BGN',
	'ISK',
	'TRY',
	'ZAR',
	'JPY',
	'CNY',
	'INR',
	'SGD',
	'HKD',
	'AED',
	'ILS',
	'BRL',
	'MXN',
];

const HEADERS = {
	HTTP_CF_CONNECTING_IP: 'CF-Connecting-IP (Cloudflare)',
	HTTP_X_FORWARDED_FOR: 'X-Forwarded-For',
	HTTP_X_REAL_IP: 'X-Real-IP',
	HTTP_TRUE_CLIENT_IP: 'True-Client-IP',
};

// The language of WordPress (and the user's profile), not that of the browser.
const LOCALE = document.documentElement.lang || undefined;

/**
 * Name of a currency in the user's language, with its code.
 *
 * @param {string} code ISO 4217 code.
 * @return {string} Label.
 */
function currencyName( code ) {
	try {
		const names = new Intl.DisplayNames( LOCALE, { type: 'currency' } );
		return `${ names.of( code ) } (${ code })`;
	} catch {
		return code;
	}
}

/**
 * Name of a weekday in the user's language (0 = Sunday).
 *
 * @param {number} day Day.
 * @return {string} Name.
 */
function weekday( day ) {
	// 4 January 1970 was a Sunday.
	return new Intl.DateTimeFormat( LOCALE, {
		weekday: 'long',
		timeZone: 'UTC',
	} ).format( new Date( Date.UTC( 1970, 0, 4 + day ) ) );
}

/**
 * General settings screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsGeneral() {
	const settings = useResource( '/settings/general' );
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( settings.data ) {
			setDraft( settings.data );
		}
	}, [ settings.data ] );

	const set = ( patch ) => {
		setSaved( false );
		setDraft( ( d ) => ( { ...d, ...patch } ) );
	};

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			let result = await api.patch( '/settings/general', {
				business: draft.business,
				currency: draft.currency,
				country: draft.country,
				attribution: {
					enabled: draft.attribution.enabled,
					consent: draft.attribution.consent,
					category: draft.attribution.category,
				},
			} );
			// The trusted proxy header has its own route (only in person).
			if ( draft.ip_header !== result.ip_header ) {
				result = await api.put( '/settings/general/ip-header', {
					ip_header: draft.ip_header,
				} );
			}
			setDraft( result );
			setSaved( true );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
	};

	const currencies = draft
		? [ ...new Set( [ draft.currency, ...CURRENCIES ] ) ]
		: [];

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="general" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'General', 'kwazi' ) }</h1>
					</div>
				</header>
				<ErrorNotice error={ settings.error } />
				{ ! draft && ! settings.error && <Loading /> }
				{ draft && (
					<form className="kw-form" onSubmit={ save } noValidate>
						{ saved && (
							<Notice status="success">
								{ __( 'Settings saved.', 'kwazi' ) }
							</Notice>
						) }
						{ error && ! Object.keys( errors ).length && (
							<ErrorNotice error={ error } />
						) }
						<fieldset disabled={ busy } className="kw-form">
							<section className="kw-card kw-form">
								<TitleHelp
									title={ __( 'Business details', 'kwazi' ) }
									help={ __(
										'Used in emails, calendar files and on your public booking pages.',
										'kwazi'
									) }
								/>
								<div className="kw-grid">
									{ BUSINESS.map(
										( [ key, label, type, hint ] ) => (
											<Field
												key={ key }
												label={ label }
												help={ hint }
												error={
													errors[
														`business.${ key }`
													]
												}
											>
												<input
													type={ type }
													value={
														draft.business[ key ]
													}
													onChange={ ( e ) =>
														set( {
															business: {
																...draft.business,
																[ key ]:
																	e.target
																		.value,
															},
														} )
													}
												/>
											</Field>
										)
									) }
								</div>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Region', 'kwazi' ) }</h2>
								<div className="kw-grid">
									<Field
										label={ __( 'Time zone', 'kwazi' ) }
										hint={ __(
											'Set in WordPress.',
											'kwazi'
										) }
									>
										<input
											type="text"
											value={ draft.timezone }
											readOnly
										/>
									</Field>
									<Field
										label={ __(
											'Week starts on',
											'kwazi'
										) }
										hint={ __(
											'Set in WordPress.',
											'kwazi'
										) }
									>
										<input
											type="text"
											value={ weekday(
												draft.week_start
											) }
											readOnly
										/>
									</Field>
									<Field
										label={ __( 'Currency', 'kwazi' ) }
										error={ errors.currency }
										hint={ __(
											'For prices of services.',
											'kwazi'
										) }
									>
										<select
											value={ draft.currency }
											onChange={ ( e ) =>
												set( {
													currency: e.target.value,
												} )
											}
										>
											{ currencies.map( ( code ) => (
												<option
													key={ code }
													value={ code }
												>
													{ currencyName( code ) }
												</option>
											) ) }
										</select>
									</Field>
									<Field
										label={ __(
											'Default country for phone numbers',
											'kwazi'
										) }
										error={ errors.country }
										help={ __(
											'Chosen first next to the phone field in your forms and on the contact page; your clients and your team can pick another country for each number. Imported numbers that start with 0 get the code of this country, for example 0470 12 34 56 becomes +32 470 12 34 56 for Belgium.',
											'kwazi'
										) }
									>
										<select
											value={ draft.country }
											onChange={ ( e ) =>
												set( {
													country: e.target.value,
												} )
											}
										>
											{ draft.countries.map( ( code ) => (
												<option
													key={ code }
													value={ code }
												>
													{ countryName( code ) }
												</option>
											) ) }
											<option value="">
												{ __(
													'None (keep numbers as typed)',
													'kwazi'
												) }
											</option>
										</select>
									</Field>
								</div>
								<p className="kw-muted">
									{ __(
										'Language and date format follow your WordPress settings, and each person’s own profile language.',
										'kwazi'
									) }
									{ config.wpSettings && (
										<>
											{ ' ' }
											<a href={ config.wpSettings }>
												{ __(
													'WordPress settings',
													'kwazi'
												) }
											</a>
										</>
									) }
								</p>
							</section>
							<OriginSettings
								value={ draft.attribution }
								errors={ errors }
								onChange={ ( patch ) =>
									set( {
										attribution: {
											...draft.attribution,
											...patch,
										},
									} )
								}
							/>
							<section className="kw-card kw-form">
								<TitleHelp
									title={ __(
										'Visitor IP addresses (advanced)',
										'kwazi'
									) }
									help={ __(
										'Kwazi uses visitors’ IP addresses to stop spam and too many bookings from one person. If your website runs behind a service like Cloudflare, every visitor seems to have the same address: then choose what that service passes on. Not sure? Leave this as it is. A wrong choice makes the protection weaker.',
										'kwazi'
									) }
								/>
								<Field
									label={ __(
										'Read the visitor’s IP address from',
										'kwazi'
									) }
									error={ errors.ip_header }
									hint={
										draft.ip_headers_seen.length
											? sprintf(
													/* translators: %s: list of header names */
													__(
														'Your website receives: %s.',
														'kwazi'
													),
													draft.ip_headers_seen
														.map(
															( h ) =>
																HEADERS[ h ] ||
																h
														)
														.join( ', ' )
												)
											: __(
													'Your website receives none of these, so it probably isn’t behind such a service.',
													'kwazi'
												)
									}
								>
									<select
										value={ draft.ip_header }
										onChange={ ( e ) =>
											set( { ip_header: e.target.value } )
										}
									>
										<option value="">
											{ __(
												'The direct connection (most websites)',
												'kwazi'
											) }
										</option>
										{ draft.ip_headers.map( ( header ) => (
											<option
												key={ header }
												value={ header }
											>
												{ HEADERS[ header ] || header }
											</option>
										) ) }
									</select>
								</Field>
							</section>
						</fieldset>
						<div className="kw-actions">
							<Button
								variant="primary"
								type="submit"
								disabled={ busy }
							>
								{ __( 'Save settings', 'kwazi' ) }
							</Button>
						</div>
					</form>
				) }
			</div>
		</div>
	);
}

/**
 * Where contacts come from (docs/specs/herkomst.md): on or off, and how the visitor's cookie
 * consent reaches Kwazi.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.value    Attribution settings from GET /settings/general.
 * @param {Object}   props.errors   Errors by key.
 * @param {Function} props.onChange Called with the changed settings.
 * @return {Element} Section.
 */
function OriginSettings( { value, errors, onChange } ) {
	const tag = `<script>window.kwaziAttributionConfig = { granted: true };</script>\n<script src="${ value.script_url }" defer></script>`;
	return (
		<section className="kw-card kw-form">
			<TitleHelp
				title={ __( 'Where contacts come from', 'kwazi' ) }
				help={ __(
					'Kwazi remembers how a visitor found your website (a campaign link, an ad, a search engine or another site) and shows it on the contact record when they send a form or book. Only after the visitor accepts cookies; your privacy policy gets a paragraph about it.',
					'kwazi'
				) }
			/>
			<Check
				checked={ value.enabled }
				onChange={ ( enabled ) => onChange( { enabled } ) }
			>
				{ __(
					'Keep the first and last source of new contacts',
					'kwazi'
				) }
			</Check>
			{ value.enabled && (
				<>
					<Field
						label={ __( 'Cookie consent comes from', 'kwazi' ) }
						error={ errors[ 'attribution.consent' ] }
					>
						<select
							value={ value.consent }
							onChange={ ( e ) =>
								onChange( { consent: e.target.value } )
							}
						>
							<option value="auto">
								{ __(
									'My cookie plugin, found automatically (recommended)',
									'kwazi'
								) }
							</option>
							<option value="gtm">
								{ __( 'Google Tag Manager', 'kwazi' ) }
							</option>
							<option value="custom">
								{ __( 'My own code', 'kwazi' ) }
							</option>
						</select>
					</Field>
					{ 'auto' === value.consent && (
						<>
							<Field
								label={ __( 'Cookie category', 'kwazi' ) }
								error={ errors[ 'attribution.category' ] }
							>
								<select
									value={ value.category }
									onChange={ ( e ) =>
										onChange( { category: e.target.value } )
									}
								>
									<option value="marketing">
										{ __( 'Marketing', 'kwazi' ) }
									</option>
									<option value="statistics">
										{ __( 'Statistics', 'kwazi' ) }
									</option>
								</select>
							</Field>
							{ value.consent_api ||
							value.cookie_tools?.length ? (
								<p className="kw-muted">
									{ sprintf(
										/* translators: %s: names of cookie plugins, e.g. Complianz */
										__( 'Recognised: %s.', 'kwazi' ),
										[
											...( value.consent_api
												? [ 'WP Consent API' ]
												: [] ),
											...( value.cookie_tools || [] ),
										].join( ', ' )
									) }
								</p>
							) : (
								<Notice status="warning">
									{ __(
										'Kwazi found no cookie plugin it knows. It works with Complianz, CookieYes, Cookiebot and every plugin with the WP Consent API. Until a visitor agrees in one of them, Kwazi keeps nothing. With Borlabs Cookie, Real Cookie Banner, Google Consent Mode or IAB TCF, also install the WP Consent API plugin: without it Kwazi can’t check the consent on the server and keeps nothing.',
										'kwazi'
									) }
								</Notice>
							) }
							{ ! value.consent_api &&
								( value.cookie_tools?.includes(
									'Real Cookie Banner'
								) ||
									value.cookie_tools?.includes(
										'Borlabs Cookie'
									) ) && (
									<Notice status="info">
										{ __(
											'With Borlabs Cookie or Real Cookie Banner, Kwazi needs the WP Consent API plugin to check a visitor’s consent on the server. Without it, Kwazi keeps nothing.',
											'kwazi'
										) }
									</Notice>
								) }
						</>
					) }
					{ 'gtm' === value.consent && (
						<Field
							label={ __(
								'Tag for Google Tag Manager',
								'kwazi'
							) }
							help={ __(
								'In Tag Manager, add a tag of the type Custom HTML with this code. Trigger: All Pages. Under Consent settings, require consent for ad_storage (or analytics_storage). Tag Manager then loads it only after the visitor agrees. When a visitor withdraws consent, let your cookie tool call window.kwaziAttribution.revoke().',
								'kwazi'
							) }
						>
							<textarea readOnly rows={ 3 } value={ tag } />
						</Field>
					) }
					{ 'custom' === value.consent && (
						<p className="kw-muted">
							{ __(
								'Call window.kwaziAttribution.grant() when the visitor accepts cookies, and window.kwaziAttribution.revoke() when they withdraw.',
								'kwazi'
							) }
						</p>
					) }
				</>
			) }
		</section>
	);
}
