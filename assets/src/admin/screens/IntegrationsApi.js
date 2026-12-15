/**
 * Integrations → API & keys (Fase 4d; wp.org review 4.7, docs/specs/kwazi-api-sleutels.md): the
 * address of the API, your Kwazi API keys (a key only opens Kwazi, never the rest of WordPress),
 * every key on the site for who manages integrations, and which roles may make one.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api, download, useResource } from '../lib/api';
import config from '../lib/config';
import { formatDate } from '../lib/format';
import IntegrationsNav from '../components/IntegrationsNav';
import {
	Button,
	Check,
	ConfirmDialog,
	ErrorNotice,
	Field,
	Loading,
	Notice,
	TitleHelp,
} from '../components/ui';

/**
 * Copy button for a value.
 *
 * @param {Object} props       Props.
 * @param {string} props.value Value.
 * @return {Element} Button.
 */
export function Copy( { value } ) {
	const [ copied, setCopied ] = useState( false );
	return (
		<Button
			onClick={ async () => {
				await window.navigator.clipboard.writeText( value );
				setCopied( true );
			} }
		>
			{ copied ? __( 'Copied', 'kwazi' ) : __( 'Copy', 'kwazi' ) }
		</Button>
	);
}

/**
 * "+ New API key": a name, then the key once.
 *
 * @param {Object}     props        Props.
 * @param {() => void} props.onDone Closes the dialog (and reloads the list).
 * @return {Element} Dialog.
 */
function NewKey( { onDone } ) {
	const [ name, setName ] = useState( '' );
	const [ made, setMade ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	const make = async () => {
		setBusy( true );
		setError( null );
		try {
			setMade( await api.post( '/api-keys', { name: name.trim() } ) );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	if ( made ) {
		return (
			<Modal
				title={ __( 'Your new API key', 'kwazi' ) }
				onRequestClose={ onDone }
				className="kw-modal"
			>
				<p>
					{ sprintf(
						/* translators: %s: name of the key, e.g. Zapier */
						__(
							'Copy this key now and paste it in %s. Kwazi doesn’t keep it, so it can’t show it again.',
							'kwazi'
						),
						made.api_key.name
					) }
				</p>
				<p className="kw-code">
					<code>{ made.key }</code>
					<Copy value={ made.key } />
				</p>
				<p className="kw-muted">
					{ __(
						'Lost it? Revoke this key and make a new one.',
						'kwazi'
					) }
				</p>
				<div className="kw-actions">
					<Button variant="primary" onClick={ onDone }>
						{ __( 'Done', 'kwazi' ) }
					</Button>
				</div>
			</Modal>
		);
	}

	return (
		<Modal
			title={ __( 'New API key', 'kwazi' ) }
			onRequestClose={ onDone }
			className="kw-modal"
		>
			<p>
				{ __(
					'Give the key the name of the app, so you recognise it later.',
					'kwazi'
				) }
			</p>
			<ErrorNotice error={ error } />
			<Field label={ __( 'Name', 'kwazi' ) }>
				<input
					type="text"
					maxLength={ 60 }
					value={ name }
					placeholder={ __( 'For example Zapier', 'kwazi' ) }
					onChange={ ( event ) => setName( event.target.value ) }
				/>
			</Field>
			<p className="kw-muted">
				{ __(
					'The key can do what you may do in Kwazi, and nothing outside Kwazi. You can revoke it here at any time.',
					'kwazi'
				) }
			</p>
			<div className="kw-actions">
				<Button onClick={ onDone }>{ __( 'Cancel', 'kwazi' ) }</Button>
				<Button
					variant="primary"
					disabled={ busy || '' === name.trim() }
					onClick={ make }
				>
					{ __( 'Make key', 'kwazi' ) }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * A table of keys.
 *
 * @param {Object}        props          Props.
 * @param {Object[]}      props.keys     Keys.
 * @param {boolean}       props.owner    Show the owner column.
 * @param {(key) => void} props.onRevoke Asks to revoke a key.
 * @return {Element} Table.
 */
function KeyTable( { keys, owner, onRevoke } ) {
	const me = config.user?.id;
	return (
		<div className="kw-table-wrap">
			<table className="kw-table">
				<thead>
					<tr>
						{ owner && (
							<th scope="col">{ __( 'Person', 'kwazi' ) }</th>
						) }
						<th scope="col">{ __( 'Name', 'kwazi' ) }</th>
						{ ! owner && (
							<th scope="col">{ __( 'Key', 'kwazi' ) }</th>
						) }
						<th scope="col">{ __( 'Made', 'kwazi' ) }</th>
						<th scope="col">{ __( 'Last used', 'kwazi' ) }</th>
						<th scope="col">
							<span className="screen-reader-text">
								{ __( 'Actions', 'kwazi' ) }
							</span>
						</th>
					</tr>
				</thead>
				<tbody>
					{ keys.map( ( key ) => (
						<tr key={ key.id }>
							{ owner && (
								<td>
									{ key.owner.id === me
										? __( 'You', 'kwazi' )
										: key.owner.name }
								</td>
							) }
							<td>
								<strong>{ key.name }</strong>
							</td>
							{ ! owner && (
								<td className="kw-muted">
									{ sprintf(
										/* translators: %s: last 4 characters of the key */
										__( 'ends in %s', 'kwazi' ),
										key.last4
									) }
								</td>
							) }
							<td>{ formatDate( key.created_at ) }</td>
							<td
								className={ key.last_used_at ? '' : 'kw-muted' }
							>
								{ key.last_used_at
									? formatDate( key.last_used_at )
									: __( 'Not yet', 'kwazi' ) }
							</td>
							<td className="kw-table__actions">
								<Button
									variant="link"
									onClick={ () => onRevoke( key ) }
								>
									{ __( 'Revoke', 'kwazi' ) }
								</Button>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * Your keys and, for who manages integrations, every key on the site.
 *
 * @return {Element} Sections.
 */
function Keys() {
	const keys = useResource( '/api-keys' );
	const [ adding, setAdding ] = useState( false );
	const [ revoking, setRevoking ] = useState( null );
	const [ error, setError ] = useState( null );

	return (
		<>
			<section className="kw-card kw-keys">
				<header className="kw-panel__head">
					<h2>{ __( 'Your API keys', 'kwazi' ) }</h2>
					<Button
						variant="primary"
						onClick={ () => setAdding( true ) }
					>
						{ __( '+ New API key', 'kwazi' ) }
					</Button>
				</header>
				<p className="kw-muted">
					{ __(
						'Give every app its own key, so you can stop one without touching the others. A key can do what you may do in Kwazi, and nothing outside Kwazi.',
						'kwazi'
					) }
				</p>
				<ErrorNotice error={ keys.error || error } />
				{ keys.loading && ! keys.data && <Loading /> }
				{ keys.data && keys.data.mine.length > 0 && (
					<KeyTable
						keys={ keys.data.mine }
						owner={ false }
						onRevoke={ setRevoking }
					/>
				) }
				{ keys.data && 0 === keys.data.mine.length && (
					<p>{ __( 'You have no API keys yet.', 'kwazi' ) }</p>
				) }
			</section>
			{ keys.data?.all && keys.data.all.length > 0 && (
				<section className="kw-card kw-keys">
					<h2>{ __( 'All keys on this site', 'kwazi' ) }</h2>
					<p className="kw-muted">
						{ __(
							'You see these because you manage integrations. Revoke a key when someone leaves the team or an app is no longer used.',
							'kwazi'
						) }
					</p>
					<KeyTable
						keys={ keys.data.all }
						owner
						onRevoke={ setRevoking }
					/>
				</section>
			) }
			{ adding && (
				<NewKey
					onDone={ () => {
						setAdding( false );
						keys.reload();
					} }
				/>
			) }
			{ revoking && (
				<ConfirmDialog
					title={ __( 'Revoke this API key?', 'kwazi' ) }
					message={ sprintf(
						/* translators: %s: name of the key, e.g. Zapier */
						__(
							'%s can no longer reach Kwazi with this key. This can’t be undone.',
							'kwazi'
						),
						revoking.name
					) }
					confirm={ __( 'Revoke', 'kwazi' ) }
					onConfirm={ async () => {
						setError( null );
						try {
							await api.del( `/api-keys/${ revoking.id }` );
						} catch ( err ) {
							setError( err );
						}
						setRevoking( null );
						keys.reload();
					} }
					onCancel={ () => setRevoking( null ) }
				/>
			) }
		</>
	);
}

/**
 * Which roles may make and use a Kwazi API key.
 *
 * @return {Element} Section.
 */
function Roles() {
	const access = useResource( '/settings/api-access' );
	const [ roles, setRoles ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( access.data ) {
			setRoles( access.data.roles );
		}
	}, [ access.data ] );

	const save = async () => {
		setError( null );
		try {
			const next = await api.patch( '/settings/api-access', { roles } );
			setRoles( next.roles );
			setSaved( true );
		} catch ( err ) {
			setError( err );
		}
	};

	return (
		<section className="kw-card">
			<TitleHelp
				title={ __( 'Who can make API keys', 'kwazi' ) }
				help={ __(
					'Only tick roles that connect other apps. A key skips the second login step and never does more than its owner may do in Kwazi.',
					'kwazi'
				) }
			/>
			<ErrorNotice error={ access.error || error } />
			{ saved && (
				<Notice status="success" onDismiss={ () => setSaved( false ) }>
					{ __( 'Saved.', 'kwazi' ) }
				</Notice>
			) }
			{ ! roles && ! access.error && <Loading /> }
			{ roles && access.data && (
				<>
					<div className="kw-toggles">
						{ access.data.available.map( ( { role, name } ) => (
							<Check
								key={ role }
								checked={ roles.includes( role ) }
								onChange={ ( on ) => {
									setSaved( false );
									setRoles(
										on
											? [ ...roles, role ]
											: roles.filter(
													( r ) => r !== role
												)
									);
								} }
							>
								{ name }
							</Check>
						) ) }
					</div>
					<div className="kw-actions">
						<Button variant="primary" onClick={ save }>
							{ __( 'Save', 'kwazi' ) }
						</Button>
					</div>
				</>
			) }
		</section>
	);
}

/**
 * API & keys screen.
 *
 * @return {Element} Screen.
 */
export default function IntegrationsApi() {
	const base = config.api?.base || '';
	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="api" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'API & keys', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'Connect other software to Kwazi. A connected app can do everything you can do in Kwazi, with the same permissions.',
								'kwazi'
							) }
						</p>
					</div>
				</header>
				<Notice status="info">
					{ __(
						'Kwazi now uses its own API keys. A key only opens Kwazi, never the rest of WordPress. Connected Zapier, Make or an AI assistant with an application password before? Make a key below and connect once more.',
						'kwazi'
					) }
				</Notice>
				<section className="kw-card">
					<h2>{ __( 'Connection details', 'kwazi' ) }</h2>
					<dl className="kw-details kw-details--wide">
						<dt>{ __( 'Address of the API', 'kwazi' ) }</dt>
						<dd>
							<span className="kw-code">
								<code>{ base }</code>
								<Copy value={ base } />
							</span>
						</dd>
						<dt>{ __( 'Technical description', 'kwazi' ) }</dt>
						<dd>
							<Button
								variant="link"
								onClick={ () =>
									download(
										'/openapi.json',
										{},
										'kwazi-openapi.json'
									)
								}
							>
								{ __( 'Download OpenAPI (JSON)', 'kwazi' ) }
							</Button>{ ' ' }
							<span className="kw-muted">
								{ __(
									'For developers: everything the API offers on this site, including your own fields.',
									'kwazi'
								) }
							</span>
						</dd>
						<dt>{ __( 'How to sign in', 'kwazi' ) }</dt>
						<dd>
							{ __(
								'With a Kwazi API key in the header Authorization: Bearer. The key works for Kwazi only.',
								'kwazi'
							) }
						</dd>
					</dl>
				</section>
				<Keys />
				<Roles />
			</div>
		</div>
	);
}
