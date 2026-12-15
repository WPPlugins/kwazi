/**
 * Dates and times in the format of WordPress (Settings → General): the letters of PHP's date() as
 * WordPress offers them, in the time zone of the business, with the names of days and months in
 * the language of the page. A plain script for the website (no build step); the admin app imports
 * the same file, so both show a moment the way the site owner chose.
 *
 * @param {Object} root The window (or the global object in unit tests).
 */
( function ( root ) {
	const pad = ( n ) => String( n ).padStart( 2, '0' );

	// Building a formatter is slow; a calendar month formats hundreds of moments with a few of them.
	const formatters = new Map();
	const formatter = ( locale, options ) => {
		const key = locale + JSON.stringify( options );
		if ( ! formatters.has( key ) ) {
			formatters.set( key, new Intl.DateTimeFormat( locale, options ) );
		}
		return formatters.get( key );
	};

	/**
	 * The parts of a moment in a time zone.
	 *
	 * @param {Date}   date     Moment.
	 * @param {string} timeZone Time zone.
	 * @return {Object} Year, month, day, hour (0–23), minute, second, weekday (0 = Sunday) and noon of that day in UTC.
	 */
	function parts( date, timeZone ) {
		const out = {};
		formatter( 'en-US', {
			timeZone,
			hourCycle: 'h23',
			year: 'numeric',
			month: 'numeric',
			day: 'numeric',
			hour: 'numeric',
			minute: 'numeric',
			second: 'numeric',
		} )
			.formatToParts( date )
			.forEach( ( part ) => ( out[ part.type ] = part.value ) );
		const noon = new Date(
			Date.UTC( +out.year, +out.month - 1, +out.day, 12 )
		);
		return {
			y: +out.year,
			m: +out.month,
			d: +out.day,
			// Some engines write midnight as 24.
			H: +out.hour % 24,
			i: +out.minute,
			s: +out.second,
			w: noon.getUTCDay(),
			noon,
		};
	}

	/**
	 * A name of a day or month in a language (formatted at noon UTC, so no zone moves the day).
	 *
	 * @param {Date}   noon    Noon of the day in UTC.
	 * @param {string} locale  Language.
	 * @param {Object} options Intl options.
	 * @return {string} Name.
	 */
	function name( noon, locale, options ) {
		return formatter( locale, {
			timeZone: 'UTC',
			...options,
		} ).format( noon );
	}

	/**
	 * English ordinal suffix of a day (PHP's S).
	 *
	 * @param {number} d Day of the month.
	 * @return {string} st, nd, rd or th.
	 */
	function suffix( d ) {
		if ( d % 100 >= 11 && d % 100 <= 13 ) {
			return 'th';
		}
		return [ 'th', 'st', 'nd', 'rd' ][ d % 10 ] || 'th';
	}

	/**
	 * A moment in a PHP date format. Other characters stay as they are; a backslash escapes the next.
	 *
	 * @param {string} php              Format, e.g. "F j, Y" or "H:i".
	 * @param {Date}   date             Moment.
	 * @param {Object} options          Options.
	 * @param {string} options.timeZone Time zone of the business.
	 * @param {string} options.locale   Language of the page.
	 * @return {string} Text.
	 */
	function format( php, date, { timeZone, locale } = {} ) {
		const t = parts( date, timeZone );
		const g = t.H % 12 || 12;
		const letters = {
			d: () => pad( t.d ),
			j: () => t.d,
			S: () => suffix( t.d ),
			D: () => name( t.noon, locale, { weekday: 'short' } ),
			l: () => name( t.noon, locale, { weekday: 'long' } ),
			N: () => t.w || 7,
			w: () => t.w,
			F: () => name( t.noon, locale, { month: 'long' } ),
			M: () => name( t.noon, locale, { month: 'short' } ),
			m: () => pad( t.m ),
			n: () => t.m,
			Y: () => t.y,
			y: () => pad( t.y % 100 ),
			a: () => ( t.H < 12 ? 'am' : 'pm' ),
			A: () => ( t.H < 12 ? 'AM' : 'PM' ),
			g: () => g,
			G: () => t.H,
			h: () => pad( g ),
			H: () => pad( t.H ),
			i: () => pad( t.i ),
			s: () => pad( t.s ),
		};
		let out = '';
		for ( let k = 0; k < php.length; k++ ) {
			const c = php[ k ];
			if ( '\\' === c ) {
				k++;
				out += php[ k ] ?? '';
			} else {
				out += letters[ c ] ? letters[ c ]() : c;
			}
		}
		return out;
	}

	root.kwaziDate = { format };
} )( typeof window !== 'undefined' ? window : globalThis );
