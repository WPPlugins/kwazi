/**
 * Services & team (mockups 18, 19): what can be booked, and who works when.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { href, navigate } from '../lib/router';
import config, { appOn } from '../lib/config';
import {
	ADVANCE_OPTIONS,
	BUFFERS,
	DURATIONS,
	LOCATION_LABELS,
	NOTICE_OPTIONS,
	bookingForms,
	durationLabel,
	noticeLabel,
	serviceSummary,
} from '../lib/booking';
import TeamTab from '../components/TeamTab';
import WebsiteTab from '../components/WebsiteTab';
import {
	Button,
	Check,
	EmptyState,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

/**
 * How online bookings of a service are confirmed, or that it is archived.
 *
 * @param {Object} service Service.
 * @return {string} Label.
 */
function modeLabel( service ) {
	if ( service.archived ) {
		return __( 'Archived', 'kwazi' );
	}
	return 'review' === service.confirmation
		? __( 'You approve first', 'kwazi' )
		: __( 'Confirmed right away', 'kwazi' );
}

/**
 * A blank service for "+ New service".
 *
 * @return {Object} Draft.
 */
function blankService() {
	return {
		name: '',
		description: '',
		duration_min: 30,
		buffer_before: 0,
		buffer_after: 0,
		price: '',
		location_type: 'in_person',
		location_details: '',
		confirmation: 'auto',
		bookable_online: true,
		min_notice_min: null,
		max_advance_days: null,
		form_id: null,
		staff: [],
	};
}

/**
 * Services & team screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id "team" or "website" for those tabs.
 * @return {Element} Screen.
 */
export default function ServicesTeam( { id } ) {
	// Without Booking only the team is left (B87): no services, hours or website tab.
	const booking = appOn( 'booking' );
	let tab = [ 'team', 'website' ].includes( id ) ? id : 'services';
	if ( ! booking ) {
		tab = 'team';
	}
	const services = useResource(
		booking ? '/services' : null,
		booking ? { include_archived: true } : {}
	);
	const team = useResource( '/team' );
	const ready = ( ! booking || services.data ) && team.data;
	const names = Object.fromEntries(
		( team.data || [] ).map( ( member ) => [ member.id, member.name ] )
	);
	// The header holds the actions of the open tab (mockups), so their state lives here.
	const [ service, setService ] = useState( null );
	const [ dialog, setDialog ] = useState( null );
	const count = ( label, list ) =>
		list ? `${ label } (${ list.length })` : label;

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>
						{ booking
							? sprintf(
									/* translators: %s: the word for services, e.g. Services */
									__( '%s & team', 'kwazi' ),
									config.terms.services
								)
							: __( 'Team', 'kwazi' ) }
					</h1>
				</div>
				<div className="kw-header__actions">
					{ 'services' === tab && config.can.manage && (
						<Button
							variant="primary"
							onClick={ () => setService( 'new' ) }
						>
							{ __( '+ New service', 'kwazi' ) }
						</Button>
					) }
					{ 'team' === tab && booking && (
						<Button onClick={ () => setDialog( 'closures' ) }>
							{ __( 'Closed days', 'kwazi' ) }
						</Button>
					) }
					{ 'team' === tab && config.can.invite && (
						<Button
							variant="primary"
							onClick={ () => setDialog( 'invite' ) }
						>
							{ __( '+ Invite team member', 'kwazi' ) }
						</Button>
					) }
				</div>
			</header>
			{ booking && (
				<div
					className="kw-tabs"
					role="tablist"
					aria-label={ __( 'Services and team', 'kwazi' ) }
				>
					<a
						role="tab"
						aria-selected={ 'services' === tab }
						className={ 'services' === tab ? 'is-active' : '' }
						href={ href( 'services' ) }
					>
						{ count(
							__( 'Services', 'kwazi' ),
							services.data?.filter( ( s ) => ! s.archived )
						) }
					</a>
					<a
						role="tab"
						aria-selected={ 'team' === tab }
						className={ 'team' === tab ? 'is-active' : '' }
						href={ href( 'services/team' ) }
					>
						{ count( __( 'Team', 'kwazi' ), team.data ) }
					</a>
					<a
						role="tab"
						aria-selected={ 'website' === tab }
						className={ 'website' === tab ? 'is-active' : '' }
						href={ href( 'services/website' ) }
					>
						{ __( 'Website', 'kwazi' ) }
					</a>
				</div>
			) }
			<ErrorNotice error={ services.error || team.error } />
			{ ! ready && ! services.error && ! team.error && <Loading /> }
			{ ready && 'services' === tab && (
				<ServicesTab
					services={ services.data }
					names={ names }
					reload={ services.reload }
					chosen={ service }
					choose={ setService }
				/>
			) }
			{ ready && 'team' === tab && (
				<TeamTab
					services={ services.data || [] }
					dialog={ dialog }
					setDialog={ setDialog }
				/>
			) }
			{ ready && 'website' === tab && (
				<WebsiteTab services={ services.data } names={ names } />
			) }
		</div>
	);
}

/**
 * List of services and the editor of the selected one.
 *
 * @param {Object}           props          Props.
 * @param {Array}            props.services Services, archived ones included.
 * @param {Object}           props.names    Staff names by user id.
 * @param {Function}         props.reload   Reloads the services.
 * @param {?(number|string)} props.chosen   Id of the open service, "new", or null for none.
 * @param {Function}         props.choose   Opens a service.
 * @return {Element} Tab.
 */
function ServicesTab( { services, names, reload, chosen, choose } ) {
	const widget = useResource( '/booking-widget/embed' );
	const online = services.some(
		( s ) => ! s.archived && s.bookable_online && s.staff.length
	);
	// Nothing opens by itself: choose a service first (Boyd, 2026-10-18).
	const selected = chosen;
	const setSelected = choose;
	const [ showArchived, setShowArchived ] = useState( false );
	const [ justSaved, setJustSaved ] = useState( null );
	const visible = services.filter( ( s ) => showArchived || ! s.archived );
	const current =
		'new' === selected
			? null
			: services.find( ( s ) => s.id === selected ) || null;

	return (
		<>
			{ online &&
				widget.data &&
				! widget.data.used_on.length &&
				! widget.data.booking_page && (
					<Notice status="warning">
						{ __(
							'Visitors can’t book online yet: add the booking calendar to a page of your website first.',
							'kwazi'
						) }{ ' ' }
						<a href={ href( 'services/website' ) }>
							{ __( 'Add booking to your website', 'kwazi' ) }
						</a>
					</Notice>
				) }
			<div className="kw-columns kw-inbox">
				<div className="kw-columns__side">
					{ visible.length ? (
						<ul className="kw-inbox__list">
							{ visible.map( ( service ) => (
								<li key={ service.id }>
									<button
										type="button"
										className={
											selected === service.id
												? 'is-selected'
												: ''
										}
										aria-pressed={ selected === service.id }
										onClick={ () =>
											setSelected( service.id )
										}
									>
										<span className="kw-inbox__top">
											<b>{ service.name }</b>
											<span>
												{ modeLabel( service ) }
											</span>
										</span>
										<span className="kw-muted">
											{ serviceSummary(
												service,
												names,
												config.currency
											) }
										</span>
									</button>
								</li>
							) ) }
						</ul>
					) : (
						<p className="kw-muted">
							{ __( 'No services yet.', 'kwazi' ) }
						</p>
					) }
					<Check
						checked={ showArchived }
						onChange={ setShowArchived }
					>
						{ __( 'Show archived services', 'kwazi' ) }
					</Check>
				</div>
				<div className="kw-columns__main">
					{ null === selected && (
						<EmptyState
							title={
								services.length
									? __( 'Choose a service', 'kwazi' )
									: __( 'Create your first service', 'kwazi' )
							}
						>
							<p className="kw-muted">
								{ services.length
									? __(
											'Pick a service on the left to see or change it.',
											'kwazi'
										)
									: __(
											'A service is what people can book, for example an intake meeting of 30 minutes. Set its length, price, place and who does it.',
											'kwazi'
										) }
							</p>
							{ ! services.length && config.can.manage && (
								<Button
									variant="primary"
									onClick={ () => setSelected( 'new' ) }
								>
									{ __(
										'Create your first service',
										'kwazi'
									) }
								</Button>
							) }
						</EmptyState>
					) }
					{ /* A just created service opens once the reloaded list has it, never with an empty draft. */ }
					{ null !== selected && 'new' !== selected && ! current && (
						<Loading />
					) }
					{ ( 'new' === selected || current ) && (
						<ServiceEditor
							key={ current ? current.id : 'new' }
							service={ current }
							names={ names }
							justSaved={
								null !== current && justSaved === current.id
							}
							onSaved={ ( saved ) => {
								reload();
								setJustSaved( saved.id );
								setSelected( saved.id );
							} }
						/>
					) }
				</div>
			</div>
		</>
	);
}

/**
 * Editor of one service; read-only for people who may not manage services.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.service   Service, or null for a new one.
 * @param {Object}   props.names     Staff names by user id.
 * @param {boolean}  props.justSaved Show "saved" (after creating, the editor opens anew).
 * @param {Function} props.onSaved   Called with the saved service.
 * @return {Element} Editor.
 */
function ServiceEditor( { service, names, justSaved, onSaved } ) {
	const [ draft, setDraft ] = useState( () =>
		service ? { ...service, price: service.price ?? '' } : blankService()
	);
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( justSaved );
	const [ busy, setBusy ] = useState( false );
	const editable = config.can.manage;
	const forms = useResource( editable && appOn( 'forms' ) ? '/forms' : null );
	// A new service starts with the default mode of Settings → Booking.
	const settings = useResource( service ? null : '/settings/booking' );
	const startMode = settings.data?.default_confirmation;
	useEffect( () => {
		if ( startMode ) {
			setDraft( ( d ) => ( { ...d, confirmation: startMode } ) );
		}
	}, [ startMode ] );
	const set = ( patch ) => {
		setSaved( false );
		setDraft( ( d ) => ( { ...d, ...patch } ) );
	};
	useEffect( () => setErrors( {} ), [ service?.id ] );

	const send = async ( data ) => {
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			const result = service
				? await api.patch( `/services/${ service.id }`, data )
				: await api.post( '/services', data );
			setSaved( true );
			onSaved( result );
			setBusy( false );
			return result;
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
		return null;
	};
	const payload = () => ( {
		name: draft.name,
		description: draft.description,
		duration_min: Number( draft.duration_min ),
		buffer_before: Number( draft.buffer_before ),
		buffer_after: Number( draft.buffer_after ),
		price: '' === draft.price ? null : String( draft.price ),
		location_type: draft.location_type,
		location_details: draft.location_details,
		confirmation: draft.confirmation,
		bookable_online: draft.bookable_online,
		min_notice_min: draft.min_notice_min,
		max_advance_days: draft.max_advance_days,
		form_id: draft.form_id,
		staff: draft.staff,
	} );
	const save = ( event ) => {
		event.preventDefault();
		send( payload() );
	};
	// "+ New form…": save the service (nothing typed is lost), make a form from the booking template
	// (so it asks for an email address), link it, then open it in the form builder.
	const newForm = async () => {
		const result = await send( payload() );
		if ( ! result ) {
			return;
		}
		setBusy( true );
		try {
			const form = await api.post( '/forms', {
				template: 'booking',
				status: 'publish',
				name: sprintf(
					/* translators: %s: service name */
					__( 'Booking details – %s', 'kwazi' ),
					result.name
				),
			} );
			await api.patch( `/services/${ result.id }`, { form_id: form.id } );
			navigate( `forms/${ form.id }` );
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};
	const select = ( value ) => ( '' === value ? null : Number( value ) );

	return (
		<form className="kw-card kw-form" onSubmit={ save }>
			<h2>{ service ? service.name : __( 'New service', 'kwazi' ) }</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Service saved.', 'kwazi' ) }
				</Notice>
			) }
			{ error && ! Object.keys( errors ).length && (
				<ErrorNotice error={ error } />
			) }
			<fieldset disabled={ ! editable || busy } className="kw-form">
				<div className="kw-grid">
					<Field
						label={ __( 'Name', 'kwazi' ) }
						error={ errors.name }
					>
						<input
							type="text"
							required
							maxLength="190"
							value={ draft.name }
							onChange={ ( e ) =>
								set( { name: e.target.value } )
							}
						/>
					</Field>
					<Field
						label={ sprintf(
							/* translators: %s: currency code, e.g. EUR */
							__( 'Price in %s (optional)', 'kwazi' ),
							config.currency
						) }
						error={ errors.price }
						help={ __(
							'Only shown to visitors, for example 45.00. Kwazi doesn’t take payments.',
							'kwazi'
						) }
					>
						<input
							type="text"
							inputMode="decimal"
							value={ draft.price }
							onChange={ ( e ) =>
								set( { price: e.target.value } )
							}
						/>
					</Field>
				</div>
				<Field
					label={ __( 'Description shown when booking', 'kwazi' ) }
					error={ errors.description }
				>
					<textarea
						rows="3"
						maxLength="2000"
						value={ draft.description }
						onChange={ ( e ) =>
							set( { description: e.target.value } )
						}
					/>
				</Field>
				<fieldset className="kw-choices">
					<legend>{ __( 'Location', 'kwazi' ) }</legend>
					{ Object.entries( LOCATION_LABELS ).map(
						( [ value, label ] ) => (
							<label
								className="kw-choice"
								key={ value }
								htmlFor={ `kw-location-${ value }` }
							>
								<input
									id={ `kw-location-${ value }` }
									type="radio"
									name="location_type"
									value={ value }
									checked={ draft.location_type === value }
									onChange={ () =>
										set( { location_type: value } )
									}
								/>
								<span>
									{ label }
									{ 'client' === value && (
										<span className="kw-muted">
											{ ' ' }
											{ __(
												'(the client gives an address when booking)',
												'kwazi'
											) }
										</span>
									) }
									{ 'online' === value && (
										<span className="kw-muted">
											{ ' ' }
											{ __(
												'(uses the team member’s video call link, set under Team)',
												'kwazi'
											) }
										</span>
									) }
								</span>
							</label>
						)
					) }
				</fieldset>
				{ 'in_person' === draft.location_type && (
					<Field
						label={ __( 'Address', 'kwazi' ) }
						error={ errors.location_details }
					>
						<input
							type="text"
							maxLength="255"
							value={ draft.location_details }
							onChange={ ( e ) =>
								set( { location_details: e.target.value } )
							}
						/>
					</Field>
				) }
				<div className="kw-grid">
					{ [
						[
							'duration_min',
							__( 'Duration', 'kwazi' ),
							DURATIONS,
						],
						[
							'buffer_before',
							__( 'Free time before', 'kwazi' ),
							BUFFERS,
						],
						[
							'buffer_after',
							__( 'Free time after', 'kwazi' ),
							BUFFERS,
						],
					].map( ( [ key, label, options ] ) => (
						<Field
							key={ key }
							label={ label }
							error={ errors[ key ] }
						>
							<select
								value={ draft[ key ] }
								onChange={ ( e ) =>
									set( { [ key ]: Number( e.target.value ) } )
								}
							>
								{ [ ...new Set( [ ...options, draft[ key ] ] ) ]
									.sort( ( a, b ) => a - b )
									.map( ( minutes ) => (
										<option
											key={ minutes }
											value={ minutes }
										>
											{ durationLabel( minutes ) }
										</option>
									) ) }
							</select>
						</Field>
					) ) }
				</div>
				<fieldset className="kw-choices">
					<legend>
						{ __( 'When someone books online', 'kwazi' ) }
					</legend>
					{ [
						[ 'auto', __( 'Confirm automatically', 'kwazi' ) ],
						[
							'review',
							__( 'I approve each booking first', 'kwazi' ),
						],
					].map( ( [ value, label ] ) => (
						<label
							className="kw-choice"
							key={ value }
							htmlFor={ `kw-confirmation-${ value }` }
						>
							<input
								id={ `kw-confirmation-${ value }` }
								type="radio"
								name="confirmation"
								value={ value }
								checked={ draft.confirmation === value }
								onChange={ () =>
									set( { confirmation: value } )
								}
							/>
							<span>{ label }</span>
						</label>
					) ) }
				</fieldset>
				<fieldset className="kw-choices">
					<legend>
						{ __( 'Who offers this service', 'kwazi' ) }
					</legend>
					{ Object.entries( names ).map( ( [ userId, name ] ) => (
						<Check
							key={ userId }
							checked={ draft.staff.includes( Number( userId ) ) }
							onChange={ ( on ) =>
								set( {
									staff: on
										? [ ...draft.staff, Number( userId ) ]
										: draft.staff.filter(
												( s ) => s !== Number( userId )
											),
								} )
							}
						>
							{ name }
						</Check>
					) ) }
					{ errors.staff && (
						<span className="kw-field__error">
							{ __(
								'Choose team members who have access to Kwazi.',
								'kwazi'
							) }
						</span>
					) }
				</fieldset>
				<div className="kw-grid">
					<Field
						label={ __( 'Book at least', 'kwazi' ) }
						error={ errors.min_notice_min }
					>
						<select
							value={ draft.min_notice_min ?? '' }
							onChange={ ( e ) =>
								set( {
									min_notice_min: select( e.target.value ),
								} )
							}
						>
							{ NOTICE_OPTIONS.map( ( minutes ) => (
								<option
									key={ String( minutes ) }
									value={ minutes ?? '' }
								>
									{ noticeLabel( minutes ) }
								</option>
							) ) }
						</select>
					</Field>
					<Field
						label={ __( 'Book at most', 'kwazi' ) }
						error={ errors.max_advance_days }
					>
						<select
							value={ draft.max_advance_days ?? '' }
							onChange={ ( e ) =>
								set( {
									max_advance_days: select( e.target.value ),
								} )
							}
						>
							{ ADVANCE_OPTIONS.map( ( days ) => (
								<option
									key={ String( days ) }
									value={ days ?? '' }
								>
									{ null === days
										? __(
												'Same as the general setting',
												'kwazi'
											)
										: sprintf(
												/* translators: %d: number of days */
												__( '%d days ahead', 'kwazi' ),
												days
											) }
								</option>
							) ) }
						</select>
					</Field>
				</div>
				<Check
					checked={ draft.bookable_online }
					onChange={ ( on ) => set( { bookable_online: on } ) }
				>
					{ __( 'Bookable online', 'kwazi' ) }
				</Check>
				{ editable && appOn( 'forms' ) && (
					<Field
						label={ __( 'Form for the client’s details', 'kwazi' ) }
						error={ errors.form_id }
						help={ __(
							'What visitors fill in after choosing a time. It must ask for an email address.',
							'kwazi'
						) }
					>
						<select
							value={ draft.form_id ?? '' }
							onChange={ ( e ) =>
								'new' === e.target.value
									? newForm()
									: set( {
											form_id: select( e.target.value ),
										} )
							}
						>
							<option value="">
								{ __( 'Same as the general setting', 'kwazi' ) }
							</option>
							{ bookingForms( forms.data, draft.form_id ).map(
								( form ) => (
									<option key={ form.id } value={ form.id }>
										{ form.name }
									</option>
								)
							) }
							{ config.can.forms && (
								<option value="new">
									{ __(
										'+ New form (saves this service first)',
										'kwazi'
									) }
								</option>
							) }
						</select>
					</Field>
				) }
			</fieldset>
			{ editable && (
				<div className="kw-actions">
					{ service && (
						<Button
							disabled={ busy }
							onClick={ () =>
								send( { archived: ! service.archived } )
							}
						>
							{ service.archived
								? __( 'Restore service', 'kwazi' )
								: __( 'Archive service', 'kwazi' ) }
						</Button>
					) }
					<Button variant="primary" type="submit" disabled={ busy }>
						{ __( 'Save service', 'kwazi' ) }
					</Button>
				</div>
			) }
		</form>
	);
}
