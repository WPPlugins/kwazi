/**
 * Integrations → AI assistants (mockup AI): connect Claude, Codex, Cursor or another MCP assistant. The
 * assistant works as the connected user, with that user's rights; Kwazi decides which of its
 * abilities an assistant may use at all.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useResource } from '../lib/api';
import { href } from '../lib/router';
import IntegrationsNav from '../components/IntegrationsNav';
import ConnectAssistant from '../components/ConnectAssistant';
import { Button, ErrorNotice, Loading, Notice } from '../components/ui';

/**
 * AI assistants screen.
 *
 * @return {Element} Screen.
 */
export default function IntegrationsAi() {
	const status = useResource( '/integrations/ai' );
	const [ copied, setCopied ] = useState( false );
	const [ manual, setManual ] = useState( false );
	const data = status.data;
	const copy = ( value ) => {
		window.navigator.clipboard?.writeText( value );
		setCopied( true );
	};

	return (
		<div className="kw-screen kw-settings">
			<IntegrationsNav current="ai" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'AI assistants', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'Let an AI assistant such as Claude, Codex or Cursor work in Kwazi for you: look up contacts, book appointments, build forms. It uses your own subscription and can only do what you’re allowed to do.',
								'kwazi'
							) }
						</p>
					</div>
				</header>
				<ErrorNotice error={ status.error } />
				{ ! data && ! status.error && <Loading /> }
				{ data && (
					<div className="kw-form">
						<section className="kw-card kw-form">
							<h2>{ __( 'What’s ready', 'kwazi' ) }</h2>
							<ul className="kw-plain-list kw-ai-status">
								<li>
									{ data.abilities_api ? '✓ ' : '! ' }
									{ data.abilities_api
										? __(
												'WordPress is ready for AI assistants.',
												'kwazi'
											)
										: __(
												'Your WordPress is too old for AI assistants: update to version 6.9 or later.',
												'kwazi'
											) }
								</li>
								<li>
									{ '✓ ' }
									{ sprintf(
										/* translators: %d: number of abilities */
										_n(
											'Kwazi offers %d action to assistants.',
											'Kwazi offers %d actions to assistants.',
											data.abilities.length,
											'kwazi'
										),
										data.abilities.length
									) }
								</li>
								<li>
									{ data.adapter.active ? '✓ ' : '! ' }
									{ data.adapter.active &&
										sprintf(
											/* translators: %s: version */
											__(
												'The MCP Adapter plugin (version %s) is on.',
												'kwazi'
											),
											data.adapter.version
										) }
									{ ! data.adapter.active &&
										( data.adapter.installed
											? __(
													'The MCP Adapter plugin is installed but not switched on.',
													'kwazi'
												)
											: __(
													'One more thing is needed: the free MCP Adapter plugin. It lets your assistant talk to Kwazi.',
													'kwazi'
												) ) }{ ' ' }
									{ ! data.adapter.active &&
										data.adapter.get_url && (
											<a href={ data.adapter.get_url }>
												{ data.adapter.installed
													? __(
															'Switch it on',
															'kwazi'
														)
													: __(
															'Install the MCP Adapter plugin',
															'kwazi'
														) }
											</a>
										) }
								</li>
							</ul>
						</section>

						<ConnectAssistant
							status={ data }
							onManual={ () => setManual( true ) }
						/>

						{ manual && (
							<section className="kw-card kw-form">
								<h2>
									{ __(
										'Connect your assistant in 3 steps',
										'kwazi'
									) }
								</h2>
								<ol className="kw-ai-steps">
									<li>
										{ __(
											'Make a Kwazi API key named after your assistant (for example “Claude”) under',
											'kwazi'
										) }{ ' ' }
										<a href={ href( 'integrations/api' ) }>
											{ __( 'API & keys', 'kwazi' ) }
										</a>
										.{ ' ' }
										{ sprintf(
											/* translators: %s: list of roles */
											__(
												'Roles that can connect: %s.',
												'kwazi'
											),
											data.connect_roles
												.map( ( r ) => r.name )
												.join( ', ' )
										) }
									</li>
									<li>
										{ __(
											'In your assistant, add a custom connector with this address:',
											'kwazi'
										) }
										<span className="kw-code">
											<code>
												{ data.adapter.server_url }
											</code>
											<Button
												variant="link"
												onClick={ () =>
													copy(
														data.adapter.server_url
													)
												}
											>
												{ copied
													? __( 'Copied', 'kwazi' )
													: __( 'Copy', 'kwazi' ) }
											</Button>
										</span>
										<span className="kw-muted">
											{ __(
												'Send the key as a header: Authorization: Bearer followed by the key. Using a desktop app without custom connectors? Use mcp-remote with that header.',
												'kwazi'
											) }
										</span>
									</li>
									<li>
										{ __(
											'Ask something like: “Which contacts from Ghent haven’t booked anything in the last 6 months?”',
											'kwazi'
										) }
									</li>
								</ol>
							</section>
						) }

						<section className="kw-card kw-form">
							<h2>{ __( 'What assistants can do', 'kwazi' ) }</h2>
							<Notice status="info">
								{ __(
									'An assistant works as the person who connected it and sees only what that person may see. Deleting things and changing access, security or data sharing can only be done in Kwazi itself.',
									'kwazi'
								) }
							</Notice>
							<h3>{ __( 'Only in Kwazi itself', 'kwazi' ) }</h3>
							<ul className="kw-plain-list kw-abilities">
								{ ( data.in_person || [] ).map( ( title ) => (
									<li key={ title }>{ title }</li>
								) ) }
								{ data.abilities
									.filter( ( a ) => ! a.mcp )
									.map( ( a ) => (
										<li key={ a.name }>{ a.label }</li>
									) ) }
							</ul>
							<details>
								<summary>
									{ sprintf(
										/* translators: %d: number of actions */
										__(
											'Everything an assistant can do (%d)',
											'kwazi'
										),
										data.abilities.filter( ( a ) => a.mcp )
											.length
									) }
								</summary>
								<ul className="kw-plain-list kw-abilities">
									{ data.abilities
										.filter( ( a ) => a.mcp )
										.map( ( a ) => (
											<li key={ a.name }>
												{ a.label }
												{ a.readonly && (
													<span className="kw-muted">
														{ ' · ' }
														{ __(
															'only looks',
															'kwazi'
														) }
													</span>
												) }
											</li>
										) ) }
								</ul>
							</details>
						</section>
					</div>
				) }
			</div>
		</div>
	);
}
