/**
 * Helpers for the form builder and the submissions screen.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

export const ENTITY_LABELS = {
	contact: __( 'Contact', 'kwazi' ),
	organization: __( 'Organization', 'kwazi' ),
	submission: __( 'Submission', 'kwazi' ),
};

/**
 * Standard fields a form can fill in, by entity.
 */
export const STANDARD_TARGETS = {
	contact: [
		{ target: 'contact.first_name', label: __( 'First name', 'kwazi' ) },
		{ target: 'contact.last_name', label: __( 'Last name', 'kwazi' ) },
		{ target: 'contact.email', label: __( 'Email', 'kwazi' ) },
		{ target: 'contact.phone', label: __( 'Phone', 'kwazi' ) },
	],
	organization: [
		{ target: 'organization.name', label: __( 'Name', 'kwazi' ) },
		{
			target: 'organization.vat_number',
			label: __( 'VAT number', 'kwazi' ),
		},
		{ target: 'organization.website', label: __( 'Website', 'kwazi' ) },
		{ target: 'organization.email', label: __( 'Email', 'kwazi' ) },
		{ target: 'organization.phone', label: __( 'Phone', 'kwazi' ) },
	],
};

/**
 * The field a target fills in, e.g. "Organization · Team size".
 *
 * @param {string} target Target, e.g. contact.email or organization.fields.team_size.
 * @param {Object} fields Custom fields by entity.
 * @return {string} Label.
 */
export function targetLabel( target, fields = {} ) {
	const [ entity, kind, key ] = target.split( '.' );
	let name = kind;
	if ( 'fields' === kind ) {
		const field = ( fields[ entity ] || [] ).find( ( f ) => f.key === key );
		name = field ? field.label : key;
	} else {
		const standard = ( STANDARD_TARGETS[ entity ] || [] ).find(
			( t ) => t.target === target
		);
		name = standard ? standard.label : kind;
	}
	return `${ ENTITY_LABELS[ entity ] || entity } · ${ name }`;
}

/**
 * Whether a target is a number field (only those take a minimum and a maximum).
 *
 * @param {string} target Target, e.g. organization.fields.team_size.
 * @param {Object} fields Custom fields by entity, as the builder loads them.
 * @return {boolean} Number field.
 */
export function isNumberTarget( target, fields = {} ) {
	const [ entity, kind, key ] = String( target ).split( '.' );
	return (
		'fields' === kind &&
		( fields?.[ entity ] || [] ).some(
			( f ) => f.key === key && 'number' === f.type
		)
	);
}

/**
 * Label of a field element in the form: its own question, else the field name.
 *
 * @param {Object} element Field element.
 * @param {Object} fields  Custom fields by entity.
 * @return {string} Label.
 */
export function elementLabel( element, fields = {} ) {
	return (
		element.label ||
		targetLabel( element.target, fields ).split( ' · ' )[ 1 ]
	);
}

/**
 * "5 fields · consent · organization" for the list of forms.
 *
 * @param {Object} definition Form definition.
 * @return {string} Summary.
 */
export function formSummary( definition ) {
	const elements = definition?.elements || [];
	const count = elements.filter( ( e ) => 'field' === e.type ).length;
	const parts = [
		/* translators: %d: number of fields */
		sprintf( _n( '%d field', '%d fields', count, 'kwazi' ), count ),
	];
	if ( elements.some( ( e ) => 'consent' === e.type && ! e.marketing ) ) {
		parts.push( __( 'consent', 'kwazi' ) );
	}
	if (
		elements.some(
			( e ) =>
				'field' === e.type && e.target.startsWith( 'organization.' )
		)
	) {
		parts.push( __( 'organization', 'kwazi' ) );
	}
	if ( elements.some( ( e ) => 'consent' === e.type && e.marketing ) ) {
		parts.push( __( 'confirmed by email', 'kwazi' ) );
	}
	return parts.join( ' · ' );
}

/**
 * State in the list of forms: draft, published, or published but on no page and not used for
 * booking ("not placed": visitors cannot reach it).
 *
 * @param {Object} form Form with status, used_on and booking.
 * @return {string} draft, publish or not_placed.
 */
export function formState( form ) {
	if ( 'publish' !== form.status ) {
		return 'draft';
	}
	return form.used_on?.length || form.booking ? 'publish' : 'not_placed';
}

/**
 * Where a form is shown, in one line for the list of forms.
 *
 * @param {Array} usedOn Pages from used_on.
 * @return {string} Summary.
 */
export function usedOnSummary( usedOn ) {
	if ( ! usedOn?.length ) {
		return __( 'Not on a page yet', 'kwazi' );
	}
	const titles = usedOn.slice( 0, 3 ).map( ( p ) => p.title );
	const more = usedOn.length - titles.length;
	return more > 0
		? sprintf(
				/* translators: 1: page titles, 2: number of other pages */
				__( 'On: %1$s and %2$d more', 'kwazi' ),
				titles.join( ', ' ),
				more
			)
		: sprintf(
				/* translators: %s: page titles */
				__( 'On: %s', 'kwazi' ),
				titles.join( ', ' )
			);
}

/**
 * What deleting a form means, naming the pages that still show it.
 *
 * @param {Object} form Form with used_on.
 * @return {string} Message for the confirmation.
 */
export function deleteFormMessage( form ) {
	const result = __(
		'The form moves to the trash. Its submissions are kept.',
		'kwazi'
	);
	if ( ! form?.used_on?.length ) {
		return result;
	}
	return (
		sprintf(
			/* translators: %s: page titles */
			__(
				'This form is still on: %s. Those pages won’t show it anymore.',
				'kwazi'
			),
			form.used_on.map( ( p ) => p.title ).join( ', ' )
		) +
		' ' +
		result
	);
}

/**
 * A copy of the list with one item moved up (-1) or down (1).
 *
 * @param {Array}  list  List.
 * @param {number} index Item.
 * @param {number} delta -1 or 1.
 * @return {Array} New list.
 */
export function moveElement( list, index, delta ) {
	const to = index + delta;
	if ( to < 0 || to >= list.length ) {
		return list;
	}
	const copy = [ ...list ];
	[ copy[ index ], copy[ to ] ] = [ copy[ to ], copy[ index ] ];
	return copy;
}

/**
 * A new element with every key the API expects.
 *
 * @param {string} type   field, heading, paragraph or consent.
 * @param {string} target Target of a field element.
 * @return {Object} Element.
 */
export function newElement( type, target = '' ) {
	if ( 'field' === type ) {
		return {
			type,
			target,
			label: '',
			placeholder: '',
			help: '',
			required: false,
			width: 100,
		};
	}
	if ( 'consent' === type ) {
		return {
			type,
			purpose: 'consent',
			text: '',
			required: false,
			link: 'privacy_policy',
			marketing: false,
		};
	}
	return { type, text: '' };
}

/**
 * Who sent a submission.
 *
 * @param {Object} submission Submission.
 * @return {string} Name.
 */
export function submissionName( submission ) {
	if ( submission.contact?.name ) {
		return submission.contact.name;
	}
	const values = submission.values || {};
	const name = [
		values[ 'contact.first_name' ],
		values[ 'contact.last_name' ],
	]
		.filter( Boolean )
		.join( ' ' );
	return name || values[ 'contact.email' ] || __( 'Anonymous', 'kwazi' );
}

/**
 * What happened with a submission, in a few words.
 *
 * @param {Object} submission Submission.
 * @return {string} Result.
 */
export function submissionResult( submission ) {
	if ( 'spam' === submission.status ) {
		const reasons = {
			honeypot: __( 'spam: filled in by a bot', 'kwazi' ),
			too_fast: __( 'spam: sent too fast for a person', 'kwazi' ),
			invalid: __( 'spam: the form was too old or copied', 'kwazi' ),
		};
		return reasons[ submission.spam_reason ] || __( 'spam', 'kwazi' );
	}
	const results = {
		created: __( 'new contact', 'kwazi' ),
		matched: __( 'existing contact', 'kwazi' ),
		no_contact: __( 'no contact', 'kwazi' ),
		failed: __( 'could not be processed', 'kwazi' ),
	};
	return results[ submission.result ] || '';
}

/**
 * Where an error of the form definition is, e.g. "Element 3" for elements.2.target.
 *
 * @param {string} key Error key from the API.
 * @return {string} Place.
 */
export function errorPlace( key ) {
	const match = /^elements\.(\d+)\./.exec( key );
	if ( match ) {
		/* translators: %d: position of the element in the form */
		return sprintf( __( 'Part %d', 'kwazi' ), Number( match[ 1 ] ) + 1 );
	}
	const places = {
		name: __( 'Form name', 'kwazi' ),
		elements: __( 'Fields', 'kwazi' ),
		submit_label: __( 'Button text', 'kwazi' ),
		after_submit: __( 'After sending', 'kwazi' ),
		notify: __( 'Email notification', 'kwazi' ),
		new_contacts: __( 'New contacts', 'kwazi' ),
		style: __( 'Style', 'kwazi' ),
	};
	return places[ key.split( '.' )[ 0 ] ] || key;
}

/**
 * Widths an element can have (percent) and the twelfths of a row they take.
 */
export const WIDTHS = { 100: 12, 75: 9, 67: 8, 50: 6, 33: 4, 25: 3 };

const EQUAL = { 1: 100, 2: 50, 3: 33, 4: 25 };

/**
 * Twelfths of a row an element takes: fields, headings, text and consents all have a width.
 *
 * @param {Object} element Element.
 * @return {number} 1–12.
 */
export const span = ( element ) => WIDTHS[ element.width ] || 12;

/**
 * Elements grouped into rows: elements share a row while their widths fit in 100%.
 *
 * @param {Array} elements Elements.
 * @return {number[][]} Rows of element indexes.
 */
export function rowsOf( elements ) {
	const rows = [];
	let used = 12;
	elements.forEach( ( element, index ) => {
		const size = span( element );
		if ( used + size > 12 ) {
			rows.push( [ index ] );
			used = size;
		} else {
			rows[ rows.length - 1 ].push( index );
			used += size;
		}
	} );
	return rows;
}

/**
 * Moves an element by dragging. On the left or right side of an element it joins that element's row,
 * and the row is shared equally (at most four); above or below, it goes before or after the
 * whole row at full width. The row it leaves is shared equally again.
 *
 * @param {Array}  list Elements.
 * @param {number} from Dragged element.
 * @param {number} to   Element it was dropped on.
 * @param {string} zone left, right, before or after.
 * @return {Array} New list (the old one is not changed).
 */
export function dropElement( list, from, to, zone ) {
	if ( from === to ) {
		return list;
	}
	const copies = new Map( list.map( ( e ) => [ e, { ...e } ] ) );
	const moved = copies.get( list[ from ] );
	const target = copies.get( list[ to ] );
	const sideways = 'left' === zone || 'right' === zone;

	// The row it leaves first, so the rows below are computed with the new widths.
	const left = rowsOf( list )
		.find( ( row ) => row.includes( from ) )
		.filter( ( index ) => index !== from )
		.map( ( index ) => copies.get( list[ index ] ) );
	left.forEach( ( element ) => ( element.width = EQUAL[ left.length ] ) );

	const rest = list
		.filter( ( element, index ) => index !== from )
		.map( ( element ) => copies.get( element ) );
	const at = rest.indexOf( target );
	const row = rowsOf( rest ).find( ( r ) => r.includes( at ) );

	if ( sideways && row.length < 4 ) {
		const shared = [ ...row.map( ( index ) => rest[ index ] ), moved ];
		rest.splice( 'left' === zone ? at : at + 1, 0, moved );
		shared.forEach(
			( element ) => ( element.width = EQUAL[ shared.length ] )
		);
		return rest;
	}
	const before = 'before' === zone || 'left' === zone;
	moved.width = 100;
	rest.splice( before ? row[ 0 ] : row[ row.length - 1 ] + 1, 0, moved );
	return rest;
}

/**
 * What booking does with a form, e.g. "Booking: default form · Intro call, Consult", or '' when
 * booking does not use it.
 *
 * @param {Object|null} booking The booking field of a form from the API.
 * @return {string} Label.
 */
export function bookingUseLabel( booking ) {
	if ( ! booking ) {
		return '';
	}
	const parts = [];
	if ( booking.default ) {
		parts.push( __( 'default form', 'kwazi' ) );
	}
	if ( booking.services?.length ) {
		parts.push( booking.services.map( ( s ) => s.name ).join( ', ' ) );
	}
	return sprintf(
		/* translators: %s: where booking uses the form */
		__( 'Booking: %s', 'kwazi' ),
		parts.join( ' · ' )
	);
}

/**
 * Why a form that booking uses cannot be deleted, and where to change that.
 *
 * @param {Object} form Form with name and booking.
 * @return {string} Message.
 */
export function bookingKeepsFormMessage( form ) {
	const where = [];
	if ( form.booking?.default ) {
		where.push( __( 'Settings → Booking (default form)', 'kwazi' ) );
	}
	if ( form.booking?.services?.length ) {
		where.push(
			sprintf(
				/* translators: %s: service names */
				__( 'Services & team: %s', 'kwazi' ),
				form.booking.services.map( ( s ) => s.name ).join( ', ' )
			)
		);
	}
	return sprintf(
		/* translators: 1: form name, 2: where it is used */
		__(
			'“%1$s” is what visitors fill in when they book online. Choose another form first under %2$s; then you can delete it.',
			'kwazi'
		),
		form.name,
		where.join( ' ' + __( 'and', 'kwazi' ) + ' ' )
	);
}

/**
 * Names of the forms that ask for a field (Settings → Fields, "Used in").
 *
 * @param {Array}  forms  Forms with their definition.
 * @param {string} target Target, e.g. contact.fields.date_of_birth or contact.email.
 * @return {string[]} Form names.
 */
export function fieldUsage( forms, target ) {
	return forms
		.filter( ( form ) =>
			( form.definition?.elements || [] ).some(
				( element ) =>
					'field' === element.type && element.target === target
			)
		)
		.map( ( form ) => form.name );
}

/**
 * Route to the submissions of a form, opened on one submission when given.
 *
 * @param {number|null} formId Form id, or null for all forms.
 * @param {string}      id     Submission id (optional).
 * @return {string} Route for href() or navigate().
 */
export function submissionPath( formId, id ) {
	const base = formId ? `forms/${ formId }/submissions` : 'forms/submissions';
	return id ? `${ base }?submission=${ encodeURIComponent( id ) }` : base;
}
