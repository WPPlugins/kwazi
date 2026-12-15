/**
 * Apps (mockup Apps): turn Forms, Booking and installed add-ons on or off. Its own place in the
 * menu. An app that is off is gone everywhere (screens, API, AI assistants, website); its data stays.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { Check, ErrorNotice, Loading } from '../components/ui';

/**
 * Apps screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsApps() {
	const apps = useResource( '/apps' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	const toggle = async ( id, enabled ) => {
		setBusy( true );
		setError( null );
		try {
			await api.patch( `/apps/${ id }`, { enabled } );
			// Menus and screens come from the page: load it again.
			window.location.reload();
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Apps', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'Turn on what you need. Everything here works together on the same contacts and calendar.',
							'kwazi'
						) }
					</p>
				</div>
			</header>
			<ErrorNotice error={ apps.error || error } />
			{ ! apps.data && ! apps.error && <Loading /> }
			{ apps.data && (
				<section className="kw-form">
					<h2>{ __( 'Included', 'kwazi' ) }</h2>
					<div className="kw-app-cards">
						{ apps.data.map( ( app ) => (
							<div key={ app.id } className="kw-card kw-app-card">
								<div className="kw-app-card__head">
									<h3>{ app.name }</h3>
									{ app.always_on ? (
										<span className="kw-muted">
											{ __( 'Always on', 'kwazi' ) }
										</span>
									) : (
										<Check
											checked={ app.enabled }
											disabled={ busy }
											onChange={ ( on ) =>
												toggle( app.id, on )
											}
										>
											{ __( 'On', 'kwazi' ) }
										</Check>
									) }
								</div>
								<p className="kw-muted">{ app.description }</p>
							</div>
						) ) }
					</div>
					<p className="kw-muted">
						{ __(
							'Turning an app off hides it everywhere: in the menu, on your website and for connected apps. Nothing is deleted: turn it back on and everything is there again.',
							'kwazi'
						) }
					</p>
				</section>
			) }
		</div>
	);
}
