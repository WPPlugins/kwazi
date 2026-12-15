/**
 * Calendar (mockups 16–17): day view with a column per staff member, week view with every
 * appointment colored by staff member. Striped = not working (outside hours, time off, closures),
 * dashed = waiting for confirmation. Clicking an appointment opens the panel beside it.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useResource } from '../lib/api';
import config from '../lib/config';
import { href, navigate } from '../lib/router';
import { useFlash } from '../lib/context';
import { formatDate } from '../lib/format';
import {
	addDays,
	hourRange,
	layout,
	formatTime,
	minutesOf,
	staffColor,
	weekStart,
	zoned,
} from '../lib/calendar';
import AppointmentPanel from '../components/AppointmentPanel';
import {
	Button,
	ButtonLink,
	ErrorNotice,
	Loading,
	Notice,
} from '../components/ui';

const HOUR = 56;

/**
 * Remembered per browser; the calendar works without it.
 *
 * @param {string} key   Key.
 * @param {string} value Value, or undefined to read.
 * @return {string|null} Stored value.
 */
export function remember( key, value ) {
	try {
		if ( undefined === value ) {
			return window.localStorage.getItem( key );
		}
		window.localStorage.setItem( key, value );
	} catch {
		// No storage (private window, blocked): the calendar works without it.
	}
	return null;
}

/**
 * Opens the calendar on the day of an appointment, with its panel open.
 *
 * @param {Object} appointment Appointment with id and starts_at.
 */
export function openInCalendar( appointment ) {
	remember(
		'kwazi-calendar-goto',
		`${ zoned( appointment.starts_at, config.timeZone ).day }|${
			appointment.id
		}`
	);
	navigate( 'calendar' );
}

/**
 * Calendar screen.
 *
 * @return {Element} Screen.
 */
export default function Calendar() {
	const tz = config.timeZone;
	const locale = document.documentElement.lang || undefined;
	const today = zoned( new Date().toISOString(), tz ).day;
	const [ view, setView ] = useState(
		() => remember( 'kwazi-calendar-view' ) || 'day'
	);
	// After "+ New appointment" the calendar opens on that day with the appointment open (once).
	const [ goto ] = useState( () => {
		const stored = remember( 'kwazi-calendar-goto' );
		remember( 'kwazi-calendar-goto', '' );
		return stored ? stored.split( '|' ) : [];
	} );
	const [ day, setDay ] = useState( goto[ 0 ] || today );
	const [ hidden, setHidden ] = useState( [] );
	const [ open, setOpen ] = useState( goto[ 1 ] || null );
	const [ message, setMessage ] = useFlash();
	const from = 'week' === view ? weekStart( day ) : day;
	const to = 'week' === view ? addDays( from, 6 ) : day;
	const data = useResource( '/calendar', { from, to } );

	const staff = data.data?.staff || [];
	const colors = Object.fromEntries(
		staff.map( ( member, i ) => [ member.user_id, staffColor( i ) ] )
	);
	const names = Object.fromEntries(
		staff.map( ( member ) => [ member.user_id, member.name ] )
	);
	const shown = staff.filter( ( m ) => ! hidden.includes( m.user_id ) );
	const events = ( data.data?.appointments || [] )
		.filter( ( a ) => ! hidden.includes( a.staff.id ) )
		.map( ( a ) => {
			const start = zoned( a.starts_at, tz );
			const end = zoned( a.ends_at, tz );
			return {
				appointment: a,
				day: start.day,
				start: start.minutes,
				end: end.day === start.day ? end.minutes : 24 * 60,
			};
		} );

	const days =
		'week' === view
			? [ ...Array( 7 ) ].map( ( _, i ) => addDays( from, i ) )
			: [ day ];
	const columns =
		'week' === view
			? days.map( ( d ) => ( {
					key: d,
					label: new Intl.DateTimeFormat( locale, {
						timeZone: 'UTC',
						weekday: 'short',
						day: 'numeric',
					} ).format( new Date( d + 'T12:00:00Z' ) ),
					today: d === today,
					blocks: shown.flatMap( ( m ) => m.days?.[ d ] || [] ),
					events: events.filter( ( e ) => e.day === d ),
				} ) )
			: shown.map( ( m ) => ( {
					key: String( m.user_id ),
					label: m.name,
					color: colors[ m.user_id ],
					blocks: m.days?.[ day ] || [],
					events: events.filter(
						( e ) => e.appointment.staff.id === m.user_id
					),
				} ) );
	const [ first, last ] = hourRange(
		columns.flatMap( ( c ) => c.blocks ),
		columns.flatMap( ( c ) => c.events )
	);
	const height = ( last - first ) * HOUR;
	const top = ( minutes ) => ( ( minutes - first * 60 ) / 60 ) * HOUR;

	const title =
		'week' === view
			? sprintf(
					/* translators: 1: start of a range, 2: end of a range */
					__( '%1$s – %2$s', 'kwazi' ),
					formatDay( from, locale, {
						day: 'numeric',
						month: 'short',
					} ),
					formatDay( to, locale, {
						day: 'numeric',
						month: 'short',
						year: 'numeric',
					} )
				)
			: formatDate( day + 'T12:00:00Z', {
					weekday: true,
					timeZone: 'UTC',
				} );
	const step = 'week' === view ? 7 : 1;
	const switchView = ( next ) => {
		setView( next );
		remember( 'kwazi-calendar-view', next );
	};

	return (
		<div className="kw-screen kw-calendar">
			<header className="kw-header kw-calendar__head">
				<div className="kw-header__text">
					<h1>{ __( 'Calendar', 'kwazi' ) }</h1>
				</div>
				<div className="kw-header__actions">
					<div
						className="kw-segmented"
						role="group"
						aria-label={ __( 'View', 'kwazi' ) }
					>
						{ [
							[ 'day', __( 'Day', 'kwazi' ) ],
							[ 'week', __( 'Week', 'kwazi' ) ],
						].map( ( [ key, label ] ) => (
							<button
								key={ key }
								type="button"
								aria-pressed={ view === key }
								className={ view === key ? 'is-active' : '' }
								onClick={ () => switchView( key ) }
							>
								{ label }
							</button>
						) ) }
					</div>
					<div
						className="kw-calendar__nav"
						role="group"
						aria-label={ __( 'Date', 'kwazi' ) }
					>
						<Button
							aria-label={
								'week' === view
									? __( 'Previous week', 'kwazi' )
									: __( 'Previous day', 'kwazi' )
							}
							onClick={ () => setDay( addDays( day, -step ) ) }
						>
							‹
						</Button>
						<b className="kw-calendar__title" aria-live="polite">
							{ title }
						</b>
						<Button
							aria-label={
								'week' === view
									? __( 'Next week', 'kwazi' )
									: __( 'Next day', 'kwazi' )
							}
							onClick={ () => setDay( addDays( day, step ) ) }
						>
							›
						</Button>
					</div>
					<Button onClick={ () => setDay( today ) }>
						{ __( 'Today', 'kwazi' ) }
					</Button>
					{ config.can.bookings && (
						<ButtonLink
							variant="primary"
							href={ href( 'calendar/new' ) }
						>
							{ __( '+ New appointment', 'kwazi' ) }
						</ButtonLink>
					) }
				</div>
			</header>

			{ staff.length > 0 && (
				<div className="kw-calendar__legend">
					<span className="kw-muted">{ __( 'Team', 'kwazi' ) }</span>
					{ staff.map( ( member ) => (
						<button
							key={ member.user_id }
							type="button"
							className={ `kw-chip kw-color-${ colors[ member.user_id ] }` }
							aria-pressed={ ! hidden.includes( member.user_id ) }
							onClick={ () =>
								setHidden( ( list ) =>
									list.includes( member.user_id )
										? list.filter(
												( id ) => id !== member.user_id
											)
										: [ ...list, member.user_id ]
								)
							}
						>
							<span
								className="kw-chip__swatch"
								aria-hidden="true"
							/>
							{ member.name }
						</button>
					) ) }
					<span className="kw-muted kw-calendar__key">
						{ __(
							'Dashed = waiting for your approval · Striped = not working',
							'kwazi'
						) }
					</span>
				</div>
			) }

			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ data.error } />
			{ ! data.data && ! data.error && <Loading /> }
			{ data.data && ! staff.length && (
				<p className="kw-muted">
					{ __(
						'Nobody on the team yet. Add working hours under Services & team → Team.',
						'kwazi'
					) }
				</p>
			) }
			{ data.data && staff.length > 0 && (
				<div className="kw-calendar__body">
					<div className="kw-calendar__scroll">
						<div
							className="kw-calendar__grid"
							style={ {
								gridTemplateColumns: `56px repeat(${ columns.length }, minmax(${ 'week' === view ? 120 : 160 }px, 1fr))`,
							} }
						>
							<div className="kw-calendar__corner" />
							{ columns.map( ( column ) => (
								<div
									key={ column.key }
									className={ `kw-calendar__colhead${ column.today ? ' is-today' : '' }` }
								>
									{ column.color && (
										<span
											className={ `kw-chip__swatch kw-color-${ column.color }` }
											aria-hidden="true"
										/>
									) }
									{ column.label }
								</div>
							) ) }
							<div
								className="kw-calendar__hours"
								style={ { height } }
							>
								{ [ ...Array( last - first ) ].map(
									( _, i ) => (
										<span
											key={ i }
											style={ { top: i * HOUR } }
										>
											{ formatTime(
												`2024-01-01T${ String(
													first + i
												).padStart( 2, '0' ) }:00:00Z`,
												undefined,
												'UTC'
											) }
										</span>
									)
								) }
							</div>
							{ columns.map( ( column ) => (
								<div
									key={ column.key }
									className="kw-calendar__col"
									style={ {
										height,
										backgroundSize: `100% ${ HOUR }px`,
									} }
								>
									{ column.blocks.map(
										( [ start, end ], i ) => (
											<div
												key={ i }
												className="kw-calendar__open"
												style={ {
													top: top(
														minutesOf( start )
													),
													height:
														top(
															minutesOf( end )
														) -
														top(
															minutesOf( start )
														),
												} }
											/>
										)
									) }
									{ layout( column.events ).map(
										( event ) => {
											const a = event.appointment;
											const tall = Math.max(
												22,
												top( event.end ) -
													top( event.start ) -
													2
											);
											return (
												<button
													key={ a.id }
													type="button"
													className={ `kw-event kw-color-${ colors[ a.staff.id ] }${ 'pending' === a.status ? ' is-pending' : '' }${ [ 'completed', 'no_show' ].includes( a.status ) ? ' is-past' : '' }${ open === a.id ? ' is-open' : '' }${ tall < 40 ? ' is-short' : '' }` }
													style={ {
														top: top( event.start ),
														height: tall,
														left: `calc(${ ( event.lane / event.lanes ) * 100 }% + 2px)`,
														width: `calc(${ 100 / event.lanes }% - 4px)`,
													} }
													onClick={ () =>
														setOpen( a.id )
													}
												>
													<b>
														{ formatTime(
															a.starts_at,
															locale,
															tz
														) }
														{ 'week' === view &&
														names[ a.staff.id ]
															? ` · ${ names[ a.staff.id ] }`
															: '' }
													</b>
													<span>
														{ [
															a.contact?.name,
															a.service.name,
														]
															.filter( Boolean )
															.join( ' · ' ) }
													</span>
												</button>
											);
										}
									) }
								</div>
							) ) }
						</div>
					</div>
					{ open && (
						<AppointmentPanel
							key={ open }
							id={ open }
							names={ names }
							onChanged={ data.reload }
							onClose={ () => setOpen( null ) }
						/>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * A day (Y-m-d) in words.
 *
 * @param {string} day     Y-m-d.
 * @param {string} locale  Language.
 * @param {Object} options Intl options.
 * @return {string} Text.
 */
function formatDay( day, locale, options ) {
	return new Intl.DateTimeFormat( locale, {
		timeZone: 'UTC',
		...options,
	} ).format( new Date( day + 'T12:00:00Z' ) );
}
