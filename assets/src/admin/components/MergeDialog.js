/**
 * Merge two contacts or two organizations: pick the duplicate (or get it handed in), read what happens, confirm.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api } from '../lib/api';
import { contactName } from '../lib/format';
import Picker from './Picker';
import { Button, Check, ErrorNotice } from './ui';

const SEARCH = {
	contacts: async ( term ) =>
		(
			await api.get( '/contacts', { search: term, per_page: 8 } )
		).items.map( ( c ) => ( {
			id: c.id,
			label: contactName( c ),
			hint: c.email || c.phone,
		} ) ),
	organizations: async ( term ) =>
		(
			await api.get( '/organizations', { search: term, per_page: 8 } )
		).items.map( ( o ) => ( {
			id: o.id,
			label: o.name,
			hint: [ o.vat_number, o.city ].filter( Boolean ).join( ' · ' ),
		} ) ),
};

/**
 * "Name (email)": names alone are not enough when two records share one.
 *
 * @param {Object} record { label, hint }.
 * @return {string} Name with its distinguishing detail.
 */
const named = ( record ) =>
	record.hint
		? sprintf(
				/* translators: 1: name, 2: email, VAT number or city */
				__( '%1$s (%2$s)', 'kwazi' ),
				record.label,
				record.hint
			)
		: record.label;

/**
 * Merge dialog. The kept record stays; the other one merges into it and is deleted.
 *
 * @param {Object}                                props          Props.
 * @param {string}                                props.entity   contacts or organizations.
 * @param {Object}                                props.keep     Kept record: { id, label }.
 * @param {Object}                                props.other    The duplicate when already known: { id, label }.
 * @param {(kept: Object, other: Object) => void} props.onMerged Called with the kept record as the API returns it, and the other.
 * @param {() => void}                            props.onCancel Closes the dialog.
 * @return {Element} Dialog.
 */
export default function MergeDialog( {
	entity,
	keep,
	other: given = null,
	onMerged,
	onCancel,
} ) {
	const [ other, setOther ] = useState( given );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ canAsk, setCanAsk ] = useState( false );
	const [ ask, setAsk ] = useState( false );

	// B69: when the duplicate had marketing consent, the address that stays can be asked for it.
	useEffect( () => {
		setCanAsk( false );
		setAsk( false );
		if ( 'contacts' !== entity || ! other ) {
			return;
		}
		Promise.all( [
			api.get( `/contacts/${ keep.id }` ),
			api.get( `/contacts/${ other.id }` ),
		] )
			.then( ( [ a, b ] ) =>
				setCanAsk(
					'subscribed' === b.marketing &&
						!! a.email &&
						a.email !== b.email &&
						[ 'none', 'pending' ].includes( a.marketing )
				)
			)
			.catch( () => setCanAsk( false ) );
	}, [ entity, keep.id, other ] );

	const merge = async () => {
		setBusy( true );
		setError( null );
		try {
			const kept = await api.post( `/${ entity }/${ keep.id }/merge`, {
				other_id: other.id,
				...( canAsk && ask ? { ask_marketing: true } : {} ),
			} );
			onMerged( kept, other );
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: name of the record that stays */
				__( 'Merge into %s', 'kwazi' ),
				keep.label
			) }
			onRequestClose={ onCancel }
			className="kw-modal"
			size="medium"
		>
			<ErrorNotice error={ error } />
			{ other ? (
				<>
					<p>
						{ sprintf(
							/* translators: 1: record that disappears, 2: record that stays */
							__(
								'%1$s is combined into %2$s and then deleted. %2$s keeps its own details and only gets what it was missing from %1$s. Notes, appointments and everything else move along. Details that were different are saved on the timeline, except a different email address of %1$s: that is removed, so it no longer leads to %2$s.',
								'kwazi'
							),
							named( other ),
							named( keep )
						) }
					</p>
					{ canAsk && (
						<Check checked={ ask } onChange={ setAsk }>
							{ sprintf(
								/* translators: %s: record that stays */
								__(
									'The duplicate agreed to marketing emails. Ask %s by email to agree as well.',
									'kwazi'
								),
								named( keep )
							) }
						</Check>
					) }
					{ ! given && (
						<Button
							variant="link"
							onClick={ () => setOther( null ) }
						>
							{ __( 'Choose another', 'kwazi' ) }
						</Button>
					) }
				</>
			) : (
				<Picker
					label={ __( 'Which one is the duplicate?', 'kwazi' ) }
					placeholder={ __( 'Search by name…', 'kwazi' ) }
					search={ async ( term ) =>
						( await SEARCH[ entity ]( term ) ).filter(
							( item ) => item.id !== keep.id
						)
					}
					onPick={ setOther }
				/>
			) }
			<div className="kw-actions">
				<Button onClick={ onCancel }>
					{ __( 'Cancel', 'kwazi' ) }
				</Button>
				<Button
					variant="danger"
					disabled={ ! other || busy }
					onClick={ merge }
				>
					{ __( 'Merge', 'kwazi' ) }
				</Button>
			</div>
		</Modal>
	);
}
