/**
 * Thin wrapper around the Kwazi REST API. Errors arrive as { code, message, details }.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useRef, useState } from '@wordpress/element';

const NAMESPACE = '/kwazi/v1';

/**
 * Drops empty query values so URLs stay clean.
 *
 * @param {Object} query Query values.
 * @return {Object} Query without empty values.
 */
function clean( query = {} ) {
	return Object.fromEntries(
		Object.entries( query ).filter(
			( [ , value ] ) =>
				value !== undefined && value !== null && value !== ''
		)
	);
}

export const api = {
	get: ( path, query ) =>
		apiFetch( { path: addQueryArgs( NAMESPACE + path, clean( query ) ) } ),
	post: ( path, data ) =>
		apiFetch( { path: NAMESPACE + path, method: 'POST', data } ),
	patch: ( path, data ) =>
		apiFetch( { path: NAMESPACE + path, method: 'PATCH', data } ),
	put: ( path, data ) =>
		apiFetch( { path: NAMESPACE + path, method: 'PUT', data } ),
	del: ( path, data ) =>
		apiFetch( { path: NAMESPACE + path, method: 'DELETE', data } ),
};

/**
 * Downloads a file from the API (CSV export, error report) with the logged-in user's rights.
 * A plain link would not carry the REST nonce, so the file is fetched and handed to the browser.
 * CSV routes answer { file_name, csv }; other files (openapi.json) are saved as they come.
 *
 * @param {string} path     API path.
 * @param {Object} query    Query values.
 * @param {string} fileName Suggested file name.
 * @return {Promise<void>} Resolves when the download started.
 */
export async function download( path, query, fileName ) {
	const response = await apiFetch( {
		path: addQueryArgs( NAMESPACE + path, clean( query ) ),
		parse: false,
	} );
	let blob = await response.blob();
	if ( fileName.endsWith( '.csv' ) ) {
		const { csv } = JSON.parse( await blob.text() );
		blob = new Blob( [ csv ], { type: 'text/csv;charset=utf-8' } );
	}
	const url = URL.createObjectURL( blob );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = fileName;
	link.click();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}

/**
 * The total of a paged list. The server counts on the first page only, so later pages keep it.
 *
 * @param {Object|undefined} page Page from the API ({ items, next_cursor, total }).
 * @return {number} Total.
 */
export function useTotal( page ) {
	const known = useRef( 0 );
	if ( Number.isInteger( page?.total ) ) {
		known.current = page.total;
	}
	return known.current;
}

/**
 * Loads a GET resource and reloads it when the path or query changes.
 *
 * @param {string|null} path  API path, or null to skip.
 * @param {Object}      query Query values.
 * @return {{data: *, error: Object|null, loading: boolean, reload: Function}} State.
 */
export function useResource( path, query = {} ) {
	const [ state, setState ] = useState( {
		data: null,
		error: null,
		loading: !! path,
	} );
	const [ version, setVersion ] = useState( 0 );
	const key = JSON.stringify( [ path, clean( query ), version ] );

	useEffect( () => {
		if ( ! path ) {
			return;
		}
		let alive = true;
		setState( ( previous ) => ( { ...previous, loading: true } ) );
		api.get( path, query )
			.then(
				( data ) =>
					alive && setState( { data, error: null, loading: false } )
			)
			.catch(
				( error ) =>
					alive && setState( { data: null, error, loading: false } )
			);
		return () => {
			alive = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key ] );

	return { ...state, reload: () => setVersion( ( n ) => n + 1 ) };
}

/**
 * Guards a list against an older response that lands after a newer one (a filter changed twice
 * quickly): call it before a request, then ask the result whether that request is still the latest.
 *
 * @return {() => (() => boolean)} Start a request.
 */
export function latestGuard() {
	let latest = 0;
	return () => {
		const ticket = ++latest;
		return () => ticket === latest;
	};
}

/**
 * latestGuard() that lives as long as the component.
 *
 * @return {() => (() => boolean)} Start a request.
 */
export function useLatest() {
	const guard = useRef( null );
	guard.current = guard.current || latestGuard();
	return guard.current;
}
