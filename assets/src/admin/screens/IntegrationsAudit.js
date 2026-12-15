/**
 * Integrations → Audit log (Fase 4c): who did what, through which channel. Read-only, kept for 12
 * months, export as CSV (the export itself is recorded).
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, download, useLatest } from '../lib/api';
import { formatDate } from '../lib/format';
import { auditSummary, auditWho, channelLabel } from '../lib/integrations';
import IntegrationsNav from '../components/IntegrationsNav';
import { Button, EmptyState, ErrorNotice, Loading } from '../components/ui';

const CHANNELS = [
	[ '', () => __( 'Everything', 'kwazi' ) ],
	[ 'app', () => __( 'People', 'kwazi' ) ],
	[ 'api', () => __( 'Connected apps', 'kwazi' ) ],
	[ 'ability', () => __( 'AI assistants', 'kwazi' ) ],
	[ 'system', () => __( 'System', 'kwazi' ) ],
];

/**
 * Audit log screen.
 *
 * @return {Element} Screen.
 */
export default function IntegrationsAudit() {
	const [ channel, setChannel ] = useState( '' );
	const [ action, setAction ] = useState( '' );
	const [ items, setItems ] = useState( null );
	const [ cursor, setCursor ] = useState( null );
	const [ actions, setActions ] = useState( [] );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const start = useLatest();

	const load = async ( after = null ) => {
		const latest = start();
		setError( null );
		try {
			const page = await api.get( '/audit-log', {
				channel,
				action,
				cursor: after,
			} );
			if ( ! latest() ) {
				return;
			}
			setItems( ( before ) =>
				after ? [ ...( before || [] ), ...page.items ] : page.items
			);
			setCursor( page.next_cursor );
			// The action filter offers what was seen, so it never lists an action without entries.
			setActions( ( known ) =>
				[
					...new Set( [
						...known,
						...page.items.map( ( entry ) => entry.action ),
					] ),
				].sort()
			);
		} catch ( err ) {
			if ( latest() ) {
				setError( err );
			}
		}
	};

	useEffect( () => {
		setItems( null );
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ channel, action ] );

	const exportCsv = async () => {
		setBusy( true );
		setError( null );
		try {
			await download(
				'/exports/audit-log.csv',
				{ channel, action },
				`audit-log-${ new Date().toISOString().slice( 0, 10 ) }.csv`
			);
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="audit-log" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Audit log', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'Who did what, and how. Everything done by connected apps, AI assistants or Kwazi itself, plus important actions like exports, deleting personal data and changing settings. Kept for 12 months.',
								'kwazi'
							) }
						</p>
					</div>
					<div className="kw-header__actions">
						<Button disabled={ busy } onClick={ exportCsv }>
							{ __( 'Export CSV', 'kwazi' ) }
						</Button>
					</div>
				</header>
				<div className="kw-filters">
					<div
						className="kw-toggles"
						role="group"
						aria-label={ __( 'How', 'kwazi' ) }
					>
						{ CHANNELS.map( ( [ key, label ] ) => (
							<button
								key={ key || 'all' }
								type="button"
								className="kw-toggle"
								aria-pressed={ channel === key }
								onClick={ () => setChannel( key ) }
							>
								{ label() }
							</button>
						) ) }
					</div>
					<label
						className="kw-inline-field"
						htmlFor="kw-audit-action"
					>
						{ __( 'Action', 'kwazi' ) }
						<select
							id="kw-audit-action"
							value={ action }
							onChange={ ( e ) => setAction( e.target.value ) }
						>
							<option value="">{ __( 'All', 'kwazi' ) }</option>
							{ actions.map( ( name ) => (
								<option key={ name } value={ name }>
									{ name }
								</option>
							) ) }
						</select>
					</label>
				</div>
				<ErrorNotice error={ error } />
				{ null === items && ! error && <Loading /> }
				{ items && 0 === items.length && (
					<EmptyState title={ __( 'Nothing recorded yet', 'kwazi' ) }>
						{ __(
							'Entries appear as soon as a connected app, an AI assistant or Kwazi itself changes something, or someone exports data, deletes personal data or changes a setting.',
							'kwazi'
						) }
					</EmptyState>
				) }
				{ items && items.length > 0 && (
					<>
						<div className="kw-table-wrap">
							<table className="kw-table kw-audit">
								<thead>
									<tr>
										<th>{ __( 'When', 'kwazi' ) }</th>
										<th>{ __( 'Who', 'kwazi' ) }</th>
										<th>{ __( 'How', 'kwazi' ) }</th>
										<th>{ __( 'Action', 'kwazi' ) }</th>
										<th>{ __( 'Details', 'kwazi' ) }</th>
									</tr>
								</thead>
								<tbody>
									{ items.map( ( entry ) => (
										<tr key={ entry.id }>
											<td className="kw-muted kw-nowrap">
												{ formatDate(
													entry.created_at,
													{
														time: true,
													}
												) }
											</td>
											<td>
												<b>{ auditWho( entry ) }</b>
											</td>
											<td>
												<span className="kw-tag">
													{ channelLabel(
														entry.channel
													) }
												</span>
											</td>
											<td>
												<code>{ entry.action }</code>
											</td>
											<td className="kw-muted">
												{ auditSummary( entry ) }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
						{ cursor && (
							<Button onClick={ () => load( cursor ) }>
								{ __( 'Load more', 'kwazi' ) }
							</Button>
						) }
					</>
				) }
			</div>
		</div>
	);
}
