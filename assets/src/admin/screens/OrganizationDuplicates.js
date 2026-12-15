/**
 * Organizations that may be the same: merge them, or mark them as different.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import { duplicateReasons } from '../lib/format';
import { href } from '../lib/router';
import config from '../lib/config';
import MergeDialog from '../components/MergeDialog';
import {
	Button,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
} from '../components/ui';

/**
 * One side of a pair.
 *
 * @param {Object} props              Props.
 * @param {Object} props.organization Organization.
 * @return {Element} Name with details.
 */
function Side( { organization } ) {
	return (
		<div>
			<a href={ href( `organizations/${ organization.id }` ) }>
				<b>{ organization.name }</b>
			</a>
			<div className="kw-muted">
				{ [
					organization.vat_number,
					organization.email,
					organization.city,
				]
					.filter( Boolean )
					.join( ' · ' ) || '—' }
			</div>
		</div>
	);
}

/**
 * An organization as the merge dialog shows it.
 *
 * @param {Object} organization Organization.
 * @return {Object} { id, label, hint }.
 */
const choice = ( organization ) => ( {
	id: organization.id,
	label: organization.name,
	hint: [ organization.vat_number, organization.city ]
		.filter( Boolean )
		.join( ' · ' ),
} );

/**
 * Possible duplicates screen.
 *
 * @return {Element} Screen.
 */
export default function OrganizationDuplicates() {
	const pairs = useResource( '/organizations/possible-duplicates' );
	const [ merging, setMerging ] = useState( null );
	const [ message, setMessage ] = useState( null );
	const [ error, setError ] = useState( null );

	const dismiss = async ( first, second ) => {
		setError( null );
		try {
			await api.post( `/organizations/${ first.id }/not-duplicate`, {
				other_id: second.id,
			} );
			pairs.reload();
		} catch ( err ) {
			setError( err );
		}
	};

	return (
		<div className="kw-screen">
			<a className="kw-back" href={ href( 'organizations' ) }>
				{ __( '← All organizations', 'kwazi' ) }
			</a>
			<h1>{ __( 'Possible duplicates', 'kwazi' ) }</h1>
			<p className="kw-muted">
				{ __(
					'Organizations with the same name (ignoring BV, NV, Ltd…), VAT number or email address.',
					'kwazi'
				) }
			</p>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ error || pairs.error } />

			{ ! pairs.data && ! pairs.error && <Loading /> }
			{ pairs.data && ! pairs.data.length && (
				<EmptyState
					title={ __( 'No possible duplicates.', 'kwazi' ) }
				/>
			) }
			{ pairs.data?.length > 0 && (
				<ul className="kw-list">
					{ pairs.data.map( ( { first, second, reasons } ) => (
						<li
							key={ `${ first.id }-${ second.id }` }
							className="kw-card"
						>
							<p className="kw-muted">
								{ duplicateReasons( reasons ) }
							</p>
							<div className="kw-grid">
								<Side organization={ first } />
								<Side organization={ second } />
							</div>
							{ ( config.can.edit || config.can.delete ) && (
								<div className="kw-actions">
									{ config.can.edit && (
										<Button
											onClick={ () =>
												dismiss( first, second )
											}
										>
											{ __( 'Not a duplicate', 'kwazi' ) }
										</Button>
									) }
									{ config.can.delete &&
										[
											[ first, second ],
											[ second, first ],
										].map( ( [ keep, other ] ) => (
											<Button
												key={ keep.id }
												onClick={ () =>
													setMerging( {
														keep,
														other,
													} )
												}
											>
												{ sprintf(
													/* translators: %s: organization name */
													__(
														'Keep %s and merge',
														'kwazi'
													),
													keep.name
												) }
											</Button>
										) ) }
								</div>
							) }
						</li>
					) ) }
				</ul>
			) }

			{ merging && (
				<MergeDialog
					entity="organizations"
					keep={ choice( merging.keep ) }
					other={ choice( merging.other ) }
					onCancel={ () => setMerging( null ) }
					onMerged={ ( kept, other ) => {
						setMerging( null );
						setMessage(
							sprintf(
								/* translators: 1: merged organization, 2: kept organization */
								__( '%1$s was merged into %2$s.', 'kwazi' ),
								other.label,
								kept.name
							)
						);
						pairs.reload();
					} }
				/>
			) }
		</div>
	);
}
