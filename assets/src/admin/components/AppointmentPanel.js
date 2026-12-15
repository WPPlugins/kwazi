/**
 * Panel beside the calendar (mockup 17): the appointment, the client, the answers from the details
 * form, the actions its status allows, the internal note and its history.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import { href } from '../lib/router';
import { useApp } from '../lib/context';
import { addDays, formatTime, toUtc, zoned } from '../lib/calendar';
import { APPOINTMENT_STATUS, LOCATION_LABELS } from '../lib/booking';
import { activityTitle, formatDate, safeUrl } from '../lib/format';
import { targetLabel } from '../lib/forms';
import useFieldLibrary from '../lib/useFieldLibrary';
import { Button, Check, ErrorNotice, Field, Loading, Notice } from './ui';

/**
 * Appointment panel.
 *
 * @param {Object}   props           Props.
 * @param {string}   props.id        Appointment id.
 * @param {Object}   props.names     Staff names by user id.
 * @param {Function} props.onChanged Called after a change, to reload the calendar.
 * @param {Function} props.onClose   Closes the panel.
 * @return {Element} Panel.
 */
export default function AppointmentPanel( { id, names, onChanged, onClose } ) {
	const { teamNames } = useApp();
	const tz = config.timeZone;
	const locale = document.documentElement.lang || undefined;
	const appointment = useResource( `/appointments/${ id }` );
	const a = appointment.data;
	const answers = useResource(
		a?.submission ? `/submissions/${ a.submission }` : null
	);
	const history = useResource(
		a?.contact?.id ? `/contacts/${ a.contact.id }/activities` : null,
		{ per_page: 50 }
	);
	const library = useFieldLibrary();
	// An online request without a link: the client gets the link in the confirmation, so ask for one
	// unless the team member has their own.
	const linkless =
		'pending' === a?.status &&
		'online' === a?.location?.type &&
		! a?.meeting_url;
	const staffLink = useStaffLink( linkless ? a.staff.id : null );
	const [ link, setLink ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ asking, setAsking ] = useState( null );
	const [ moving, setMoving ] = useState( false );
	const [ placing, setPlacing ] = useState( false );
	const [ note, setNote ] = useState( null );
	const panel = useRef( null );
	// On a narrow screen the panel sits below the calendar: bring it into view.
	useEffect(
		() =>
			panel.current?.scrollIntoView?.( {
				block: 'nearest',
				behavior: 'smooth',
			} ),
		[ id ]
	);

	if ( appointment.error ) {
		return (
			<aside className="kw-panel">
				<ErrorNotice error={ appointment.error } />
			</aside>
		);
	}
	if ( ! a ) {
		return (
			<aside className="kw-panel">
				<Loading />
			</aside>
		);
	}

	const act = async ( request ) => {
		setBusy( true );
		setError( null );
		try {
			await request;
			appointment.reload();
			history.reload();
			onChanged();
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};
	const needsLink = linkless && null !== staffLink && '' === staffLink;
	const started = new Date( a.starts_at ).getTime() <= Date.now();
	const active = [ 'pending', 'confirmed' ].includes( a.status );
	const canAct = config.can.bookings;
	const when = sprintf(
		/* translators: 1: start of a range, 2: end of a range */
		__( '%1$s – %2$s', 'kwazi' ),
		formatDate( a.starts_at, { locale, timeZone: tz, time: true } ),
		formatTime( a.ends_at, locale, tz )
	);
	const values = Object.entries( answers.data?.values || {} ).filter(
		( [ key ] ) =>
			! key.startsWith( 'consent.' ) &&
			! [
				'contact.first_name',
				'contact.last_name',
				'contact.email',
				'contact.phone',
			].includes( key )
	);
	const lines = ( history.data?.items || [] ).filter(
		( item ) => item.data?.appointment === a.id
	);

	return (
		<aside
			ref={ panel }
			className="kw-panel"
			aria-label={ __( 'Appointment', 'kwazi' ) }
		>
			<div className="kw-panel__head">
				<span className={ `kw-status kw-status--${ a.status }` }>
					{ APPOINTMENT_STATUS[ a.status ] || a.status }
				</span>
				<Button
					aria-label={ __( 'Close', 'kwazi' ) }
					onClick={ onClose }
				>
					×
				</Button>
			</div>
			<div>
				<h2>{ a.service.name }</h2>
				<p className="kw-muted">
					{ when }
					{ names[ a.staff.id ] &&
						' · ' +
							sprintf(
								/* translators: %s: staff member */
								__( 'with %s', 'kwazi' ),
								names[ a.staff.id ]
							) }
				</p>
				<p className="kw-muted">
					<b>{ __( 'Location:', 'kwazi' ) }</b>{ ' ' }
					{ LOCATION_LABELS[ a.location.type ] }
					{ a.location.details && ` · ${ a.location.details }` }
					{ safeUrl( a.meeting_url ) && (
						<>
							{ ' · ' }
							<a
								href={ safeUrl( a.meeting_url ) }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Meeting link', 'kwazi' ) }
							</a>
						</>
					) }
					{ canAct && active && ! placing && (
						<>
							{ ' ' }
							<Button
								variant="link"
								onClick={ () => setPlacing( true ) }
							>
								{ __( 'Change', 'kwazi' ) }
							</Button>
						</>
					) }
				</p>
				{ placing && (
					<ChangePlace
						appointment={ a }
						onCancel={ () => setPlacing( false ) }
						onSaved={ () => {
							setPlacing( false );
							appointment.reload();
							history.reload();
							onChanged();
						} }
					/>
				) }
			</div>
			{ a.contact && (
				<div className="kw-panel__client">
					{ a.contact.id ? (
						<a href={ href( `contacts/${ a.contact.id }` ) }>
							<b>{ a.contact.name }</b>
						</a>
					) : (
						<b>{ a.contact.name }</b>
					) }
					<span className="kw-muted">
						{ [ a.contact.email, a.contact.phone ]
							.filter( Boolean )
							.join( ' · ' ) }
					</span>
				</div>
			) }
			{ values.length > 0 && (
				<div className="kw-panel__answers">
					<b>{ __( 'Answers from the booking form', 'kwazi' ) }</b>
					{ values.map( ( [ key, value ] ) => (
						<p key={ key }>
							<span className="kw-muted">
								{ targetLabel( key, library.fields ) }:{ ' ' }
							</span>
							{ Array.isArray( value )
								? value.join( ', ' )
								: value }
						</p>
					) ) }
				</div>
			) }
			{ a.cancel_reason && (
				<p className="kw-muted">
					{ sprintf(
						/* translators: %s: internal reason */
						__( 'Reason (only for your team): %s', 'kwazi' ),
						a.cancel_reason
					) }
				</p>
			) }

			<ErrorNotice error={ error } />
			{ canAct && needsLink && ! moving && (
				<Field
					label={ __( 'Meeting link', 'kwazi' ) }
					hint={ __(
						'This online appointment has no meeting link yet, and the team member has none of their own. The client gets this link in the confirmation.',
						'kwazi'
					) }
				>
					<input
						type="url"
						required
						placeholder="https://"
						value={ link }
						onChange={ ( e ) => setLink( e.target.value ) }
					/>
				</Field>
			) }
			{ canAct && active && ! moving && (
				<div className="kw-panel__actions">
					{ 'pending' === a.status && (
						<Button
							variant="primary"
							disabled={ busy || ( needsLink && ! link.trim() ) }
							onClick={ () =>
								act(
									api.post(
										`/appointments/${ a.id }/confirm`,
										needsLink
											? { meeting_url: link.trim() }
											: undefined
									)
								)
							}
						>
							{ a.contact?.name
								? sprintf(
										/* translators: %s: client name */
										__( 'Confirm and email %s', 'kwazi' ),
										a.contact.name
									)
								: __( 'Confirm', 'kwazi' ) }
						</Button>
					) }
					{ started && 'confirmed' === a.status && (
						<>
							<Button
								variant="primary"
								disabled={ busy }
								onClick={ () =>
									act(
										api.post(
											`/appointments/${ a.id }/complete`
										)
									)
								}
							>
								{ __( 'Mark as done', 'kwazi' ) }
							</Button>
							<Button
								disabled={ busy }
								onClick={ () =>
									act(
										api.post(
											`/appointments/${ a.id }/no-show`
										)
									)
								}
							>
								{ __( 'Didn’t show up', 'kwazi' ) }
							</Button>
						</>
					) }
					{ ! started && (
						<Button
							disabled={ busy }
							onClick={ () => setMoving( true ) }
						>
							{ __( 'Move to another time', 'kwazi' ) }
						</Button>
					) }
					{ 'pending' === a.status ? (
						<Button
							variant="danger"
							disabled={ busy }
							onClick={ () => setAsking( 'decline' ) }
						>
							{ __( 'Decline', 'kwazi' ) }
						</Button>
					) : (
						! started && (
							<Button
								variant="danger"
								disabled={ busy }
								onClick={ () => setAsking( 'cancel' ) }
							>
								{ __( 'Cancel appointment', 'kwazi' ) }
							</Button>
						)
					) }
				</div>
			) }
			{ moving && (
				<Reschedule
					appointment={ a }
					onCancel={ () => setMoving( false ) }
					onMove={ async ( body ) => {
						await act(
							api.post(
								`/appointments/${ a.id }/reschedule`,
								body
							)
						);
						setMoving( false );
					} }
				/>
			) }

			{ canAct && (
				<Field
					label={ __( 'Note for your team', 'kwazi' ) }
					hint={ __(
						'Only your team sees this. The client never does.',
						'kwazi'
					) }
				>
					<textarea
						rows="3"
						value={ note ?? a.notes }
						onChange={ ( e ) => setNote( e.target.value ) }
					/>
				</Field>
			) }
			{ canAct && null !== note && note !== a.notes && (
				<div className="kw-actions">
					<Button
						disabled={ busy }
						onClick={ () =>
							act(
								api.patch( `/appointments/${ a.id }`, {
									notes: note,
								} )
							).then( () => setNote( null ) )
						}
					>
						{ __( 'Save note', 'kwazi' ) }
					</Button>
				</div>
			) }

			{ lines.length > 0 && (
				<div className="kw-panel__history">
					<b>{ __( 'History', 'kwazi' ) }</b>
					{ lines.map( ( item, i ) => (
						<p key={ i } className="kw-muted">
							{ activityTitle( item, teamNames, {
								locale,
								timeZone: tz,
							} ) }
							{ ' · ' }
							{ formatDate( item.created_at, {
								locale,
								timeZone: tz,
								time: true,
							} ) }
						</p>
					) ) }
				</div>
			) }

			{ asking && (
				<ReasonDialog
					title={
						'decline' === asking
							? __( 'Decline this request?', 'kwazi' )
							: __( 'Cancel this appointment?', 'kwazi' )
					}
					message={
						a.contact?.email
							? __(
									'The client gets an email. Your reason stays private.',
									'kwazi'
								)
							: __( 'Your reason stays private.', 'kwazi' )
					}
					confirm={
						'decline' === asking
							? __( 'Decline', 'kwazi' )
							: __( 'Cancel appointment', 'kwazi' )
					}
					onCancel={ () => setAsking( null ) }
					onConfirm={ ( reason ) => {
						setAsking( null );
						return act(
							api.post( `/appointments/${ a.id }/${ asking }`, {
								reason,
							} )
						);
					} }
				/>
			) }
		</aside>
	);
}

/**
 * A confirmation with an optional internal reason.
 *
 * @param {Object}   props           Props.
 * @param {string}   props.title     Title.
 * @param {string}   props.message   Explanation.
 * @param {string}   props.confirm   Text of the button.
 * @param {Function} props.onCancel  Keeps it.
 * @param {Function} props.onConfirm Called with the reason.
 * @return {Element} Dialog.
 */
function ReasonDialog( { title, message, confirm, onCancel, onConfirm } ) {
	const [ reason, setReason ] = useState( '' );
	return (
		<Modal
			title={ title }
			onRequestClose={ onCancel }
			className="kw-modal"
			size="small"
		>
			<div className="kw-form">
				<p>{ message }</p>
				<Field
					label={ __(
						'Reason (optional, only for your team)',
						'kwazi'
					) }
				>
					<input
						type="text"
						value={ reason }
						onChange={ ( e ) => setReason( e.target.value ) }
					/>
				</Field>
				<div className="kw-actions">
					<Button onClick={ onCancel }>
						{ __( 'Keep it', 'kwazi' ) }
					</Button>
					<Button
						variant="danger"
						onClick={ () => onConfirm( reason ) }
					>
						{ confirm }
					</Button>
				</div>
			</div>
		</Modal>
	);
}

/**
 * Another day and time (and staff member) for an appointment, from the free times or, on purpose,
 * outside working hours.
 *
 * @param {Object}   props             Props.
 * @param {Object}   props.appointment Appointment.
 * @param {Function} props.onCancel    Closes.
 * @param {Function} props.onMove      Called with the body for /reschedule.
 * @return {Element} Form.
 */
function Reschedule( { appointment, onCancel, onMove } ) {
	const tz = config.timeZone;
	const locale = document.documentElement.lang || undefined;
	const start = zoned( appointment.starts_at, tz );
	const [ day, setDay ] = useState( start.day );
	const [ outside, setOutside ] = useState( false );
	const [ time, setTime ] = useState( '' );
	const slots = useResource(
		appointment.service.id && ! outside ? '/slots' : null,
		{
			service: appointment.service.id,
			staff: appointment.staff.id,
			from: day,
			to: day,
			// Its own time counts as free: moving half an hour later works.
			appointment: appointment.id,
		}
	);
	const iso = ( local ) => toUtc( day, local, tz );

	return (
		<div className="kw-panel__move kw-form">
			<b>{ __( 'Move to another time', 'kwazi' ) }</b>
			<Field label={ __( 'Day', 'kwazi' ) }>
				<input
					type="date"
					value={ day }
					min={ zoned( new Date().toISOString(), tz ).day }
					onChange={ ( e ) =>
						e.target.value && setDay( e.target.value )
					}
				/>
			</Field>
			<Check checked={ outside } onChange={ setOutside }>
				{ __(
					'Also outside working hours (never on top of another appointment)',
					'kwazi'
				) }
			</Check>
			{ outside ? (
				<div className="kw-actions">
					<Field label={ __( 'Time', 'kwazi' ) }>
						<input
							type="time"
							value={ time }
							onChange={ ( e ) => setTime( e.target.value ) }
						/>
					</Field>
					<Button
						variant="primary"
						disabled={ ! time }
						onClick={ () =>
							onMove( {
								starts_at: iso( time ),
								outside_hours: true,
							} )
						}
					>
						{ __( 'Move', 'kwazi' ) }
					</Button>
				</div>
			) : (
				<>
					<ErrorNotice error={ slots.error } />
					{ ! slots.data && ! slots.error && <Loading /> }
					{ slots.data && ! slots.data.length && (
						<p className="kw-muted">
							{ __( 'No times available that day.', 'kwazi' ) }{ ' ' }
							<Button
								variant="link"
								onClick={ () => setDay( addDays( day, 1 ) ) }
							>
								{ __( 'Next day', 'kwazi' ) }
							</Button>
						</p>
					) }
					<div className="kw-slots">
						{ ( slots.data || [] ).map( ( slot ) => (
							<Button
								key={ slot.start }
								onClick={ () =>
									onMove( { starts_at: slot.start } )
								}
							>
								{ formatTime( slot.start, locale, tz ) }
							</Button>
						) ) }
					</div>
				</>
			) }
			<Notice status="info">
				{ __(
					'The client gets an email with the new time and a new link.',
					'kwazi'
				) }
			</Notice>
			<div className="kw-actions">
				<Button onClick={ onCancel }>{ __( 'Back', 'kwazi' ) }</Button>
			</div>
		</div>
	);
}

/**
 * Change where the appointment takes place (V6): the client gets an email with the new place.
 *
 * @param {Object}   props             Props.
 * @param {Object}   props.appointment Appointment.
 * @param {Function} props.onCancel    Closes the form.
 * @param {Function} props.onSaved     Called after saving.
 * @return {Element} Form.
 */
function ChangePlace( { appointment, onCancel, onSaved } ) {
	const [ type, setType ] = useState( appointment.location.type );
	const [ location, setLocation ] = useState(
		[ 'in_person', 'client' ].includes( appointment.location.type )
			? appointment.location.details || ''
			: ''
	);
	const [ meeting, setMeeting ] = useState( appointment.meeting_url || '' );
	const staffLink = useStaffLink(
		'online' === type ? appointment.staff.id : null
	);
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			await api.post( `/appointments/${ appointment.id }/place`, {
				location_type: type,
				...( [ 'in_person', 'client' ].includes( type )
					? { location: location.trim() }
					: {} ),
				...( 'online' === type ? { meeting_url: meeting.trim() } : {} ),
			} );
			onSaved();
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
			setBusy( false );
		}
	};

	return (
		<div className="kw-panel__move kw-form">
			<b>{ __( 'Change location', 'kwazi' ) }</b>
			{ error && ! Object.keys( errors ).length && (
				<ErrorNotice error={ error } />
			) }
			<div className="kw-choices">
				{ Object.entries( LOCATION_LABELS ).map( ( [ key, label ] ) => (
					<label
						key={ key }
						className="kw-choice"
						htmlFor={ `kw-place-${ key }` }
					>
						<input
							id={ `kw-place-${ key }` }
							type="radio"
							name="kw-place"
							checked={ type === key }
							onChange={ () => setType( key ) }
						/>
						<span>{ label }</span>
					</label>
				) ) }
			</div>
			{ [ 'in_person', 'client' ].includes( type ) && (
				<Field
					label={ __( 'Address', 'kwazi' ) }
					error={ errors.location }
					hint={
						'in_person' === type
							? __(
									'Leave empty to use the address of the service.',
									'kwazi'
								)
							: undefined
					}
				>
					<input
						type="text"
						value={ location }
						onChange={ ( e ) => setLocation( e.target.value ) }
					/>
				</Field>
			) }
			{ 'online' === type && (
				<Field
					label={ __( 'Meeting link', 'kwazi' ) }
					error={ errors.meeting_url }
					hint={
						staffLink
							? __(
									'Leave empty to use the team member’s meeting link.',
									'kwazi'
								)
							: undefined
					}
				>
					<input
						type="url"
						value={ meeting }
						onChange={ ( e ) => setMeeting( e.target.value ) }
					/>
				</Field>
			) }
			<p className="kw-muted">
				{ __(
					'The client gets an email with the new location.',
					'kwazi'
				) }
			</p>
			<div className="kw-actions">
				<Button onClick={ onCancel }>
					{ __( 'Cancel', 'kwazi' ) }
				</Button>
				<Button variant="primary" disabled={ busy } onClick={ save }>
					{ __( 'Save and email the client', 'kwazi' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * The fixed meeting link of a team member (Booking → Team).
 *
 * @param {number|null} user User id, or null to not ask.
 * @return {string|null} Link, '' for none, null while unknown.
 */
function useStaffLink( user ) {
	const staff = useResource( user ? '/staff' : null );
	if ( ! user || ! staff.data ) {
		return null;
	}
	return (
		staff.data.find( ( member ) => member.user_id === user )?.meeting_url ||
		''
	);
}
