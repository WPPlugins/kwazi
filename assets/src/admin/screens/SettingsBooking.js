/**
 * Settings → Booking (the business details are in General): the grid of start
 * times, the notice and horizon for visitors, the cancel deadline and the default details form.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { appOn } from '../lib/config';
import { href } from '../lib/router';
import {
	ADVANCE_OPTIONS,
	STEP_OPTIONS,
	bookingForms,
	NOTICE_OPTIONS,
	durationLabel,
	noticeLabel,
} from '../lib/booking';
import SettingsNav from '../components/SettingsNav';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

/**
 * Booking settings screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsBooking() {
	const settings = useResource( '/settings/booking' );
	// After the settings, which make the booking form when there is none.
	const forms = useResource(
		settings.data && appOn( 'forms' ) ? '/forms' : null
	);
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( settings.data ) {
			setDraft( settings.data );
		}
	}, [ settings.data ] );

	const set = ( patch ) => {
		setSaved( false );
		setDraft( ( d ) => ( { ...d, ...patch } ) );
	};

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			setDraft(
				await api.patch( '/settings/booking', {
					slot_step: draft.slot_step,
					min_notice_min: draft.min_notice_min,
					max_advance_days: draft.max_advance_days,
					cancel_notice_hours: Number( draft.cancel_notice_hours ),
					late_cancel_text: draft.late_cancel_text,
					form_id: draft.form_id,
					reminder_enabled: draft.reminder_enabled,
					reminder_hours: Number( draft.reminder_hours ),
					terms_text: draft.terms_text,
					default_confirmation: draft.default_confirmation,
					client_changes: draft.client_changes,
					max_open_bookings: Number( draft.max_open_bookings ),
				} )
			);
			setSaved( true );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
	};

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="booking" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Booking', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'How visitors book online. Each service can still have its own rules.',
								'kwazi'
							) }
						</p>
					</div>
				</header>
				<ErrorNotice error={ settings.error } />
				{ ! draft && ! settings.error && <Loading /> }
				{ draft && (
					<form className="kw-form" onSubmit={ save } noValidate>
						{ saved && (
							<Notice status="success">
								{ __( 'Settings saved.', 'kwazi' ) }
							</Notice>
						) }
						{ error && ! Object.keys( errors ).length && (
							<ErrorNotice error={ error } />
						) }
						<fieldset disabled={ busy } className="kw-form">
							<p className="kw-muted">
								{ __(
									'Your business name, address and contact details for booking emails are under',
									'kwazi'
								) }{ ' ' }
								<a href={ href( 'settings/general' ) }>
									{ __( 'Settings → General', 'kwazi' ) }
								</a>
								.
							</p>

							<section className="kw-card kw-form">
								<h2>{ __( 'Times', 'kwazi' ) }</h2>
								<div className="kw-grid">
									<Field
										label={ __(
											'Show a start time every',
											'kwazi'
										) }
										error={ errors.slot_step }
									>
										<select
											value={ draft.slot_step }
											onChange={ ( e ) =>
												set( {
													slot_step: Number(
														e.target.value
													),
												} )
											}
										>
											{ STEP_OPTIONS.map( ( minutes ) => (
												<option
													key={ minutes }
													value={ minutes }
												>
													{ 0 === minutes
														? __(
																'The length of the service',
																'kwazi'
															)
														: durationLabel(
																minutes
															) }
												</option>
											) ) }
										</select>
									</Field>
									<Field
										label={ __( 'Book at least', 'kwazi' ) }
										error={ errors.min_notice_min }
									>
										<select
											value={ draft.min_notice_min }
											onChange={ ( e ) =>
												set( {
													min_notice_min: Number(
														e.target.value
													),
												} )
											}
										>
											{ NOTICE_OPTIONS.filter(
												( m ) => null !== m
											).map( ( minutes ) => (
												<option
													key={ minutes }
													value={ minutes }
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
											value={ draft.max_advance_days }
											onChange={ ( e ) =>
												set( {
													max_advance_days: Number(
														e.target.value
													),
												} )
											}
										>
											{ ADVANCE_OPTIONS.filter(
												( d ) => null !== d
											).map( ( days ) => (
												<option
													key={ days }
													value={ days }
												>
													{ sprintf(
														/* translators: %d: number of days */
														__(
															'%d days ahead',
															'kwazi'
														),
														days
													) }
												</option>
											) ) }
										</select>
									</Field>
									<Field
										label={ __(
											'Max. upcoming online bookings per client',
											'kwazi'
										) }
										hint={ __(
											'0 means no limit. Your team can always book more.',
											'kwazi'
										) }
										error={ errors.max_open_bookings }
									>
										<input
											type="number"
											min="0"
											max="50"
											value={ draft.max_open_bookings }
											onChange={ ( e ) =>
												set( {
													max_open_bookings:
														e.target.value,
												} )
											}
										/>
									</Field>
								</div>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Reminder', 'kwazi' ) }</h2>
								<Check
									checked={ draft.reminder_enabled }
									onChange={ ( on ) =>
										set( { reminder_enabled: on } )
									}
								>
									{ __(
										'Send a reminder email before each confirmed appointment',
										'kwazi'
									) }
								</Check>
								<div className="kw-grid">
									<Field
										label={ __( 'When', 'kwazi' ) }
										error={ errors.reminder_hours }
										help={ __(
											'Appointments booked after this moment get no reminder, because they just got their confirmation.',
											'kwazi'
										) }
									>
										<select
											value={ draft.reminder_hours }
											disabled={
												! draft.reminder_enabled
											}
											onChange={ ( e ) =>
												set( {
													reminder_hours: Number(
														e.target.value
													),
												} )
											}
										>
											{ [ 2, 4, 12, 24, 48, 72 ].map(
												( hours ) => (
													<option
														key={ hours }
														value={ hours }
													>
														{ sprintf(
															/* translators: %d: number of hours */
															_n(
																'%d hour before',
																'%d hours before',
																hours,
																'kwazi'
															),
															hours
														) }
													</option>
												)
											) }
										</select>
									</Field>
								</div>
							</section>
							<section className="kw-card kw-form">
								<h2>
									{ __( 'Cancelling and moving', 'kwazi' ) }
								</h2>
								<Check
									checked={ draft.client_changes }
									onChange={ ( value ) =>
										set( { client_changes: value } )
									}
								>
									{ __(
										'Clients can cancel or move their appointment with the link in their email',
										'kwazi'
									) }
								</Check>
								<div className="kw-grid">
									<Field
										label={ __(
											'Until how many hours before the start?',
											'kwazi'
										) }
										error={ errors.cancel_notice_hours }
									>
										<input
											type="number"
											min="0"
											max="720"
											disabled={ ! draft.client_changes }
											value={ draft.cancel_notice_hours }
											onChange={ ( e ) =>
												set( {
													cancel_notice_hours:
														e.target.value,
												} )
											}
										/>
									</Field>
								</div>
								<Field
									label={ __(
										'Message when it’s too late',
										'kwazi'
									) }
									error={ errors.late_cancel_text }
								>
									<textarea
										rows="3"
										value={ draft.late_cancel_text }
										placeholder={ __(
											'It is too late to cancel or move this appointment online. Please contact us.',
											'kwazi'
										) }
										onChange={ ( e ) =>
											set( {
												late_cancel_text:
													e.target.value,
											} )
										}
									/>
								</Field>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'New services', 'kwazi' ) }</h2>
								<Field
									label={ __(
										'When someone books online',
										'kwazi'
									) }
									help={ __(
										'What a new service starts with. Existing services don’t change.',
										'kwazi'
									) }
								>
									<select
										value={ draft.default_confirmation }
										onChange={ ( e ) =>
											set( {
												default_confirmation:
													e.target.value,
											} )
										}
									>
										<option value="auto">
											{ __(
												'Confirm automatically',
												'kwazi'
											) }
										</option>
										<option value="review">
											{ __(
												'I approve each booking first',
												'kwazi'
											) }
										</option>
									</select>
								</Field>
							</section>
							<section className="kw-card kw-form">
								<h2>{ __( 'Booking terms', 'kwazi' ) }</h2>
								<Field
									label={ __(
										'Shown above the Book button (optional)',
										'kwazi'
									) }
									error={ errors.terms_text }
								>
									<textarea
										rows="2"
										value={ draft.terms_text }
										placeholder={ __(
											'For example: missed appointments without notice may be charged.',
											'kwazi'
										) }
										onChange={ ( e ) =>
											set( {
												terms_text: e.target.value,
											} )
										}
									/>
								</Field>
							</section>
							{ appOn( 'forms' ) && (
								<section className="kw-card kw-form">
									<h2>
										{ __(
											'Form for the client’s details',
											'kwazi'
										) }
									</h2>
									<Field
										label={ __(
											'Standard details form',
											'kwazi'
										) }
										error={ errors.form_id }
										help={ __(
											'What visitors fill in after choosing a time. It must ask for an email address. You can change it under Forms.',
											'kwazi'
										) }
									>
										<select
											value={ draft.form_id ?? '' }
											onChange={ ( e ) =>
												set( {
													form_id: Number(
														e.target.value
													),
												} )
											}
										>
											{ bookingForms(
												forms.data,
												draft.form_id
											).map( ( form ) => (
												<option
													key={ form.id }
													value={ form.id }
												>
													{ form.name }
												</option>
											) ) }
										</select>
									</Field>
								</section>
							) }
						</fieldset>
						<div className="kw-actions">
							<Button
								variant="primary"
								type="submit"
								disabled={ busy }
							>
								{ __( 'Save settings', 'kwazi' ) }
							</Button>
						</div>
					</form>
				) }
			</div>
		</div>
	);
}
