/**
 * Settings → Privacy & data (mockup Privacy): requests from people (WordPress' privacy tools), how
 * long Kwazi keeps data (fixed in 1.0), what may be shared with Kwazi, and what happens to the
 * data when the plugin is deleted.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import { formatDate } from '../lib/format';
import SettingsNav from '../components/SettingsNav';
import { Consent, consentBody } from '../components/Consent';
import { Button, ErrorNotice, Loading, Notice } from '../components/ui';

/**
 * Privacy & data screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsPrivacy() {
	const privacy = useResource( '/settings/privacy' );
	const telemetry = useResource( '/settings/telemetry' );
	const [ consent, setConsent ] = useState( null );
	const [ remove, setRemove ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( telemetry.data ) {
			setConsent( {
				stats: telemetry.data.stats,
				profile: telemetry.data.profile,
				data: telemetry.data.profile_data,
			} );
		}
	}, [ telemetry.data ] );
	useEffect( () => {
		if ( privacy.data ) {
			setRemove( privacy.data.delete_on_uninstall );
		}
	}, [ privacy.data ] );

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( null );
		setSaved( false );
		try {
			await api.patch( '/settings/telemetry', consentBody( consent ) );
			if ( remove !== privacy.data.delete_on_uninstall ) {
				await api.patch( '/settings/privacy', {
					delete_on_uninstall: remove,
				} );
			}
			telemetry.reload();
			privacy.reload();
			setSaved( true );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const days = ( n ) =>
		sprintf(
			/* translators: %d: number of days */
			_n( '%d day', '%d days', n, 'kwazi' ),
			n
		);
	const retention = privacy.data?.retention;

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="privacy" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Privacy & data', 'kwazi' ) }</h1>
					</div>
				</header>
				<ErrorNotice error={ privacy.error || telemetry.error } />
				{ ( ! privacy.data || ! consent ) &&
					! privacy.error &&
					! telemetry.error && <Loading /> }
				{ privacy.data && consent && (
					<form className="kw-form" onSubmit={ save } noValidate>
						{ saved && (
							<Notice status="success">
								{ __( 'Settings saved.', 'kwazi' ) }
							</Notice>
						) }
						<ErrorNotice error={ error } />
						<fieldset disabled={ busy } className="kw-form">
							<section className="kw-card kw-form">
								<h2>
									{ __(
										'Requests to see or delete personal data (GDPR)',
										'kwazi'
									) }
								</h2>
								<p>
									{ __(
										'When someone asks to see or delete their data, use the privacy tools of WordPress (Tools → Export / Erase Personal Data). They include everything Kwazi keeps about that email address: contact, submissions, appointments, permissions and timeline.',
										'kwazi'
									) }
								</p>
								{ config.privacyTools && (
									<p>
										<a href={ config.privacyTools }>
											{ __(
												'Open the privacy tools of WordPress',
												'kwazi'
											) }
										</a>
									</p>
								) }
								<p className="kw-muted">
									{ __(
										'Someone who unsubscribes or is deleted is remembered in a coded form, so they never get marketing emails again. Their email address can’t be read back from it.',
										'kwazi'
									) }
								</p>
							</section>

							<section className="kw-card kw-form">
								<h2>
									{ __( 'How long we keep data', 'kwazi' ) }
								</h2>
								<dl className="kw-details">
									<dt>{ __( 'Blocked spam', 'kwazi' ) }</dt>
									<dd>{ days( retention.spam_days ) }</dd>
									<dt>
										{ __( 'Webhook history', 'kwazi' ) }
									</dt>
									<dd>
										{ days( retention.webhook_log_days ) }
									</dd>
									<dt>{ __( 'Audit log', 'kwazi' ) }</dt>
									<dd>
										{ days( retention.audit_log_days ) }
									</dd>
									<dt>
										{ __( 'Deleted contacts', 'kwazi' ) }
									</dt>
									<dd>
										{ sprintf(
											/* translators: %s: e.g. 30 days */
											__(
												'can be restored for %s',
												'kwazi'
											),
											days( retention.trash_days )
										) }
									</dd>
								</dl>
							</section>

							<section className="kw-card kw-form">
								<h2>
									{ __(
										'Share with Kwazi (optional)',
										'kwazi'
									) }
								</h2>
								<p className="kw-muted">
									{ __(
										'Kwazi runs on your own website, so your contacts, appointments and forms stay with you. Data goes elsewhere only where you choose: a webhook or app you connect, and what you share with Kwazi here.',
										'kwazi'
									) }
								</p>
								{ ! telemetry.data.live && (
									<Notice status="info">
										{ __(
											'Nothing is sent yet: we save your choice until this service starts.',
											'kwazi'
										) }
									</Notice>
								) }
								<Consent
									value={ consent }
									payload={ telemetry.data.payload }
									onChange={ setConsent }
								/>
								<p className="kw-muted">
									{ telemetry.data.last_sent
										? sprintf(
												/* translators: %s: date and time */
												__( 'Last sent: %s.', 'kwazi' ),
												formatDate(
													telemetry.data.last_sent.replace(
														' ',
														'T'
													) + 'Z',
													{ time: true }
												)
											)
										: __(
												'Last sent: never.',
												'kwazi'
											) }{ ' ' }
									{ __(
										'Untick a box to stop sending. We then also delete what you sent before.',
										'kwazi'
									) }
								</p>
							</section>

							<section className="kw-card kw-form">
								<h2>
									{ __(
										'When you delete the Kwazi plugin',
										'kwazi'
									) }
								</h2>
								<div className="kw-choices">
									{ [
										[
											false,
											__( 'Keep all data', 'kwazi' ),
											__(
												'Recommended: if you install Kwazi again, everything is still there.',
												'kwazi'
											),
										],
										[
											true,
											__(
												'Delete all Kwazi data when I delete the plugin',
												'kwazi'
											),
											__(
												'Contacts, organizations, appointments, submissions, forms and settings. This can’t be undone.',
												'kwazi'
											),
										],
									].map( ( [ value, label, hint ] ) => (
										<label
											key={ String( value ) }
											className="kw-choice"
											htmlFor={ `kw-uninstall-${ value }` }
										>
											<input
												id={ `kw-uninstall-${ value }` }
												type="radio"
												name="kw-uninstall"
												checked={ remove === value }
												onChange={ () =>
													setRemove( value )
												}
											/>
											<span>
												{ label }
												<span className="kw-muted">
													{ hint }
												</span>
											</span>
										</label>
									) ) }
								</div>
							</section>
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
