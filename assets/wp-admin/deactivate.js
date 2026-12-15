/**
 * The question when Kwazi is deactivated: a dialog over the plugins screen. "Skip" deactivates at
 * once; "Send" posts the answer first and then deactivates, also when sending fails. Without
 * JavaScript, or without <dialog>, the link deactivates as usual.
 */
( function () {
	const config = window.kwaziDeactivate;
	if ( ! config || ! window.HTMLDialogElement ) {
		return;
	}
	const row = document.querySelector(
		'tr[data-plugin="' + window.CSS.escape( config.plugin ) + '"]'
	);
	const link = row && row.querySelector( '.deactivate a' );
	if ( ! link ) {
		return;
	}

	/**
	 * A new element with a class and text.
	 *
	 * @param {string} tag       Tag.
	 * @param {string} className Class.
	 * @param {string} text      Text.
	 * @return {HTMLElement} Element.
	 */
	function make( tag, className, text ) {
		const el = document.createElement( tag );
		if ( className ) {
			el.className = className;
		}
		if ( text ) {
			el.textContent = text;
		}
		return el;
	}

	link.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		const go = function () {
			window.location.href = link.href;
		};
		const t = config.messages;
		const dialog = make( 'dialog', 'kwazi-deactivate' );
		const form = make( 'form', '' );
		form.method = 'dialog';
		const title = make( 'h2', '', t.title );
		title.id = 'kwazi-deactivate-title';
		dialog.setAttribute( 'aria-labelledby', title.id );
		form.appendChild( title );
		form.appendChild( make( 'p', '', t.intro ) );

		const reasons = make( 'fieldset', 'kwazi-deactivate__reasons' );
		const legend = make( 'legend', 'screen-reader-text', t.intro );
		reasons.appendChild( legend );
		Object.keys( config.reasons ).forEach( function ( key ) {
			const label = make( 'label', '' );
			const input = make( 'input', '' );
			input.type = 'radio';
			input.name = 'kwazi_reason';
			input.value = key;
			label.appendChild( input );
			label.appendChild(
				document.createTextNode( ' ' + config.reasons[ key ] )
			);
			reasons.appendChild( label );
		} );
		form.appendChild( reasons );

		const more = make( 'label', 'kwazi-deactivate__more', t.more );
		const text = make( 'textarea', '' );
		text.maxLength = 1000;
		text.rows = 3;
		more.appendChild( text );
		form.appendChild( more );
		form.appendChild( make( 'p', 'description', t.note ) );

		const actions = make( 'p', 'kwazi-deactivate__actions' );
		const skip = make( 'button', 'button', t.skip );
		skip.type = 'button';
		skip.addEventListener( 'click', go );
		const send = make( 'button', 'button button-primary', t.send );
		send.type = 'button';
		send.disabled = true;
		reasons.addEventListener( 'change', function () {
			send.disabled = false;
		} );
		send.addEventListener( 'click', function () {
			const chosen = form.querySelector(
				'input[name="kwazi_reason"]:checked'
			);
			send.disabled = true;
			skip.disabled = true;
			window
				.fetch( config.path, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': config.nonce,
					},
					body: JSON.stringify( {
						reason: chosen ? chosen.value : 'other',
						text: text.value,
					} ),
				} )
				.catch( function () {} )
				.then( go );
		} );
		actions.appendChild( skip );
		actions.appendChild( send );
		form.appendChild( actions );

		dialog.appendChild( form );
		dialog.addEventListener( 'close', function () {
			dialog.remove();
		} );
		document.body.appendChild( dialog );
		dialog.showModal();
	} );
} )();
