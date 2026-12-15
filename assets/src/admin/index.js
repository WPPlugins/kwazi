/**
 * Kwazi admin app. One React app for wp-admin (and later the staff portal):
 * routing happens here, data comes only from the REST API (B13).
 */
import {
	createRoot,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import '@fontsource/montserrat/latin-400.css';
import '@fontsource/montserrat/latin-500.css';
import '@fontsource/montserrat/latin-600.css';
import '@fontsource/montserrat/latin-700.css';
import '@fontsource/montserrat/latin-800.css';
import './app.scss';
import config from './lib/config';
import { resolveRoute, useRoute } from './lib/router';
import { AppContext } from './lib/context';
import Layout from './components/Layout';
import { EmptyState, ScreenBoundary } from './components/ui';
import Overview from './screens/Overview';
import Requests from './screens/Requests';
import ContactsList from './screens/ContactsList';
import ContactDetail from './screens/ContactDetail';
import ContactForm from './screens/ContactForm';
import ContactImport from './screens/ContactImport';
import OrganizationsList from './screens/OrganizationsList';
import OrganizationDetail from './screens/OrganizationDetail';
import OrganizationForm from './screens/OrganizationForm';
import OrganizationDuplicates from './screens/OrganizationDuplicates';
import SettingsFields from './screens/SettingsFields';
import SettingsBooking from './screens/SettingsBooking';
import SettingsPortal from './screens/SettingsPortal';
import SettingsRoles from './screens/SettingsRoles';
import SettingsApps from './screens/SettingsApps';
import SettingsGeneral from './screens/SettingsGeneral';
import Setup from './screens/Setup';
import SettingsPrivacy from './screens/SettingsPrivacy';
import SettingsAppearance from './screens/SettingsAppearance';
import IntegrationsWebhooks from './screens/IntegrationsWebhooks';
import WebhookDeliveries from './screens/WebhookDeliveries';
import IntegrationsAudit from './screens/IntegrationsAudit';
import IntegrationsApi from './screens/IntegrationsApi';
import IntegrationsAi from './screens/IntegrationsAi';
import IntegrationsApps from './screens/IntegrationsApps';
import Support from './screens/Support';
import SupportAsk from './screens/SupportAsk';
import HelpArticle from './screens/HelpArticle';
import FormsList from './screens/FormsList';
import FormBuilder from './screens/FormBuilder';
import Submissions from './screens/Submissions';
import ServicesTeam from './screens/ServicesTeam';
import Calendar from './screens/Calendar';
import NewAppointment from './screens/NewAppointment';

const DEFAULT_ROUTES = {
	dashboard: 'overview',
	contacts: 'contacts',
	calendar: 'calendar',
	forms: 'forms',
	settings: 'settings/general',
};

const SCREENS = {
	Overview,
	Requests,
	ContactsList,
	ContactDetail,
	ContactForm,
	ContactImport,
	OrganizationsList,
	OrganizationDetail,
	OrganizationForm,
	OrganizationDuplicates,
	SettingsFields,
	SettingsBooking,
	SettingsPortal,
	SettingsRoles,
	SettingsApps,
	SettingsGeneral,
	Setup,
	SettingsPrivacy,
	SettingsAppearance,
	IntegrationsWebhooks,
	WebhookDeliveries,
	IntegrationsAudit,
	IntegrationsApi,
	IntegrationsAi,
	IntegrationsApps,
	Support,
	SupportAsk,
	HelpArticle,
	FormsList,
	FormBuilder,
	Submissions,
	ServicesTeam,
	Calendar,
	NewAppointment,
};

/**
 * The element for a resolved route.
 *
 * @param {{screen: string, id: (string|undefined)}} route Resolved route.
 * @return {Element} Screen element.
 */
function screenFor( { screen, id } ) {
	if ( 'ContactImport' === screen && ! config.can.import ) {
		return (
			<EmptyState
				title={ __(
					'You don’t have permission to import contacts.',
					'kwazi'
				) }
			/>
		);
	}
	if (
		( screen.startsWith( 'Integrations' ) ||
			'WebhookDeliveries' === screen ) &&
		! config.can.integrations
	) {
		return (
			<EmptyState
				title={ __(
					'You don’t have access to Integrations.',
					'kwazi'
				) }
			/>
		);
	}
	if (
		( screen.startsWith( 'Settings' ) || 'Setup' === screen ) &&
		! config.can.manage
	) {
		return (
			<EmptyState
				title={ __( 'You don’t have access to Settings.', 'kwazi' ) }
			/>
		);
	}
	const Screen = SCREENS[ screen ];
	if ( ! Screen ) {
		return (
			<EmptyState
				title={ __(
					'Choose a page in the menu to continue.',
					'kwazi'
				) }
			/>
		);
	}
	// A new key per record, so a screen never shows the previous record's state.
	return <Screen key={ id || screen } id={ id } />;
}

// The team, as GET /team gives it (inlined by the server: one request less on every screen).
const TEAM = config.team || [];

/**
 * The app.
 *
 * @return {Element} App.
 */
function App() {
	const hashParts = useRoute();
	const [ flash, setFlash ] = useState( null );
	const main = useRef();
	const first = useRef( true );
	// The setup guide opens by itself on the dashboard until it is done or skipped.
	const start =
		'dashboard' === config.route && config.setup && ! config.setup.dismissed
			? 'setup'
			: DEFAULT_ROUTES[ config.route ] || config.route;
	const parts = hashParts.length ? hashParts : start.split( '/' );
	const route = resolveRoute( parts );
	const { section } = route;
	const element = screenFor( route );

	// After navigating inside the app, move focus to the new screen, as a page load would.
	useEffect( () => {
		if ( first.current ) {
			first.current = false;
			return;
		}
		main.current?.querySelector( '.kw-main' )?.focus();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ parts.join( '/' ) ] );

	const value = useMemo(
		() => ( {
			team: TEAM,
			teamNames: Object.fromEntries(
				TEAM.map( ( m ) => [ m.id, m.name ] )
			),
			flash,
			setFlash,
		} ),
		[ flash ]
	);

	return (
		<AppContext.Provider value={ value }>
			<div ref={ main }>
				<Layout section={ section }>
					<ScreenBoundary key={ parts.join( '/' ) }>
						{ element }
					</ScreenBoundary>
				</Layout>
			</div>
		</AppContext.Provider>
	);
}

const root = document.getElementById( 'kwazi-app' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
