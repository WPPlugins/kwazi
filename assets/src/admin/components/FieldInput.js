/**
 * The right control for each custom field type.
 */
import { __ } from '@wordpress/i18n';
import { Check, Field } from './ui';

/**
 * Control for one custom field.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.field    Field definition from /fields.
 * @param {*}        props.value    Current value.
 * @param {Function} props.onChange Change handler with the new value.
 * @param {string}   props.error    Error code.
 * @return {Element} Control.
 */
export default function FieldInput( { field, value, onChange, error } ) {
	const text = value ?? '';

	if ( 'checkbox' === field.type ) {
		return (
			<Check
				checked={ '1' === value }
				onChange={ ( on ) => onChange( on ? '1' : '0' ) }
			>
				{ field.label }
			</Check>
		);
	}

	if ( 'choices' === field.type ) {
		const selected = Array.isArray( value ) ? value : [];
		return (
			<fieldset
				className={ `kw-field kw-choices${ error ? ' kw-field--error' : '' }` }
			>
				<legend className="kw-field__label">{ field.label }</legend>
				{ field.options.map( ( option ) => (
					<Check
						key={ option }
						checked={ selected.includes( option ) }
						onChange={ ( on ) =>
							onChange(
								on
									? [ ...selected, option ]
									: selected.filter(
											( item ) => item !== option
										)
							)
						}
					>
						{ option }
					</Check>
				) ) }
			</fieldset>
		);
	}

	let control;
	switch ( field.type ) {
		case 'long_text':
			control = (
				<textarea
					rows="3"
					value={ text }
					onChange={ ( e ) => onChange( e.target.value ) }
				/>
			);
			break;
		case 'dropdown':
			control = (
				<select
					value={ text }
					onChange={ ( e ) => onChange( e.target.value ) }
				>
					<option value="">{ __( '— Choose —', 'kwazi' ) }</option>
					{ field.options.map( ( option ) => (
						<option key={ option } value={ option }>
							{ option }
						</option>
					) ) }
				</select>
			);
			break;
		default: {
			const types = {
				email: 'email',
				phone: 'tel',
				url: 'url',
				number: 'number',
				date: 'date',
			};
			control = (
				<input
					type={ types[ field.type ] || 'text' }
					value={ text }
					step={ 'number' === field.type ? 'any' : undefined }
					onChange={ ( e ) => onChange( e.target.value ) }
				/>
			);
		}
	}

	return (
		<Field label={ field.label } error={ error }>
			{ control }
		</Field>
	);
}

/**
 * A stored value as text, for lists and detail pages.
 *
 * @param {Object} field Field definition.
 * @param {*}      value Value.
 * @return {string} Text.
 */
export function fieldText( field, value ) {
	if ( value === undefined || value === null || value === '' ) {
		return '—';
	}
	if ( 'checkbox' === field.type ) {
		return '1' === value ? __( 'Yes', 'kwazi' ) : __( 'No', 'kwazi' );
	}
	return Array.isArray( value ) ? value.join( ', ' ) : String( value );
}
