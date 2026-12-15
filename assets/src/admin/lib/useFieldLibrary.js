/**
 * The field library, for the form builder and the submissions screen.
 */
import { useResource } from './api';

/**
 * Custom fields of every entity a form can fill in.
 *
 * @return {{fields: Object, loading: boolean, reload: () => void}} Fields by entity.
 */
export default function useFieldLibrary() {
	const contact = useResource( '/fields', { entity: 'contact' } );
	const organization = useResource( '/fields', { entity: 'organization' } );
	const submission = useResource( '/fields', { entity: 'submission' } );
	return {
		fields: {
			contact: contact.data || [],
			organization: organization.data || [],
			submission: submission.data || [],
		},
		loading: ! contact.data || ! organization.data || ! submission.data,
		reload: () => {
			contact.reload();
			organization.reload();
			submission.reload();
		},
	};
}
