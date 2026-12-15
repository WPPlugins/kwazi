/**
 * New appointment by the team (mockup 18): who, what and when (a free time, or on purpose outside
 * working hours, never over another appointment), place, internal note, confirmed or a request,
 * and whether the client gets an email.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import { href, navigate } from '../lib/router';
import { useApp } from '../lib/context';
import { contactName, formatDate } from '../lib/format';
import { addDays, formatTime, toUtc, zoned } from '../lib/calendar';
import { LOCATION_LABELS, durationLabel } from '../lib/booking';
import Picker from '../components/Picker';
import { remember } from './Calendar';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

/**
 * New appointment screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Contact id to start with, if any.
 * @return {Element} Screen.
 */
export default function NewAppointment( { id } ) {
	const tz = config.timeZone;
	const locale = document.documentElement.lang || undefined;
	const today = zoned( new Date().toISOString(), tz ).day;
	const { setFlash, teamNames: names } = useApp();
	const services = useResource( '/services' );
	const preset = useResource( id ? `/contacts/${ id }` : null );
	const [ contact, setContact ] = useState( null );
	const [ creating, setCreating ] = useState( null );
	const [ serviceId, setServiceId ] = useState( '' );
	const [ staff, setStaff ] = useState( 0 );
	const [ day, setDay ] = useState( today );
	const [ start, setStart ] = useState( null );
	const [ outside, setOutside ] = useState( false );
	const [ time, setTime ] = useState( '' );
	const [ location, setLocation ] = useState( null );
	const [ details, setDetails ] = useState( '' );
	const [ meeting, setMeeting ] = useState( '' );
	const [ notes, setNotes ] = useState( '' );
	const [ status, setStatus ] = useState( 'confirmed' );
	const [ notify, setNotify ] = useState( true );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const chosenContact =
		contact ||
		( preset.data && {
			id: preset.data.id,
			label: contactName( preset.data ),
			email: preset.data.email,
		} );
	const service = ( services.data || [] ).find( ( s ) => s.id === serviceId );
	const slots = useResource( service && ! outside ? '/slots' : null, {
		service: serviceId,
		staff: staff || undefined,
		from: day,
		to: day,
	} );
	const type = location ?? service?.location_type ?? 'in_person';
	const staffList = useResource( 'online' === type ? '/staff' : null );
	const chosenStaff = start?.staff || staff;
	const staffLink =
		( staffList.data || [] ).find(
			( member ) => member.user_id === Number( chosenStaff )
		)?.meeting_url || '';
	let startsAt = start?.start;
	if ( outside ) {
		startsAt = time ? toUtc( day, time, tz ) : null;
	}
	const book = async () => {
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			let contactId = chosenContact?.id;
			if ( ! contactId && creating ) {
				contactId = ( await api.post( '/contacts', creating ) ).id;
			}
			const result = await api.post( '/appointments', {
				contact: contactId || '',
				service: serviceId,
				staff: outside
					? staff || undefined
					: ( start?.staff ?? ( staff || undefined ) ),
				starts_at: startsAt || '',
				outside_hours: outside,
				location_type: type,
				...( [ 'in_person', 'client' ].includes( type ) && details
					? { location: details }
					: {} ),
				...( 'online' === type && meeting.trim()
					? { meeting_url: meeting.trim() }
					: {} ),
				notes,
				status,
				notify,
			} );
			remember(
				'kwazi-calendar-goto',
				`${ zoned( result.starts_at, tz ).day }|${ result.id }`
			);
			setFlash( __( 'Appointment booked.', 'kwazi' ) );
			navigate( `calendar` );
			return result;
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
		return null;
	};

	if ( ! config.can.bookings ) {
		return (
			<Notice status="error">
				{ __(
					'You don’t have permission to book appointments.',
					'kwazi'
				) }
			</Notice>
		);
	}
	if ( ! services.data ) {
		return <Loading />;
	}
	const bookable = services.data.filter(
		( s ) => ! s.archived && s.staff.length
	);

	return (
		<div className="kw-screen">
			<a href={ href( 'calendar' ) }>{ __( '← Calendar', 'kwazi' ) }</a>
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'New appointment', 'kwazi' ) }</h1>
				</div>
			</header>
			{ error &&
				'kwazi_slot_taken' !== error.code &&
				! Object.keys( errors ).length && (
					<ErrorNotice error={ error } />
				) }
			{ ( errors.starts_at || 'kwazi_slot_taken' === error?.code ) && (
				<Notice status="error">
					{ __(
						'This time is no longer free. Choose another time.',
						'kwazi'
					) }
					{ ( errors.alternatives || [] ).length > 0 && (
						<span className="kw-slots">
							{ errors.alternatives.map( ( iso ) => (
								<Button
									key={ iso }
									onClick={ () => {
										setOutside( false );
										setDay( zoned( iso, tz ).day );
										setStart( {
											start: iso,
											// Any free staff member unless one was chosen.
											staff: staff || null,
										} );
										setErrors( {} );
										setError( null );
									} }
								>
									{ formatDate( iso, {
										time: true,
										locale,
										timeZone: tz,
									} ) }
								</Button>
							) ) }
						</span>
					) }
				</Notice>
			) }
			<div className="kw-columns">
				<div className="kw-columns__main kw-form">
					<section className="kw-card kw-form">
						<h2>{ __( 'Who', 'kwazi' ) }</h2>
						{ chosenContact ? (
							<p>
								<b>{ chosenContact.label }</b>{ ' ' }
								<Button
									variant="link"
									onClick={ () => {
										setContact( null );
										if ( id ) {
											navigate( 'calendar/new' );
										}
									} }
								>
									{ __( 'Choose another', 'kwazi' ) }
								</Button>
							</p>
						) : (
							! creating && (
								<Picker
									label={ __( 'Contact', 'kwazi' ) }
									placeholder={ __(
										'Search by name, email or phone…',
										'kwazi'
									) }
									allowCreate
									search={ async ( term ) =>
										(
											await api.get( '/contacts', {
												search: term,
												per_page: 8,
											} )
										).items.map( ( c ) => ( {
											id: c.id,
											label: contactName( c ),
											hint: [ c.email, c.phone ]
												.filter( Boolean )
												.join( ' · ' ),
											email: c.email,
										} ) )
									}
									onPick={ ( picked ) =>
										picked.id
											? setContact( picked )
											: setCreating( {
													first_name: picked.label,
													last_name: '',
													email: '',
													phone: '',
												} )
									}
								/>
							)
						) }
						{ creating && ! chosenContact && (
							<>
								<div className="kw-grid">
									{ [
										[
											'first_name',
											__( 'First name', 'kwazi' ),
											'text',
										],
										[
											'last_name',
											__( 'Last name', 'kwazi' ),
											'text',
										],
										[
											'email',
											__( 'Email', 'kwazi' ),
											'email',
										],
										[
											'phone',
											__( 'Phone', 'kwazi' ),
											'tel',
										],
									].map( ( [ key, label, inputType ] ) => (
										<Field
											key={ key }
											label={ label }
											error={ errors[ key ] }
										>
											<input
												type={ inputType }
												value={ creating[ key ] }
												onChange={ ( e ) =>
													setCreating( {
														...creating,
														[ key ]: e.target.value,
													} )
												}
											/>
										</Field>
									) ) }
								</div>
								<Button
									variant="link"
									onClick={ () => setCreating( null ) }
								>
									{ __(
										'Search an existing contact instead',
										'kwazi'
									) }
								</Button>
							</>
						) }
						{ errors.contact && (
							<span className="kw-field__error">
								{ __( 'Choose or add a contact.', 'kwazi' ) }
							</span>
						) }
					</section>

					<section className="kw-card kw-form">
						<h2>{ __( 'What and when', 'kwazi' ) }</h2>
						<div className="kw-grid">
							<Field
								label={ __( 'Service', 'kwazi' ) }
								error={ errors.service }
							>
								<select
									value={ serviceId }
									onChange={ ( e ) => {
										setServiceId( e.target.value );
										setStaff( 0 );
										setStart( null );
										setLocation( null );
									} }
								>
									<option value="">
										{ __( 'Choose…', 'kwazi' ) }
									</option>
									{ bookable.map( ( s ) => (
										<option key={ s.id } value={ s.id }>
											{ `${ s.name } · ${ durationLabel( s.duration_min ) }` }
										</option>
									) ) }
								</select>
							</Field>
							<Field
								label={ __( 'Team member', 'kwazi' ) }
								error={ errors.staff }
							>
								<select
									value={ staff }
									disabled={ ! service }
									onChange={ ( e ) => {
										setStaff( Number( e.target.value ) );
										setStart( null );
									} }
								>
									<option value={ 0 }>
										{ __(
											'Whoever is available',
											'kwazi'
										) }
									</option>
									{ ( service?.staff || [] )
										.filter( ( uid ) => names[ uid ] )
										.map( ( uid ) => (
											<option key={ uid } value={ uid }>
												{ names[ uid ] }
											</option>
										) ) }
								</select>
							</Field>
							<Field label={ __( 'Day', 'kwazi' ) }>
								<input
									type="date"
									value={ day }
									min={ today }
									onChange={ ( e ) => {
										if ( e.target.value ) {
											setDay( e.target.value );
											setStart( null );
										}
									} }
								/>
							</Field>
						</div>
						<Check
							checked={ outside }
							onChange={ ( on ) => {
								setOutside( on );
								setStart( null );
							} }
						>
							{ __(
								'Also allow times outside working hours (never on top of another appointment)',
								'kwazi'
							) }
						</Check>
						{ service && outside && (
							<Field
								label={ __( 'Time', 'kwazi' ) }
								hint={
									staff
										? ''
										: __(
												'Choose a team member to book outside working hours.',
												'kwazi'
											)
								}
							>
								<input
									type="time"
									value={ time }
									onChange={ ( e ) =>
										setTime( e.target.value )
									}
								/>
							</Field>
						) }
						{ service && ! outside && (
							<div>
								<p className="kw-field__label">
									{ staff
										? sprintf(
												/* translators: %s: staff member */
												__(
													'Available times for %s',
													'kwazi'
												),
												names[ staff ]
											)
										: __( 'Available times', 'kwazi' ) }
								</p>
								<ErrorNotice error={ slots.error } />
								{ ! slots.data && ! slots.error && <Loading /> }
								{ slots.data && ! slots.data.length && (
									<p className="kw-muted">
										{ __(
											'No times available that day.',
											'kwazi'
										) }{ ' ' }
										<Button
											variant="link"
											onClick={ () =>
												setDay( addDays( day, 1 ) )
											}
										>
											{ __( 'Next day', 'kwazi' ) }
										</Button>
									</p>
								) }
								<div className="kw-slots">
									{ ( slots.data || [] ).map( ( slot ) => (
										<Button
											key={ slot.start }
											variant={
												start?.start === slot.start
													? 'primary'
													: 'secondary'
											}
											aria-pressed={
												start?.start === slot.start
											}
											onClick={ () =>
												setStart( {
													start: slot.start,
													staff:
														staff ||
														slot.staff[ 0 ],
												} )
											}
										>
											{ formatTime(
												slot.start,
												locale,
												tz
											) }
										</Button>
									) ) }
								</div>
							</div>
						) }
					</section>

					{ service && (
						<section className="kw-card kw-form">
							<h2>{ __( 'Location', 'kwazi' ) }</h2>
							<div className="kw-choices">
								{ Object.entries( LOCATION_LABELS ).map(
									( [ key, label ] ) => (
										<label
											key={ key }
											className="kw-choice"
											htmlFor={ `kw-loc-${ key }` }
										>
											<input
												id={ `kw-loc-${ key }` }
												type="radio"
												checked={ type === key }
												onChange={ () =>
													setLocation( key )
												}
											/>
											<span>{ label }</span>
										</label>
									)
								) }
							</div>
							{ [ 'in_person', 'client' ].includes( type ) && (
								<Field
									label={
										'client' === type
											? __( 'Client’s address', 'kwazi' )
											: __( 'Address', 'kwazi' )
									}
									error={ errors.location }
									hint={
										'in_person' === type
											? __(
													'Leave empty to use the address of the service.',
													'kwazi'
												)
											: ''
									}
								>
									<input
										type="text"
										value={ details }
										onChange={ ( e ) =>
											setDetails( e.target.value )
										}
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
													'Leave empty to use the team member’s own meeting link (set under Team).',
													'kwazi'
												)
											: __(
													'This team member has no meeting link of their own (Booking → Team): add the link for this appointment.',
													'kwazi'
												)
									}
								>
									<input
										type="url"
										value={ meeting }
										placeholder={ staffLink || 'https://' }
										onChange={ ( e ) =>
											setMeeting( e.target.value )
										}
									/>
								</Field>
							) }
						</section>
					) }

					<section className="kw-card kw-form">
						<h2>{ __( 'Details', 'kwazi' ) }</h2>
						<Field
							label={ __( 'Note for your team', 'kwazi' ) }
							hint={ __( 'Only your team sees this.', 'kwazi' ) }
						>
							<textarea
								rows="3"
								value={ notes }
								onChange={ ( e ) => setNotes( e.target.value ) }
							/>
						</Field>
						<div className="kw-choices">
							{ [
								[ 'confirmed', __( 'Confirmed', 'kwazi' ) ],
								[
									'pending',
									__(
										'Not confirmed yet (approve it later)',
										'kwazi'
									),
								],
							].map( ( [ key, label ] ) => (
								<label
									key={ key }
									className="kw-choice"
									htmlFor={ `kw-status-${ key }` }
								>
									<input
										id={ `kw-status-${ key }` }
										type="radio"
										checked={ status === key }
										onChange={ () => setStatus( key ) }
									/>
									<span>{ label }</span>
								</label>
							) ) }
						</div>
						<Check checked={ notify } onChange={ setNotify }>
							{ chosenContact?.label || creating?.first_name
								? sprintf(
										/* translators: %s: client name */
										__(
											'Email %s a confirmation with a calendar file',
											'kwazi'
										),
										chosenContact?.label ||
											creating.first_name
									)
								: __(
										'Email the client a confirmation with a calendar file',
										'kwazi'
									) }
						</Check>
					</section>
				</div>

				<aside className="kw-columns__side kw-card kw-form">
					<h2>{ __( 'Summary', 'kwazi' ) }</h2>
					<p>
						<b>
							{ service
								? service.name
								: __( 'No service yet', 'kwazi' ) }
						</b>
						{ ( start?.staff || staff ) &&
						names[ start?.staff || staff ]
							? ' · ' +
								sprintf(
									/* translators: %s: staff member */ __(
										'with %s',
										'kwazi'
									),
									names[ start?.staff || staff ]
								)
							: '' }
					</p>
					<p className="kw-muted">
						{ startsAt
							? formatDate( startsAt, {
									weekday: true,
									time: true,
								} )
							: __( 'No time yet', 'kwazi' ) }
					</p>
					<p className="kw-muted">{ LOCATION_LABELS[ type ] }</p>
					<p className="kw-muted">
						{ chosenContact?.label ||
							creating?.first_name ||
							__( 'No contact yet', 'kwazi' ) }
					</p>
					<div className="kw-actions">
						<Button onClick={ () => navigate( 'calendar' ) }>
							{ __( 'Cancel', 'kwazi' ) }
						</Button>
						<Button
							variant="primary"
							disabled={
								busy ||
								! service ||
								! startsAt ||
								( ! chosenContact && ! creating )
							}
							onClick={ book }
						>
							{ __( 'Book appointment', 'kwazi' ) }
						</Button>
					</div>
				</aside>
			</div>
		</div>
	);
}
