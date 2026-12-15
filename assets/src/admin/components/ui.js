/**
 * Small building blocks in the Kwazi style (see the mockups).
 */
import { __, sprintf } from '@wordpress/i18n';
import { DropdownMenu, Modal, Spinner } from '@wordpress/components';
import {
	Children,
	Component,
	cloneElement,
	useEffect,
	useId,
	useRef,
	useState,
} from '@wordpress/element';
import {
	initials,
	STATUS_LABELS,
	errorMessage,
	formatNumber,
} from '../lib/format';

/**
 * Button. Variants: primary (orange outline), secondary, danger, link.
 *
 * @param {Object} props Props: variant, className, type and any button attribute.
 * @return {Element} Button.
 */
export function Button( props ) {
	const {
		variant = 'secondary',
		className = '',
		type = 'button',
		...rest
	} = props;
	return (
		<button
			type={ type }
			className={ `kw-button kw-button--${ variant } ${ className }` }
			{ ...rest }
		/>
	);
}

/**
 * Link that looks like a button.
 *
 * @param {Object} props Props: variant, className, children and any link attribute.
 * @return {Element} Link.
 */
export function ButtonLink( props ) {
	const { variant = 'secondary', className = '', children, ...rest } = props;
	return (
		<a
			className={ `kw-button kw-button--${ variant } ${ className }` }
			{ ...rest }
		>
			{ children }
		</a>
	);
}

// Three dots as an SVG: the Dashicons font is not always on the page in the portal (and a font
// from another domain is refused there), which left the button empty.
const ELLIPSIS = (
	<svg
		viewBox="0 0 24 24"
		width="24"
		height="24"
		aria-hidden="true"
		focusable="false"
	>
		<circle cx="5" cy="12" r="2" fill="currentColor" />
		<circle cx="12" cy="12" r="2" fill="currentColor" />
		<circle cx="19" cy="12" r="2" fill="currentColor" />
	</svg>
);

/**
 * "⋯" menu for the rarer actions of a screen (merge, delete…), as in the mockups.
 *
 * @param {Object} props         Props.
 * @param {Array}  props.actions [{ title, onClick, isDisabled }]; falsy entries are skipped.
 * @return {?Element} Menu, or nothing without actions.
 */
export function MoreMenu( { actions } ) {
	const controls = actions.filter( Boolean );
	return controls.length ? (
		<DropdownMenu
			icon={ ELLIPSIS }
			label={ __( 'More actions', 'kwazi' ) }
			toggleProps={ {
				className: 'kw-button kw-button--secondary kw-more',
			} }
			popoverProps={ { className: 'kw-more-menu' } }
			controls={ controls }
		/>
	) : null;
}

/**
 * Section menu of Settings and Integrations: a column beside the screen, on a phone a row that
 * scrolls sideways (with the current section scrolled into view).
 *
 * @param {Object} props         Props.
 * @param {string} props.title   Title above the column.
 * @param {string} props.label   Name for screen readers.
 * @param {Array}  props.items   [key, label, href] per section.
 * @param {string} props.current Key of the current section.
 * @return {Element} Navigation.
 */
export function SubNav( { title, label, items, current } ) {
	const ref = useRef();
	useEffect( () => {
		const active = ref.current?.querySelector( '.is-active' );
		// Only the row itself scrolls, never the page.
		if ( active ) {
			ref.current.scrollLeft = active.offsetLeft - 16;
		}
	}, [ current ] );
	return (
		<nav className="kw-subnav" aria-label={ label } ref={ ref }>
			<span className="kw-subnav__title">{ title }</span>
			{ items.map( ( [ key, text, link ] ) => (
				<a
					key={ key }
					href={ link }
					aria-current={ current === key ? 'page' : undefined }
					className={ current === key ? 'is-active' : '' }
				>
					{ text }
				</a>
			) ) }
		</nav>
	);
}

/**
 * Card title with its explanation behind a “?” (like Field's help).
 *
 * @param {Object} props       Props.
 * @param {string} props.title Title.
 * @param {string} props.help  Explanation.
 * @return {Element} Heading.
 */
export function TitleHelp( { title, help } ) {
	return (
		<h2 className="kw-heading">
			{ title }
			<Help label={ title }>{ help }</Help>
		</h2>
	);
}

/**
 * A “?” that shows an explanation below the label on click or tap (a toggletip: no hover, so it
 * works on a phone; a real button, so it works with a keyboard and screen readers).
 *
 * @param {Object} props          Props.
 * @param {string} props.label    What it explains, for screen readers.
 * @param {string} props.children Explanation.
 * @return {Element} Toggle and text.
 */
export function Help( { label, children } ) {
	const [ open, setOpen ] = useState( false );
	const id = useId();
	const ref = useRef();
	// A click elsewhere or Escape closes it, so it never stays over a field.
	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const close = ( event ) =>
			( 'Escape' === event.key ||
				( 'pointerdown' === event.type &&
					! ref.current?.contains( event.target ) ) ) &&
			setOpen( false );
		document.addEventListener( 'pointerdown', close );
		document.addEventListener( 'keydown', close );
		return () => {
			document.removeEventListener( 'pointerdown', close );
			document.removeEventListener( 'keydown', close );
		};
	}, [ open ] );
	return (
		<span ref={ ref }>
			<button
				type="button"
				className="kw-help"
				aria-expanded={ open }
				aria-controls={ id }
				aria-label={ sprintf(
					/* translators: %s: name of a field */
					__( 'More about %s', 'kwazi' ),
					label
				) }
				onClick={ () => setOpen( ! open ) }
			>
				?
			</button>
			<span id={ id } className="kw-help__text" hidden={ ! open }>
				{ children }
			</span>
		</span>
	);
}

/**
 * Status pill: lead, customer, inactive.
 *
 * @param {Object} props        Props.
 * @param {string} props.status Status.
 * @return {Element} Pill.
 */
export function StatusPill( { status } ) {
	return (
		<span className={ `kw-pill kw-pill--${ status }` }>
			{ STATUS_LABELS[ status ] || status }
		</span>
	);
}

/**
 * Initials in a circle (people) or rounded square (organizations).
 *
 * @param {Object}  props        Props.
 * @param {string}  props.name   Name.
 * @param {boolean} props.square Square for organizations.
 * @param {string}  props.size   small or large.
 * @return {Element} Avatar.
 */
export function Avatar( { name, square = false, size = 'small' } ) {
	return (
		<span
			className={ `kw-avatar kw-avatar--${ size }${ square ? ' kw-avatar--square' : '' }` }
			aria-hidden="true"
		>
			{ initials( name ) }
		</span>
	);
}

/**
 * Tag chip.
 *
 * @param {Object} props          Props.
 * @param {*}      props.children Text.
 * @return {Element} Chip.
 */
export function Tag( { children } ) {
	return <span className="kw-tag">{ children }</span>;
}

/**
 * Message bar. Status: success, error, warning, info.
 *
 * @param {Object}   props           Props.
 * @param {string}   props.status    Status.
 * @param {*}        props.children  Content.
 * @param {Function} props.onDismiss Dismiss handler.
 * @return {Element} Notice.
 */
export function Notice( { status = 'info', children, onDismiss } ) {
	return (
		<div
			className={ `kw-notice kw-notice--${ status }` }
			role={ 'error' === status ? 'alert' : 'status' }
		>
			<div className="kw-notice__content">{ children }</div>
			{ onDismiss && (
				<button
					type="button"
					className="kw-notice__dismiss"
					onClick={ onDismiss }
					aria-label={ __( 'Dismiss', 'kwazi' ) }
				>
					×
				</button>
			) }
		</div>
	);
}

/**
 * API error as a notice.
 *
 * @param {Object} props       Props.
 * @param {Object} props.error Error { code, message, details }.
 * @return {Element|null} Notice.
 */
export function ErrorNotice( { error } ) {
	if ( ! error ) {
		return null;
	}
	return (
		<Notice status="error">
			{ error.message || __( 'Something went wrong.', 'kwazi' ) }
		</Notice>
	);
}

/**
 * Centered spinner.
 *
 * @return {Element} Spinner.
 */
export function Loading() {
	return (
		<div className="kw-loading">
			<Spinner />
			<span className="screen-reader-text">
				{ __( 'Loading…', 'kwazi' ) }
			</span>
		</div>
	);
}

/**
 * Empty state.
 *
 * @param {Object} props          Props.
 * @param {string} props.title    Title.
 * @param {*}      props.children Content.
 * @return {Element} Empty state.
 */
export function EmptyState( { title, children } ) {
	return (
		<div className="kw-empty">
			<p className="kw-empty__title">{ title }</p>
			{ children }
		</div>
	);
}

/**
 * "Showing 1–25 of 1,284" with Previous / Next.
 *
 * @param {Object}   props            Props.
 * @param {number}   props.from       First row number.
 * @param {number}   props.count      Rows on this page.
 * @param {number}   props.total      Total rows.
 * @param {Function} props.onPrevious Previous handler, or null.
 * @param {Function} props.onNext     Next handler, or null.
 * @return {Element} Pager.
 */
export function Pager( { from, count, total, onPrevious, onNext } ) {
	return (
		<div className="kw-pager">
			<span>
				{ count > 0 &&
					sprintf(
						/* translators: 1: first row, 2: last row, 3: total */
						__( 'Showing %1$s–%2$s of %3$s', 'kwazi' ),
						formatNumber( from ),
						formatNumber( from + count - 1 ),
						formatNumber( total ?? from + count - 1 )
					) }
			</span>
			<span className="kw-pager__buttons">
				<Button onClick={ onPrevious } disabled={ ! onPrevious }>
					{ __( 'Previous', 'kwazi' ) }
				</Button>
				<Button onClick={ onNext } disabled={ ! onNext }>
					{ __( 'Next', 'kwazi' ) }
				</Button>
			</span>
		</div>
	);
}

/**
 * Label + control + field error. The control gets an id so the label points at it.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.label    Label.
 * @param {string}  props.error    Error code.
 * @param {string}  props.hint     Rule needed while filling in, shown under the field.
 * @param {string}  props.help     Explanation behind a “?” next to the label.
 * @param {Element} props.children One control element.
 * @param {Element} [props.extra]  Shown next to the label, e.g. a status.
 * @return {Element} Field.
 */
export function Field( { label, error, hint, help, extra, children } ) {
	const id = useId();
	// The label points at the first control; extras (e.g. a <datalist>) follow it.
	const [ control, ...extras ] = Children.toArray( children );
	return (
		<div className={ `kw-field${ error ? ' kw-field--error' : '' }` }>
			<span className="kw-field__head">
				<label className="kw-field__label" htmlFor={ id }>
					{ label }
				</label>
				{ help && <Help label={ label }>{ help }</Help> }
				{ extra }
			</span>
			{ cloneElement( control, {
				id,
				'aria-invalid': !! error || undefined,
			} ) }
			{ extras }
			{ hint && <span className="kw-field__hint">{ hint }</span> }
			{ error && (
				<span className="kw-field__error">
					{ errorMessage( error ) }
				</span>
			) }
		</div>
	);
}

/**
 * A file picker in Kwazi's look and words. The browser's own shows the language of the computer
 * ("Bestand kiezen" between English text); this one is translated like the rest. Inside a Field,
 * the field's id lands on the input, so its label still names it.
 *
 * @param {Object}                props        Props: label, accept, disabled, onFile, and id/aria-* for the input.
 * @param {string}                props.label  Button text.
 * @param {(file: ?File) => void} props.onFile Called with the chosen file (or undefined).
 * @return {Element} Picker.
 */
export function FileButton( { label, onFile, ...input } ) {
	const [ name, setName ] = useState( '' );
	return (
		<span className="kw-file">
			{ /* eslint-disable-next-line jsx-a11y/label-has-associated-control -- The input is inside the label. */ }
			<label
				className={ `kw-button kw-button--secondary${
					input.disabled ? ' is-disabled' : ''
				}` }
			>
				<input
					type="file"
					className="kw-file__input"
					{ ...input }
					onChange={ ( e ) => {
						const file = e.target.files[ 0 ];
						setName( file?.name || '' );
						onFile( file );
					} }
				/>
				{ label }
			</label>
			<span className="kw-muted">
				{ name || __( 'No file chosen', 'kwazi' ) }
			</span>
		</span>
	);
}

/**
 * Checkbox with its label.
 *
 * @param {Object}   props          Props.
 * @param {boolean}  props.checked  Checked.
 * @param {Function} props.onChange Change handler with the new state.
 * @param {*}        props.children Label.
 * @param {boolean}  props.disabled Disabled.
 * @return {Element} Checkbox.
 */
export function Check( { checked, onChange, children, disabled = false } ) {
	const id = useId();
	return (
		<span className="kw-check">
			<input
				id={ id }
				type="checkbox"
				checked={ checked }
				disabled={ disabled }
				onChange={ ( e ) => onChange( e.target.checked ) }
			/>
			<label htmlFor={ id }>{ children }</label>
		</span>
	);
}

/**
 * Asks before something destructive.
 *
 * @param {Object}   props           Props.
 * @param {string}   props.title     Title.
 * @param {string}   props.message   Message.
 * @param {string}   props.confirm   Confirm button label.
 * @param {Function} props.onConfirm Confirm handler.
 * @param {Function} props.onCancel  Cancel handler.
 * @return {Element} Dialog.
 */
export function ConfirmDialog( {
	title,
	message,
	confirm,
	onConfirm,
	onCancel,
} ) {
	const [ busy, setBusy ] = useState( false );
	return (
		<Modal
			title={ title }
			onRequestClose={ onCancel }
			className="kw-modal"
			size="small"
		>
			<p>{ message }</p>
			<div className="kw-actions">
				<Button onClick={ onCancel }>
					{ __( 'Cancel', 'kwazi' ) }
				</Button>
				<Button
					variant="danger"
					disabled={ busy }
					onClick={ async () => {
						setBusy( true );
						await onConfirm();
						setBusy( false );
					} }
				>
					{ confirm }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * A value that follows another after a pause, e.g. for search boxes.
 *
 * @param {*}      value Value.
 * @param {number} delay Delay in ms.
 * @return {*} Debounced value.
 */
export function useDebounced( value, delay = 300 ) {
	const [ debounced, setDebounced ] = useState( value );
	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );
	return debounced;
}

/**
 * Search field with the Kwazi magnifier.
 *
 * @param {Object} props Props.
 * @return {Element} Search field.
 */
export function SearchBox( props ) {
	return (
		<span className="kw-search">
			<svg
				aria-hidden="true"
				width="16"
				height="16"
				viewBox="0 0 24 24"
				fill="none"
				stroke="currentColor"
				strokeWidth="2"
				strokeLinecap="round"
			>
				<circle cx="11" cy="11" r="8" />
				<line x1="21" y1="21" x2="16.65" y2="16.65" />
			</svg>
			<input type="search" { ...props } />
		</span>
	);
}

/**
 * Keeps the app usable when one screen fails: shows a message instead of a blank page.
 */
export class ScreenBoundary extends Component {
	constructor( props ) {
		super( props );
		this.state = { failed: false };
	}

	static getDerivedStateFromError() {
		return { failed: true };
	}

	render() {
		if ( this.state.failed ) {
			return (
				<Notice status="error">
					{ __( 'This screen couldn’t load.', 'kwazi' ) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => window.location.reload() }
					>
						{ __( 'Reload the page', 'kwazi' ) }
					</Button>
				</Notice>
			);
		}
		return this.props.children;
	}
}
