/**
 * Saves a file Kwazi put on the page (data-kwazi-file, base64): the client's own copy, an
 * appointment for the calendar. A link with a data: address would not survive wp_kses.
 * Only Kwazi's own kinds of file, only inside Kwazi's own markup: data attributes also pass the
 * filters of ordinary post content.
 */
( function () {
	const KINDS = {
		ics: 'text/calendar',
		xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		csv: 'text/csv;charset=utf-8',
	};
	const INSIDE =
		'.kwazi-client [data-kwazi-file], .kwazi-booking__calendar [data-kwazi-file]';

	function save( link ) {
		const match = /^[a-z0-9-]+\.(ics|xlsx|csv)$/.exec(
			link.dataset.kwaziName || ''
		);
		if ( ! match || ! link.matches( INSIDE ) ) {
			return;
		}
		const bytes = window.atob( link.dataset.kwaziFile );
		const data = new Uint8Array( bytes.length );
		for ( let i = 0; i < bytes.length; i++ ) {
			data[ i ] = bytes.charCodeAt( i );
		}
		const url = URL.createObjectURL(
			new Blob( [ data ], { type: KINDS[ match[ 1 ] ] } )
		);
		const a = document.createElement( 'a' );
		a.href = url;
		a.download = match[ 0 ];
		document.body.appendChild( a );
		a.click();
		a.remove();
		setTimeout( () => URL.revokeObjectURL( url ), 1000 );
	}
	document.addEventListener( 'click', function ( event ) {
		const link = event.target.closest && event.target.closest( INSIDE );
		if ( link ) {
			event.preventDefault();
			save( link );
		}
	} );
	// Right after the client asked for their own copy, once; only in the client portal.
	const ready = document.querySelector(
		'.kwazi-client [data-kwazi-file][data-kwazi-auto]'
	);
	if ( ready ) {
		save( ready );
	}
} )();
