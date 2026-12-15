/**
 * Team tab of Services & team: working hours, meeting link, services, time off and closures.
 * A staff member edits their own; a manager everyone's (the server checks it again).
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config, { appOn } from '../lib/config';
import {
	WEEKDAYS,
	copyMondayToWeekdays,
	hoursSummary,
	nextBlock,
	sortBlocks,
} from '../lib/booking';
import { errorMessage, formatDate } from '../lib/format';
import { Modal } from '@wordpress/components';
import {
	Button,
	Check,
	EmptyState,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from './ui';

// Kwazi's three roles (docs/specs/team-rollen.md).
const ACCESS_LABELS = {
	site_admin: __( 'Website admin', 'kwazi' ),
	kwazi_admin: __( 'Kwazi admin', 'kwazi' ),
	staff: __( 'Team member', 'kwazi' ),
};
const ACCESS_HELP = {
	site_admin: __(
		'Everything on the website and in Kwazi, also the WordPress dashboard.',
		'kwazi'
	),
	kwazi_admin: __(
		'Everything in Kwazi, including the team and settings. Nothing else on the website.',
		'kwazi'
	),
	staff: __( 'What you allow in Settings → Roles & access.', 'kwazi' ),
};

/**
 * Team tab.
 *
 * @param {Object}   props           Props.
 * @param {Array}    props.services  Services, archived included.
 * @param {?string}  props.dialog    Open dialog from the header: "invite" or "closures".
 * @param {Function} props.setDialog Opens or closes it.
 * @return {Element} Tab.
 */
export default function TeamTab( { services, dialog, setDialog } ) {
	const staff = useResource( '/staff' );
	// Without Booking only the team itself: no hours, meeting links, services or time off (B87).
	const booking = appOn( 'booking' );
	// Invitations that wait (docs/specs/team-rollen.md): for who manages the team.
	const invitations = useResource(
		config.can.manage ? '/invitations' : null
	);
	// Who manages the team chooses a member first; a team member opens on their own hours.
	const [ selected, setSelected ] = useState(
		config.can.manage ? null : config.user.id
	);
	const [ invited, setInvited ] = useState( null );

	if ( staff.error ) {
		return <ErrorNotice error={ staff.error } />;
	}
	if ( ! staff.data ) {
		return <Loading />;
	}
	const member = staff.data.find( ( m ) => m.user_id === selected ) || null;
	const me = staff.data.find( ( m ) => m.user_id === config.user.id );
	const editable =
		!! member &&
		( config.can.manage ||
			( member.user_id === config.user.id && config.can.bookings ) );

	return (
		<div className="kw-columns kw-inbox">
			<div className="kw-columns__side">
				{ 'closures' === dialog && (
					<Modal
						title={ __( 'Closed days', 'kwazi' ) }
						onRequestClose={ () => setDialog( null ) }
						className="kw-modal"
					>
						<p className="kw-muted">
							{ __(
								'Days your business is closed, like public holidays. Nobody can book on these days.',
								'kwazi'
							) }
						</p>
						<Exceptions
							path="/closures"
							editable={ config.can.manage }
							closures
						/>
					</Modal>
				) }
				{ invited && (
					<Notice
						status={ invited.status || 'success' }
						onDismiss={ () => setInvited( null ) }
					>
						{ invited.text || invited }
					</Notice>
				) }
				{ 'invite' === dialog && (
					<InviteDialog
						roles={
							{
								site_admin: [
									'staff',
									'kwazi_admin',
									'site_admin',
								],
								kwazi_admin: [ 'staff', 'kwazi_admin' ],
							}[ me?.access ] || [ 'staff' ]
						}
						onClose={ () => setDialog( null ) }
						onDone={ ( result, name, email ) => {
							setDialog( null );
							setSelected( result.user_id || null );
							let text = sprintf(
								/* translators: %s: name */
								__(
									'%s already had an account on this site and is now on your team.',
									'kwazi'
								),
								name
							);
							if ( ! result.user_id ) {
								// A Kwazi admin never learns whether the address already had an account.
								text = sprintf(
									/* translators: %s: name */
									__(
										'Invitation sent. %s joins the team after accepting it in their email.',
										'kwazi'
									),
									name
								);
							} else if ( result.created ) {
								text = sprintf(
									/* translators: 1: name, 2: email address */
									__(
										'%1$s is on your team now. We sent %2$s an email to choose a password.',
										'kwazi'
									),
									name,
									email
								);
							}
							if ( false === result.mail_sent ) {
								// B93: the account or invitation is there, the email is not.
								setInvited( {
									status: 'warning',
									text: sprintf(
										/* translators: %s: name */
										__(
											'%s is invited, but the email could not be sent. Check the mail settings of this website, then use “Send again”.',
											'kwazi'
										),
										name
									),
								} );
							} else {
								setInvited( text );
							}
							staff.reload();
							invitations.reload();
						} }
					/>
				) }
				{ staff.data.some(
					( m ) =>
						m.user_id === config.user.id &&
						m.name_is_login &&
						m.can_rename
				) && (
					<Notice status="warning">
						{ __(
							'You have no name in Kwazi yet, so clients see “Team member” in emails and the booking calendar. Give yourself your real name.',
							'kwazi'
						) }{ ' ' }
						<Button
							variant="link"
							onClick={ () => setSelected( config.user.id ) }
						>
							{ __( 'Change my name', 'kwazi' ) }
						</Button>
					</Notice>
				) }
				<ul className="kw-inbox__list">
					{ staff.data.map( ( m ) => (
						<li key={ m.user_id }>
							<button
								type="button"
								className={
									member?.user_id === m.user_id
										? 'is-selected'
										: ''
								}
								aria-pressed={ member?.user_id === m.user_id }
								onClick={ () => setSelected( m.user_id ) }
							>
								<span className="kw-inbox__top">
									<b>{ m.name }</b>
									{ booking && (
										<span>
											{ sprintf(
												/* translators: %d: number of services */
												_n(
													'%d service',
													'%d services',
													m.services.length,
													'kwazi'
												),
												m.services.length
											) }
										</span>
									) }
								</span>
								<span className="kw-muted">
									{ [
										ACCESS_LABELS[ m.access ],
										'own' === m.sees
											? __(
													'sees only their own appointments',
													'kwazi'
												)
											: null,
										m.invited
											? __(
													'invited, hasn’t signed in yet',
													'kwazi'
												)
											: null,
									]
										.filter( Boolean )
										.join( ' · ' ) }
								</span>
								{ booking && (
									<span className="kw-muted">
										{ hoursSummary( m.hours ) }
									</span>
								) }
							</button>
						</li>
					) ) }
				</ul>
				{ invitations.data?.length > 0 && (
					<Invitations
						list={ invitations.data }
						onChange={ invitations.reload }
					/>
				) }
			</div>
			{ ! member && (
				<div className="kw-columns__main">
					<EmptyState title={ __( 'Choose a team member', 'kwazi' ) }>
						<p className="kw-muted">
							{ booking
								? __(
										'Pick someone on the left to see or change their working hours, services and time off.',
										'kwazi'
									)
								: __(
										'Pick someone on the left to see or change their name and role.',
										'kwazi'
									) }
						</p>
					</EmptyState>
				</div>
			) }
			{ member && (
				<div
					className="kw-columns__main kw-form"
					key={ member.user_id }
				>
					<MemberName member={ member } onSaved={ staff.reload } />
					{ booking && member.user_id === config.user.id && (
						<ClientReplies
							member={ member }
							onSaved={ staff.reload }
						/>
					) }
					{ member.invited && config.can.invite && (
						<SendAgain
							path={ `/staff/${ member.user_id }/invitation` }
							label={ __(
								'Hasn’t signed in yet. Lost the email?',
								'kwazi'
							) }
						/>
					) }
					<MemberAccess
						member={ member }
						team={ staff.data }
						onSaved={ staff.reload }
						onRemoved={ ( text ) => {
							setSelected( null );
							setInvited( text );
							staff.reload();
						} }
					/>
					{ booking && (
						<>
							<HoursEditor
								member={ member }
								editable={ editable }
								onSaved={ staff.reload }
							/>
							<MeetingLink
								member={ member }
								editable={ editable && member.can_edit_link }
								onSaved={ staff.reload }
							/>
							<MemberServices
								member={ member }
								services={ services.filter(
									( s ) => ! s.archived
								) }
								onSaved={ staff.reload }
							/>
							<Exceptions
								title={ sprintf(
									/* translators: %s: name */
									__(
										'Time off and extra hours · %s',
										'kwazi'
									),
									member.name
								) }
								path={ `/staff/${ member.user_id }/exceptions` }
								editable={ editable }
							/>
						</>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * The name clients and colleagues see (emails, booking calendar, the app). The first WordPress
 * user is often called "admin": then the card asks for a real name.
 *
 * @param {Object}     props         Props.
 * @param {Object}     props.member  Staff member.
 * @param {() => void} props.onSaved Called after saving.
 * @return {Element} Card.
 */
function MemberName( { member, onSaved } ) {
	// Never prefill the stand-in for a login name ("Team member"): saving it would make it the name.
	const [ name, setName ] = useState(
		member.name_is_login ? '' : member.name
	);
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const save = async ( event ) => {
		event.preventDefault();
		setError( null );
		try {
			const result = await api.put( `/staff/${ member.user_id }/name`, {
				name,
			} );
			setName( result.name );
			setSaved( true );
			onSaved();
		} catch ( err ) {
			setError( err );
		}
	};
	return (
		<form className="kw-card kw-form" onSubmit={ save }>
			<h2>{ member.name }</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Name saved.', 'kwazi' ) }
				</Notice>
			) }
			{ member.name_is_login && ! saved && (
				<Notice status="warning">
					{ __(
						'There’s no name yet, only the WordPress login name, so clients see “Team member” in emails and the booking calendar. Choose a real name.',
						'kwazi'
					) }
				</Notice>
			) }
			<Field
				label={ __( 'Name clients see', 'kwazi' ) }
				error={
					error?.details?.name &&
					__( 'Fill in a name of at most 100 characters.', 'kwazi' )
				}
				help={ __(
					'Shown in emails to clients, in the booking calendar and to your team. It doesn’t change the login name.',
					'kwazi'
				) }
			>
				<input
					type="text"
					value={ name }
					maxLength={ 100 }
					disabled={ ! member.can_rename }
					onChange={ ( e ) => {
						setSaved( false );
						setName( e.target.value );
					} }
				/>
			</Field>
			{ error && ! error.details?.name && (
				<ErrorNotice error={ error } />
			) }
			{ member.can_rename && (
				<div className="kw-actions">
					<Button variant="primary" type="submit">
						{ __( 'Save name', 'kwazi' ) }
					</Button>
				</div>
			) }
		</form>
	);
}

/**
 * Role of a team member and removing them (docs/specs/team-rollen.md). The server decides who may
 * do what; this shows only what the reader may.
 *
 * @param {Object}              props           Props.
 * @param {Object}              props.member    Team member.
 * @param {Array}               props.team      Everyone on the team.
 * @param {() => void}          props.onSaved   After a new role.
 * @param {(t: string) => void} props.onRemoved After removing, with the message to show.
 * @return {Element} Card.
 */
function MemberAccess( { member, team, onSaved, onRemoved } ) {
	const [ role, setRole ] = useState( member.access );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ removing, setRemoving ] = useState( false );
	const choices = member.roles_you_can_give.includes( member.access )
		? member.roles_you_can_give
		: [ member.access, ...member.roles_you_can_give ];
	const messages = {
		own_role: __( 'You can’t lower your own role.', 'kwazi' ),
		last_site_admin: __(
			'Your website needs at least one website admin.',
			'kwazi'
		),
	};
	const save = async ( event ) => {
		event.preventDefault();
		setError( null );
		if (
			'site_admin' === role &&
			'site_admin' !== member.access &&
			// eslint-disable-next-line no-alert -- A plain, deliberate confirmation for the riskiest role.
			! window.confirm(
				sprintf(
					/* translators: %s: name */
					__(
						'%s gets the whole website: plugins, users, settings and every page. Continue?',
						'kwazi'
					),
					member.name
				)
			)
		) {
			return;
		}
		try {
			await api.put( `/staff/${ member.user_id }/role`, { role } );
			setSaved( true );
			onSaved();
		} catch ( err ) {
			setError( err );
		}
	};
	const fixed = (
		<p>
			<b>{ ACCESS_LABELS[ member.access ] }</b>
			{ ' · ' }
			<span className="kw-muted">{ ACCESS_HELP[ member.access ] }</span>
		</p>
	);
	return (
		<form className="kw-card kw-form" onSubmit={ save }>
			<h2>{ __( 'Role', 'kwazi' ) }</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Role saved.', 'kwazi' ) }
				</Notice>
			) }
			{ error &&
				( messages[ error.details?.role ] ? (
					<Notice status="error">
						{ messages[ error.details.role ] }
					</Notice>
				) : (
					<ErrorNotice error={ error } />
				) ) }
			{ member.roles_you_can_give.length > 0 ? (
				<Field
					label={ __( 'Role', 'kwazi' ) }
					help={ ACCESS_HELP[ role ] }
				>
					<select
						value={ role }
						onChange={ ( e ) => {
							setSaved( false );
							setRole( e.target.value );
						} }
					>
						{ choices.map( ( r ) => (
							<option key={ r } value={ r }>
								{ ACCESS_LABELS[ r ] }
							</option>
						) ) }
					</select>
				</Field>
			) : (
				fixed
			) }
			{ ( member.can_remove || member.roles_you_can_give.length > 0 ) && (
				<div className="kw-actions">
					{ member.can_remove && (
						<Button
							isDestructive
							onClick={ () => setRemoving( true ) }
						>
							{ __( 'Remove from team', 'kwazi' ) }
						</Button>
					) }
					{ member.roles_you_can_give.length > 0 && (
						<Button
							variant="primary"
							type="submit"
							disabled={ role === member.access }
						>
							{ __( 'Save role', 'kwazi' ) }
						</Button>
					) }
				</div>
			) }
			{ removing && (
				<RemoveDialog
					member={ member }
					team={ team }
					onClose={ () => setRemoving( false ) }
					onRemoved={ onRemoved }
				/>
			) }
		</form>
	);
}

/**
 * Removes a team member after choosing who takes over.
 *
 * @param {Object}              props           Props.
 * @param {Object}              props.member    Team member.
 * @param {Array}               props.team      Everyone on the team.
 * @param {() => void}          props.onClose   Cancel.
 * @param {(t: string) => void} props.onRemoved After removing, with the message to show.
 * @return {Element} Dialog.
 */
function RemoveDialog( { member, team, onClose, onRemoved } ) {
	const others = team.filter( ( m ) => m.user_id !== member.user_id );
	const [ successor, setSuccessor ] = useState( '' );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const remove = async () => {
		setBusy( true );
		setError( null );
		try {
			const result = await api.del( `/staff/${ member.user_id }`, {
				successor: Number( successor ),
			} );
			onRemoved(
				// eslint-disable-next-line no-nested-ternary -- Three outcomes, each one sentence.
				result.access_left
					? sprintf(
							/* translators: %s: name */
							__(
								'%s lost the Kwazi role, but another WordPress role still gives access to Kwazi. Change that role in Settings → Roles & access or in WordPress → Users.',
								'kwazi'
							),
							member.name
						)
					: result.deleted
						? sprintf(
								/* translators: %s: name */
								__(
									'%s is no longer on your team. Their account is deleted.',
									'kwazi'
								),
								member.name
							)
						: sprintf(
								/* translators: %s: name */
								__(
									'%s is no longer on your team. Their account stays, because it has other content on your website.',
									'kwazi'
								),
								member.name
							)
			);
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};
	let problem = null;
	if ( 'busy' === error?.details?.successor ) {
		problem = sprintf(
			/* translators: %d: number of appointments */
			_n(
				'%d appointment falls on one of their own. Move it first, or choose someone else.',
				'%d appointments fall on their own. Move them first, or choose someone else.',
				error.details.conflicts.length,
				'kwazi'
			),
			error.details.conflicts.length
		);
	} else if ( 'has_content' === error?.details?.user ) {
		problem = __(
			'This website admin has content on your website. Remove them in WordPress → Users, where you choose what happens to it.',
			'kwazi'
		);
	}
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: name */
				__( 'Remove %s from the team?', 'kwazi' ),
				member.name
			) }
			onRequestClose={ onClose }
			className="kw-modal"
			size="small"
		>
			<div className="kw-form">
				<p>
					{ __(
						'They can’t sign in to Kwazi anymore, and their account is deleted unless it has other content on your website. This can’t be undone.',
						'kwazi'
					) }
				</p>
				{ problem ? (
					<Notice status="error">{ problem }</Notice>
				) : (
					<ErrorNotice error={ error } />
				) }
				<Field
					label={ __( 'Who takes over?', 'kwazi' ) }
					help={ __(
						'Gets their contacts and appointments, at the same time and place. Clients get no email.',
						'kwazi'
					) }
				>
					<select
						value={ successor }
						onChange={ ( e ) => setSuccessor( e.target.value ) }
					>
						<option value="">{ __( 'Choose…', 'kwazi' ) }</option>
						{ others.map( ( m ) => (
							<option key={ m.user_id } value={ m.user_id }>
								{ m.name }
							</option>
						) ) }
					</select>
				</Field>
				<div className="kw-actions">
					<Button onClick={ onClose }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button
						variant="primary"
						isDestructive
						disabled={ ! successor || busy }
						onClick={ remove }
					>
						{ __( 'Remove from team', 'kwazi' ) }
					</Button>
				</div>
			</div>
		</Modal>
	);
}

/**
 * Clients reply to me (B62): only on your own record, since it shows your own address.
 *
 * @param {Object}     props         Props.
 * @param {Object}     props.member  The reader's own staff record.
 * @param {() => void} props.onSaved Called after saving.
 * @return {Element} Card.
 */
function ClientReplies( { member, onSaved } ) {
	const [ error, setError ] = useState( null );
	const change = async ( on ) => {
		setError( null );
		try {
			await api.patch( `/staff/${ member.user_id }`, {
				client_replies: on,
			} );
			onSaved();
		} catch ( err ) {
			setError( err );
		}
	};
	return (
		<section className="kw-card kw-form">
			<Check checked={ !! member.client_replies } onChange={ change }>
				{ sprintf(
					/* translators: %s: email address */
					__( 'Clients reply to me directly at %s', 'kwazi' ),
					config.user.email
				) }
			</Check>
			<p className="kw-muted">
				{ __(
					'For your appointments, replies to booking emails come to you instead of the business, and calendar invitations come from your address. Clients see this address.',
					'kwazi'
				) }
			</p>
			<ErrorNotice error={ error } />
		</section>
	);
}

/**
 * "Send again" for an invitation (B93). Done in Kwazi itself, by a person.
 *
 * @param {Object} props       Props.
 * @param {string} props.path  Route that sends it again.
 * @param {string} props.label Text before the button, if any.
 * @return {Element} Button with its result.
 */
function SendAgain( { path, label } ) {
	const [ state, setState ] = useState( null );
	const send = async () => {
		setState( 'busy' );
		try {
			await api.post( path );
			setState( 'sent' );
		} catch ( err ) {
			setState( err );
		}
	};
	return (
		<span>
			{ label && <span className="kw-muted">{ label } </span> }
			{ 'sent' === state ? (
				<span role="status">{ __( 'Sent again.', 'kwazi' ) }</span>
			) : (
				<Button
					variant="link"
					onClick={ send }
					disabled={ 'busy' === state }
				>
					{ __( 'Send again', 'kwazi' ) }
				</Button>
			) }
			{ state && 'object' === typeof state && (
				<ErrorNotice error={ state } />
			) }
		</span>
	);
}

/**
 * Invitations that wait until the person accepts them, with Send again and Revoke.
 *
 * @param {Object}     props          Props.
 * @param {Array}      props.list     Invitations.
 * @param {() => void} props.onChange After a revoke.
 * @return {Element} List.
 */
function Invitations( { list, onChange } ) {
	const [ error, setError ] = useState( null );
	const revoke = async ( id ) => {
		setError( null );
		try {
			await api.del( `/invitations/${ id }` );
			onChange();
		} catch ( err ) {
			setError( err );
		}
	};
	return (
		<section className="kw-card kw-form">
			<h2>{ __( 'Invitations', 'kwazi' ) }</h2>
			<p className="kw-muted">
				{ __(
					'They join the team when they accept the invitation in their email.',
					'kwazi'
				) }
			</p>
			<ErrorNotice error={ error } />
			<ul className="kw-plain-list">
				{ list.map( ( i ) => (
					<li key={ i.id }>
						<b>{ i.name }</b>{ ' ' }
						<span className="kw-muted">{ i.email }</span>
						<br />
						<span className="kw-muted">
							{ ACCESS_LABELS[ i.role ] }
							{ ' · ' }
							{ sprintf(
								/* translators: %s: date */
								__( 'until %s', 'kwazi' ),
								formatDate( i.expires_at )
							) }
							{ ' · ' }
						</span>
						{ config.can.invite && (
							<SendAgain
								path={ `/invitations/${ i.id }/resend` }
							/>
						) }
						{ ' · ' }
						<Button variant="link" onClick={ () => revoke( i.id ) }>
							{ __( 'Revoke', 'kwazi' ) }
						</Button>
					</li>
				) ) }
			</ul>
		</section>
	);
}

/**
 * Weekly hours with several blocks per day.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.member   Staff member.
 * @param {boolean}  props.editable Whether the reader may change them.
 * @param {Function} props.onSaved  Called after saving.
 * @return {Element} Editor.
 */
function HoursEditor( { member, editable, onSaved } ) {
	const [ hours, setHours ] = useState( member.hours );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const change = ( day, blocks ) => {
		setSaved( false );
		setHours( ( h ) => ( { ...h, [ day ]: blocks } ) );
	};
	const save = async () => {
		setErrors( {} );
		setError( null );
		try {
			setHours(
				await api.put( `/staff/${ member.user_id }/hours`, { hours } )
			);
			setSaved( true );
			onSaved();
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
	};
	const dayError = ( day ) =>
		Object.entries( errors ).find(
			( [ key ] ) =>
				key === `hours.${ day }` || key.startsWith( `hours.${ day }.` )
		)?.[ 1 ];

	return (
		<section className="kw-card kw-form">
			<h2>
				{ sprintf(
					/* translators: %s: name */
					__( 'Working hours · %s', 'kwazi' ),
					member.name
				) }
			</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Working hours saved.', 'kwazi' ) }
				</Notice>
			) }
			{ error && ! Object.keys( errors ).length && (
				<ErrorNotice error={ error } />
			) }
			<fieldset disabled={ ! editable } className="kw-hours">
				<legend className="screen-reader-text">
					{ __( 'Working hours', 'kwazi' ) }
				</legend>
				{ WEEKDAYS.map( ( [ day, label ] ) => {
					const blocks = hours[ day ] || [];
					const problem = dayError( day );
					return (
						<div className="kw-hours__day" key={ day }>
							<b className="kw-hours__label">{ label }</b>
							<div className="kw-hours__blocks">
								{ ! blocks.length && (
									<span className="kw-muted">
										{ __( 'Not working', 'kwazi' ) }
									</span>
								) }
								{ blocks.map( ( [ start, end ], index ) => (
									<span
										className="kw-hours__block"
										key={ index }
									>
										<input
											type="time"
											step="300"
											value={ start }
											aria-label={ sprintf(
												/* translators: 1: weekday, 2: block number */
												__(
													'%1$s, time slot %2$d, from',
													'kwazi'
												),
												label,
												index + 1
											) }
											onChange={ ( e ) =>
												change(
													day,
													blocks.map( ( b, i ) =>
														i === index
															? [
																	e.target
																		.value,
																	b[ 1 ],
																]
															: b
													)
												)
											}
										/>
										–
										<input
											type="time"
											step="300"
											value={ end }
											aria-label={ sprintf(
												/* translators: 1: weekday, 2: block number */
												__(
													'%1$s, time slot %2$d, until',
													'kwazi'
												),
												label,
												index + 1
											) }
											onChange={ ( e ) =>
												change(
													day,
													blocks.map( ( b, i ) =>
														i === index
															? [
																	b[ 0 ],
																	e.target
																		.value,
																]
															: b
													)
												)
											}
										/>
										<button
											type="button"
											className="kw-icon-button"
											aria-label={ sprintf(
												/* translators: 1: weekday, 2: block number */
												__(
													'Remove %1$s time slot %2$d',
													'kwazi'
												),
												label,
												index + 1
											) }
											onClick={ () =>
												change(
													day,
													blocks.filter(
														( b, i ) => i !== index
													)
												)
											}
										>
											×
										</button>
									</span>
								) ) }
								{ blocks.length < 6 && (
									<Button
										variant="link"
										onClick={ () =>
											change(
												day,
												sortBlocks( [
													...blocks,
													nextBlock( blocks ),
												] )
											)
										}
									>
										{ __( '+ Add hours', 'kwazi' ) }
									</Button>
								) }
								{ problem && (
									<span className="kw-field__error">
										{ 'overlap' === problem
											? __(
													'These hours overlap.',
													'kwazi'
												)
											: __(
													'Use a start time before the end time.',
													'kwazi'
												) }
									</span>
								) }
							</div>
						</div>
					);
				} ) }
			</fieldset>
			{ editable && (
				<div className="kw-actions">
					<Button
						onClick={ () =>
							setHours( copyMondayToWeekdays( hours ) )
						}
					>
						{ __(
							'Use Monday’s hours for every weekday',
							'kwazi'
						) }
					</Button>
					<Button variant="primary" onClick={ save }>
						{ __( 'Save working hours', 'kwazi' ) }
					</Button>
				</div>
			) }
		</section>
	);
}

/**
 * Fixed meeting link for online appointments.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.member   Staff member.
 * @param {boolean}  props.editable Whether the reader may change it.
 * @param {Function} props.onSaved  Called after saving.
 * @return {Element} Card.
 */
function MeetingLink( { member, editable, onSaved } ) {
	const [ url, setUrl ] = useState( member.meeting_url );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const save = async ( event ) => {
		event.preventDefault();
		setError( null );
		try {
			const result = await api.patch( `/staff/${ member.user_id }`, {
				meeting_url: url,
			} );
			setUrl( result.meeting_url );
			setSaved( true );
			onSaved();
		} catch ( err ) {
			setError( err );
		}
	};
	return (
		<form className="kw-card kw-form" onSubmit={ save }>
			<h2>{ __( 'Online meetings', 'kwazi' ) }</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Meeting link saved.', 'kwazi' ) }
				</Notice>
			) }
			<Field
				label={ sprintf(
					/* translators: %s: name */
					__( '%s’s meeting link', 'kwazi' ),
					member.name
				) }
				error={ error?.details?.meeting_url }
				help={ __(
					'A Zoom, Google Meet, Teams or other video call link. Only clients with a booking get it.',
					'kwazi'
				) }
			>
				<input
					type="url"
					value={ url }
					disabled={ ! editable }
					onChange={ ( e ) => {
						setSaved( false );
						setUrl( e.target.value );
					} }
				/>
			</Field>
			{ error && ! error.details?.meeting_url && (
				<ErrorNotice error={ error } />
			) }
			{ editable && (
				<div className="kw-actions">
					<Button variant="primary" type="submit">
						{ __( 'Save link', 'kwazi' ) }
					</Button>
				</div>
			) }
		</form>
	);
}

/**
 * Which services a staff member does; managers change it.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.member   Staff member.
 * @param {Array}    props.services Active services.
 * @param {Function} props.onSaved  Called after saving.
 * @return {Element} Card.
 */
function MemberServices( { member, services, onSaved } ) {
	const [ chosen, setChosen ] = useState( member.services );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const save = async () => {
		setError( null );
		try {
			await api.patch( `/staff/${ member.user_id }`, {
				services: chosen,
			} );
			setSaved( true );
			onSaved();
		} catch ( err ) {
			setError( err );
		}
	};
	return (
		<section className="kw-card kw-form">
			<h2>
				{ sprintf(
					/* translators: %s: name */
					__( 'Services %s offers', 'kwazi' ),
					member.name
				) }
			</h2>
			{ saved && (
				<Notice status="success">
					{ __( 'Services saved.', 'kwazi' ) }
				</Notice>
			) }
			<ErrorNotice error={ error } />
			{ services.length ? (
				<div className="kw-choices">
					{ services.map( ( service ) => (
						<Check
							key={ service.id }
							disabled={ ! config.can.manage }
							checked={ chosen.includes( service.id ) }
							onChange={ ( on ) => {
								setSaved( false );
								setChosen(
									on
										? [ ...chosen, service.id ]
										: chosen.filter(
												( id ) => id !== service.id
											)
								);
							} }
						>
							{ service.name }
						</Check>
					) ) }
				</div>
			) : (
				<p className="kw-muted">
					{ __( 'No services yet.', 'kwazi' ) }
				</p>
			) }
			{ config.can.manage && services.length > 0 && (
				<div className="kw-actions">
					<Button variant="primary" onClick={ save }>
						{ __( 'Save services', 'kwazi' ) }
					</Button>
				</div>
			) }
		</section>
	);
}

/**
 * A list of time off, extra hours or closures, with a small form to add one.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.title    Title; without one it is the body of a dialog, not a card.
 * @param {string}  props.path     API path to list and add.
 * @param {boolean} props.editable Whether the reader may add and remove.
 * @param {boolean} props.closures Closures of the business (no extra hours).
 * @return {Element} Card.
 */
function Exceptions( { title, path, editable, closures = false } ) {
	const list = useResource( path );
	const [ draft, setDraft ] = useState( {
		date_from: '',
		date_to: '',
		start: '',
		end: '',
		type: 'closed',
		label: '',
	} );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const set = ( patch ) => setDraft( ( d ) => ( { ...d, ...patch } ) );

	const add = async ( event ) => {
		event.preventDefault();
		setErrors( {} );
		setError( null );
		try {
			await api.post( path, {
				date_from: draft.date_from,
				date_to: draft.date_to || null,
				start: draft.start || null,
				end: draft.end || null,
				type: draft.type,
				label: draft.label,
			} );
			setDraft( {
				...draft,
				date_from: '',
				date_to: '',
				start: '',
				end: '',
				label: '',
			} );
			list.reload();
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
	};
	const remove = async ( id ) => {
		setError( null );
		try {
			await api.del( `/exceptions/${ id }` );
			list.reload();
		} catch ( err ) {
			setError( err );
		}
	};
	const when = ( e ) =>
		[
			e.date_from === e.date_to
				? e.date_from
				: `${ e.date_from } – ${ e.date_to }`,
			e.start ? `${ e.start }–${ e.end }` : __( 'all day', 'kwazi' ),
		].join( ' · ' );

	return (
		<section className={ title ? 'kw-card kw-form' : 'kw-form' }>
			{ title && <h2>{ title }</h2> }
			<ErrorNotice
				error={
					list.error ||
					( Object.keys( errors ).length ? null : error )
				}
			/>
			{ list.data && ! list.data.length && (
				<p className="kw-muted">
					{ __( 'Nothing planned.', 'kwazi' ) }
				</p>
			) }
			{ list.data?.length > 0 && (
				<ul className="kw-plain-list">
					{ list.data.map( ( e ) => (
						<li key={ e.id }>
							<b>{ when( e ) }</b>{ ' ' }
							<span className="kw-muted">
								{ 'extra' === e.type
									? __( 'Extra hours', 'kwazi' )
									: __( 'Closed', 'kwazi' ) }
								{ e.label ? ` · ${ e.label }` : '' }
							</span>
							{ e.appointments > 0 && (
								<span className="kw-warning">
									{ ' · ' }
									{ sprintf(
										/* translators: %d: number of appointments */
										_n(
											'%d appointment to move',
											'%d appointments to move',
											e.appointments,
											'kwazi'
										),
										e.appointments
									) }
								</span>
							) }
							{ editable && (
								<>
									{ ' · ' }
									<Button
										variant="link"
										onClick={ () => remove( e.id ) }
									>
										{ __( 'Remove', 'kwazi' ) }
									</Button>
								</>
							) }
						</li>
					) ) }
				</ul>
			) }
			{ editable && (
				<form className="kw-form" onSubmit={ add }>
					<div className="kw-grid">
						<Field
							label={ __( 'From', 'kwazi' ) }
							error={ errors.date_from }
						>
							<input
								type="date"
								required
								value={ draft.date_from }
								onChange={ ( e ) =>
									set( { date_from: e.target.value } )
								}
							/>
						</Field>
						<Field
							label={ __( 'Until (optional)', 'kwazi' ) }
							error={ errors.date_to }
						>
							<input
								type="date"
								value={ draft.date_to }
								onChange={ ( e ) =>
									set( { date_to: e.target.value } )
								}
							/>
						</Field>
						<Field
							label={ __( 'Start time (optional)', 'kwazi' ) }
							error={ errors.start }
							hint={ __(
								'Leave both times empty for the whole day.',
								'kwazi'
							) }
						>
							<input
								type="time"
								step="300"
								value={ draft.start }
								onChange={ ( e ) =>
									set( { start: e.target.value } )
								}
							/>
						</Field>
						<Field label={ __( 'End time', 'kwazi' ) }>
							<input
								type="time"
								step="300"
								value={ draft.end }
								onChange={ ( e ) =>
									set( { end: e.target.value } )
								}
							/>
						</Field>
						{ ! closures && (
							<Field
								label={ __( 'Type', 'kwazi' ) }
								error={ errors.type }
							>
								<select
									value={ draft.type }
									onChange={ ( e ) =>
										set( { type: e.target.value } )
									}
								>
									<option value="closed">
										{ __( 'Time off', 'kwazi' ) }
									</option>
									<option value="extra">
										{ __( 'Extra hours', 'kwazi' ) }
									</option>
								</select>
							</Field>
						) }
						<Field
							label={ __( 'Note (optional)', 'kwazi' ) }
							error={ errors.label }
						>
							<input
								type="text"
								maxLength="190"
								value={ draft.label }
								onChange={ ( e ) =>
									set( { label: e.target.value } )
								}
							/>
						</Field>
					</div>
					{ Object.keys( errors ).length > 0 && (
						<p className="kw-field__error">
							{ Object.values( errors )
								.map( errorMessage )
								.join( ' ' ) }
						</p>
					) }
					<div className="kw-actions">
						<Button type="submit">{ __( 'Add', 'kwazi' ) }</Button>
					</div>
				</form>
			) }
		</section>
	);
}

/**
 * Invite a staff member (V7): name and email. A new address gets a WordPress account with the
 * role Kwazi staff and WordPress' email to choose a password.
 *
 * @param {Object}   props         Props.
 * @param {Function} props.onClose Close handler.
 * @param {Function} props.onDone  Called with the result, the name and the email.
 * @param {string[]} props.roles   Roles the reader may give.
 * @return {Element} Dialog.
 */
function InviteDialog( { onClose, onDone, roles } ) {
	const [ name, setName ] = useState( '' );
	const [ role, setRole ] = useState( 'staff' );
	const [ email, setEmail ] = useState( '' );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const send = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			const result = await api.post( '/staff', {
				name: name.trim(),
				email: email.trim(),
				role,
			} );
			onDone( result, name.trim(), email.trim() );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
			setBusy( false );
		}
	};
	return (
		<Modal
			title={ __( 'Invite a team member', 'kwazi' ) }
			onRequestClose={ onClose }
			className="kw-modal"
			size="small"
		>
			<form className="kw-form" onSubmit={ send } noValidate>
				{ error && ! Object.keys( errors ).length && (
					<ErrorNotice error={ error } />
				) }
				<Field label={ __( 'Name', 'kwazi' ) } error={ errors.name }>
					<input
						type="text"
						value={ name }
						onChange={ ( e ) => setName( e.target.value ) }
					/>
				</Field>
				<Field
					label={ __( 'Email', 'kwazi' ) }
					error={ errors.email }
					help={ __(
						'They get an email to choose a password, or to join with the account they already have on this website.',
						'kwazi'
					) }
				>
					<input
						type="email"
						value={ email }
						onChange={ ( e ) => setEmail( e.target.value ) }
					/>
				</Field>
				{ roles.length > 1 && (
					<Field
						label={ __( 'Role', 'kwazi' ) }
						error={ errors.role }
					>
						<select
							value={ role }
							onChange={ ( e ) => setRole( e.target.value ) }
						>
							{ roles.map( ( r ) => (
								<option key={ r } value={ r }>
									{ ACCESS_LABELS[ r ] }
								</option>
							) ) }
						</select>
					</Field>
				) }
				<div className="kw-actions">
					<Button onClick={ onClose }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button type="submit" variant="primary" disabled={ busy }>
						{ __( 'Invite', 'kwazi' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
