/**
 * Export as CSV with a choice of separator: contacts (all that match, or a selection) and organizations.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { download } from '../lib/api';
import { Button, ErrorNotice, Field } from './ui';

/**
 * Export dialog.
 *
 * @param {Object}   props         Props.
 * @param {string}   props.title   Dialog title.
 * @param {string}   props.text    What is exported, e.g. "12 contacts match the filters".
 * @param {number}   props.count   Rows that will be exported.
 * @param {string}   props.path    Export route, e.g. /exports/contacts.csv.
 * @param {string}   props.name    File name prefix, e.g. contacts.
 * @param {Object}   props.query   Filters for the route.
 * @param {Function} props.onClose Close handler.
 * @return {Element} Dialog.
 */
export default function ExportDialog( {
	title,
	text,
	count,
	path,
	name,
	query,
	onClose,
} ) {
	// Excel in Belgium, the Netherlands, France and Germany expects ";".
	const [ separator, setSeparator ] = useState(
		/^(nl|fr|de)/.test( document.documentElement.lang ) ? ';' : ','
	);
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	return (
		<Modal
			title={ title }
			onRequestClose={ onClose }
			className="kw-modal"
			size="small"
		>
			<p>{ text }</p>
			<Field label={ __( 'Columns separated by', 'kwazi' ) }>
				<select
					value={ separator }
					onChange={ ( e ) => setSeparator( e.target.value ) }
				>
					<option value=";">
						{ __(
							'Semicolon ; (best for Excel in Europe)',
							'kwazi'
						) }
					</option>
					<option value=",">{ __( 'Comma ,', 'kwazi' ) }</option>
				</select>
			</Field>
			<ErrorNotice error={ error } />
			<div className="kw-actions">
				<Button onClick={ onClose }>{ __( 'Cancel', 'kwazi' ) }</Button>
				<Button
					variant="primary"
					disabled={ busy || ! count }
					onClick={ async () => {
						setBusy( true );
						try {
							await download(
								path,
								{ ...query, separator },
								`${ name }-${ new Date()
									.toISOString()
									.slice( 0, 10 ) }.csv`
							);
							onClose();
						} catch ( e ) {
							setError( e );
							setBusy( false );
						}
					} }
				>
					{ __( 'Download CSV', 'kwazi' ) }
				</Button>
			</div>
		</Modal>
	);
}
