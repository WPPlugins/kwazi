/**
 * Forms list (mockup 11): every form with its submissions of the last 30 days.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import {
	bookingUseLabel,
	formState,
	formSummary,
	usedOnSummary,
} from '../lib/forms';
import { href, navigate } from '../lib/router';
import { useFlash } from '../lib/context';
import config from '../lib/config';
import { DeleteFormDialog } from '../components/FormBuilderParts';
import {
	Button,
	ButtonLink,
	EmptyState,
	ErrorNotice,
	Loading,
	Notice,
} from '../components/ui';

/**
 * Forms list screen.
 *
 * @return {Element} Screen.
 */
export default function FormsList() {
	const forms = useResource( '/forms' );
	const [ message, setMessage ] = useFlash();
	const [ error, setError ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );

	const duplicate = async ( form ) => {
		try {
			const copy = await api.post( `/forms/${ form.id }/duplicate` );
			navigate( `forms/${ copy.id }` );
		} catch ( err ) {
			setError( err );
		}
	};

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Forms', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'Forms on your website add people to your contacts automatically.',
							'kwazi'
						) }
					</p>
				</div>
				<div className="kw-header__actions">
					<ButtonLink href={ href( 'forms/submissions' ) }>
						{ __( 'All submissions', 'kwazi' ) }
					</ButtonLink>
					{ config.can.forms && (
						<ButtonLink
							variant="primary"
							href={ href( 'forms/new' ) }
						>
							{ __( '+ New form', 'kwazi' ) }
						</ButtonLink>
					) }
				</div>
			</header>
			{ message && (
				<Notice status="success" onDismiss={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<ErrorNotice error={ error || forms.error } />
			{ ! forms.data && ! forms.error && <Loading /> }
			{ forms.data && ! forms.data.length && (
				<EmptyState title={ __( 'No forms yet.', 'kwazi' ) }>
					{ config.can.forms && (
						<ButtonLink
							variant="primary"
							href={ href( 'forms/new' ) }
						>
							{ __( '+ New form', 'kwazi' ) }
						</ButtonLink>
					) }
				</EmptyState>
			) }
			{ forms.data?.length > 0 && (
				<div className="kw-table-wrap">
					<table className="kw-table">
						<thead>
							<tr>
								<th scope="col">{ __( 'Name', 'kwazi' ) }</th>
								<th scope="col">
									{ __( 'Submissions (30 days)', 'kwazi' ) }
								</th>
								<th scope="col">
									{ __( 'Blocked as spam', 'kwazi' ) }
								</th>
								<th scope="col">{ __( 'Status', 'kwazi' ) }</th>
								<th scope="col">
									<span className="screen-reader-text">
										{ __( 'Actions', 'kwazi' ) }
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ forms.data.map( ( form ) => (
								<tr key={ form.id }>
									<td>
										<a
											className="kw-name"
											href={ href(
												config.can.forms
													? `forms/${ form.id }`
													: `forms/${ form.id }/submissions`
											) }
										>
											{ form.name }
										</a>
										<div className="kw-muted">
											{ formSummary( form.definition ) }
										</div>
										<div className="kw-muted">
											{ usedOnSummary( form.used_on ) }
										</div>
										{ form.booking && (
											<div className="kw-booking-use">
												{ bookingUseLabel(
													form.booking
												) }
											</div>
										) }
									</td>
									<td>{ form.submissions_30d }</td>
									<td className="kw-muted">
										{ form.spam_30d }
									</td>
									<td>
										<span
											className={ `kw-pill kw-pill--${
												{
													publish: 'customer',
													not_placed: 'lead',
													draft: 'inactive',
												}[ formState( form ) ]
											}` }
										>
											{
												{
													publish: __(
														'Published',
														'kwazi'
													),
													not_placed: __(
														'Not on a page',
														'kwazi'
													),
													draft: __(
														'Draft',
														'kwazi'
													),
												}[ formState( form ) ]
											}
										</span>
									</td>
									<td className="kw-nowrap">
										<a
											href={ href(
												`forms/${ form.id }/submissions`
											) }
										>
											{ __( 'Submissions', 'kwazi' ) }
										</a>
										{ config.can.forms && (
											<>
												{ ' · ' }
												<Button
													variant="link"
													onClick={ () =>
														duplicate( form )
													}
												>
													{ __(
														'Make a copy',
														'kwazi'
													) }
												</Button>
												{ ' · ' }
												<Button
													variant="link"
													onClick={ () =>
														setDeleting( form )
													}
												>
													{ __( 'Delete', 'kwazi' ) }
												</Button>
											</>
										) }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
			{ deleting && (
				<DeleteFormDialog
					form={ deleting }
					onCancel={ () => setDeleting( null ) }
					onError={ ( err ) => {
						setDeleting( null );
						setError( err );
					} }
					onDeleted={ () => {
						setDeleting( null );
						setMessage( __( 'Form moved to the trash.', 'kwazi' ) );
						forms.reload();
					} }
				/>
			) }
			<div className="kw-stats">
				<div className="kw-card kw-card--tip">
					<b>{ __( 'Let your AI assistant build one', 'kwazi' ) }</b>
					<p className="kw-muted">
						{ __(
							'Connected an AI assistant? Ask it: “Create a quote request form and put it on the Contact page.”',
							'kwazi'
						) }
					</p>
				</div>
			</div>
		</div>
	);
}
