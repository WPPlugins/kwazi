/**
 * Live preview of the booking widget (V12): the "Date & time" step with sample data, with the same
 * classes as booking.js draws on the website, styled by booking.css and the style variables.
 */
import { __, sprintf } from '@wordpress/i18n';
import config from '../lib/config';
import { formatDate } from '../lib/format';
import { formatTime } from '../lib/calendar';
import { styleVariables } from '../lib/style';
import Icon from './Icon';

const TIMES = [ '09:00', '09:30', '10:00', '11:00', '13:30', '14:00' ];
const CHOSEN_TIME = '10:00';
// Dates in the language of the page, as booking.js does on the website.
const LOCALE = document.documentElement.lang || undefined;

/**
 * The days of this month: empty cells before the first day (weeks start on Monday), and which
 * days have free times in the sample (weekdays from today on).
 *
 * @param {Date} now Now.
 * @return {Array} Cells: null or { day, open }.
 */
function sampleMonth( now ) {
	const year = now.getFullYear();
	const month = now.getMonth();
	const blanks = ( new Date( year, month, 1 ).getDay() + 6 ) % 7;
	const count = new Date( year, month + 1, 0 ).getDate();
	const cells = Array( blanks ).fill( null );
	for ( let day = 1; day <= count; day++ ) {
		const weekday = new Date( year, month, day ).getDay();
		cells.push( {
			day,
			open: day >= now.getDate() && weekday > 0 && weekday < 6,
		} );
	}
	return cells;
}

/**
 * Booking widget preview.
 *
 * @param {Object} props       Props.
 * @param {Object} props.style Merged style.
 * @return {Element} Preview.
 */
export default function BookingPreview( { style } ) {
	const now = new Date();
	const cells = sampleMonth( now );
	const chosen = cells.find( ( cell ) => cell && cell.open );
	const day = chosen
		? new Date( now.getFullYear(), now.getMonth(), chosen.day )
		: now;
	// As the widget writes them: the formats of Settings → General of WordPress.
	const dayName = formatDate(
		new Date(
			Date.UTC( day.getFullYear(), day.getMonth(), day.getDate(), 12 )
		).toISOString(),
		{ weekday: true, timeZone: 'UTC' }
	);
	const timeLabel = ( hm ) =>
		formatTime( `2024-01-01T${ hm }:00Z`, undefined, 'UTC' );
	const icon = style.button_icon && <Icon name={ style.button_icon } />;
	const steps = [
		[ __( 'Service', 'kwazi' ), 'is-done' ],
		[ __( 'Date & time', 'kwazi' ), 'is-current' ],
		[ __( 'Your details', 'kwazi' ), '' ],
		[ __( 'Done', 'kwazi' ), '' ],
	];
	const facts = [
		[ __( 'Service', 'kwazi' ), __( 'Intro call', 'kwazi' ) ],
		[ __( 'Duration', 'kwazi' ), __( '30 min', 'kwazi' ) ],
		[
			__( 'When', 'kwazi' ),
			`${ dayName }, ${ timeLabel( CHOSEN_TIME ) }`,
		],
	];

	return (
		<div
			className="kw-preview"
			aria-label={ __( 'Live preview', 'kwazi' ) }
			role="region"
		>
			<div
				className={
					'plain' === style.container
						? 'kwazi-booking kwazi-booking--plain'
						: 'kwazi-booking'
				}
				style={ styleVariables( style, config.fontStacks || {} ) }
				aria-hidden="true"
			>
				<div className="kwazi-booking__app">
					<ol className="kwazi-booking__steps">
						{ steps.map( ( [ label, state ], i ) => (
							<li key={ label } className={ state }>
								<span className="kwazi-booking__dot">
									{ 'is-done' === state ? '✓' : i + 1 }
								</span>
								<span>{ label }</span>
							</li>
						) ) }
					</ol>
					<h3 className="kwazi-booking__title">
						{ __( 'Choose a day and time', 'kwazi' ) }
					</h3>
					<div className="kwazi-booking__when">
						<section className="kwazi-booking__month">
							<div className="kwazi-booking__nav">
								<span className="kwazi-booking__arrow">‹</span>
								<strong className="kwazi-booking__month-name">
									{ now.toLocaleDateString( LOCALE, {
										month: 'long',
										year: 'numeric',
									} ) }
								</strong>
								<span className="kwazi-booking__arrow">›</span>
							</div>
							<div className="kwazi-booking__weekdays">
								{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( i ) => (
									<span key={ i }>
										{ new Date(
											Date.UTC( 2024, 0, 1 + i )
										).toLocaleDateString( LOCALE, {
											weekday: 'short',
											timeZone: 'UTC',
										} ) }
									</span>
								) ) }
							</div>
							<div className="kwazi-booking__dates">
								{ cells.map( ( cell, i ) =>
									cell ? (
										<button
											key={ i }
											type="button"
											tabIndex={ -1 }
											className="kwazi-booking__date"
											disabled={ ! cell.open }
											aria-pressed={
												cell === chosen
													? 'true'
													: undefined
											}
										>
											{ cell.day }
										</button>
									) : (
										<span key={ i } />
									)
								) }
							</div>
						</section>
						<section className="kwazi-booking__slots">
							<strong className="kwazi-booking__slots-title">
								{ dayName }
							</strong>
							<ul className="kwazi-booking__times">
								{ TIMES.map( ( time ) => (
									<li key={ timeLabel( time ) }>
										<button
											type="button"
											tabIndex={ -1 }
											className="kwazi-booking__time"
											aria-pressed={
												CHOSEN_TIME === time
													? 'true'
													: 'false'
											}
										>
											{ time }
										</button>
									</li>
								) ) }
							</ul>
						</section>
						<aside className="kwazi-booking__aside">
							<strong className="kwazi-booking__aside-title">
								{ __( 'Your booking', 'kwazi' ) }
							</strong>
							<dl className="kwazi-booking__facts">
								{ facts.map( ( [ label, value ] ) => (
									<div
										key={ label }
										className="kwazi-booking__fact"
									>
										<dt>{ label }</dt>
										<dd>{ value }</dd>
									</div>
								) ) }
								<div className="kwazi-booking__fact kwazi-booking__fact--total">
									<dt>{ __( 'Price', 'kwazi' ) }</dt>
									<dd>
										{ sprintf(
											/* translators: %s: sample amount */
											__( '%s (example)', 'kwazi' ),
											'48.00'
										) }
									</dd>
								</div>
							</dl>
							<span className="kwazi-booking__continue kwazi-form__submit">
								{ 'left' === style.button_icon_position &&
									icon }
								{ __( 'Continue', 'kwazi' ) }
								{ 'left' !== style.button_icon_position &&
									icon }
							</span>
						</aside>
					</div>
				</div>
			</div>
		</div>
	);
}
