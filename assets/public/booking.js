/**
 * Kwazi booking widget on the website: service → staff member → day and time → details → done,
 * and "move" mode on the manage page (day and time → confirm). No framework and no build step;
 * every text is set with textContent, never as HTML. The details step is the form from the form
 * builder, rendered by the server; form.js shows its errors.
 *
 * @param {Object} root The window (or the global object in unit tests).
 */
( function ( root ) {
	/**
	 * A local day (Y-m-d) plus a number of days.
	 *
	 * @param {string} ymd  Day.
	 * @param {number} days Days to add (may be negative).
	 * @return {string} Day.
	 */
	function addDays( ymd, days ) {
		const date = new Date( ymd + 'T00:00:00Z' );
		date.setUTCDate( date.getUTCDate() + days );
		return date.toISOString().slice( 0, 10 );
	}

	const dayFormats = {};

	/**
	 * The day (Y-m-d) of a moment in a time zone.
	 *
	 * @param {Date}   date     Moment.
	 * @param {string} timeZone Time zone of the business.
	 * @return {string} Day.
	 */
	function dayOf( date, timeZone ) {
		const parts = {};
		// One formatter per time zone: a month of free times asks this hundreds of times.
		dayFormats[ timeZone ] =
			dayFormats[ timeZone ] ||
			new Intl.DateTimeFormat( 'en-US', {
				timeZone,
				year: 'numeric',
				month: '2-digit',
				day: '2-digit',
			} );
		dayFormats[ timeZone ]
			.formatToParts( date )
			.forEach( ( part ) => ( parts[ part.type ] = part.value ) );
		return parts.year + '-' + parts.month + '-' + parts.day;
	}

	/**
	 * Free times grouped per local day, in order, with the time as the visitor reads it.
	 *
	 * @param {Array}  slots      Slots from the API: { start (ISO UTC), staff }.
	 * @param {string} timeZone   Time zone of the business.
	 * @param {string} locale     Language of the page.
	 * @param {string} timeFormat Time format of WordPress (Settings → General), e.g. "g:i a".
	 * @return {Array} [ { day, times: [ { start, label } ] } ].
	 */
	function byDay( slots, timeZone, locale, timeFormat ) {
		const time =
			timeFormat && root.kwaziDate
				? {
						format: ( date ) =>
							root.kwaziDate.format( timeFormat, date, {
								timeZone,
								locale,
							} ),
					}
				: new Intl.DateTimeFormat( locale, {
						timeZone,
						hour: '2-digit',
						minute: '2-digit',
					} );
		const days = [];
		slots.forEach( ( slot ) => {
			const date = new Date( slot.start );
			const day = dayOf( date, timeZone );
			if ( ! days.length || days[ days.length - 1 ].day !== day ) {
				days.push( { day, times: [] } );
			}
			days[ days.length - 1 ].times.push( {
				start: slot.start,
				label: time.format( date ),
			} );
		} );
		return days;
	}

	/**
	 * A moment as iCalendar/Google wants it: 20261026T090000Z.
	 *
	 * @param {string} iso ISO 8601 UTC.
	 * @return {string} Basic format.
	 */
	function basic( iso ) {
		return new Date( iso )
			.toISOString()
			.replace( /[-:]/g, '' )
			.replace( /\.\d{3}/, '' );
	}

	/**
	 * A calendar file to import (no METHOD: not an invitation). Text is escaped and lines are
	 * folded at 75 octets without breaking a character (RFC 5545).
	 *
	 * @param {Object} event       Event.
	 * @param {string} event.uid   Unique id.
	 * @param {string} event.title Title.
	 * @param {string} event.start ISO 8601 UTC.
	 * @param {string} event.end   ISO 8601 UTC.
	 * @param {Date}   event.stamp Now.
	 * @return {string} iCalendar text.
	 */
	function calendarFile( event ) {
		const text = ( value ) =>
			String( value )
				.replace( /\\/g, '\\\\' )
				.replace( /;/g, '\\;' )
				.replace( /,/g, '\\,' )
				.replace( /\r?\n/g, '\\n' );
		const encoder = new TextEncoder();
		const fold = ( line ) => {
			const parts = [];
			let current = '';
			let size = 0;
			for ( const char of line ) {
				const bytes = encoder.encode( char ).length;
				// The first line holds 75 octets; the next ones start with a space.
				if ( size + bytes > ( parts.length ? 74 : 75 ) ) {
					parts.push( current );
					current = '';
					size = 0;
				}
				current += char;
				size += bytes;
			}
			parts.push( current );
			return parts.join( '\r\n ' );
		};
		return (
			[
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Kwazi//Booking//EN',
				'BEGIN:VEVENT',
				'UID:' + text( event.uid ),
				'DTSTAMP:' + basic( event.stamp.toISOString() ),
				'DTSTART:' + basic( event.start ),
				'DTEND:' + basic( event.end ),
				'SUMMARY:' + text( event.title ),
				'END:VEVENT',
				'END:VCALENDAR',
			]
				.map( fold )
				.join( '\r\n' ) + '\r\n'
		);
	}

	/**
	 * A Google Calendar link with the title and time (nothing about the person).
	 *
	 * @param {Object} event Event: title, start, end.
	 * @return {string} Address.
	 */
	function googleLink( event ) {
		return (
			'https://calendar.google.com/calendar/render?' +
			new URLSearchParams( {
				action: 'TEMPLATE',
				text: event.title,
				dates: basic( event.start ) + '/' + basic( event.end ),
			} ).toString()
		);
	}

	/**
	 * The days of a month for a calendar that starts on Monday: null for the empty cells before
	 * the first day.
	 *
	 * @param {string} month Month (Y-m).
	 * @return {Array} Days (Y-m-d) or null.
	 */
	function monthDays( month ) {
		const first = new Date( month + '-01T00:00:00Z' );
		const days = Array( ( first.getUTCDay() + 6 ) % 7 ).fill( null );
		for ( let day = month + '-01'; day.startsWith( month ); ) {
			days.push( day );
			day = addDays( day, 1 );
		}
		return days;
	}

	/**
	 * A month plus a number of months.
	 *
	 * @param {string} month Month (Y-m).
	 * @param {number} count Months to add (may be negative).
	 * @return {string} Month.
	 */
	function addMonths( month, count ) {
		const date = new Date( month + '-01T00:00:00Z' );
		date.setUTCMonth( date.getUTCMonth() + count );
		return date.toISOString().slice( 0, 7 );
	}

	/**
	 * The days of a month to ask free times for: not before today; null for a past month.
	 *
	 * @param {string} month Month (Y-m).
	 * @param {string} today Today (Y-m-d) in the time zone of the business.
	 * @return {Object|null} { from, to }.
	 */
	function monthRange( month, today ) {
		const last = addDays( addMonths( month, 1 ) + '-01', -1 );
		if ( last < today ) {
			return null;
		}
		return {
			from: month + '-01' < today ? today : month + '-01',
			to: last,
		};
	}

	/**
	 * What a screen reader hears after a day in the calendar: 'past' for a day before today,
	 * 'unavailable' for a day without free times, null when it can be booked.
	 *
	 * @param {string}  day      Day (Y-m-d).
	 * @param {string}  today    Today (Y-m-d) in the time zone of the business.
	 * @param {boolean} hasTimes Whether the day has free times.
	 * @return {string|null} Key of the text, or null.
	 */
	function dayNote( day, today, hasTimes ) {
		if ( day < today ) {
			return 'past';
		}
		return hasTimes ? null : 'unavailable';
	}

	/**
	 * The steps a visitor goes through: choosing a service or a staff member is skipped when
	 * there is nothing to choose.
	 *
	 * @param {Object}      settings Widget settings: services, staff (a fixed staff member).
	 * @param {Object|null} service  The chosen service, if any.
	 * @return {string[]} Steps.
	 */
	function steps( settings, service ) {
		const list = settings.services.length > 1 ? [ 'service' ] : [];
		const choice = ( item ) => item.staff.length > 1;
		if (
			! settings.staff &&
			( service ? choice( service ) : settings.services.some( choice ) )
		) {
			list.push( 'staff' );
		}
		return list.concat( [ 'time', 'details', 'done' ] );
	}

	/**
	 * A price in the currency of the business, in the language of the page; '' without a price.
	 *
	 * @param {string|null} price    Decimal price, e.g. "180.00".
	 * @param {string}      currency ISO 4217 code.
	 * @param {string}      locale   Language of the page.
	 * @return {string} Price to show.
	 */
	function formatPrice( price, currency, locale ) {
		if ( null === price || undefined === price || '' === price ) {
			return '';
		}
		try {
			return new Intl.NumberFormat( locale, {
				style: 'currency',
				currency,
			} ).format( Number( price ) );
		} catch {
			// A currency the browser does not know: the plain number and code.
			return `${ price } ${ currency }`;
		}
	}

	/**
	 * Fetch options. Visitors and the manage link never send cookies; a logged-in client moving an
	 * own appointment sends the session cookie with WordPress' REST nonce (without it the cookie counts
	 * for nothing, so no request from another site can act for the client).
	 *
	 * @param {Object} body  JSON body for a POST, or undefined for a GET.
	 * @param {string} nonce REST nonce of a logged-in client, or empty.
	 * @return {Object} Options for fetch().
	 */
	function fetchOptions( body, nonce ) {
		const headers = body ? { 'Content-Type': 'application/json' } : {};
		if ( nonce ) {
			headers[ 'X-WP-Nonce' ] = nonce;
		}
		return {
			method: body ? 'POST' : 'GET',
			credentials: nonce ? 'same-origin' : 'omit',
			headers,
			body: body ? JSON.stringify( body ) : undefined,
		};
	}

	root.kwaziBookingTimes = {
		fetchOptions,
		formatPrice,
		addDays,
		dayOf,
		byDay,
		calendarFile,
		googleLink,
		monthDays,
		addMonths,
		monthRange,
		dayNote,
		steps,
	};
	if ( ! root.document ) {
		return;
	}

	const config = root.kwaziBooking || { messages: {} };
	const t = ( key ) => config.messages[ key ] || key;
	const locale = document.documentElement.lang || undefined;

	/**
	 * A new element with a class and text.
	 *
	 * @param {string} tag       Tag name.
	 * @param {string} className Class.
	 * @param {string} text      Text.
	 * @return {HTMLElement} Element.
	 */
	function make( tag, className, text ) {
		const element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( undefined !== text ) {
			element.textContent = text;
		}
		return element;
	}

	/**
	 * A button.
	 *
	 * @param {string}   text      Text.
	 * @param {string}   className Class.
	 * @param {Function} onClick   Click handler.
	 * @return {HTMLButtonElement} Button.
	 */
	function button( text, className, onClick ) {
		const element = make( 'button', className, text );
		element.type = 'button';
		element.addEventListener( 'click', onClick );
		return element;
	}

	/**
	 * An address with a query added.
	 *
	 * @param {string}          url   Address, maybe with a query already (plain permalinks).
	 * @param {URLSearchParams} query Query.
	 * @return {string} Address.
	 */
	function withQuery( url, query ) {
		return url + ( url.includes( '?' ) ? '&' : '?' ) + query.toString();
	}

	/**
	 * Calls the API; resolves with { ok, status, data }.
	 *
	 * @param {string} url   Address.
	 * @param {Object} body  JSON body for a POST, or undefined for a GET.
	 * @param {string} nonce REST nonce of a logged-in client, or empty.
	 * @return {Promise} Result.
	 */
	function call( url, body, nonce ) {
		return root
			.fetch( url, fetchOptions( body, nonce ) )
			.then( ( response ) =>
				response
					.json()
					.catch( () => ( {} ) )
					.then( ( data ) => ( {
						ok: response.ok,
						status: response.status,
						data,
					} ) )
			);
	}

	/**
	 * One widget.
	 *
	 * @param {HTMLElement} widget Element with data-kwazi-booking.
	 */
	function start( widget ) {
		const settings = JSON.parse( widget.dataset.kwaziBooking );
		const move = 'move' === settings.mode;
		const forms = widget.querySelector( '.kwazi-booking__forms' );
		const app = make( 'div', 'kwazi-booking__app' );
		const today = dayOf( new Date(), settings.timezone );
		const state = {
			service: null,
			staff: settings.staff,
			month: today.slice( 0, 7 ),
			day: null,
			start: null,
			notice: '',
			alternatives: [],
		};
		// A day and a moment as the site writes them (Settings → General of WordPress), like its mails.
		const dateFormat = 'l ' + ( config.date_format || 'F j, Y' );
		const wpDate = ( php, date, timeZone ) =>
			root.kwaziDate.format( php, date, { timeZone, locale } );
		const full = {
			format: ( date ) =>
				wpDate(
					dateFormat + ', ' + ( config.time_format || 'H:i' ),
					date,
					settings.timezone
				),
		};
		// Days (Y-m-d) are formatted at noon UTC, so no time zone moves them to another day.
		const dayName = {
			format: ( date ) => wpDate( dateFormat, date, 'UTC' ),
		};
		const monthName = new Intl.DateTimeFormat( locale, {
			timeZone: 'UTC',
			month: 'long',
			year: 'numeric',
		} );
		const weekday = new Intl.DateTimeFormat( locale, {
			timeZone: 'UTC',
			weekday: 'short',
		} );
		const noon = ( day ) => new Date( day + 'T12:00:00Z' );
		let moved = false;

		widget
			.querySelectorAll( '.kwazi-booking__fallback' )
			.forEach( ( el ) => {
				el.hidden = true;
			} );
		widget.appendChild( app );

		/**
		 * Empties the step; the details form goes back to its hidden place first.
		 */
		function reset() {
			app.querySelectorAll( 'form.kwazi-form--booking' ).forEach(
				( form ) => {
					form.querySelectorAll( '[data-target="location"]' ).forEach(
						( el ) => el.remove()
					);
					forms.appendChild( form );
				}
			);
			app.textContent = '';
		}

		/**
		 * The bar with the steps, the current one marked; not when moving an appointment.
		 *
		 * @param {string} current Current step.
		 */
		function stepBar( current ) {
			if ( move ) {
				return;
			}
			const keys = steps( settings, state.service );
			const at = keys.indexOf( current );
			const bar = make( 'ol', 'kwazi-booking__steps' );
			bar.setAttribute( 'aria-label', t( 'steps' ) );
			keys.forEach( ( key, i ) => {
				let className = '';
				if ( i < at ) {
					className = 'is-done';
				} else if ( i === at ) {
					className = 'is-current';
				}
				const item = make( 'li', className );
				if ( i === at ) {
					item.setAttribute( 'aria-current', 'step' );
				}
				const dot = make(
					'span',
					'kwazi-booking__dot',
					i < at ? '✓' : String( i + 1 )
				);
				dot.setAttribute( 'aria-hidden', 'true' );
				item.append( dot, make( 'span', '', t( 'step_' + key ) ) );
				bar.appendChild( item );
			} );
			app.appendChild( bar );
		}

		/**
		 * Starts a step with the step bar and its heading; the heading gets focus after the
		 * first step.
		 *
		 * @param {string} title Heading.
		 * @param {string} key   Step in the step bar.
		 * @return {HTMLElement} The step.
		 */
		function step( title, key ) {
			reset();
			stepBar( key );
			const heading = make( 'h3', 'kwazi-booking__title', title );
			heading.tabIndex = -1;
			app.appendChild( heading );
			if ( moved ) {
				heading.focus();
			}
			moved = true;
			if ( state.notice ) {
				const notice = make(
					'p',
					'kwazi-booking__notice',
					state.notice
				);
				notice.setAttribute( 'role', 'alert' );
				app.appendChild( notice );
				state.notice = '';
			}
			if ( state.alternatives.length ) {
				app.appendChild(
					make( 'p', 'kwazi-booking__closest', t( 'closest' ) )
				);
				const list = make( 'ul', 'kwazi-booking__alternatives' );
				state.alternatives.forEach( ( at ) => {
					const item = make( 'li' );
					item.appendChild(
						button(
							full.format( new Date( at ) ),
							'kwazi-booking__time',
							() => pick( at )
						)
					);
					list.appendChild( item );
				} );
				app.appendChild( list );
				state.alternatives = [];
			}
			return app;
		}

		/**
		 * The icon of the site style (a template the server drew) on a main button.
		 *
		 * @param {HTMLElement} element Button.
		 * @return {HTMLElement} The button.
		 */
		function withIcon( element ) {
			const template = widget.querySelector(
				'template.kwazi-booking__icon'
			);
			if ( template ) {
				const icon =
					template.content.firstElementChild.cloneNode( true );
				if ( 'left' === template.dataset.position ) {
					element.prepend( icon );
				} else {
					element.append( icon );
				}
			}
			return element;
		}

		/**
		 * A back button to an earlier step.
		 *
		 * @param {Function} to Step to go back to.
		 * @return {HTMLButtonElement} Button.
		 */
		function back( to ) {
			return button( t( 'back' ), 'kwazi-booking__back', to );
		}

		/**
		 * A card to choose: a title (with the price on the right), a description and details.
		 *
		 * @param {Object}   card             Card.
		 * @param {string}   card.title       Title.
		 * @param {string}   card.price       Price, or ''.
		 * @param {string}   card.description Description, or ''.
		 * @param {string}   card.meta        Details, or ''.
		 * @param {Function} onChoose         Click handler.
		 * @return {HTMLElement} List item.
		 */
		function card( { title, price, description, meta }, onChoose ) {
			const choice = button( '', 'kwazi-booking__choice', onChoose );
			const top = make( 'span', 'kwazi-booking__choice-top' );
			top.appendChild( make( 'strong', '', title ) );
			if ( price ) {
				top.appendChild(
					make( 'span', 'kwazi-booking__price', price )
				);
			}
			choice.appendChild( top );
			if ( description ) {
				choice.appendChild(
					make( 'span', 'kwazi-booking__description', description )
				);
			}
			if ( meta ) {
				choice.appendChild(
					make( 'span', 'kwazi-booking__meta', meta )
				);
			}
			const item = make( 'li' );
			item.appendChild( choice );
			return item;
		}

		/**
		 * The first step: a service, unless there is only one.
		 */
		function services() {
			if ( 1 === settings.services.length ) {
				state.service = settings.services[ 0 ];
				staff();
				return;
			}
			const list = make( 'ul', 'kwazi-booking__choices' );
			settings.services.forEach( ( service ) => {
				list.appendChild(
					card(
						{
							title: service.name,
							price: formatPrice(
								service.price,
								config.currency || 'EUR',
								locale
							),
							description: service.description,
							meta: t( 'minutes' ).replace(
								'%d',
								service.duration_min
							),
						},
						() => {
							if ( state.service !== service ) {
								state.day = null;
								state.start = null;
							}
							state.service = service;
							staff();
						}
					)
				);
			} );
			step( t( 'service' ), 'service' ).appendChild( list );
		}

		/**
		 * A staff member, unless fixed or the service has one; "No preference" first.
		 */
		function staff() {
			const members = state.service.staff;
			if ( settings.staff || 1 === members.length ) {
				state.staff = settings.staff || members[ 0 ].id;
				times();
				return;
			}
			const list = make( 'ul', 'kwazi-booking__choices' );
			[ { id: null, name: t( 'anyone' ), hint: t( 'anyone_hint' ) } ]
				.concat( members )
				.forEach( ( member ) => {
					list.appendChild(
						card(
							{ title: member.name, description: member.hint },
							() => {
								if ( state.staff !== member.id ) {
									state.start = null;
								}
								state.staff = member.id;
								times();
							}
						)
					);
				} );
			const container = step( t( 'staff' ), 'staff' );
			container.appendChild( list );
			if ( settings.services.length > 1 ) {
				container.appendChild( back( services ) );
			}
		}

		/**
		 * The staff member as the visitor chose it: a name, "No preference" or ''.
		 *
		 * @return {string} Name.
		 */
		function staffName() {
			const member = state.service.staff.find(
				( m ) => m.id === state.staff
			);
			if ( member ) {
				return member.name;
			}
			return state.service.staff.length > 1 ? t( 'anyone' ) : '';
		}

		/**
		 * Day and time: a month calendar, the free times of the chosen day and what will be
		 * booked, with "Continue".
		 */
		function times() {
			const container = step(
				move ? t( 'new_time' ) : t( 'time' ),
				'time'
			);
			const when = make( 'div', 'kwazi-booking__when' );

			const month = make( 'section', 'kwazi-booking__month' );
			month.setAttribute( 'aria-label', t( 'choose_date' ) );
			const nav = make( 'div', 'kwazi-booking__nav' );
			const go = ( count ) => () => {
				state.month = addMonths( state.month, count );
				state.day = null;
				times();
			};
			const previous = button( '‹', 'kwazi-booking__arrow', go( -1 ) );
			previous.setAttribute( 'aria-label', t( 'previous_month' ) );
			previous.disabled = state.month <= today.slice( 0, 7 );
			const next = button( '›', 'kwazi-booking__arrow', go( 1 ) );
			next.setAttribute( 'aria-label', t( 'next_month' ) );
			nav.append(
				previous,
				make(
					'strong',
					'kwazi-booking__month-name',
					monthName.format( noon( state.month + '-01' ) )
				),
				next
			);
			const names = make( 'div', 'kwazi-booking__weekdays' );
			names.setAttribute( 'aria-hidden', 'true' );
			// 1 January 2024 was a Monday.
			for ( let i = 0; i < 7; i++ ) {
				names.appendChild(
					make(
						'span',
						'',
						weekday.format( new Date( Date.UTC( 2024, 0, 1 + i ) ) )
					)
				);
			}
			const dates = make( 'div', 'kwazi-booking__dates' );
			month.append(
				nav,
				names,
				dates,
				make(
					'p',
					'kwazi-booking__timezone',
					t( 'timezone' ).replace( '%s', settings.timezone )
				)
			);

			const slots = make( 'section', 'kwazi-booking__slots' );
			slots.setAttribute( 'aria-label', t( 'choose_time' ) );
			slots.setAttribute( 'aria-live', 'polite' );
			slots.textContent = t( 'loading' );

			const aside = make( 'aside', 'kwazi-booking__aside' );
			aside.setAttribute( 'aria-label', t( 'your_booking' ) );

			when.append( month, slots, aside );
			container.appendChild( when );
			if (
				! move &&
				( settings.services.length > 1 ||
					( ! settings.staff && state.service.staff.length > 1 ) )
			) {
				container.appendChild(
					back(
						state.service.staff.length > 1 && ! settings.staff
							? staff
							: services
					)
				);
			}

			/**
			 * What will be booked, and "Continue" once a time is chosen.
			 */
			function summary() {
				aside.textContent = '';
				aside.appendChild(
					make(
						'strong',
						'kwazi-booking__aside-title',
						t( 'your_booking' )
					)
				);
				const facts = make( 'dl', 'kwazi-booking__facts' );
				[
					[ t( 'service_label' ), state.service.name ],
					[
						t( 'duration' ),
						t( 'minutes' ).replace(
							'%d',
							state.service.duration_min
						),
					],
					[ t( 'staff_label' ), staffName() ],
					[
						t( 'when' ),
						state.start
							? full.format( new Date( state.start ) )
							: '–',
					],
					[
						t( 'price' ),
						formatPrice(
							state.service.price,
							config.currency || 'EUR',
							locale
						),
						'total',
					],
				].forEach( ( [ label, value, total ] ) => {
					if ( ! value ) {
						return;
					}
					const row = make(
						'div',
						total
							? 'kwazi-booking__fact kwazi-booking__fact--total'
							: 'kwazi-booking__fact'
					);
					row.append(
						make( 'dt', '', label ),
						make( 'dd', '', value )
					);
					facts.appendChild( row );
				} );
				aside.appendChild( facts );
				const proceed = button(
					t( 'continue' ),
					'kwazi-booking__continue kwazi-form__submit',
					() => pick( state.start )
				);
				proceed.disabled = ! state.start;
				aside.appendChild( withIcon( proceed ) );
				if ( ! state.start ) {
					aside.appendChild(
						make( 'p', 'kwazi-booking__hint', t( 'pick_time' ) )
					);
				}
			}

			/**
			 * Marks the chosen button of a group.
			 *
			 * @param {HTMLElement} group Group.
			 * @param {string}      key   Data attribute to compare.
			 * @param {string}      value Chosen value.
			 */
			function mark( group, key, value ) {
				group.querySelectorAll( 'button' ).forEach( ( el ) => {
					if ( ! el.disabled ) {
						el.setAttribute(
							'aria-pressed',
							String( el.dataset[ key ] === value )
						);
					}
				} );
			}

			/**
			 * Shows the free times of a day.
			 *
			 * @param {Object} day Day: { day, times }, or undefined when nothing is free.
			 */
			function showDay( day ) {
				slots.textContent = '';
				if ( ! day ) {
					slots.textContent = t( 'none' );
					return;
				}
				state.day = day.day;
				mark( dates, 'day', day.day );
				slots.appendChild(
					make(
						'strong',
						'kwazi-booking__slots-title',
						dayName.format( noon( day.day ) )
					)
				);
				const list = make( 'ul', 'kwazi-booking__times' );
				day.times.forEach( ( slot ) => {
					const choice = button(
						slot.label,
						'kwazi-booking__time',
						() => {
							state.start = slot.start;
							mark( list, 'start', slot.start );
							summary();
						}
					);
					choice.dataset.start = slot.start;
					choice.setAttribute(
						'aria-label',
						full.format( new Date( slot.start ) )
					);
					const item = make( 'li' );
					item.appendChild( choice );
					list.appendChild( item );
				} );
				slots.appendChild( list );
				mark( list, 'start', state.start );
			}

			summary();
			const range = monthRange( state.month, today );
			const query = new URLSearchParams( {
				service: state.service.id,
				from: range.from,
				to: range.to,
			} );
			if ( state.staff ) {
				query.set( 'staff', state.staff );
			}
			// Moving: the appointment's own time counts as free; the token goes in the body, never in an
			// address. A logged-in client has no secret: the days go in the query.
			let request;
			if ( move && settings.nonce ) {
				request = call(
					withQuery(
						settings.endpoints.move_slots,
						new URLSearchParams( {
							from: range.from,
							to: range.to,
						} )
					),
					undefined,
					settings.nonce
				);
			} else if ( move ) {
				request = call( settings.endpoints.move_slots, {
					token: settings.token,
					from: range.from,
					to: range.to,
				} );
			} else {
				request = call( withQuery( settings.endpoints.slots, query ) );
			}
			request
				.then( ( { ok, data } ) => {
					const days = ok
						? byDay(
								data.slots || [],
								settings.timezone,
								locale,
								config.time_format
							)
						: [];
					const found = {};
					days.forEach( ( day ) => ( found[ day.day ] = day ) );
					monthDays( state.month ).forEach( ( day ) => {
						if ( ! day ) {
							dates.appendChild(
								make( 'span', 'kwazi-booking__blank' )
							);
							return;
						}
						const choice = button(
							String( Number( day.slice( 8 ) ) ),
							'kwazi-booking__date',
							() => showDay( found[ day ] )
						);
						choice.dataset.day = day;
						choice.disabled = ! found[ day ];
						const note = dayNote( day, today, !! found[ day ] );
						choice.setAttribute(
							'aria-label',
							dayName.format( noon( day ) ) +
								( note ? ', ' + t( note ) : '' )
						);
						dates.appendChild( choice );
					} );
					if ( ! ok ) {
						slots.textContent = t( 'failed' );
						return;
					}
					// The chosen time stays when it is still free (back from the details).
					const kept =
						state.start &&
						days.find( ( day ) =>
							day.times.some(
								( slot ) => slot.start === state.start
							)
						);
					if ( ! kept ) {
						state.start = null;
						summary();
					}
					showDay( kept || found[ state.day ] || days[ 0 ] );
				} )
				.catch( () => {
					slots.textContent = t( 'failed' );
				} );
		}

		/**
		 * A time was chosen: the details (they keep what was typed), or the move button.
		 *
		 * @param {string} at ISO 8601 UTC.
		 */
		function pick( at ) {
			state.start = at;
			if ( move ) {
				confirmMove();
			} else {
				details();
			}
		}

		/**
		 * What was chosen, in one line, with "Change" back to the times.
		 *
		 * @return {HTMLElement} Line.
		 */
		function chosen() {
			const line = make( 'p', 'kwazi-booking__chosen' );
			line.append(
				state.service.name + ' · ',
				make( 'strong', '', full.format( new Date( state.start ) ) )
			);
			if ( staffName() ) {
				line.append( ' · ' + staffName() );
			}
			line.append(
				' ',
				button( t( 'change' ), 'kwazi-booking__change', times )
			);
			return line;
		}

		/**
		 * The details form of the service, with an address field for an appointment at the client.
		 */
		function details() {
			const container = step( t( 'details' ), 'details' );
			container.appendChild( chosen() );
			const form = forms.querySelector(
				'form[data-form-id="' + state.service.form_id + '"]'
			);
			const ui = root.kwaziForm && root.kwaziForm.ui;
			if ( ! form || ! ui ) {
				container.appendChild(
					make( 'p', 'kwazi-booking__notice', t( 'failed' ) )
				);
				return;
			}
			if ( 'client' === state.service.location_type ) {
				const wrap = make( 'div', 'kwazi-form__field' );
				wrap.dataset.target = 'location';
				wrap.dataset.label = t( 'address' );
				const label = make( 'label', '', t( 'address' ) );
				const input = make( 'input' );
				input.type = 'text';
				input.name = 'kwazi_location';
				input.id = form.id + '-location';
				input.required = true;
				input.setAttribute( 'aria-required', 'true' );
				input.autocomplete = 'street-address';
				label.htmlFor = input.id;
				const required = make( 'span', 'kwazi-form__required', '*' );
				required.setAttribute( 'aria-hidden', 'true' );
				label.append( ' ', required );
				wrap.appendChild( label );
				wrap.appendChild( input );
				form.querySelector( '.kwazi-form__grid' ).prepend( wrap );
			}
			form.noValidate = true;
			form.onsubmit = ( event ) => {
				event.preventDefault();
				book( form, ui );
			};
			ui.clear( form );
			ui.refreshToken( form );
			container.appendChild( form );
		}

		/**
		 * Sends the booking.
		 *
		 * @param {HTMLFormElement} form Details form.
		 * @param {Object}          ui   Helpers of form.js.
		 */
		function book( form, ui ) {
			const submit = form.querySelector( '.kwazi-form__submit' );
			const label = submit.textContent;
			ui.clear( form );
			submit.disabled = true;
			form.setAttribute( 'aria-busy', 'true' );
			const location = form.querySelector( '[name="kwazi_location"]' );
			const body = Object.assign( ui.body( form ), {
				service: state.service.id,
				staff: state.staff,
				starts_at: state.start,
				location: location ? location.value : '',
			} );
			call( settings.endpoints.book, body )
				.then( ( { ok, data } ) => {
					if ( ok ) {
						done(
							'pending' === data.status
								? t( 'pending' )
								: t( 'confirmed' ),
							'confirmed' === data.status ? data : null,
							true
						);
						return;
					}
					const errors = Object.assign( {}, data.details || {} );
					if (
						'kwazi_slot_taken' === data.code ||
						errors.starts_at
					) {
						state.notice = t( 'taken' );
						state.alternatives = alternatives( errors );
						times();
						return;
					}
					let general = '';
					if ( errors.token ) {
						general = 'expired';
						delete errors.token;
					} else if ( errors.booking ) {
						general = 'not_online';
						delete errors.booking;
					} else if ( 'kwazi_rate_limited' === data.code ) {
						general = 'rate_limited';
					} else if ( 'kwazi_invalid' !== data.code ) {
						general = 'failed';
					}
					ui.show( form, errors, general );
				} )
				.catch( () => ui.show( form, {}, 'failed' ) )
				.finally( () => {
					submit.disabled = false;
					submit.textContent = label;
					form.removeAttribute( 'aria-busy' );
				} );
		}

		/**
		 * Move mode: confirm the new time.
		 */
		function confirmMove() {
			const container = step( t( 'confirm_move' ) );
			container.appendChild( chosen() );
			const actions = make( 'p', 'kwazi-booking__actions' );
			const go = button(
				t( 'move' ),
				'kwazi-booking__submit kwazi-form__submit',
				() => {
					go.disabled = true;
					call(
						settings.endpoints.move,
						settings.nonce
							? { starts_at: state.start }
							: { token: settings.token, starts_at: state.start },
						settings.nonce
					)
						.then( ( { ok, status, data } ) => {
							if ( ok ) {
								// Reload, so the summary above shows the new time; the page says it was moved.
								const url = new URL( root.location.href );
								url.searchParams.set( 'kwazi_done', 'moved' );
								root.location.replace( url.toString() );
								return;
							}
							// A logged-in client whose appointment is gone or no longer theirs.
							if (
								settings.nonce &&
								[ 403, 404 ].includes( status )
							) {
								done( t( 'gone' ) );
								return;
							}
							const errors = data.details || {};
							if (
								'too_late' === errors.starts_at ||
								errors.status
							) {
								done( t( 'too_late' ) );
								return;
							}
							state.notice =
								'kwazi_slot_taken' === data.code
									? t( 'taken' )
									: t( 'failed' );
							state.alternatives = alternatives( errors );
							times();
						} )
						.catch( () => {
							state.notice = t( 'failed' );
							times();
						} );
				}
			);
			actions.appendChild( withIcon( go ) );
			container.appendChild( actions );
		}

		/**
		 * The nearest free times the server suggests (at most 3, valid ISO only).
		 *
		 * @param {Object} info Error details.
		 * @return {string[]} Starts.
		 */
		function alternatives( info ) {
			return (
				Array.isArray( info.alternatives ) ? info.alternatives : []
			)
				.filter(
					( at ) =>
						'string' === typeof at && ! isNaN( Date.parse( at ) )
				)
				.slice( 0, 3 );
		}

		/**
		 * The end: a message that screen readers announce, what was booked, and for a confirmed
		 * booking the buttons to put it in a calendar.
		 *
		 * @param {string}      message Message.
		 * @param {Object|null} booked  The booking (service, starts_at, ends_at), or null.
		 * @param {boolean}     sent    Whether a booking was made (shows what and when).
		 */
		function done( message, booked, sent ) {
			reset();
			stepBar( 'done' );
			const box = make( 'div', 'kwazi-booking__done' );
			box.setAttribute( 'role', 'status' );
			box.tabIndex = -1;
			box.appendChild(
				make( 'p', 'kwazi-booking__done-title', message )
			);
			if ( sent ) {
				box.appendChild(
					make(
						'p',
						'kwazi-booking__done-when',
						[
							state.service.name,
							full.format( new Date( state.start ) ),
							staffName(),
						]
							.filter( Boolean )
							.join( ' · ' )
					)
				);
			}
			app.appendChild( box );
			if ( booked && root.Blob && root.URL && root.URL.createObjectURL ) {
				const event = {
					uid:
						booked.starts_at +
						'-' +
						state.service.id +
						'@' +
						root.location.hostname,
					title: [ booked.service, settings.business ]
						.filter( Boolean )
						.join( ' – ' ),
					start: booked.starts_at,
					end: booked.ends_at,
					stamp: new Date(),
				};
				const links = make( 'p', 'kwazi-booking__calendar' );
				const file = make( 'a', '', t( 'ics' ) );
				file.href = root.URL.createObjectURL(
					new root.Blob( [ calendarFile( event ) ], {
						type: 'text/calendar',
					} )
				);
				file.download = 'appointment.ics';
				const google = make( 'a', '', t( 'google' ) );
				google.href = googleLink( event );
				google.target = '_blank';
				google.rel = 'noopener noreferrer';
				links.append( file, google );
				box.appendChild( links );
			}
			box.focus();
		}

		if ( move ) {
			state.service = settings.services[ 0 ];
			const open = button(
				t( 'new_time' ),
				'kwazi-booking__open kwazi-form__submit',
				() => times()
			);
			app.appendChild( withIcon( open ) );
			moved = true;
		} else {
			services();
		}
	}

	if ( ! root.fetch || ! root.Intl ) {
		return;
	}
	document.querySelectorAll( '[data-kwazi-booking]' ).forEach( start );
	document
		.querySelectorAll( 'form.kwazi-booking__cancel' )
		.forEach( ( form ) => {
			form.addEventListener( 'submit', ( event ) => {
				if ( ! root.confirm( t( 'cancel_ask' ) ) ) {
					event.preventDefault();
				}
			} );
		} );
} )( typeof window !== 'undefined' ? window : globalThis );
