/**
 * Organization detail (mockup 10): details, people with their role, everyone's timeline.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { contactName, safeUrl } from '../lib/format';
import { href, navigate } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import config from '../lib/config';
import Timeline, { useTimeline } from '../components/Timeline';
import MergeDialog from '../components/MergeDialog';
import Picker from '../components/Picker';
import { fieldText } from '../components/FieldInput';
import {
	Avatar,
	Check,
	Button,
	ButtonLink,
	ConfirmDialog,
	ErrorNotice,
	Field,
	Loading,
	MoreMenu,
	Notice,
} from '../components/ui';

/**
 * Organization detail screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Organization id.
 * @return {Element} Screen.
 */
export default function OrganizationDetail( { id } ) {
	const { teamNames, setFlash } = useApp();
	const [ message, setMessage ] = useFlash();
	const org = useResource( `/organizations/${ id }` );
	const people = useResource( `/organizations/${ id }/contacts` );
	const fields = useResource( '/fields', { entity: 'organization' } );
	const timeline = useTimeline( `/organizations/${ id }/activities` );
	const [ adding, setAdding ] = useState( null );
	const [ role, setRole ] = useState( '' );
	const [ primary, setPrimary ] = useState( false );
	const [ confirm, setConfirm ] = useState( false );
	const [ merging, setMerging ] = useState( false );
	const [ error, setError ] = useState( null );

	if ( org.error ) {
		return (
			<div className="kw-screen">
				<a className="kw-back" href={ href( 'organizations' ) }>
					{ __( '← All organizations', 'kwazi' ) }
				</a>
				<ErrorNotice error={ org.error } />
			</div>
		);
	}
	if ( ! org.data ) {
		return <Loading />;
	}

	const o = org.data;
	const refresh = () => {
		people.reload();
		timeline.reload();
	};
	const link = async ( e ) => {
		e.preventDefault();
		try {
			await api.put( `/organizations/${ id }/contacts/${ adding.id }`, {
				role,
				is_primary: primary,
			} );
			setAdding( null );
			setRole( '' );
			setPrimary( false );
			refresh();
		} catch ( err ) {
			setError( err );
		}
	};
	const unlink = async ( contactId ) => {
		try {
			await api.del( `/organizations/${ id }/contacts/${ contactId }` );
			refresh();
		} catch ( err ) {
			setError( err );
		}
	};
	const remove = async () => {
		try {
			await api.del( `/organizations/${ id }` );
			setFlash(
				sprintf(
					/* translators: %s: name of a contact or organization */ __(
						'%s was moved to the trash.',
						'kwazi'
					),
					o.name
				)
			);
			navigate( 'organizations' );
		} catch ( err ) {
			setError( err );
			setConfirm( false );
		}
	};

	const address = [
		o.address_line,
		[ o.postal_code, o.city ].filter( Boolean ).join( ' ' ),
		o.country,
	].filter( Boolean );

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'organizations' ) }>
				{ __( '← All organizations', 'kwazi' ) }
			</a>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ error } />

			<header className="kw-header">
				<Avatar name={ o.name } square size="large" />
				<div className="kw-header__text">
					<h1>{ o.name }</h1>
					<p className="kw-muted">
						{ [
							o.vat_number &&
								sprintf(
									/* translators: %s: VAT number */
									__( 'VAT %s', 'kwazi' ),
									o.vat_number
								),
							o.city,
							teamNames[ o.owner_user_id ] &&
								sprintf(
									/* translators: %s: owner name */
									__( 'Owner: %s', 'kwazi' ),
									teamNames[ o.owner_user_id ]
								),
						]
							.filter( Boolean )
							.join( ' · ' ) }
					</p>
				</div>
				<div className="kw-header__actions">
					{ config.can.edit && (
						<ButtonLink
							href={ href( `organizations/${ id }/edit` ) }
						>
							{ __( 'Edit', 'kwazi' ) }
						</ButtonLink>
					) }
					{ config.can.edit && (
						<Button
							variant="primary"
							onClick={ () => setAdding( {} ) }
						>
							{ __( '+ Add person', 'kwazi' ) }
						</Button>
					) }
					{ config.can.delete && (
						<MoreMenu
							actions={ [
								{
									title: __(
										'Merge with another organization…',
										'kwazi'
									),
									onClick: () => setMerging( true ),
								},
								{
									title: __( 'Move to the trash', 'kwazi' ),
									onClick: () => setConfirm( true ),
								},
							] }
						/>
					) }
				</div>
			</header>

			{ merging && (
				<MergeDialog
					entity="organizations"
					keep={ {
						id,
						label: o.name,
						hint: [ o.vat_number, o.city ]
							.filter( Boolean )
							.join( ' · ' ),
					} }
					onCancel={ () => setMerging( false ) }
					onMerged={ ( kept, other ) => {
						setMerging( false );
						setMessage(
							sprintf(
								/* translators: %s: name of the organization that was merged into this one */
								__(
									'%s was merged into this organization.',
									'kwazi'
								),
								other.label
							)
						);
						org.reload();
						refresh();
					} }
				/>
			) }

			{ confirm && (
				<ConfirmDialog
					title={ __( 'Move to the trash?', 'kwazi' ) }
					message={ __(
						'The organization moves to the trash. Its people stay in your contacts, and they’re linked again if you restore it.',
						'kwazi'
					) }
					confirm={ __( 'Move to trash', 'kwazi' ) }
					onCancel={ () => setConfirm( false ) }
					onConfirm={ remove }
				/>
			) }

			<div className="kw-columns">
				<div className="kw-columns__side">
					<section className="kw-card">
						<h2>{ __( 'Details', 'kwazi' ) }</h2>
						<dl className="kw-details">
							<dt>{ __( 'VAT number', 'kwazi' ) }</dt>
							<dd>{ o.vat_number || '—' }</dd>
							<dt>{ __( 'Address', 'kwazi' ) }</dt>
							<dd>
								{ address.length
									? address.map( ( line ) => (
											<div key={ line }>{ line }</div>
										) )
									: '—' }
							</dd>
							<dt>{ __( 'Website', 'kwazi' ) }</dt>
							<dd>
								{ safeUrl( o.website ) ? (
									<a
										href={ safeUrl( o.website ) }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ o.website.replace(
											/^https?:\/\//i,
											''
										) }
									</a>
								) : (
									o.website || '—'
								) }
							</dd>
							<dt>{ __( 'Phone', 'kwazi' ) }</dt>
							<dd>{ o.phone || '—' }</dd>
							<dt>{ __( 'Email', 'kwazi' ) }</dt>
							<dd>
								{ o.email ? (
									<a href={ `mailto:${ o.email }` }>
										{ o.email }
									</a>
								) : (
									'—'
								) }
							</dd>
							{ ( fields.data || [] ).map( ( field ) => [
								<dt key={ `${ field.key }-t` }>
									{ field.label }
								</dt>,
								<dd key={ `${ field.key }-d` }>
									{ fieldText(
										field,
										o.fields[ field.key ]
									) }
								</dd>,
							] ) }
						</dl>
					</section>

					<section className="kw-card">
						<h2>
							{ sprintf(
								/* translators: %d: number of people */
								__( 'People (%d)', 'kwazi' ),
								( people.data || [] ).length
							) }
						</h2>
						{ adding && (
							<form
								className="kw-form kw-link-form"
								onSubmit={ link }
							>
								{ adding.id ? (
									<p>
										<b>{ adding.label }</b>{ ' ' }
										<Button
											variant="link"
											onClick={ () => setAdding( {} ) }
										>
											{ __( 'Change', 'kwazi' ) }
										</Button>
									</p>
								) : (
									<Picker
										label={ __( 'Person', 'kwazi' ) }
										placeholder={ __(
											'Search contacts…',
											'kwazi'
										) }
										search={ async ( term ) =>
											(
												await api.get( '/contacts', {
													search: term,
													per_page: 8,
												} )
											).items.map( ( c ) => ( {
												id: c.id,
												label: contactName( c ),
												hint: c.email,
											} ) )
										}
										onPick={ setAdding }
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
										onChange={ ( e ) =>
											setRole( e.target.value )
										}
									/>
								</Field>
								<Check
									checked={ primary }
									onChange={ setPrimary }
								>
									{ __(
										'This is their main organization',
										'kwazi'
									) }
								</Check>
								<div className="kw-actions">
									<Button onClick={ () => setAdding( null ) }>
										{ __( 'Cancel', 'kwazi' ) }
									</Button>
									<Button
										type="submit"
										variant="primary"
										disabled={ ! adding.id }
									>
										{ __( 'Link', 'kwazi' ) }
									</Button>
								</div>
							</form>
						) }
						{ ! ( people.data || [] ).length && ! adding && (
							<p className="kw-muted">
								{ __( 'No people added yet.', 'kwazi' ) }
							</p>
						) }
						<ul className="kw-people">
							{ ( people.data || [] ).map(
								( {
									contact,
									role: personRole,
									is_primary: isPrimary,
								} ) => (
									<li key={ contact.id }>
										<Avatar
											name={ contactName( contact ) }
										/>
										<div>
											<a
												href={ href(
													`contacts/${ contact.id }`
												) }
											>
												{ contactName( contact ) }
											</a>
											<div className="kw-muted">
												{ [
													personRole,
													isPrimary &&
														__(
															'main organization',
															'kwazi'
														),
												]
													.filter( Boolean )
													.join( ' · ' ) }
											</div>
										</div>
										{ config.can.edit && (
											<button
												type="button"
												className="kw-icon-button"
												aria-label={ sprintf(
													/* translators: %s: contact name */
													__(
														'Remove %s from this organization',
														'kwazi'
													),
													contactName( contact )
												) }
												onClick={ () =>
													unlink( contact.id )
												}
											>
												×
											</button>
										) }
									</li>
								)
							) }
						</ul>
					</section>
				</div>

				<section className="kw-card kw-columns__main">
					<h2>
						{ sprintf(
							/* translators: %s: organization name */
							__( 'Activity of everyone at %s', 'kwazi' ),
							o.name
						) }
					</h2>
					<Timeline timeline={ timeline } showContact />
				</section>
			</div>
		</div>
	);
}
