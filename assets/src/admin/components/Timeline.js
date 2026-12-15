/**
 * Timeline of a contact or organization, newest first, with "Show older".
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useLatest } from '../lib/api';
import {
	activityBody,
	activitySource,
	activityTitle,
	formatDate,
	groupByRelativeDay,
	revertPatch,
} from '../lib/format';
import { href } from '../lib/router';
import { submissionPath } from '../lib/forms';
import { useApp } from '../lib/context';
import config from '../lib/config';
import { Button, ConfirmDialog, ErrorNotice, Loading } from './ui';

const DOTS = {
	note: 'note',
	linked: 'link',
	unlinked: 'link',
	updated: 'change',
	created: 'system',
	deleted: 'system',
	restored: 'system',
	merged: 'change',
	form_submitted: 'change',
	marketing_requested: 'change',
	marketing_subscribed: 'change',
	marketing_unsubscribed: 'change',
};

/**
 * Hook that loads a timeline and can prepend new entries.
 *
 * @param {string} path API path, e.g. /contacts/{id}/activities.
 * @return {Object} Timeline state.
 */
export function useTimeline( path ) {
	const [ state, setState ] = useState( {
		items: [],
		cursor: null,
		loading: true,
		error: null,
	} );

	const start = useLatest();

	const load = async ( cursor = null ) => {
		const latest = start();
		setState( ( s ) => ( { ...s, loading: true } ) );
		try {
			const page = await api.get( path, { per_page: 20, cursor } );
			if ( ! latest() ) {
				return;
			}
			setState( ( s ) => ( {
				items: cursor ? [ ...s.items, ...page.items ] : page.items,
				cursor: page.next_cursor,
				loading: false,
				error: null,
			} ) );
		} catch ( error ) {
			if ( latest() ) {
				setState( ( s ) => ( { ...s, loading: false, error } ) );
			}
		}
	};

	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect( () => void load(), [ path ] );

	return {
		...state,
		more: () => load( state.cursor ),
		reload: () => load(),
		prepend: ( item ) =>
			setState( ( s ) => ( { ...s, items: [ item, ...s.items ] } ) ),
	};
}

/**
 * Timeline list.
 *
 * @param {Object}   props             Props.
 * @param {Object}   props.timeline    State from useTimeline().
 * @param {Object}   props.labels      Custom field labels by key.
 * @param {boolean}  props.showContact Name the person (organization timelines).
 * @param {Object}   props.contact     The contact (contact timelines), for "Undo".
 * @param {Function} props.onChanged   Called after an undo.
 * @return {Element} Timeline.
 */
export default function Timeline( {
	timeline,
	labels = {},
	showContact = false,
	contact = null,
	onChanged = () => {},
} ) {
	const { teamNames } = useApp();
	const [ undoing, setUndoing ] = useState( null );
	const [ error, setError ] = useState( null );
	// Day groups the user opened or closed; untouched, only the most recent one is open.
	const [ folded, setFolded ] = useState( {} );
	// A form or online booking may overwrite details; the team can put the old ones back.
	const undoable = ( item ) =>
		contact &&
		config.can.edit &&
		'updated' === item.type &&
		[ 'form', 'booking' ].includes( item.channel ) &&
		revertPatch( item.data?.changes, contact );
	const time = {
		locale: document.documentElement.lang || undefined,
		timeZone: config.timeZone,
	};

	if ( timeline.error ) {
		return <ErrorNotice error={ timeline.error } />;
	}
	if ( ! timeline.items.length && timeline.loading ) {
		return <Loading />;
	}
	if ( ! timeline.items.length ) {
		return (
			<p className="kw-muted">{ __( 'Nothing here yet.', 'kwazi' ) }</p>
		);
	}

	return (
		<>
			<ol className="kw-timeline">
				{ groupByRelativeDay(
					timeline.items,
					( item ) => item.created_at,
					time
				).flatMap( ( group, position ) => {
					const open = folded[ group.label ] ?? 0 === position;
					return [
						<li
							key={ `day-${ group.label }-${ group.items[ 0 ].created_at }` }
							className="kw-timeline__day"
						>
							<h3>
								<button
									type="button"
									aria-expanded={ open }
									onClick={ () =>
										setFolded( {
											...folded,
											[ group.label ]: ! open,
										} )
									}
								>
									{ group.label }
									<span className="kw-timeline__count">
										{ group.items.length }
									</span>
								</button>
							</h3>
						</li>,
						...( open ? group.items : [] ).map( ( item, index ) => {
							const source = activitySource( item, teamNames );
							return (
								<li
									key={ `${ item.created_at }-${ index }` }
									className="kw-timeline__item"
								>
									<span
										className={ `kw-dot kw-dot--${ DOTS[ item.type ] || 'system' }` }
										aria-hidden="true"
									/>
									<div className="kw-timeline__content">
										<div className="kw-timeline__head">
											<b>
												{ activityTitle(
													item,
													teamNames,
													time
												) }
											</b>
											<span className="kw-muted">
												{ [
													formatDate(
														item.created_at,
														{
															...time,
															time: true,
														}
													),
													source,
												]
													.filter( Boolean )
													.join( ' · ' ) }
												{ showContact &&
													item.contact && (
														<>
															{ ' · ' }
															<a
																href={ href(
																	`contacts/${ item.contact.id }`
																) }
															>
																{
																	item.contact
																		.name
																}
															</a>
														</>
													) }
											</span>
										</div>
										{ 'form_submitted' === item.type &&
											item.data?.form_id && (
												<p className="kw-timeline__body">
													<a
														href={ href(
															submissionPath(
																item.data
																	.form_id,
																item.data
																	.submission
															)
														) }
													>
														{ item.data.submission
															? __(
																	'View this submission',
																	'kwazi'
																)
															: __(
																	'View the submissions of this form',
																	'kwazi'
																) }
													</a>
												</p>
											) }
										{ activityBody( item, labels ).map(
											( line, i ) => (
												<p
													key={ i }
													className="kw-timeline__body"
												>
													{ line }
												</p>
											)
										) }
										{ undoable( item ) && (
											<Button
												variant="link"
												onClick={ () =>
													setUndoing( item )
												}
											>
												{ __( 'Undo', 'kwazi' ) }
											</Button>
										) }
									</div>
								</li>
							);
						} ),
					];
				} ) }
			</ol>
			<ErrorNotice error={ error } />
			{ undoing && (
				<ConfirmDialog
					title={ __( 'Put the old details back?', 'kwazi' ) }
					message={ activityBody( undoing, labels )
						.map( ( line ) => line.replace( / → .*$/, '' ).trim() )
						.join( ', ' ) }
					confirm={ __( 'Undo', 'kwazi' ) }
					onCancel={ () => setUndoing( null ) }
					onConfirm={ async () => {
						try {
							await api.patch(
								`/contacts/${ contact.id }?mode=overwrite`,
								revertPatch( undoing.data.changes, contact )
							);
							setUndoing( null );
							onChanged();
						} catch ( err ) {
							setUndoing( null );
							setError( err );
						}
					} }
				/>
			) }
			{ timeline.cursor && (
				<Button onClick={ timeline.more } disabled={ timeline.loading }>
					{ __( 'Show older', 'kwazi' ) }
				</Button>
			) }
		</>
	);
}
