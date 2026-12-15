/**
 * Contacts list (mockup 3): search, filters, bulk actions, cursor paging.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource, useTotal } from '../lib/api';
import {
	contactName,
	lastActivityLabel,
	MARKETING_LABELS,
	STATUS_LABELS,
	formatNumber,
} from '../lib/format';
import { href, routeQuery } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import config, { appOn } from '../lib/config';
import { appointmentFilter } from '../lib/filters';
import { sourceLabel, touchLabel } from '../lib/attribution';
import { fieldText } from '../components/FieldInput';
import ExportDialog from '../components/ExportDialog';
import {
	Avatar,
	Button,
	ButtonLink,
	ConfirmDialog,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
	Pager,
	SearchBox,
	StatusPill,
	Tag,
	useDebounced,
} from '../components/ui';

const PER_PAGE = 25;

/**
 * Contacts list screen.
 *
 * @return {Element} Screen.
 */
/**
 * Start of "added in the last x days" as ISO 8601 UTC, or '' for any time.
 *
 * @param {string} days '7', '30' or ''.
 * @return {string} created_since.
 */
function addedSince( days ) {
	return [ '7', '30' ].includes( days )
		? new Date( Date.now() - Number( days ) * 86400000 )
				.toISOString()
				.replace( /\.\d{3}Z$/, 'Z' )
		: '';
}

export default function ContactsList() {
	const { team } = useApp();
	// A link such as #/contacts?added=7&search=nina sets the first filters (the overview uses it).
	const [ start ] = useState( () => routeQuery() );
	const [ search, setSearch ] = useState( start.get( 'search' ) || '' );
	const [ added, setAdded ] = useState( start.get( 'added' ) || '' );
	const [ filters, setFilters ] = useState( {
		status: '',
		marketing: '',
		// From the tags in Settings → Fields.
		tag: start.get( 'tag' ) || '',
		owner: '',
		source: '',
		// From "Where new contacts come from" on the overview.
		origin: start.get( 'origin' ) || '',
		origin_source: start.get( 'origin_source' ) || '',
		origin_medium: start.get( 'origin_medium' ) || '',
		created_since: addedSince( start.get( 'added' ) || '' ),
		...appointmentFilter( '' ),
	} );
	const [ visit, setVisit ] = useState( '' );
	const [ cursors, setCursors ] = useState( [ null ] );
	const [ selected, setSelected ] = useState( [] );
	const [ bulk, setBulk ] = useState( null );
	const [ exporting, setExporting ] = useState( false );
	const [ message, setMessage ] = useFlash();
	const term = useDebounced( search, 300 );

	const page = cursors.length - 1;
	const list = useResource( '/contacts', {
		search: term,
		...filters,
		per_page: PER_PAGE,
		cursor: cursors[ page ],
	} );
	const organizations = useResource( '/organizations', { per_page: 1 } );
	const tags = useResource( '/tags' );
	const sources = useResource( '/contacts/sources' );
	const fields = useResource( '/fields', { entity: 'contact' } );
	const columns = ( fields.data || [] ).filter(
		( field ) => field.show_in_list
	);
	const items = list.data?.items || [];
	// "First source" only shows once a contact on this page has one.
	const origins = items.some( ( contact ) => contact.attribution?.first );
	const time = {
		locale: document.documentElement.lang || undefined,
		timeZone: config.timeZone,
	};

	const setFilter = ( key, value ) => {
		setFilters( { ...filters, [ key ]: value } );
		setCursors( [ null ] );
		setSelected( [] );
	};
	const toggle = ( id ) =>
		setSelected(
			selected.includes( id )
				? selected.filter( ( s ) => s !== id )
				: [ ...selected, id ]
		);

	// ponytail: one request per contact (max one page); a bulk endpoint when lists grow.
	const runBulk = async ( action, done ) => {
		const results = await Promise.allSettled( selected.map( action ) );
		const failed = results.filter(
			( r ) => 'rejected' === r.status
		).length;
		setMessage(
			failed
				? sprintf(
						/* translators: %d: number of contacts */
						_n(
							'%d contact could not be changed.',
							'%d contacts could not be changed.',
							failed,
							'kwazi'
						),
						failed
					)
				: done
		);
		setSelected( [] );
		setBulk( null );
		list.reload();
	};

	const total = useTotal( list.data );
	const subtitle = [
		sprintf(
			/* translators: %s: number */ _n(
				'%s person',
				'%s people',
				total,
				'kwazi'
			),
			formatNumber( total )
		),
		organizations.data &&
			sprintf(
				/* translators: %s: number */
				_n(
					'%s organization',
					'%s organizations',
					organizations.data.total,
					'kwazi'
				),
				formatNumber( organizations.data.total )
			),
	]
		.filter( Boolean )
		.join( ' · ' );

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ config.terms.contacts }</h1>
					{ list.data && <p className="kw-muted">{ subtitle }</p> }
				</div>
				<div className="kw-header__actions">
					{ config.can.import && (
						<ButtonLink href={ href( 'contacts/import' ) }>
							{ __( 'Import CSV', 'kwazi' ) }
						</ButtonLink>
					) }
					{ config.can.export && (
						<Button onClick={ () => setExporting( true ) }>
							{ __( 'Export', 'kwazi' ) }
						</Button>
					) }
					{ config.can.edit && (
						<ButtonLink
							variant="primary"
							href={ href( 'contacts/new' ) }
						>
							{ __( '+ New contact', 'kwazi' ) }
						</ButtonLink>
					) }
				</div>
			</header>

			{ exporting && (
				<ExportDialog
					title={ __( 'Export contacts', 'kwazi' ) }
					text={
						'selection' === exporting
							? sprintf(
									/* translators: %s: number of contacts */
									_n(
										'%s selected contact.',
										'%s selected contacts.',
										selected.length,
										'kwazi'
									),
									selected.length
								)
							: sprintf(
									/* translators: %s: number of contacts */
									_n(
										'%s contact matches the current search and filters.',
										'%s contacts match the current search and filters.',
										total,
										'kwazi'
									),
									formatNumber( total )
								)
					}
					count={
						'selection' === exporting ? selected.length : total
					}
					path="/exports/contacts.csv"
					name="contacts"
					query={
						'selection' === exporting
							? { ids: selected }
							: { search: term, ...filters }
					}
					onClose={ () => setExporting( false ) }
				/>
			) }

			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }

			<div className="kw-filters">
				<SearchBox
					value={ search }
					placeholder={ __( 'Search name, email, phone…', 'kwazi' ) }
					aria-label={ __( 'Search contacts', 'kwazi' ) }
					onChange={ ( e ) => {
						setSearch( e.target.value );
						setCursors( [ null ] );
					} }
				/>
				<select
					className={ `kw-chip${ filters.status ? ' is-set' : '' }` }
					aria-label={ __( 'Status', 'kwazi' ) }
					value={ filters.status }
					onChange={ ( e ) => setFilter( 'status', e.target.value ) }
				>
					<option value="">{ __( 'Any status', 'kwazi' ) }</option>
					{ Object.entries( STATUS_LABELS ).map(
						( [ value, label ] ) => (
							<option key={ value } value={ value }>
								{ label }
							</option>
						)
					) }
				</select>
				<select
					className={ `kw-chip${ filters.marketing ? ' is-set' : '' }` }
					aria-label={ __( 'Marketing emails', 'kwazi' ) }
					value={ filters.marketing }
					onChange={ ( e ) =>
						setFilter( 'marketing', e.target.value )
					}
				>
					<option value="">
						{ __( 'Marketing: any', 'kwazi' ) }
					</option>
					{ Object.entries( MARKETING_LABELS ).map(
						( [ value, label ] ) => (
							<option key={ value } value={ value }>
								{ label }
							</option>
						)
					) }
				</select>
				<select
					className={ `kw-chip${ filters.tag ? ' is-set' : '' }` }
					aria-label={ __( 'Tag', 'kwazi' ) }
					value={ filters.tag }
					onChange={ ( e ) => setFilter( 'tag', e.target.value ) }
				>
					<option value="">{ __( 'Any tag', 'kwazi' ) }</option>
					{ ( tags.data || [] ).map( ( tag ) => (
						<option key={ tag.slug } value={ tag.slug }>
							{ tag.name }
						</option>
					) ) }
				</select>
				<select
					className={ `kw-chip${ added ? ' is-set' : '' }` }
					aria-label={ __( 'Added', 'kwazi' ) }
					value={ added }
					onChange={ ( e ) => {
						setAdded( e.target.value );
						setFilter(
							'created_since',
							addedSince( e.target.value )
						);
					} }
				>
					<option value="">
						{ __( 'Added any time', 'kwazi' ) }
					</option>
					<option value="7">
						{ __( 'Added in the last 7 days', 'kwazi' ) }
					</option>
					<option value="30">
						{ __( 'Added in the last 30 days', 'kwazi' ) }
					</option>
				</select>
				{ ( sources.data || [] ).length > 0 && (
					<select
						className={ `kw-chip${ filters.source ? ' is-set' : '' }` }
						aria-label={ __( 'Source', 'kwazi' ) }
						value={ filters.source }
						onChange={ ( e ) =>
							setFilter( 'source', e.target.value )
						}
					>
						<option value="">
							{ __( 'Any source', 'kwazi' ) }
						</option>
						{ sources.data.map( ( source ) => (
							<option key={ source } value={ source }>
								{ source }
							</option>
						) ) }
					</select>
				) }
				{ appOn( 'booking' ) && (
					<select
						className={ `kw-chip${ visit ? ' is-set' : '' }` }
						aria-label={ __( 'Appointments', 'kwazi' ) }
						value={ visit }
						onChange={ ( e ) => {
							setVisit( e.target.value );
							setFilters( {
								...filters,
								...appointmentFilter( e.target.value ),
							} );
							setCursors( [ null ] );
							setSelected( [] );
						} }
					>
						<option value="">
							{ __( 'Any appointments', 'kwazi' ) }
						</option>
						<option value="recent30">
							{ __( 'Appointment in the last 30 days', 'kwazi' ) }
						</option>
						<option value="upcoming">
							{ __( 'Appointment coming up', 'kwazi' ) }
						</option>
						<option value="none90">
							{ __( 'No appointment in 3 months', 'kwazi' ) }
						</option>
						<option value="none180">
							{ __( 'No appointment in 6 months', 'kwazi' ) }
						</option>
						<option value="none365">
							{ __( 'No appointment in 12 months', 'kwazi' ) }
						</option>
					</select>
				) }
				{ filters.origin_source && (
					<button
						type="button"
						className="kw-chip is-set"
						onClick={ () =>
							setFilters( {
								...filters,
								origin: '',
								origin_source: '',
								origin_medium: '',
							} )
						}
						aria-label={ __( 'Remove the origin filter', 'kwazi' ) }
					>
						{ sprintf(
							/* translators: 1: First source or Last source, 2: source such as Google Ads */
							__( '%1$s: %2$s', 'kwazi' ),
							'last' === filters.origin
								? __( 'Last source', 'kwazi' )
								: __( 'First source', 'kwazi' ),
							sourceLabel(
								filters.origin_source,
								filters.origin_medium
							)
						) }{ ' ' }
						×
					</button>
				) }
				<select
					className={ `kw-chip${ filters.owner ? ' is-set' : '' }` }
					aria-label={ __( 'Owner', 'kwazi' ) }
					value={ filters.owner }
					onChange={ ( e ) => setFilter( 'owner', e.target.value ) }
				>
					<option value="">{ __( 'Any owner', 'kwazi' ) }</option>
					{ team.map( ( member ) => (
						<option key={ member.id } value={ member.id }>
							{ member.name }
						</option>
					) ) }
				</select>
			</div>

			{ selected.length > 0 && (
				<div
					className="kw-bulk"
					role="region"
					aria-label={ __(
						'Actions for the selected contacts',
						'kwazi'
					) }
				>
					<b>
						{ sprintf(
							/* translators: %d: number */ _n(
								'%d selected',
								'%d selected',
								selected.length,
								'kwazi'
							),
							selected.length
						) }
					</b>
					{ config.can.edit && (
						<Button
							variant="link"
							onClick={ () => setBulk( 'tag' ) }
						>
							{ __( 'Add tag', 'kwazi' ) }
						</Button>
					) }
					{ config.can.manage && (
						<Button
							variant="link"
							onClick={ () => setBulk( 'owner' ) }
						>
							{ __( 'Change owner', 'kwazi' ) }
						</Button>
					) }
					{ config.can.export && (
						<Button
							variant="link"
							onClick={ () => setExporting( 'selection' ) }
						>
							{ __( 'Export', 'kwazi' ) }
						</Button>
					) }
					{ config.can.delete && (
						<Button
							variant="link"
							className="is-danger"
							onClick={ () => setBulk( 'delete' ) }
						>
							{ __( 'Delete', 'kwazi' ) }
						</Button>
					) }
					{ 'tag' === bulk && (
						<BulkTag
							tags={ tags.data || [] }
							onApply={ ( name ) =>
								runBulk(
									( id ) =>
										api.patch( `/contacts/${ id }`, {
											tags: [ name ],
										} ),
									__( 'Tag added.', 'kwazi' )
								)
							}
						/>
					) }
					{ 'owner' === bulk && (
						<select
							aria-label={ __( 'New owner', 'kwazi' ) }
							defaultValue=""
							onChange={ ( e ) =>
								e.target.value &&
								runBulk(
									( id ) =>
										api.patch( `/contacts/${ id }`, {
											owner_user_id: Number(
												e.target.value
											),
											mode: 'overwrite',
										} ),
									__( 'Owner changed.', 'kwazi' )
								)
							}
						>
							<option value="">
								{ __( '— Choose —', 'kwazi' ) }
							</option>
							{ team.map( ( member ) => (
								<option key={ member.id } value={ member.id }>
									{ member.name }
								</option>
							) ) }
						</select>
					) }
				</div>
			) }

			{ 'delete' === bulk && (
				<ConfirmDialog
					title={ __( 'Move to the trash?', 'kwazi' ) }
					message={ sprintf(
						/* translators: %d: number of contacts */
						_n(
							'%d contact will be moved to the trash. You can restore it for 30 days.',
							'%d contacts will be moved to the trash. You can restore them for 30 days.',
							selected.length,
							'kwazi'
						),
						selected.length
					) }
					confirm={ __( 'Move to trash', 'kwazi' ) }
					onCancel={ () => setBulk( null ) }
					onConfirm={ () =>
						runBulk(
							( id ) => api.del( `/contacts/${ id }` ),
							__( 'Moved to the trash.', 'kwazi' )
						)
					}
				/>
			) }

			<ErrorNotice error={ list.error } />
			{ list.loading && ! list.data && <Loading /> }

			{ list.data && ! items.length && (
				<EmptyState
					title={
						term ||
						filters.status ||
						filters.marketing ||
						filters.tag ||
						filters.origin_source ||
						filters.owner
							? __( 'No contacts match these filters.', 'kwazi' )
							: __( 'No contacts yet.', 'kwazi' )
					}
				>
					{ config.can.edit && ! term && (
						<ButtonLink
							variant="primary"
							href={ href( 'contacts/new' ) }
						>
							{ __( 'Add your first contact', 'kwazi' ) }
						</ButtonLink>
					) }
				</EmptyState>
			) }

			{ items.length > 0 && (
				<>
					<div className="kw-table-wrap">
						<table
							className={ `kw-table${ list.loading ? ' is-loading' : '' }` }
						>
							<thead>
								<tr>
									<th className="kw-table__check">
										<input
											type="checkbox"
											aria-label={ __(
												'Select all',
												'kwazi'
											) }
											checked={
												selected.length === items.length
											}
											onChange={ ( e ) =>
												setSelected(
													e.target.checked
														? items.map(
																( c ) => c.id
															)
														: []
												)
											}
										/>
									</th>
									<th>{ __( 'Name', 'kwazi' ) }</th>
									<th>{ __( 'Email', 'kwazi' ) }</th>
									<th>{ __( 'Phone', 'kwazi' ) }</th>
									<th>{ __( 'Organization', 'kwazi' ) }</th>
									<th>{ __( 'Tags', 'kwazi' ) }</th>
									<th>{ __( 'Status', 'kwazi' ) }</th>
									{ columns.map( ( field ) => (
										<th key={ field.key }>
											{ field.label }
										</th>
									) ) }
									{ origins && (
										<th>
											{ __( 'First source', 'kwazi' ) }
										</th>
									) }
									<th>{ __( 'Last activity', 'kwazi' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ items.map( ( contact ) => {
									const name = contactName( contact );
									return (
										<tr
											key={ contact.id }
											className={
												selected.includes( contact.id )
													? 'is-selected'
													: ''
											}
										>
											<td className="kw-table__check">
												<input
													type="checkbox"
													aria-label={ sprintf(
														/* translators: %s: contact name */
														__(
															'Select %s',
															'kwazi'
														),
														name
													) }
													checked={ selected.includes(
														contact.id
													) }
													onChange={ () =>
														toggle( contact.id )
													}
												/>
											</td>
											<td>
												<a
													className="kw-name"
													href={ href(
														`contacts/${ contact.id }`
													) }
												>
													<Avatar name={ name } />
													{ name }
												</a>
											</td>
											<td className="kw-muted">
												{ contact.email || '—' }
											</td>
											<td className="kw-muted kw-nowrap">
												{ contact.phone || '—' }
											</td>
											<td>
												{ contact.organization ? (
													<a
														href={ href(
															`organizations/${ contact.organization.id }`
														) }
													>
														{
															contact.organization
																.name
														}
													</a>
												) : (
													'—'
												) }
											</td>
											<td>
												{ contact.tags[ 0 ] && (
													<Tag>
														{ contact.tags[ 0 ] }
													</Tag>
												) }
												{ contact.tags.length > 1 && (
													<span className="kw-muted">
														{ ' ' }
														+
														{ contact.tags.length -
															1 }
													</span>
												) }
											</td>
											<td>
												<StatusPill
													status={ contact.status }
												/>
											</td>
											{ columns.map( ( field ) => (
												<td key={ field.key }>
													{ fieldText(
														field,
														contact.fields[
															field.key
														]
													) }
												</td>
											) ) }
											{ origins && (
												<td>
													{ contact.attribution?.first
														? touchLabel(
																contact
																	.attribution
																	.first
															)
														: '' }
												</td>
											) }
											<td className="kw-muted kw-nowrap">
												{ lastActivityLabel(
													contact.last_activity,
													time
												) }
											</td>
										</tr>
									);
								} ) }
							</tbody>
						</table>
					</div>
					<Pager
						from={ page * PER_PAGE + 1 }
						count={ items.length }
						total={ total }
						onPrevious={
							page > 0
								? () => setCursors( cursors.slice( 0, -1 ) )
								: null
						}
						onNext={
							list.data.next_cursor
								? () =>
										setCursors( [
											...cursors,
											list.data.next_cursor,
										] )
								: null
						}
					/>
				</>
			) }
		</div>
	);
}

/**
 * Inline "add tag" control for bulk actions.
 *
 * @param {Object}   props         Props.
 * @param {Array}    props.tags    Existing tags.
 * @param {Function} props.onApply Called with the tag name.
 * @return {Element} Control.
 */
function BulkTag( { tags, onApply } ) {
	const [ name, setName ] = useState( '' );
	return (
		<form
			className="kw-inline-form"
			onSubmit={ ( e ) => {
				e.preventDefault();
				if ( name.trim() ) {
					onApply( name.trim() );
				}
			} }
		>
			<input
				list="kw-bulk-tags"
				value={ name }
				aria-label={ __( 'Tag', 'kwazi' ) }
				placeholder={ __( 'Tag name', 'kwazi' ) }
				onChange={ ( e ) => setName( e.target.value ) }
			/>
			<datalist id="kw-bulk-tags">
				{ tags.map( ( tag ) => (
					<option key={ tag.slug } value={ tag.name } />
				) ) }
			</datalist>
			<Button type="submit" variant="primary">
				{ __( 'Add', 'kwazi' ) }
			</Button>
		</form>
	);
}
