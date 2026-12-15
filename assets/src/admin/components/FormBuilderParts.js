/**
 * Tabs of the form builder: fields (add, preview, settings), after submit, spam & privacy, embed.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { api, useResource } from '../lib/api';
import { useApp } from '../lib/context';
import config from '../lib/config';
import { href } from '../lib/router';
import { errorMessage } from '../lib/format';
import {
	bookingKeepsFormMessage,
	ENTITY_LABELS,
	STANDARD_TARGETS,
	WIDTHS,
	deleteFormMessage,
	dropElement,
	elementLabel,
	moveElement,
	newElement,
	targetLabel,
	isNumberTarget,
} from '../lib/forms';
import { PlaceDialog, UsedOnList } from './Embed';
import {
	Button,
	ButtonLink,
	Check,
	ConfirmDialog,
	ErrorNotice,
	Field,
	Notice,
} from './ui';

const FIELD_TYPES = {
	text: __( 'Text', 'kwazi' ),
	long_text: __( 'Long text', 'kwazi' ),
	email: __( 'Email', 'kwazi' ),
	phone: __( 'Phone', 'kwazi' ),
	url: __( 'Web address', 'kwazi' ),
	number: __( 'Number', 'kwazi' ),
	date: __( 'Date', 'kwazi' ),
	dropdown: __( 'Dropdown', 'kwazi' ),
	choices: __( 'Choice list', 'kwazi' ),
	checkbox: __( 'Checkbox', 'kwazi' ),
};

/**
 * Error code for a key of the definition; Field turns it into text.
 *
 * @param {Object} errors Error codes by key.
 * @param {string} key    Key, e.g. elements.2.target.
 * @return {string|undefined} Code.
 */
const fieldError = ( errors, key ) => errors[ key ];

/**
 * Fields tab: add on the left, the form in the middle, settings of the selected element on the right.
 *
 * @param {Object}                props               Props.
 * @param {Object}                props.definition    Definition.
 * @param {(patch: Object)=>void} props.setDefinition Changes the definition.
 * @param {Object}                props.library       Custom fields by entity and a reload().
 * @param {Object}                props.errors        Error codes by key.
 * @param {number}                props.selected      Selected element.
 * @param {(i: number)=>void}     props.setSelected   Selects an element.
 * @return {Element} Tab.
 */
export function FieldsTab( {
	definition,
	setDefinition,
	library,
	errors,
	selected,
	setSelected,
} ) {
	const [ creating, setCreating ] = useState( false );
	const [ dragging, setDragging ] = useState( null );
	const [ drop, setDrop ] = useState( null );
	const elements = definition.elements;
	const used = elements
		.filter( ( e ) => 'field' === e.type )
		.map( ( e ) => e.target );
	const setElements = ( list ) => setDefinition( { elements: list } );
	const add = ( element ) => {
		setElements( [ ...elements, element ] );
		setSelected( elements.length );
	};
	const update = ( index, patch ) =>
		setElements(
			elements.map( ( e, i ) => ( i === index ? { ...e, ...patch } : e ) )
		);
	const remove = ( index ) => {
		setElements( elements.filter( ( e, i ) => i !== index ) );
		setSelected( Math.max( 0, index - 1 ) );
	};
	// Where on an element the pointer is: the outer quarters put it side by side, else above or below.
	const zoneOf = ( event ) => {
		const box = event.currentTarget.getBoundingClientRect();
		const x = ( event.clientX - box.left ) / box.width;
		if ( x < 0.25 ) {
			return 'left';
		}
		if ( x > 0.75 ) {
			return 'right';
		}
		return event.clientY - box.top < box.height / 2 ? 'before' : 'after';
	};
	const finishDrag = ( index ) => {
		if ( null !== dragging && drop ) {
			const moved = elements[ dragging ];
			const list = dropElement( elements, dragging, index, drop.zone );
			setElements( list );
			const key = ( e ) => e.target || e.purpose || e.text;
			setSelected(
				Math.max(
					0,
					list.findIndex(
						( e ) =>
							e.type === moved.type && key( e ) === key( moved )
					)
				)
			);
		}
		setDragging( null );
		setDrop( null );
	};
	const move = ( index, delta ) => {
		const list = moveElement( elements, index, delta );
		if ( list !== elements ) {
			setElements( list );
			setSelected( index + delta );
		}
	};
	const targets = ( entity ) => [
		...( STANDARD_TARGETS[ entity ] || [] ),
		...library.fields[ entity ].map( ( f ) => ( {
			target: `${ entity }.fields.${ f.key }`,
			label: f.label,
		} ) ),
	];
	const current = elements[ selected ];

	return (
		<div className="kw-builder">
			<aside
				className="kw-builder__add"
				aria-label={ __( 'Add to the form', 'kwazi' ) }
			>
				{ [ 'contact', 'organization', 'submission' ].map(
					( entity ) => (
						<div key={ entity } className="kw-builder__group">
							<h3>
								{ sprintf(
									/* translators: %s: Contact, Organization or Request */
									__( '%s fields', 'kwazi' ),
									ENTITY_LABELS[ entity ]
								) }
							</h3>
							{ targets( entity ).length === 0 && (
								<p className="kw-muted">
									{ __( 'No fields yet.', 'kwazi' ) }
								</p>
							) }
							{ targets( entity ).map( ( { target, label } ) =>
								used.includes( target ) ? (
									<span
										key={ target }
										className="kw-builder__used"
									>
										{ label }{ ' ' }
										<span className="kw-muted">
											{ __( '· on the form', 'kwazi' ) }
										</span>
									</span>
								) : (
									<button
										key={ target }
										type="button"
										className="kw-builder__chip"
										onClick={ () =>
											add( newElement( 'field', target ) )
										}
									>
										+ { label }
									</button>
								)
							) }
						</div>
					)
				) }
				{ config.can.manage && (
					<div className="kw-builder__group">
						<h3>{ __( 'New field', 'kwazi' ) }</h3>
						<p className="kw-muted">
							{ __(
								'Ask something that isn’t in the list yet. The answer is saved, so you can find it later.',
								'kwazi'
							) }
						</p>
						<Button onClick={ () => setCreating( true ) }>
							{ __( '+ New field…', 'kwazi' ) }
						</Button>
					</div>
				) }
				<div className="kw-builder__group">
					<h3>{ __( 'Layout', 'kwazi' ) }</h3>
					<button
						type="button"
						className="kw-builder__chip"
						onClick={ () => add( newElement( 'heading' ) ) }
					>
						+ { __( 'Heading', 'kwazi' ) }
					</button>
					<button
						type="button"
						className="kw-builder__chip"
						onClick={ () => add( newElement( 'paragraph' ) ) }
					>
						+ { __( 'Paragraph', 'kwazi' ) }
					</button>
					<button
						type="button"
						className="kw-builder__chip"
						onClick={ () =>
							add( {
								...newElement( 'consent' ),
								purpose: `consent_${ elements.length + 1 }`,
							} )
						}
					>
						+ { __( 'Consent checkbox', 'kwazi' ) }
					</button>
				</div>
			</aside>

			<section
				className="kw-builder__preview"
				aria-label={ __( 'The form', 'kwazi' ) }
			>
				<ol className="kw-builder__list">
					{ elements.map( ( element, index ) => {
						const hasError = Object.keys( errors ).some( ( key ) =>
							key.startsWith( `elements.${ index }.` )
						);
						return (
							<li
								key={ index }
								className={ `kw-builder__item${
									index === selected ? ' is-selected' : ''
								}${ hasError ? ' has-error' : '' }${
									drop?.index === index && dragging !== index
										? ` is-drop-${ drop.zone }`
										: ''
								}${ dragging === index ? ' is-dragging' : '' }` }
								style={ {
									gridColumn: `span ${
										WIDTHS[ element.width ] || 12
									}`,
								} }
								draggable
								onDragStart={ ( event ) => {
									event.dataTransfer.effectAllowed = 'move';
									event.dataTransfer.setData(
										'text/plain',
										String( index )
									);
									setDragging( index );
								} }
								onDragOver={ ( event ) => {
									if ( null === dragging ) {
										return;
									}
									event.preventDefault();
									const zone = zoneOf( event );
									if (
										drop?.index !== index ||
										drop?.zone !== zone
									) {
										setDrop( { index, zone } );
									}
								} }
								onDrop={ ( event ) => {
									event.preventDefault();
									finishDrag( index );
								} }
								onDragEnd={ () => {
									setDragging( null );
									setDrop( null );
								} }
							>
								<button
									type="button"
									className="kw-builder__select"
									aria-pressed={ index === selected }
									onClick={ () => setSelected( index ) }
								>
									<ElementPreview
										element={ element }
										fields={ library.fields }
									/>
								</button>
								<span className="kw-builder__tools">
									<Button
										variant="link"
										aria-label={ __( 'Move up', 'kwazi' ) }
										disabled={ 0 === index }
										onClick={ () => move( index, -1 ) }
									>
										↑
									</Button>
									<Button
										variant="link"
										aria-label={ __(
											'Move down',
											'kwazi'
										) }
										disabled={
											index === elements.length - 1
										}
										onClick={ () => move( index, 1 ) }
									>
										↓
									</Button>
								</span>
							</li>
						);
					} ) }
				</ol>
				<span className="kw-builder__submit">
					{ definition.submit_label || __( 'Send', 'kwazi' ) }
				</span>
			</section>

			<aside
				className="kw-builder__settings"
				aria-label={ __( 'Settings of the selected part', 'kwazi' ) }
			>
				{ current ? (
					<ElementSettings
						element={ current }
						index={ selected }
						fields={ library.fields }
						errors={ errors }
						onChange={ ( patch ) => update( selected, patch ) }
						onRemove={ () => remove( selected ) }
					/>
				) : (
					<p className="kw-muted">
						{ __( 'Add a field to start.', 'kwazi' ) }
					</p>
				) }
			</aside>

			{ creating && (
				<NewFieldDialog
					onCancel={ () => setCreating( false ) }
					onCreated={ ( entity, field ) => {
						setCreating( false );
						library.reload();
						add(
							newElement(
								'field',
								`${ entity }.fields.${ field.key }`
							)
						);
					} }
				/>
			) }
		</div>
	);
}

/**
 * One element as it will roughly look, with what it fills in.
 *
 * @param {Object} props         Props.
 * @param {Object} props.element Element.
 * @param {Object} props.fields  Custom fields by entity.
 * @return {Element} Preview.
 */
function ElementPreview( { element, fields } ) {
	if ( 'heading' === element.type ) {
		return (
			<b className="kw-builder__heading">
				{ element.text || __( '(empty heading)', 'kwazi' ) }
			</b>
		);
	}
	if ( 'paragraph' === element.type ) {
		return (
			<span>{ element.text || __( '(empty paragraph)', 'kwazi' ) }</span>
		);
	}
	if ( 'consent' === element.type ) {
		return (
			<span className="kw-builder__consent">
				<span aria-hidden="true">☐</span>{ ' ' }
				{ element.text || __( '(consent text)', 'kwazi' ) }
				{ element.required && <span className="kw-required"> *</span> }
				<span className="kw-muted kw-builder__map">
					{ element.marketing
						? __(
								'Marketing consent · confirmed by email',
								'kwazi'
							)
						: sprintf(
								/* translators: %s: purpose key */
								__( 'Consent · %s', 'kwazi' ),
								element.purpose
							) }
				</span>
			</span>
		);
	}
	return (
		<span className="kw-builder__field">
			<span>
				<b>{ elementLabel( element, fields ) }</b>
				{ element.required && <span className="kw-required"> *</span> }
				<span className="kw-muted kw-builder__map">
					{ targetLabel( element.target, fields ) }
				</span>
			</span>
			<span className="kw-builder__input">{ element.placeholder }</span>
		</span>
	);
}

/**
 * Settings of the selected element.
 *
 * @param {Object}                props          Props.
 * @param {Object}                props.element  Element.
 * @param {number}                props.index    Its position.
 * @param {Object}                props.fields   Custom fields by entity.
 * @param {Object}                props.errors   Error codes by key.
 * @param {(patch: Object)=>void} props.onChange Changes the element.
 * @param {()=>void}              props.onRemove Removes it.
 * @return {Element} Settings.
 */
function ElementSettings( {
	element,
	index,
	fields,
	errors,
	onChange,
	onRemove,
} ) {
	const key = ( prop ) => `elements.${ index }.${ prop }`;
	const text = ( prop, label, extra = {} ) => (
		<Field
			label={ label }
			error={ fieldError( errors, key( prop ) ) }
			hint={ extra.hint }
		>
			{ extra.long ? (
				<textarea
					rows="4"
					value={ element[ prop ] || '' }
					onChange={ ( e ) =>
						onChange( { [ prop ]: e.target.value } )
					}
				/>
			) : (
				<input
					type="text"
					value={ element[ prop ] || '' }
					onChange={ ( e ) =>
						onChange( { [ prop ]: e.target.value } )
					}
				/>
			) }
		</Field>
	);

	return (
		<div className="kw-form">
			{ 'field' === element.type && (
				<>
					<h3>
						{ sprintf(
							/* translators: %s: field name */
							__( 'Field: %s', 'kwazi' ),
							targetLabel( element.target, fields )
						) }
					</h3>
					<p className="kw-muted">
						{ __(
							'You can ask the question differently in this form. In Kwazi the field keeps its own name.',
							'kwazi'
						) }
					</p>
					{ fieldError( errors, key( 'target' ) ) && (
						<Notice status="error">
							{ errorMessage(
								fieldError( errors, key( 'target' ) )
							) }
						</Notice>
					) }
					{ text( 'label', __( 'Question in this form', 'kwazi' ), {
						hint: sprintf(
							/* translators: %s: field name */
							__( 'Leave empty to ask “%s”.', 'kwazi' ),
							targetLabel( element.target, fields ).split(
								' · '
							)[ 1 ]
						),
					} ) }
					{ text(
						'placeholder',
						__( 'Example text in the field', 'kwazi' )
					) }
					{ text( 'help', __( 'Extra explanation', 'kwazi' ), {
						hint: __( 'Shown under the field.', 'kwazi' ),
					} ) }
					<Check
						checked={ element.required }
						onChange={ ( checked ) =>
							onChange( { required: checked } )
						}
					>
						{ __( 'Required', 'kwazi' ) }
					</Check>
					{ isNumberTarget( element.target, fields ) && (
						<div className="kw-grid">
							{ [
								[ 'min', __( 'Lowest number', 'kwazi' ) ],
								[ 'max', __( 'Highest number', 'kwazi' ) ],
							].map( ( [ prop, label ] ) => (
								<Field
									key={ prop }
									label={ label }
									error={ fieldError( errors, key( prop ) ) }
								>
									<input
										type="number"
										step="any"
										value={ element[ prop ] ?? '' }
										onChange={ ( e ) =>
											onChange( {
												[ prop ]:
													'' === e.target.value
														? null
														: Number(
																e.target.value
															),
											} )
										}
									/>
								</Field>
							) ) }
						</div>
					) }
				</>
			) }
			{ ( 'heading' === element.type ||
				'paragraph' === element.type ) && (
				<>
					<h3>
						{ 'heading' === element.type
							? __( 'Heading', 'kwazi' )
							: __( 'Paragraph', 'kwazi' ) }
					</h3>
					{ text( 'text', __( 'Text', 'kwazi' ), {
						long: 'paragraph' === element.type,
					} ) }
				</>
			) }
			{ 'consent' === element.type && (
				<>
					<h3>{ __( 'Consent checkbox', 'kwazi' ) }</h3>
					{ text(
						'text',
						__( 'Text the visitor agrees to', 'kwazi' ),
						{
							long: true,
							hint: __(
								'Saved word for word with every submission, as proof.',
								'kwazi'
							),
						}
					) }
					{ text( 'purpose', __( 'Short name', 'kwazi' ), {
						hint: __(
							'One word, such as privacy or newsletter. You see it in exports.',
							'kwazi'
						),
					} ) }
					<Field
						label={ __( 'Link', 'kwazi' ) }
						error={ fieldError( errors, key( 'link' ) ) }
					>
						<select
							value={
								'privacy_policy' === element.link ||
								'' === element.link
									? element.link
									: 'url'
							}
							onChange={ ( e ) =>
								onChange( {
									link:
										'url' === e.target.value
											? 'https://'
											: e.target.value,
								} )
							}
						>
							<option value="privacy_policy">
								{ __( 'Your privacy policy', 'kwazi' ) }
							</option>
							<option value="url">
								{ __( 'Another page…', 'kwazi' ) }
							</option>
							<option value="">
								{ __( 'No link', 'kwazi' ) }
							</option>
						</select>
					</Field>
					{ 'privacy_policy' !== element.link &&
						'' !== element.link && (
							<Field label={ __( 'Web address', 'kwazi' ) }>
								<input
									type="url"
									value={ element.link }
									onChange={ ( e ) =>
										onChange( { link: e.target.value } )
									}
								/>
							</Field>
						) }
					<Check
						checked={ element.required }
						onChange={ ( checked ) =>
							onChange( { required: checked } )
						}
					>
						{ __( 'Required', 'kwazi' ) }
					</Check>
					<Check
						checked={ element.marketing }
						onChange={ ( checked ) =>
							onChange( { marketing: checked } )
						}
					>
						{ __(
							'This is for marketing emails (newsletter, offers): the visitor confirms by email before being subscribed',
							'kwazi'
						) }
					</Check>
				</>
			) }
			<Field
				label={ __( 'Width', 'kwazi' ) }
				help={ __(
					'Make elements narrower to put them side by side, for example two at 50%. On a phone they are always below each other. You can also drag an element next to another one.',
					'kwazi'
				) }
			>
				<select
					value={ element.width || 100 }
					onChange={ ( e ) =>
						onChange( { width: Number( e.target.value ) } )
					}
				>
					{ [ 100, 75, 67, 50, 33, 25 ].map( ( width ) => (
						<option key={ width } value={ width }>
							{ 100 === width
								? __( 'Full width', 'kwazi' )
								: `${ width }%` }
						</option>
					) ) }
				</select>
			</Field>
			<div className="kw-actions">
				<Button variant="danger" onClick={ onRemove }>
					{ __( 'Remove from form', 'kwazi' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * Creates a custom field in the library and adds it to the form.
 *
 * @param {Object}                                props           Props.
 * @param {()=>void}                              props.onCancel  Closes.
 * @param {(entity: string, field: Object)=>void} props.onCreated Called with the new field.
 * @return {Element} Dialog.
 */
function NewFieldDialog( { onCancel, onCreated } ) {
	const [ values, setValues ] = useState( {
		label: '',
		entity: 'submission',
		type: 'text',
		options: '',
	} );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const choices = [ 'dropdown', 'choices' ].includes( values.type );
	const set = ( key ) => ( e ) =>
		setValues( { ...values, [ key ]: e.target.value } );

	const create = async () => {
		setBusy( true );
		try {
			const field = await api.post( '/fields', {
				entity: values.entity,
				label: values.label,
				type: values.type,
				...( choices
					? {
							options: values.options
								.split( '\n' )
								.map( ( o ) => o.trim() )
								.filter( Boolean ),
						}
					: {} ),
			} );
			onCreated( values.entity, field );
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};

	return (
		<Modal
			title={ __( 'New field', 'kwazi' ) }
			onRequestClose={ onCancel }
			className="kw-modal"
		>
			<div className="kw-form">
				<ErrorNotice error={ error } />
				<Field
					label={ __( 'Name', 'kwazi' ) }
					error={ error?.details?.label }
				>
					<input
						type="text"
						value={ values.label }
						onChange={ set( 'label' ) }
					/>
				</Field>
				<Field
					label={ __( 'Save the answer with', 'kwazi' ) }
					help={ __(
						'Contact or Organization: the answer is also shown on their page and in exports. Submission: only kept with this one submission, for example a question.',
						'kwazi'
					) }
				>
					<select
						value={ values.entity }
						onChange={ set( 'entity' ) }
					>
						{ Object.entries( ENTITY_LABELS ).map(
							( [ value, label ] ) => (
								<option key={ value } value={ value }>
									{ label }
								</option>
							)
						) }
					</select>
				</Field>
				<Field label={ __( 'Type', 'kwazi' ) }>
					<select value={ values.type } onChange={ set( 'type' ) }>
						{ Object.entries( FIELD_TYPES ).map(
							( [ value, label ] ) => (
								<option key={ value } value={ value }>
									{ label }
								</option>
							)
						) }
					</select>
				</Field>
				{ choices && (
					<Field
						label={ __( 'Options', 'kwazi' ) }
						hint={ __( 'One per line.', 'kwazi' ) }
						error={ error?.details?.options }
					>
						<textarea
							rows="4"
							value={ values.options }
							onChange={ set( 'options' ) }
						/>
					</Field>
				) }
				<div className="kw-actions">
					<Button onClick={ onCancel }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button
						variant="primary"
						disabled={ busy || ! values.label.trim() }
						onClick={ create }
					>
						{ __( 'Create and add', 'kwazi' ) }
					</Button>
				</div>
			</div>
		</Modal>
	);
}

/**
 * After submit: a message or a page of this site, and the button text.
 *
 * @param {Object}                props               Props.
 * @param {Object}                props.definition    Definition.
 * @param {(patch: Object)=>void} props.setDefinition Changes the definition.
 * @param {Object}                props.errors        Error codes by key.
 * @return {Element} Tab.
 */
export function AfterSubmitTab( { definition, setDefinition, errors } ) {
	const after = definition.after_submit || { type: 'message', message: '' };
	const set = ( patch ) =>
		setDefinition( { after_submit: { ...after, ...patch } } );
	return (
		<div className="kw-form kw-narrow">
			<Field
				label={ __( 'Button text', 'kwazi' ) }
				hint={ __( 'Leave empty for “Send”.', 'kwazi' ) }
			>
				<input
					type="text"
					maxLength="100"
					value={ definition.submit_label || '' }
					onChange={ ( e ) =>
						setDefinition( { submit_label: e.target.value } )
					}
				/>
			</Field>
			<fieldset className="kw-card">
				<legend>{ __( 'After sending', 'kwazi' ) }</legend>
				<div className="kw-choices">
					<label className="kw-choice" htmlFor="kw-after-message">
						<input
							id="kw-after-message"
							type="radio"
							checked={ 'message' === after.type }
							onChange={ () =>
								setDefinition( {
									after_submit: {
										type: 'message',
										message: '',
									},
								} )
							}
						/>
						<span>{ __( 'Show a message', 'kwazi' ) }</span>
					</label>
					<label className="kw-choice" htmlFor="kw-after-redirect">
						<input
							id="kw-after-redirect"
							type="radio"
							checked={ 'redirect' === after.type }
							onChange={ () =>
								setDefinition( {
									after_submit: { type: 'redirect', url: '' },
								} )
							}
						/>
						<span>
							{ __( 'Go to a page of this site', 'kwazi' ) }
						</span>
					</label>
				</div>
				{ 'message' === after.type ? (
					<Field
						label={ __( 'Message', 'kwazi' ) }
						hint={ __(
							'Leave empty for “Thank you! We received your message.”',
							'kwazi'
						) }
						error={ fieldError( errors, 'after_submit.message' ) }
					>
						<textarea
							rows="3"
							value={ after.message || '' }
							onChange={ ( e ) =>
								set( { message: e.target.value } )
							}
						/>
					</Field>
				) : (
					<Field
						label={ __( 'Web address', 'kwazi' ) }
						hint={ __(
							'Only pages of this site, e.g. a thank-you page.',
							'kwazi'
						) }
						error={ fieldError( errors, 'after_submit.url' ) }
					>
						<input
							type="url"
							value={ after.url || '' }
							onChange={ ( e ) => set( { url: e.target.value } ) }
						/>
					</Field>
				) }
			</fieldset>
		</div>
	);
}

/**
 * Spam & privacy: how spam is stopped, what new contacts get, who hears about a submission.
 *
 * @param {Object}                props               Props.
 * @param {Object}                props.definition    Definition.
 * @param {(patch: Object)=>void} props.setDefinition Changes the definition.
 * @param {Object}                props.errors        Error codes by key.
 * @return {Element} Tab.
 */
export function PrivacyTab( { definition, setDefinition, errors } ) {
	const { team } = useApp();
	const contacts = definition.new_contacts;
	const notify = definition.notify;
	const setContacts = ( patch ) =>
		setDefinition( { new_contacts: { ...contacts, ...patch } } );
	const list = ( value ) =>
		value
			.split( ',' )
			.map( ( v ) => v.trim() )
			.filter( Boolean );

	return (
		<div className="kw-form kw-narrow">
			<Notice status="info">
				{ __(
					'Kwazi stops spam without puzzles for your visitors. Blocked submissions wait 30 days under “Blocked as spam”, so you can still rescue a real one. IP addresses are only stored in a coded form that can’t be read back.',
					'kwazi'
				) }
			</Notice>
			<fieldset className="kw-card">
				<legend>{ __( 'Contacts from this form', 'kwazi' ) }</legend>
				<p className="kw-muted">
					{ __(
						'If the email address is already in your contacts, the submission goes to that contact record with all its answers. Their details stay as they are, so you decide what to copy over.',
						'kwazi'
					) }
				</p>
				<p className="kw-field__label">
					{ __( 'A new contact gets', 'kwazi' ) }
				</p>
				<div className="kw-grid">
					<Field
						label={ __( 'Status', 'kwazi' ) }
						error={ fieldError( errors, 'new_contacts.status' ) }
					>
						<select
							value={ contacts.status }
							onChange={ ( e ) =>
								setContacts( { status: e.target.value } )
							}
						>
							<option value="lead">
								{ __( 'Lead', 'kwazi' ) }
							</option>
							<option value="customer">
								{ __( 'Customer', 'kwazi' ) }
							</option>
							<option value="inactive">
								{ __( 'Inactive', 'kwazi' ) }
							</option>
						</select>
					</Field>
					<Field
						label={ __( 'Owner', 'kwazi' ) }
						error={ fieldError(
							errors,
							'new_contacts.owner_user_id'
						) }
					>
						<select
							value={ contacts.owner_user_id ?? '' }
							onChange={ ( e ) =>
								setContacts( {
									owner_user_id: e.target.value
										? Number( e.target.value )
										: null,
								} )
							}
						>
							<option value="">
								{ __( 'Nobody', 'kwazi' ) }
							</option>
							{ team.map( ( member ) => (
								<option key={ member.id } value={ member.id }>
									{ member.name }
								</option>
							) ) }
						</select>
					</Field>
					<Field
						label={ __( 'Tags', 'kwazi' ) }
						hint={ __( 'Separated by commas.', 'kwazi' ) }
					>
						<input
							type="text"
							defaultValue={ contacts.tags.join( ', ' ) }
							onBlur={ ( e ) =>
								setContacts( { tags: list( e.target.value ) } )
							}
						/>
					</Field>
					<Field
						label={ __( 'Source', 'kwazi' ) }
						hint={ __( 'For example: Website.', 'kwazi' ) }
					>
						<input
							type="text"
							maxLength="50"
							value={ contacts.source }
							onChange={ ( e ) =>
								setContacts( { source: e.target.value } )
							}
						/>
					</Field>
				</div>
			</fieldset>
			<fieldset className="kw-card">
				<legend>{ __( 'Email notification', 'kwazi' ) }</legend>
				<Field
					label={ __( 'Send to', 'kwazi' ) }
					hint={ __(
						'Up to 10 email addresses, separated by commas.',
						'kwazi'
					) }
					error={
						Object.keys( errors ).find( ( k ) =>
							k.startsWith( 'notify.emails' )
						) && 'invalid_email'
					}
				>
					<input
						type="text"
						defaultValue={ notify.emails.join( ', ' ) }
						onBlur={ ( e ) =>
							setDefinition( {
								notify: {
									...notify,
									emails: list( e.target.value ),
								},
							} )
						}
					/>
				</Field>
				<Check
					checked={ notify.owner }
					onChange={ ( checked ) =>
						setDefinition( {
							notify: { ...notify, owner: checked },
						} )
					}
				>
					{ __( 'Also email the contact’s owner', 'kwazi' ) }
				</Check>
			</fieldset>
		</div>
	);
}

/**
 * Embed: shortcode, block and "Place on a page".
 *
 * @param {Object}  props           Props.
 * @param {string}  props.id        Form id (undefined for a new form).
 * @param {boolean} props.published Whether the form is published.
 * @return {Element} Tab.
 */
export function EmbedTab( { id, published } ) {
	const embed = useResource( id ? `/forms/${ id }/embed` : null );
	const form = useResource( id ? `/forms/${ id }` : null );
	const [ placing, setPlacing ] = useState( false );
	const [ result, setResult ] = useState( null );

	if ( ! id ) {
		return (
			<p className="kw-muted">
				{ __( 'Save the form first.', 'kwazi' ) }
			</p>
		);
	}
	const copy = ( value ) => window.navigator.clipboard?.writeText( value );

	return (
		<div className="kw-form kw-narrow">
			{ ! published && (
				<Notice status="warning">
					{ __(
						'This form is a draft: visitors see nothing until you publish it.',
						'kwazi'
					) }
				</Notice>
			) }
			<ErrorNotice error={ embed.error } />
			{ embed.data && (
				<>
					<Field
						label={ __( 'Shortcode', 'kwazi' ) }
						hint={ __(
							'Works in any editor and page builder.',
							'kwazi'
						) }
					>
						<span className="kw-code">
							<code>{ embed.data.shortcode }</code>
							<Button
								variant="link"
								onClick={ () => copy( embed.data.shortcode ) }
							>
								{ __( 'Copy', 'kwazi' ) }
							</Button>
						</span>
					</Field>
					<p className="kw-muted">
						{ __(
							'In the block editor: add the block “Kwazi form” and choose this form.',
							'kwazi'
						) }
					</p>
				</>
			) }
			{ result && (
				<Notice status="success">
					{ result.created
						? __(
								'We made a new draft page with this form. Check it and publish it.',
								'kwazi'
							)
						: __(
								'The form was added at the bottom of the page.',
								'kwazi'
							) }{ ' ' }
					<a href={ result.edit_url }>
						{ __( 'Open the page in the editor', 'kwazi' ) }
					</a>
				</Notice>
			) }
			{ form.data && (
				<section>
					<h3>{ __( 'On these pages', 'kwazi' ) }</h3>
					<UsedOnList
						pages={ form.data.used_on }
						empty={ __( 'Not on a page yet.', 'kwazi' ) }
					/>
				</section>
			) }
			<div className="kw-actions">
				<Button variant="primary" onClick={ () => setPlacing( true ) }>
					{ __( 'Add to a page…', 'kwazi' ) }
				</Button>
			</div>
			{ placing && (
				<PlaceDialog
					path={ `/forms/${ id }/embed-in-page` }
					submit={ __( 'Add the form to a page', 'kwazi' ) }
					existingHint={ __(
						'The form is added at the bottom. WordPress keeps the old version, so you can undo it.',
						'kwazi'
					) }
					onCancel={ () => setPlacing( false ) }
					onPlaced={ ( placed ) => {
						setPlacing( false );
						setResult( placed );
						form.reload();
					} }
				/>
			) }
		</div>
	);
}

/**
 * Asks before moving a form to the trash, naming the pages that still show it.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.form      Form with id, name and used_on.
 * @param {Function} props.onDeleted Called after deleting.
 * @param {Function} props.onError   Called with the error when deleting fails.
 * @param {Function} props.onCancel  Called when the user keeps the form.
 * @return {Element} Dialog.
 */
export function DeleteFormDialog( { form, onDeleted, onError, onCancel } ) {
	if ( form.booking ) {
		// The server refuses too (kwazi_in_use); say why and where to change it.
		return (
			<Modal
				title={ sprintf(
					/* translators: %s: form name */
					__( '“%s” is used for booking', 'kwazi' ),
					form.name
				) }
				onRequestClose={ onCancel }
				className="kw-modal"
				size="small"
			>
				<p>{ bookingKeepsFormMessage( form ) }</p>
				<div className="kw-actions">
					<Button onClick={ onCancel }>
						{ __( 'Close', 'kwazi' ) }
					</Button>
					<ButtonLink
						variant="primary"
						href={ href(
							form.booking.default
								? 'settings/booking'
								: 'services'
						) }
					>
						{ form.booking.default
							? __( 'Open booking settings', 'kwazi' )
							: __( 'Open services', 'kwazi' ) }
					</ButtonLink>
				</div>
			</Modal>
		);
	}
	return (
		<ConfirmDialog
			title={ sprintf(
				/* translators: %s: form name */
				__( 'Delete “%s”?', 'kwazi' ),
				form.name
			) }
			message={ deleteFormMessage( form ) }
			confirm={ __( 'Delete', 'kwazi' ) }
			onCancel={ onCancel }
			onConfirm={ async () => {
				try {
					await api.del( `/forms/${ form.id }` );
					onDeleted();
				} catch ( err ) {
					onError( err );
				}
			} }
		/>
	);
}
