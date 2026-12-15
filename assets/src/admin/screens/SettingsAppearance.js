/**
 * Settings → Appearance (V8, V12): the site style of every form and the booking widget, with a
 * preview of both. What is left empty is the default design (V13); a form can override any of it
 * in the builder (tab Style).
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { stylePatch } from '../lib/style';
import SettingsNav from '../components/SettingsNav';
import StyleEditor from '../components/StyleEditor';
import FormPreview from '../components/FormPreview';
import BookingPreview from '../components/BookingPreview';
import { appOn } from '../lib/config';
import { Button, ErrorNotice, Loading, Notice } from '../components/ui';

// A sample form for the live preview of the site style.
const SAMPLE = {
	elements: [
		{ type: 'heading', text: __( 'Request a quote', 'kwazi' ) },
		{
			type: 'field',
			target: 'contact.first_name',
			label: __( 'First name', 'kwazi' ),
			required: true,
			width: 50,
		},
		{
			type: 'field',
			target: 'contact.last_name',
			label: __( 'Last name', 'kwazi' ),
			width: 50,
		},
		{
			type: 'field',
			target: 'contact.email',
			label: __( 'Email', 'kwazi' ),
			required: true,
			help: __( 'We reply within one working day.', 'kwazi' ),
		},
		{
			type: 'consent',
			text: __(
				'I agree that you store my details to handle my request.',
				'kwazi'
			),
			required: true,
		},
	],
};

/**
 * Appearance settings screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsAppearance() {
	const style = useResource( '/settings/form-style' );
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const booking = appOn( 'booking' );
	const [ preview, setPreview ] = useState( 'form' );

	useEffect( () => {
		if ( style.data ) {
			setDraft( style.data );
		}
	}, [ style.data ] );

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setErrors( {} );
		setError( null );
		try {
			setDraft(
				await api.patch(
					'/settings/form-style',
					stylePatch( style.data, draft )
				)
			);
			style.reload();
			setSaved( true );
		} catch ( err ) {
			setErrors( err.details || {} );
			setError( err );
		}
		setBusy( false );
	};

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="appearance" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Appearance', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'How your forms and booking calendar look on your website. Anything you leave empty follows your theme. Each form can still change its own look under Style in the form builder. Kwazi’s emails use the button and text colours from here too.',
								'kwazi'
							) }
						</p>
					</div>
				</header>
				<ErrorNotice error={ style.error } />
				{ ! draft && ! style.error && <Loading /> }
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
						<div className="kw-style-layout">
							<StyleEditor
								value={ draft }
								errors={ errors }
								onChange={ ( next ) => {
									setSaved( false );
									setDraft( next );
								} }
							/>
							<div className="kw-style-preview">
								{ booking && (
									<div
										className="kw-tabs"
										role="tablist"
										aria-label={ __(
											'Preview of',
											'kwazi'
										) }
									>
										{ [
											[ 'form', __( 'Form', 'kwazi' ) ],
											[
												'booking',
												__( 'Booking', 'kwazi' ),
											],
										].map( ( [ key, label ] ) => (
											<button
												key={ key }
												type="button"
												role="tab"
												aria-selected={
													preview === key
												}
												className={
													preview === key
														? 'is-active'
														: ''
												}
												onClick={ () =>
													setPreview( key )
												}
											>
												{ label }
											</button>
										) ) }
									</div>
								) }
								{ booking && 'booking' === preview ? (
									<BookingPreview style={ draft } />
								) : (
									<FormPreview
										definition={ SAMPLE }
										style={ draft }
									/>
								) }
							</div>
						</div>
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
