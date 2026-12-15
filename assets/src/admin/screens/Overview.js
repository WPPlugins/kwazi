/**
 * Overview (mockup 1): what is on today, requests waiting for confirmation, what is new, and the
 * latest timeline entries. One call (GET /overview); every part follows the user's visibility.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useResource } from '../lib/api';
import config from '../lib/config';
import { href, navigate } from '../lib/router';
import { useApp } from '../lib/context';
import { RequestItem, useConfirmRequest } from './Requests';
import { formatTime, zoned } from '../lib/calendar';
import {
	activitySource,
	activityTitle,
	formatDate,
	relativeTime,
	formatNumber,
} from '../lib/format';
import { openInCalendar } from './Calendar';
import { APPOINTMENT_STATUS } from '../lib/booking';
import { sourceLabel } from '../lib/attribution';
import {
	ButtonLink,
	ErrorNotice,
	Loading,
	Notice,
	SearchBox,
} from '../components/ui';

/**
 * Greeting for the hour of the day.
 *
 * @param {number} hour Hour, 0-23.
 * @return {string} Greeting.
 */
function greeting( hour ) {
	if ( hour < 12 ) {
		return __( 'Good morning', 'kwazi' );
	}
	return hour < 18
		? __( 'Good afternoon', 'kwazi' )
		: __( 'Good evening', 'kwazi' );
}

/**
 * Overview screen.
 *
 * @return {Element} Screen.
 */
export default function Overview() {
	const { teamNames } = useApp();
	const overview = useResource( '/overview' );
	const [ search, setSearch ] = useState( '' );
	const { busy, error, message, setMessage, confirm, needsLink } =
		useConfirmRequest( overview.reload );
	const tz = config.timeZone;
	const locale = document.documentElement.lang || undefined;
	const data = overview.data;
	const now = new Date();
	const hour = Number(
		new Intl.DateTimeFormat( 'en-GB', {
			timeZone: tz,
			hour: 'numeric',
			hourCycle: 'h23',
		} ).format( now )
	);
	const firstName = ( config.user.name || '' ).split( ' ' )[ 0 ];
	const today = zoned( now.toISOString(), tz ).day;
	const when = ( iso ) =>
		zoned( iso, tz ).day === today
			? formatTime( iso, locale, tz )
			: relativeTime( iso, { locale, timeZone: tz } );

	const summary = data?.today
		? [
				sprintf(
					/* translators: %s: number of appointments */
					_n(
						'%s appointment today',
						'%s appointments today',
						data.today.total,
						'kwazi'
					),
					formatNumber( data.today.total )
				),
				data.requests.total > 0 &&
					sprintf(
						/* translators: %s: number of requests */
						_n(
							'%s request to approve',
							'%s requests to approve',
							data.requests.total,
							'kwazi'
						),
						formatNumber( data.requests.total )
					),
			]
				.filter( Boolean )
				.join( ', ' ) + '.'
		: '';

	return (
		<div className="kw-screen kw-overview">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>
						{ firstName
							? sprintf(
									/* translators: 1: greeting, 2: first name */
									__( '%1$s, %2$s', 'kwazi' ),
									greeting( hour ),
									firstName
								)
							: greeting( hour ) }
					</h1>
					<p>
						{ [
							formatDate( now.toISOString(), { weekday: true } ),
							summary,
						]
							.filter( Boolean )
							.join( ' · ' ) }
					</p>
				</div>
				<div className="kw-header__actions">
					<form
						role="search"
						onSubmit={ ( event ) => {
							event.preventDefault();
							navigate(
								'contacts?search=' +
									encodeURIComponent( search.trim() )
							);
						} }
					>
						<SearchBox
							value={ search }
							onChange={ ( event ) =>
								setSearch( event.target.value )
							}
							placeholder={ __( 'Search contacts…', 'kwazi' ) }
							aria-label={ __( 'Search contacts', 'kwazi' ) }
						/>
					</form>
					{ data?.today && config.can.bookings && (
						<ButtonLink
							variant="primary"
							href={ href( 'calendar/new' ) }
						>
							{ __( '+ New appointment', 'kwazi' ) }
						</ButtonLink>
					) }
				</div>
			</header>
			{ config.setup && ! config.setup.done && (
				<Notice status="info">
					{ __(
						'Kwazi isn’t fully set up yet. Opening hours, a first service and a booking page take just a few minutes.',
						'kwazi'
					) }{ ' ' }
					<a href={ href( 'setup' ) }>
						{ __( 'Finish setting up', 'kwazi' ) }
					</a>
				</Notice>
			) }

			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ overview.error || error } />
			{ ! data && ! overview.error && <Loading /> }
			{ data && (
				<>
					<div className="kw-stats">
						{ data.today && (
							<a className="kw-stat" href={ href( 'calendar' ) }>
								<span>
									{ __( 'Appointments today', 'kwazi' ) }
								</span>
								<b>{ formatNumber( data.today.total ) }</b>
								<small>
									{ sprintf(
										/* translators: %s: number */
										__( '%s still to come', 'kwazi' ),
										formatNumber( data.today.upcoming )
									) }
								</small>
							</a>
						) }
						{ data.requests && (
							<a className="kw-stat" href={ href( 'requests' ) }>
								<span>{ __( 'To approve', 'kwazi' ) }</span>
								<b>{ formatNumber( data.requests.total ) }</b>
							</a>
						) }
						<a
							className="kw-stat"
							href={ href( 'contacts?added=7' ) }
						>
							<span>{ __( 'New contacts', 'kwazi' ) }</span>
							<b>{ formatNumber( data.new_contacts.total ) }</b>
							<small>{ __( 'Last 7 days', 'kwazi' ) }</small>
						</a>
						{ data.submissions && (
							<a
								className="kw-stat"
								href={ href( 'forms/submissions' ) }
							>
								<span>
									{ __( 'Form submissions', 'kwazi' ) }
								</span>
								<b>
									{ formatNumber(
										data.submissions.received
									) }
								</b>
								<small>{ __( 'Last 7 days', 'kwazi' ) }</small>
							</a>
						) }
					</div>

					<div className="kw-overview__columns">
						{ data.today && (
							<section className="kw-card kw-card--flush kw-overview__today">
								<div className="kw-card__head">
									<h2>{ __( 'Today', 'kwazi' ) }</h2>
									<div className="kw-card__actions">
										<a href={ href( 'calendar' ) }>
											{ __( 'Open calendar', 'kwazi' ) }
										</a>
									</div>
								</div>
								{ data.today.appointments.length ? (
									<ul className="kw-agenda">
										{ data.today.appointments.map(
											( a ) => (
												<li key={ a.id }>
													<button
														type="button"
														onClick={ () =>
															openInCalendar( a )
														}
													>
														<b>
															{ formatTime(
																a.starts_at,
																locale,
																tz
															) }
														</b>
														<span>
															<span className="kw-agenda__who">
																{ a.contact
																	?.name ||
																	__(
																		'(no contact)',
																		'kwazi'
																	) }
															</span>
															<span className="kw-muted">
																{ [
																	a.service
																		.name,
																	teamNames[
																		a.staff
																			.id
																	],
																]
																	.filter(
																		Boolean
																	)
																	.join(
																		' · '
																	) }
															</span>
														</span>
														<span
															className={ `kw-status kw-status--${ a.status }` }
														>
															{ APPOINTMENT_STATUS[
																a.status
															] || a.status }
														</span>
													</button>
												</li>
											)
										) }
									</ul>
								) : (
									<p className="kw-card__empty kw-muted">
										{ __(
											'No appointments today.',
											'kwazi'
										) }
									</p>
								) }
							</section>
						) }

						<div className="kw-overview__side">
							{ data.requests &&
								( data.requests.total > 0 ||
									data.requests.review_services ) && (
									<section
										id="kw-requests"
										className="kw-card kw-card--tip kw-overview__requests"
									>
										<h2>{ __( 'To approve', 'kwazi' ) }</h2>
										{ ! data.requests.total && (
											<p className="kw-muted">
												{ __(
													'Nothing to approve.',
													'kwazi'
												) }
											</p>
										) }
										{ data.requests.appointments.map(
											( a ) => (
												<RequestItem
													key={ a.id }
													appointment={ a }
													disabled={ !! busy }
													needsLink={
														needsLink === a.id
													}
													onConfirm={ confirm }
												/>
											)
										) }
										{ data.requests.total >
											data.requests.appointments
												.length && (
											<a href={ href( 'requests' ) }>
												{ sprintf(
													/* translators: %s: number */
													__(
														'+ %s more to approve',
														'kwazi'
													),
													formatNumber(
														data.requests.total -
															data.requests
																.appointments
																.length
													)
												) }
											</a>
										) }
									</section>
								) }

							<section className="kw-card">
								<h2>{ __( 'Recent activity', 'kwazi' ) }</h2>
								{ data.activity.length ? (
									<ul className="kw-activity">
										{ data.activity.map( ( entry, i ) => (
											<li key={ i }>
												<span
													className="kw-dot"
													aria-hidden="true"
												/>
												<div>
													{ entry.contact ? (
														<a
															href={ href(
																`contacts/${ entry.contact.id }`
															) }
														>
															{
																entry.contact
																	.name
															}
														</a>
													) : null }{ ' ' }
													{ activityTitle(
														entry,
														teamNames,
														{
															locale,
															timeZone: tz,
														}
													) }
													<div className="kw-muted">
														{ [
															activitySource(
																entry,
																teamNames
															),
															when(
																entry.created_at
															),
														]
															.filter( Boolean )
															.join( ' · ' ) }
													</div>
												</div>
											</li>
										) ) }
									</ul>
								) : (
									<p className="kw-muted">
										{ __( 'Nothing yet.', 'kwazi' ) }
									</p>
								) }
							</section>
							<SourcesCard sources={ data.sources } />
						</div>
					</div>
				</>
			) }
		</div>
	);
}

/**
 * New contacts of the last 30 days by first or last source (docs/specs/herkomst.md). Shown once
 * any contact has a known source.
 *
 * @param {Object} props         Props.
 * @param {Object} props.sources { first, last } counts from GET /overview.
 * @return {Element|null} Card.
 */
function SourcesCard( { sources } ) {
	const [ touch, setTouch ] = useState( 'first' );
	if (
		! sources ||
		! [ ...sources.first, ...sources.last ].some( ( row ) => row.source )
	) {
		return null;
	}
	const rows = sources[ touch ];
	const total = rows.reduce( ( sum, row ) => sum + row.count, 0 );
	return (
		<section className="kw-card">
			<div className="kw-card__head">
				<h2>{ __( 'Where new contacts come from', 'kwazi' ) }</h2>
				<select
					aria-label={ __( 'Source', 'kwazi' ) }
					value={ touch }
					onChange={ ( event ) => setTouch( event.target.value ) }
				>
					<option value="first">
						{ __( 'First source', 'kwazi' ) }
					</option>
					<option value="last">
						{ __( 'Last source', 'kwazi' ) }
					</option>
				</select>
			</div>
			<p className="kw-muted">{ __( 'Last 30 days', 'kwazi' ) }</p>
			<dl className="kw-details">
				{ rows.map( ( row ) => [
					<dt key={ `${ row.source }/${ row.medium }-t` }>
						{ row.source ? (
							<a
								href={ href(
									'contacts?' +
										new URLSearchParams( {
											added: '30',
											origin: touch,
											origin_source: row.source,
											origin_medium: row.medium,
										} ).toString()
								) }
							>
								{ sourceLabel( row.source, row.medium ) }
							</a>
						) : (
							sourceLabel( row.source, row.medium )
						) }
					</dt>,
					<dd key={ `${ row.source }/${ row.medium }-d` }>
						{ formatNumber( row.count ) }
						<span className="kw-muted">
							{ ' ' }
							·{ ' ' }
							{ formatNumber(
								Math.round( ( row.count / total ) * 100 )
							) }
							%
						</span>
					</dd>,
				] ) }
			</dl>
		</section>
	);
}
