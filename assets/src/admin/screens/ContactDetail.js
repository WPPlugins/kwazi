/**
 * Contact detail (mockup 4): details, organizations, custom fields and the timeline with notes.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { contactName, formatDate, safeUrl, formatNumber } from '../lib/format';
import { href, navigate } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import config, { appOn } from '../lib/config';
import Timeline, { useTimeline } from '../components/Timeline';
import MergeDialog from '../components/MergeDialog';
import MarketingCard from '../components/MarketingCard';
import { fieldText } from '../components/FieldInput';
import { splitAppointments } from '../lib/calendar';
import { latestPerPurpose } from '../lib/consents';
import { touchLabel } from '../lib/attribution';
import { APPOINTMENT_STATUS, LOCATION_LABELS } from '../lib/booking';
import { submissionPath, submissionResult } from '../lib/forms';
import { openInCalendar } from './Calendar';
import {
	Avatar,
	Button,
	ButtonLink,
	ConfirmDialog,
	ErrorNotice,
	Loading,
	MoreMenu,
	Notice,
	StatusPill,
	Tag,
} from '../components/ui';

/**
 * Contact detail screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Contact id.
 * @return {Element} Screen.
 */
export default function ContactDetail( { id } ) {
	const { teamNames, setFlash } = useApp();
	const contact = useResource( `/contacts/${ id }` );
	const organizations = useResource( `/contacts/${ id }/organizations` );
	const consents = useResource( `/contacts/${ id }/consents` );
	const appointments = useResource(
		appOn( 'booking' ) ? '/appointments' : null,
		{
			contact: id,
		}
	);
	const submissions = useResource( appOn( 'forms' ) ? '/submissions' : null, {
		contact: id,
		per_page: 100,
	} );
	const [ tab, setTab ] = useState( 'timeline' );
	const fields = useResource( '/fields', { entity: 'contact' } );
	const groups = useResource( '/field-groups', { entity: 'contact' } );
	const timeline = useTimeline( `/contacts/${ id }/activities` );
	const [ note, setNote ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ confirm, setConfirm ] = useState( false );
	const [ merging, setMerging ] = useState( false );
	const [ message, setMessage ] = useFlash();

	if ( contact.error ) {
		return (
			<div className="kw-screen">
				<a className="kw-back" href={ href( 'contacts' ) }>
					{ __( '← All contacts', 'kwazi' ) }
				</a>
				<ErrorNotice error={ contact.error } />
			</div>
		);
	}
	if ( ! contact.data ) {
		return <Loading />;
	}

	const c = contact.data;
	const name = contactName( c );
	const canBook = config.can.bookings && appOn( 'booking' );
	const time = {
		locale: document.documentElement.lang || undefined,
		timeZone: config.timeZone,
	};
	const labels = Object.fromEntries(
		( fields.data || [] ).map( ( f ) => [ f.key, f.label ] )
	);
	const sections = [
		...( groups.data || [] ).map( ( group ) => ( {
			label: group.label,
			fields: ( fields.data || [] ).filter(
				( f ) => f.group === group.id
			),
		} ) ),
		{
			label: __( 'Other fields', 'kwazi' ),
			fields: ( fields.data || [] ).filter( ( f ) => ! f.group ),
		},
	].filter( ( section ) => section.fields.length );

	const saveNote = async ( e ) => {
		e.preventDefault();
		setSaving( true );
		setError( null );
		try {
			timeline.prepend(
				await api.post( `/contacts/${ id }/notes`, { body: note } )
			);
			setNote( '' );
		} catch ( err ) {
			setError( err );
		}
		setSaving( false );
	};

	const remove = async () => {
		try {
			await api.del( `/contacts/${ id }` );
			setFlash(
				sprintf(
					/* translators: %s: name of a contact or organization */ __(
						'%s was moved to the trash.',
						'kwazi'
					),
					name
				)
			);
			navigate( 'contacts' );
		} catch ( err ) {
			setError( err );
			setConfirm( false );
		}
	};

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'contacts' ) }>
				{ __( '← All contacts', 'kwazi' ) }
			</a>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ error } />

			<header className="kw-header">
				<Avatar name={ name } size="large" />
				<div className="kw-header__text">
					<h1>{ name }</h1>
					<div className="kw-meta">
						<StatusPill status={ c.status } />
						{ c.tags.map( ( tag ) => (
							<Tag key={ tag }>{ tag }</Tag>
						) ) }
						<span className="kw-muted">
							{ [
								c.owner_user_id &&
									sprintf(
										/* translators: %s: owner name */
										__( 'Owner: %s', 'kwazi' ),
										teamNames[ c.owner_user_id ] ||
											'#' + c.owner_user_id
									),
								c.source &&
									sprintf(
										/* translators: %s: where the contact came from */
										__( 'Source: %s', 'kwazi' ),
										c.source
									),
							]
								.filter( Boolean )
								.join( ' · ' ) }
						</span>
					</div>
				</div>
				<div className="kw-header__actions">
					{ c.email && (
						<ButtonLink href={ `mailto:${ c.email }` }>
							{ __( 'Send email', 'kwazi' ) }
						</ButtonLink>
					) }
					{ config.can.edit && (
						<ButtonLink
							variant={ canBook ? 'secondary' : 'primary' }
							href={ href( `contacts/${ id }/edit` ) }
						>
							{ __( 'Edit', 'kwazi' ) }
						</ButtonLink>
					) }
					{ canBook && (
						<ButtonLink
							variant="primary"
							href={ href( `calendar/new/${ id }` ) }
						>
							{ __( 'Book appointment', 'kwazi' ) }
						</ButtonLink>
					) }
					{ config.can.delete && (
						<MoreMenu
							actions={ [
								{
									title: __(
										'Merge with another contact…',
										'kwazi'
									),
									onClick: () => setMerging( true ),
								},
								{
									title: __( 'Move to the trash', 'kwazi' ),
									onClick: () => setConfirm( true ),
								},
							] }
						/>
					) }
				</div>
			</header>

			{ merging && (
				<MergeDialog
					entity="contacts"
					keep={ { id, label: name, hint: c.email || c.phone } }
					onCancel={ () => setMerging( false ) }
					onMerged={ ( kept, other ) => {
						setMerging( false );
						setMessage(
							sprintf(
								/* translators: %s: name of the contact that was merged into this one */
								__(
									'%s was merged into this contact.',
									'kwazi'
								),
								other.label
							)
						);
						contact.reload();
						organizations.reload();
						timeline.reload();
					} }
				/>
			) }

			{ confirm && (
				<ConfirmDialog
					title={ __( 'Move to the trash?', 'kwazi' ) }
					message={ sprintf(
						/* translators: %s: contact name */
						__(
							'%s will be moved to the trash. You can restore the contact for 30 days.',
							'kwazi'
						),
						name
					) }
					confirm={ __( 'Move to trash', 'kwazi' ) }
					onCancel={ () => setConfirm( false ) }
					onConfirm={ remove }
				/>
			) }

			<div className="kw-columns">
				<div className="kw-columns__side">
					<section className="kw-card">
						<h2>{ __( 'Details', 'kwazi' ) }</h2>
						<dl className="kw-details">
							<dt>{ __( 'Email', 'kwazi' ) }</dt>
							<dd>
								{ c.email ? (
									<a href={ `mailto:${ c.email }` }>
										{ c.email }
									</a>
								) : (
									'—'
								) }
							</dd>
							<dt>{ __( 'Phone', 'kwazi' ) }</dt>
							<dd>
								{ c.phone ? (
									<a
										href={ `tel:${ c.phone.replace( /[^0-9+]/g, '' ) }` }
									>
										{ c.phone }
									</a>
								) : (
									'—'
								) }
							</dd>
							<dt>{ __( 'Organization', 'kwazi' ) }</dt>
							<dd>
								{ ( organizations.data || [] ).length
									? organizations.data.map( ( link ) => (
											<div key={ link.organization.id }>
												<a
													href={ href(
														`organizations/${ link.organization.id }`
													) }
												>
													{ link.organization.name }
												</a>
												{ link.role && (
													<span className="kw-muted">
														{ ' ' }
														· { link.role }
													</span>
												) }
											</div>
										) )
									: '—' }
							</dd>
							<dt>{ __( 'Created', 'kwazi' ) }</dt>
							<dd>{ formatDate( c.created_at, time ) }</dd>
						</dl>
					</section>
					<OrganizationCard links={ organizations.data || [] } />
					<ConsentCard
						consents={ consents.data || [] }
						time={ time }
					/>
					<OriginCard attribution={ c.attribution } time={ time } />
					<MarketingCard
						contact={ c }
						onChange={ () => {
							contact.reload();
							timeline.reload();
						} }
					/>
					{ sections.map( ( section ) => (
						<section key={ section.label } className="kw-card">
							<h2>{ section.label }</h2>
							<dl className="kw-details">
								{ section.fields.map( ( field ) => [
									<dt key={ `${ field.key }-t` }>
										{ field.label }
									</dt>,
									<dd key={ `${ field.key }-d` }>
										{ fieldText(
											field,
											c.fields[ field.key ]
										) }
									</dd>,
								] ) }
							</dl>
						</section>
					) ) }
				</div>

				<section className="kw-card kw-columns__main">
					<div
						className="kw-tabs"
						role="tablist"
						aria-label={ __( 'History of the contact', 'kwazi' ) }
					>
						{ [
							[ 'timeline', __( 'Timeline', 'kwazi' ), null ],
							appOn( 'booking' ) && [
								'appointments',
								__( 'Appointments', 'kwazi' ),
								appointments.data?.items.length,
							],
							appOn( 'forms' ) && [
								'submissions',
								__( 'Submissions', 'kwazi' ),
								submissions.data?.total,
							],
						]
							.filter( Boolean )
							.map( ( [ key, label, count ] ) => (
								<button
									key={ key }
									type="button"
									role="tab"
									aria-selected={ tab === key }
									className={ tab === key ? 'is-active' : '' }
									onClick={ () => setTab( key ) }
								>
									{ undefined === count || null === count
										? label
										: `${ label } (${ count })` }
								</button>
							) ) }
					</div>
					{ 'appointments' === tab && (
						<ContactAppointments resource={ appointments } />
					) }
					{ 'submissions' === tab && (
						<ContactSubmissions resource={ submissions } />
					) }
					{ 'timeline' === tab && config.can.edit && (
						<form className="kw-note" onSubmit={ saveNote }>
							<label
								className="screen-reader-text"
								htmlFor="kw-note"
							>
								{ __( 'Add a note', 'kwazi' ) }
							</label>
							<textarea
								id="kw-note"
								value={ note }
								placeholder={ __( 'Add a note…', 'kwazi' ) }
								onChange={ ( e ) => setNote( e.target.value ) }
							/>
							<div className="kw-note__actions">
								<Button
									type="submit"
									variant="primary"
									disabled={ saving || ! note.trim() }
								>
									{ __( 'Save note', 'kwazi' ) }
								</Button>
							</div>
						</form>
					) }
					{ 'timeline' === tab && (
						<Timeline
							timeline={ timeline }
							labels={ labels }
							contact={ c }
							onChanged={ () => {
								contact.reload();
								timeline.reload();
							} }
						/>
					) }
				</section>
			</div>
		</div>
	);
}

/**
 * The main organization of the contact (mockup 4): VAT number, address, website and how many
 * people are linked to it.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.links Organization links of the contact.
 * @return {Element|null} Card.
 */
function OrganizationCard( { links } ) {
	const main = ( links.find( ( l ) => l.is_primary ) || links[ 0 ] )
		?.organization;
	if ( ! main ) {
		return null;
	}
	const address = [
		main.address_line,
		[ main.postal_code, main.city ].filter( Boolean ).join( ' ' ),
		main.country,
	]
		.filter( Boolean )
		.join( ', ' );
	const website = safeUrl( main.website );
	return (
		<section className="kw-card">
			<h2>{ __( 'Organization', 'kwazi' ) }</h2>
			<p>
				<a href={ href( `organizations/${ main.id }` ) }>
					<b>{ main.name }</b>
				</a>
			</p>
			<dl className="kw-details">
				{ main.vat_number && (
					<>
						<dt>{ __( 'VAT number', 'kwazi' ) }</dt>
						<dd>{ main.vat_number }</dd>
					</>
				) }
				{ address && (
					<>
						<dt>{ __( 'Address', 'kwazi' ) }</dt>
						<dd>{ address }</dd>
					</>
				) }
				{ main.website && (
					<>
						<dt>{ __( 'Website', 'kwazi' ) }</dt>
						<dd>
							{ website ? (
								<a
									href={ website }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ main.website }
								</a>
							) : (
								main.website
							) }
						</dd>
					</>
				) }
			</dl>
			<p>
				<a href={ href( `organizations/${ main.id }` ) }>
					{ null === main.contacts_count ||
					undefined === main.contacts_count
						? __( 'Everyone at this organization →', 'kwazi' )
						: sprintf(
								/* translators: %s: number of contacts */
								_n(
									'%s contact at this organization →',
									'%s contacts at this organization →',
									main.contacts_count,
									'kwazi'
								),
								formatNumber( main.contacts_count )
							) }
				</a>
			</p>
		</section>
	);
}

/**
 * What the contact agreed to, with the text exactly as shown then (mockup 4).
 *
 * @param {Object} props          Props.
 * @param {Array}  props.consents Consents, oldest first: the newest per purpose shows, older ones fold away.
 * @param {Object} props.time     Locale and time zone.
 * @return {Element} Card.
 */
function ConsentCard( { consents, time } ) {
	// Only the privacy policy has a fixed meaning; any other key is shown as the form set it, so a
	// plain checkbox called "marketing" is not mistaken for confirmed marketing consent (see Marketing).
	const purpose = ( key ) =>
		'privacy' === key
			? __( 'Privacy policy', 'kwazi' )
			: sprintf(
					/* translators: %s: purpose key of the consent, e.g. newsletter */
					__( 'Consent: %s', 'kwazi' ),
					key
				);
	// Confirming by email only means something for marketing: the privacy policy shows no status.
	const facts = ( consent ) =>
		[
			consent.granted
				? __( 'Given', 'kwazi' )
				: __( 'Not given', 'kwazi' ),
			formatDate( consent.given_at, time ),
			...( 'privacy' === consent.purpose
				? []
				: [
						consent.verified
							? __( 'confirmed by email', 'kwazi' )
							: __( 'not verified', 'kwazi' ),
					] ),
		].join( ' · ' );
	const text = ( consent ) => (
		<details>
			<summary>{ __( 'Text as the contact saw it', 'kwazi' ) }</summary>
			<p className="kw-pre">{ consent.text }</p>
		</details>
	);
	return (
		<section className="kw-card">
			<h2>{ __( 'Consent', 'kwazi' ) }</h2>
			{ consents.length ? (
				<ul className="kw-consents">
					{ latestPerPurpose( consents ).map(
						( { latest, earlier } ) => (
							<li key={ latest.purpose }>
								<b>{ purpose( latest.purpose ) }</b>
								<span className="kw-muted">
									{ facts( latest ) }
								</span>
								{ text( latest ) }
								{ earlier.length > 0 && (
									<details className="kw-consents__earlier">
										<summary>
											{ sprintf(
												/* translators: %d: number of earlier consents for the same purpose */
												_n(
													'%d earlier',
													'%d earlier',
													earlier.length,
													'kwazi'
												),
												earlier.length
											) }
										</summary>
										<ul>
											{ earlier.map( ( consent, i ) => (
												<li key={ i }>
													<span className="kw-muted">
														{ facts( consent ) }
													</span>
													{ text( consent ) }
												</li>
											) ) }
										</ul>
									</details>
								) }
							</li>
						)
					) }
				</ul>
			) : (
				<p className="kw-muted">
					{ __( 'No consents recorded.', 'kwazi' ) }
				</p>
			) }
		</section>
	);
}

/**
 * Where the contact came from: the first source Kwazi knew and the last one before they got in
 * touch (docs/specs/herkomst.md). Known only with the visitor's cookie consent.
 *
 * @param {Object} props             Props.
 * @param {Object} props.attribution { first, last } from the API.
 * @param {Object} props.time        Time settings.
 * @return {Element} Card.
 */
function OriginCard( { attribution, time } ) {
	const rows = [
		[ __( 'First source', 'kwazi' ), attribution?.first ],
		[ __( 'Last source', 'kwazi' ), attribution?.last ],
	];
	const facts = ( touch ) =>
		[
			touch.campaign &&
				sprintf(
					/* translators: %s: campaign name, e.g. 2026-11_launch */
					__( 'campaign %s', 'kwazi' ),
					touch.campaign
				),
			touch.click && __( 'via an ad click', 'kwazi' ),
			touch.landing_path &&
				( '/' === touch.landing_path
					? __( 'arrived on the homepage', 'kwazi' )
					: sprintf(
							/* translators: %s: path of the page, e.g. /booking/ */
							__( 'arrived on %s', 'kwazi' ),
							touch.landing_path
						) ),
			formatDate( touch.at, time ),
		]
			.filter( Boolean )
			.join( ' · ' );
	return (
		<section className="kw-card">
			<h2>{ __( 'Origin', 'kwazi' ) }</h2>
			<dl className="kw-details">
				{ rows.map( ( [ label, touch ] ) => [
					<dt key={ `${ label }-t` }>{ label }</dt>,
					<dd key={ `${ label }-d` }>
						{ touchLabel( touch ) }
						{ touch && (
							<div className="kw-muted">{ facts( touch ) }</div>
						) }
					</dd>,
				] ) }
			</dl>
		</section>
	);
}

/**
 * The appointments of the contact (mockup 4): what is coming first, then the rest. A click opens
 * the calendar on that day with the appointment open.
 *
 * @param {Object} props          Props.
 * @param {Object} props.resource The /appointments resource for this contact.
 * @return {Element} List.
 */
function ContactAppointments( { resource } ) {
	const { teamNames } = useApp();
	const locale = document.documentElement.lang || undefined;
	if ( resource.error ) {
		return <ErrorNotice error={ resource.error } />;
	}
	if ( ! resource.data ) {
		return <Loading />;
	}
	if ( ! resource.data.items.length ) {
		return (
			<p className="kw-muted">
				{ __( 'No appointments yet.', 'kwazi' ) }
			</p>
		);
	}
	const { upcoming, earlier } = splitAppointments( resource.data.items );
	const group = ( title, list ) =>
		list.length > 0 && (
			<>
				<h3 className="kw-subtitle">{ title }</h3>
				<ul className="kw-agenda">
					{ list.map( ( a ) => (
						<li key={ a.id }>
							<button
								type="button"
								onClick={ () => openInCalendar( a ) }
							>
								<b>
									{ formatDate( a.starts_at, {
										locale,
										timeZone: config.timeZone,
										time: true,
									} ) }
								</b>
								<span>
									<span className="kw-agenda__who">
										{ a.service.name }
									</span>
									<span className="kw-muted">
										{ [
											teamNames[ a.staff.id ],
											LOCATION_LABELS[ a.location.type ],
										]
											.filter( Boolean )
											.join( ' · ' ) }
									</span>
								</span>
								<span
									className={ `kw-status kw-status--${ a.status }` }
								>
									{ APPOINTMENT_STATUS[ a.status ] ||
										a.status }
								</span>
							</button>
						</li>
					) ) }
				</ul>
			</>
		);
	return (
		<div className="kw-contact-appointments">
			{ group( __( 'Coming up', 'kwazi' ), upcoming ) }
			{ group( __( 'Earlier', 'kwazi' ), earlier ) }
		</div>
	);
}

/**
 * The submissions of the contact (mockup 4), newest first; each opens on the Submissions screen.
 *
 * @param {Object} props          Props.
 * @param {Object} props.resource The /submissions resource for this contact.
 * @return {Element} List.
 */
function ContactSubmissions( { resource } ) {
	if ( resource.error ) {
		return <ErrorNotice error={ resource.error } />;
	}
	if ( ! resource.data ) {
		return <Loading />;
	}
	if ( ! resource.data.items.length ) {
		return (
			<p className="kw-muted">{ __( 'No submissions yet.', 'kwazi' ) }</p>
		);
	}
	return (
		<ul className="kw-agenda">
			{ resource.data.items.map( ( s ) => (
				<li key={ s.id }>
					<a href={ href( submissionPath( s.form.id, s.id ) ) }>
						<b>
							{ formatDate( s.created_at, {
								locale:
									document.documentElement.lang || undefined,
								timeZone: config.timeZone,
								time: true,
							} ) }
						</b>
						<span>
							<span className="kw-agenda__who">
								{ s.form.name }
							</span>
							<span className="kw-muted">
								{ submissionResult( s ) }
							</span>
						</span>
					</a>
				</li>
			) ) }
		</ul>
	);
}
