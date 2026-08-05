/**
 * Kuaför Randevu — Yönetim takvimi
 *
 * Google Calendar benzeri gün / hafta / ay görünümü. Harici kütüphane
 * kullanılmaz; tüm çizim vanilla JS ile yapılır.
 */
( function () {
	'use strict';

	var KFR = window.KFR || {};
	var CFG = window.KFR_ADMIN || {};
	var CAL = CFG.calendar || {};
	var I18N = CFG.i18n || {};

	/** Takvim ızgarasının başlangıç ve bitiş saati. */
	var START_HOUR = 8;
	var END_HOUR = 21;
	var SLOT_HEIGHT = 52; // Saat başına piksel (CSS ile eşleşmeli).

	/**
	 * Takvim bileşeni.
	 *
	 * @param {HTMLElement} root Kök öğe.
	 * @constructor
	 */
	function Calendar( root ) {
		this.root = root;
		this.view = root.getAttribute( 'data-view' ) || 'week';
		this.cursor = this.parseDate( CAL.today || this.isoToday() );
		this.staffId = 0;
		this.events = [];
		this.holidays = {};
		this.staff = [];

		this.grid = root.querySelector( '[data-kfr-cal-grid]' );
		this.title = root.querySelector( '[data-kfr-cal-title]' );

		this.bindEvents();
		this.load();
	}

	/**
	 * Bugünün ISO tarihi.
	 *
	 * @return {string}
	 */
	Calendar.prototype.isoToday = function () {
		return this.toISO( new Date() );
	};

	/**
	 * Date nesnesini Y-m-d'ye çevirir (yerel saat).
	 *
	 * @param {Date} date Tarih.
	 * @return {string}
	 */
	Calendar.prototype.toISO = function ( date ) {
		return date.getFullYear() + '-' +
			String( date.getMonth() + 1 ).padStart( 2, '0' ) + '-' +
			String( date.getDate() ).padStart( 2, '0' );
	};

	/**
	 * Y-m-d'yi Date nesnesine çevirir.
	 *
	 * @param {string} iso Tarih.
	 * @return {Date}
	 */
	Calendar.prototype.parseDate = function ( iso ) {
		var parts = String( iso ).split( '-' );

		return new Date(
			parseInt( parts[ 0 ], 10 ),
			parseInt( parts[ 1 ], 10 ) - 1,
			parseInt( parts[ 2 ], 10 )
		);
	};

	/**
	 * Olay dinleyicilerini bağlar.
	 *
	 * @return {void}
	 */
	Calendar.prototype.bindEvents = function () {
		var self = this;

		this.root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			if ( target.closest( '[data-kfr-cal-prev]' ) ) {
				self.shift( -1 );
				return;
			}

			if ( target.closest( '[data-kfr-cal-next]' ) ) {
				self.shift( 1 );
				return;
			}

			if ( target.closest( '[data-kfr-cal-today]' ) ) {
				self.cursor = new Date();
				self.load();
				return;
			}

			var viewBtn = target.closest( '[data-kfr-cal-view]' );

			if ( viewBtn ) {
				self.view = viewBtn.getAttribute( 'data-kfr-cal-view' );

				Array.prototype.forEach.call(
					self.root.querySelectorAll( '[data-kfr-cal-view]' ),
					function ( el ) {
						el.classList.toggle( 'kfr-cal-views__btn--active', el === viewBtn );
					}
				);

				self.load();
				return;
			}

			// Randevu bloğuna tıklama → detay paneli.
			var eventNode = target.closest( '[data-kfr-event]' );

			if ( eventNode ) {
				event.preventDefault();

				if ( KFR.viewAppointment ) {
					KFR.viewAppointment( parseInt( eventNode.getAttribute( 'data-kfr-event' ), 10 ) );
				}

				return;
			}

			// Boş slota tıklama → hızlı randevu oluşturma bağlantısı.
			var slot = target.closest( '[data-kfr-cal-slot]' );

			if ( slot ) {
				self.openQuickCreate(
					slot.getAttribute( 'data-date' ),
					slot.getAttribute( 'data-time' )
				);
			}
		} );

		var filter = this.root.querySelector( '[data-kfr-cal-staff]' );

		if ( filter ) {
			filter.addEventListener( 'change', function () {
				self.staffId = parseInt( this.value, 10 ) || 0;
				self.load();
			} );
		}
	};

	/**
	 * Görünümü ileri/geri kaydırır.
	 *
	 * @param {number} delta Yön.
	 * @return {void}
	 */
	Calendar.prototype.shift = function ( delta ) {
		if ( this.view === 'day' ) {
			this.cursor.setDate( this.cursor.getDate() + delta );
		} else if ( this.view === 'week' ) {
			this.cursor.setDate( this.cursor.getDate() + delta * 7 );
		} else {
			this.cursor.setMonth( this.cursor.getMonth() + delta );
		}

		this.load();
	};

	/**
	 * Görünümün tarih aralığını hesaplar.
	 *
	 * @return {{from: string, to: string, days: Date[]}}
	 */
	Calendar.prototype.getRange = function () {
		var days = [];
		var start;

		if ( this.view === 'day' ) {
			start = new Date( this.cursor );
			days.push( new Date( start ) );
		} else if ( this.view === 'week' ) {
			var weekStart = CAL.weekStarts === undefined ? 1 : CAL.weekStarts;
			var offset = ( this.cursor.getDay() - weekStart + 7 ) % 7;

			start = new Date( this.cursor );
			start.setDate( start.getDate() - offset );

			for ( var i = 0; i < 7; i++ ) {
				var day = new Date( start );
				day.setDate( start.getDate() + i );
				days.push( day );
			}
		} else {
			// Ay görünümü: ayın ilk gününü içeren haftadan başla, 6 hafta çiz.
			var first = new Date( this.cursor.getFullYear(), this.cursor.getMonth(), 1 );
			var monthWeekStart = CAL.weekStarts === undefined ? 1 : CAL.weekStarts;
			var monthOffset = ( first.getDay() - monthWeekStart + 7 ) % 7;

			start = new Date( first );
			start.setDate( first.getDate() - monthOffset );

			for ( var d = 0; d < 42; d++ ) {
				var cell = new Date( start );
				cell.setDate( start.getDate() + d );
				days.push( cell );
			}
		}

		return {
			from: this.toISO( days[ 0 ] ),
			to: this.toISO( days[ days.length - 1 ] ),
			days: days
		};
	};

	/**
	 * Veriyi yükler ve çizer.
	 *
	 * @return {void}
	 */
	Calendar.prototype.load = function () {
		var self = this;
		var range = this.getRange();

		this.updateTitle();

		if ( this.grid ) {
			this.grid.innerHTML = '<div class="kfr-empty-state">' + KFR.esc( I18N.loading ) + '</div>';
		}

		KFR.request( 'kfr_admin_get_calendar', {
			from: range.from,
			to: range.to,
			staff_id: this.staffId
		} )
			.then( function ( data ) {
				self.events = data.events || [];
				self.staff = data.staff || [];
				self.holidays = data.holidays || {};
				self.render( range );
			} )
			.catch( function ( error ) {
				if ( self.grid ) {
					self.grid.innerHTML = '<div class="kfr-empty-state">' +
						KFR.esc( error.message || I18N.error ) + '</div>';
				}
			} );
	};

	/**
	 * Başlığı günceller.
	 *
	 * @return {void}
	 */
	Calendar.prototype.updateTitle = function () {
		if ( ! this.title ) {
			return;
		}

		var months = CAL.months || [];
		var text;

		if ( this.view === 'day' ) {
			text = this.cursor.getDate() + ' ' + ( months[ this.cursor.getMonth() ] || '' ) +
				' ' + this.cursor.getFullYear();
		} else if ( this.view === 'week' ) {
			var range = this.getRange();
			var first = range.days[ 0 ];
			var last = range.days[ range.days.length - 1 ];

			text = first.getDate() + ' ' + ( months[ first.getMonth() ] || '' ) + ' – ' +
				last.getDate() + ' ' + ( months[ last.getMonth() ] || '' ) + ' ' + last.getFullYear();
		} else {
			text = ( months[ this.cursor.getMonth() ] || '' ) + ' ' + this.cursor.getFullYear();
		}

		this.title.textContent = text;
	};

	/**
	 * Görünümü çizer.
	 *
	 * @param {Object} range Aralık.
	 * @return {void}
	 */
	Calendar.prototype.render = function ( range ) {
		if ( ! this.grid ) {
			return;
		}

		if ( this.view === 'month' ) {
			this.renderMonth( range );
		} else {
			this.renderTimeGrid( range );
		}
	};

	/**
	 * Ay görünümünü çizer.
	 *
	 * @param {Object} range Aralık.
	 * @return {void}
	 */
	Calendar.prototype.renderMonth = function ( range ) {
		var self = this;
		var shortDays = CAL.shortDays || [];
		var weekStart = CAL.weekStarts === undefined ? 1 : CAL.weekStarts;
		var today = this.isoToday();
		var currentMonth = this.cursor.getMonth();

		var html = '<div class="kfr-cal-month">';

		for ( var i = 0; i < 7; i++ ) {
			html += '<div class="kfr-cal-month__head">' +
				KFR.esc( shortDays[ ( weekStart + i ) % 7 ] || '' ) + '</div>';
		}

		range.days.forEach( function ( day ) {
			var iso = self.toISO( day );
			var classes = [ 'kfr-cal-month__cell' ];

			if ( day.getMonth() !== currentMonth ) {
				classes.push( 'kfr-cal-month__cell--other' );
			}

			if ( iso === today ) {
				classes.push( 'kfr-cal-month__cell--today' );
			}

			if ( self.holidays[ iso ] ) {
				classes.push( 'kfr-cal-month__cell--holiday' );
			}

			var dayEvents = self.events.filter( function ( item ) {
				return item.date === iso;
			} );

			html += '<div class="' + classes.join( ' ' ) + '" data-kfr-cal-slot data-date="' + iso + '" data-time="10:00">';
			html += '<div class="kfr-cal-month__date"><span>' + day.getDate() + '</span>';

			if ( self.holidays[ iso ] ) {
				html += '<span class="kfr-muted" title="' + KFR.esc( self.holidays[ iso ] ) + '">🎌</span>';
			}

			html += '</div>';

			// Ay hücresinde en fazla 3 randevu gösterilir.
			dayEvents.slice( 0, 3 ).forEach( function ( item ) {
				html += '<span class="kfr-event kfr-event--chip' +
					( item.status === 'pending' ? ' kfr-event--pending' : '' ) +
					'" data-kfr-event="' + KFR.esc( item.id ) + '"' +
					' data-kfr-color="' + KFR.esc( item.color ) + '"' +
					' title="' + KFR.esc( item.start + ' ' + item.customer + ' — ' + item.service ) + '">' +
					'<span class="kfr-event__time">' + KFR.esc( item.start ) + '</span> ' +
					KFR.esc( item.customer || item.service ) + '</span>';
			} );

			if ( dayEvents.length > 3 ) {
				html += '<div class="kfr-cal-more">+' + ( dayEvents.length - 3 ) + '</div>';
			}

			html += '</div>';
		} );

		html += '</div>';

		this.grid.innerHTML = html;

		if ( KFR.applyDynamicStyles ) {
			KFR.applyDynamicStyles( this.grid );
		}
	};

	/**
	 * Gün / hafta zaman ızgarasını çizer.
	 *
	 * @param {Object} range Aralık.
	 * @return {void}
	 */
	Calendar.prototype.renderTimeGrid = function ( range ) {
		var self = this;
		var days = range.days;
		var today = this.isoToday();
		var shortDays = CAL.shortDays || [];
		var months = CAL.months || [];

		var columns = days.length;
		var html = '<div class="kfr-cal-grid" data-kfr-columns="' + columns + '">';

		// Sol saat sütunu.
		html += '<div class="kfr-cal-grid__gutter"><div class="kfr-cal-col__head">&nbsp;</div>';

		for ( var hour = START_HOUR; hour < END_HOUR; hour++ ) {
			html += '<div class="kfr-cal-hour">' + String( hour ).padStart( 2, '0' ) + ':00</div>';
		}

		html += '</div>';

		// Gün sütunları.
		days.forEach( function ( day ) {
			var iso = self.toISO( day );
			var isToday = iso === today;
			var isHoliday = !! self.holidays[ iso ];

			html += '<div class="kfr-cal-col">';
			html += '<div class="kfr-cal-col__head' + ( isToday ? ' kfr-cal-col__head--today' : '' ) + '">' +
				day.getDate() + ' ' + KFR.esc( months[ day.getMonth() ] || '' ) +
				'<small>' + KFR.esc( shortDays[ day.getDay() ] || '' ) +
				( isHoliday ? ' · ' + KFR.esc( self.holidays[ iso ] ) : '' ) + '</small></div>';

			html += '<div class="kfr-cal-col__body">';

			for ( var h = START_HOUR; h < END_HOUR; h++ ) {
				html += '<div class="kfr-cal-slot" data-kfr-cal-slot data-date="' + iso + '"' +
					' data-time="' + String( h ).padStart( 2, '0' ) + ':00"></div>';
			}

			// Randevu blokları mutlak konumlandırılır.
			self.events
				.filter( function ( item ) {
					return item.date === iso;
				} )
				.forEach( function ( item ) {
					var position = self.positionOf( item );

					if ( ! position ) {
						return;
					}

					html += '<div class="kfr-event' +
						( item.status === 'pending' ? ' kfr-event--pending' : '' ) +
						'" data-kfr-event="' + KFR.esc( item.id ) + '"' +
						' data-kfr-top="' + position.top + '" data-kfr-block-height="' + position.height + '"' +
						' data-kfr-color="' + KFR.esc( item.color ) + '"' +
						' title="' + KFR.esc( item.customer + ' — ' + item.service + ' (' + item.statusLabel + ')' ) + '">' +
						'<div class="kfr-event__time">' + KFR.esc( item.start ) + '–' + KFR.esc( item.end ) + '</div>' +
						'<div class="kfr-event__title">' + KFR.esc( item.customer || item.service ) + '</div>' +
						'<div class="kfr-event__meta">' + KFR.esc( item.service ) + '</div>' +
						'</div>';
				} );

			html += '</div></div>';
		} );

		html += '</div>';

		this.grid.innerHTML = html;

		// Sütun sayısı hesaplanmış bir değerdir; CSS değişkeniyle uygulanır.
		var gridNode = this.grid.querySelector( '[data-kfr-columns]' );

		if ( gridNode ) {
			gridNode.style.setProperty( '--kfr-cal-columns', columns );
		}

		this.positionEvents();
	};

	/**
	 * Randevu bloklarını konumlandırır.
	 *
	 * Konum ve yükseklik hesaplanmış değerlerdir; HTML'de inline stil
	 * yerine data-* özniteliğinden okunup burada uygulanır.
	 *
	 * @return {void}
	 */
	Calendar.prototype.positionEvents = function () {
		if ( ! this.grid ) {
			return;
		}

		Array.prototype.forEach.call(
			this.grid.querySelectorAll( '[data-kfr-top]' ),
			function ( el ) {
				var top = parseInt( el.getAttribute( 'data-kfr-top' ), 10 );
				var height = parseInt( el.getAttribute( 'data-kfr-block-height' ), 10 );

				el.style.setProperty( '--kfr-event-top', ( isNaN( top ) ? 0 : top ) + 'px' );
				el.style.setProperty( '--kfr-event-height', ( isNaN( height ) ? 24 : height ) + 'px' );
			}
		);

		if ( KFR.applyDynamicStyles ) {
			KFR.applyDynamicStyles( this.grid );
		}
	};

	/**
	 * Randevunun ızgaradaki konumunu hesaplar.
	 *
	 * @param {Object} item Randevu.
	 * @return {{top: number, height: number}|null}
	 */
	Calendar.prototype.positionOf = function ( item ) {
		var start = String( item.start ).split( ':' );
		var end = String( item.end ).split( ':' );

		var startMinutes = parseInt( start[ 0 ], 10 ) * 60 + parseInt( start[ 1 ] || '0', 10 );
		var endMinutes = parseInt( end[ 0 ], 10 ) * 60 + parseInt( end[ 1 ] || '0', 10 );

		var gridStart = START_HOUR * 60;
		var gridEnd = END_HOUR * 60;

		// Izgara dışındaki randevuları kırp.
		if ( endMinutes <= gridStart || startMinutes >= gridEnd ) {
			return null;
		}

		startMinutes = Math.max( startMinutes, gridStart );
		endMinutes = Math.min( endMinutes, gridEnd );

		var perMinute = SLOT_HEIGHT / 60;

		return {
			top: Math.round( ( startMinutes - gridStart ) * perMinute ),
			height: Math.max( 22, Math.round( ( endMinutes - startMinutes ) * perMinute ) - 2 )
		};
	};

	/**
	 * Hızlı randevu oluşturma panelini açar.
	 *
	 * @param {string} date Tarih.
	 * @param {string} time Saat.
	 * @return {void}
	 */
	Calendar.prototype.openQuickCreate = function ( date, time ) {
		var form = document.querySelector( '[data-kfr-quick-form]' );

		if ( ! form ) {
			return;
		}

		var dateField = form.querySelector( '[name="date"]' );
		var timeField = form.querySelector( '[name="time"]' );

		if ( dateField ) {
			dateField.value = date;
		}

		if ( timeField ) {
			timeField.value = time;
		}

		KFR.drawer.open(
			I18N.newAppointment,
			form.innerHTML,
			'<button type="button" class="kfr-btn" data-kfr-drawer-close>Vazgeç</button>' +
			'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-quick-save>Randevu Oluştur</button>'
		);
	};

	/**
	 * Panelden hızlı randevu kaydeder.
	 *
	 * @param {HTMLElement} button Kaydet butonu.
	 * @return {void}
	 */
	function saveQuickAppointment( button ) {
		var body = document.querySelector( '[data-kfr-drawer-body]' );

		if ( ! body ) {
			return;
		}

		var value = function ( name ) {
			var field = body.querySelector( '[name="' + name + '"]' );

			return field ? field.value.trim() : '';
		};

		var payload = {
			service_id: value( 'service_id' ),
			staff_id: value( 'staff_id' ),
			date: value( 'date' ),
			time: value( 'time' ),
			first_name: value( 'first_name' ),
			last_name: value( 'last_name' ),
			phone: value( 'phone' ),
			email: value( 'email' ),
			note: value( 'note' ),
			admin_note: value( 'admin_note' )
		};

		if ( ! payload.service_id || ! payload.date || ! payload.time || ! payload.first_name || ! payload.phone ) {
			KFR.toast( I18N.requiredFields, 'error' );
			return;
		}

		KFR.setLoading( button, true );

		KFR.request( 'kfr_admin_create_appointment', payload )
			.then( function ( data ) {
				KFR.toast( data.message, 'success' );
				KFR.drawer.close();

				if ( window.kfrCalendar ) {
					window.kfrCalendar.load();
				} else {
					window.location.reload();
				}
			} )
			.catch( function ( error ) {
				KFR.toast( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				KFR.setLoading( button, false );
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-kfr-quick-save]' );

		if ( button ) {
			event.preventDefault();
			saveQuickAppointment( button );
		}
	} );

	// Saat seçimi için hizmet değişince slotları tazele.
	document.addEventListener( 'change', function ( event ) {
		if ( ! event.target.matches( '[data-kfr-drawer-body] [name="service_id"], [data-kfr-drawer-body] [name="staff_id"], [data-kfr-drawer-body] [name="date"]' ) ) {
			return;
		}

		var body = document.querySelector( '[data-kfr-drawer-body]' );
		var select = body ? body.querySelector( '[name="time"]' ) : null;

		if ( ! select || select.tagName !== 'SELECT' ) {
			return;
		}

		var get = function ( name ) {
			var field = body.querySelector( '[name="' + name + '"]' );

			return field ? field.value : '';
		};

		KFR.request( 'kfr_admin_get_slots', {
			service_id: get( 'service_id' ),
			staff_id: get( 'staff_id' ),
			date: get( 'date' )
		} )
			.then( function ( data ) {
				select.innerHTML = ( data.slots || [] ).map( function ( slot ) {
					return '<option value="' + KFR.esc( slot.time ) + '"' +
						( slot.available ? '' : ' disabled' ) + '>' +
						KFR.esc( slot.label ) + ( slot.available ? '' : ' — ' + KFR.esc( I18N.booked || 'dolu' ) ) +
						'</option>';
				} ).join( '' );
			} )
			.catch( function () {
				// Slot yüklenemezse mevcut seçim korunur.
			} );
	} );

	/**
	 * Takvimi başlatır.
	 *
	 * @return {void}
	 */
	function init() {
		var root = document.querySelector( '[data-kfr-calendar-app]' );

		if ( root && window.KFR && window.KFR.request ) {
			window.kfrCalendar = new Calendar( root );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
