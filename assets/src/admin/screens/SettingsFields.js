/**
 * Settings → Fields (mockup 15): one field library per entity, in groups.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api, useResource } from '../lib/api';
import { fieldLabel } from '../lib/format';
import { fieldUsage } from '../lib/forms';
import config from '../lib/config';
import { href } from '../lib/router';
import useFieldLibrary from '../lib/useFieldLibrary';
import SettingsNav from '../components/SettingsNav';
import {
	Button,
	Check,
	ConfirmDialog,
	ErrorNotice,
	Field,
	Loading,
} from '../components/ui';

const TYPES = {
	text: __( 'Text', 'kwazi' ),
	long_text: __( 'Long text', 'kwazi' ),
	email: __( 'Email', 'kwazi' ),
	phone: __( 'Phone', 'kwazi' ),
	url: __( 'Web address', 'kwazi' ),
	number: __( 'Number', 'kwazi' ),
	date: __( 'Date', 'kwazi' ),
	dropdown: __( 'Dropdown', 'kwazi' ),
	choices: __( 'Choice list', 'kwazi' ),
	checkbox: __( 'Checkbox', 'kwazi' ),
};

const STANDARD = {
	contact: [
		[ 'first_name', 'text' ],
		[ 'last_name', 'text' ],
		[ 'email', 'email' ],
		[ 'phone', 'phone' ],
		[ 'status', 'dropdown' ],
		[ 'source', 'text' ],
	],
	organization: [
		[ 'name', 'text' ],
		[ 'vat_number', 'text' ],
		[ 'email', 'email' ],
		[ 'phone', 'phone' ],
		[ 'website', 'url' ],
		[ 'address_line', 'text' ],
		[ 'postal_code', 'text' ],
		[ 'city', 'text' ],
		[ 'country', 'text' ],
	],
	// A request (submission) has no standard fields of its own.
	submission: [],
};

/**
 * Fields settings screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsFields() {
	const [ entity, setEntity ] = useState( 'contact' );
	const fields = useResource( '/fields', { entity, include_archived: true } );
	const groups = useResource( '/field-groups', { entity } );
	const library = useFieldLibrary();
	const forms = useResource( config.can.forms ? '/forms' : null );
	const [ editing, setEditing ] = useState( null );
	const [ group, setGroup ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );
	const [ showArchived, setShowArchived ] = useState( false );
	const [ error, setError ] = useState( null );

	const reload = () => {
		fields.reload();
		groups.reload();
		library.reload();
	};
	const run = async ( request ) => {
		setError( null );
		try {
			await request;
			reload();
		} catch ( err ) {
			// Archiving a field that a published form asks for (the server refuses): name the forms.
			const names = ( err?.details?.forms || [] ).map( ( f ) => f.name );
			setError(
				'kwazi_in_use' === err?.code && names.length
					? {
							message: sprintf(
								/* translators: %s: form names */
								__(
									'Published forms still ask for this field: %s. Remove it there, or unpublish the form, first.',
									'kwazi'
								),
								names.join( ', ' )
							),
						}
					: err
			);
		}
	};

	const usedIn = ( key ) =>
		fieldUsage( forms.data || [], `${ entity }.fields.${ key }` ).join(
			', '
		) || '—';
	const all = fields.data || [];
	const active = all.filter( ( f ) => ! f.archived );
	const archived = all.filter( ( f ) => f.archived );
	const sections = [
		...( groups.data || [] ).map( ( g ) => ( {
			group: g,
			fields: active.filter( ( f ) => f.group === g.id ),
		} ) ),
		{ group: null, fields: active.filter( ( f ) => ! f.group ) },
	];

	const row = ( field ) => (
		<tr key={ field.id }>
			<td>
				<b>{ field.label }</b>
			</td>
			<td className="kw-muted">
				{ TYPES[ field.type ] }
				{ field.options.length > 0 &&
					' · ' +
						sprintf(
							/* translators: %d: number of options */
							_n(
								'%d option',
								'%d options',
								field.options.length,
								'kwazi'
							),
							field.options.length
						) }
			</td>
			<td>
				<code>{ field.key }</code>
			</td>
			<td className="kw-muted">{ usedIn( field.key ) }</td>
			<td>
				{ 'submission' !== field.entity && (
					<input
						type="checkbox"
						checked={ field.show_in_list }
						disabled={ field.archived }
						aria-label={ sprintf(
							/* translators: %s: field label */
							__( 'Show %s in the list', 'kwazi' ),
							field.label
						) }
						onChange={ ( e ) =>
							run(
								api.patch( `/fields/${ field.id }`, {
									show_in_list: e.target.checked,
								} )
							)
						}
					/>
				) }
			</td>
			<td className="kw-table__actions">
				{ field.archived ? (
					<Button
						variant="link"
						onClick={ () =>
							run(
								api.patch( `/fields/${ field.id }`, {
									archived: false,
								} )
							)
						}
					>
						{ __( 'Restore', 'kwazi' ) }
					</Button>
				) : (
					<>
						<Button
							variant="link"
							onClick={ () => setEditing( field ) }
						>
							{ __( 'Edit', 'kwazi' ) }
						</Button>
						<Button
							variant="link"
							onClick={ () =>
								run( api.del( `/fields/${ field.id }` ) )
							}
						>
							{ __( 'Archive', 'kwazi' ) }
						</Button>
					</>
				) }
			</td>
		</tr>
	);

	const table = ( rows ) => (
		<div className="kw-table-wrap">
			<table className="kw-table">
				<thead>
					<tr>
						<th>{ __( 'Field', 'kwazi' ) }</th>
						<th>{ __( 'Type', 'kwazi' ) }</th>
						<th>{ __( 'Technical name', 'kwazi' ) }</th>
						<th>{ __( 'Used in', 'kwazi' ) }</th>
						<th>{ __( 'Column in the list', 'kwazi' ) }</th>
						<th>
							<span className="screen-reader-text">
								{ __( 'Actions', 'kwazi' ) }
							</span>
						</th>
					</tr>
				</thead>
				<tbody>{ rows }</tbody>
			</table>
		</div>
	);

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="fields" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Fields', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'All the details you keep about contacts and organizations. Forms, imports and exports all use these fields.',
								'kwazi'
							) }
						</p>
					</div>
					<div className="kw-header__actions">
						<Button onClick={ () => setGroup( {} ) }>
							{ __( '+ Add group', 'kwazi' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => setEditing( {} ) }
						>
							{ __( '+ Add field', 'kwazi' ) }
						</Button>
					</div>
				</header>

				<div
					className="kw-tabs"
					role="tablist"
					aria-label={ __( 'Fields for', 'kwazi' ) }
				>
					{ [
						[ 'contact', __( 'Contact', 'kwazi' ) ],
						[ 'organization', __( 'Organization', 'kwazi' ) ],
						[ 'submission', __( 'Submission', 'kwazi' ) ],
					].map( ( [ key, label ] ) => (
						<button
							key={ key }
							type="button"
							role="tab"
							aria-selected={ entity === key }
							className={ entity === key ? 'is-active' : '' }
							onClick={ () => setEntity( key ) }
						>
							{ library.loading
								? label
								: `${ label } (${ library.fields[ key ].length })` }
						</button>
					) ) }
				</div>

				<ErrorNotice error={ error || fields.error } />
				{ ! fields.data || ! groups.data ? (
					<Loading />
				) : (
					<>
						{ STANDARD[ entity ].length > 0 && (
							<section className="kw-card kw-card--flush">
								<div className="kw-card__head">
									<h2>{ __( 'Basics', 'kwazi' ) }</h2>
									<span className="kw-muted">
										{ __( 'Built-in fields', 'kwazi' ) }
									</span>
								</div>
								{ table(
									STANDARD[ entity ].map(
										( [ key, type ] ) => (
											<tr key={ key }>
												<td>
													<b>{ fieldLabel( key ) }</b>{ ' ' }
													<span className="kw-muted">
														{ __(
															'built-in',
															'kwazi'
														) }
													</span>
												</td>
												<td className="kw-muted">
													{ TYPES[ type ] }
												</td>
												<td>
													<code>{ key }</code>
												</td>
												<td className="kw-muted">
													{ fieldUsage(
														forms.data || [],
														`${ entity }.${ key }`
													).join( ', ' ) || '—' }
												</td>
												<td />
												<td />
											</tr>
										)
									)
								) }
							</section>
						) }

						{ sections.map( ( { group: g, fields: list } ) =>
							! g && ! list.length ? null : (
								<section
									key={ g?.id || 'none' }
									className="kw-card kw-card--flush"
								>
									<div className="kw-card__head">
										<h2>
											{ g
												? g.label
												: __(
														'Other fields',
														'kwazi'
													) }
										</h2>
										<span className="kw-muted">
											{ sprintf(
												/* translators: %d: number of fields */ _n(
													'%d custom field',
													'%d custom fields',
													list.length,
													'kwazi'
												),
												list.length
											) }
										</span>
										{ g && (
											<span className="kw-card__actions">
												<Button
													variant="link"
													onClick={ () =>
														setGroup( g )
													}
												>
													{ __( 'Rename', 'kwazi' ) }
												</Button>
												<Button
													variant="link"
													onClick={ () =>
														setDeleting( g )
													}
												>
													{ __( 'Delete', 'kwazi' ) }
												</Button>
											</span>
										) }
									</div>
									{ list.length ? (
										table( list.map( row ) )
									) : (
										<p className="kw-muted kw-card__empty">
											{ __(
												'No fields in this group yet.',
												'kwazi'
											) }
										</p>
									) }
								</section>
							)
						) }

						{ archived.length > 0 && (
							<section className="kw-card kw-card--flush">
								<div className="kw-card__head">
									<h2>{ __( 'Archived', 'kwazi' ) }</h2>
									<span className="kw-muted">
										{ __(
											'Hidden everywhere, but what was filled in is kept.',
											'kwazi'
										) }
									</span>
									<span className="kw-card__actions">
										<Button
											variant="link"
											aria-expanded={ showArchived }
											onClick={ () =>
												setShowArchived(
													! showArchived
												)
											}
										>
											{ showArchived
												? __( 'Hide', 'kwazi' )
												: __( 'Show', 'kwazi' ) }
										</Button>
									</span>
								</div>
								{ showArchived && table( archived.map( row ) ) }
							</section>
						) }
					</>
				) }
				{ 'contact' === entity && config.can.manage && <TagsCard /> }
			</div>

			{ editing && (
				<FieldModal
					entity={ entity }
					field={ editing }
					groups={ groups.data || [] }
					onClose={ () => setEditing( null ) }
					onSaved={ () => {
						setEditing( null );
						reload();
					} }
				/>
			) }
			{ group && (
				<GroupModal
					entity={ entity }
					group={ group }
					onClose={ () => setGroup( null ) }
					onSaved={ () => {
						setGroup( null );
						reload();
					} }
				/>
			) }
			{ deleting && (
				<ConfirmDialog
					title={ __( 'Delete this group?', 'kwazi' ) }
					message={ __(
						'Its fields stay and move to “Other fields”.',
						'kwazi'
					) }
					confirm={ __( 'Delete group', 'kwazi' ) }
					onCancel={ () => setDeleting( null ) }
					onConfirm={ async () => {
						await run(
							api.del( `/field-groups/${ deleting.id }` )
						);
						setDeleting( null );
					} }
				/>
			) }
		</div>
	);
}

/**
 * Tags of contacts (B68): how many contacts carry each, rename it or take it off every contact.
 *
 * @return {Element} Card.
 */
function TagsCard() {
	const tags = useResource( '/tags' );
	const [ renaming, setRenaming ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );
	const [ error, setError ] = useState( null );

	if ( ! tags.data?.length ) {
		return null;
	}
	return (
		<section className="kw-card kw-card--flush">
			<div className="kw-card__head">
				<h2>{ __( 'Tags', 'kwazi' ) }</h2>
				<span className="kw-muted">
					{ __( 'Labels you put on contacts', 'kwazi' ) }
				</span>
			</div>
			<ErrorNotice error={ error } />
			<div className="kw-table-wrap">
				<table className="kw-table">
					<thead>
						<tr>
							<th>{ __( 'Tag', 'kwazi' ) }</th>
							<th>{ __( 'Contacts', 'kwazi' ) }</th>
							<th>
								<span className="screen-reader-text">
									{ __( 'Actions', 'kwazi' ) }
								</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ tags.data.map( ( tag ) => (
							<tr key={ tag.slug }>
								<td>
									<b>{ tag.name }</b>
								</td>
								<td>
									{ tag.contacts > 0 ? (
										<a
											href={ href(
												`contacts?tag=${ encodeURIComponent(
													tag.slug
												) }`
											) }
										>
											{ sprintf(
												/* translators: %d: number of contacts */
												_n(
													'%d contact',
													'%d contacts',
													tag.contacts,
													'kwazi'
												),
												tag.contacts
											) }
										</a>
									) : (
										<span className="kw-muted">
											{ __( 'Not used yet', 'kwazi' ) }
										</span>
									) }
								</td>
								<td className="kw-table__actions">
									<Button
										variant="link"
										onClick={ () => setRenaming( tag ) }
									>
										{ __( 'Rename', 'kwazi' ) }
									</Button>
									<Button
										variant="link"
										onClick={ () => setDeleting( tag ) }
									>
										{ __( 'Delete', 'kwazi' ) }
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ renaming && (
				<TagModal
					tag={ renaming }
					onClose={ () => setRenaming( null ) }
					onSaved={ () => {
						setRenaming( null );
						tags.reload();
					} }
				/>
			) }
			{ deleting && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: tag name */
						__( 'Delete the tag “%s”?', 'kwazi' ),
						deleting.name
					) }
					message={
						deleting.contacts > 0
							? sprintf(
									/* translators: %d: number of contacts */
									_n(
										'It is taken off %d contact. This can’t be undone.',
										'It is taken off %d contacts. This can’t be undone.',
										deleting.contacts,
										'kwazi'
									),
									deleting.contacts
								)
							: __(
									'No contact has it. This can’t be undone.',
									'kwazi'
								)
					}
					confirm={ __( 'Delete tag', 'kwazi' ) }
					onCancel={ () => setDeleting( null ) }
					onConfirm={ async () => {
						setError( null );
						try {
							await api.del(
								`/tags/${ encodeURIComponent( deleting.slug ) }`
							);
							tags.reload();
						} catch ( err ) {
							setError( err );
						}
						setDeleting( null );
					} }
				/>
			) }
		</section>
	);
}

/**
 * Rename a tag: every contact keeps it under the new name.
 *
 * @param {Object}     props         Props.
 * @param {Object}     props.tag     Tag: { name, slug, contacts }.
 * @param {() => void} props.onClose Closes the dialog.
 * @param {() => void} props.onSaved Called after saving.
 * @return {Element} Dialog.
 */
function TagModal( { tag, onClose, onSaved } ) {
	const [ name, setName ] = useState( tag.name );
	const [ error, setError ] = useState( null );
	const save = async ( event ) => {
		event.preventDefault();
		setError( null );
		try {
			await api.patch( `/tags/${ encodeURIComponent( tag.slug ) }`, {
				name,
			} );
			onSaved();
		} catch ( err ) {
			setError(
				'kwazi_duplicate' === err?.code
					? __( 'Another tag already has this name.', 'kwazi' )
					: err.details?.name || err.message
			);
		}
	};
	return (
		<Modal
			title={ __( 'Rename tag', 'kwazi' ) }
			onRequestClose={ onClose }
			className="kw-modal"
			size="small"
		>
			<form className="kw-form" onSubmit={ save }>
				<Field
					label={ __( 'Name', 'kwazi' ) }
					error={ error }
					help={ __(
						'Every contact with this tag keeps it under the new name. Connected apps that filter on the old name need the new one.',
						'kwazi'
					) }
				>
					<input
						type="text"
						value={ name }
						maxLength={ 100 }
						onChange={ ( e ) => setName( e.target.value ) }
					/>
				</Field>
				<div className="kw-actions">
					<Button onClick={ onClose }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button type="submit" variant="primary">
						{ __( 'Save', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * Add or edit a field.
 *
 * @param {Object}   props         Props.
 * @param {string}   props.entity  Entity.
 * @param {Object}   props.field   Field, or {} for a new one.
 * @param {Array}    props.groups  Groups.
 * @param {Function} props.onClose Close handler.
 * @param {Function} props.onSaved Saved handler.
 * @return {Element} Modal.
 */
function FieldModal( { entity, field, groups, onClose, onSaved } ) {
	const isNew = ! field.id;
	const [ values, setValues ] = useState( {
		label: field.label || '',
		type: field.type || 'text',
		options: ( field.options || [] ).join( '\n' ),
		group: field.group || '',
		show_in_list: !! field.show_in_list,
	} );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const hasOptions = [ 'dropdown', 'choices' ].includes( values.type );

	const save = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		const data = {
			label: values.label,
			group: values.group || null,
			show_in_list: values.show_in_list,
			...( hasOptions
				? {
						options: values.options
							.split( '\n' )
							.map( ( o ) => o.trim() )
							.filter( Boolean ),
					}
				: {} ),
		};
		try {
			await ( isNew
				? api.post( '/fields', { ...data, entity, type: values.type } )
				: api.patch( `/fields/${ field.id }`, data ) );
			onSaved();
		} catch ( err ) {
			if ( 'kwazi_duplicate' === err?.code ) {
				setErrors( {
					label: __(
						'Another field already has this name (perhaps an archived one). Choose another name.',
						'kwazi'
					),
				} );
			} else if ( 'kwazi_in_use' === err?.code && err.details?.options ) {
				setErrors( {
					options: sprintf(
						/* translators: 1: removed options, 2: number of records */
						_n(
							'%2$d record still has %1$s. Change it there first.',
							'%2$d records still have %1$s. Change them there first.',
							err.details.count,
							'kwazi'
						),
						err.details.options.join( ', ' ),
						err.details.count
					),
				} );
			} else {
				setErrors( err.details || { label: 'invalid' } );
			}
			setBusy( false );
		}
	};

	return (
		<Modal
			title={
				isNew ? __( 'Add field', 'kwazi' ) : __( 'Edit field', 'kwazi' )
			}
			onRequestClose={ onClose }
			className="kw-modal"
		>
			<form className="kw-form" onSubmit={ save }>
				<Field
					label={ __( 'Name of the field', 'kwazi' ) }
					error={ errors.label }
					help={
						isNew
							? __(
									'The technical name for exports and connected apps is made from this name and never changes.',
									'kwazi'
								)
							: undefined
					}
				>
					<input
						type="text"
						value={ values.label }
						onChange={ ( e ) =>
							setValues( { ...values, label: e.target.value } )
						}
					/>
				</Field>
				<Field
					label={ __( 'Type', 'kwazi' ) }
					error={ errors.type }
					hint={
						isNew
							? undefined
							: __( 'The type can’t be changed later.', 'kwazi' )
					}
				>
					<select
						value={ values.type }
						disabled={ ! isNew }
						onChange={ ( e ) =>
							setValues( { ...values, type: e.target.value } )
						}
					>
						{ Object.entries( TYPES ).map( ( [ value, label ] ) => (
							<option key={ value } value={ value }>
								{ label }
							</option>
						) ) }
					</select>
				</Field>
				{ hasOptions && (
					<Field
						label={ __( 'Options', 'kwazi' ) }
						error={ errors.options }
						hint={ __( 'One per line.', 'kwazi' ) }
					>
						<textarea
							rows="5"
							value={ values.options }
							onChange={ ( e ) =>
								setValues( {
									...values,
									options: e.target.value,
								} )
							}
						/>
					</Field>
				) }
				<Field label={ __( 'Group', 'kwazi' ) } error={ errors.group }>
					<select
						value={ values.group }
						onChange={ ( e ) =>
							setValues( { ...values, group: e.target.value } )
						}
					>
						<option value="">{ __( 'No group', 'kwazi' ) }</option>
						{ groups.map( ( g ) => (
							<option key={ g.id } value={ g.id }>
								{ g.label }
							</option>
						) ) }
					</select>
				</Field>
				{ 'submission' !== entity && (
					<Check
						checked={ values.show_in_list }
						onChange={ ( on ) =>
							setValues( { ...values, show_in_list: on } )
						}
					>
						{ __( 'Show as a column in the list', 'kwazi' ) }
					</Check>
				) }
				<div className="kw-actions">
					<Button onClick={ onClose }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button type="submit" variant="primary" disabled={ busy }>
						{ __( 'Save field', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * Add or rename a group.
 *
 * @param {Object}   props         Props.
 * @param {string}   props.entity  Entity.
 * @param {Object}   props.group   Group, or {} for a new one.
 * @param {Function} props.onClose Close handler.
 * @param {Function} props.onSaved Saved handler.
 * @return {Element} Modal.
 */
function GroupModal( { entity, group, onClose, onSaved } ) {
	const [ label, setLabel ] = useState( group.label || '' );
	const [ error, setError ] = useState( null );
	const save = async ( e ) => {
		e.preventDefault();
		try {
			await ( group.id
				? api.patch( `/field-groups/${ group.id }`, { label } )
				: api.post( '/field-groups', { entity, label } ) );
			onSaved();
		} catch ( err ) {
			setError( err.details?.label || 'invalid' );
		}
	};
	return (
		<Modal
			title={
				group.id
					? __( 'Rename group', 'kwazi' )
					: __( 'Add group', 'kwazi' )
			}
			onRequestClose={ onClose }
			className="kw-modal"
			size="small"
		>
			<form className="kw-form" onSubmit={ save }>
				<Field label={ __( 'Name', 'kwazi' ) } error={ error }>
					<input
						type="text"
						value={ label }
						placeholder={ __( 'e.g. Billing', 'kwazi' ) }
						onChange={ ( e ) => setLabel( e.target.value ) }
					/>
				</Field>
				<div className="kw-actions">
					<Button onClick={ onClose }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button type="submit" variant="primary">
						{ __( 'Save', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
