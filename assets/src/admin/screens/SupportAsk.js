/**
 * Help & support → Ask (docs/specs/support.md): a form that sends a question, bug or idea to Kwazi.
 * Replies come by email. Until Kwazi's support service has an address, it points to the help form
 * on kwazi.eu.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import { BackToHelp } from '../components/SupportParts';
import { HELP } from '../lib/support';
import {
	Button,
	Check,
	ErrorNotice,
	Field,
	Loading,
	Notice,
} from '../components/ui';

const empty = () => ( {
	type: 'question',
	subject: '',
	message: '',
	reply_to: config.user.email || '',
	include_environment: true,
} );

/**
 * Ask Kwazi support.
 *
 * @return {Element} Screen.
 */
export default function SupportAsk() {
	const status = useResource( '/support' );
	const [ draft, setDraft ] = useState( empty );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ sent, setSent ] = useState( null );
	const set = ( patch ) => setDraft( { ...draft, ...patch } );
	const invalid = error?.details || {};

	const send = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( null );
		setSent( null );
		try {
			const { ticket } = await api.post( '/support/requests', draft );
			setSent( { ticket, to: draft.reply_to } );
			setDraft( empty() );
		} catch ( err ) {
			// The text stays, so nothing is lost.
			setError( err );
		}
		setBusy( false );
	};

	const elsewhere = (
		<a href={ HELP } target="_blank" rel="noreferrer">
			{ __( 'Ask on kwazi.eu', 'kwazi' ) }
		</a>
	);

	return (
		<div className="kw-screen kw-help-center kw-article">
			<BackToHelp />
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Ask Kwazi support', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'Didn’t find the answer in the help articles? Ask us.',
							'kwazi'
						) }
					</p>
				</div>
			</header>

			<section className="kw-card kw-form">
				<ErrorNotice error={ status.error } />
				{ ! status.data && ! status.error && <Loading /> }
				{ status.data && ! status.data.live && (
					<Notice status="info">
						{ __(
							'For now you ask your question on kwazi.eu, and we answer by email.',
							'kwazi'
						) }{ ' ' }
						{ elsewhere }
					</Notice>
				) }
				{ status.data?.live && (
					<form className="kw-form" onSubmit={ send } noValidate>
						{ sent && (
							<Notice status="success">
								{ sent.ticket
									? sprintf(
											/* translators: 1: ticket number, 2: email address */
											__(
												'Thanks, we got your message (ticket %1$s). We reply to %2$s.',
												'kwazi'
											),
											sent.ticket,
											sent.to
										)
									: sprintf(
											/* translators: %s: email address */
											__(
												'Thanks, we got your message. We reply to %s.',
												'kwazi'
											),
											sent.to
										) }
							</Notice>
						) }
						{ error && 'kwazi_invalid' !== error.code && (
							<Notice status="error">
								{ error.message }{ ' ' }
								{ 'kwazi_unavailable' === error.code &&
									elsewhere }
							</Notice>
						) }
						<fieldset disabled={ busy } className="kw-form">
							<Field
								label={ __( 'What is it about?', 'kwazi' ) }
								error={ invalid.type }
							>
								<select
									value={ draft.type }
									onChange={ ( e ) =>
										set( { type: e.target.value } )
									}
								>
									<option value="question">
										{ __( 'A question', 'kwazi' ) }
									</option>
									<option value="bug">
										{ __(
											'Something doesn’t work',
											'kwazi'
										) }
									</option>
									<option value="idea">
										{ __( 'An idea', 'kwazi' ) }
									</option>
								</select>
							</Field>
							<Field
								label={ __( 'Subject', 'kwazi' ) }
								error={ invalid.subject }
							>
								<input
									type="text"
									maxLength={ 150 }
									value={ draft.subject }
									onChange={ ( e ) =>
										set( { subject: e.target.value } )
									}
								/>
							</Field>
							<Field
								label={ __( 'Message', 'kwazi' ) }
								error={ invalid.message }
								hint={
									'bug' === draft.type
										? __(
												'What did you do, what did you expect, and what happened instead?',
												'kwazi'
											)
										: undefined
								}
							>
								<textarea
									rows={ 6 }
									maxLength={ 5000 }
									value={ draft.message }
									onChange={ ( e ) =>
										set( { message: e.target.value } )
									}
								/>
							</Field>
							<Field
								label={ __( 'Reply to', 'kwazi' ) }
								error={ invalid.reply_to }
							>
								<input
									type="email"
									value={ draft.reply_to }
									onChange={ ( e ) =>
										set( { reply_to: e.target.value } )
									}
								/>
							</Field>
							<Check
								checked={ draft.include_environment }
								onChange={ ( on ) =>
									set( { include_environment: on } )
								}
							>
								{ __(
									'Send technical info along (versions and apps that are on). It helps us find the cause faster.',
									'kwazi'
								) }
							</Check>
							<details className="kw-setup__payload">
								<summary>
									{ __(
										'See exactly what is sent',
										'kwazi'
									) }
								</summary>
								<pre>
									{ JSON.stringify(
										status.data.environment,
										null,
										2
									) }
								</pre>
							</details>
							<p className="kw-muted">
								{ __(
									'We only receive what you type here and, if ticked, the technical info. Never your contacts or other data.',
									'kwazi'
								) }
							</p>
							<div className="kw-actions">
								<Button variant="primary" type="submit">
									{ __( 'Send to Kwazi support', 'kwazi' ) }
								</Button>
							</div>
						</fieldset>
					</form>
				) }
			</section>
		</div>
	);
}
