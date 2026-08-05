/**
 * Kuaför Randevu — Randevu sihirbazı (çoklu hizmet / sepet)
 *
 * Bağımlılıksız durum makinesi. Akış:
 *   Kategori → Hizmetler (çoklu seçim + sepet) → Personel ataması
 *   → Tarih → Saat → Bilgiler → Onay
 *
 * Sepetteki hizmetler arka arkaya uygulanır; her hizmetin kendi
 * personeli olabilir. Toplam süre ve ücret istemcide gösterilir ancak
 * bağlayıcı hesap her zaman sunucuda yapılır.
 */
( function () {
	'use strict';

	var CFG = window.KFR_WIZARD || {};
	var I18N = CFG.i18n || {};

	/* =====================================================================
	 * Yardımcılar
	 * ================================================================== */

	/**
	 * HTML kaçışlama (XSS koruması).
	 *
	 * @param {*} value Değer.
	 * @return {string}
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
	 * Nesneyi form-urlencoded biçimine çevirir (iç içe dizi destekli).
	 *
	 * @param {Object} data   Veri.
	 * @param {string} prefix İç kullanım.
	 * @return {string}
	 */
	function toQuery( data, prefix ) {
		var parts = [];

		Object.keys( data ).forEach( function ( key ) {
			var value = data[ key ];

			if ( value === undefined || value === null ) {
				return;
			}

			var name = prefix ? prefix + '[' + key + ']' : key;

			if ( typeof value === 'object' ) {
				var nested = toQuery( value, name );

				if ( nested ) {
					parts.push( nested );
				}

				return;
			}

			parts.push( encodeURIComponent( name ) + '=' + encodeURIComponent( value ) );
		} );

		return parts.join( '&' );
	}

	/**
	 * AJAX isteği gönderir.
	 *
	 * @param {string} action AJAX eylemi.
	 * @param {Object} data   Ek veri.
	 * @return {Promise<Object>}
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
				if ( error instanceof TypeError ) {
					throw { code: 'network', message: I18N.networkError };
				}

				throw error;
			} );
	}

	/**
	 * Tarihi Y-m-d biçimine çevirir (yerel saat).
	 *
	 * @param {Date} date Tarih.
	 * @return {string}
	 */
	function toISODate( date ) {
		return date.getFullYear() + '-' +
			String( date.getMonth() + 1 ).padStart( 2, '0' ) + '-' +
			String( date.getDate() ).padStart( 2, '0' );
	}

	/**
	 * Türk cep telefonu maskesi (0532 123 45 67).
	 *
	 * @param {string} value Ham girdi.
	 * @return {string}
	 */
	function maskPhone( value ) {
		var digits = String( value ).replace( /\D/g, '' );

		if ( digits.indexOf( '90' ) === 0 && digits.length > 10 ) {
			digits = digits.substring( 2 );
		}

		digits = digits.replace( /^0+/, '' ).substring( 0, 10 );

		if ( ! digits ) {
			return '';
		}

		var out = '0' + digits.substring( 0, 3 );

		if ( digits.length > 3 ) { out += ' ' + digits.substring( 3, 6 ); }
		if ( digits.length > 6 ) { out += ' ' + digits.substring( 6, 8 ); }
		if ( digits.length > 8 ) { out += ' ' + digits.substring( 8, 10 ); }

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

		this.steps = Array.prototype.map.call(
			root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el ) {
				return el.getAttribute( 'data-kfr-step-indicator' );
			}
		);

		this.index = 0;
		this.submitting = false;
		this.maxItems = parseInt( this.ds.maxItems, 10 ) || 8;

		this.state = {
			categoryId: parseInt( this.ds.preselectCategory, 10 ) || 0,
			cart: [],
			date: '',
			time: '',
			summary: null
		};

		this.calendar = { cursor: null, availability: {}, loadedMonth: '' };
		this.cache = { dom: {}, services: {} };

		this.bootstrap = this.readBootstrap();
		this.bindEvents();
		this.applyPreselection();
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
	 * Kısa koddaki ön seçili hizmeti sepete ekler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.applyPreselection = function () {
		var preselectService = parseInt( this.ds.preselectService, 10 ) || 0;

		if ( ! preselectService ) {
			return;
		}

		var service = ( this.bootstrap.services || [] ).find( function ( item ) {
			return item.id === preselectService;
		} );

		if ( service ) {
			this.addToCart( service, parseInt( this.ds.preselectStaff, 10 ) || 0 );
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
	 * Olay dinleyicilerini bağlar (delegasyon).
	 *
	 * @return {void}
	 */
	Wizard.prototype.bindEvents = function () {
		var self = this;

		this.root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			var category = target.closest( '[data-kfr-category]' );
			if ( category ) {
				event.preventDefault();
				self.selectCategory( category );
				return;
			}

			var pick = target.closest( '[data-kfr-pick]' );
			if ( pick ) {
				event.preventDefault();
				self.togglePick( pick );
				return;
			}

			var remove = target.closest( '[data-kfr-cart-remove]' );
			if ( remove ) {
				event.preventDefault();
				self.removeFromCart( parseInt( remove.getAttribute( 'data-kfr-cart-remove' ), 10 ) );
				return;
			}

			if ( target.closest( '[data-kfr-change-category]' ) ) {
				event.preventDefault();
				self.goToStep( 'category' );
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

		// Personel ataması değişince tarih/saat sıfırlanır.
		this.root.addEventListener( 'change', function ( event ) {
			var select = event.target.closest( '[data-kfr-assign]' );

			if ( ! select ) {
				return;
			}

			var index = parseInt( select.getAttribute( 'data-kfr-assign' ), 10 );

			if ( self.state.cart[ index ] ) {
				self.state.cart[ index ].staffId = parseInt( select.value, 10 ) || 0;
				self.state.date = '';
				self.state.time = '';
				self.calendar.loadedMonth = '';
			}
		} );

		var phone = this.root.querySelector( '[data-kfr-phone]' );

		if ( phone ) {
			phone.addEventListener( 'input', function () {
				var pos = this.selectionStart;
				var before = this.value.length;

				this.value = maskPhone( this.value );
				this.selectionStart = this.selectionEnd =
					Math.max( 0, pos + ( this.value.length - before ) );
			} );
		}

		this.root.addEventListener( 'input', function ( event ) {
			if ( event.target.matches( '.kfr-input' ) ) {
				event.target.classList.remove( 'kfr-input--error' );
				self.clearFieldError( event.target.name );
			}
		} );

		this.root.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' && event.target.matches( '.kfr-input:not(textarea)' ) ) {
				event.preventDefault();
				self.next();
			}
		} );

		// Hizmet vitrininden gelen "sepete ekle" olayı.
		this.root.addEventListener( 'kfr:add-service', function ( event ) {
			var serviceId = event.detail && event.detail.serviceId;

			if ( serviceId ) {
				self.addServiceById( serviceId );
			}
		} );
	};

	/* ---------------------------------------------------------------------
	 * Sepet
	 * ------------------------------------------------------------------ */

	/**
	 * Hizmeti sepete ekler.
	 *
	 * @param {Object} service  Hizmet verisi.
	 * @param {number} staffId  Personel kimliği (0 = fark etmez).
	 * @return {boolean} Eklendi mi?
	 */
	Wizard.prototype.addToCart = function ( service, staffId ) {
		if ( this.inCart( service.id ) ) {
			return false;
		}

		if ( this.state.cart.length >= this.maxItems ) {
			this.showAlert(
				( I18N.maxItems || 'Tek randevuda en fazla %d hizmet seçebilirsiniz.' )
					.replace( '%d', this.maxItems ),
				'error'
			);
			return false;
		}

		this.state.cart.push( {
			serviceId: service.id,
			staffId: staffId || 0,
			name: service.name,
			duration: service.duration,
			durationLabel: service.duration_label,
			price: service.price,
			priceLabel: service.price_label,
			image: service.image || ''
		} );

		this.cache.services[ service.id ] = service;

		// Sepet değişti: tarih ve saat seçimi geçersizleşir.
		this.state.date = '';
		this.state.time = '';
		this.calendar.loadedMonth = '';
		this.state.summary = null;

		this.renderCart();
		return true;
	};

	/**
	 * Kimliğe göre hizmet ekler (vitrin butonundan gelen istek).
	 *
	 * @param {number} serviceId Hizmet kimliği.
	 * @return {void}
	 */
	Wizard.prototype.addServiceById = function ( serviceId ) {
		var self = this;
		var cached = this.cache.services[ serviceId ];

		if ( cached ) {
			if ( this.addToCart( cached, 0 ) ) {
				this.goToStep( 'services' );
			}

			return;
		}

		// Hizmet henüz yüklenmediyse sunucudan çek.
		this.setLoading( true );

		request( 'kfr_get_services', { category_id: 0 } )
			.then( function ( data ) {
				var match = ( data.services || [] ).find( function ( item ) {
					return item.id === serviceId;
				} );

				if ( match && self.addToCart( match, 0 ) ) {
					self.goToStep( 'services' );
				}
			} )
			.catch( function () {
				self.showAlert( I18N.error, 'error' );
			} )
			.finally( function () {
				self.setLoading( false );
			} );
	};

	/**
	 * Hizmetin sepette olup olmadığını bildirir.
	 *
	 * @param {number} serviceId Hizmet kimliği.
	 * @return {boolean}
	 */
	Wizard.prototype.inCart = function ( serviceId ) {
		return this.state.cart.some( function ( item ) {
			return item.serviceId === serviceId;
		} );
	};

	/**
	 * Hizmeti sepetten çıkarır.
	 *
	 * @param {number} serviceId Hizmet kimliği.
	 * @return {void}
	 */
	Wizard.prototype.removeFromCart = function ( serviceId ) {
		this.state.cart = this.state.cart.filter( function ( item ) {
			return item.serviceId !== serviceId;
		} );

		this.state.date = '';
		this.state.time = '';
		this.calendar.loadedMonth = '';
		this.state.summary = null;

		this.renderCart();
		this.syncPickStates();
	};

	/**
	 * Hizmet satırına tıklandığında sepete ekler/çıkarır.
	 *
	 * @param {HTMLElement} node Satır öğesi.
	 * @return {void}
	 */
	Wizard.prototype.togglePick = function ( node ) {
		var serviceId = parseInt( node.getAttribute( 'data-kfr-pick' ), 10 );

		if ( this.inCart( serviceId ) ) {
			this.removeFromCart( serviceId );
			this.hideAlert();
			return;
		}

		var payload = {};

		try {
			payload = JSON.parse( node.getAttribute( 'data-payload' ) || '{}' );
		} catch ( e ) {
			return;
		}

		if ( this.addToCart( payload, 0 ) ) {
			this.hideAlert();
		}

		this.syncPickStates();
	};

	/**
	 * Listedeki seçili durumlarını sepete göre günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.syncPickStates = function () {
		var self = this;

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-pick]' ),
			function ( node ) {
				var id = parseInt( node.getAttribute( 'data-kfr-pick' ), 10 );
				var selected = self.inCart( id );

				node.classList.toggle( 'kfr-pick--selected', selected );
				node.setAttribute( 'aria-pressed', selected ? 'true' : 'false' );
			}
		);
	};

	/**
	 * Sepeti çizer ve toplamları günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.renderCart = function () {
		var list = this.$( '[data-kfr-cart-list]' );
		var count = this.$( '[data-kfr-cart-count]' );
		var footer = this.$( '[data-kfr-cart-footer]' );

		if ( ! list ) {
			return;
		}

		if ( count ) {
			count.textContent = this.state.cart.length;
		}

		if ( ! this.state.cart.length ) {
			list.innerHTML = '<p class="kfr-cart__empty">' +
				esc( I18N.cartEmpty || 'Henüz hizmet seçmediniz.' ) + '</p>';

			if ( footer ) {
				footer.hidden = true;
			}

			this.renderMiniSummary();
			return;
		}

		var showPrices = this.ds.showPrices === '1';
		var totalMinutes = 0;
		var totalPrice = 0;

		list.innerHTML = this.state.cart.map( function ( item ) {
			totalMinutes += item.duration;
			totalPrice += item.price;

			var price = showPrices
				? '<span class="kfr-cart__item-price">' + esc( item.priceLabel ) + '</span>'
				: '';

			return '<div class="kfr-cart__item">' +
				'<span class="kfr-cart__item-name">' + esc( item.name ) + '</span>' +
				'<span class="kfr-cart__item-meta">' + esc( item.durationLabel ) + '</span>' +
				price +
				'<button type="button" class="kfr-cart__remove" data-kfr-cart-remove="' + esc( item.serviceId ) +
				'" aria-label="' + esc( I18N.remove || 'Kaldır' ) + '">&times;</button>' +
				'</div>';
		} ).join( '' );

		if ( footer ) {
			footer.hidden = false;

			var duration = this.$( '[data-kfr-cart-duration]' );
			var priceNode = this.$( '[data-kfr-cart-price]' );

			if ( duration ) {
				duration.textContent = this.formatDuration( totalMinutes );
			}

			if ( priceNode ) {
				priceNode.textContent = showPrices ? this.formatPrice( totalPrice ) : '';
			}
		}

		this.renderMiniSummary();
	};

	/**
	 * Dakikayı okunabilir süreye çevirir.
	 *
	 * @param {number} minutes Dakika.
	 * @return {string}
	 */
	Wizard.prototype.formatDuration = function ( minutes ) {
		if ( minutes <= 0 ) {
			return '—';
		}

		var hours = Math.floor( minutes / 60 );
		var rest = minutes % 60;

		if ( ! hours ) {
			return rest + ' ' + ( I18N.minutesShort || 'dk' );
		}

		if ( ! rest ) {
			return hours + ' ' + ( I18N.hoursShort || 'sa' );
		}

		return hours + ' ' + ( I18N.hoursShort || 'sa' ) + ' ' + rest + ' ' + ( I18N.minutesShort || 'dk' );
	};

	/**
	 * Tutarı para birimiyle biçimler.
	 *
	 * @param {number} amount Tutar.
	 * @return {string}
	 */
	Wizard.prototype.formatPrice = function ( amount ) {
		var rounded = Math.round( amount * 100 ) / 100;
		var text = ( rounded % 1 === 0 ) ? String( rounded ) : rounded.toFixed( 2 ).replace( '.', ',' );

		return text + ' ' + ( I18N.currency || '₺' );
	};

	/* ---------------------------------------------------------------------
	 * Adım yönetimi
	 * ------------------------------------------------------------------ */

	/**
	 * Adım anahtarına göre geçiş yapar.
	 *
	 * @param {string} key Adım anahtarı.
	 * @return {void}
	 */
	Wizard.prototype.goToStep = function ( key ) {
		var index = this.steps.indexOf( key );

		if ( index >= 0 ) {
			this.goTo( index );
		}
	};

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

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step]' ),
			function ( section ) {
				section.hidden = section.getAttribute( 'data-kfr-step' ) !== key;
			}
		);

		this.updateIndicators();
		this.updateFooter();
		this.hideAlert();
		this.onEnterStep( key );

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

			case 'services':
				this.loadServices();
				this.renderCart();
				break;

			case 'staff':
				this.loadAssignments();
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
	 * Sonraki adıma geçer.
	 *
	 * @return {void}
	 */
	Wizard.prototype.next = function () {
		var key = this.steps[ this.index ];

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
				if ( ! this.state.categoryId && ! this.state.cart.length ) {
					this.showAlert( I18N.selectCategory || I18N.noCategories, 'info' );
					return false;
				}
				return true;

			case 'services':
				if ( ! this.state.cart.length ) {
					this.showAlert( I18N.cartRequired || 'Lütfen en az bir hizmet seçiniz.', 'info' );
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
	 * Adım göstergelerini ve ilerleme çubuğunu günceller.
	 *
	 * @return {void}
	 */
	Wizard.prototype.updateIndicators = function () {
		var self = this;

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el, i ) {
				el.classList.toggle( 'kfr-steps__item--active', i === self.index );
				el.classList.toggle( 'kfr-steps__item--done', i < self.index );
			}
		);

		var percent = this.steps.length > 1
			? Math.round( ( this.index / ( this.steps.length - 1 ) ) * 100 )
			: 0;

		var bar = this.$( '[data-kfr-progress-bar]' );

		if ( bar ) {
			bar.style.setProperty( '--kfr-progress', percent + '%' );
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
		var label = this.$( '[data-kfr-next-label]' );
		var footer = this.$( '[data-kfr-footer]' );

		if ( prev ) {
			prev.classList.toggle( 'kfr-invisible', this.index === 0 );
		}

		if ( label ) {
			label.textContent = key === 'confirm'
				? ( I18N.createAppointment || 'Randevu Oluştur' )
				: ( I18N.continueLabel || 'Devam Et' );
		}

		if ( footer ) {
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

		if ( this.state.cart.length ) {
			parts.push(
				this.state.cart.length + ' ' + ( I18N.serviceCount || 'hizmet' )
			);
		}

		if ( this.state.date ) {
			parts.push( this.formatDate( this.state.date ) );
		}

		if ( this.state.time ) {
			parts.push( this.state.time );
		}

		node.textContent = parts.join( ' · ' );
	};

	/* ---------------------------------------------------------------------
	 * Kategori ve hizmetler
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

		( this.bootstrap.services || [] ).forEach( function ( service ) {
			this.cache.services[ service.id ] = service;
		}, this );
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
				: '<span class="kfr-tile__placeholder">' + esc( category.name.charAt( 0 ) ) + '</span>';

			var count = category.service_count
				? '<span class="kfr-badge">' + esc( category.service_count ) + ' ' +
					esc( I18N.serviceCount || 'hizmet' ) + '</span>'
				: '';

			return '<button type="button" class="kfr-tile' +
				( self.state.categoryId === category.id ? ' kfr-tile--selected' : '' ) +
				'" data-kfr-category="' + esc( category.id ) + '" aria-pressed="false">' +
				'<span class="kfr-tile__media">' + media + '</span>' +
				'<span class="kfr-tile__body">' +
				'<span class="kfr-tile__name">' + esc( category.name ) + '</span>' +
				'<span class="kfr-tile__meta">' + count + '</span>' +
				'</span></button>';
		} ).join( '' );
	};

	/**
	 * Kategori seçimini işler.
	 *
	 * @param {HTMLElement} node Kart.
	 * @return {void}
	 */
	Wizard.prototype.selectCategory = function ( node ) {
		var id = parseInt( node.getAttribute( 'data-kfr-category' ), 10 );

		this.state.categoryId = id;

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-category]' ),
			function ( el ) {
				el.classList.toggle(
					'kfr-tile--selected',
					parseInt( el.getAttribute( 'data-kfr-category' ), 10 ) === id
				);
			}
		);

		this.hideAlert();

		var self = this;

		window.setTimeout( function () {
			self.goToStep( 'services' );
		}, 180 );
	};

	/**
	 * Seçili kategorinin hizmetlerini yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadServices = function () {
		var self = this;
		var container = this.root.querySelector( '[data-kfr-services]' );

		if ( ! container ) {
			return;
		}

		// Kategori adımı yoksa ve ön yükleme varsa isteği atla.
		if ( ! this.state.categoryId && ( this.bootstrap.services || [] ).length ) {
			this.renderServices( this.bootstrap.services );
			return;
		}

		if ( ! this.state.categoryId ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( I18N.noServices ) + '</div>';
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
	 * Hizmet seçim satırlarını çizer.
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

		services.forEach( function ( service ) {
			self.cache.services[ service.id ] = service;
		} );

		container.innerHTML = services.map( function ( service ) {
			var thumb = service.image
				? '<span class="kfr-pick__thumb"><img src="' + esc( service.image ) +
					'" alt="" loading="lazy"></span>'
				: '<span class="kfr-pick__thumb">' + esc( service.name.charAt( 0 ) ) + '</span>';

			var meta = '<span class="kfr-badge">' + esc( service.duration_label ) + '</span>';

			if ( showPrices ) {
				if ( service.on_sale ) {
					meta += '<span class="kfr-badge kfr-badge--old">' +
						esc( service.base_price ) + '</span>';
				}

				meta += '<span class="kfr-badge kfr-badge--price">' +
					esc( service.price_label ) + '</span>';
			}

			var desc = service.description
				? '<span class="kfr-pick__desc">' + esc( service.description ) + '</span>'
				: '';

			return '<button type="button" class="kfr-pick' +
				( self.inCart( service.id ) ? ' kfr-pick--selected' : '' ) +
				'" data-kfr-pick="' + esc( service.id ) +
				'" data-payload="' + esc( JSON.stringify( service ) ) + '" aria-pressed="false">' +
				'<span class="kfr-pick__check" aria-hidden="true"></span>' +
				thumb +
				'<span class="kfr-pick__info">' +
				'<span class="kfr-pick__name">' + esc( service.name ) + '</span>' + desc +
				'<span class="kfr-pick__meta">' + meta + '</span>' +
				'</span></button>';
		} ).join( '' );

		// Kategori adımı varsa "başka kategoriden ekle" butonu gösterilir.
		var changeBtn = this.$( '[data-kfr-change-category]' );

		if ( changeBtn ) {
			changeBtn.hidden = this.steps.indexOf( 'category' ) === -1;
		}
	};

	/* ---------------------------------------------------------------------
	 * Personel ataması
	 * ------------------------------------------------------------------ */

	/**
	 * Sepet kalemleri için personel seçim satırlarını yükler.
	 *
	 * @return {void}
	 */
	Wizard.prototype.loadAssignments = function () {
		var self = this;
		var container = this.root.querySelector( '[data-kfr-assignments]' );

		if ( ! container ) {
			return;
		}

		this.setLoading( true );
		container.innerHTML = this.skeleton( this.state.cart.length || 2 );

		request( 'kfr_cart_validate', { items: this.cartPayload() } )
			.then( function ( data ) {
				self.state.summary = data.summary;
				self.renderAssignments( data.options || [] );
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
	 * Personel seçim satırlarını çizer.
	 *
	 * @param {Array} options Kalem başına personel seçenekleri.
	 * @return {void}
	 */
	Wizard.prototype.renderAssignments = function ( options ) {
		var container = this.root.querySelector( '[data-kfr-assignments]' );

		if ( ! container ) {
			return;
		}

		if ( ! options.length ) {
			container.innerHTML = '<div class="kfr-empty">' + esc( I18N.noStaff ) + '</div>';
			return;
		}

		var self = this;

		container.innerHTML = options.map( function ( option, index ) {
			var current = self.state.cart[ index ] ? self.state.cart[ index ].staffId : 0;

			var choices = '<option value="0">' + esc( I18N.anyStaff ) + '</option>';

			option.staff.forEach( function ( member ) {
				var label = member.name + ( member.title ? ' — ' + member.title : '' );

				choices += '<option value="' + esc( member.id ) + '"' +
					( current === member.id ? ' selected' : '' ) + '>' +
					esc( label ) + '</option>';
			} );

			return '<div class="kfr-assign">' +
				'<span class="kfr-assign__name">' + esc( option.name ) +
				'<span class="kfr-assign__meta">' + esc( self.formatDuration( option.duration ) ) + '</span>' +
				'</span>' +
				'<select class="kfr-input kfr-select kfr-assign__select" data-kfr-assign="' + index + '"' +
				' aria-label="' + esc( option.name ) + '">' + choices + '</select>' +
				'</div>';
		} ).join( '' );
	};

	/**
	 * Sepeti sunucuya gönderilecek biçime çevirir.
	 *
	 * @return {Object} items[0][service_id] biçiminde iç içe nesne.
	 */
	Wizard.prototype.cartPayload = function () {
		var payload = {};

		this.state.cart.forEach( function ( item, index ) {
			payload[ index ] = {
				service_id: item.serviceId,
				staff_id: item.staffId || 0
			};
		} );

		return payload;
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

			this.calendar.cursor = new Date(
				parseInt( parts[ 0 ], 10 ),
				parseInt( parts[ 1 ], 10 ) - 1,
				1
			);
		}

		var hint = this.$( '[data-kfr-date-hint]' );

		if ( hint && this.state.summary ) {
			hint.textContent = ( I18N.totalDurationHint || 'Toplam süre: %s' )
				.replace( '%s', this.state.summary.total_duration_label );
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

		request( 'kfr_cart_dates', { items: this.cartPayload(), month: month } )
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
	 * Takvim başlığını ve gezinme butonlarını günceller.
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

		var offset = ( first.getDay() - weekStart + 7 ) % 7;
		var today = toISODate( new Date() );
		var html = '';

		for ( var i = 0; i < offset; i++ ) {
			html += '<span class="kfr-day kfr-day--empty"></span>';
		}

		for ( var day = 1; day <= daysInMonth; day++ ) {
			var iso = year + '-' + String( month + 1 ).padStart( 2, '0' ) +
				'-' + String( day ).padStart( 2, '0' );

			var available = this.calendar.availability[ iso ] === true;
			var classes = [ 'kfr-day', available ? 'kfr-day--available' : 'kfr-day--disabled' ];

			if ( iso === today ) {
				classes.push( 'kfr-day--today' );
			}

			if ( iso === this.state.date ) {
				classes.push( 'kfr-day--selected' );
			}

			html += '<button type="button" class="' + classes.join( ' ' ) +
				'" data-kfr-date="' + iso + '"' + ( available ? '' : ' disabled' ) +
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

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-date]' ),
			function ( el ) {
				el.classList.toggle(
					'kfr-day--selected',
					el.getAttribute( 'data-kfr-date' ) === date
				);
			}
		);

		this.hideAlert();
		this.renderMiniSummary();

		var self = this;

		window.setTimeout( function () {
			self.next();
		}, 180 );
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

		var hint = this.$( '[data-kfr-time-hint]' );

		if ( hint && this.state.summary ) {
			hint.textContent = ( I18N.blockHint || 'Seçtiğiniz hizmetler toplam %s sürecektir.' )
				.replace( '%s', this.state.summary.total_duration_label );
		}

		this.setLoading( true );
		container.innerHTML = '';

		request( 'kfr_cart_slots', { items: this.cartPayload(), date: this.state.date } )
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

		var hasFree = slots.some( function ( slot ) {
			return slot.available;
		} );

		if ( ! slots.length || ! hasFree ) {
			container.innerHTML = '<div class="kfr-empty">' +
				esc( reason || I18N.noSlots ) + '</div>';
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
					classes.push( 'kfr-slot--selected' );
				}

				var end = slot.end
					? '<span class="kfr-slot__end">→ ' + esc( slot.end ) + '</span>'
					: '';

				return '<button type="button" class="' + classes.join( ' ' ) + '"' +
					' data-kfr-slot data-time="' + esc( slot.time ) + '"' +
					( slot.available ? '' : ' disabled' ) +
					' title="' + esc( slot.available ? I18N.available : I18N.booked ) + '">' +
					esc( slot.label ) + end + '</button>';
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

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-slot]' ),
			function ( el ) {
				el.classList.remove( 'kfr-slot--selected' );
			}
		);

		button.classList.add( 'kfr-slot--selected' );

		this.hideAlert();
		this.renderMiniSummary();

		var self = this;

		window.setTimeout( function () {
			self.next();
		}, 180 );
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

		var value = function ( name ) {
			var field = form.querySelector( '[name="' + name + '"]' );

			return field ? field.value.trim() : '';
		};

		var check = function ( name, condition, message ) {
			var field = form.querySelector( '[name="' + name + '"]' );

			if ( ! field ) {
				return;
			}

			if ( condition ) {
				field.classList.remove( 'kfr-input--error' );
				self.clearFieldError( name );
				return;
			}

			field.classList.add( 'kfr-input--error' );
			self.showFieldError( name, message );

			if ( valid ) {
				field.focus();
			}

			valid = false;
		};

		check( 'first_name', value( 'first_name' ).length >= 2, I18N.requiredField );
		check( 'last_name', value( 'last_name' ).length >= 2, I18N.requiredField );

		var phoneDigits = value( 'phone' ).replace( /\D/g, '' ).replace( /^0+/, '' );
		check( 'phone', /^5\d{9}$/.test( phoneDigits ), I18N.invalidPhone );

		var email = value( 'email' );

		if ( this.ds.requireEmail === '1' || email ) {
			check( 'email', /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( email ), I18N.invalidEmail );
		}

		if ( this.ds.requireKvkk === '1' ) {
			var kvkk = form.querySelector( '[data-kfr-kvkk]' );
			check( 'kvkk_consent', !! ( kvkk && kvkk.checked ), I18N.kvkkRequired );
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
			node.classList.add( 'kfr-field__error--visible' );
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
			node.classList.remove( 'kfr-field__error--visible' );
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

		var showPrices = this.ds.showPrices === '1';
		var html = '';

		// Hizmet kalemleri.
		html += '<div class="kfr-summary__section">' +
			esc( I18N.servicesLabel || 'Hizmetler' ) + '</div>';

		var totalMinutes = 0;
		var totalPrice = 0;
		var self = this;

		this.state.cart.forEach( function ( item ) {
			totalMinutes += item.duration;
			totalPrice += item.price;

			var staffName = I18N.anyStaff;

			if ( item.staffId ) {
				var select = self.root.querySelector( '[data-kfr-assign]' );
				var option = self.root.querySelector(
					'[data-kfr-assign] option[value="' + item.staffId + '"]'
				);

				if ( option ) {
					staffName = option.textContent;
				}

				void select;
			}

			html += '<div class="kfr-summary__row">' +
				'<span class="kfr-summary__label">' + esc( item.name ) +
				'<br><small>' + esc( staffName ) + '</small></span>' +
				'<span class="kfr-summary__value">' + esc( item.durationLabel ) +
				( showPrices ? '<br>' + esc( item.priceLabel ) : '' ) +
				'</span></div>';
		} );

		// Randevu bilgileri.
		html += '<div class="kfr-summary__section">' +
			esc( I18N.appointmentLabel || 'Randevu' ) + '</div>';

		var rows = [
			[ I18N.dateLabel || 'Tarih', this.formatDate( this.state.date ) ],
			[ I18N.timeLabel || 'Saat', this.state.time ],
			[ I18N.durationLabel || 'Toplam Süre', this.formatDuration( totalMinutes ) ],
			[ I18N.nameLabel || 'Ad Soyad', val( 'first_name' ) + ' ' + val( 'last_name' ) ],
			[ I18N.phoneLabel || 'Telefon', val( 'phone' ) ]
		];

		if ( val( 'email' ) ) {
			rows.push( [ I18N.emailLabel || 'E-Posta', val( 'email' ) ] );
		}

		if ( val( 'note' ) ) {
			rows.push( [ I18N.noteLabel || 'Not', val( 'note' ) ] );
		}

		html += rows.map( function ( row ) {
			return '<div class="kfr-summary__row">' +
				'<span class="kfr-summary__label">' + esc( row[ 0 ] ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( row[ 1 ] ) + '</span></div>';
		} ).join( '' );

		if ( showPrices ) {
			html += '<div class="kfr-summary__row kfr-summary__row--total">' +
				'<span class="kfr-summary__label">' + esc( I18N.priceLabel || 'Toplam Ücret' ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( this.formatPrice( totalPrice ) ) +
				'</span></div>';
		}

		html += '<div class="kfr-summary__notice">' +
			esc( I18N.approvalNotice || '' ) + '</div>';

		node.innerHTML = html;
	};

	/**
	 * Randevuyu gönderir.
	 *
	 * @return {void}
	 */
	Wizard.prototype.submit = function () {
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
			items: this.cartPayload(),
			date: this.state.date,
			time: this.state.time,
			first_name: val( 'first_name' ),
			last_name: val( 'last_name' ),
			phone: val( 'phone' ),
			email: val( 'email' ),
			note: val( 'note' ),
			kvkk_consent: ( kvkk && kvkk.checked ) ? 1 : 0
		};

		this.submitting = true;

		var button = this.$( '[data-kfr-next]' );

		if ( button ) {
			button.classList.add( 'kfr-btn--loading' );
			button.disabled = true;
		}

		var self = this;

		request( 'kfr_cart_create', payload )
			.then( function ( data ) {
				self.renderSuccess( data );
			} )
			.catch( function ( error ) {
				self.submitting = false;

				if ( button ) {
					button.classList.remove( 'kfr-btn--loading' );
					button.disabled = false;
				}

				// Slot kapılmışsa saat adımına dön ve ızgarayı tazele.
				if ( error.code === 'slot_taken' ) {
					self.state.time = '';
					self.showAlert( error.message || I18N.slotTaken, 'error' );
					self.goToStep( 'time' );
					return;
				}

				if ( error.errors ) {
					Object.keys( error.errors ).forEach( function ( field ) {
						self.showFieldError( field, error.errors[ field ] );
					} );

					self.goToStep( 'details' );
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
				html += '<div class="kfr-text-center"><span class="kfr-reference">' +
					'<span class="kfr-reference__label">' +
					esc( I18N.referenceLabel || 'Takip Kodu' ) + '</span>' +
					'<span class="kfr-reference__code">' + esc( summary.reference_code ) + '</span>' +
					'</span></div>';
			}

			html += '<div class="kfr-summary">';

			html += '<div class="kfr-summary__row">' +
				'<span class="kfr-summary__label">' + esc( I18N.dateLabel || 'Tarih' ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( summary.date_label || '' ) + '</span></div>';

			html += '<div class="kfr-summary__row">' +
				'<span class="kfr-summary__label">' + esc( I18N.timeLabel || 'Saat' ) + '</span>' +
				'<span class="kfr-summary__value">' + esc( summary.time || '' ) +
				( summary.end_time ? ' – ' + esc( summary.end_time ) : '' ) + '</span></div>';

			( summary.items || [] ).forEach( function ( item ) {
				html += '<div class="kfr-summary__row">' +
					'<span class="kfr-summary__label">' + esc( item.service ) +
					'<br><small>' + esc( item.staff ) + '</small></span>' +
					'<span class="kfr-summary__value">' + esc( item.start ) + ' – ' +
					esc( item.end ) + '</span></div>';
			} );

			if ( summary.price ) {
				html += '<div class="kfr-summary__row kfr-summary__row--total">' +
					'<span class="kfr-summary__label">' + esc( I18N.priceLabel || 'Toplam' ) + '</span>' +
					'<span class="kfr-summary__value">' + esc( summary.price ) + '</span></div>';
			}

			html += '</div>';

			details.innerHTML = html;
		}

		var contact = this.$( '[data-kfr-success-contact]' );

		if ( contact ) {
			var links = '';

			if ( branch.phone ) {
				links += '<a class="kfr-btn kfr-btn--outline" href="tel:' +
					esc( branch.phone.replace( /\s/g, '' ) ) + '">' + esc( branch.phone ) + '</a>';
			}

			if ( branch.whatsapp ) {
				links += '<a class="kfr-btn kfr-btn--outline" href="' + esc( branch.whatsapp ) +
					'" target="_blank" rel="noopener">WhatsApp</a>';
			}

			contact.innerHTML = links;
		}

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step]' ),
			function ( section ) {
				section.hidden = section.getAttribute( 'data-kfr-step' ) !== 'success';
			}
		);

		var footer = this.$( '[data-kfr-footer]' );

		if ( footer ) {
			footer.hidden = true;
		}

		var bar = this.$( '[data-kfr-progress-bar]' );

		if ( bar ) {
			bar.style.setProperty( '--kfr-progress', '100%' );
		}

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-step-indicator]' ),
			function ( el ) {
				el.classList.remove( 'kfr-steps__item--active' );
				el.classList.add( 'kfr-steps__item--done' );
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
	 * @param {string} type    error | info | success.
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

		for ( var i = 0; i < Math.max( 1, count ); i++ ) {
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

		return parseInt( parts[ 2 ], 10 ) + ' ' +
			( months[ parseInt( parts[ 1 ], 10 ) - 1 ] || '' ) + ' ' + parts[ 0 ];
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
