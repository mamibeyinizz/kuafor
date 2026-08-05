/**
 * Kuaför Randevu — Kurulum sihirbazı betiği
 *
 * 5 adımlı kurulumu yönetir; her adım kaydedildikten sonra bir sonrakine
 * geçilir. Kategori/hizmet/personel satırları dinamik olarak eklenir.
 */
( function () {
	'use strict';

	var KFR = window.KFR || {};
	var CFG = window.KFR_ADMIN || {};

	/**
	 * Metni HTML için kaçışlar.
	 *
	 * @param {*} value Değer.
	 * @return {string}
	 */
	function esc( value ) {
		return KFR.esc ? KFR.esc( value ) : String( value === null || value === undefined ? '' : value );
	}

	/**
	 * Kurulum sihirbazı bileşeni.
	 *
	 * @param {HTMLElement} root Kök öğe.
	 * @constructor
	 */
	function Setup( root ) {
		this.root = root;
		this.nonce = root.getAttribute( 'data-nonce' );
		this.dashboard = root.getAttribute( 'data-dashboard' );

		this.steps = Array.prototype.map.call(
			root.querySelectorAll( '[data-kfr-setup-indicator]' ),
			function ( el ) {
				return el.getAttribute( 'data-kfr-setup-indicator' );
			}
		);

		this.index = 0;

		// Adım 2'de girilen hizmetler adım 3'te personele atanmak üzere saklanır.
		this.services = [];

		this.bind();
		this.goTo( 0 );
	}

	/**
	 * AJAX isteği gönderir (kurulum nonce'u ile).
	 *
	 * @param {string} action Eylem.
	 * @param {Object} data   Veri.
	 * @return {Promise<Object>}
	 */
	Setup.prototype.request = function ( action, data ) {
		var payload = Object.assign( {}, data || {}, {
			action: action,
			nonce: this.nonce
		} );

		return new Promise( function ( resolve, reject ) {
			window.jQuery.post( CFG.ajaxUrl, payload )
				.done( function ( response ) {
					if ( response && response.success ) {
						resolve( response.data || {} );
						return;
					}

					reject( ( response && response.data ) || { message: 'Bir hata oluştu.' } );
				} )
				.fail( function ( xhr ) {
					reject( ( xhr.responseJSON && xhr.responseJSON.data ) || { message: 'Bağlantı hatası.' } );
				} );
		} );
	};

	/**
	 * Olayları bağlar.
	 *
	 * @return {void}
	 */
	Setup.prototype.bind = function () {
		var self = this;

		this.root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			if ( target.closest( '[data-kfr-setup-next]' ) ) {
				event.preventDefault();
				self.next();
				return;
			}

			if ( target.closest( '[data-kfr-setup-prev]' ) ) {
				event.preventDefault();
				self.goTo( self.index - 1 );
				return;
			}

			if ( target.closest( '[data-kfr-setup-skip]' ) ) {
				event.preventDefault();
				self.skip();
				return;
			}

			if ( target.closest( '[data-kfr-add-category]' ) ) {
				event.preventDefault();
				self.addCategory();
				return;
			}

			var removeCategory = target.closest( '[data-kfr-remove-category]' );

			if ( removeCategory ) {
				event.preventDefault();
				removeCategory.closest( '[data-kfr-category-row]' ).remove();
				return;
			}

			var addService = target.closest( '[data-kfr-add-service]' );

			if ( addService ) {
				event.preventDefault();
				self.addService( addService.closest( '[data-kfr-category-row]' ) );
				return;
			}

			var removeService = target.closest( '[data-kfr-remove-service]' );

			if ( removeService ) {
				event.preventDefault();
				removeService.closest( '[data-kfr-service-row]' ).remove();
				return;
			}

			if ( target.closest( '[data-kfr-add-staff]' ) ) {
				event.preventDefault();
				self.addStaff();
				return;
			}

			var removeStaff = target.closest( '[data-kfr-remove-staff]' );

			if ( removeStaff ) {
				event.preventDefault();
				removeStaff.closest( '[data-kfr-staff-row]' ).remove();
				return;
			}

			var preset = target.closest( '[data-kfr-preset]' );

			if ( preset ) {
				event.preventDefault();
				self.applyPreset();
				return;
			}

			if ( target.closest( '[data-kfr-copy]' ) ) {
				event.preventDefault();
				self.copyShortcode();
			}
		} );
	};

	/**
	 * Belirtilen adıma geçer.
	 *
	 * @param {number} index Adım sırası.
	 * @return {void}
	 */
	Setup.prototype.goTo = function ( index ) {
		if ( index < 0 ) {
			return;
		}

		// Son adımın ötesi "tamamlandı" ekranıdır.
		if ( index >= this.steps.length ) {
			this.showDone();
			return;
		}

		this.index = index;
		var key = this.steps[ index ];

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-setup-panel]' ),
			function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-kfr-setup-panel' ) !== key;
			}
		);

		var self = this;

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-setup-indicator]' ),
			function ( el, i ) {
				el.classList.toggle( 'kfr-setup__step--active', i === self.index );
				el.classList.toggle( 'kfr-setup__step--done', i < self.index );
			}
		);

		var percent = Math.round( ( index / this.steps.length ) * 100 );
		var bar = this.root.querySelector( '[data-kfr-setup-progress]' );

		if ( bar ) {
			bar.style.setProperty( '--kfr-progress', percent + '%' );
		}

		var prev = this.root.querySelector( '[data-kfr-setup-prev]' );

		if ( prev ) {
			prev.classList.toggle( 'kfr-invisible', index === 0 );
		}

		var label = this.root.querySelector( '[data-kfr-setup-next-label]' );

		if ( label ) {
			label.textContent = index === this.steps.length - 1 ? 'Kurulumu Tamamla' : 'Devam Et';
		}

		// Adım 2'de en az bir kategori satırı hazır bulunsun.
		if ( key === 'services' && ! this.root.querySelectorAll( '[data-kfr-category-row]' ).length ) {
			this.addCategory();
		}

		// Adım 3'e girilince hizmet listesini tazele.
		if ( key === 'staff' ) {
			this.refreshStaffServices();

			if ( ! this.root.querySelectorAll( '[data-kfr-staff-row]' ).length ) {
				this.addStaff();
			}
		}

		this.hideAlert();
		window.scrollTo( { top: 0, behavior: 'smooth' } );
	};

	/**
	 * Mevcut adımı kaydedip ilerler.
	 *
	 * @return {void}
	 */
	Setup.prototype.next = function () {
		var key = this.steps[ this.index ];
		var payload = this.collect( key );

		if ( payload === false ) {
			return;
		}

		payload.step = key;

		var button = this.root.querySelector( '[data-kfr-setup-next]' );
		var self = this;

		if ( KFR.setLoading ) {
			KFR.setLoading( button, true );
		}

		this.request( 'kfr_setup_save_step', payload )
			.then( function ( data ) {
				// Hizmet listesi güncellendiyse personel adımı için sakla.
				if ( data.services ) {
					self.services = data.services;
				}

				if ( self.index === self.steps.length - 1 ) {
					self.complete();
					return;
				}

				self.goTo( self.index + 1 );
			} )
			.catch( function ( error ) {
				self.showAlert( error.message || 'Kaydedilemedi.' );
			} )
			.finally( function () {
				if ( KFR.setLoading ) {
					KFR.setLoading( button, false );
				}
			} );
	};

	/**
	 * Adım verisini toplar.
	 *
	 * @param {string} key Adım anahtarı.
	 * @return {Object|false} Geçersizse false.
	 */
	Setup.prototype.collect = function ( key ) {
		var panel = this.root.querySelector( '[data-kfr-setup-panel="' + key + '"]' );

		if ( ! panel ) {
			return {};
		}

		if ( key === 'services' ) {
			return this.collectServices( panel );
		}

		if ( key === 'staff' ) {
			return this.collectStaff( panel );
		}

		var payload = {};

		Array.prototype.forEach.call(
			panel.querySelectorAll( 'input[name], select[name], textarea[name]' ),
			function ( field ) {
				if ( field.type === 'checkbox' ) {
					payload[ field.name ] = field.checked ? '1' : '0';
					return;
				}

				payload[ field.name ] = field.value;
			}
		);

		// Salon adı zorunlu.
		if ( key === 'business' && ! ( payload.name || '' ).trim() ) {
			this.showAlert( 'Salon adı zorunludur.' );
			return false;
		}

		return payload;
	};

	/**
	 * Kategori ve hizmet verisini toplar.
	 *
	 * @param {HTMLElement} panel Panel.
	 * @return {Object|false}
	 */
	Setup.prototype.collectServices = function ( panel ) {
		var payload = {};
		var hasService = false;

		Array.prototype.forEach.call(
			panel.querySelectorAll( '[data-kfr-category-row]' ),
			function ( row, index ) {
				var name = row.querySelector( '[data-field="name"]' );

				if ( ! name || ! name.value.trim() ) {
					return;
				}

				var prefix = 'categories[' + index + ']';

				payload[ prefix + '[name]' ] = name.value.trim();

				var color = row.querySelector( '[data-field="color"]' );

				if ( color ) {
					payload[ prefix + '[color]' ] = color.value;
				}

				Array.prototype.forEach.call(
					row.querySelectorAll( '[data-kfr-service-row]' ),
					function ( serviceRow, serviceIndex ) {
						var serviceName = serviceRow.querySelector( '[data-field="name"]' );

						if ( ! serviceName || ! serviceName.value.trim() ) {
							return;
						}

						hasService = true;

						var servicePrefix = prefix + '[services][' + serviceIndex + ']';
						payload[ servicePrefix + '[name]' ] = serviceName.value.trim();

						[ 'duration', 'price' ].forEach( function ( field ) {
							var input = serviceRow.querySelector( '[data-field="' + field + '"]' );

							if ( input ) {
								payload[ servicePrefix + '[' + field + ']' ] = input.value;
							}
						} );
					}
				);
			}
		);

		if ( ! hasService ) {
			this.showAlert( 'En az bir kategori ve o kategoride en az bir hizmet tanımlamalısınız.' );
			return false;
		}

		return payload;
	};

	/**
	 * Personel verisini toplar.
	 *
	 * @param {HTMLElement} panel Panel.
	 * @return {Object|false}
	 */
	Setup.prototype.collectStaff = function ( panel ) {
		var payload = {};
		var hasStaff = false;

		Array.prototype.forEach.call(
			panel.querySelectorAll( '[data-kfr-staff-row]' ),
			function ( row, index ) {
				var first = row.querySelector( '[data-field="first_name"]' );

				if ( ! first || ! first.value.trim() ) {
					return;
				}

				hasStaff = true;
				var prefix = 'staff[' + index + ']';

				[ 'first_name', 'last_name', 'title', 'specialty', 'phone', 'email' ].forEach( function ( field ) {
					var input = row.querySelector( '[data-field="' + field + '"]' );

					if ( input ) {
						payload[ prefix + '[' + field + ']' ] = input.value.trim();
					}
				} );

				// Yetkili hizmetler.
				var serviceIndex = 0;

				Array.prototype.forEach.call(
					row.querySelectorAll( '[data-kfr-staff-services] input:checked' ),
					function ( box ) {
						payload[ prefix + '[service_ids][' + serviceIndex + ']' ] = box.value;
						serviceIndex++;
					}
				);

				// Haftalık mesai.
				Array.prototype.forEach.call(
					row.querySelectorAll( '[data-kfr-staff-schedule] .kfr-schedule__row' ),
					function ( scheduleRow ) {
						var day = scheduleRow.getAttribute( 'data-day' );
						var schedulePrefix = prefix + '[schedule][' + day + ']';

						var working = scheduleRow.querySelector( '[data-schedule="is_working"]' );
						payload[ schedulePrefix + '[is_working]' ] = ( working && working.checked ) ? '1' : '0';

						[ 'start_time', 'end_time', 'break_start', 'break_end' ].forEach( function ( field ) {
							var input = scheduleRow.querySelector( '[data-schedule="' + field + '"]' );

							if ( input ) {
								payload[ schedulePrefix + '[' + field + ']' ] = input.value;
							}
						} );
					}
				);
			}
		);

		if ( ! hasStaff ) {
			this.showAlert( 'En az bir personel eklemelisiniz. Personel olmadan randevu alınamaz.' );
			return false;
		}

		return payload;
	};

	/* ---------------------------------------------------------------------
	 * Dinamik satırlar
	 * ------------------------------------------------------------------ */

	/**
	 * Şablondan düğüm klonlar.
	 *
	 * @param {string} selector Şablon seçicisi.
	 * @return {DocumentFragment|null}
	 */
	Setup.prototype.clone = function ( selector ) {
		var tpl = this.root.querySelector( selector );

		return tpl ? tpl.content.cloneNode( true ) : null;
	};

	/**
	 * Kategori satırı ekler.
	 *
	 * @param {string} name Ön dolgulu ad.
	 * @return {HTMLElement|null}
	 */
	Setup.prototype.addCategory = function ( name ) {
		var list = this.root.querySelector( '[data-kfr-categories-list]' );
		var fragment = this.clone( '[data-kfr-category-template]' );

		if ( ! list || ! fragment ) {
			return null;
		}

		var row = fragment.querySelector( '[data-kfr-category-row]' );

		if ( name ) {
			var field = row.querySelector( '[data-field="name"]' );

			if ( field ) {
				field.value = name;
			}
		}

		list.appendChild( fragment );

		// Yeni kategoriye boş bir hizmet satırı ekle.
		var added = list.lastElementChild;
		this.addService( added );

		return added;
	};

	/**
	 * Hizmet satırı ekler.
	 *
	 * @param {HTMLElement} categoryRow Kategori satırı.
	 * @param {Object}      values      Ön dolgulu değerler.
	 * @return {void}
	 */
	Setup.prototype.addService = function ( categoryRow, values ) {
		if ( ! categoryRow ) {
			return;
		}

		var list = categoryRow.querySelector( '[data-kfr-services-list]' );
		var fragment = this.clone( '[data-kfr-service-template]' );

		if ( ! list || ! fragment ) {
			return;
		}

		if ( values ) {
			Object.keys( values ).forEach( function ( field ) {
				var input = fragment.querySelector( '[data-field="' + field + '"]' );

				if ( input ) {
					input.value = values[ field ];
				}
			} );
		}

		list.appendChild( fragment );
	};

	/**
	 * Personel satırı ekler.
	 *
	 * @return {void}
	 */
	Setup.prototype.addStaff = function () {
		var list = this.root.querySelector( '[data-kfr-staff-list]' );
		var fragment = this.clone( '[data-kfr-staff-template]' );

		if ( ! list || ! fragment ) {
			return;
		}

		list.appendChild( fragment );
		this.refreshStaffServices();
	};

	/**
	 * Personel satırlarındaki hizmet listesini tazeler.
	 *
	 * @return {void}
	 */
	Setup.prototype.refreshStaffServices = function () {
		var services = this.services || [];
		var warning = this.root.querySelector( '[data-kfr-staff-warning]' );

		if ( warning ) {
			warning.hidden = services.length > 0;
		}

		var html = services.length
			? services.map( function ( service ) {
				return '<label class="kfr-check"><input type="checkbox" value="' + esc( service.id ) + '" checked>' +
					'<span>' + esc( service.name ) + '</span>' +
					'<span class="kfr-check__meta">' + esc( service.duration ) + ' dk</span></label>';
			} ).join( '' )
			: '<p class="kfr-muted">Önce hizmet tanımlayınız.</p>';

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-staff-services]' ),
			function ( container ) {
				// Mevcut seçimleri koru.
				var checked = Array.prototype.map.call(
					container.querySelectorAll( 'input:checked' ),
					function ( box ) {
						return box.value;
					}
				);

				container.innerHTML = html;

				if ( checked.length ) {
					Array.prototype.forEach.call( container.querySelectorAll( 'input' ), function ( box ) {
						box.checked = checked.indexOf( box.value ) !== -1;
					} );
				}
			}
		);
	};

	/**
	 * Hazır kategori/hizmet setini ekler.
	 *
	 * @return {void}
	 */
	Setup.prototype.applyPreset = function () {
		var list = this.root.querySelector( '[data-kfr-categories-list]' );

		if ( list ) {
			list.innerHTML = '';
		}

		var preset = [
			{
				name: 'Saç',
				services: [
					{ name: 'Saç Kesimi', duration: 45, price: 400 },
					{ name: 'Fön', duration: 30, price: 250 },
					{ name: 'Saç Boyama', duration: 120, price: 1200 },
					{ name: 'Balyaj', duration: 180, price: 2500 },
					{ name: 'Keratin Bakım', duration: 120, price: 1800 }
				]
			},
			{
				name: 'Tırnak',
				services: [
					{ name: 'Manikür', duration: 45, price: 350 },
					{ name: 'Pedikür', duration: 60, price: 450 },
					{ name: 'Kalıcı Oje', duration: 60, price: 500 },
					{ name: 'Protez Tırnak', duration: 120, price: 900 }
				]
			},
			{
				name: 'Cilt Bakımı',
				services: [
					{ name: 'Klasik Cilt Bakımı', duration: 60, price: 700 },
					{ name: 'Leke Bakımı', duration: 75, price: 950 },
					{ name: 'Hydrafacial', duration: 60, price: 1500 }
				]
			},
			{
				name: 'Makyaj',
				services: [
					{ name: 'Günlük Makyaj', duration: 45, price: 600 },
					{ name: 'Gelin Makyajı', duration: 120, price: 3500 },
					{ name: 'Kirpik Uygulaması', duration: 90, price: 1200 }
				]
			}
		];

		var self = this;

		preset.forEach( function ( category ) {
			var row = self.addCategory( category.name );

			if ( ! row ) {
				return;
			}

			// addCategory bir boş satır ekler; onu temizle.
			var servicesList = row.querySelector( '[data-kfr-services-list]' );

			if ( servicesList ) {
				servicesList.innerHTML = '';
			}

			category.services.forEach( function ( service ) {
				self.addService( row, service );
			} );
		} );
	};

	/* ---------------------------------------------------------------------
	 * Tamamlama
	 * ------------------------------------------------------------------ */

	/**
	 * Kurulumu tamamlar.
	 *
	 * @return {void}
	 */
	Setup.prototype.complete = function () {
		var self = this;

		this.request( 'kfr_setup_complete', {} )
			.then( function () {
				self.showDone();
			} )
			.catch( function ( error ) {
				self.showAlert( error.message || 'Kurulum tamamlanamadı.' );
			} );
	};

	/**
	 * Kurulumu atlar.
	 *
	 * @return {void}
	 */
	Setup.prototype.skip = function () {
		if ( ! window.confirm( 'Kurulumu atlamak istediğinize emin misiniz? Ayarları daha sonra panelden yapabilirsiniz.' ) ) {
			return;
		}

		var self = this;

		this.request( 'kfr_setup_skip', {} )
			.then( function ( data ) {
				window.location.href = data.redirect || self.dashboard;
			} )
			.catch( function () {
				window.location.href = self.dashboard;
			} );
	};

	/**
	 * "Tamamlandı" ekranını gösterir.
	 *
	 * @return {void}
	 */
	Setup.prototype.showDone = function () {
		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-setup-panel]' ),
			function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-kfr-setup-panel' ) !== 'done';
			}
		);

		Array.prototype.forEach.call(
			this.root.querySelectorAll( '[data-kfr-setup-indicator]' ),
			function ( el ) {
				el.classList.remove( 'kfr-setup__step--active' );
				el.classList.add( 'kfr-setup__step--done' );
			}
		);

		var bar = this.root.querySelector( '[data-kfr-setup-progress]' );

		if ( bar ) {
			bar.style.setProperty( '--kfr-progress', '100%' );
		}

		var footer = this.root.querySelector( '[data-kfr-setup-footer]' );

		if ( footer ) {
			footer.hidden = true;
		}

		this.hideAlert();
		window.scrollTo( { top: 0, behavior: 'smooth' } );
	};

	/**
	 * Kısa kodu panoya kopyalar.
	 *
	 * @return {void}
	 */
	Setup.prototype.copyShortcode = function () {
		var node = this.root.querySelector( '[data-kfr-shortcode]' );

		if ( ! node ) {
			return;
		}

		var text = node.textContent;

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( function () {
				if ( KFR.toast ) {
					KFR.toast( 'Kısa kod kopyalandı.', 'success' );
				}
			} );

			return;
		}

		// Eski tarayıcılar için yedek yöntem.
		var temp = document.createElement( 'textarea' );
		temp.value = text;
		document.body.appendChild( temp );
		temp.select();

		try {
			document.execCommand( 'copy' );

			if ( KFR.toast ) {
				KFR.toast( 'Kısa kod kopyalandı.', 'success' );
			}
		} catch ( e ) {
			// Kopyalama başarısızsa kullanıcı elle seçebilir.
		}

		temp.remove();
	};

	/* ---------------------------------------------------------------------
	 * Uyarılar
	 * ------------------------------------------------------------------ */

	/**
	 * Uyarı gösterir.
	 *
	 * @param {string} message Mesaj.
	 * @return {void}
	 */
	Setup.prototype.showAlert = function ( message ) {
		var alert = this.root.querySelector( '[data-kfr-setup-alert]' );

		if ( ! alert ) {
			return;
		}

		alert.textContent = message;
		alert.hidden = false;
		alert.classList.remove( 'kfr-setup__alert--success' );
		alert.scrollIntoView( { behavior: 'smooth', block: 'center' } );
	};

	/**
	 * Uyarıyı gizler.
	 *
	 * @return {void}
	 */
	Setup.prototype.hideAlert = function () {
		var alert = this.root.querySelector( '[data-kfr-setup-alert]' );

		if ( alert ) {
			alert.hidden = true;
		}
	};

	/**
	 * Sihirbazı başlatır.
	 *
	 * @return {void}
	 */
	function init() {
		var root = document.querySelector( '[data-kfr-setup]' );

		if ( root && window.jQuery ) {
			new Setup( root );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
