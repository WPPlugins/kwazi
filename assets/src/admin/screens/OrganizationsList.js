/**
 * Organizations list (mockup 9).
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useResource, useTotal } from '../lib/api';
import { lastActivityLabel, formatNumber } from '../lib/format';
import { href } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import config from '../lib/config';
import { fieldText } from '../components/FieldInput';
import ExportDialog from '../components/ExportDialog';
import {
	Avatar,
	Button,
	ButtonLink,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
	Pager,
	SearchBox,
	useDebounced,
} from '../components/ui';

const PER_PAGE = 25;

/**
 * Organizations list screen.
 *
 * @return {Element} Screen.
 */
export default function OrganizationsList() {
	const { team, teamNames } = useApp();
	const [ message, setMessage ] = useFlash();
	const [ search, setSearch ] = useState( '' );
	const [ owner, setOwner ] = useState( '' );
	const [ exporting, setExporting ] = useState( false );
	const [ cursors, setCursors ] = useState( [ null ] );
	const term = useDebounced( search, 300 );
	const page = cursors.length - 1;
	const list = useResource( '/organizations', {
		search: term,
		owner,
		per_page: PER_PAGE,
		cursor: cursors[ page ],
	} );
	const fields = useResource( '/fields', { entity: 'organization' } );
	const duplicates = useResource( '/organizations/possible-duplicates' );
	const duplicateCount = duplicates.data?.length || 0;
	const columns = ( fields.data || [] ).filter(
		( field ) => field.show_in_list
	);
	const items = list.data?.items || [];
	const time = {
		locale: document.documentElement.lang || undefined,
		timeZone: config.timeZone,
	};
	const total = useTotal( list.data );

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Organizations', 'kwazi' ) }</h1>
					{ list.data && (
						<p className="kw-muted">
							{ sprintf(
								/* translators: %s: number */ _n(
									'%s organization',
									'%s organizations',
									total,
									'kwazi'
								),
								formatNumber( total )
							) }
						</p>
					) }
				</div>
				<div className="kw-header__actions">
					{ config.can.export && (
						<Button onClick={ () => setExporting( true ) }>
							{ __( 'Export', 'kwazi' ) }
						</Button>
					) }
					{ config.can.edit && (
						<ButtonLink
							variant="primary"
							href={ href( 'organizations/new' ) }
						>
							{ __( '+ New organization', 'kwazi' ) }
						</ButtonLink>
					) }
				</div>
			</header>

			{ exporting && (
				<ExportDialog
					title={ __( 'Export organizations', 'kwazi' ) }
					text={ sprintf(
						/* translators: %s: number of organizations */
						_n(
							'%s organization matches the current search and filters.',
							'%s organizations match the current search and filters.',
							total,
							'kwazi'
						),
						formatNumber( total )
					) }
					count={ total }
					path="/exports/organizations.csv"
					name="organizations"
					query={ { search: term, owner } }
					onClose={ () => setExporting( false ) }
				/>
			) }

			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			{ duplicateCount > 0 && (
				<Notice status="info">
					{ sprintf(
						/* translators: %s: number of pairs, at most 100 */
						_n(
							'%s pair of organizations may be the same.',
							'%s pairs of organizations may be the same.',
							duplicateCount,
							'kwazi'
						),
						duplicateCount
					) }{ ' ' }
					<a href={ href( 'organizations/duplicates' ) }>
						{ __( 'Check them', 'kwazi' ) }
					</a>
				</Notice>
			) }

			<div className="kw-filters">
				<SearchBox
					value={ search }
					placeholder={ __(
						'Search name, VAT number, city…',
						'kwazi'
					) }
					aria-label={ __( 'Search organizations', 'kwazi' ) }
					onChange={ ( e ) => {
						setSearch( e.target.value );
						setCursors( [ null ] );
					} }
				/>
				<select
					className={ `kw-chip${ owner ? ' is-set' : '' }` }
					aria-label={ __( 'Owner', 'kwazi' ) }
					value={ owner }
					onChange={ ( e ) => {
						setOwner( e.target.value );
						setCursors( [ null ] );
					} }
				>
					<option value="">{ __( 'Any owner', 'kwazi' ) }</option>
					{ team.map( ( member ) => (
						<option key={ member.id } value={ member.id }>
							{ member.name }
						</option>
					) ) }
				</select>
			</div>

			<ErrorNotice error={ list.error } />
			{ list.loading && ! list.data && <Loading /> }
			{ list.data && ! items.length && (
				<EmptyState
					title={
						term
							? __(
									'No organizations match your search.',
									'kwazi'
								)
							: __( 'No organizations yet.', 'kwazi' )
					}
				/>
			) }

			{ items.length > 0 && (
				<>
					<div className="kw-table-wrap">
						<table
							className={ `kw-table${ list.loading ? ' is-loading' : '' }` }
						>
							<thead>
								<tr>
									<th>{ __( 'Name', 'kwazi' ) }</th>
									<th>{ __( 'VAT number', 'kwazi' ) }</th>
									<th>{ __( 'City', 'kwazi' ) }</th>
									<th>{ __( 'Contacts', 'kwazi' ) }</th>
									<th>{ __( 'Owner', 'kwazi' ) }</th>
									{ columns.map( ( field ) => (
										<th key={ field.key }>
											{ field.label }
										</th>
									) ) }
									<th>{ __( 'Last activity', 'kwazi' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ items.map( ( org ) => (
									<tr key={ org.id }>
										<td>
											<a
												className="kw-name"
												href={ href(
													`organizations/${ org.id }`
												) }
											>
												<Avatar
													name={ org.name }
													square
												/>
												{ org.name }
											</a>
										</td>
										<td className="kw-muted kw-nowrap">
											{ org.vat_number || '—' }
										</td>
										<td>{ org.city || '—' }</td>
										<td>{ org.contacts_count ?? '—' }</td>
										<td>
											{ teamNames[ org.owner_user_id ] ||
												'—' }
										</td>
										{ columns.map( ( field ) => (
											<td key={ field.key }>
												{ fieldText(
													field,
													org.fields[ field.key ]
												) }
											</td>
										) ) }
										<td className="kw-muted kw-nowrap">
											{ lastActivityLabel(
												org.last_activity,
												time
											) }
										</td>
									</tr>
								) ) }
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
