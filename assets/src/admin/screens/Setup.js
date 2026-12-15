/**
 * The setup guide (Fase 6d, mockups Wizard and WizardKlaar): opening hours, a first service and a
 * booking page. Sharing with Kwazi and "Powered by Kwazi" stay in Settings, off. Every step uses the same routes
 * as the rest of the app; the guide only remembers that it is done or skipped.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config, { appOn } from '../lib/config';
import { href, navigate } from '../lib/router';
import { weekForm } from '../lib/booking';
import { PagePicker } from '../components/Embed';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

const DAYS = [
	[ '1', __( 'Monday', 'kwazi' ) ],
	[ '2', __( 'Tuesday', 'kwazi' ) ],
	[ '3', __( 'Wednesday', 'kwazi' ) ],
	[ '4', __( 'Thursday', 'kwazi' ) ],
	[ '5', __( 'Friday', 'kwazi' ) ],
	[ '6', __( 'Saturday', 'kwazi' ) ],
	[ '7', __( 'Sunday', 'kwazi' ) ],
];

const EXAMPLES = [
	[ __( 'Intro call', 'kwazi' ), 30 ],
	[ __( 'Consultation', 'kwazi' ), 60 ],
	[ __( 'Appointment', 'kwazi' ), 45 ],
];

const DURATIONS = [ 15, 30, 45, 60, 90, 120 ];

/**
 * The setup guide.
 *
 * @return {Element} Screen.
 */
export default function Setup() {
	const booking = appOn( 'booking' );
	const me = config.user.id;
	const hours = useResource( booking ? `/staff/${ me }/hours` : null );
	const services = useResource( booking ? '/services' : null );
	const embed = useResource( booking ? '/booking-widget/embed' : null );
	const [ step, setStep ] = useState( booking ? 1 : 'done' );
	// Steps before the current one, or all of them at the end.
	const after = ( n ) => 'done' === step || step > n;
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	// What step 3 just placed: only that page can be the draft the end screen warns about.
	const [ placed, setPlaced ] = useState( null );

	const run = async ( work ) => {
		setBusy( true );
		setError( null );
		try {
			await work();
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	// Without Booking there are no steps: the guide is done once it is seen.
	useEffect( () => {
		if ( ! booking ) {
			api.patch( '/setup', { done: true } ).catch( () => {} );
		}
	}, [ booking ] );

	const skip = () =>
		run( async () => {
			await api.patch( '/setup', { dismissed: true } );
			navigate( 'overview' );
		} );

	const loading =
		booking && ( ! hours.data || ! services.data || ! embed.data );

	return (
		<div className="kw-screen kw-setup">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>
						{ booking
							? __( 'Get ready for your first booking', 'kwazi' )
							: __( 'Welcome to Kwazi', 'kwazi' ) }
					</h1>
					<p className="kw-muted">
						{ __(
							'A few short steps. You can change everything later.',
							'kwazi'
						) }
					</p>
				</div>
				{ 'done' !== step && (
					<div className="kw-header__actions">
						<Button
							variant="link"
							onClick={ skip }
							disabled={ busy }
						>
							{ __( 'Skip for now', 'kwazi' ) }
						</Button>
					</div>
				) }
			</header>
			<ErrorNotice error={ error } />
			{ loading && <Loading /> }
			{ ! loading && (
				<div className="kw-columns">
					<div className="kw-columns__main kw-setup__steps">
						{ booking && (
							<>
								<HoursStep
									open={ 1 === step }
									done={ after( 1 ) }
									hours={ hours.data }
									busy={ busy }
									onEdit={ () => setStep( 1 ) }
									onSave={ ( week ) =>
										run( async () => {
											await api.put(
												`/staff/${ me }/hours`,
												{ hours: week }
											);
											hours.reload();
											setStep( 2 );
										} )
									}
								/>
								<ServiceStep
									open={ 2 === step }
									done={ after( 2 ) }
									services={ services.data }
									busy={ busy }
									onEdit={ () => setStep( 2 ) }
									onSave={ ( service ) =>
										run( async () => {
											if ( service ) {
												await api.post( '/services', {
													...service,
													staff: [ me ],
												} );
												services.reload();
											}
											setStep( 3 );
										} )
									}
								/>
								<PageStep
									open={ 3 === step }
									done={ after( 3 ) }
									embed={ embed.data }
									busy={ busy }
									onEdit={ () => setStep( 3 ) }
									onSave={ ( place ) =>
										run( async () => {
											if ( place ) {
												setPlaced( await place() );
												embed.reload();
											}
											await api.patch( '/setup', {
												done: true,
											} );
											setStep( 'done' );
										} )
									}
								/>
							</>
						) }
						{ 'done' === step && (
							<Finished
								embed={ booking ? embed.data : null }
								placed={ placed }
							/>
						) }
					</div>
					<aside className="kw-columns__side">
						<section className="kw-card">
							<h2>{ __( 'About your data', 'kwazi' ) }</h2>
							<p>
								{ __(
									'Kwazi runs on your own website, so your contacts, appointments and forms stay with you. Data goes elsewhere only where you choose, such as a webhook you add later.',
									'kwazi'
								) }
							</p>
						</section>
					</aside>
				</div>
			) }
		</div>
	);
}

/**
 * A step: its number and title, a summary once done, the form while open.
 *
 * @param {Object}        props          Props.
 * @param {number}        props.number   Step number.
 * @param {string}        props.title    Title.
 * @param {boolean}       props.open     Open.
 * @param {boolean}       props.done     Done.
 * @param {string}        props.summary  Summary when done.
 * @param {?(() => void)} props.onEdit   Opens it again.
 * @param {Element}       props.children The form.
 * @return {Element} Step.
 */
function Step( { number, title, open, done, summary, onEdit, children } ) {
	return (
		<section
			className={ `kw-card kw-setup__step${ open ? ' is-open' : '' }` }
			aria-current={ open ? 'step' : undefined }
		>
			<div className="kw-setup__head">
				<span className="kw-setup__number" aria-hidden="true">
					{ done ? '✓' : number }
				</span>
				<h2>
					{ title }
					{ done && summary && (
						<span className="kw-muted"> · { summary }</span>
					) }
				</h2>
				{ done && onEdit && (
					<Button variant="link" onClick={ onEdit }>
						{ __( 'Edit', 'kwazi' ) }
					</Button>
				) }
			</div>
			{ open && <div className="kw-form">{ children }</div> }
		</section>
	);
}

/**
 * Step 1: opening hours of the current user.
 *
 * @param {Object}                  props        Props.
 * @param {boolean}                 props.open   Open.
 * @param {boolean}                 props.done   Done.
 * @param {Object}                  props.hours  Current hours.
 * @param {boolean}                 props.busy   Saving.
 * @param {() => void}              props.onEdit Opens the step.
 * @param {(hours: Object) => void} props.onSave Called with the hours to save.
 * @return {Element} Step.
 */
function HoursStep( { open, done, hours, busy, onEdit, onSave } ) {
	const [ week, setWeek ] = useState( () => weekForm( hours ) );
	const set = ( day, patch ) =>
		setWeek( ( w ) => ( { ...w, [ day ]: { ...w[ day ], ...patch } } ) );
	const on = DAYS.filter( ( [ day ] ) => week[ day ].on );
	return (
		<Step
			number={ 1 }
			title={ __( 'Opening hours', 'kwazi' ) }
			open={ open }
			done={ done }
			summary={ sprintf(
				/* translators: 1: number of days, 2: user name */
				__( '%1$d days a week · for you (%2$s)', 'kwazi' ),
				on.length,
				config.user.name
			) }
			onEdit={ onEdit }
		>
			<p className="kw-muted">
				{ __(
					'When people can book you. Team members can set their own hours later.',
					'kwazi'
				) }
			</p>
			<fieldset className="kw-hours">
				<legend className="screen-reader-text">
					{ __( 'Opening hours', 'kwazi' ) }
				</legend>
				{ DAYS.map( ( [ day, name ] ) => (
					<div key={ day } className="kw-hours__day">
						<div className="kw-hours__label">
							<Check
								checked={ week[ day ].on }
								onChange={ ( value ) =>
									set( day, { on: value } )
								}
							>
								{ name }
							</Check>
						</div>
						{ week[ day ].on && (
							<>
								<input
									type="time"
									aria-label={ sprintf(
										/* translators: %s: weekday */
										__( '%s from', 'kwazi' ),
										name
									) }
									value={ week[ day ].from }
									onChange={ ( e ) =>
										set( day, { from: e.target.value } )
									}
								/>
								<input
									type="time"
									aria-label={ sprintf(
										/* translators: %s: weekday */
										__( '%s until', 'kwazi' ),
										name
									) }
									value={ week[ day ].to }
									onChange={ ( e ) =>
										set( day, { to: e.target.value } )
									}
								/>
							</>
						) }
					</div>
				) ) }
			</fieldset>
			<div className="kw-actions">
				<Button
					variant="primary"
					disabled={ busy || ! on.length }
					onClick={ () =>
						onSave(
							Object.fromEntries(
								on.map( ( [ day ] ) => [
									day,
									[ [ week[ day ].from, week[ day ].to ] ],
								] )
							)
						)
					}
				>
					{ __( 'Next: what can people book?', 'kwazi' ) }
				</Button>
			</div>
		</Step>
	);
}

/**
 * Step 2: a first service, unless there is one.
 *
 * @param {Object}                     props          Props.
 * @param {boolean}                    props.open     Open.
 * @param {boolean}                    props.done     Done.
 * @param {Array}                      props.services Services.
 * @param {boolean}                    props.busy     Saving.
 * @param {() => void}                 props.onEdit   Opens the step.
 * @param {(service: ?Object) => void} props.onSave   Called with a new service, or null.
 * @return {Element} Step.
 */
function ServiceStep( { open, done, services, busy, onEdit, onSave } ) {
	const active = services.filter( ( s ) => ! s.archived );
	const [ name, setName ] = useState( '' );
	const [ duration, setDuration ] = useState( 60 );
	const [ price, setPrice ] = useState( '' );
	const [ review, setReview ] = useState( false );
	return (
		<Step
			number={ 2 }
			title={ __( 'What can people book?', 'kwazi' ) }
			open={ open }
			done={ done }
			summary={ active
				.map( ( s ) => `${ s.name } · ${ s.duration_min } min` )
				.join( ', ' ) }
			onEdit={ onEdit }
		>
			{ active.length > 0 && (
				<Notice status="info">
					{ sprintf(
						/* translators: %s: list of services */
						__(
							'You already offer: %s. Add one more here, or go on.',
							'kwazi'
						),
						active.map( ( s ) => s.name ).join( ', ' )
					) }
				</Notice>
			) }
			<p className="kw-muted">
				{ __( 'Start from an example, or type your own:', 'kwazi' ) }
			</p>
			<div className="kw-actions kw-actions--start">
				{ EXAMPLES.map( ( [ example, minutes ] ) => (
					<Button
						key={ example }
						onClick={ () => {
							setName( example );
							setDuration( minutes );
						} }
					>
						{ sprintf(
							/* translators: 1: service, 2: minutes */
							__( '%1$s · %2$d min', 'kwazi' ),
							example,
							minutes
						) }
					</Button>
				) ) }
			</div>
			<div className="kw-grid">
				<Field label={ __( 'Name', 'kwazi' ) }>
					<input
						type="text"
						value={ name }
						onChange={ ( e ) => setName( e.target.value ) }
					/>
				</Field>
				<Field label={ __( 'Duration', 'kwazi' ) }>
					<select
						value={ duration }
						onChange={ ( e ) =>
							setDuration( Number( e.target.value ) )
						}
					>
						{ DURATIONS.map( ( minutes ) => (
							<option key={ minutes } value={ minutes }>
								{ sprintf(
									/* translators: %d: minutes */
									__( '%d min', 'kwazi' ),
									minutes
								) }
							</option>
						) ) }
					</select>
				</Field>
				<Field
					label={ sprintf(
						/* translators: %s: currency code, e.g. EUR */
						__( 'Price in %s (optional)', 'kwazi' ),
						config.currency
					) }
				>
					<input
						type="text"
						inputMode="decimal"
						value={ price }
						onChange={ ( e ) => setPrice( e.target.value ) }
					/>
				</Field>
			</div>
			<Check checked={ review } onChange={ setReview }>
				{ __(
					'I want to approve each booking before it is confirmed',
					'kwazi'
				) }
			</Check>
			<div className="kw-actions">
				{ active.length > 0 && (
					<Button disabled={ busy } onClick={ () => onSave( null ) }>
						{ __( 'Go on without a new service', 'kwazi' ) }
					</Button>
				) }
				<Button
					variant="primary"
					disabled={ busy || '' === name.trim() }
					onClick={ () =>
						onSave( {
							name: name.trim(),
							duration_min: duration,
							price: '' === price.trim() ? null : price.trim(),
							confirmation: review ? 'review' : 'auto',
						} )
					}
				>
					{ __( 'Next: booking page', 'kwazi' ) }
				</Button>
			</div>
		</Step>
	);
}

/**
 * Step 3: where visitors book (Q4): a new published page, an existing page, or the booking page
 * on its own.
 *
 * @param {Object}                                    props        Props.
 * @param {boolean}                                   props.open   Open.
 * @param {boolean}                                   props.done   Done.
 * @param {Object}                                    props.embed  Pages with the widget and the page on its own.
 * @param {boolean}                                   props.busy   Saving.
 * @param {() => void}                                props.onEdit Opens the step.
 * @param {(place: ?(() => Promise<Object>)) => void} props.onSave Called with what places it, or null.
 * @return {Element} Step.
 */
function PageStep( { open, done, embed, busy, onEdit, onSave } ) {
	const placed = embed.used_on.length > 0 || null !== embed.booking_page;
	// Without the WordPress right to edit pages (a Kwazi admin) only the page on its own works.
	const [ mode, setMode ] = useState( config.can.pages ? 'new' : 'own' );
	const [ title, setTitle ] = useState(
		__( 'Book an appointment', 'kwazi' )
	);
	const [ page, setPage ] = useState( null );
	const where = embed.used_on[ 0 ]?.url || embed.booking_page || '';
	const choices = [
		config.can.pages && [
			'new',
			__( 'A new page', 'kwazi' ),
			__(
				'Published right away, with the booking calendar on it.',
				'kwazi'
			),
		],
		config.can.pages && [
			'existing',
			__( 'A page I choose', 'kwazi' ),
			__(
				'The booking calendar is added at the bottom. WordPress keeps the old version, so you can undo it.',
				'kwazi'
			),
		],
		[
			'own',
			__( 'A separate booking page', 'kwazi' ),
			__(
				'A simple page with only the booking calendar and your logo. Your website doesn’t change.',
				'kwazi'
			),
		],
	].filter( Boolean );
	const place = () => {
		if ( 'own' === mode ) {
			return api.patch( '/settings/portal', { booking_page: true } );
		}
		return api.post( '/booking-widget/embed-in-page', {
			...( 'new' === mode
				? { new_page_title: title, publish: true }
				: { page_id: page.id } ),
		} );
	};
	return (
		<Step
			number={ 3 }
			title={ __( 'Booking page', 'kwazi' ) }
			open={ open }
			done={ done }
			summary={ where }
			onEdit={ onEdit }
		>
			{ placed ? (
				<>
					<Notice status="success">
						{ __( 'Visitors can already book online.', 'kwazi' ) }{ ' ' }
						{ where && <a href={ where }>{ where }</a> }
					</Notice>
					<div className="kw-actions">
						<Button
							variant="primary"
							disabled={ busy }
							onClick={ () => onSave( null ) }
						>
							{ __( 'Finish setup', 'kwazi' ) }
						</Button>
					</div>
				</>
			) : (
				<>
					<div className="kw-choices">
						{ choices.map( ( [ value, label, hint ] ) => (
							<label
								key={ value }
								className="kw-choice"
								htmlFor={ `kw-setup-page-${ value }` }
							>
								<input
									id={ `kw-setup-page-${ value }` }
									type="radio"
									name="kw-setup-page"
									checked={ mode === value }
									onChange={ () => setMode( value ) }
								/>
								<span>
									{ label }
									<span className="kw-muted">{ hint }</span>
								</span>
							</label>
						) ) }
					</div>
					{ 'new' === mode && (
						<Field label={ __( 'Page title', 'kwazi' ) }>
							<input
								type="text"
								value={ title }
								onChange={ ( e ) => setTitle( e.target.value ) }
							/>
						</Field>
					) }
					{ 'existing' === mode && (
						<PagePicker page={ page } onChange={ setPage } />
					) }
					<div className="kw-actions">
						<Button
							variant="primary"
							disabled={
								busy ||
								( 'new' === mode && '' === title.trim() ) ||
								( 'existing' === mode && ! page )
							}
							onClick={ () => onSave( place ) }
						>
							{ __( 'Finish setup', 'kwazi' ) }
						</Button>
					</div>
				</>
			) }
		</Step>
	);
}

/**
 * The end: where visitors book and what to do next.
 *
 * @param {Object}  props        Props.
 * @param {?Object} props.embed  Pages with the widget, without Booking null.
 * @param {?Object} props.placed What step 3 placed in this session, or null.
 * @return {Element} Summary.
 */
function Finished( { embed, placed } ) {
	// The business email starts as the email of the site and clients see it: show it once.
	const general = useResource( '/settings/general' );
	// A draft is not a booking page for visitors; the warning is only about the page step 3 created.
	const live = embed?.used_on.find( ( p ) => 'publish' === p.status );
	const where = live?.url || embed?.booking_page || '';
	const draft =
		placed?.created && 'publish' !== placed.status ? placed : null;
	return (
		<section className="kw-card kw-form">
			<h2>{ __( 'You are all set', 'kwazi' ) }</h2>
			{ where && (
				<Notice status="success">
					{ __( 'Your booking page:', 'kwazi' ) }{ ' ' }
					<a href={ where }>{ where }</a>
				</Notice>
			) }
			{ draft && (
				<Notice status="warning">
					{ __(
						'The page is saved as a draft, because you can’t publish pages. Ask someone who can to publish it.',
						'kwazi'
					) }{ ' ' }
					{ draft.edit_url && (
						<a href={ draft.edit_url }>
							{ __( 'Open the page in the editor', 'kwazi' ) }
						</a>
					) }
				</Notice>
			) }
			<ul className="kw-plain-list">
				{ general.data && ! general.data.reply_to && (
					<li>
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'Add the email address of your business: clients reply to it, and their calendar invitations come from it.',
								'kwazi'
							) }{ ' ' }
							<a href={ href( 'settings/general' ) }>
								{ __( 'Add it', 'kwazi' ) }
							</a>
						</Notice>
					</li>
				) }
				{ general.data?.reply_to && (
					<li>
						{ sprintf(
							/* translators: %s: email address */
							__(
								'Clients who reply to a booking email reach you at %s.',
								'kwazi'
							),
							general.data.reply_to
						) }{ ' ' }
						<a href={ href( 'settings/general' ) }>
							{ __( 'Change', 'kwazi' ) }
						</a>
					</li>
				) }
				{ where && (
					<li>
						{ __(
							'Make a test booking to see the emails your clients get.',
							'kwazi'
						) }
					</li>
				) }
				<li>
					<a href={ href( 'services/team' ) }>
						{ __( 'Add your team', 'kwazi' ) }
					</a>
				</li>
				{ appOn( 'forms' ) && (
					<li>
						<a href={ href( 'forms/new' ) }>
							{ __( 'Build a contact form', 'kwazi' ) }
						</a>
					</li>
				) }
				<li>
					<a href={ href( 'overview' ) }>
						{ __( 'Go to the overview', 'kwazi' ) }
					</a>
				</li>
			</ul>
		</section>
	);
}
