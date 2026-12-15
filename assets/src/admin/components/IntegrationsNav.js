/**
 * Sections of Integrations (Fase 4).
 */
import { __ } from '@wordpress/i18n';
import { SubNav } from './ui';

/**
 * Side navigation of Integrations.
 *
 * @param {Object} props         Props.
 * @param {string} props.current Current section.
 * @return {Element} Navigation.
 */
export default function IntegrationsNav( { current } ) {
	const sections = [
		[ 'apps', __( 'Connect apps', 'kwazi' ) ],
		[ 'api', __( 'API & keys', 'kwazi' ) ],
		[ 'webhooks', __( 'Webhooks', 'kwazi' ) ],
		[ 'ai', __( 'AI assistants', 'kwazi' ) ],
		[ 'audit-log', __( 'Audit log', 'kwazi' ) ],
	];
	return (
		<SubNav
			title={ __( 'Integrations', 'kwazi' ) }
			label={ __( 'Integrations sections', 'kwazi' ) }
			current={ current }
			items={ sections.map( ( [ key, label ] ) => [
				key,
				label,
				`#/integrations/${ key }`,
			] ) }
		/>
	);
}
