/**
 * Integrations → AI assistants: connect a program with one prompt (docs/specs/ai-koppelen.md). Kwazi
 * makes a Kwazi API key named after the program (docs/specs/kwazi-api-sleutels.md, wp.org review 4.7):
 * it works for Kwazi only, with the person's Kwazi rights, and can't change anything else on the
 * website. The key is in the text to paste once; Kwazi keeps only its hash.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { CLIENTS, connectText } from '../lib/connect';
import { api } from '../lib/api';
import { href } from '../lib/router';
import { Button, ErrorNotice, Notice } from './ui';

/**
 * Connect card.
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.status   GET /integrations/ai.
 * @param {() => void} props.onManual Shows the manual steps.
 * @return {Element} Card.
 */
export default function ConnectAssistant( { status, onManual } ) {
	const [ client, setClient ] = useState( CLIENTS[ 0 ].id );
	// The key made in this screen, per program; gone when the screen closes.
	const [ keys, setKeys ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ copied, setCopied ] = useState( false );
	const { connect, adapter } = status;
	const label = CLIENTS.find( ( c ) => c.id === client ).label;
	const key = keys[ client ] || null;

	let blocked = null;
	if ( ! adapter.active ) {
		blocked = __(
			'Switch on the MCP Adapter plugin first (see “What’s ready” above).',
			'kwazi'
		);
	} else if ( ! connect.allowed ) {
		blocked = __(
			'Your role may not make a Kwazi API key. Someone who manages Kwazi can allow it under API & keys.',
			'kwazi'
		);
	}

	const make = async () => {
		setBusy( true );
		setError( null );
		try {
			const made = await api.post( '/api-keys', { name: label } );
			setKeys( ( all ) => ( { ...all, [ client ]: made.key } ) );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const text = key
		? connectText( client, {
				url: adapter.server_url,
				site: connect.site,
				key,
			} )
		: '';

	return (
		<section className="kw-card kw-form">
			<h2>{ __( 'Connect your assistant', 'kwazi' ) }</h2>
			<div
				className="kw-tabs"
				role="tablist"
				aria-label={ __( 'Program', 'kwazi' ) }
			>
				{ CLIENTS.map( ( c ) => (
					<button
						key={ c.id }
						type="button"
						role="tab"
						aria-selected={ client === c.id }
						className={ client === c.id ? 'is-active' : '' }
						onClick={ () => {
							setClient( c.id );
							setCopied( false );
							setError( null );
						} }
					>
						{ c.label }
					</button>
				) ) }
			</div>
			{ blocked ? (
				<Notice status="warning">
					{ blocked }{ ' ' }
					{ ! connect.allowed && adapter.active && (
						<a href={ href( 'integrations/api' ) }>
							{ __( 'API & keys', 'kwazi' ) }
						</a>
					) }
				</Notice>
			) : (
				<div className="kw-assistant">
					<div className="kw-form">
						<p>
							{ sprintf(
								/* translators: %s: program, e.g. Claude Code */
								__(
									'Kwazi makes an API key named %s. It works for Kwazi only, with your Kwazi rights, and can’t change anything else on this website.',
									'kwazi'
								),
								label
							) }
						</p>
						<ErrorNotice error={ error } />
						<div>
							<Button
								variant="primary"
								disabled={ busy || !! key }
								onClick={ make }
							>
								{ __( 'Make key and prompt', 'kwazi' ) }
							</Button>
						</div>
						<p>
							<Button variant="link" onClick={ onManual }>
								{ __(
									'Prefer manual configuration?',
									'kwazi'
								) }
							</Button>
						</p>
					</div>
					<div className="kw-form">
						<textarea
							className="kw-assistant__text"
							readOnly
							rows={ 14 }
							value={ text }
							placeholder={ __(
								'Your prompt appears here.',
								'kwazi'
							) }
							aria-label={ __( 'Prompt to paste', 'kwazi' ) }
							onFocus={ ( e ) => e.target.select() }
						/>
						{ key && (
							<>
								<div>
									<Button
										onClick={ () => {
											window.navigator.clipboard?.writeText(
												text
											);
											setCopied( true );
										} }
									>
										{ copied
											? __( 'Copied', 'kwazi' )
											: __( 'Copy', 'kwazi' ) }
									</Button>
								</div>
								<Notice status="info">
									{ sprintf(
										/* translators: %s: program, e.g. Claude Code */
										__(
											'Paste the prompt in %s. Kwazi doesn’t keep the key, so copy it now. Stop using it? Revoke the key under',
											'kwazi'
										),
										label
									) }{ ' ' }
									<a href={ href( 'integrations/api' ) }>
										{ __( 'API & keys', 'kwazi' ) }
									</a>
									.
								</Notice>
							</>
						) }
					</div>
				</div>
			) }
		</section>
	);
}
