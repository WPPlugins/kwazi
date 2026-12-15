/**
 * Services & team → Website: where visitors can book, and putting the booking widget on a page
 * (all services, or one service and/or one staff member).
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useResource } from '../lib/api';
import config from '../lib/config';
import { href } from '../lib/router';
import { PlaceDialog, UsedOnList } from './Embed';
import { Button, ErrorNotice, Field, Notice } from './ui';

/**
 * Website tab.
 *
 * @param {Object} props          Props.
 * @param {Array}  props.services Services, archived ones included.
 * @param {Object} props.names    Staff names by user id.
 * @return {Element} Tab.
 */
export default function WebsiteTab( { services, names } ) {
	const online = services.filter(
		( s ) => ! s.archived && s.bookable_online && s.staff.length
	);
	const [ service, setService ] = useState( '' );
	const [ staff, setStaff ] = useState( 0 );
	const [ placing, setPlacing ] = useState( false );
	const [ result, setResult ] = useState( null );
	const chosen = online.find( ( s ) => s.id === service );
	const people = [
		...new Set(
			( chosen ? [ chosen ] : online ).flatMap( ( s ) => s.staff )
		),
	].filter( ( id ) => names[ id ] );
	const query = {
		...( service ? { service } : {} ),
		...( staff ? { staff } : {} ),
	};
	const embed = useResource( '/booking-widget/embed', query );
	const general = useResource(
		config.can.manage ? '/settings/general' : null
	);
	const copy = ( value ) => window.navigator.clipboard?.writeText( value );

	return (
		<div className="kw-form kw-narrow">
			<ErrorNotice error={ embed.error } />
			{ general.data && ! general.data.reply_to && (
				<Notice status="warning">
					{ __(
						'Add the email address of your business: clients reply to it, and their calendar invitations come from it. Until then, clients can’t reply to booking emails.',
						'kwazi'
					) }{ ' ' }
					<a href={ href( 'settings/general' ) }>
						{ __( 'Add it', 'kwazi' ) }
					</a>
				</Notice>
			) }
			<section className="kw-card">
				<h2>{ __( 'Booking on your website', 'kwazi' ) }</h2>
				{ embed.data?.used_on.length > 0 && (
					<>
						<p className="kw-muted">
							{ __(
								'Visitors can book on these pages:',
								'kwazi'
							) }
						</p>
						<UsedOnList pages={ embed.data.used_on } empty="" />
					</>
				) }
				{ embed.data &&
					! embed.data.used_on.length &&
					! embed.data.booking_page && (
						<Notice status="warning">
							{ __(
								'Visitors can’t book online yet: add the booking calendar to a page of your website first.',
								'kwazi'
							) }
						</Notice>
					) }
				{ embed.data && (
					<p>
						<strong>
							{ __( 'Separate booking page:', 'kwazi' ) }
						</strong>{ ' ' }
						{ embed.data.booking_page ? (
							<>
								{ __( 'On', 'kwazi' ) } ·{ ' ' }
								<a href={ embed.data.booking_page }>
									{ embed.data.booking_page }
								</a>
							</>
						) : (
							__( 'Off', 'kwazi' )
						) }
						{ config.can.manage && (
							<>
								{ ' · ' }
								<a href={ href( 'settings/portal' ) }>
									{ __( 'Settings', 'kwazi' ) }
								</a>
							</>
						) }
					</p>
				) }
				{ ! online.length && (
					<Notice status="info">
						{ __(
							'No service can be booked online yet. Open a service, choose who offers it and tick “Bookable online”.',
							'kwazi'
						) }
					</Notice>
				) }
			</section>

			<section className="kw-card kw-form">
				<h2>{ __( 'Add online booking to a page', 'kwazi' ) }</h2>
				<div className="kw-grid">
					<Field label={ __( 'Services', 'kwazi' ) }>
						<select
							value={ service }
							onChange={ ( e ) => {
								setService( e.target.value );
								setStaff( 0 );
							} }
						>
							<option value="">
								{ __( 'All services', 'kwazi' ) }
							</option>
							{ online.map( ( s ) => (
								<option key={ s.id } value={ s.id }>
									{ s.name }
								</option>
							) ) }
						</select>
					</Field>
					<Field label={ __( 'Team member', 'kwazi' ) }>
						<select
							value={ staff }
							onChange={ ( e ) =>
								setStaff( Number( e.target.value ) )
							}
						>
							<option value={ 0 }>
								{ __( 'Anyone', 'kwazi' ) }
							</option>
							{ people.map( ( id ) => (
								<option key={ id } value={ id }>
									{ names[ id ] }
								</option>
							) ) }
						</select>
					</Field>
				</div>
				{ result && (
					<Notice status="success">
						{ result.created
							? __(
									'We made a new draft page with the booking calendar. Check it and publish it.',
									'kwazi'
								)
							: __(
									'The booking calendar was added at the bottom of the page.',
									'kwazi'
								) }{ ' ' }
						<a href={ result.edit_url }>
							{ __( 'Open the page in the editor', 'kwazi' ) }
						</a>
					</Notice>
				) }
				{ config.can.manage && (
					<div className="kw-actions">
						<Button
							variant="primary"
							disabled={ ! online.length }
							onClick={ () => setPlacing( true ) }
						>
							{ __( 'Add to a page…', 'kwazi' ) }
						</Button>
					</div>
				) }
				{ embed.data && (
					<>
						<Field
							label={ __( 'Shortcode', 'kwazi' ) }
							hint={ __(
								'Works in any editor and page builder.',
								'kwazi'
							) }
						>
							<span className="kw-code">
								<code>{ embed.data.shortcode }</code>
								<Button
									variant="link"
									onClick={ () =>
										copy( embed.data.shortcode )
									}
								>
									{ __( 'Copy', 'kwazi' ) }
								</Button>
							</span>
						</Field>
						<p className="kw-muted">
							{ __(
								'In the block editor: add the block “Kwazi booking”.',
								'kwazi'
							) }
						</p>
					</>
				) }
			</section>

			{ placing && (
				<PlaceDialog
					path="/booking-widget/embed-in-page"
					body={ query }
					submit={ __(
						'Add the booking calendar to a page',
						'kwazi'
					) }
					existingHint={ __(
						'The booking calendar is added at the bottom. WordPress keeps the old version, so you can undo it.',
						'kwazi'
					) }
					onCancel={ () => setPlacing( false ) }
					onPlaced={ ( placed ) => {
						setPlacing( false );
						setResult( placed );
						embed.reload();
					} }
				/>
			) }
		</div>
	);
}
