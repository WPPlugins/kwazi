/**
 * Where visitors come from (docs/specs/herkomst.md). Keeps the first and the last source in the
 * first-party cookie kwazi_attr (90 days), and only after consent: found automatically (WP Consent
 * API, Complianz, CookieYes, Cookiebot, Borlabs Cookie, Google Consent Mode v2, IAB TCF v2), from a
 * Google Tag Manager tag, or from the site's own code calling kwaziAttribution.grant(). Without
 * consent this script writes nothing. A plain script for the website (no build step).
 *
 * Kept: utm_source, utm_medium, utm_campaign, utm_content, utm_term, the kind of ad click (never
 * the click id), the path of the landing page (never the query) and the host name of the referrer.
 *
 * @param {Object} root The window (or the global object in unit tests).
 */
( function ( root ) {
	const COOKIE = 'kwazi_attr';
	const MAX_AGE = 90 * 24 * 60 * 60;
	const MAX_BYTES = 1024;
	// Same limits as the server (Touch); a value with @ could be an email address: left out.
	const LIMITS = { s: 100, m: 100, c: 150, o: 150, t: 150 };
	const UTM = {
		s: 'utm_source',
		m: 'utm_medium',
		c: 'utm_campaign',
		o: 'utm_content',
		t: 'utm_term',
	};
	const CLICKS = {
		gclid: [ 'google', 'cpc', 'google' ],
		gbraid: [ 'google', 'cpc', 'google' ],
		wbraid: [ 'google', 'cpc', 'google' ],
		fbclid: [ 'meta', 'paid-social', 'meta' ],
		msclkid: [ 'microsoft', 'cpc', 'microsoft' ],
	};
	const ENGINES = [
		'google',
		'bing',
		'duckduckgo',
		'ecosia',
		'yahoo',
		'qwant',
		'startpage',
		'baidu',
		'yandex',
	];

	const clean = ( value, max ) => {
		const text = String( value || '' )
			.replace( /[\u0000-\u001f\u007f<>]/g, '' )
			.trim()
			.slice( 0, max );
		return text.includes( '@' ) ? '' : text;
	};

	const host = ( url ) => {
		try {
			return new URL( url ).hostname.toLowerCase();
		} catch {
			return '';
		}
	};

	/**
	 * The touch of one page view.
	 *
	 * @param {string} href     Address of the page.
	 * @param {string} referrer document.referrer.
	 * @param {Date}   now      Moment.
	 * @return {{touch: Object, signal: boolean}} The touch, and whether it says where the visitor came from.
	 */
	function touchOf( href, referrer, now ) {
		const url = new URL( href );
		const at = now.toISOString().slice( 0, 19 ) + 'Z';
		const touch = {
			p: url.pathname.replace( /[\s?#<>"\\@]/g, '' ).slice( 0, 255 ),
			a: at,
		};
		const from = host( referrer );
		if ( from && from !== url.hostname.toLowerCase() ) {
			touch.r = from;
		}

		const params = url.searchParams;
		if ( params.get( 'utm_source' ) ) {
			Object.keys( UTM ).forEach( ( key ) => {
				const value = clean( params.get( UTM[ key ] ), LIMITS[ key ] );
				if ( value ) {
					touch[ key ] =
						's' === key || 'm' === key
							? value.toLowerCase()
							: value;
				}
			} );
		}
		const click = Object.keys( CLICKS ).find( ( name ) =>
			params.get( name )
		);
		if ( click ) {
			touch.s = touch.s || CLICKS[ click ][ 0 ];
			touch.m = touch.m || CLICKS[ click ][ 1 ];
			touch.k = CLICKS[ click ][ 2 ];
		}
		if ( touch.s ) {
			return { touch, signal: true };
		}

		if ( touch.r ) {
			const engine = ENGINES.find( ( name ) =>
				new RegExp( '(^|\\.)' + name + '\\.' ).test( touch.r )
			);
			touch.s = engine || touch.r.slice( 0, 100 );
			touch.m = engine ? 'organic' : 'referral';
			return { touch, signal: true };
		}
		touch.s = '(direct)';
		touch.m = '(none)';
		return { touch, signal: false };
	}

	/**
	 * First and last touch after this page view: the first is never replaced, the last only by a
	 * touch with a source (a direct visit keeps the last campaign).
	 *
	 * @param {Object|null} stored  { f, l } from the cookie, or null.
	 * @param {Object}      current From touchOf().
	 * @return {{f: Object, l: Object}} New value.
	 */
	function merge( stored, current ) {
		const first = stored && stored.f ? stored.f : current.touch;
		const last =
			stored && stored.l && ! current.signal ? stored.l : current.touch;
		return { f: first, l: last };
	}

	/**
	 * base64url JSON under 1 KB: content and term go first, then campaigns, then the paths.
	 *
	 * @param {{f: Object, l: Object}} data Touches.
	 * @return {string} Cookie value.
	 */
	function encode( data ) {
		const copy = { f: { ...data.f }, l: { ...data.l } };
		const steps = [
			[ 'l', 'o' ],
			[ 'l', 't' ],
			[ 'f', 'o' ],
			[ 'f', 't' ],
			[ 'l', 'c' ],
			[ 'f', 'c' ],
			[ 'l', 'p' ],
			[ 'f', 'p' ],
			[ 'l', 'r' ],
			[ 'f', 'r' ],
		];
		const toText = () =>
			btoa(
				String.fromCharCode(
					...new TextEncoder().encode( JSON.stringify( copy ) )
				)
			)
				.replace( /\+/g, '-' )
				.replace( /\//g, '_' )
				.replace( /=+$/, '' );
		let text = toText();
		for ( const [ part, key ] of steps ) {
			if ( text.length <= MAX_BYTES ) {
				break;
			}
			delete copy[ part ][ key ];
			text = toText();
		}
		return text;
	}

	/**
	 * The stored touches, or null.
	 *
	 * @param {string} value Cookie value.
	 * @return {Object|null} { f, l }.
	 */
	function decode( value ) {
		try {
			const bytes = Uint8Array.from(
				atob( value.replace( /-/g, '+' ).replace( /_/g, '/' ) ),
				( c ) => c.charCodeAt( 0 )
			);
			const json = new TextDecoder().decode( bytes );
			const data = JSON.parse( json );
			return data && typeof data === 'object' ? data : null;
		} catch {
			return null;
		}
	}

	const doc = () => root.document;

	function read() {
		const match = ( doc().cookie || '' ).match(
			/(?:^|;\s*)kwazi_attr=([^;]+)/
		);
		return match ? decode( match[ 1 ] ) : null;
	}

	function write( value ) {
		const secure = 'https:' === root.location.protocol ? '; Secure' : '';
		doc().cookie =
			COOKIE +
			'=' +
			value +
			'; Path=/; Max-Age=' +
			MAX_AGE +
			'; SameSite=Lax' +
			secure;
	}

	let captured = false;

	/**
	 * Consent given: keep this page view (once per page).
	 */
	function grant() {
		if ( captured ) {
			return;
		}
		captured = true;
		write(
			encode(
				merge(
					read(),
					touchOf(
						root.location.href,
						doc().referrer || '',
						new Date()
					)
				)
			)
		);
	}

	/**
	 * Consent withdrawn: the cookie goes.
	 */
	function revoke() {
		captured = false;
		doc().cookie = COOKIE + '=; Path=/; Max-Age=0; SameSite=Lax';
	}

	/**
	 * A cookie of the page, decoded, or ''.
	 *
	 * @param {string} name Name.
	 * @return {string} Value.
	 */
	function cookie( name ) {
		const pattern = name.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		const match = ( doc().cookie || '' ).match(
			new RegExp( '(?:^|;\\s*)' + pattern + '=([^;]*)' )
		);
		try {
			return match ? decodeURIComponent( match[ 1 ] ) : '';
		} catch {
			return '';
		}
	}

	let borlabsSaved = false;
	let tcfConsent = null;

	/**
	 * The last Google Consent Mode update in the dataLayer (gtag pushes an arguments object). A
	 * default is no answer: only an update is the visitor's choice.
	 *
	 * @param {string} category marketing or statistics.
	 * @return {boolean|null} Yes, no, or unknown.
	 */
	function consentMode( category ) {
		const key =
			'marketing' === category ? 'ad_storage' : 'analytics_storage';
		const layer = Array.isArray( root.dataLayer ) ? root.dataLayer : [];
		for ( let i = layer.length - 1; i >= 0; i-- ) {
			const entry = layer[ i ];
			if (
				entry &&
				'consent' === entry[ 0 ] &&
				'update' === entry[ 1 ] &&
				entry[ 2 ] &&
				entry[ 2 ][ key ]
			) {
				return 'granted' === entry[ 2 ][ key ];
			}
		}
		return null;
	}

	/**
	 * Every source of consent, in order: yes (true), no (false) or unknown (null). Sources verified
	 * against the tools on 2026-10-29 (herkomst.md → Uitbreiding 1.0.6).
	 *
	 * @param {string} category marketing or statistics.
	 * @return {Array<() => (boolean|null)>} Adapters.
	 */
	function sources( category ) {
		return [
			// WP Consent API: when it is there, it decides (as on the server).
			() =>
				'function' === typeof root.wp_has_consent
					? !! root.wp_has_consent( category )
					: null,
			// Complianz: its category cookie; empty is undecided (cmplz_has_consent says yes then in opt-out regions).
			() => {
				if ( 'function' !== typeof root.cmplz_has_consent ) {
					return null;
				}
				const prefix =
					( root.complianz && root.complianz.prefix ) || 'cmplz_';
				const value = cookie( prefix + category );
				if ( 'allow' === value ) {
					return true;
				}
				return 'deny' === value ? false : null;
			},
			// CookieYes.
			() => {
				if ( 'function' !== typeof root.getCkyConsent ) {
					return null;
				}
				const state = root.getCkyConsent();
				if ( ! state || true !== state.isUserActionCompleted ) {
					return null;
				}
				const value =
					state.categories &&
					state.categories[
						'marketing' === category ? 'advertisement' : 'analytics'
					];
				return 'boolean' === typeof value ? value : null;
			},
			// Cookiebot: hasResponse is false until the visitor chose.
			() => {
				const bot = root.Cookiebot;
				if ( ! bot || true !== bot.hasResponse || ! bot.consent ) {
					return null;
				}
				const value = bot.consent[ category ];
				return 'boolean' === typeof value ? value : null;
			},
			// Borlabs Cookie 3: "no" only once the visitor saved a choice on this page.
			() => {
				const consents =
					root.BorlabsCookie && root.BorlabsCookie.Consents;
				if (
					! consents ||
					'function' !== typeof consents.hasConsentForServiceGroup
				) {
					return null;
				}
				if ( consents.hasConsentForServiceGroup( category ) ) {
					return true;
				}
				return borlabsSaved ? false : null;
			},
			() => consentMode( category ),
			// IAB TCF v2: purpose 1 (store information on a device).
			() => tcfConsent,
		];
	}

	/**
	 * The first source that knows: yes or no. A tool that throws knows nothing (never yes).
	 *
	 * @param {string} category marketing or statistics.
	 * @return {boolean|null} Answer.
	 */
	function decide( category ) {
		for ( const source of sources( category ) ) {
			let answer = null;
			try {
				answer = source();
			} catch {
				answer = null;
			}
			if ( null !== answer && undefined !== answer ) {
				return answer;
			}
		}
		return null;
	}

	/**
	 * Follows the consent of the visitor: yes keeps this visit, an explicit no removes the cookie,
	 * unknown changes nothing (a slow banner never wipes the first source).
	 *
	 * @param {string} category marketing or statistics.
	 */
	function follow( category ) {
		const check = () => {
			const answer = decide( category );
			if ( true === answer ) {
				grant();
			} else if ( false === answer ) {
				revoke();
			}
		};
		const later = () => root.setTimeout( check, 300 );
		const d = doc();
		check();
		[
			'wp_listen_for_consent_change',
			'cmplz_status_change',
			'cmplz_fire_categories',
			'cmplz_revoke',
			'cookieyes_consent_update',
			'RCB/OptIn/All',
			'RCB/OptOut/All',
		].forEach( ( name ) => d.addEventListener( name, later ) );
		[
			'CookiebotOnConsentReady',
			'CookiebotOnAccept',
			'CookiebotOnDecline',
		].forEach( ( name ) => root.addEventListener( name, later ) );
		root.addEventListener( 'borlabs-cookie-consent-saved', () => {
			borlabsSaved = true;
			later();
		} );
		// Banners without an event of their own (Consent Mode): look again after a click.
		d.addEventListener( 'click', later, true );
		d.addEventListener( 'DOMContentLoaded', check );
		root.addEventListener( 'load', () => {
			check();
			root.setTimeout( check, 2000 );
		} );
		if ( 'function' === typeof root.__tcfapi ) {
			try {
				root.__tcfapi( 'addEventListener', 2, ( data, success ) => {
					if (
						success &&
						data &&
						[ 'tcloaded', 'useractioncomplete' ].includes(
							data.eventStatus
						)
					) {
						tcfConsent = !! (
							data.purpose &&
							data.purpose.consents &&
							data.purpose.consents[ 1 ]
						);
						check();
					}
				} );
			} catch {}
		}
	}

	root.kwaziAttribution = {
		touchOf,
		merge,
		encode,
		decode,
		grant,
		revoke,
		decide,
	};

	// How this site gives consent (Settings → General in Kwazi).
	const config = root.kwaziAttributionConfig || {};
	if ( config.granted ) {
		// The Tag Manager tag sets this: GTM only fires the tag with consent.
		grant();
	} else if (
		[ 'auto', 'wp_consent_api' ].includes( config.consent ) &&
		root.document
	) {
		follow( config.category || 'marketing' );
	}
} )( typeof window !== 'undefined' ? window : globalThis );
