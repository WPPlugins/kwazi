/**
 * Putting a form or the booking widget on a page: the pages that already show it, and a dialog
 * to choose an existing page or a new draft page.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { api } from '../lib/api';
import Picker from './Picker';
import { Button, ErrorNotice, Field } from './ui';

/**
 * Pages that show something, with a link to view and to edit each one.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.pages Pages: id, title, status, url, edit_url.
 * @param {string} props.empty Text when there are none.
 * @return {Element} List.
 */
export function UsedOnList( { pages, empty } ) {
	if ( ! pages.length ) {
		return <p className="kw-muted">{ empty }</p>;
	}
	return (
		<ul className="kw-plain-list">
			{ pages.map( ( page ) => (
				<li key={ page.id }>
					{ page.url ? (
						<a href={ page.url }>{ page.title }</a>
					) : (
						page.title
					) }
					{ 'publish' !== page.status && (
						<span className="kw-muted"> ({ page.status })</span>
					) }
					{ page.edit_url && (
						<>
							{ ' · ' }
							<a href={ page.edit_url }>
								{ __( 'Edit', 'kwazi' ) }
							</a>
						</>
					) }
				</li>
			) ) }
		</ul>
	);
}

/**
 * Choose an existing page of the site: search, pick, or "Choose another".
 *
 * @param {Object}   props          Props.
 * @param {?Object}  props.page     Chosen page ({ id, label }) or null.
 * @param {Function} props.onChange Called with the page, or null to choose again.
 * @return {Element} Picker.
 */
export function PagePicker( { page, onChange } ) {
	return page ? (
		<p>
			<b>{ page.label }</b>{ ' ' }
			<Button variant="link" onClick={ () => onChange( null ) }>
				{ __( 'Choose another', 'kwazi' ) }
			</Button>
		</p>
	) : (
		<Picker
			label={ __( 'Page', 'kwazi' ) }
			placeholder={ __( 'Search pages…', 'kwazi' ) }
			search={ async ( term ) =>
				(
					await apiFetch( {
						path: `/wp/v2/pages?search=${ encodeURIComponent( term ) }&per_page=8&_fields=id,title`,
					} )
				).map( ( p ) => ( {
					id: p.id,
					label:
						new window.DOMParser().parseFromString(
							p.title.rendered,
							'text/html'
						).documentElement.textContent ||
						__( '(no title)', 'kwazi' ),
				} ) )
			}
			onPick={ onChange }
		/>
	);
}

/**
 * Chooses an existing page or a new draft page, then posts to the embed route.
 *
 * @param {Object}                 props              Props.
 * @param {string}                 props.path         Route that puts it on a page.
 * @param {Object}                 props.body         Extra body, e.g. the service.
 * @param {string}                 props.submit       Text of the button.
 * @param {string}                 props.existingHint What happens with an existing page.
 * @param {()=>void}               props.onCancel     Closes.
 * @param {(result: Object)=>void} props.onPlaced     Called with the result.
 * @return {Element} Dialog.
 */
export function PlaceDialog( {
	path,
	body = {},
	submit,
	existingHint,
	onCancel,
	onPlaced,
} ) {
	const [ mode, setMode ] = useState( 'new' );
	const [ title, setTitle ] = useState( '' );
	const [ page, setPage ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const place = async () => {
		setBusy( true );
		try {
			onPlaced(
				await api.post( path, {
					...body,
					...( 'new' === mode
						? { new_page_title: title }
						: { page_id: page.id } ),
				} )
			);
		} catch ( err ) {
			setError( err );
			setBusy( false );
		}
	};

	return (
		<Modal
			title={ __( 'Add to a page', 'kwazi' ) }
			onRequestClose={ onCancel }
			className="kw-modal"
		>
			<div className="kw-form">
				<ErrorNotice error={ error } />
				<div className="kw-choices">
					<label className="kw-choice" htmlFor="kw-place-new">
						<input
							id="kw-place-new"
							type="radio"
							checked={ 'new' === mode }
							onChange={ () => setMode( 'new' ) }
						/>
						<span>
							{ __( 'New page', 'kwazi' ) }
							<span className="kw-muted">
								{ __(
									'Saved as a draft, so you can check it before it goes live.',
									'kwazi'
								) }
							</span>
						</span>
					</label>
					<label className="kw-choice" htmlFor="kw-place-existing">
						<input
							id="kw-place-existing"
							type="radio"
							checked={ 'existing' === mode }
							onChange={ () => setMode( 'existing' ) }
						/>
						<span>
							{ __( 'Existing page', 'kwazi' ) }
							<span className="kw-muted">{ existingHint }</span>
						</span>
					</label>
				</div>
				{ 'new' === mode ? (
					<Field label={ __( 'Page title', 'kwazi' ) }>
						<input
							type="text"
							value={ title }
							onChange={ ( e ) => setTitle( e.target.value ) }
						/>
					</Field>
				) : (
					<PagePicker page={ page } onChange={ setPage } />
				) }
				<div className="kw-actions">
					<Button onClick={ onCancel }>
						{ __( 'Cancel', 'kwazi' ) }
					</Button>
					<Button
						variant="primary"
						disabled={
							busy || ( 'new' === mode ? ! title.trim() : ! page )
						}
						onClick={ place }
					>
						{ submit }
					</Button>
				</div>
			</div>
		</Modal>
	);
}
