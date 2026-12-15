/**
 * Settings → Portal (mockup PortaalInstellingen): the address of the staff portal with a live
 * check, the logo and "Powered by Kwazi", and access and security.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { api, useResource } from '../lib/api';
import SettingsNav from '../components/SettingsNav';
import { formatDate } from '../lib/format';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	FileButton,
	Loading,
	Notice,
	useDebounced,
} from '../components/ui';

const IDLE = [ 1, 8, 24 ];

const PATH_STATUS = {
	invalid: __( 'Use lower-case letters, digits and hyphens.', 'kwazi' ),
	reserved: __(
		'WordPress already uses this address. Choose another one.',
		'kwazi'
	),
	in_use: __( 'A page or post already uses this address.', 'kwazi' ),
};

/**
 * Portal settings screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsPortal() {
	const settings = useResource( '/settings/portal' );
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ check, setCheck ] = useState( null );
	// Set after Check now, so a click always shows an answer, also when nothing changed.
	const [ rechecked, setRechecked ] = useState( false );
	const path = useDebounced( draft?.path ?? '', 400 );

	useEffect( () => {
		if ( settings.data ) {
			setDraft( settings.data );
		}
	}, [ settings.data ] );

	// Live check of a new path while typing.
	useEffect( () => {
		if (
			! settings.data?.pretty_urls ||
			'' === path ||
			path === settings.data.path
		) {
			setCheck( null );
			return;
		}
		let current = true;
		api.get( '/settings/portal/path', { path } )
			.then( ( result ) => current && setCheck( result ) )
			.catch( () => current && setCheck( null ) );
		return () => {
			current = false;
		};
	}, [ path, settings.data ] );

	const set = ( patch ) => {
		setSaved( false );
		setRechecked( false );
		setDraft( ( d ) => ( { ...d, ...patch } ) );
	};

	const checkedAt = formatDate( draft?.host_checked_at, { time: true } );

	const checkHost = async () => {
		setBusy( true );
		setError( null );
		try {
			setDraft( await api.post( '/settings/portal/check-host' ) );
			setRechecked( true );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const upload = async ( file ) => {
		if ( ! file ) {
			return;
		}
		setBusy( true );
		setError( null );
		try {
			const body = new window.FormData();
			body.append( 'file', file );
			const media = await apiFetch( {
				path: '/wp/v2/media',
				method: 'POST',
				body,
			} );
			set( {
				logo_id: media.id,
				logo_url: media.source_url,
			} );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			setDraft(
				await api.patch( '/settings/portal', {
					path: draft.path,
					staff_out: draft.staff_out,
					idle_hours: Number( draft.idle_hours ),
					logo_id: draft.logo_id,
					powered_by: draft.powered_by,
					booking_page: draft.booking_page,
					// Only a site administrator changes these two (the server checks too).
					...( settings.data.site_admin
						? { require_2fa: draft.require_2fa, host: draft.host }
						: {} ),
				} )
			);
			setCheck( null );
			setSaved( true );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
	};

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="portal" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Portal', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'A simple place where your team uses Kwazi, without the WordPress dashboard.',
								'kwazi'
							) }
						</p>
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
						{ 'in_use' === settings.data?.path_status && (
							<Notice status="warning">
								{ __(
									'A page or post now uses this address, so the portal can’t open there. Choose another address.',
									'kwazi'
								) }
							</Notice>
						) }
						<fieldset disabled={ busy } className="kw-form">
							<section className="kw-card kw-form">
								<h2>{ __( 'Address', 'kwazi' ) }</h2>
								{ settings.data &&
									! settings.data.pretty_urls && (
										<Notice status="warning">
											{ __(
												'Your website uses plain permalinks, so the portal can’t have its own address on your website yet. Choose another structure (for example “Post name”) in Settings → Permalinks of WordPress; until then the portal opens at the address below.',
												'kwazi'
											) }
										</Notice>
									) }
								<Field
									label={ __(
										'Address on your website',
										'kwazi'
									) }
									error={ errors.path }
									hint={
										check
											? PATH_STATUS[ check.status ] ||
												sprintf(
													/* translators: %s: address */
													__(
														'This address is free: %s',
														'kwazi'
													),
													check.url
												)
											: draft.url
									}
								>
									<input
										type="text"
										value={ draft.path }
										maxLength={ 50 }
										onChange={ ( e ) =>
											set( {
												path: e.target.value
													.trim()
													.toLowerCase(),
											} )
										}
									/>
								</Field>
								<Field
									label={ __(
										'Own web address (optional)',
										'kwazi'
									) }
									error={ errors.host }
									help={ __(
										'For example team.yourdomain.com. Ask your hosting company to point it to this website and add it to your SSL certificate. Then save and click Check now.',
										'kwazi'
									) }
									hint={
										settings.data.site_admin
											? undefined
											: __(
													'Only a WordPress administrator can change this.',
													'kwazi'
												)
									}
								>
									<input
										type="text"
										disabled={ ! settings.data.site_admin }
										value={ draft.host }
										maxLength={ 253 }
										onChange={ ( e ) => {
											set( {
												host: e.target.value
													.trim()
													.toLowerCase(),
											} );
											// A changed address is checked again on save.
											setErrors( {
												...errors,
												host: undefined,
											} );
										} }
									/>
								</Field>
								{ settings.data.host &&
									draft.host === settings.data.host && (
										<div className="kw-checks">
											<p>
												{ draft.host_reachable
													? '✓ '
													: '! ' }
												{ draft.host_reachable
													? __(
															'The address points to this website.',
															'kwazi'
														)
													: __(
															'The address doesn’t point to this website yet.',
															'kwazi'
														) }
											</p>
											<p>
												{ draft.host_https
													? '✓ '
													: '! ' }
												{ draft.host_https
													? __(
															'The secure connection (https) works.',
															'kwazi'
														)
													: __(
															'No secure connection yet: ask your hosting company to add this address to your SSL certificate.',
															'kwazi'
														) }
											</p>
											<p className="kw-muted">
												{ draft.host_active
													? __(
															'The portal works on this address. The address on your website sends people there.',
															'kwazi'
														)
													: __(
															'Until both checks pass, the portal stays on the address on your website.',
															'kwazi'
														) }
											</p>
											{ draft.host_checked_at && (
												<p
													className="kw-muted"
													aria-live="polite"
												>
													{ rechecked
														? sprintf(
																/* translators: %s: date and time */
																__(
																	'Checked again just now (%s).',
																	'kwazi'
																),
																checkedAt
															)
														: sprintf(
																/* translators: %s: date and time */
																__(
																	'Last checked: %s.',
																	'kwazi'
																),
																checkedAt
															) }
												</p>
											) }
											<Button
												onClick={ checkHost }
												disabled={
													! settings.data.site_admin
												}
											>
												{ __( 'Check now', 'kwazi' ) }
											</Button>
										</div>
									) }
								<p>
									<a
										href={ settings.data.url }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __( 'Open the portal', 'kwazi' ) }
									</a>
								</p>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Look', 'kwazi' ) }</h2>
								<Field
									label={ __( 'Logo', 'kwazi' ) }
									error={ errors.logo_id }
									help={ __(
										'Shown on the portal, its login screen and the booking page. Without a logo, your business name is shown.',
										'kwazi'
									) }
								>
									<FileButton
										label={ __(
											'Choose an image',
											'kwazi'
										) }
										accept="image/png,image/jpeg,image/gif,image/webp"
										onFile={ upload }
									/>
								</Field>
								{ draft.logo_url && (
									<p className="kw-logo-preview">
										<img
											src={ draft.logo_url }
											alt={ __( 'Logo', 'kwazi' ) }
										/>
										<Button
											onClick={ () =>
												set( {
													logo_id: null,
													logo_url: null,
												} )
											}
										>
											{ __( 'Remove', 'kwazi' ) }
										</Button>
									</p>
								) }
								<Check
									checked={ draft.powered_by }
									onChange={ ( value ) =>
										set( { powered_by: value } )
									}
								>
									{ __(
										'Show a small “Powered by Kwazi” on your booking calendar, booking page, portal login and client emails',
										'kwazi'
									) }
								</Check>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Booking page', 'kwazi' ) }</h2>
								<Check
									checked={ draft.booking_page }
									onChange={ ( value ) =>
										set( { booking_page: value } )
									}
								>
									{ __(
										'Give booking its own page: only the booking calendar and your logo, without the rest of your website',
										'kwazi'
									) }
								</Check>
								{ settings.data.booking_page && (
									<p>
										<a
											href={ settings.data.booking_url }
											target="_blank"
											rel="noopener noreferrer"
										>
											{ settings.data.booking_url }
										</a>
									</p>
								) }
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Access & security', 'kwazi' ) }</h2>
								<Check
									checked={ draft.require_2fa }
									disabled={
										! settings.data.site_admin ||
										( ! draft.two_factor &&
											! draft.require_2fa )
									}
									onChange={ ( value ) =>
										set( { require_2fa: value } )
									}
								>
									{ __(
										'Ask everyone with access to Kwazi for a second login step (two-factor login)',
										'kwazi'
									) }
								</Check>
								<p className="kw-muted">
									{ draft.two_factor
										? sprintf(
												/* translators: %s: plugin name */
												__( 'Found: %s.', 'kwazi' ),
												draft.two_factor
											)
										: __(
												'This needs a two-factor plugin, such as Two Factor or Wordfence Login Security.',
												'kwazi'
											) }
								</p>
								{ errors.require_2fa && (
									<Notice status="error">
										{ __(
											'Install and activate a two-factor plugin first.',
											'kwazi'
										) }
									</Notice>
								) }
								<Check
									checked={ draft.staff_out }
									onChange={ ( value ) =>
										set( { staff_out: value } )
									}
								>
									{ __(
										'Send team members to the portal instead of the WordPress dashboard (only people with just the Kwazi staff role)',
										'kwazi'
									) }
								</Check>
								<Field
									label={ __(
										'Sign out after inactivity',
										'kwazi'
									) }
									error={ errors.idle_hours }
								>
									<select
										value={ draft.idle_hours }
										onChange={ ( e ) =>
											set( {
												idle_hours: Number(
													e.target.value
												),
											} )
										}
									>
										{ IDLE.map( ( hours ) => (
											<option
												key={ hours }
												value={ hours }
											>
												{ sprintf(
													/* translators: %d: number of hours */
													_n(
														'%d hour',
														'%d hours',
														hours,
														'kwazi'
													),
													hours
												) }
											</option>
										) ) }
									</select>
								</Field>
								<p className="kw-muted">
									{ draft.login_protection
										? sprintf(
												/* translators: %s: plugin name */
												__(
													'Wrong login attempts are limited by %s.',
													'kwazi'
												),
												draft.login_protection
											)
										: __(
												'Kwazi blocks too many wrong login attempts: 20 per 15 minutes from one address.',
												'kwazi'
											) }
								</p>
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
