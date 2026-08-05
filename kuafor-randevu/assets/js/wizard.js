/**
 * Kuaför Randevu — Frontend randevu sihirbazı
 *
 * Bağımlılıksız (vanilla JS) durum makinesi. Sayfa yenilenmeden
 * çalışır; tüm veri alışverişi admin-ajax.php üzerinden yapılır.
 *
 * Aynı sayfada birden fazla kısa kod bulunabileceği için her sihirbaz
 * kendi örneğiyle (Wizard sınıfı) yönetilir.
 */
( function () {
	'use strict';

	/** Sunucudan gelen yapılandırma. */
	var CFG = window.KFR_WIZARD || {};
	var I18N = CFG.i18n || {};

	/* =====================================================================
	 * Yardımcılar
	 * ================================================================== */

	/**
	 * HTML kaçışlama — sunucudan gelen metinler DOM'a yazılmadan önce
	 * her zaman buradan geçirilir (XSS koruması).
	 *
	 * @param {*} value Değer.
	 * @return {string} Kaçışlanmış metin.
	 */
	function esc( value ) {
		if ( value === null || value === undefined ) {
			return '';
		}

		return String( value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	/**
	 * Nesneyi application/x-www-form-urlencoded biçimine çevirir.
	 *
	 * @param {Object} data Veri.
	 * @return {string} Sorgu dizesi.
	 */
	function toQuery( data ) {
		return Object.keys( data )
			.filter( function ( key ) {
				return data[ key ] !== undefined && data[ key ] !== null;
			} )
			.map( function ( key ) {
				return encodeURIComponent( key ) + '=' + encodeURIComponent( data[ key ] );
			} )
			.join( '&' );
	}

	/**
	 * AJAX isteği gönderir.
	 *
	 * @param {string} action AJAX eylemi.
	 * @param {Object} data   Ek veri.
	 * @return {Promise<Object>} Yanıt verisi.
	 */
	function request( action, data ) {
		var payload = Object.assign( {}, data || {}, {
			action: action,
			nonce: CFG.nonce
		} );

		return fetch( CFG.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: toQuery( payload )
		} )
			.then( function ( response ) {
				return response.json().catch( function () {
					throw { code: 'parse_error', message: I18N.error };
				} );
			} )
			.then( function ( json ) {
				if ( ! json || json.success !== true ) {
					throw ( json && json.data ) ? json.data : { code: 'unknown', message: I18N.error };
				}

				return json.data;
			} )
			.catch( function ( error ) {
				// Ağ hatası ile sunucu hatasını ayır.
				if ( error instanceof TypeError ) {
					throw { code: 'network', message: I18N.networkError };
				}

				throw error;
			} );
	}

	/**
	 * Tarihi Y-m-d biçimine çevirir (yerel saat, UTC kayması olmadan).
	 *
	 * @param {Date} date Tarih.
	 * @return {string}
	 */
	function toISODate( date ) {
		var month = String( date.getMonth() + 1 ).padStart( 2, '0' );
		var day = String( date.getDate() ).padStart( 2, '0' );

		return date.getFullYear() + '-' + month + '-' + day;
	}

	/**
	 * Türk cep telefonu maskesi uygular (0532 123 45 67).
	 *
	 * @param {string} value Ham girdi.
	 * @return {string} Biçimlenmiş numara.
	 */
	function maskPhone( value ) {
		var digits = String( value ).replace( /\D/g, '' );

		// Ülke kodu ve baştaki sıfırı temizle.
		if ( digits.indexOf( '90' ) === 0 && digits.length > 10 ) {
			digits = digits.substring( 2 );
		}

		digits = digits.replace( /^0+/, '' ).substring( 0, 10 );

		if ( ! digits ) {
			return '';
		}

		var out = '0' + digits.substring( 0, 3 );

		if ( digits.length > 3 ) {
			out += ' ' + digits.substring( 3, 6 );
		}

		if ( digits.length > 6 ) {
			out += ' ' + digits.substring( 6, 8 );
		}

		if ( digits.length > 8 ) {
			out += ' ' + digits.substring( 8, 10 );
		}

		return out;
	}

	/* =====================================================================
	 * Sihirbaz
	 * ================================================================== */

	/**
	 * Tek bir sihirbaz örneği.
	 *
	 * @param {HTMLElement} root Kök öğe.
	 * @constructor
	 */
	function Wizard( root ) {
		this.root = root;
		this.ds = root.dataset;

		// Görüntülenecek adım sırası.
		this.steps = Array.prototype.map.call(
			root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el ) {
				return el.getAttribute( 'data-kfr-step-indicator' );
			}
		);

		this.index = 0;
		this.submitting = false;

		// Seçim durumu.
		this.state = {
			categoryId: parseInt( this.ds.preselectCategory, 10 ) || 0,
			serviceId: parseInt( this.ds.preselectService, 10 ) || 0,
			staffId: parseInt( this.ds.preselectStaff, 10 ) || 0,
			date: '',
			time: '',
			service: null,
			staff: null,
			category: null
		};

		// Takvim durumu.
		this.calendar = {
			cursor: null,
			availability: {},
			loadedMonth: ''
		};

		this.cache = { dom: {} };

		this.bootstrap = this.readBootstrap();
		this.bindEvents();
		this.renderBootstrap();
		this.goTo( 0 );
	}

	/**
	 * Sunucudan gömülen ön yükleme verisini okur.
	 *
	 * @return {Object}
	 */
	Wizard.prototype.readBootstrap = function () {
		var node = this.root.querySelector( '[data-kfr-bootstrap]' );

		if ( ! node ) {
			return { categories: [], services: [], staff: [] };
		}

		try {
			return JSON.parse( node.textContent ) || {};
		} catch ( e ) {
			return { categories: [], services: [], staff: [] };
		}
	};

	/**
	 * Kök içinde seçici arar (önbellekli).
	 *
	 * @param {string} selector Seçici.
	 * @return {HTMLElement|null}
	 */
	Wizard.prototype.$ = function ( selector ) {
		if ( ! ( selector in this.cache.dom ) ) {
			this.cache.dom[ selector ] = this.root.querySelector( selector );
		}

		return this.cache.dom[ selector ];
	};

	/**
	 * Olay dinleyicilerini bağlar.
	 *
	 * Olay delegasyonu kullanılır: dinamik olarak eklenen kartlar için
	 * yeniden bağlama gerekmez.
	 *
	 * @return {void}
	 */
	Wizard.prototype.bindEvents = function () {
		var self = this;

		this.root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			var card = target.closest( '[data-kfr-select]' );
			if ( card && self.root.contains( card ) ) {
				event.preventDefault();
				self.handleSelect( card );
				return;
			}

			var slot = target.closest( '[data-kfr-slot]' );
			if ( slot && ! slot.disabled ) {
				event.preventDefault();
				self.selectSlot( slot );
				return;
			}

			var day = target.closest( '[data-kfr-date]' );
			if ( day && ! day.disabled ) {
				event.preventDefault();
				self.selectDate( day.getAttribute( 'data-kfr-date' ) );
				return;
			}

			if ( target.closest( '[data-kfr-next]' ) ) {
				event.preventDefault();
				self.next();
				return;
			}

			if ( target.closest( '[data-kfr-prev]' ) ) {
				event.preventDefault();
				self.prev();
				return;
			}

			if ( target.closest( '[data-kfr-cal-prev]' ) ) {
				event.preventDefault();
				self.shiftMonth( -1 );
				return;
			}

			if ( target.closest( '[data-kfr-cal-next]' ) ) {
				event.preventDefault();
				self.shiftMonth( 1 );
			}
		} );

		// Telefon maskesi.
		var phone = this.root.querySelector( '[data-kfr-phone]' );

		if ( phone ) {
			phone.addEventListener( 'input', function () {
				var pos = this.selectionStart;
				var before = this.value.length;

				this.value = maskPhone( this.value );

				// İmleç konumunu koru.
				this.selectionStart = this.selectionEnd = Math.max( 0, pos + ( this.value.length - before ) );
			} );
		}

		// Yazarken hata mesajını temizle.
		this.root.addEventListener( 'input', function ( event ) {
			if ( event.target.matches( '.kfr-input' ) ) {
				event.target.classList.remove( 'has-error' );
				self.clearFieldError( event.target.name );
			}
		} );

		// Enter tuşuyla ilerleme.
		this.root.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' && event.target.matches( '.kfr-input:not(textarea)' ) ) {
				event.preventDefault();
				self.next();
			}
		} );
	};

	/* ---------------------------------------------------------------------
	 * Adım yönetimi
	 * ------------------------------------------------------------------ */

	/**
	 * Belirtilen adıma geçer.
	 *
	 * @param {number} index Adım sırası.
	 * @return {void}
	 */
	Wizard.prototype.goTo = function ( index ) {
		if ( index < 0 || index >= this.steps.length ) {
			return;
		}

		this.index = index;
		var key = this.steps[ index ];

		// Adım bölümlerini göster/gizle.
		Array.prototype.forEach.call( this.root.querySelectorAll( '[data-kfr-step]' ), function ( section ) {
			section.hidden = section.getAttribute( 'data-kfr-step' ) !== key;
		} );

		this.updateIndicators();
		this.updateFooter();
		this.hideAlert();
		this.onEnterStep( key );

		// Mobilde adım başına kaydır.
		if ( window.innerWidth < 768 ) {
			var rect = this.root.getBoundingClientRect();

			if ( rect.top < 0 ) {
				this.root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		}
	};

	/**
	 * Adıma girildiğinde gereken veriyi yükler.
	 *
	 * @param {string} key Adım anahtarı.
	 * @return {void}
	 */
	Wizard.prototype.onEnterStep = function ( key ) {
		switch ( key ) {
			case 'category':
				if ( ! this.root.querySelector( '[data-kfr-categories]' ).children.length ) {
					this.loadCategories();
				}
				break;

			case 'service':
				this.loadServices();
				break;

			case 'staff':
				this.loadStaff();
				break;

			case 'date':
				this.initCalendar();
				break;

			case 'time':
				this.loadSlots();
				break;

			case 'confirm':
				this.renderSummary();
				break;
		}
	};

	/**
	 * Sonraki adıma geçer (doğrulama yaparak).
	 *
	 * @return {void}
	 */
	Wizard.prototype.next = function () {
		var key = this.steps[ this.index ];

		// Son adımda gönderim yapılır.
		if ( key === 'confirm' ) {
			this.submit();
			return;
		}

		if ( key === 'success' ) {
			return;
		}

		if ( ! this.validateStep( key ) ) {
			return;
		}

		this.goTo( this.index + 1 );
	};

	/**
	 * Önceki adıma döner.
	 *
	 * @return {void}
	 */
	Wizard.prototype.prev = function () {
		this.goTo( this.index - 1 );
	};

	/**
	 * Mevcut adımı doğrular.
	 *
	 * @param {string} key Adım anahtarı.
	 * @return {boolean}
	 */
	Wizard.prototype.validateStep = function ( key ) {
		switch ( key ) {
			case 'category':
				if ( ! this.state.categoryId ) {
					this.showAlert( I18N.noCategories, 'info' );
					return false;
				}
				return true;

			case 'service':
				if ( ! this.state.serviceId ) {
					this.showAlert( I18N.noServices, 'info' );
					return false;
				}
				return true;

			case 'staff':
				// "Fark etmez" (0) geçerli bir seçimdir; seçim yapılmadıysa uyar.
				if ( this.state.staff === null ) {
					this.showAlert( I18N.noStaff, 'info' );
					return false;
				}
				return true;

			case 'date':
				if ( ! this.state.date ) {
					this.showAlert( I18N.selectDate, 'info' );
					return false;
				}
				return true;

			case 'time':
				if ( ! this.state.time ) {
					this.showAlert( I18N.selectTime, 'info' );
					return false;
				}
				return true;

			case 'details':
				return this.validateForm();
		}

		return true;
	};

	/**
	 * Adım göstergelerini günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.updateIndicators = function () {
		var self = this;

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el, i ) {
				el.classList.toggle( 'is-active', i === self.index );
				el.classList.toggle( 'is-done', i < self.index );
			}
		);

		// İlerleme çubuğu.
		var percent = this.steps.length > 1
			? Math.round( ( this.index / ( this.steps.length - 1 ) ) * 100 )
			: 0;

		var bar = this.$( '[data-kfr-progress-bar]' );

		if ( bar ) {
			bar.style.width = percent + '%';
		}

		var progress = this.root.querySelector( '.kfr-progress' );

		if ( progress ) {
			progress.setAttribute( 'aria-valuenow', String( percent ) );
		}
	};

	/**
	 * Alt gezinme butonlarını günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.updateFooter = function () {
		var key = this.steps[ this.index ];
		var prev = this.$( '[data-kfr-prev]' );
		var next = this.$( '[data-kfr-next]' );
		var label = this.$( '[data-kfr-next-label]' );
		var footer = this.$( '[data-kfr-footer]' );

		if ( prev ) {
			prev.style.visibility = this.index === 0 ? 'hidden' : 'visible';
		}

		if ( label ) {
			label.textContent = key === 'confirm'
				? ( I18N.createAppointment || 'Randevu Oluştur' )
				: ( I18N.continueLabel || 'Devam Et' );
		}

		if ( next ) {
			next.classList.toggle( 'kfr-btn--confirm', key === 'confirm' );
		}

		if ( footer ) {
			// Başarı ekranında gezinme gizlenir.
			footer.hidden = key === 'success';
		}

		this.renderMiniSummary();
	};

	/**
	 * Alt bardaki mini özeti günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderMiniSummary = function () {
		var node = this.$( '[data-kfr-mini-summary]' );

		if ( ! node ) {
			return;
		}

		var parts = [];

		if ( this.state.service ) {
			parts.push( esc( this.state.service.name ) );
		}

		if ( this.state.date ) {
			parts.push( esc( this.formatDate( this.state.date ) ) );
		}

		if ( this.state.time ) {
			parts.push( esc( this.state.time ) );
		}

		node.innerHTML = parts.join( ' · ' );
	};

	/* ---------------------------------------------------------------------
	 * Seçim işleyicisi
	 * ------------------------------------------------------------------ */

	/**
	 * Kart seçimini işler.
	 *
	 * @param {HTMLElement} card Kart öğesi.
	 * @return {void}
	 */
	Wizard.prototype.handleSelect = function ( card ) {
		var type = card.getAttribute( 'data-kfr-select' );
		var id = parseInt( card.getAttribute( 'data-id' ), 10 );

		// Aynı gruptaki diğer kartların seçimini kaldır.
		var siblings = card.parentNode.querySelectorAll( '[data-kfr-select="' + type + '"]' );

		Array.prototype.forEach.call( siblings, function ( el ) {
			el.classList.remove( 'is-selected' );
			el.setAttribute( 'aria-pressed', 'false' );
		} );

		card.classList.add( 'is-selected' );
		card.setAttribute( 'aria-pressed', 'true' );

		var payload = {};

		try {
			payload = JSON.parse( card.getAttribute( 'data-payload' ) || '{}' );
		} catch ( e ) {
			payload = {};
		}

		if ( type === 'category' ) {
			// Kategori değiştiyse alt seçimler sıfırlanır.
			if ( this.state.categoryId !== id ) {
				this.state.serviceId = 0;
				this.state.service = null;
				this.resetDownstream();
			}

			this.state.categoryId = id;
			this.state.category = payload;
		} else if ( type === 'service' ) {
			if ( this.state.serviceId !== id ) {
				this.resetDownstream();
			}

			this.state.serviceId = id;
			this.state.service = payload;
		} else if ( type === 'staff' ) {
			if ( this.state.staffId !== id ) {
				this.state.date = '';
				this.state.time = '';
				this.calendar.loadedMonth = '';
			}

			this.state.staffId = id;
			this.state.staff = payload;
		}

		this.hideAlert();
		this.renderMiniSummary();

		// Kısa gecikmeyle otomatik ilerle — seçim geri bildirimi görünsün.
		var self = this;

		window.setTimeout( function () {
			self.next();
		}, 220 );
	};

	/**
	 * Hizmet/personel değişince tarih ve saat seçimini sıfırlar.
	 *
	 * @return {void}
	 */
	Wizard.prototype.resetDownstream = function () {
		this.state.staffId = parseInt( this.ds.preselectStaff, 10 ) || 0;
		this.state.staff = null;
		this.state.date = '';
		this.state.time = '';
		this.calendar.availability = {};
		this.calendar.loadedMonth = '';
	};

	/* ---------------------------------------------------------------------
	 * Veri yükleme ve render
	 * ------------------------------------------------------------------ */

	/**
	 * Ön yüklenmiş veriyi ekrana basar.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderBootstrap = function () {
		if ( this.bootstrap.categories && this.bootstrap.categories.length ) {
			this.renderCategories( this.bootstrap.categories );
		}

		// Ön seçili hizmet varsa durumu doldur.
		if ( this.state.serviceId && this.bootstrap.services && this.bootstrap.services.length ) {
			this.state.service = this.bootstrap.services[ 0 ];
		}
	};

	/**
	 * Kategorileri yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadCategories = function () {
		var self = this;

		this.setLoading( true );

		request( 'kfr_get_categories', { branch: this.ds.branch } )
			.then( function ( data ) {
				self.renderCategories( data.categories || [] );
			} )
			.catch( function ( error ) {
				self.showAlert( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Kategori kartlarını çizer.
	 *
	 * @param {Array} categories Kategoriler.
	 * @return {void}
	 */
	Wizard.prototype.renderCategories = function ( categories ) {
		var container = this.root.querySelector( '[data-kfr-categories]' );

		if ( ! container ) {
			return;
		}

		if ( ! categories.length ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( I18N.noCategories ) + '</div>';
			return;
		}

		var self = this;

		container.innerHTML = categories.map( function ( category ) {
			var media = category.image
				? '<img src="' + esc( category.image ) + '" alt="' + esc( category.name ) + '" loading="lazy">'
				: '<span class="kfr-card__placeholder">' + esc( category.name.charAt( 0 ) ) + '</span>';

			var count = category.service_count
				? '<span class="kfr-badge">' + esc( category.service_count ) + ' ' + esc( I18N.serviceCount || 'hizmet' ) + '</span>'
				: '';

			return '<button type="button" class="kfr-card' +
				( self.state.categoryId === category.id ? ' is-selected' : '' ) +
				'" data-kfr-select="category" data-id="' + esc( category.id ) +
				'" data-payload="' + esc( JSON.stringify( category ) ) + '" aria-pressed="false">' +
				'<span class="kfr-card__media">' + media + '</span>' +
				'<span class="kfr-card__body">' +
				'<span class="kfr-card__title">' + esc( category.name ) + '</span>' +
				'<span class="kfr-card__meta">' + count + '</span>' +
				'</span></button>';
		} ).join( '' );
	};

	/**
	 * Hizmetleri yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadServices = function () {
		var self = this;
		var container = this.root.querySelector( '[data-kfr-services]' );

		if ( ! container ) {
			return;
		}

		// Ön yüklenmiş veri varsa isteği atla.
		if ( this.bootstrap.services && this.bootstrap.services.length && ! this.state.categoryId ) {
			this.renderServices( this.bootstrap.services );
			return;
		}

		this.setLoading( true );
		container.innerHTML = this.skeleton( 4 );

		request( 'kfr_get_services', { category_id: this.state.categoryId } )
			.then( function ( data ) {
				self.renderServices( data.services || [] );
			} )
			.catch( function ( error ) {
				container.innerHTML = '';
				self.showAlert( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Hizmet kartlarını çizer.
	 *
	 * @param {Array} services Hizmetler.
	 * @return {void}
	 */
	Wizard.prototype.renderServices = function ( services ) {
		var container = this.root.querySelector( '[data-kfr-services]' );

		if ( ! container ) {
			return;
		}

		if ( ! services.length ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( I18N.noServices ) + '</div>';
			return;
		}

		var showPrices = this.ds.showPrices === '1';
		var self = this;

		container.innerHTML = services.map( function ( service ) {
			var media = service.image
				? '<img src="' + esc( service.image ) + '" alt="' + esc( service.name ) + '" loading="lazy">'
				: '<span class="kfr-card__placeholder">' + esc( service.name.charAt( 0 ) ) + '</span>';

			var meta = '<span class="kfr-badge">⏱ ' + esc( service.duration_label ) + '</span>';

			if ( showPrices ) {
				if ( service.on_sale ) {
					meta += '<span class="kfr-badge kfr-badge--old">' + esc( service.base_price ) + '</span>';
				}

				meta += '<span class="kfr-badge kfr-badge--price">' + esc( service.price_label ) + '</span>';
			}

			var desc = service.description
				? '<span class="kfr-card__desc">' + esc( service.description ) + '</span>'
				: '';

			return '<button type="button" class="kfr-card' +
				( self.state.serviceId === service.id ? ' is-selected' : '' ) +
				'" data-kfr-select="service" data-id="' + esc( service.id ) +
				'" data-payload="' + esc( JSON.stringify( service ) ) + '" aria-pressed="false">' +
				'<span class="kfr-card__media">' + media + '</span>' +
				'<span class="kfr-card__body">' +
				'<span class="kfr-card__title">' + esc( service.name ) + '</span>' + desc +
				'<span class="kfr-card__meta">' + meta + '</span>' +
				'</span></button>';
		} ).join( '' );
	};

	/**
	 * Personeli yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadStaff = function () {
		var self = this;
		var container = this.root.querySelector( '[data-kfr-staff]' );

		if ( ! container ) {
			return;
		}

		this.setLoading( true );
		container.innerHTML = this.skeleton( 3 );

		request( 'kfr_get_staff', { service_id: this.state.serviceId } )
			.then( function ( data ) {
				self.renderStaff( data.staff || [], !! data.allowAny );
			} )
			.catch( function ( error ) {
				container.innerHTML = '';
				self.showAlert( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Personel kartlarını çizer.
	 *
	 * @param {Array}   staff    Personel listesi.
	 * @param {boolean} allowAny "Fark etmez" seçeneği gösterilsin mi?
	 * @return {void}
	 */
	Wizard.prototype.renderStaff = function ( staff, allowAny ) {
		var container = this.root.querySelector( '[data-kfr-staff]' );

		if ( ! container ) {
			return;
		}

		if ( ! staff.length ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( I18N.noStaff ) + '</div>';
			return;
		}

		var self = this;
		var html = '';

		// "Fark etmez": ilk müsait personel otomatik atanır.
		if ( allowAny ) {
			html += '<button type="button" class="kfr-card kfr-staff-card" data-kfr-select="staff" data-id="0"' +
				' data-payload="' + esc( JSON.stringify( { id: 0, name: I18N.anyStaff } ) ) + '" aria-pressed="false">' +
				'<span class="kfr-staff-card__avatar">★</span>' +
				'<span class="kfr-staff-card__name">' + esc( I18N.anyStaff ) + '</span>' +
				'<span class="kfr-staff-card__specialty">' + esc( I18N.anyStaffDesc ) + '</span>' +
				'</button>';
		}

		html += staff.map( function ( member ) {
			var avatar = member.photo
				? '<img src="' + esc( member.photo ) + '" alt="' + esc( member.name ) + '" loading="lazy">'
				: esc( member.initials );

			var title = member.title
				? '<span class="kfr-staff-card__title">' + esc( member.title ) + '</span>'
				: '';

			var specialty = member.specialty
				? '<span class="kfr-staff-card__specialty">' + esc( member.specialty ) + '</span>'
				: '';

			return '<button type="button" class="kfr-card kfr-staff-card' +
				( self.state.staffId === member.id ? ' is-selected' : '' ) +
				'" data-kfr-select="staff" data-id="' + esc( member.id ) +
				'" data-payload="' + esc( JSON.stringify( member ) ) + '" aria-pressed="false">' +
				'<span class="kfr-staff-card__avatar">' + avatar + '</span>' +
				'<span class="kfr-staff-card__name">' + esc( member.name ) + '</span>' +
				title + specialty +
				'</button>';
		} ).join( '' );

		container.innerHTML = html;
	};

	/* ---------------------------------------------------------------------
	 * Takvim
	 * ------------------------------------------------------------------ */

	/**
	 * Takvimi başlatır.
	 *
	 * @return {void}
	 */
	Wizard.prototype.initCalendar = function () {
		if ( ! this.calendar.cursor ) {
			var min = this.ds.minDate || toISODate( new Date() );
			var parts = min.split( '-' );

			this.calendar.cursor = new Date( parseInt( parts[ 0 ], 10 ), parseInt( parts[ 1 ], 10 ) - 1, 1 );
		}

		this.renderWeekdays();
		this.loadMonth();
	};

	/**
	 * Hafta günü başlıklarını çizer.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderWeekdays = function () {
		var node = this.$( '[data-kfr-cal-weekdays]' );

		if ( ! node || node.children.length ) {
			return;
		}

		var days = ( CFG.calendar && CFG.calendar.days ) || [ 'Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt' ];
		var start = ( CFG.calendar && CFG.calendar.weekStarts ) || 1;
		var html = '';

		for ( var i = 0; i < 7; i++ ) {
			html += '<div class="kfr-calendar__weekday">' + esc( days[ ( start + i ) % 7 ] ) + '</div>';
		}

		node.innerHTML = html;
	};

	/**
	 * Ayı değiştirir.
	 *
	 * @param {number} delta Ay farkı.
	 * @return {void}
	 */
	Wizard.prototype.shiftMonth = function ( delta ) {
		this.calendar.cursor.setMonth( this.calendar.cursor.getMonth() + delta );
		this.loadMonth();
	};

	/**
	 * Görüntülenen ayın müsaitliğini yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadMonth = function () {
		var self = this;
		var cursor = this.calendar.cursor;
		var month = cursor.getFullYear() + '-' + String( cursor.getMonth() + 1 ).padStart( 2, '0' );

		this.updateCalendarTitle();

		if ( this.calendar.loadedMonth === month ) {
			this.renderCalendarGrid();
			return;
		}

		this.setLoading( true );

		request( 'kfr_get_available_dates', {
			staff_id: this.state.staffId,
			service_id: this.state.serviceId,
			month: month
		} )
			.then( function ( data ) {
				self.calendar.availability = data.dates || {};
				self.calendar.loadedMonth = month;
				self.renderCalendarGrid();
			} )
			.catch( function ( error ) {
				self.showAlert( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Takvim başlığını günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.updateCalendarTitle = function () {
		var title = this.$( '[data-kfr-cal-title]' );

		if ( ! title ) {
			return;
		}

		var months = ( CFG.calendar && CFG.calendar.months ) || [];
		var cursor = this.calendar.cursor;

		title.textContent = ( months[ cursor.getMonth() ] || '' ) + ' ' + cursor.getFullYear();

		// Kural dışına çıkan aylarda gezinme butonlarını kilitle.
		var prev = this.$( '[data-kfr-cal-prev]' );
		var next = this.$( '[data-kfr-cal-next]' );
		var minMonth = ( this.ds.minDate || '' ).substring( 0, 7 );
		var maxMonth = ( this.ds.maxDate || '' ).substring( 0, 7 );
		var current = cursor.getFullYear() + '-' + String( cursor.getMonth() + 1 ).padStart( 2, '0' );

		if ( prev ) {
			prev.disabled = current <= minMonth;
		}

		if ( next ) {
			next.disabled = current >= maxMonth;
		}
	};

	/**
	 * Takvim ızgarasını çizer.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderCalendarGrid = function () {
		var grid = this.$( '[data-kfr-cal-grid]' );

		if ( ! grid ) {
			return;
		}

		var cursor = this.calendar.cursor;
		var year = cursor.getFullYear();
		var month = cursor.getMonth();

		var first = new Date( year, month, 1 );
		var daysInMonth = new Date( year, month + 1, 0 ).getDate();
		var weekStart = ( CFG.calendar && CFG.calendar.weekStarts ) || 1;

		// Ayın ilk gününden önceki boş hücreler.
		var offset = ( first.getDay() - weekStart + 7 ) % 7;
		var today = toISODate( new Date() );
		var html = '';

		for ( var i = 0; i < offset; i++ ) {
			html += '<span class="kfr-day kfr-day--empty"></span>';
		}

		for ( var day = 1; day <= daysInMonth; day++ ) {
			var iso = year + '-' + String( month + 1 ).padStart( 2, '0' ) + '-' + String( day ).padStart( 2, '0' );
			var available = this.calendar.availability[ iso ] === true;

			var classes = [ 'kfr-day', available ? 'kfr-day--available' : 'kfr-day--disabled' ];

			if ( iso === today ) {
				classes.push( 'kfr-day--today' );
			}

			if ( iso === this.state.date ) {
				classes.push( 'is-selected' );
			}

			html += '<button type="button" class="' + classes.join( ' ' ) + '" data-kfr-date="' + iso + '"' +
				( available ? '' : ' disabled' ) +
				' aria-label="' + esc( iso ) + '">' + day + '</button>';
		}

		grid.innerHTML = html;
	};

	/**
	 * Tarih seçimini işler.
	 *
	 * @param {string} date Y-m-d.
	 * @return {void}
	 */
	Wizard.prototype.selectDate = function ( date ) {
		this.state.date = date;
		this.state.time = '';

		Array.prototype.forEach.call( this.root.querySelectorAll( '[data-kfr-date]' ), function ( el ) {
			el.classList.toggle( 'is-selected', el.getAttribute( 'data-kfr-date' ) === date );
		} );

		this.hideAlert();
		this.renderMiniSummary();

		var self = this;

		window.setTimeout( function () {
			self.next();
		}, 200 );
	};

	/* ---------------------------------------------------------------------
	 * Saat seçimi
	 * ------------------------------------------------------------------ */

	/**
	 * Saat ızgarasını yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadSlots = function () {
		var self = this;
		var container = this.root.querySelector( '[data-kfr-slots]' );

		if ( ! container || ! this.state.date ) {
			return;
		}

		this.setLoading( true );
		container.innerHTML = '';

		request( 'kfr_get_time_slots', {
			staff_id: this.state.staffId,
			service_id: this.state.serviceId,
			date: this.state.date
		} )
			.then( function ( data ) {
				self.renderSlots( data.slots || [], data.reason || '' );
			} )
			.catch( function ( error ) {
				self.showAlert( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Saat ızgarasını çizer (sabah/öğle/akşam gruplu).
	 *
	 * @param {Array}  slots  Slotlar.
	 * @param {string} reason Boşsa neden mesajı.
	 * @return {void}
	 */
	Wizard.prototype.renderSlots = function ( slots, reason ) {
		var container = this.root.querySelector( '[data-kfr-slots]' );

		if ( ! container ) {
			return;
		}

		if ( ! slots.length ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( reason || I18N.noSlots ) + '</div>';
			return;
		}

		var groups = { morning: [], afternoon: [], evening: [] };

		slots.forEach( function ( slot ) {
			( groups[ slot.period ] || groups.morning ).push( slot );
		} );

		var labels = {
			morning: I18N.morning,
			afternoon: I18N.afternoon,
			evening: I18N.evening
		};

		var self = this;
		var html = '';

		[ 'morning', 'afternoon', 'evening' ].forEach( function ( period ) {
			if ( ! groups[ period ].length ) {
				return;
			}

			html += '<div class="kfr-period"><div class="kfr-period__title">' +
				esc( labels[ period ] ) + '</div><div class="kfr-slots">';

			html += groups[ period ].map( function ( slot ) {
				var classes = [ 'kfr-slot', slot.available ? 'kfr-slot--free' : 'kfr-slot--busy' ];

				if ( slot.time === self.state.time ) {
					classes.push( 'is-selected' );
				}

				var title = slot.available ? I18N.available : I18N.booked;

				return '<button type="button" class="' + classes.join( ' ' ) + '"' +
					' data-kfr-slot data-time="' + esc( slot.time ) + '"' +
					' data-staff="' + esc( slot.staff_id ) + '"' +
					( slot.available ? '' : ' disabled' ) +
					' title="' + esc( title ) + '">' + esc( slot.label ) + '</button>';
			} ).join( '' );

			html += '</div></div>';
		} );

		container.innerHTML = html;
	};

	/**
	 * Saat seçimini işler.
	 *
	 * @param {HTMLElement} button Slot butonu.
	 * @return {void}
	 */
	Wizard.prototype.selectSlot = function ( button ) {
		this.state.time = button.getAttribute( 'data-time' );

		// "Fark etmez" seçildiyse slotun taşıdığı personeli kullan.
		if ( ! this.state.staffId ) {
			var slotStaff = parseInt( button.getAttribute( 'data-staff' ), 10 );

			if ( slotStaff > 0 ) {
				this.state.resolvedStaffId = slotStaff;
			}
		}

		Array.prototype.forEach.call( this.root.querySelectorAll( '[data-kfr-slot]' ), function ( el ) {
			el.classList.remove( 'is-selected' );
		} );

		button.classList.add( 'is-selected' );

		this.hideAlert();
		this.renderMiniSummary();

		var self = this;

		window.setTimeout( function () {
			self.next();
		}, 200 );
	};

	/* ---------------------------------------------------------------------
	 * Form doğrulama
	 * ------------------------------------------------------------------ */

	/**
	 * İletişim formunu doğrular.
	 *
	 * @return {boolean}
	 */
	Wizard.prototype.validateForm = function () {
		var form = this.root.querySelector( '[data-kfr-form]' );

		if ( ! form ) {
			return true;
		}

		var valid = true;
		var self = this;

		var check = function ( name, condition, message ) {
			var field = form.querySelector( '[name="' + name + '"]' );

			if ( ! field ) {
				return;
			}

			if ( condition ) {
				field.classList.remove( 'has-error' );
				self.clearFieldError( name );
				return;
			}

			field.classList.add( 'has-error' );
			self.showFieldError( name, message );

			if ( valid ) {
				field.focus();
			}

			valid = false;
		};

		var value = function ( name ) {
			var field = form.querySelector( '[name="' + name + '"]' );

			return field ? field.value.trim() : '';
		};

		check( 'first_name', value( 'first_name' ).length >= 2, I18N.requiredField );
		check( 'last_name', value( 'last_name' ).length >= 2, I18N.requiredField );

		// Telefon: 10 haneli, 5 ile başlayan cep numarası.
		var phoneDigits = value( 'phone' ).replace( /\D/g, '' ).replace( /^0+/, '' );
		check( 'phone', /^5\d{9}$/.test( phoneDigits ), I18N.invalidPhone );

		var email = value( 'email' );
		var emailRequired = this.ds.requireEmail === '1';

		if ( emailRequired || email ) {
			check( 'email', /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( email ), I18N.invalidEmail );
		}

		if ( this.ds.requireKvkk === '1' ) {
			var kvkk = form.querySelector( '[data-kfr-kvkk]' );
			check( 'kvkk_consent', kvkk && kvkk.checked, I18N.kvkkRequired );
		}

		if ( ! valid ) {
			this.showAlert( I18N.requiredField, 'error' );
		}

		return valid;
	};

	/**
	 * Alan hatasını gösterir.
	 *
	 * @param {string} name    Alan adı.
	 * @param {string} message Mesaj.
	 * @return {void}
	 */
	Wizard.prototype.showFieldError = function ( name, message ) {
		var node = this.root.querySelector( '[data-kfr-error="' + name + '"]' );

		if ( node ) {
			node.textContent = message;
			node.classList.add( 'is-visible' );
		}
	};

	/**
	 * Alan hatasını temizler.
	 *
	 * @param {string} name Alan adı.
	 * @return {void}
	 */
	Wizard.prototype.clearFieldError = function ( name ) {
		var node = this.root.querySelector( '[data-kfr-error="' + name + '"]' );

		if ( node ) {
			node.textContent = '';
			node.classList.remove( 'is-visible' );
		}
	};

	/* ---------------------------------------------------------------------
	 * Özet ve gönderim
	 * ------------------------------------------------------------------ */

	/**
	 * Onay ekranındaki özeti çizer.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderSummary = function () {
		var node = this.$( '[data-kfr-summary]' );

		if ( ! node ) {
			return;
		}

		var form = this.root.querySelector( '[data-kfr-form]' );
		var val = function ( name ) {
			var field = form ? form.querySelector( '[name="' + name + '"]' ) : null;

			return field ? field.value.trim() : '';
		};

		var rows = [];

		if ( this.state.category && this.state.category.name ) {
			rows.push( [ I18N.categoryLabel || 'Kategori', this.state.category.name ] );
		}

		if ( this.state.service ) {
			rows.push( [ I18N.serviceLabel || 'Hizmet', this.state.service.name ] );
		}

		rows.push( [
			I18N.staffLabel || 'Personel',
			( this.state.staff && this.state.staff.name ) || I18N.anyStaff
		] );

		rows.push( [ I18N.dateLabel || 'Tarih', this.formatDate( this.state.date ) ] );
		rows.push( [ I18N.timeLabel || 'Saat', this.state.time ] );

		if ( this.state.service && this.state.service.duration_label ) {
			rows.push( [ I18N.durationLabel || 'Süre', this.state.service.duration_label ] );
		}

		rows.push( [ I18N.nameLabel || 'Ad Soyad', val( 'first_name' ) + ' ' + val( 'last_name' ) ] );
		rows.push( [ I18N.phoneLabel || 'Telefon', val( 'phone' ) ] );

		if ( val( 'email' ) ) {
			rows.push( [ I18N.emailLabel || 'E-Posta', val( 'email' ) ] );
		}

		if ( val( 'note' ) ) {
			rows.push( [ I18N.noteLabel || 'Not', val( 'note' ) ] );
		}

		var html = rows.map( function ( row ) {
			return '<div class="kfr-summary__row">' +
				'<span class="kfr-summary__label">' + esc( row[ 0 ] ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( row[ 1 ] ) + '</span></div>';
		} ).join( '' );

		// Ücret satırı vurgulu gösterilir.
		if ( this.ds.showPrices === '1' && this.state.service && this.state.service.price_label ) {
			html += '<div class="kfr-summary__row kfr-summary__row--total">' +
				'<span class="kfr-summary__label">' + esc( I18N.priceLabel || 'Ücret' ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( this.state.service.price_label ) + '</span></div>';
		}

		html += '<div class="kfr-summary__notice">' +
			esc( I18N.approvalNotice || 'Randevunuz onay bekleyecek, onaylandığında sizinle iletişime geçilecektir.' ) +
			'</div>';

		node.innerHTML = html;
	};

	/**
	 * Randevuyu gönderir.
	 *
	 * @return {void}
	 */
	Wizard.prototype.submit = function () {
		// Çift gönderim koruması.
		if ( this.submitting ) {
			return;
		}

		var form = this.root.querySelector( '[data-kfr-form]' );
		var val = function ( name ) {
			var field = form ? form.querySelector( '[name="' + name + '"]' ) : null;

			return field ? field.value.trim() : '';
		};

		var kvkk = form ? form.querySelector( '[data-kfr-kvkk]' ) : null;

		var payload = {
			service_id: this.state.serviceId,
			staff_id: this.state.staffId || this.state.resolvedStaffId || 0,
			date: this.state.date,
			time: this.state.time,
			first_name: val( 'first_name' ),
			last_name: val( 'last_name' ),
			phone: val( 'phone' ),
			email: val( 'email' ),
			note: val( 'note' ),
			kvkk_consent: kvkk && kvkk.checked ? 1 : 0
		};

		this.submitting = true;

		var button = this.$( '[data-kfr-next]' );

		if ( button ) {
			button.classList.add( 'is-loading' );
			button.disabled = true;
		}

		var self = this;

		request( 'kfr_create_appointment', payload )
			.then( function ( data ) {
				self.renderSuccess( data );
			} )
			.catch( function ( error ) {
				self.submitting = false;

				if ( button ) {
					button.classList.remove( 'is-loading' );
					button.disabled = false;
				}

				// Slot kapılmışsa saat adımına dön ve ızgarayı tazele.
				if ( error.code === 'slot_taken' ) {
					self.state.time = '';
					self.showAlert( error.message || I18N.slotTaken, 'error' );

					var timeIndex = self.steps.indexOf( 'time' );

					if ( timeIndex >= 0 ) {
						self.goTo( timeIndex );
					}

					return;
				}

				// Alan hatalarını forma yansıt.
				if ( error.errors ) {
					Object.keys( error.errors ).forEach( function ( field ) {
						self.showFieldError( field, error.errors[ field ] );
					} );

					var detailsIndex = self.steps.indexOf( 'details' );

					if ( detailsIndex >= 0 ) {
						self.goTo( detailsIndex );
					}
				}

				self.showAlert( error.message || I18N.error, 'error' );
			} );
	};

	/**
	 * Başarı ekranını çizer.
	 *
	 * @param {Object} data Sunucu yanıtı.
	 * @return {void}
	 */
	Wizard.prototype.renderSuccess = function ( data ) {
		var summary = data.summary || {};
		var branch = data.branch || {};

		var message = this.$( '[data-kfr-success-message]' );

		if ( message ) {
			message.textContent = data.message || '';
		}

		var details = this.$( '[data-kfr-success-details]' );

		if ( details ) {
			var html = '';

			if ( summary.reference_code ) {
				html += '<div style="text-align:center"><span class="kfr-reference">' +
					'<span class="kfr-reference__label">' + esc( I18N.referenceLabel || 'Takip Kodu' ) + '</span>' +
					'<span class="kfr-reference__code">' + esc( summary.reference_code ) + '</span>' +
					'</span></div>';
			}

			var rows = [
				[ I18N.serviceLabel || 'Hizmet', summary.service ],
				[ I18N.staffLabel || 'Personel', summary.staff ],
				[ I18N.dateLabel || 'Tarih', summary.date_label ],
				[ I18N.timeLabel || 'Saat', summary.time ],
				[ I18N.durationLabel || 'Süre', summary.duration ],
				[ I18N.priceLabel || 'Ücret', summary.price ],
				[ I18N.statusLabel || 'Durum', summary.status_label ]
			].filter( function ( row ) {
				return row[ 1 ];
			} );

			html += '<div class="kfr-summary">' + rows.map( function ( row ) {
				return '<div class="kfr-summary__row">' +
					'<span class="kfr-summary__label">' + esc( row[ 0 ] ) + '</span>' +
					'<span class="kfr-summary__value">' + esc( row[ 1 ] ) + '</span></div>';
			} ).join( '' ) + '</div>';

			details.innerHTML = html;
		}

		var contact = this.$( '[data-kfr-success-contact]' );

		if ( contact ) {
			var links = '';

			if ( branch.phone ) {
				links += '<a class="kfr-btn kfr-btn--outline" href="tel:' +
					esc( branch.phone.replace( /\s/g, '' ) ) + '">☎ ' + esc( branch.phone ) + '</a>';
			}

			if ( branch.whatsapp ) {
				links += '<a class="kfr-btn kfr-btn--outline" href="' + esc( branch.whatsapp ) +
					'" target="_blank" rel="noopener">WhatsApp</a>';
			}

			contact.innerHTML = links;
		}

		// Başarı bölümünü göster, diğer her şeyi gizle.
		Array.prototype.forEach.call( this.root.querySelectorAll( '[data-kfr-step]' ), function ( section ) {
			section.hidden = section.getAttribute( 'data-kfr-step' ) !== 'success';
		} );

		var footer = this.$( '[data-kfr-footer]' );

		if ( footer ) {
			footer.hidden = true;
		}

		var bar = this.$( '[data-kfr-progress-bar]' );

		if ( bar ) {
			bar.style.width = '100%';
		}

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el ) {
				el.classList.remove( 'is-active' );
				el.classList.add( 'is-done' );
			}
		);

		this.hideAlert();
		this.root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	};

	/* ---------------------------------------------------------------------
	 * Arayüz yardımcıları
	 * ------------------------------------------------------------------ */

	/**
	 * Yükleniyor katmanını açar/kapatır.
	 *
	 * @param {boolean} loading Durum.
	 * @return {void}
	 */
	Wizard.prototype.setLoading = function ( loading ) {
		var loader = this.$( '[data-kfr-loader]' );

		if ( loader ) {
			loader.hidden = ! loading;
		}
	};

	/**
	 * Uyarı mesajı gösterir.
	 *
	 * @param {string} message Mesaj.
	 * @param {string} type    error|info|success.
	 * @return {void}
	 */
	Wizard.prototype.showAlert = function ( message, type ) {
		var alert = this.$( '[data-kfr-alert]' );

		if ( ! alert || ! message ) {
			return;
		}

		alert.className = 'kfr-alert kfr-alert--' + ( type || 'info' );
		alert.textContent = message;
		alert.hidden = false;
	};

	/**
	 * Uyarıyı gizler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.hideAlert = function () {
		var alert = this.$( '[data-kfr-alert]' );

		if ( alert ) {
			alert.hidden = true;
			alert.textContent = '';
		}
	};

	/**
	 * İskelet yükleme kartları üretir.
	 *
	 * @param {number} count Adet.
	 * @return {string}
	 */
	Wizard.prototype.skeleton = function ( count ) {
		var html = '';

		for ( var i = 0; i < count; i++ ) {
			html += '<div class="kfr-skeleton"></div>';
		}

		return html;
	};

	/**
	 * Y-m-d tarihini okunabilir biçime çevirir.
	 *
	 * @param {string} iso Tarih.
	 * @return {string}
	 */
	Wizard.prototype.formatDate = function ( iso ) {
		if ( ! iso ) {
			return '';
		}

		var parts = iso.split( '-' );
		var months = ( CFG.calendar && CFG.calendar.months ) || [];
		var monthIndex = parseInt( parts[ 1 ], 10 ) - 1;

		return parseInt( parts[ 2 ], 10 ) + ' ' + ( months[ monthIndex ] || '' ) + ' ' + parts[ 0 ];
	};

	/* =====================================================================
	 * Başlatma
	 * ================================================================== */

	/**
	 * Sayfadaki tüm sihirbazları başlatır.
	 *
	 * @return {void}
	 */
	function init() {
		Array.prototype.forEach.call(
			document.querySelectorAll( '[data-kfr-wizard]' ),
			function ( root ) {
				if ( root.dataset.kfrInitialized === '1' ) {
					return;
				}

				root.dataset.kfrInitialized = '1';
				new Wizard( root );
			}
		);
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	// Elementor düzenleyicisinde widget yeniden çizildiğinde tekrar başlat.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction(
				'frontend/element_ready/kuafor_randevu.default',
				init
			);
		}
	} );
} )();
