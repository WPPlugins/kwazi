/**
 * Live preview of a form (V9): the same markup and classes as on the website (FormRenderer), styled
 * by form.css and the style variables, updated while editing, without saving. Fonts and colours of
 * the theme are not in wp-admin: "Preview on the site" shows those.
 */
import { __ } from '@wordpress/i18n';
import config from '../lib/config';
import { elementLabel } from '../lib/forms';
import { styleVariables } from '../lib/style';
import Icon from './Icon';

const STANDARD_TYPES = {
	'contact.email': 'email',
	'organization.email': 'email',
	'contact.phone': 'tel',
	'organization.phone': 'tel',
	'organization.website': 'url',
};

const INPUT_TYPES = {
	email: 'email',
	phone: 'tel',
	url: 'url',
	number: 'number',
	date: 'date',
};

/**
 * The custom field behind a target, if any.
 *
 * @param {string} target Target.
 * @param {Object} fields Field library by entity.
 * @return {Object|null} Field.
 */
function customField( target, fields ) {
	const [ entity, kind, key ] = target.split( '.' );
	return 'fields' === kind
		? ( fields[ entity ] || [] ).find( ( f ) => f.key === key ) || null
		: null;
}

/**
 * One input as on the website (not interactive: a preview).
 *
 * @param {Object} props         Props.
 * @param {Object} props.element Field element.
 * @param {Object} props.fields  Field library.
 * @param {string} props.id      Element id.
 * @return {Element} Field.
 */
function PreviewField( { element, fields, id } ) {
	const field = customField( element.target, fields );
	const type = field ? field.type : 'text';
	const label = elementLabel( element, fields );
	const mark = element.required && (
		<span className="kwazi-form__required" aria-hidden="true">
			{ ' *' }
		</span>
	);
	const help = element.help && (
		<p className="kwazi-form__help">{ element.help }</p>
	);
	const width = `kwazi-form__field kwazi-form__w-${ element.width || 100 }`;
	if ( [ 'choices', 'checkbox' ].includes( type ) ) {
		const options = 'checkbox' === type ? [ label ] : field?.options || [];
		return (
			<fieldset className={ width }>
				{ 'choices' === type && (
					<legend>
						{ label }
						{ mark }
					</legend>
				) }
				{ options.map( ( option, i ) => (
					<label
						key={ option }
						className="kwazi-form__check"
						htmlFor={ `${ id }-${ i }` }
					>
						<input
							id={ `${ id }-${ i }` }
							type="checkbox"
							tabIndex={ -1 }
							readOnly
						/>{ ' ' }
						{ option }
					</label>
				) ) }
				{ help }
			</fieldset>
		);
	}
	let input = (
		<input
			id={ id }
			type={
				STANDARD_TYPES[ element.target ] ||
				INPUT_TYPES[ type ] ||
				'text'
			}
			placeholder={ element.placeholder || undefined }
			tabIndex={ -1 }
			readOnly
		/>
	);
	if ( 'long_text' === type ) {
		input = (
			<textarea
				id={ id }
				rows="5"
				placeholder={ element.placeholder || undefined }
				tabIndex={ -1 }
				readOnly
			/>
		);
	} else if ( 'dropdown' === type ) {
		input = (
			<select id={ id } tabIndex={ -1 }>
				<option>{ __( 'Choose…', 'kwazi' ) }</option>
			</select>
		);
	}
	return (
		<div className={ width }>
			<label htmlFor={ id }>
				{ label }
				{ mark }
			</label>
			{ input }
			{ help }
		</div>
	);
}

/**
 * Live preview.
 *
 * @param {Object} props            Props.
 * @param {Object} props.definition Form definition (elements, submit_label).
 * @param {Object} props.style      Merged style (site, then the form's own).
 * @param {Object} props.fields     Field library by entity.
 * @return {Element} Preview.
 */
export default function FormPreview( { definition, style, fields = {} } ) {
	const icon = style.button_icon && <Icon name={ style.button_icon } />;
	return (
		<div
			className="kw-preview"
			aria-label={ __( 'Live preview', 'kwazi' ) }
			role="region"
		>
			<div
				className={
					'plain' === style.container
						? 'kwazi-form kwazi-form--plain'
						: 'kwazi-form'
				}
				style={ styleVariables( style, config.fontStacks || {} ) }
				aria-hidden="true"
			>
				<div className="kwazi-form__grid">
					{ ( definition.elements || [] ).map( ( element, i ) => {
						if ( 'field' === element.type ) {
							return (
								<PreviewField
									key={ i }
									element={ element }
									fields={ fields }
									id={ `kw-preview-${ i }` }
								/>
							);
						}
						if ( 'consent' === element.type ) {
							return (
								<div
									key={ i }
									className="kwazi-form__field kwazi-form__consent"
								>
									<label
										className="kwazi-form__check"
										htmlFor={ `kw-preview-${ i }` }
									>
										<input
											id={ `kw-preview-${ i }` }
											type="checkbox"
											tabIndex={ -1 }
											readOnly
										/>{ ' ' }
										{ element.text }
										{ element.required && (
											<span className="kwazi-form__required">
												{ ' *' }
											</span>
										) }
									</label>
								</div>
							);
						}
						if ( 'heading' === element.type ) {
							return (
								<h3
									key={ i }
									className="wp-block-heading kwazi-form__heading"
								>
									{ element.text }
								</h3>
							);
						}
						return (
							<p key={ i } className="kwazi-form__text">
								{ element.text }
							</p>
						);
					} ) }
				</div>
				<p className="kwazi-form__actions">
					<span className="kwazi-form__submit">
						{ 'left' === style.button_icon_position && icon }
						{ definition.submit_label || __( 'Send', 'kwazi' ) }
						{ 'left' !== style.button_icon_position && icon }
					</span>
				</p>
			</div>
		</div>
	);
}
