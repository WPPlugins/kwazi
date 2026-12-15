/**
 * Kwazi forms on the website: sends without reloading and shows errors next to the fields and in a
 * summary (WCAG). Without this script the form still works with a normal POST. Every text is set
 * with textContent, never as HTML.
 */
( function () {
	const config = window.kwaziForm || { messages: {} };
	const text = ( code ) =>
		config.messages[ code ] || config.messages.invalid || code;

	/**
	 * Values in the shape of the REST endpoint: fields by target, consents as a list.
	 *
	 * @param {HTMLFormElement} form Form.
	 * @return {Object} Body.
	 */
	function body( form ) {
		const data = new FormData( form );
		const fields = {};
		for ( const [ name, value ] of data.entries() ) {
			const match = /^fields\[(.+?)\](\[\])?$/.exec( name );
			if ( ! match ) {
				continue;
			}
			if ( match[ 2 ] ) {
				( fields[ match[ 1 ] ] = fields[ match[ 1 ] ] || [] ).push(
					value
				);
			} else {
				fields[ match[ 1 ] ] = value;
			}
		}
		return {
			fields,
			consents: data.getAll( 'consents[]' ),
			honeypot: data.get( 'kwazi_hp' ) || '',
			token: data.get( 'token' ) || '',
			page: window.location.href,
		};
	}

	/**
	 * Removes the errors of an earlier attempt.
	 *
	 * @param {HTMLFormElement} form Form.
	 */
	function clear( form ) {
		form.querySelectorAll( '.kwazi-form__error' ).forEach( ( el ) =>
			el.remove()
		);
		form.querySelectorAll( '[aria-invalid]' ).forEach( ( el ) => {
			el.removeAttribute( 'aria-invalid' );
			const ids = ( el.getAttribute( 'aria-describedby' ) || '' )
				.split( ' ' )
				.filter( ( id ) => id && ! id.endsWith( '-error' ) );
			if ( ids.length ) {
				el.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				el.removeAttribute( 'aria-describedby' );
			}
		} );
		form.querySelectorAll( '.has-error' ).forEach( ( el ) =>
			el.classList.remove( 'has-error' )
		);
		const summary = form.querySelector( '.kwazi-form__summary' );
		summary.textContent = '';
		summary.hidden = true;
	}

	/**
	 * Shows field errors and a summary with links, then moves focus to the summary.
	 *
	 * @param {HTMLFormElement} form    Form.
	 * @param {Object}          errors  Error codes by target.
	 * @param {string}          general General error code.
	 */
	function show( form, errors, general ) {
		const summary = form.querySelector( '.kwazi-form__summary' );
		if ( general ) {
			const p = document.createElement( 'p' );
			p.textContent = text( general );
			summary.appendChild( p );
		}
		const list = document.createElement( 'ul' );
		// In the order of the form, like the fields themselves.
		form.querySelectorAll( '[data-target]' ).forEach( ( wrap ) => {
			const target = wrap.dataset.target;
			if ( ! errors[ target ] ) {
				return;
			}
			const control = wrap.querySelector(
				'fieldset, input, textarea, select'
			);
			const id = control.id + '-error';
			const message = document.createElement( 'p' );
			message.className = 'kwazi-form__error';
			message.id = id;
			message.textContent = text( errors[ target ] );
			wrap.appendChild( message );
			wrap.classList.add( 'has-error' );
			control.setAttribute( 'aria-invalid', 'true' );
			control.setAttribute(
				'aria-describedby',
				(
					( control.getAttribute( 'aria-describedby' ) || '' ) +
					' ' +
					id
				).trim()
			);

			const item = document.createElement( 'li' );
			const link = document.createElement( 'a' );
			link.href = '#' + control.id;
			link.textContent =
				wrap.dataset.label.replace( /[\s.:]+$/, '' ) +
				': ' +
				text( errors[ target ] );
			item.appendChild( link );
			list.appendChild( item );
		} );
		if ( list.children.length ) {
			const intro = document.createElement( 'p' );
			intro.textContent = text( 'summary' );
			summary.appendChild( intro );
			summary.appendChild( list );
		}
		summary.hidden = false;
		summary.focus();
	}

	/**
	 * Replaces the form by the thank-you message.
	 *
	 * @param {HTMLFormElement} form    Form.
	 * @param {string}          message Message.
	 */
	function thanks( form, message ) {
		const box = document.createElement( 'div' );
		// Same classes and style variables as the form, so the message keeps its look.
		box.className = form.className + ' kwazi-form--sent';
		if ( form.hasAttribute( 'style' ) ) {
			box.setAttribute( 'style', form.getAttribute( 'style' ) );
		}
		box.id = form.id;
		box.setAttribute( 'role', 'status' );
		box.tabIndex = -1;
		const p = document.createElement( 'p' );
		p.textContent = message || text( 'default_thanks' );
		box.appendChild( p );
		form.replaceWith( box );
		box.focus();
	}

	/**
	 * A page from a cache can carry a token older than a day: get a fresh one.
	 *
	 * @param {HTMLFormElement} form Form.
	 */
	function refreshToken( form ) {
		const input = form.querySelector( '[name="token"]' );
		const issued = parseInt( input.value.split( '.' )[ 1 ] || '0', 10 );
		if ( Date.now() / 1000 - issued < 3600 ) {
			return;
		}
		window
			.fetch( form.dataset.tokenEndpoint, { credentials: 'omit' } )
			.then( ( response ) => ( response.ok ? response.json() : null ) )
			.then( ( data ) => {
				if ( data && data.token ) {
					input.value = data.token;
				}
			} )
			.catch( () => {} );
	}

	/**
	 * Takes over the submit of one form.
	 *
	 * @param {HTMLFormElement} form Form.
	 */
	function enhance( form ) {
		if ( ! window.fetch || ! form.dataset.endpoint ) {
			return;
		}
		form.noValidate = true;
		refreshToken( form );
		const button = form.querySelector( '.kwazi-form__submit' );
		const label = button.textContent;

		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			clear( form );
			button.disabled = true;
			button.textContent = text( 'sending' );
			form.setAttribute( 'aria-busy', 'true' );

			window
				.fetch( form.dataset.endpoint, {
					method: 'POST',
					credentials: 'omit',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( body( form ) ),
				} )
				.then( ( response ) =>
					response
						.json()
						.catch( () => ( {} ) )
						.then( ( data ) => ( { ok: response.ok, data } ) )
				)
				.then( ( { ok, data } ) => {
					if ( ok ) {
						const after = data.after_submit || {};
						if ( 'redirect' === after.type && after.url ) {
							const target = new URL(
								after.url,
								window.location.href
							);
							if ( target.origin === window.location.origin ) {
								window.location.assign( target.href );
								return;
							}
						}
						thanks( form, after.message );
						return;
					}
					const details = Object.assign( {}, data.details || {} );
					let general = '';
					if ( details.token ) {
						general = 'expired';
						delete details.token;
					} else if ( 'kwazi_rate_limited' === data.code ) {
						general = 'rate_limited';
					} else if ( 'kwazi_not_found' === data.code ) {
						general = 'not_found';
					} else if ( 'kwazi_invalid' !== data.code ) {
						general = 'failed';
					}
					show( form, details, general );
				} )
				.catch( () => show( form, {}, 'failed' ) )
				.finally( () => {
					button.disabled = false;
					button.textContent = label;
					form.removeAttribute( 'aria-busy' );
				} );
		} );
	}

	/**
	 * After a POST without JavaScript, the page opens on the errors or the message.
	 */
	function focusResult() {
		const result = document.querySelector(
			'.kwazi-form--sent, .kwazi-form__summary:not([hidden])'
		);
		if ( result ) {
			result.focus();
		}
	}

	/**
	 * Values to fill in, by form target: only fields that are still empty, never checkboxes or
	 * choices (consents are always the visitor's own click).
	 *
	 * @param {HTMLFormElement}        form    Form.
	 * @param {Object<string, string>} details Values by target, e.g. contact.email.
	 */
	function fill( form, details ) {
		form.querySelectorAll( '.kwazi-form__field[data-target]' ).forEach(
			( field ) => {
				const value = details[ field.dataset.target ];
				const input = field.querySelector(
					'input:not([type=hidden]):not([type=checkbox]):not([type=radio])'
				);
				if (
					'string' === typeof value &&
					value &&
					input &&
					! input.value
				) {
					input.value = value;
				}
			}
		);
	}

	/**
	 * A logged-in client: their known details, fetched after loading (never in the cached page).
	 */
	function prefill() {
		const forms = document.querySelectorAll( 'form.kwazi-form' );
		if ( ! config.prefill || ! forms.length ) {
			return;
		}
		window
			.fetch( config.prefill.url, {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': config.prefill.nonce },
			} )
			.then( ( response ) => ( response.ok ? response.json() : {} ) )
			.then( ( details ) =>
				forms.forEach( ( form ) => fill( form, details || {} ) )
			)
			.catch( () => {} );
	}

	// The booking widget reuses the body and the error display for its details step.
	config.ui = { body, clear, show, refreshToken, fill };
	window.kwaziForm = config;

	document.querySelectorAll( 'form.kwazi-form' ).forEach( enhance );
	focusResult();
	prefill();
} )();
