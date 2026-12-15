/**
 * Integrations → Webhooks (Fase 4b): the webhooks of the site and an editor. A new secret is shown
 * once, right after it is made; afterwards only its last 4 characters.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { errorMessage } from '../lib/format';
import { deliveryResult, groupEvents } from '../lib/integrations';
import { navigate } from '../lib/router';
import IntegrationsNav from '../components/IntegrationsNav';
import {
	Button,
	ButtonLink,
	Check,
	ConfirmDialog,
	EmptyState,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

// What the next screen shows once (a new secret, a message): the screen is rebuilt when the route
// changes. Only in memory, read once, never stored in the browser.
let handoff = {};

/**
 * Takes what the previous screen left.
 *
 * @return {Object} { secret, notice }.
 */
function takeHandoff() {
	const taken = handoff;
	handoff = {};
	return taken;
}

const GROUPS = {
	contacts: () => __( 'Contacts', 'kwazi' ),
	forms: () => __( 'Forms', 'kwazi' ),
	appointments: () => __( 'Appointments', 'kwazi' ),
};

/**
 * The host of an address, for the list.
 *
 * @param {string} url Address.
 * @return {string} Host and path.
 */
function shortUrl( url ) {
	try {
		const parsed = new URL( url );
		return parsed.host + ( '/' === parsed.pathname ? '' : parsed.pathname );
	} catch {
		return url;
	}
}

/**
 * Whether a webhook sends, as a dot and a word.
 *
 * @param {Object} webhook Webhook.
 * @return {{tone: string, text: string}} State.
 */
function state( webhook ) {
	if ( webhook.paused ) {
		return {
			tone: 'paused',
			text:
				'secret' === webhook.paused
					? __( 'Paused · secret needs renewing', 'kwazi' )
					: __( 'Paused · 20 failed attempts in a row', 'kwazi' ),
		};
	}
	return webhook.active
		? { tone: 'on', text: __( 'On', 'kwazi' ) }
		: { tone: 'off', text: __( 'Off', 'kwazi' ) };
}

/**
 * The secret, shown once.
 *
 * @param {Object} props        Props.
 * @param {Object} props.secret { name, value }.
 * @return {Element} Notice.
 */
function SecretOnce( { secret } ) {
	const [ copied, setCopied ] = useState( false );
	return (
		<Notice status="success">
			<b>
				{ sprintf(
					/* translators: %s: webhook name */
					__(
						'Signing secret of “%s”. Copy it now: you won’t see it again.',
						'kwazi'
					),
					secret.name
				) }
			</b>
			<span className="kw-code">
				<code>{ secret.value }</code>
				<Button
					onClick={ async () => {
						await window.navigator.clipboard.writeText(
							secret.value
						);
						setCopied( true );
					} }
				>
					{ copied ? __( 'Copied', 'kwazi' ) : __( 'Copy', 'kwazi' ) }
				</Button>
			</span>
		</Notice>
	);
}

/**
 * Editor of one webhook (or a new one).
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.webhook  Webhook, or null for a new one.
 * @param {string[]} props.events   Events that can be chosen.
 * @param {Function} props.onSaved  Called with the saved webhook (and the secret when made).
 * @param {Function} props.onGone   Called after deleting.
 * @param {Function} props.onSecret Called with a new secret.
 * @return {Element} Editor.
 */
function WebhookEditor( { webhook, events, onSaved, onGone, onSecret } ) {
	const [ form, setForm ] = useState( {
		name: webhook?.name || '',
		url: webhook?.url || '',
		events: webhook?.events || [],
		active: webhook ? webhook.active : true,
	} );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ confirm, setConfirm ] = useState( null );

	const set = ( key, value ) => setForm( { ...form, [ key ]: value } );
	const toggle = ( event, on ) =>
		set(
			'events',
			on
				? [ ...form.events, event ]
				: form.events.filter( ( e ) => e !== event )
		);
	const run = async ( action ) => {
		setBusy( true );
		setError( null );
		try {
			await action();
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
	};

	const save = ( e ) => {
		e.preventDefault();
		run( async () => {
			setErrors( {} );
			if ( webhook ) {
				onSaved( await api.patch( `/webhooks/${ webhook.id }`, form ) );
			} else {
				const made = await api.post( '/webhooks', form );
				onSaved( made.webhook, made.secret );
			}
		} );
	};
	const test = () =>
		run( async () => {
			const delivery = await api.post( `/webhooks/${ webhook.id }/test` );
			setResult( { delivery, ...deliveryResult( delivery ) } );
		} );
	const resume = () =>
		run( async () =>
			onSaved(
				await api.patch( `/webhooks/${ webhook.id }`, {
					active: true,
				} )
			)
		);

	return (
		<form
			className="kw-card kw-form kw-webhook"
			onSubmit={ save }
			noValidate
			aria-label={
				webhook
					? __( 'Edit webhook', 'kwazi' )
					: __( 'New webhook', 'kwazi' )
			}
		>
			<h2>{ webhook ? webhook.name : __( 'New webhook', 'kwazi' ) }</h2>
			{ 'failures' === webhook?.paused && (
				<Notice status="warning">
					{ __(
						'Kwazi paused this webhook because 20 deliveries in a row failed. Check the app that receives them, then switch it on again.',
						'kwazi'
					) }{ ' ' }
					<Button variant="link" onClick={ resume }>
						{ __( 'Switch on again', 'kwazi' ) }
					</Button>
				</Notice>
			) }
			{ 'secret' === webhook?.paused && (
				<Notice status="warning">
					{ __(
						'Kwazi can’t read the signing secret anymore, because the site’s security keys changed. Make a new secret to start sending again.',
						'kwazi'
					) }
				</Notice>
			) }
			{ error && ! Object.keys( errors ).length && (
				<ErrorNotice error={ error } />
			) }
			<div className="kw-grid">
				<Field label={ __( 'Name', 'kwazi' ) } error={ errors.name }>
					<input
						type="text"
						value={ form.name }
						maxLength={ 190 }
						onChange={ ( e ) => set( 'name', e.target.value ) }
					/>
				</Field>
				<Field
					label={ __(
						'Address that receives the data (https)',
						'kwazi'
					) }
					error={ errors.url }
					help={ __(
						'For example the “Catch Hook” address from Zapier or a webhook address from Make.',
						'kwazi'
					) }
				>
					<input
						type="url"
						value={ form.url }
						maxLength={ 500 }
						placeholder="https://"
						onChange={ ( e ) => set( 'url', e.target.value ) }
					/>
				</Field>
			</div>
			<fieldset className="kw-webhook__events">
				<legend>{ __( 'When to send', 'kwazi' ) }</legend>
				{ errors.events && (
					<p className="kw-field__error">
						{ errorMessage( errors.events ) }
					</p>
				) }
				<div className="kw-webhook__groups">
					{ groupEvents( events ).map( ( [ group, list ] ) => (
						<div key={ group }>
							<b>{ GROUPS[ group ]() }</b>
							{ list.map( ( event ) => (
								<Check
									key={ event }
									checked={ form.events.includes( event ) }
									onChange={ ( on ) => toggle( event, on ) }
								>
									<code>{ event }</code>
								</Check>
							) ) }
						</div>
					) ) }
				</div>
			</fieldset>
			{ webhook && (
				<div className="kw-webhook__secret">
					<b>{ __( 'Signing secret', 'kwazi' ) }</b>
					<span className="kw-code">
						<code>whsec_••••••••{ webhook.secret_hint }</code>
						<Button
							onClick={ () =>
								setConfirm( {
									title: __( 'Make a new secret?', 'kwazi' ),
									message: __(
										'The old secret stops working right away. Put the new one in the receiving app.',
										'kwazi'
									),
									confirm: __( 'Make a new secret', 'kwazi' ),
									run: async () =>
										onSecret(
											await api.post(
												`/webhooks/${ webhook.id }/secret`
											)
										),
								} )
							}
						>
							{ __( 'New secret', 'kwazi' ) }
						</Button>
					</span>
					<span className="kw-muted">
						{ __(
							'For developers: check the X-Kwazi-Signature header (HMAC-SHA256) when data comes in. The secret is only shown once.',
							'kwazi'
						) }
					</span>
				</div>
			) }
			<Check
				checked={ form.active }
				onChange={ ( on ) => set( 'active', on ) }
			>
				{ __( 'On', 'kwazi' ) }
			</Check>
			{ result && (
				<Notice
					status={ 'ok' === result.tone ? 'success' : 'warning' }
					onDismiss={ () => setResult( null ) }
				>
					{ sprintf(
						/* translators: %s: result, e.g. 200 OK */
						__( 'Test event: %s', 'kwazi' ),
						result.label
					) }
					{ result.delivery.error &&
						'ok' !== result.tone &&
						` (${ result.delivery.error })` }
				</Notice>
			) }
			<div className="kw-actions kw-actions--split">
				<span className="kw-actions">
					{ webhook && (
						<>
							<Button disabled={ busy } onClick={ test }>
								{ __( 'Send test event', 'kwazi' ) }
							</Button>
							<ButtonLink
								href={ `#/integrations/webhooks/${ webhook.id }/deliveries` }
							>
								{ __( 'See what was sent', 'kwazi' ) }
							</ButtonLink>
						</>
					) }
				</span>
				<span className="kw-actions">
					{ webhook && (
						<Button
							variant="danger"
							onClick={ () =>
								setConfirm( {
									title: __(
										'Delete this webhook?',
										'kwazi'
									),
									message: __(
										'Kwazi stops sending to this address and deletes its history.',
										'kwazi'
									),
									confirm: __( 'Delete webhook', 'kwazi' ),
									run: async () => {
										await api.del(
											`/webhooks/${ webhook.id }`
										);
										onGone();
									},
								} )
							}
						>
							{ __( 'Delete', 'kwazi' ) }
						</Button>
					) }
					<Button variant="primary" type="submit" disabled={ busy }>
						{ webhook
							? __( 'Save webhook', 'kwazi' )
							: __( 'Create webhook', 'kwazi' ) }
					</Button>
				</span>
			</div>
			{ confirm && (
				<ConfirmDialog
					title={ confirm.title }
					message={ confirm.message }
					confirm={ confirm.confirm }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ async () => {
						await run( confirm.run );
						setConfirm( null );
					} }
				/>
			) }
		</form>
	);
}

/**
 * Webhooks screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Selected webhook, "new", or undefined.
 * @return {Element} Screen.
 */
export default function IntegrationsWebhooks( { id } ) {
	const list = useResource( '/webhooks' );
	const events = useResource( '/webhooks/events' );
	const [ { secret: left, notice: said } ] = useState( takeHandoff );
	const [ secret, setSecret ] = useState( left || null );
	const [ notice, setNotice ] = useState( said || null );
	const webhooks = list.data || [];
	const selected = webhooks.find( ( w ) => w.id === id ) || null;
	const editing = 'new' === id || selected;

	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="webhooks" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Webhooks', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'Let another app know the moment something happens in Kwazi, like a new contact or booking. Works with Zapier, Make or your own code.',
								'kwazi'
							) }
						</p>
					</div>
					<div className="kw-header__actions">
						<ButtonLink href="#/integrations/webhooks/new">
							{ __( '+ New webhook', 'kwazi' ) }
						</ButtonLink>
					</div>
				</header>
				{ secret && <SecretOnce secret={ secret } /> }
				{ notice && (
					<Notice
						status="success"
						onDismiss={ () => setNotice( null ) }
					>
						{ notice }
					</Notice>
				) }
				<ErrorNotice error={ list.error || events.error } />
				{ ( list.loading || events.loading ) && ! list.data && (
					<Loading />
				) }
				{ list.data && 0 === webhooks.length && 'new' !== id && (
					<EmptyState title={ __( 'No webhooks yet', 'kwazi' ) }>
						{ __(
							'A webhook sends new contacts, form submissions or bookings to another app right away.',
							'kwazi'
						) }
					</EmptyState>
				) }
				{ webhooks.length > 0 && (
					<ul className="kw-webhooks">
						{ webhooks.map( ( webhook ) => {
							const now = state( webhook );
							return (
								<li
									key={ webhook.id }
									className={
										webhook.id === id ? 'is-active' : ''
									}
								>
									<a
										href={ `#/integrations/webhooks/${ webhook.id }` }
										aria-current={
											webhook.id === id
												? 'true'
												: undefined
										}
									>
										<span
											className={ `kw-dot kw-dot--${ now.tone }` }
											aria-hidden="true"
										/>
										<span className="kw-webhooks__name">
											<b>{ webhook.name }</b>
											<span className="kw-muted">
												{ shortUrl( webhook.url ) } ·{ ' ' }
												{ sprintf(
													/* translators: %d: number of events */
													_n(
														'%d event',
														'%d events',
														webhook.events.length,
														'kwazi'
													),
													webhook.events.length
												) }
											</span>
										</span>
										<span
											className={ `kw-webhooks__state kw-webhooks__state--${ now.tone }` }
										>
											{ now.text }
										</span>
									</a>
								</li>
							);
						} ) }
					</ul>
				) }
				{ editing && events.data && (
					<WebhookEditor
						key={ id }
						webhook={ selected }
						events={ events.data }
						onSaved={ ( saved, made ) => {
							list.reload();
							if ( made ) {
								handoff = {
									secret: { name: saved.name, value: made },
								};
								navigate(
									`integrations/webhooks/${ saved.id }`
								);
							} else {
								setNotice( __( 'Webhook saved.', 'kwazi' ) );
							}
						} }
						onSecret={ ( made ) => {
							list.reload();
							setSecret( {
								name: made.webhook.name,
								value: made.secret,
							} );
						} }
						onGone={ () => {
							handoff = {
								notice: __( 'Webhook deleted.', 'kwazi' ),
							};
							navigate( 'integrations/webhooks' );
						} }
					/>
				) }
			</div>
		</div>
	);
}
