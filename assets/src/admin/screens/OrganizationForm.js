/**
 * New / edit organization.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { href, navigate } from '../lib/router';
import { duplicateReasons } from '../lib/format';
import { useApp } from '../lib/context';
import config from '../lib/config';
import FieldInput from '../components/FieldInput';
import {
	Button,
	ButtonLink,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

const STANDARD = [
	'name',
	'vat_number',
	'email',
	'phone',
	'website',
	'address_line',
	'postal_code',
	'city',
	'country',
];

/**
 * Organization form screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Organization id when editing.
 * @return {Element} Screen.
 */
export default function OrganizationForm( { id } ) {
	const { team, setFlash } = useApp();
	const existing = useResource( id ? `/organizations/${ id }` : null );
	const fields = useResource( '/fields', { entity: 'organization' } );
	const [ values, setValues ] = useState( { owner_user_id: config.user.id } );
	const [ custom, setCustom ] = useState( {} );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ similar, setSimilar ] = useState( [] );

	useEffect( () => {
		if ( existing.data ) {
			setValues( {
				...Object.fromEntries(
					STANDARD.map( ( key ) => [
						key,
						existing.data[ key ] ?? '',
					] )
				),
				owner_user_id: existing.data.owner_user_id,
			} );
			setCustom( existing.data.fields || {} );
		}
	}, [ existing.data ] );

	if ( ( id && ! existing.data && ! existing.error ) || ! fields.data ) {
		return <Loading />;
	}

	// A warning only: two branches may share a VAT number.
	const checkSimilar = async () => {
		if ( id ) {
			return;
		}
		const query = {
			name: ( values.name || '' ).trim(),
			vat_number: ( values.vat_number || '' ).trim(),
			email: ( values.email || '' ).trim(),
		};
		if ( ! query.name && ! query.vat_number && ! query.email ) {
			setSimilar( [] );
			return;
		}
		setSimilar(
			await api
				.post( '/organizations/duplicates', query )
				.catch( () => [] )
		);
	};

	const input = ( key, label, type = 'text', extra = {} ) => (
		<Field label={ label } error={ errors[ key ] }>
			<input
				type={ type }
				value={ values[ key ] ?? '' }
				onChange={ ( e ) =>
					setValues( { ...values, [ key ]: e.target.value } )
				}
				{ ...extra }
			/>
		</Field>
	);

	const save = async ( e ) => {
		e.preventDefault();
		setSaving( true );
		setErrors( {} );
		setError( null );
		const data = {
			...Object.fromEntries(
				STANDARD.map( ( key ) => [ key, values[ key ] ?? '' ] )
			),
			...( config.can.manage
				? { owner_user_id: values.owner_user_id || null }
				: {} ),
			fields: Object.fromEntries(
				fields.data.map( ( f ) => [ f.key, custom[ f.key ] ?? '' ] )
			),
		};
		try {
			const saved = id
				? await api.patch( `/organizations/${ id }`, {
						...data,
						mode: 'overwrite',
					} )
				: await api.post( '/organizations', data );
			setFlash(
				id
					? __( 'Changes saved.', 'kwazi' )
					: __( 'Organization created.', 'kwazi' )
			);
			navigate( `organizations/${ saved.id }` );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
			setSaving( false );
		}
	};

	return (
		<div className="kw-screen kw-screen--narrow">
			<a
				className="kw-back"
				href={ href( id ? `organizations/${ id }` : 'organizations' ) }
			>
				{ id
					? __( '← Back to organization', 'kwazi' )
					: __( '← All organizations', 'kwazi' ) }
			</a>
			<h1>
				{ id
					? sprintf(
							/* translators: %s: name of a contact or organization */ __(
								'Edit %s',
								'kwazi'
							),
							existing.data.name
						)
					: __( 'New organization', 'kwazi' ) }
			</h1>
			{ similar.length > 0 && (
				<Notice status="warning">
					<p>
						{ __(
							'This organization may already exist:',
							'kwazi'
						) }
					</p>
					<ul>
						{ similar.map( ( { organization, reasons } ) => (
							<li key={ organization.id }>
								<a
									href={ href(
										`organizations/${ organization.id }`
									) }
								>
									{ organization.name }
								</a>{ ' ' }
								<span className="kw-muted">
									({ duplicateReasons( reasons ) })
								</span>
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			<ErrorNotice error={ error } />
			<form className="kw-form" onSubmit={ save } noValidate>
				<fieldset className="kw-card">
					<legend>{ __( 'Organization', 'kwazi' ) }</legend>
					<div className="kw-grid">
						{ input( 'name', __( 'Name', 'kwazi' ), 'text', {
							required: true,
							onBlur: checkSimilar,
						} ) }
						{ input(
							'vat_number',
							__( 'VAT number', 'kwazi' ),
							'text',
							{
								onBlur: checkSimilar,
							}
						) }
						{ input( 'email', __( 'Email', 'kwazi' ), 'email', {
							onBlur: checkSimilar,
						} ) }
						{ input( 'phone', __( 'Phone', 'kwazi' ), 'tel' ) }
						{ input( 'website', __( 'Website', 'kwazi' ), 'text', {
							placeholder: 'example.com',
						} ) }
					</div>
				</fieldset>
				<fieldset className="kw-card">
					<legend>{ __( 'Address', 'kwazi' ) }</legend>
					<div className="kw-grid">
						{ input(
							'address_line',
							__( 'Street and number', 'kwazi' )
						) }
						{ input( 'postal_code', __( 'Postal code', 'kwazi' ) ) }
						{ input( 'city', __( 'City', 'kwazi' ) ) }
						{ input(
							'country',
							__( 'Country code', 'kwazi' ),
							'text',
							{ maxLength: 2, placeholder: 'BE' }
						) }
					</div>
				</fieldset>
				{ ( config.can.manage || fields.data.length > 0 ) && (
					<fieldset className="kw-card">
						<legend>{ __( 'More', 'kwazi' ) }</legend>
						<div className="kw-grid">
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
							{ fields.data.map( ( field ) => (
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
				) }
				<div className="kw-actions">
					<ButtonLink
						href={ href(
							id ? `organizations/${ id }` : 'organizations'
						) }
					>
						{ __( 'Cancel', 'kwazi' ) }
					</ButtonLink>
					<Button type="submit" variant="primary" disabled={ saving }>
						{ __( 'Save organization', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</div>
	);
}
