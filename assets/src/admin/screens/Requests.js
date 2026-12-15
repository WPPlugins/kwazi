/**
 * To approve: every request waiting for confirmation from now on (GET /appointments?status[]=pending),
 * soonest first. The overview shows the first five with the same card.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import { href } from '../lib/router';
import { useApp, useFlash } from '../lib/context';
import { formatDate } from '../lib/format';
import { openInCalendar } from './Calendar';
import { Button, ErrorNotice, Field, Loading, Notice } from '../components/ui';

/**
 * Confirming a request: busy state, error and the flash message.
 *
 * @param {() => void} reload Reloads the list afterwards.
 * @return {{busy: (string|null), error: (Error|null), message: (string|null), setMessage: (m: (string|null)) => void, confirm: (a: Object, link: string) => Promise<void>, needsLink: (string|null)}} State.
 */
export function useConfirmRequest( reload ) {
	const [ busy, setBusy ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ message, setMessage ] = useFlash();
	// An online request without any meeting link: the card asks for one.
	const [ needsLink, setNeedsLink ] = useState( null );
	const confirm = async ( appointment, link ) => {
		setBusy( appointment.id );
		setError( null );
		try {
			await api.post(
				`/appointments/${ appointment.id }/confirm`,
				link ? { meeting_url: link } : undefined
			);
			setNeedsLink( null );
			setMessage(
				sprintf(
					/* translators: %s: client name */
					__( 'Confirmed. %s gets an email.', 'kwazi' ),
					appointment.contact?.name || __( 'The client', 'kwazi' )
				)
			);
			reload();
		} catch ( err ) {
			if ( 'required' === err?.details?.meeting_url ) {
				setNeedsLink( appointment.id );
			} else {
				setError( err );
			}
		}
		setBusy( null );
	};
	return { busy, error, message, setMessage, confirm, needsLink };
}

/**
 * One request: client, service, time and staff member, with "Confirm" and "Suggest another time".
 *
 * @param {Object}                            props             Props.
 * @param {Object}                            props.appointment Appointment.
 * @param {boolean}                           props.disabled    Another confirm is running.
 * @param {boolean}                           props.needsLink   Online without a meeting link: ask for one.
 * @param {(a: Object, link: string) => void} props.onConfirm   Confirms it.
 * @return {Element} Card.
 */
export function RequestItem( {
	appointment: a,
	disabled,
	needsLink,
	onConfirm,
} ) {
	const { teamNames } = useApp();
	const [ link, setLink ] = useState( '' );
	return (
		<div className="kw-request">
			<b>{ a.contact?.name || __( '(no contact)', 'kwazi' ) }</b>
			<span className="kw-muted">
				{ [
					a.service.name,
					formatDate( a.starts_at, {
						time: true,
						locale: document.documentElement.lang || undefined,
						timeZone: config.timeZone,
					} ),
					teamNames[ a.staff.id ],
				]
					.filter( Boolean )
					.join( ' · ' ) }
			</span>
			{ config.can.bookings && needsLink && (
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
			{ config.can.bookings && (
				<div className="kw-request__actions">
					<Button
						variant="primary"
						disabled={ disabled || ( needsLink && ! link.trim() ) }
						onClick={ () => onConfirm( a, link.trim() ) }
					>
						{ __( 'Confirm', 'kwazi' ) }
					</Button>
					<Button onClick={ () => openInCalendar( a ) }>
						{ __( 'Suggest another time', 'kwazi' ) }
					</Button>
				</div>
			) }
		</div>
	);
}

/**
 * To approve screen.
 *
 * @return {Element} Screen.
 */
export default function Requests() {
	const requests = useResource( '/appointments', { status: [ 'pending' ] } );
	const { busy, error, message, setMessage, confirm, needsLink } =
		useConfirmRequest( requests.reload );
	const items = requests.data?.items;

	return (
		<div className="kw-screen kw-requests">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'To approve', 'kwazi' ) }</h1>
					<p>
						{ __(
							'Requests waiting for confirmation, soonest first.',
							'kwazi'
						) }
					</p>
				</div>
				<div className="kw-header__actions">
					<a href={ href( 'overview' ) }>
						{ __( 'Back to overview', 'kwazi' ) }
					</a>
				</div>
			</header>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ requests.error || error } />
			{ ! items && ! requests.error && <Loading /> }
			{ items && ! items.length && (
				<p className="kw-muted">
					{ __( 'Nothing to approve.', 'kwazi' ) }
				</p>
			) }
			{ items && items.length > 0 && (
				<div className="kw-requests__list">
					{ items.map( ( a ) => (
						<RequestItem
							key={ a.id }
							appointment={ a }
							disabled={ !! busy }
							needsLink={ needsLink === a.id }
							onConfirm={ confirm }
						/>
					) ) }
				</div>
			) }
		</div>
	);
}
