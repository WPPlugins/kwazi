/**
 * Form builder (mockup 12): fields, after submit, spam & privacy, embed.
 * Every input is linked to a field of the library, so every answer is stored in a field.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { href, navigate } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import config from '../lib/config';
import useFieldLibrary from '../lib/useFieldLibrary';
import { bookingUseLabel, errorPlace, newElement } from '../lib/forms';
import StyleEditor from '../components/StyleEditor';
import FormPreview from '../components/FormPreview';
import { errorMessage } from '../lib/format';
import { formatTime } from '../lib/calendar';
import {
	AfterSubmitTab,
	DeleteFormDialog,
	EmbedTab,
	FieldsTab,
	PrivacyTab,
} from '../components/FormBuilderParts';
import {
	Button,
	EmptyState,
	ErrorNotice,
	Field,
	Loading,
	MoreMenu,
	Notice,
} from '../components/ui';

/**
 * A new form: name, email and a consent, ready to adjust.
 *
 * @return {Object} Form.
 */
function blankForm() {
	return {
		name: '',
		status: 'draft',
		definition: {
			elements: [
				{
					...newElement( 'field', 'contact.first_name' ),
					required: true,
				},
				{ ...newElement( 'field', 'contact.email' ), required: true },
				{
					...newElement( 'consent' ),
					purpose: 'privacy',
					text: __(
						'I agree that you store my details to handle my request.',
						'kwazi'
					),
					required: true,
				},
			],
			submit_label: '',
			after_submit: { type: 'message', message: '' },
			notify: { emails: [], owner: false },
			new_contacts: {
				status: 'lead',
				tags: [],
				owner_user_id: null,
				source: '',
			},
		},
	};
}

/**
 * First step of a new form: start blank or from a template. A template is created at once
 * (as a draft), so the fields it needs exist before the builder opens.
 *
 * @param {Object}   props         Props.
 * @param {Function} props.onBlank Start with the blank form.
 * @return {Element} Picker.
 */
function TemplatePicker( { onBlank } ) {
	const { setFlash } = useApp();
	const templates = useResource( '/forms/templates' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	const choose = async ( template ) => {
		setBusy( true );
		setError( null );
		try {
			const form = await api.post( '/forms', {
				name: template.name,
				template: template.key,
			} );
			setFlash( __( 'Form created.', 'kwazi' ) );
			navigate( `forms/${ form.id }` );
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'forms' ) }>
				{ __( '← All forms', 'kwazi' ) }
			</a>
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'New form', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'Start from scratch or from a ready-made form. You can change everything afterwards.',
							'kwazi'
						) }
					</p>
				</div>
			</header>
			<ErrorNotice error={ error || templates.error } />
			<div className="kw-templates">
				<button
					type="button"
					className="kw-card kw-template"
					disabled={ busy }
					onClick={ onBlank }
				>
					<b>{ __( 'Blank form', 'kwazi' ) }</b>
					<span className="kw-muted">
						{ __( 'First name, email and a consent.', 'kwazi' ) }
					</span>
				</button>
				{ templates.data?.map( ( template ) => (
					<button
						key={ template.key }
						type="button"
						className="kw-card kw-template"
						disabled={ busy }
						onClick={ () => choose( template ) }
					>
						<b>{ template.name }</b>
						<span className="kw-muted">
							{ template.description }
						</span>
					</button>
				) ) }
			</div>
			{ ! templates.data && ! templates.error && <Loading /> }
		</div>
	);
}

/**
 * Form builder screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Form id when editing.
 * @return {Element} Screen.
 */
export default function FormBuilder( { id } ) {
	const { setFlash } = useApp();
	const existing = useResource( id ? `/forms/${ id }` : null );
	const library = useFieldLibrary();
	const [ form, setForm ] = useState( id ? null : blankForm() );
	const [ picking, setPicking ] = useState( ! id );
	const [ deleting, setDeleting ] = useState( false );
	const [ tab, setTab ] = useState( 'fields' );
	const siteStyle = useResource( '/settings/form-style' );
	const [ selected, setSelected ] = useState( 0 );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ saved, setSaved ] = useState( null );
	const [ message, setMessage ] = useFlash();

	useEffect( () => {
		if ( existing.data ) {
			setForm( {
				name: existing.data.name,
				status: existing.data.status,
				definition: existing.data.definition,
			} );
		}
	}, [ existing.data ] );

	if ( ! config.can.forms ) {
		return (
			<EmptyState
				title={ __(
					'You don’t have permission to edit forms.',
					'kwazi'
				) }
			/>
		);
	}
	if ( picking ) {
		return <TemplatePicker onBlank={ () => setPicking( false ) } />;
	}
	if ( existing.error ) {
		return (
			<div className="kw-screen">
				<ErrorNotice error={ existing.error } />
			</div>
		);
	}
	if ( ! form ) {
		return <Loading />;
	}

	const definition = form.definition;
	const setDefinition = ( patch ) =>
		setForm( ( f ) => ( {
			...f,
			definition: { ...f.definition, ...patch },
		} ) );

	const save = async ( status = form.status ) => {
		setSaving( true );
		setErrors( {} );
		setError( null );
		const data = { name: form.name, status, definition };
		try {
			const result = id
				? await api.patch( `/forms/${ id }`, data )
				: await api.post( '/forms', data );
			setForm( {
				name: result.name,
				status: result.status,
				definition: result.definition,
			} );
			setSaved( new Date() );
			if ( ! id ) {
				setFlash( __( 'Form created.', 'kwazi' ) );
				navigate( `forms/${ result.id }` );
			}
			setSaving( false );
			return true;
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setSaving( false );
		return false;
	};

	// Saves, then opens the form in the theme (V9). The tab opens first, so no popup blocker stops it.
	const previewOnSite = async () => {
		const preview = window.open( '', '_blank' );
		if ( ( await save() ) && preview ) {
			preview.location.href = config.previewUrl.replace(
				'kwazi_form_preview=0',
				`kwazi_form_preview=${ id }`
			);
		} else if ( preview ) {
			preview.close();
		}
	};

	const tabs = [
		[ 'fields', __( 'Fields', 'kwazi' ) ],
		[ 'after', __( 'After sending', 'kwazi' ) ],
		[ 'style', __( 'Style', 'kwazi' ) ],
		[ 'privacy', __( 'Spam & privacy', 'kwazi' ) ],
		[ 'embed', __( 'On your website', 'kwazi' ) ],
	];
	const published = 'publish' === form.status;

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'forms' ) }>
				{ __( '← All forms', 'kwazi' ) }
			</a>
			<header className="kw-header kw-builder__head">
				<div className="kw-builder__name">
					<Field
						label={ __( 'Form name', 'kwazi' ) }
						error={ errors.name }
						extra={
							<span className="kw-builder__status">
								<span
									className={ `kw-pill kw-pill--${ published ? 'customer' : 'inactive' }` }
								>
									{ published
										? __( 'Published', 'kwazi' )
										: __( 'Draft', 'kwazi' ) }
								</span>
								{ saved && (
									<span className="kw-muted" role="status">
										{ sprintf(
											/* translators: %s: time */
											__( 'Saved at %s', 'kwazi' ),
											formatTime( saved.toISOString() )
										) }
									</span>
								) }
							</span>
						}
					>
						<input
							type="text"
							value={ form.name }
							maxLength="190"
							onChange={ ( e ) =>
								setForm( { ...form, name: e.target.value } )
							}
						/>
					</Field>
				</div>
				<div className="kw-header__actions">
					{ ! published && (
						<Button disabled={ saving } onClick={ () => save() }>
							{ __( 'Save draft', 'kwazi' ) }
						</Button>
					) }
					{ id && config.previewUrl && (
						<Button disabled={ saving } onClick={ previewOnSite }>
							{ __( 'Save and preview on the site', 'kwazi' ) }
						</Button>
					) }
					<Button
						variant="primary"
						disabled={ saving }
						onClick={ () => save( 'publish' ) }
					>
						{ published
							? __( 'Save changes', 'kwazi' )
							: __( 'Save and publish', 'kwazi' ) }
					</Button>
					{ id && (
						<MoreMenu
							actions={ [
								published && {
									title: __( 'Unpublish', 'kwazi' ),
									// Booking needs its form published; the notice below says why.
									isDisabled:
										saving || !! existing.data?.booking,
									onClick: () => save( 'draft' ),
								},
								{
									title: __( 'Delete form', 'kwazi' ),
									isDisabled: saving,
									onClick: () => setDeleting( true ),
								},
							] }
						/>
					) }
				</div>
			</header>
			{ deleting && (
				<DeleteFormDialog
					form={ {
						id,
						name: existing.data?.name ?? form.name,
						used_on: existing.data?.used_on ?? [],
						booking: existing.data?.booking ?? null,
					} }
					onCancel={ () => setDeleting( false ) }
					onError={ ( err ) => {
						setDeleting( false );
						setError( err );
					} }
					onDeleted={ () => {
						setFlash( __( 'Form moved to the trash.', 'kwazi' ) );
						navigate( 'forms' );
					} }
				/>
			) }
			{ existing.data?.booking && (
				<Notice status="info">
					{ bookingUseLabel( existing.data.booking ) }.{ ' ' }
					{ __(
						'Visitors fill this in when they book online, so it stays published and keeps a required email field.',
						'kwazi'
					) }{ ' ' }
					<a href={ href( 'services' ) }>
						{ __( 'Back to Services & team', 'kwazi' ) }
					</a>
				</Notice>
			) }
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			{ error && (
				<Notice status="error">
					{ error.message }
					{ Object.keys( errors ).length > 0 && (
						<ul className="kw-errors">
							{ Object.entries( errors ).map(
								( [ key, code ] ) => (
									<li key={ key }>
										{ errorPlace( key ) }:{ ' ' }
										{ errorMessage( code ) }
									</li>
								)
							) }
						</ul>
					) }
				</Notice>
			) }

			<div
				className="kw-tabs"
				role="tablist"
				aria-label={ __( 'Form sections', 'kwazi' ) }
			>
				{ tabs.map( ( [ key, label ] ) => (
					<button
						key={ key }
						type="button"
						role="tab"
						aria-selected={ tab === key }
						className={ tab === key ? 'is-active' : '' }
						onClick={ () => setTab( key ) }
					>
						{ label }
					</button>
				) ) }
			</div>

			<div role="tabpanel">
				{ 'fields' === tab && (
					<FieldsTab
						definition={ definition }
						setDefinition={ setDefinition }
						library={ library }
						errors={ errors }
						selected={ selected }
						setSelected={ setSelected }
					/>
				) }
				{ 'after' === tab && (
					<AfterSubmitTab
						definition={ definition }
						setDefinition={ setDefinition }
						errors={ errors }
					/>
				) }
				{ 'privacy' === tab && (
					<PrivacyTab
						definition={ definition }
						setDefinition={ setDefinition }
						errors={ errors }
					/>
				) }
				{ 'style' === tab && (
					<div className="kw-style-layout">
						<StyleEditor
							value={ definition.style || {} }
							inherited={ siteStyle.data || {} }
							errors={ Object.fromEntries(
								Object.entries( errors )
									.filter( ( [ key ] ) =>
										key.startsWith( 'style.' )
									)
									.map( ( [ key, code ] ) => [
										key.slice( 6 ),
										code,
									] )
							) }
							onChange={ ( style ) => setDefinition( { style } ) }
						/>
						<FormPreview
							definition={ definition }
							style={ {
								...( siteStyle.data || {} ),
								...( definition.style || {} ),
							} }
							fields={ library.fields }
						/>
					</div>
				) }
				{ 'embed' === tab && (
					<EmbedTab id={ id } published={ published } />
				) }
			</div>
		</div>
	);
}
