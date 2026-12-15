/**
 * Marketing consent of a contact: status, ask for consent (confirmation email), unsubscribe.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api } from '../lib/api';
import { formatDate, MARKETING_LABELS } from '../lib/format';
import config from '../lib/config';
import { Button, ConfirmDialog, ErrorNotice, Field, Notice } from './ui';

/**
 * Card for the side column of a contact.
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.contact  Contact as the API returns it.
 * @param {() => void} props.onChange Called after a change, to reload the contact and timeline.
 * @return {Element} Card.
 */
export default function MarketingCard( { contact, onChange } ) {
	const [ asking, setAsking ] = useState( false );
	const [ leaving, setLeaving ] = useState( false );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const status = contact.marketing;
	const date = contact.marketing_updated_at
		? formatDate( contact.marketing_updated_at, {
				locale: document.documentElement.lang || undefined,
				timeZone: config.timeZone,
			} )
		: '';
	const explanations = {
		none: __( 'This contact doesn’t get marketing emails.', 'kwazi' ),
		pending: sprintf(
			/* translators: %s: date */
			__(
				'We emailed a confirmation link on %s. The contact is subscribed once they click it.',
				'kwazi'
			),
			date
		),
		subscribed: sprintf(
			/* translators: %s: date */
			__( 'Subscribed since %s, confirmed by email.', 'kwazi' ),
			date
		),
		unsubscribed: sprintf(
			/* translators: %s: date */
			__(
				'Unsubscribed on %s. Kwazi remembers this, even if the contact is deleted and added again later.',
				'kwazi'
			),
			date
		),
	};

	const ask = async () => {
		setBusy( true );
		setError( null );
		try {
			await api.post(
				`/contacts/${ contact.id }/marketing/request`,
				reason.trim() ? { reason: reason.trim() } : {}
			);
			setAsking( false );
			setReason( '' );
			onChange();
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const close = () => {
		setAsking( false );
		setError( null );
	};

	const unsubscribe = async () => {
		setError( null );
		try {
			await api.post( `/contacts/${ contact.id }/marketing/unsubscribe` );
			setLeaving( false );
			onChange();
		} catch ( err ) {
			setError( err );
			setLeaving( false );
		}
	};

	return (
		<section className="kw-card">
			<h2>{ __( 'Marketing emails', 'kwazi' ) }</h2>
			<p>
				<b>{ MARKETING_LABELS[ status ] || status }</b>
			</p>
			<p className="kw-muted">{ explanations[ status ] }</p>
			{ ! asking && <ErrorNotice error={ error } /> }
			{ config.can.edit && (
				<div className="kw-actions">
					{ 'subscribed' !== status && (
						<Button onClick={ () => setAsking( true ) }>
							{ 'pending' === status
								? __( 'Send again', 'kwazi' )
								: __( 'Ask permission', 'kwazi' ) }
						</Button>
					) }
					{ 'unsubscribed' !== status && (
						<Button
							variant="danger"
							onClick={ () => setLeaving( true ) }
						>
							{ __( 'Unsubscribe', 'kwazi' ) }
						</Button>
					) }
				</div>
			) }

			{ asking && (
				<Modal
					title={ __(
						'Ask permission for marketing emails',
						'kwazi'
					) }
					onRequestClose={ close }
					className="kw-modal"
					size="medium"
				>
					<ErrorNotice error={ error } />
					{ contact.email ? (
						<p>
							{ sprintf(
								/* translators: %s: email address */
								__(
									'We email %s a link to confirm. They’re only subscribed after clicking it. You can send this at most once a day.',
									'kwazi'
								),
								contact.email
							) }
						</p>
					) : (
						<Notice status="warning">
							{ __(
								'This contact has no email address. Add one first.',
								'kwazi'
							) }
						</Notice>
					) }
					{ 'unsubscribed' === status && contact.email && (
						<>
							<Notice status="warning">
								{ sprintf(
									/* translators: %s: date */
									__(
										'This contact unsubscribed on %s. Only ask again if they asked you to.',
										'kwazi'
									),
									date
								) }
							</Notice>
							<Field
								label={ __( 'Reason (required)', 'kwazi' ) }
								hint={ __(
									'For example: asked by phone on 14/10. This is saved on the timeline.',
									'kwazi'
								) }
								error={ error?.details?.reason }
							>
								<textarea
									rows="2"
									maxLength="255"
									value={ reason }
									onChange={ ( e ) =>
										setReason( e.target.value )
									}
								/>
							</Field>
						</>
					) }
					<div className="kw-actions">
						<Button onClick={ close }>
							{ __( 'Cancel', 'kwazi' ) }
						</Button>
						<Button
							variant="primary"
							disabled={
								busy ||
								! contact.email ||
								( 'unsubscribed' === status && ! reason.trim() )
							}
							onClick={ ask }
						>
							{ __( 'Send confirmation email', 'kwazi' ) }
						</Button>
					</div>
				</Modal>
			) }

			{ leaving && (
				<ConfirmDialog
					title={ __( 'Stop marketing emails?', 'kwazi' ) }
					message={ __(
						'This contact gets no more marketing emails, starting now. Kwazi remembers this, even if the contact is deleted. To subscribe again, they have to confirm by email.',
						'kwazi'
					) }
					confirm={ __( 'Unsubscribe', 'kwazi' ) }
					onCancel={ () => setLeaving( false ) }
					onConfirm={ unsubscribe }
				/>
			) }
		</section>
	);
}
