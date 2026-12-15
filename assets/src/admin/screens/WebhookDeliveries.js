/**
 * Integrations → Webhooks → Deliveries (Fase 4b): what Kwazi sent to one webhook in the last 30
 * days, what the receiver answered, and when it tries again.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource, useLatest } from '../lib/api';
import { formatDate } from '../lib/format';
import { deliveryResult } from '../lib/integrations';
import IntegrationsNav from '../components/IntegrationsNav';
import {
	Button,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
} from '../components/ui';

const MAX_ATTEMPTS = 6;

/**
 * One delivery in full.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.delivery Delivery.
 * @param {Function} props.onResent Called with the delivery after resending.
 * @return {Element} Detail.
 */
function DeliveryDetail( { delivery, onResent } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const result = deliveryResult( delivery );
	const facts = [
		delivery.next_attempt_at &&
			sprintf(
				/* translators: %s: date and time */
				__( 'Next try %s', 'kwazi' ),
				formatDate( delivery.next_attempt_at, { time: true } )
			),
		delivery.delivered_at &&
			sprintf(
				/* translators: %s: date and time */
				__( 'Delivered %s', 'kwazi' ),
				formatDate( delivery.delivered_at, { time: true } )
			),
		null !== delivery.response_code &&
			sprintf(
				/* translators: 1: HTTP status, 2: duration in seconds */
				__( 'Response %1$s in %2$s s', 'kwazi' ),
				delivery.response_code,
				( delivery.duration_ms / 1000 ).toFixed( 1 )
			),
	].filter( Boolean );

	return (
		<section
			className="kw-card kw-delivery"
			aria-label={ __( 'Delivery detail', 'kwazi' ) }
		>
			<header className="kw-panel__head">
				<h2>
					{ sprintf(
						/* translators: 1: event, 2: attempt, 3: maximum attempts */
						__( '%1$s · try %2$d of %3$d', 'kwazi' ),
						delivery.event,
						delivery.attempts,
						MAX_ATTEMPTS
					) }
				</h2>
				<Button
					disabled={ busy }
					onClick={ async () => {
						setBusy( true );
						setError( null );
						try {
							onResent(
								await api.post(
									`/webhook-deliveries/${ delivery.id }/resend`
								)
							);
						} catch ( err ) {
							setError( err );
						}
						setBusy( false );
					} }
				>
					{ __( 'Send again now', 'kwazi' ) }
				</Button>
			</header>
			<ErrorNotice error={ error } />
			<p>
				<span className={ `kw-pill kw-pill--${ result.tone }` }>
					{ result.label }
				</span>{ ' ' }
				<span className="kw-muted">{ facts.join( ' · ' ) }</span>
			</p>
			{ delivery.error && 'ok' !== result.tone && (
				<p className="kw-muted">{ delivery.error }</p>
			) }
			<b>{ __( 'Data sent', 'kwazi' ) }</b>
			<pre className="kw-code-block">
				{ JSON.stringify( delivery.payload, null, 2 ) }
			</pre>
			<b>{ __( 'Headers', 'kwazi' ) }</b>
			<pre className="kw-code-block">
				{ [
					`X-Kwazi-Event: ${ delivery.event }`,
					`X-Kwazi-Delivery: ${ delivery.id }`,
					'X-Kwazi-Signature: t=…,v1=…',
				].join( '\n' ) }
			</pre>
		</section>
	);
}

/**
 * Deliveries screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Webhook.
 * @return {Element} Screen.
 */
export default function WebhookDeliveries( { id } ) {
	const webhook = useResource( `/webhooks/${ id }` );
	const [ status, setStatus ] = useState( '' );
	const [ items, setItems ] = useState( null );
	const [ cursor, setCursor ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ selected, setSelected ] = useState( null );

	const start = useLatest();

	const load = async ( after = null ) => {
		const latest = start();
		setError( null );
		try {
			const page = await api.get( `/webhooks/${ id }/deliveries`, {
				status,
				cursor: after,
			} );
			if ( ! latest() ) {
				return;
			}
			setItems( ( before ) =>
				after ? [ ...( before || [] ), ...page.items ] : page.items
			);
			setCursor( page.next_cursor );
		} catch ( err ) {
			if ( latest() ) {
				setError( err );
			}
		}
	};

	useEffect( () => {
		setItems( null );
		setSelected( null );
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ id, status ] );

	const current =
		( items || [] ).find( ( d ) => d.id === selected ) ||
		( items || [] )[ 0 ];
	const failing =
		items &&
		items.length > 0 &&
		'delivered' !== items[ 0 ].status &&
		'' === status;

	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="webhooks" />
			<div className="kw-settings__body">
				<a
					className="kw-back"
					href={ `#/integrations/webhooks/${ id }` }
				>
					{ __( '← Webhooks', 'kwazi' ) }
				</a>
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>
							{ sprintf(
								/* translators: %s: webhook name */
								__( 'Deliveries · %s', 'kwazi' ),
								webhook.data ? webhook.data.name : '…'
							) }
						</h1>
						<p className="kw-muted">
							{ __( 'Kept for 30 days.', 'kwazi' ) }
						</p>
					</div>
					<div className="kw-header__actions">
						<label
							className="kw-inline-field"
							htmlFor="kw-delivery-status"
						>
							{ __( 'Status', 'kwazi' ) }
							<select
								id="kw-delivery-status"
								value={ status }
								onChange={ ( e ) =>
									setStatus( e.target.value )
								}
							>
								<option value="">
									{ __( 'All', 'kwazi' ) }
								</option>
								<option value="failed">
									{ __( 'Failed', 'kwazi' ) }
								</option>
								<option value="retrying">
									{ __( 'Trying again', 'kwazi' ) }
								</option>
								<option value="delivered">
									{ __( 'Delivered', 'kwazi' ) }
								</option>
								<option value="queued">
									{ __( 'Waiting to send', 'kwazi' ) }
								</option>
							</select>
						</label>
					</div>
				</header>
				<ErrorNotice error={ webhook.error || error } />
				{ webhook.data?.paused && (
					<Notice status="warning">
						{ __(
							'This webhook is paused and sends nothing. Open it to see why and to switch it on again.',
							'kwazi'
						) }
					</Notice>
				) }
				{ failing && ! webhook.data?.paused && (
					<Notice status="warning">
						{ sprintf(
							/* translators: %s: result of the last delivery */
							__(
								'The last delivery didn’t get through (%s). Kwazi keeps trying. After 20 failed attempts in a row the webhook pauses and you get an email.',
								'kwazi'
							),
							deliveryResult( items[ 0 ] ).label
						) }
					</Notice>
				) }
				{ null === items && ! error && <Loading /> }
				{ items && 0 === items.length && (
					<EmptyState title={ __( 'No deliveries', 'kwazi' ) }>
						{ __(
							'Deliveries show up here as soon as something happens that this webhook sends. Send a test from the webhook to try it.',
							'kwazi'
						) }
					</EmptyState>
				) }
				{ items && items.length > 0 && (
					<div className="kw-columns">
						<div className="kw-columns__side">
							<div className="kw-table-wrap">
								<table className="kw-table">
									<thead>
										<tr>
											<th>{ __( 'Event', 'kwazi' ) }</th>
											<th>{ __( 'Result', 'kwazi' ) }</th>
											<th>{ __( 'When', 'kwazi' ) }</th>
										</tr>
									</thead>
									<tbody>
										{ items.map( ( delivery ) => {
											const result =
												deliveryResult( delivery );
											return (
												<tr
													key={ delivery.id }
													className={
														delivery === current
															? 'is-selected'
															: ''
													}
												>
													<td>
														<button
															type="button"
															className="kw-link-button"
															aria-pressed={
																delivery ===
																current
															}
															onClick={ () =>
																setSelected(
																	delivery.id
																)
															}
														>
															<code>
																{
																	delivery.event
																}
															</code>
														</button>
													</td>
													<td>
														<span
															className={ `kw-pill kw-pill--${ result.tone }` }
														>
															{ result.label }
														</span>
													</td>
													<td className="kw-muted">
														{ formatDate(
															delivery.created_at,
															{ time: true }
														) }
													</td>
												</tr>
											);
										} ) }
									</tbody>
								</table>
							</div>
							{ cursor && (
								<Button onClick={ () => load( cursor ) }>
									{ __( 'Load more', 'kwazi' ) }
								</Button>
							) }
						</div>
						<div className="kw-columns__main">
							{ current && (
								<DeliveryDetail
									key={ current.id }
									delivery={ current }
									onResent={ ( resent ) =>
										setItems( ( before ) =>
											before.map( ( d ) =>
												d.id === resent.id ? resent : d
											)
										)
									}
								/>
							) }
						</div>
					</div>
				) }
			</div>
		</div>
	);
}
