/* Obrazac za rezervaciju termina u koracima (bez ovisnosti). */
( function () {
	'use strict';

	var MONTHS = [ 'Siječanj', 'Veljača', 'Ožujak', 'Travanj', 'Svibanj', 'Lipanj', 'Srpanj', 'Kolovoz', 'Rujan', 'Listopad', 'Studeni', 'Prosinac' ];
	var DAYS = [ 'Pon', 'Uto', 'Sri', 'Čet', 'Pet', 'Sub', 'Ned' ];
	var STEPS = [ 'Usluga', 'Termin', 'Podaci', 'Potvrda' ];

	function h( tag, attrs, children ) {
		var node = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( k ) {
			if ( k === 'class' ) node.className = attrs[ k ];
			else if ( k === 'text' ) node.textContent = attrs[ k ];
			else if ( k.indexOf( 'on' ) === 0 ) node.addEventListener( k.slice( 2 ), attrs[ k ] );
			else if ( attrs[ k ] !== null && attrs[ k ] !== undefined && attrs[ k ] !== false ) node.setAttribute( k, attrs[ k ] );
		} );
		( children || [] ).forEach( function ( c ) {
			if ( c ) node.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return node;
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function fmtDate( iso ) {
		var p = iso.split( '-' );
		return parseInt( p[ 2 ], 10 ) + '. ' + parseInt( p[ 1 ], 10 ) + '. ' + p[ 0 ] + '.';
	}

	function money( n ) {
		var parts = ( Math.round( n * 100 ) / 100 ).toFixed( 2 ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, '.' );
		return parts.join( ',' ) + ' ' + ( RZT.currency || '€' );
	}

	function api( path, opts ) {
		opts = opts || {};
		return fetch( RZT.api + path, {
			method: opts.method || 'GET',
			headers: opts.body ? { 'Content-Type': 'application/json' } : {},
			body: opts.body ? JSON.stringify( opts.body ) : undefined,
			credentials: 'same-origin',
		} ).then( function ( r ) {
			return r.json().then( function ( data ) {
				if ( ! r.ok ) throw new Error( ( data && data.message ) || 'Došlo je do pogreške.' );
				return data;
			} );
		} );
	}

	function Booking( root ) {
		this.root = root;
		this.services = [];
		this.step = 0;
		var now = new Date();
		this.state = {
			service: parseInt( root.dataset.service, 10 ) || 0,
			staff: parseInt( root.dataset.staff, 10 ) || 0,
			date: '',
			time: '',
			month: now.getFullYear() + '-' + pad( now.getMonth() + 1 ),
			name: '',
			email: '',
			phone: '',
			notes: '',
			adults: 1,
			children: 0,
			privacy: false,
		};
		this.fixedService = !! this.state.service;
		this.load();
	}

	Booking.prototype.load = function () {
		var self = this;
		api( '/services' )
			.then( function ( res ) {
				if ( res.paused ) {
					self.root.innerHTML = '';
					self.root.appendChild( h( 'div', { class: 'rzt-paused' }, [ h( 'p', { text: res.message } ) ] ) );
					return;
				}
				var list = res.services || [];
				self.services = list;
				self.notice = res.notice || '';
				if ( ! list.length ) {
					self.root.textContent = 'Trenutno nema usluga dostupnih za rezervaciju.';
					return;
				}
				if ( self.fixedService && ! self.service() ) self.fixedService = false;
				self.step = self.fixedService ? 1 : 0;
				self.render();
			} )
			.catch( function ( e ) {
				self.root.textContent = e.message;
			} );
	};

	Booking.prototype.service = function () {
		var id = this.state.service;
		return this.services.filter( function ( s ) {
			return s.id === id;
		} )[ 0 ];
	};

	Booking.prototype.groupMode = function () {
		var s = this.service();
		return !! s && ( s.capacity > 1 || s.price_child !== null );
	};

	Booking.prototype.persons = function () {
		var s = this.service();
		if ( ! s || ! this.groupMode() ) return 1;
		return ( this.state.adults || 0 ) + ( s.price_child !== null ? this.state.children || 0 : 0 );
	};

	Booking.prototype.total = function () {
		var s = this.service();
		if ( ! s ) return 0;
		if ( ! this.groupMode() ) return s.price_raw;
		var child = s.price_child !== null ? s.price_child : s.price_raw;
		return ( this.state.adults || 0 ) * s.price_raw + ( s.price_child !== null ? ( this.state.children || 0 ) * child : 0 );
	};

	Booking.prototype.personsLabel = function () {
		var s = this.service();
		var a = this.state.adults || 0;
		var c = s && s.price_child !== null ? this.state.children || 0 : 0;
		return c ? ( a + c ) + ' (odrasli: ' + a + ', djeca: ' + c + ')' : String( a );
	};

	Booking.prototype.staffName = function () {
		var s = this.service();
		var id = this.state.staff;
		if ( ! s || ! id ) return 'Bilo tko';
		var m = s.staff.filter( function ( x ) {
			return x.id === id;
		} )[ 0 ];
		return m ? m.name : 'Bilo tko';
	};

	Booking.prototype.go = function ( step ) {
		this.step = step;
		this.render();
		var top = this.root.getBoundingClientRect().top;
		if ( top < 0 ) this.root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	};

	Booking.prototype.render = function () {
		var self = this;
		this.root.innerHTML = '';
		var progress = h(
			'ol',
			{ class: 'rzt-steps' },
			STEPS.map( function ( label, i ) {
				return h( 'li', { class: i === self.step ? 'is-active' : i < self.step ? 'is-done' : '' }, [
					h( 'span', { class: 'rzt-steps__n', text: String( i + 1 ) } ),
					h( 'span', { class: 'rzt-steps__l', text: label } ),
				] );
			} )
		);
		this.root.appendChild( progress );
		this.body = h( 'div', { class: 'rzt-body' } );
		this.root.appendChild( this.body );
		this.error = h( 'div', { class: 'rzt-error', role: 'alert' } );
		this.root.appendChild( this.error );
		[ this.renderService, this.renderTime, this.renderDetails, this.renderConfirm ][ this.step ].call( this );
	};

	Booking.prototype.showError = function ( msg ) {
		this.error.textContent = msg || '';
	};

	Booking.prototype.nav = function ( backStep, nextLabel, onNext, nextDisabled ) {
		var self = this;
		var back = backStep !== null && ! ( this.fixedService && backStep === 0 )
			? h( 'button', { type: 'button', class: 'rzt-btn rzt-btn--ghost', text: '← Natrag', onclick: function () { self.go( backStep ); } } )
			: h( 'span' );
		var next = h( 'button', { type: 'button', class: 'rzt-btn', text: nextLabel, disabled: nextDisabled ? 'disabled' : null, onclick: onNext } );
		return h( 'div', { class: 'rzt-nav' }, [ back, next ] );
	};

	/* Korak 1: usluga i zaposlenik */
	Booking.prototype.renderService = function () {
		var self = this;
		var list = h(
			'div',
			{ class: 'rzt-services' },
			this.services.map( function ( s ) {
				var sel = s.id === self.state.service;
				return h(
					'button',
					{
						type: 'button',
						class: 'rzt-service' + ( sel ? ' is-selected' : '' ),
						'aria-pressed': sel ? 'true' : 'false',
						onclick: function () {
							if ( self.state.service !== s.id ) {
								self.state.service = s.id;
								self.state.staff = 0;
								self.state.date = '';
								self.state.time = '';
							}
							self.render();
						},
					},
					[
						h( 'span', { class: 'rzt-service__name', text: s.name } ),
						h( 'span', { class: 'rzt-service__meta', text: s.duration + ' min · ' + ( s.price_child !== null ? 'odrasli ' + s.price + ', djeca ' + money( s.price_child ) : s.price + ( s.capacity > 1 ? ' po osobi' : '' ) ) } ),
						s.description ? h( 'span', { class: 'rzt-service__desc', text: s.description } ) : null,
					]
				);
			} )
		);
		this.body.appendChild( h( 'h3', { class: 'rzt-title', text: 'Odaberite uslugu' } ) );
		this.body.appendChild( list );

		var service = this.service();
		if ( service && service.staff.length > 1 ) {
			var select = h(
				'select',
				{
					id: 'rzt-staff',
					onchange: function ( e ) {
						self.state.staff = parseInt( e.target.value, 10 ) || 0;
						self.state.date = '';
						self.state.time = '';
					},
				},
				[ h( 'option', { value: '0', text: 'Bilo tko' } ) ].concat(
					service.staff.map( function ( m ) {
						return h( 'option', { value: String( m.id ), text: m.name, selected: m.id === self.state.staff ? 'selected' : null } );
					} )
				)
			);
			this.body.appendChild( h( 'div', { class: 'rzt-field' }, [ h( 'label', { for: 'rzt-staff', text: 'Zaposlenik' } ), select ] ) );
		}

		if ( service && this.groupMode() ) {
			var totalEl = h( 'p', { class: 'rzt-total' } );
			var updateTotal = function () {
				totalEl.textContent = 'Ukupno: ' + money( self.total() );
			};
			var num = function ( key, label ) {
				var id = 'rzt-' + key + '-' + Math.random().toString( 36 ).slice( 2, 7 );
				var input = h( 'input', {
					id: id,
					type: 'number',
					min: '0',
					max: String( service.capacity > 1 ? service.capacity : 50 ),
					inputmode: 'numeric',
					oninput: function ( e ) {
						self.state[ key ] = Math.max( 0, parseInt( e.target.value, 10 ) || 0 );
						self.state.date = '';
						self.state.time = '';
						updateTotal();
					},
				} );
				input.value = String( self.state[ key ] );
				return h( 'div', { class: 'rzt-field' }, [ h( 'label', { for: id, text: label } ), input ] );
			};
			var priceAdult = service.price_child !== null ? 'Odrasli (' + service.price + ')' : 'Broj osoba (' + service.price + ' po osobi)';
			var row = [ num( 'adults', priceAdult ) ];
			if ( service.price_child !== null ) row.push( num( 'children', 'Djeca (' + money( service.price_child ) + ')' ) );
			this.body.appendChild( h( 'div', { class: 'rzt-persons' }, row ) );
			if ( service.capacity > 1 ) {
				this.body.appendChild( h( 'p', { class: 'rzt-muted', text: 'U jedan termin može najviše ' + service.capacity + ' osoba.' } ) );
			}
			this.body.appendChild( totalEl );
			updateTotal();
		}

		this.body.appendChild(
			this.nav( null, 'Dalje →', function () {
				var sv = self.service();
				if ( ! sv ) return self.showError( 'Odaberite uslugu.' );
				if ( self.groupMode() ) {
					var n = self.persons();
					if ( n < 1 ) return self.showError( 'Upišite broj osoba.' );
					if ( sv.capacity > 1 && n > sv.capacity ) return self.showError( 'U jedan termin može najviše ' + sv.capacity + ' osoba.' );
				}
				self.showError( '' );
				self.go( 1 );
			}, ! service )
		);
	};

	/* Korak 2: kalendar i slobodni termini */
	Booking.prototype.renderTime = function () {
		var self = this;
		var s = this.service();
		this.body.appendChild( h( 'h3', { class: 'rzt-title', text: 'Odaberite datum i vrijeme' } ) );
		this.body.appendChild( h( 'p', { class: 'rzt-muted', text: s.name + ' · ' + s.duration + ' min' + ( s.staff.length > 1 ? ' · ' + this.staffName() : '' ) + ( this.groupMode() ? ' · osoba: ' + this.persons() : '' ) } ) );

		if ( this.notice ) this.body.appendChild( h( 'p', { class: 'rzt-notice', text: this.notice } ) );
		var autoSkip = ! this.state.date;
		var skipped = 0;

		var wrap = h( 'div', { class: 'rzt-datetime' } );
		var cal = h( 'div', { class: 'rzt-cal' } );
		var slots = h( 'div', { class: 'rzt-slots' } );
		wrap.appendChild( cal );
		wrap.appendChild( slots );
		this.body.appendChild( wrap );

		var nextBtnHolder = h( 'div' );
		this.body.appendChild( nextBtnHolder );
		function drawNav() {
			nextBtnHolder.innerHTML = '';
			nextBtnHolder.appendChild( self.nav( 0, 'Dalje →', function () {
				if ( ! self.state.time ) return self.showError( 'Odaberite vrijeme.' );
				self.go( 2 );
			}, ! self.state.time ) );
		}
		drawNav();

		function drawSlots() {
			slots.innerHTML = '';
			if ( ! self.state.date ) {
				slots.appendChild( h( 'p', { class: 'rzt-muted', text: 'Odaberite dan u kalendaru.' } ) );
				return;
			}
			slots.appendChild( h( 'div', { class: 'rzt-slots__title', text: fmtDate( self.state.date ) } ) );
			var grid = h( 'div', { class: 'rzt-slots__grid' }, [ h( 'span', { class: 'rzt-muted', text: 'Učitavanje…' } ) ] );
			slots.appendChild( grid );
			var url = '/slots?service=' + s.id + '&staff=' + self.state.staff + '&persons=' + self.persons() + '&date=' + self.state.date;
			api( url ).then( function ( times ) {
				grid.innerHTML = '';
				if ( ! times.length ) {
					grid.appendChild( h( 'span', { class: 'rzt-muted', text: 'Nema slobodnih termina za ovaj dan.' } ) );
					return;
				}
				times.forEach( function ( slot ) {
					var t = slot.time;
					var kids = [ h( 'span', { class: 'rzt-slot__time', text: t } ) ];
					if ( s.capacity > 1 ) kids.push( h( 'span', { class: 'rzt-slot__free', text: 'slobodno: ' + slot.free } ) );
					grid.appendChild( h( 'button', {
						type: 'button',
						class: 'rzt-slot' + ( t === self.state.time ? ' is-selected' : '' ),
						'data-time': t,
						onclick: function () {
							self.state.time = t;
							self.showError( '' );
							Array.prototype.forEach.call( grid.children, function ( b ) {
								b.classList.toggle( 'is-selected', b.getAttribute( 'data-time' ) === t );
							} );
							drawNav();
						},
					}, kids ) );
				} );
			} ).catch( function ( e ) {
				grid.textContent = e.message;
			} );
		}

		function drawCal() {
			cal.innerHTML = '';
			var parts = self.state.month.split( '-' );
			var y = parseInt( parts[ 0 ], 10 );
			var m = parseInt( parts[ 1 ], 10 ) - 1;
			var today = new Date();
			var thisMonth = today.getFullYear() * 12 + today.getMonth();
			var maxDate = new Date( today.getTime() + RZT.maxDays * 86400000 );
			var maxMonth = maxDate.getFullYear() * 12 + maxDate.getMonth();
			var cur = y * 12 + m;

			function shift( d, auto ) {
				if ( ! auto ) autoSkip = false;
				var t = new Date( y, m + d, 1 );
				self.state.month = t.getFullYear() + '-' + pad( t.getMonth() + 1 );
				drawCal();
			}

			cal.appendChild( h( 'div', { class: 'rzt-cal__head' }, [
				h( 'button', { type: 'button', class: 'rzt-cal__arrow', 'aria-label': 'Prethodni mjesec', disabled: cur <= thisMonth ? 'disabled' : null, onclick: function () { shift( -1 ); }, text: '‹' } ),
				h( 'span', { class: 'rzt-cal__month', text: MONTHS[ m ] + ' ' + y } ),
				h( 'button', { type: 'button', class: 'rzt-cal__arrow', 'aria-label': 'Sljedeći mjesec', disabled: cur >= maxMonth ? 'disabled' : null, onclick: function () { shift( 1 ); }, text: '›' } ),
			] ) );

			var grid = h( 'div', { class: 'rzt-cal__grid is-loading' } );
			DAYS.forEach( function ( d ) {
				grid.appendChild( h( 'span', { class: 'rzt-cal__dow', text: d } ) );
			} );
			var first = new Date( y, m, 1 );
			var offset = ( first.getDay() + 6 ) % 7;
			for ( var i = 0; i < offset; i++ ) grid.appendChild( h( 'span' ) );
			var count = new Date( y, m + 1, 0 ).getDate();
			var buttons = {};
			for ( var d = 1; d <= count; d++ ) {
				var iso = y + '-' + pad( m + 1 ) + '-' + pad( d );
				var b = h( 'button', { type: 'button', class: 'rzt-cal__day', disabled: 'disabled', text: String( d ), 'data-date': iso } );
				buttons[ iso ] = b;
				grid.appendChild( b );
			}
			cal.appendChild( grid );

			api( '/days?service=' + s.id + '&staff=' + self.state.staff + '&persons=' + self.persons() + '&month=' + self.state.month ).then( function ( days ) {
				grid.classList.remove( 'is-loading' );
				// Ako u ovom mjesecu nema termina, sam pređi na sljedeći (npr. izvan sezone).
				if ( ! days.length && autoSkip && cur < maxMonth && skipped < 24 ) {
					skipped++;
					shift( 1, true );
					return;
				}
				autoSkip = false;
				if ( ! days.length ) {
					cal.appendChild( h( 'p', { class: 'rzt-muted', text: 'Nema slobodnih termina u ovom mjesecu.' } ) );
				}
				days.forEach( function ( iso ) {
					var btn = buttons[ iso ];
					if ( ! btn ) return;
					btn.disabled = false;
					btn.classList.add( 'is-available' );
					if ( iso === self.state.date ) btn.classList.add( 'is-selected' );
					btn.addEventListener( 'click', function () {
						self.state.date = iso;
						self.state.time = '';
						Object.keys( buttons ).forEach( function ( k ) {
							buttons[ k ].classList.toggle( 'is-selected', k === iso );
						} );
						drawNav();
						drawSlots();
					} );
				} );
			} ).catch( function ( e ) {
				grid.classList.remove( 'is-loading' );
				self.showError( e.message );
			} );
		}

		drawCal();
		drawSlots();
	};

	/* Korak 3: podaci o klijentu */
	Booking.prototype.renderDetails = function () {
		var self = this;
		this.body.appendChild( h( 'h3', { class: 'rzt-title', text: 'Vaši podaci' } ) );

		function field( key, label, type, required, extra ) {
			var id = 'rzt-' + key + '-' + Math.random().toString( 36 ).slice( 2, 7 );
			var input = h( type === 'textarea' ? 'textarea' : 'input', Object.assign( {
				id: id,
				type: type === 'textarea' ? null : type,
				required: required ? 'required' : null,
				oninput: function ( e ) {
					self.state[ key ] = e.target.value;
				},
			}, extra || {} ) );
			input.value = self.state[ key ];
			return h( 'div', { class: 'rzt-field' }, [ h( 'label', { for: id, text: label + ( required ? ' *' : '' ) } ), input ] );
		}

		var form = h( 'form', { class: 'rzt-form', novalidate: 'novalidate' }, [
			field( 'name', 'Ime i prezime', 'text', true, { autocomplete: 'name' } ),
			field( 'email', 'E-mail', 'email', true, { autocomplete: 'email' } ),
			field( 'phone', 'Telefon', 'tel', false, { autocomplete: 'tel' } ),
			field( 'notes', 'Napomena', 'textarea', false, { rows: '3' } ),
		] );

		// Honeypot polje (skriveno od ljudi).
		this.honeypot = h( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } );
		form.appendChild( h( 'div', { class: 'rzt-hp', 'aria-hidden': 'true' }, [ this.honeypot ] ) );

		var cb = h( 'input', { type: 'checkbox', id: 'rzt-privacy', onchange: function ( e ) { self.state.privacy = e.target.checked; } } );
		cb.checked = this.state.privacy;
		var privacyText = [ 'Pristajem na obradu osobnih podataka u svrhu rezervacije termina' ];
		if ( RZT.privacyUrl ) {
			privacyText.push( ' (' );
			privacyText.push( h( 'a', { href: RZT.privacyUrl, target: '_blank', rel: 'noopener', text: 'pravila privatnosti' } ) );
			privacyText.push( ')' );
		}
		privacyText.push( '. *' );
		form.appendChild( h( 'div', { class: 'rzt-check' }, [ cb, h( 'label', { for: 'rzt-privacy' }, privacyText ) ] ) );
		this.body.appendChild( form );

		this.body.appendChild( this.nav( 1, 'Dalje →', function () {
			var st = self.state;
			if ( ! st.name.trim() ) return self.showError( 'Unesite ime i prezime.' );
			if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( st.email.trim() ) ) return self.showError( 'Unesite ispravnu e-mail adresu.' );
			if ( ! st.privacy ) return self.showError( 'Potrebna je privola za obradu podataka.' );
			self.go( 3 );
		} ) );
	};

	/* Korak 4: sažetak i potvrda */
	Booking.prototype.renderConfirm = function () {
		var self = this;
		var s = this.service();
		var st = this.state;
		this.body.appendChild( h( 'h3', { class: 'rzt-title', text: 'Provjerite rezervaciju' } ) );

		function row( label, value ) {
			return h( 'div', { class: 'rzt-summary__row' }, [ h( 'dt', { text: label } ), h( 'dd', { text: value } ) ] );
		}
		this.body.appendChild( h( 'dl', { class: 'rzt-summary' }, [
			row( 'Usluga', s.name ),
			s.staff.length > 1 ? row( 'Zaposlenik', this.staffName() ) : null,
			row( 'Datum', fmtDate( st.date ) ),
			row( 'Vrijeme', st.time ),
			row( 'Trajanje', s.duration + ' min' ),
			this.groupMode() ? row( 'Osobe', this.personsLabel() ) : null,
			row( 'Cijena', money( this.total() ) ),
			row( 'Ime', st.name ),
			row( 'E-mail', st.email ),
			st.phone ? row( 'Telefon', st.phone ) : null,
			st.notes ? row( 'Napomena', st.notes ) : null,
		] ) );

		var submitting = false;
		this.body.appendChild( this.nav( 2, 'Potvrdi rezervaciju', function ( e ) {
			if ( submitting ) return;
			submitting = true;
			var btn = e.currentTarget;
			btn.disabled = true;
			btn.textContent = 'Šaljem…';
			self.showError( '' );
			api( '/book', {
				method: 'POST',
				body: {
					service: s.id,
					staff: st.staff,
					date: st.date,
					time: st.time,
					name: st.name.trim(),
					email: st.email.trim(),
					phone: st.phone.trim(),
					notes: st.notes.trim(),
					adults: self.groupMode() ? st.adults : 1,
					children: self.groupMode() && s.price_child !== null ? st.children : 0,
					privacy: st.privacy ? 1 : 0,
					website: self.honeypot ? self.honeypot.value : '',
				},
			} ).then( function ( res ) {
				self.done( res );
			} ).catch( function ( err ) {
				submitting = false;
				btn.disabled = false;
				btn.textContent = 'Potvrdi rezervaciju';
				self.showError( err.message );
			} );
		} ) );
	};

	Booking.prototype.done = function ( res ) {
		var self = this;
		this.root.innerHTML = '';
		this.root.appendChild( h( 'div', { class: 'rzt-success' }, [
			h( 'div', { class: 'rzt-success__icon', text: '✓' } ),
			h( 'h3', { class: 'rzt-title', text: 'Rezervacija zaprimljena' } ),
			h( 'p', { text: res.message } ),
			h( 'p', { class: 'rzt-muted', text: 'Status: ' + res.status } ),
			h( 'button', { type: 'button', class: 'rzt-btn rzt-btn--ghost', text: 'Nova rezervacija', onclick: function () {
				var keep = self.fixedService ? self.state.service : 0;
				self.state.date = '';
				self.state.time = '';
				self.state.notes = '';
				self.state.service = keep;
				self.go( self.fixedService ? 1 : 0 );
			} } ),
		] ) );
	};

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.rzt-booking' ), function ( el ) {
			if ( ! el.dataset.rztInit ) {
				el.dataset.rztInit = '1';
				new Booking( el );
			}
		} );
	}

	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', boot );
	else boot();
} )();
