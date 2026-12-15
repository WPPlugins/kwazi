/**
 * Submissions (mockup 13): received or blocked as spam, a list and the detail of one submission.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, download, useResource, useLatest } from '../lib/api';
import { formatDate } from '../lib/format';
import {
	elementLabel,
	submissionName,
	submissionResult,
	targetLabel,
} from '../lib/forms';
import { href, isRouteId, navigate, routeQuery } from '../lib/router';
import config from '../lib/config';
import useFieldLibrary from '../lib/useFieldLibrary';
import {
	Button,
	ConfirmDialog,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
} from '../components/ui';

const time = () => ( {
	locale: document.documentElement.lang || undefined,
	timeZone: config.timeZone,
	time: true,
} );

/**
 * Submissions screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Form id to filter on.
 * @return {Element} Screen.
 */
export default function Submissions( { id } ) {
	const [ status, setStatus ] = useState( 'received' );
	const [ items, setItems ] = useState( [] );
	const [ cursor, setCursor ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ selected, setSelected ] = useState( null );
	// A link such as #/forms/12/submissions?submission=<id> opens on that submission, also when it
	// is older than the first page.
	const [ wanted ] = useState( () => {
		const asked = routeQuery().get( 'submission' );
		return asked && isRouteId( asked ) ? asked : null;
	} );
	const [ pinned, setPinned ] = useState( null );
	useEffect( () => {
		if ( wanted ) {
			api.get( `/submissions/${ wanted }` )
				.then( ( found ) => {
					setPinned( found );
					setSelected( found );
				} )
				.catch( setError );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	const [ message, setMessage ] = useState( null );
	const [ version, setVersion ] = useState( 0 );
	const forms = useResource( '/forms' );
	const query = { form: id, status };
	const library = useFieldLibrary();
	const counts = {
		received: useResource( '/submissions', {
			form: id,
			status: 'received',
			per_page: 1,
		} ),
		spam: useResource( '/submissions', {
			form: id,
			status: 'spam',
			per_page: 1,
		} ),
	};

	const start = useLatest();
	const load = async ( after = null ) => {
		const latest = start();
		setLoading( true );
		try {
			const page = await api.get( '/submissions', {
				...query,
				per_page: 25,
				cursor: after,
			} );
			if ( ! latest() ) {
				return;
			}
			setItems( ( list ) =>
				after ? [ ...list, ...page.items ] : page.items
			);
			setCursor( page.next_cursor );
			if ( ! after ) {
				setSelected(
					( current ) =>
						( pinned && current?.id === pinned.id && current ) ||
						page.items.find( ( item ) => item.id === wanted ) ||
						page.items[ 0 ] ||
						null
				);
			}
			setError( null );
		} catch ( err ) {
			if ( ! latest() ) {
				return;
			}
			setError( err );
		}
		setLoading( false );
	};

	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect( () => void load(), [ id, status, version ] );

	const form = ( forms.data || [] ).find(
		( f ) => String( f.id ) === String( id )
	);
	const refresh = ( text ) => {
		setMessage( text );
		setVersion( ( n ) => n + 1 );
		counts.received.reload();
		counts.spam.reload();
	};

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'forms' ) }>
				{ __( '← All forms', 'kwazi' ) }
			</a>
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>
						{ form
							? sprintf(
									/* translators: %s: form name */
									__( 'Submissions · %s', 'kwazi' ),
									form.name
								)
							: __( 'Submissions', 'kwazi' ) }
					</h1>
				</div>
				<div className="kw-header__actions">
					<span className="kw-inline-form">
						<label htmlFor="kw-submissions-form">
							{ __( 'Form', 'kwazi' ) }
						</label>{ ' ' }
						<select
							id="kw-submissions-form"
							value={ id || '' }
							onChange={ ( e ) =>
								navigate(
									e.target.value
										? `forms/${ e.target.value }/submissions`
										: 'forms/submissions'
								)
							}
						>
							<option value="">
								{ __( 'All forms', 'kwazi' ) }
							</option>
							{ ( forms.data || [] ).map( ( f ) => (
								<option key={ f.id } value={ f.id }>
									{ f.name }
								</option>
							) ) }
						</select>
					</span>
					{ config.can.forms && (
						<Button
							onClick={ () =>
								download(
									'/exports/submissions.csv',
									query,
									`submissions-${ new Date().toISOString().slice( 0, 10 ) }.csv`
								).catch( setError )
							}
						>
							{ __( 'Export CSV', 'kwazi' ) }
						</Button>
					) }
				</div>
			</header>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ error } />

			<div
				className="kw-tabs"
				role="tablist"
				aria-label={ __( 'Submission filter', 'kwazi' ) }
			>
				{ [
					[ 'received', __( 'Received', 'kwazi' ) ],
					[ 'spam', __( 'Blocked as spam', 'kwazi' ) ],
				].map( ( [ key, label ] ) => (
					<button
						key={ key }
						type="button"
						role="tab"
						aria-selected={ status === key }
						className={ status === key ? 'is-active' : '' }
						onClick={ () => setStatus( key ) }
					>
						{ label }
						{ counts[ key ].data &&
							` (${ counts[ key ].data.total })` }
					</button>
				) ) }
			</div>

			{ loading && ! items.length && <Loading /> }
			{ ! loading && ! items.length && ! error && (
				<EmptyState
					title={
						'spam' === status
							? __( 'No spam. Nice.', 'kwazi' )
							: __( 'No submissions yet.', 'kwazi' )
					}
				/>
			) }
			{ items.length > 0 && (
				<div className="kw-columns kw-inbox">
					<div className="kw-columns__side">
						<ul className="kw-inbox__list">
							{ items.map( ( item ) => (
								<li key={ item.id }>
									<button
										type="button"
										aria-pressed={
											selected?.id === item.id
										}
										className={
											selected?.id === item.id
												? 'is-selected'
												: ''
										}
										onClick={ () => setSelected( item ) }
									>
										<span className="kw-inbox__top">
											<b>{ submissionName( item ) }</b>
											<span className="kw-muted">
												{ formatDate(
													item.created_at,
													time()
												) }
											</span>
										</span>
										<span className="kw-muted">
											{ item.form.name } ·{ ' ' }
											{ submissionResult( item ) }
										</span>
									</button>
								</li>
							) ) }
						</ul>
						{ cursor && (
							<Button
								disabled={ loading }
								onClick={ () => load( cursor ) }
							>
								{ __( 'Show older', 'kwazi' ) }
							</Button>
						) }
					</div>
					<div className="kw-columns__main">
						{ selected && (
							<SubmissionDetail
								submission={ selected }
								form={ ( forms.data || [] ).find(
									( f ) => f.id === selected.form.id
								) }
								fields={ library.fields }
								onChanged={ refresh }
								onError={ setError }
							/>
						) }
					</div>
				</div>
			) }
		</div>
	);
}

/**
 * One submission: what happened, the values with their questions, consents and context.
 *
 * @param {Object}                props            Props.
 * @param {Object}                props.submission Submission.
 * @param {Object}                props.form       Its form, when it still exists.
 * @param {Object}                props.fields     Custom fields by entity.
 * @param {(text: string)=>void}  props.onChanged  Called after a change, with a message.
 * @param {(error: Object)=>void} props.onError    Called on an error.
 * @return {Element} Detail.
 */
function SubmissionDetail( { submission, form, fields, onChanged, onError } ) {
	const [ confirm, setConfirm ] = useState( false );
	const elements = form?.definition?.elements || [];
	const question = ( target ) => {
		const element = elements.find(
			( e ) => 'field' === e.type && e.target === target
		);
		return element
			? elementLabel( element, fields )
			: targetLabel( target, fields );
	};
	const values = Object.entries( submission.values ).filter(
		( [ key ] ) => ! key.startsWith( 'consent.' )
	);
	const consents = Object.entries( submission.values ).filter( ( [ key ] ) =>
		key.startsWith( 'consent.' )
	);

	const notSpam = async () => {
		try {
			await api.post( `/submissions/${ submission.id }/not-spam` );
			onChanged(
				__(
					'The submission is back and was handled like any other.',
					'kwazi'
				)
			);
		} catch ( err ) {
			onError( err );
		}
	};
	const remove = async () => {
		try {
			await api.del( `/submissions/${ submission.id }` );
			setConfirm( false );
			onChanged( __( 'The submission was deleted.', 'kwazi' ) );
		} catch ( err ) {
			setConfirm( false );
			onError( err );
		}
	};

	return (
		<section
			className="kw-card kw-inbox__detail"
			aria-label={ __( 'Submission detail', 'kwazi' ) }
		>
			<header className="kw-inbox__head">
				<h2>
					{ submission.form.name } · { submissionName( submission ) }
				</h2>
				<span className="kw-muted">
					{ formatDate( submission.created_at, time() ) }
				</span>
			</header>
			<Outcome submission={ submission } />
			<dl className="kw-details kw-details--wide">
				{ values.map( ( [ key, value ] ) => [
					<dt key={ `${ key }-t` }>{ question( key ) }</dt>,
					<dd key={ `${ key }-d` } className="kw-pre">
						{ Array.isArray( value )
							? value.join( ', ' )
							: String( value ) }
					</dd>,
				] ) }
			</dl>
			{ consents.length > 0 && (
				<div className="kw-inbox__consents">
					<b>{ __( 'Consent given', 'kwazi' ) }</b>
					{ consents.map( ( [ key, text ] ) => (
						<blockquote key={ key }>“{ text }”</blockquote>
					) ) }
				</div>
			) }
			<p className="kw-muted">
				{ [
					submission.page &&
						sprintf(
							/* translators: %s: page address */
							__( 'Page: %s', 'kwazi' ),
							submission.page
						),
					__( 'IP address stored in coded form', 'kwazi' ),
				]
					.filter( Boolean )
					.join( ' · ' ) }
			</p>
			{ config.can.forms && (
				<div className="kw-actions">
					{ 'spam' === submission.status && (
						<Button variant="primary" onClick={ notSpam }>
							{ __( 'Not spam: rescue it', 'kwazi' ) }
						</Button>
					) }
					<Button
						variant="danger"
						onClick={ () => setConfirm( true ) }
					>
						{ __( 'Delete', 'kwazi' ) }
					</Button>
				</div>
			) }
			{ confirm && (
				<ConfirmDialog
					title={ __( 'Delete this submission?', 'kwazi' ) }
					message={ __(
						'The submission is deleted for good. A contact it created is kept.',
						'kwazi'
					) }
					confirm={ __( 'Delete', 'kwazi' ) }
					onCancel={ () => setConfirm( false ) }
					onConfirm={ remove }
				/>
			) }
		</section>
	);
}

/**
 * What the submission did: a new or existing contact, an organization, or why not.
 *
 * @param {Object} props            Props.
 * @param {Object} props.submission Submission.
 * @return {Element} Outcome.
 */
function Outcome( { submission } ) {
	if ( 'spam' === submission.status ) {
		return (
			<Notice status="warning">
				{ sprintf(
					/* translators: %s: why it was blocked */
					__( 'Blocked as %s. No contact was created.', 'kwazi' ),
					submissionResult( submission )
				) }
			</Notice>
		);
	}
	const contact = submission.contact;
	const organization = submission.organization;
	const link = ( path, label ) => <a href={ href( path ) }>{ label }</a>;
	return (
		<Notice status={ 'failed' === submission.result ? 'error' : 'success' }>
			{ 'created' === submission.result && contact && (
				<>
					{ __( 'New contact', 'kwazi' ) }{ ' ' }
					{ link( `contacts/${ contact.id }`, contact.name ) }{ ' ' }
					{ __( 'created.', 'kwazi' ) }
				</>
			) }
			{ 'matched' === submission.result && contact && (
				<>
					{ __( 'Existing contact', 'kwazi' ) }{ ' ' }
					{ link( `contacts/${ contact.id }`, contact.name ) }{ ' ' }
					{ __(
						'updated. See its timeline for what changed.',
						'kwazi'
					) }
				</>
			) }
			{ [ 'created', 'matched' ].includes( submission.result ) &&
				! contact &&
				__( 'Linked to a contact you can’t see.', 'kwazi' ) }
			{ organization && (
				<>
					{ ' ' }
					{ __( 'Organization:', 'kwazi' ) }{ ' ' }
					{ link(
						`organizations/${ organization.id }`,
						organization.name
					) }
					.
				</>
			) }
			{ 'no_contact' === submission.result &&
				__(
					'Saved without a contact: no email address or phone number was given.',
					'kwazi'
				) }
			{ 'failed' === submission.result &&
				sprintf(
					/* translators: %s: technical error */
					__(
						'The submission is saved, but could not be linked to a contact (%s).',
						'kwazi'
					),
					submission.error || __( 'unknown error', 'kwazi' )
				) }
		</Notice>
	);
}
