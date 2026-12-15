/**
 * Type-ahead picker: search, pick a result, or create a new one by name.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useId, useState } from '@wordpress/element';
import { useDebounced } from './ui';

/**
 * Picker.
 *
 * @param {Object}   props             Props.
 * @param {string}   props.label       Label.
 * @param {string}   props.placeholder Placeholder.
 * @param {Function} props.search      async (term) => [{ id, label, hint }].
 * @param {Function} props.onPick      Called with the picked item, or { id: null, label } to create.
 * @param {boolean}  props.allowCreate Offer "Create …" for unknown names.
 * @return {Element} Picker.
 */
export default function Picker( {
	label,
	placeholder,
	search,
	onPick,
	allowCreate = false,
} ) {
	const id = useId();
	const [ term, setTerm ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const debounced = useDebounced( term, 250 );

	useEffect( () => {
		let alive = true;
		if ( debounced.trim().length < 2 ) {
			setResults( [] );
			return;
		}
		search( debounced.trim() )
			.then( ( items ) => alive && setResults( items ) )
			.catch( () => alive && setResults( [] ) );
		return () => {
			alive = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ debounced ] );

	const pick = ( item ) => {
		onPick( item );
		setTerm( '' );
		setResults( [] );
	};
	const exact = results.some(
		( r ) => r.label.toLowerCase() === term.trim().toLowerCase()
	);

	return (
		<div className="kw-picker">
			<label className="kw-field" htmlFor={ id }>
				<span className="kw-field__label">{ label }</span>
			</label>
			<input
				id={ id }
				type="text"
				value={ term }
				placeholder={ placeholder }
				autoComplete="off"
				onChange={ ( e ) => setTerm( e.target.value ) }
			/>
			{ term.trim().length >= 2 && (
				<ul
					className="kw-picker__results"
					aria-label={ __( 'Suggestions', 'kwazi' ) }
				>
					{ results.map( ( item ) => (
						<li key={ item.id }>
							<button
								type="button"
								onClick={ () => pick( item ) }
							>
								<b>{ item.label }</b>
								{ item.hint && (
									<span className="kw-muted">
										{ ' ' }
										· { item.hint }
									</span>
								) }
							</button>
						</li>
					) ) }
					{ allowCreate && ! exact && (
						<li>
							<button
								type="button"
								onClick={ () =>
									pick( { id: null, label: term.trim() } )
								}
							>
								{ sprintf(
									/* translators: %s: name typed by the user */
									__( 'Create “%s”', 'kwazi' ),
									term.trim()
								) }
							</button>
						</li>
					) }
					{ ! allowCreate && ! results.length && (
						<li className="kw-muted kw-picker__none">
							{ __( 'No matches', 'kwazi' ) }
						</li>
					) }
				</ul>
			) }
		</div>
	);
}
