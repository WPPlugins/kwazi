/**
 * New / edit contact (mockup 7), with a duplicate check on the email address.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useId, useState } from '@wordpress/element';
import { FormTokenField } from '@wordpress/components';
import { api, useResource } from '../lib/api';
import { contactName, errorMessage, STATUS_LABELS } from '../lib/format';
import { href, navigate } from '../lib/router';
import { useApp } from '../lib/context';
import config from '../lib/config';
import { countryName, splitPhone, withCountry } from '../lib/phone';
import FieldInput from '../components/FieldInput';
import Picker from '../components/Picker';
import {
	Button,
	ButtonLink,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

const STANDARD = [
	'first_name',
	'last_name',
	'email',
	'phone',
	'status',
	'source',
];
const SOURCES = [
	__( 'Added by hand', 'kwazi' ),
	__( 'Phone', 'kwazi' ),
	__( 'Walk-in', 'kwazi' ),
	__( 'Referral', 'kwazi' ),
	__( 'Website', 'kwazi' ),
];

// Calling codes per country (PhoneNumber::COUNTRIES).
const countries = config.phoneCountries || {};

/**
 * Contact form screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Contact id when editing.
 * @return {Element} Screen.
 */
export default function ContactForm( { id } ) {
	const { team, setFlash } = useApp();
	const existing = useResource( id ? `/contacts/${ id }` : null );
	const fields = useResource( '/fields', { entity: 'contact' } );
	const groups = useResource( '/field-groups', { entity: 'contact' } );
	const tags = useResource( '/tags' );

	const [ values, setValues ] = useState( {
		status: 'lead',
		owner_user_id: config.user.id,
	} );
	const [ custom, setCustom ] = useState( {} );
	const [ contactTags, setContactTags ] = useState( [] );
	const [ organization, setOrganization ] = useState( null );
	const [ role, setRole ] = useState( '' );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ duplicate, setDuplicate ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	// The country of the phone number: the default of the business, or the one of a stored number.
	const [ phoneCountry, setPhoneCountry ] = useState(
		config.defaultCountry || ''
	);
	const phoneId = useId();

	useEffect( () => {
		if ( existing.data ) {
			const c = existing.data;
			const phone = splitPhone(
				c.phone,
				countries,
				config.defaultCountry || ''
			);
			setPhoneCountry( phone.country );
			setValues( {
				...Object.fromEntries(
					STANDARD.map( ( key ) => [ key, c[ key ] ?? '' ] )
				),
				phone: phone.national,
				owner_user_id: c.owner_user_id,
			} );
			setCustom( c.fields || {} );
			setContactTags( c.tags );
		}
	}, [ existing.data ] );

	if (
		( id && ! existing.data && ! existing.error ) ||
		! fields.data ||
		! groups.data
	) {
		return <Loading />;
	}

	const set = ( key ) => ( e ) =>
		setValues( { ...values, [ key ]: e.target.value } );
	const input = ( key, label, type = 'text', extra = {} ) => (
		<Field label={ label } error={ errors[ key ] }>
			<input
				type={ type }
				value={ values[ key ] ?? '' }
				onChange={ set( key ) }
				{ ...extra }
			/>
		</Field>
	);

	const checkDuplicate = async () => {
		const email = ( values.email || '' ).trim();
		if (
			! email ||
			( existing.data && existing.data.email === email.toLowerCase() )
		) {
			setDuplicate( null );
			return;
		}
		const matches = await api
			.post( '/contacts/duplicates', { email } )
			.catch( () => [] );
		setDuplicate( matches[ 0 ] || null );
	};

	const payload = () => ( {
		...Object.fromEntries(
			STANDARD.map( ( key ) => [ key, values[ key ] ?? '' ] )
		),
		phone: withCountry( values.phone, phoneCountry, countries ),
		...( config.can.manage
			? { owner_user_id: values.owner_user_id || null }
			: {} ),
		tags: contactTags,
		fields: Object.fromEntries(
			fields.data.map( ( f ) => [ f.key, custom[ f.key ] ?? '' ] )
		),
	} );

	const fail = ( err ) => {
		const details = err.details || {};
		if ( 'kwazi_duplicate' === err.code ) {
			setDuplicate( { id: details.id, visible: !! details.id } );
		} else if ( 'kwazi_invalid' === err.code ) {
			setErrors( details );
		}
		setError( err );
	};

	const save = async ( e ) => {
		e.preventDefault();
		setSaving( true );
		setErrors( {} );
		setError( null );
		try {
			const saved = id
				? await api.patch( `/contacts/${ id }`, {
						...payload(),
						mode: 'overwrite',
						// Refused with kwazi_changed when a colleague saved in between.
						expected_updated_at: existing.data.updated_at,
					} )
				: await api.post( '/contacts', payload() );
			let linkError = null;
			if ( ! id && organization ) {
				// The contact exists now; a failed link must not hide that.
				try {
					const orgId =
						organization.id ||
						(
							await api.post( '/organizations', {
								name: organization.label,
							} )
						).id;
					await api.put(
						`/organizations/${ orgId }/contacts/${ saved.id }`,
						{ role, is_primary: true }
					);
				} catch ( err ) {
					linkError = err;
				}
			}
			let done = id
				? __( 'Changes saved.', 'kwazi' )
				: __( 'Contact created.', 'kwazi' );
			if ( linkError ) {
				done = sprintf(
					/* translators: %s: error message */
					__(
						'Contact created, but linking the organization didn’t work: %s',
						'kwazi'
					),
					linkError.message
				);
			}
			setFlash( done );
			navigate( `contacts/${ saved.id }` );
		} catch ( err ) {
			fail( err );
			setSaving( false );
		}
	};

	// "Add missing details to it": fill the existing contact's empty fields with this form.
	const fillExisting = async () => {
		try {
			const data = payload();
			delete data.email;
			await api.patch( `/contacts/${ duplicate.id }`, data );
			setFlash(
				__( 'Missing details added to the existing contact.', 'kwazi' )
			);
			navigate( `contacts/${ duplicate.id }` );
		} catch ( err ) {
			fail( err );
		}
	};

	const sections = [
		...groups.data.map( ( group ) => ( {
			label: group.label,
			fields: fields.data.filter( ( f ) => f.group === group.id ),
		} ) ),
		{
			label: __( 'More details', 'kwazi' ),
			fields: fields.data.filter( ( f ) => ! f.group ),
		},
	].filter( ( section ) => section.fields.length );

	const title = id
		? sprintf(
				/* translators: %s: name of a contact or organization */ __(
					'Edit %s',
					'kwazi'
				),
				contactName( existing.data )
			)
		: __( 'New contact', 'kwazi' );

	return (
		<div className="kw-screen kw-screen--narrow">
			<a
				className="kw-back"
				href={ href( id ? `contacts/${ id }` : 'contacts' ) }
			>
				{ id
					? __( '← Back to contact', 'kwazi' )
					: __( '← All contacts', 'kwazi' ) }
			</a>
			<h1>{ title }</h1>

			{ duplicate && (
				<Notice status="warning">
					{ duplicate.visible ? (
						<>
							{ __(
								'A contact with this email address already exists.',
								'kwazi'
							) }{ ' ' }
							<a href={ href( `contacts/${ duplicate.id }` ) }>
								{ __( 'Open that contact', 'kwazi' ) }
							</a>
							{ ! id && (
								<>
									{ ' · ' }
									<Button
										variant="link"
										onClick={ fillExisting }
									>
										{ __(
											'Add missing details to it',
											'kwazi'
										) }
									</Button>
								</>
							) }
						</>
					) : (
						__(
							'A contact with this email address already exists, but someone else on your team owns it.',
							'kwazi'
						)
					) }
				</Notice>
			) }
			{ error && 'kwazi_changed' === error.code && (
				<Notice status="warning">
					{ __(
						'A colleague just saved this contact. Reload to see their changes, then make yours again.',
						'kwazi'
					) }{ ' ' }
					<Button
						onClick={ () => {
							setError( null );
							existing.reload();
						} }
					>
						{ __( 'Reload', 'kwazi' ) }
					</Button>
				</Notice>
			) }
			{ error &&
				! [ 'kwazi_duplicate', 'kwazi_changed' ].includes(
					error.code
				) && <ErrorNotice error={ error } /> }

			<form className="kw-form" onSubmit={ save } noValidate>
				<fieldset className="kw-card">
					<legend>{ __( 'Person', 'kwazi' ) }</legend>
					<div className="kw-grid">
						{ input( 'first_name', __( 'First name', 'kwazi' ) ) }
						{ input( 'last_name', __( 'Last name', 'kwazi' ) ) }
						{ input( 'email', __( 'Email', 'kwazi' ), 'email', {
							onBlur: checkDuplicate,
						} ) }
						<div
							className={ `kw-field${
								errors.phone ? ' kw-field--error' : ''
							}` }
						>
							<span className="kw-field__head">
								<label
									className="kw-field__label"
									htmlFor={ phoneId }
								>
									{ __( 'Phone', 'kwazi' ) }
								</label>
							</span>
							<span className="kw-phone">
								<select
									aria-label={ __( 'Country code', 'kwazi' ) }
									value={ phoneCountry }
									onChange={ ( e ) =>
										setPhoneCountry( e.target.value )
									}
								>
									<option value="">
										{ __( 'As typed', 'kwazi' ) }
									</option>
									{ Object.entries( countries ).map(
										( [ iso, [ code ] ] ) => (
											<option key={ iso } value={ iso }>
												{ `${ countryName(
													iso
												) } (+${ code })` }
											</option>
										)
									) }
								</select>
								<input
									id={ phoneId }
									type="tel"
									value={ values.phone ?? '' }
									onChange={ set( 'phone' ) }
									aria-invalid={
										!! errors.phone || undefined
									}
								/>
							</span>
							{ errors.phone && (
								<span className="kw-field__error">
									{ errorMessage( errors.phone ) }
								</span>
							) }
						</div>
					</div>
					<p className="kw-muted">
						{ __(
							'A contact needs at least a name, an email address or a phone number.',
							'kwazi'
						) }
					</p>
				</fieldset>

				{ ! id && (
					<fieldset className="kw-card">
						<legend>{ __( 'Organization', 'kwazi' ) }</legend>
						{ organization ? (
							<p>
								<b>{ organization.label }</b>
								{ ! organization.id && (
									<span className="kw-muted">
										{ ' ' }
										· { __( 'new', 'kwazi' ) }
									</span>
								) }{ ' ' }
								<Button
									variant="link"
									onClick={ () => setOrganization( null ) }
								>
									{ __( 'Change', 'kwazi' ) }
								</Button>
							</p>
						) : (
							<Picker
								label={ __( 'Organization', 'kwazi' ) }
								placeholder={ __(
									'Search or type a new name…',
									'kwazi'
								) }
								allowCreate
								search={ async ( term ) =>
									(
										await api.get( '/organizations', {
											search: term,
											per_page: 8,
										} )
									).items.map( ( o ) => ( {
										id: o.id,
										label: o.name,
										hint: o.city,
									} ) )
								}
								onPick={ setOrganization }
							/>
						) }
						<Field label={ __( 'Job title', 'kwazi' ) }>
							<input
								type="text"
								value={ role }
								placeholder={ __(
									'e.g. Office manager',
									'kwazi'
								) }
								onChange={ ( e ) => setRole( e.target.value ) }
							/>
						</Field>
					</fieldset>
				) }

				<fieldset className="kw-card">
					<legend>{ __( 'Status and owner', 'kwazi' ) }</legend>
					<div className="kw-grid">
						<Field
							label={ __( 'Status', 'kwazi' ) }
							error={ errors.status }
						>
							<select
								value={ values.status }
								onChange={ set( 'status' ) }
							>
								{ Object.entries( STATUS_LABELS ).map(
									( [ value, label ] ) => (
										<option key={ value } value={ value }>
											{ label }
										</option>
									)
								) }
							</select>
						</Field>
						{ config.can.manage && (
							<Field
								label={ __( 'Owner', 'kwazi' ) }
								error={ errors.owner_user_id }
							>
								<select
									value={ values.owner_user_id ?? '' }
									onChange={ ( e ) =>
										setValues( {
											...values,
											owner_user_id: e.target.value
												? Number( e.target.value )
												: null,
										} )
									}
								>
									<option value="">
										{ __( 'Nobody', 'kwazi' ) }
									</option>
									{ team.map( ( member ) => (
										<option
											key={ member.id }
											value={ member.id }
										>
											{ member.name }
										</option>
									) ) }
								</select>
							</Field>
						) }
						<Field
							label={ __( 'Source', 'kwazi' ) }
							error={ errors.source }
						>
							<input
								type="text"
								list="kw-sources"
								value={ values.source ?? '' }
								onChange={ set( 'source' ) }
							/>
							<datalist id="kw-sources">
								{ SOURCES.map( ( source ) => (
									<option key={ source } value={ source } />
								) ) }
							</datalist>
						</Field>
					</div>
					<FormTokenField
						label={ __( 'Tags', 'kwazi' ) }
						value={ contactTags }
						suggestions={ ( tags.data || [] ).map(
							( t ) => t.name
						) }
						onChange={ ( next ) =>
							setContactTags(
								next.map( ( t ) =>
									'string' === typeof t ? t : t.value
								)
							)
						}
						__experimentalExpandOnFocus
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</fieldset>

				{ sections.map( ( section ) => (
					<fieldset key={ section.label } className="kw-card">
						<legend>{ section.label }</legend>
						<div className="kw-grid">
							{ section.fields.map( ( field ) => (
								<FieldInput
									key={ field.key }
									field={ field }
									value={ custom[ field.key ] }
									error={ errors[ `fields.${ field.key }` ] }
									onChange={ ( value ) =>
										setCustom( {
											...custom,
											[ field.key ]: value,
										} )
									}
								/>
							) ) }
						</div>
					</fieldset>
				) ) }

				<div className="kw-actions">
					<ButtonLink
						href={ href( id ? `contacts/${ id }` : 'contacts' ) }
					>
						{ __( 'Cancel', 'kwazi' ) }
					</ButtonLink>
					<Button type="submit" variant="primary" disabled={ saving }>
						{ __( 'Save contact', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</div>
	);
}
