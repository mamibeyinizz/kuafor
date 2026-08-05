/**
 * Kuaför Randevu — Yönetim paneli betiği
 *
 * Ortak yardımcılar (AJAX, bildirim, yan panel, görsel seçici) ve
 * sayfa bazlı davranışlar. Global `KFR` nesnesi altında dışa açılır;
 * calendar.js bu yardımcıları kullanır.
 */
( function ( $ ) {
	'use strict';

	var CFG = window.KFR_ADMIN || {};
	var I18N = CFG.i18n || {};

	/* =====================================================================
	 * Çekirdek yardımcılar
	 * ================================================================== */

	/**
	 * HTML kaçışlama — sunucudan gelen her metin DOM'a yazılmadan önce
	 * buradan geçer (XSS koruması).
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
	 * AJAX isteği gönderir.
	 *
	 * @param {string} action AJAX eylemi (kfr_admin_ öneki olmadan da olur).
	 * @param {Object} data   Veri.
	 * @return {Promise<Object>}
	 */
	function request( action, data ) {
		return new Promise( function ( resolve, reject ) {
			$.post( CFG.ajaxUrl, $.extend( {}, data || {}, {
				action: action,
				nonce: CFG.nonce
			} ) )
				.done( function ( response ) {
					if ( response && response.success ) {
						resolve( response.data || {} );
						return;
					}

					reject( ( response && response.data ) || { message: I18N.error } );
				} )
				.fail( function ( xhr ) {
					var payload = ( xhr.responseJSON && xhr.responseJSON.data ) || { message: I18N.error };
					reject( payload );
				} );
		} );
	}

	/**
	 * Kısa bildirim (toast) gösterir.
	 *
	 * @param {string} message Mesaj.
	 * @param {string} type    success|error|info.
	 * @return {void}
	 */
	function toast( message, type ) {
		var stack = document.querySelector( '.kfr-toast-stack' );

		if ( ! stack ) {
			stack = document.createElement( 'div' );
			stack.className = 'kfr-toast-stack';
			document.body.appendChild( stack );
		}

		var node = document.createElement( 'div' );
		node.className = 'kfr-toast kfr-toast--' + ( type || 'info' );
		node.textContent = message;
		stack.appendChild( node );

		window.setTimeout( function () {
			node.classList.add( 'kfr-toast--leaving' );
			window.setTimeout( function () {
				node.remove();
			}, 240 );
		}, 3600 );
	}

	/**
	 * Butonu yükleniyor durumuna alır / çıkarır.
	 *
	 * @param {HTMLElement} button  Buton.
	 * @param {boolean}     loading Durum.
	 * @return {void}
	 */
	function setLoading( button, loading ) {
		if ( ! button ) {
			return;
		}

		button.classList.toggle( 'kfr-btn--loading', !! loading );
		button.disabled = !! loading;
	}

	/**
	 * WordPress medya seçicisini açar.
	 *
	 * @param {Function} onSelect Seçim geri çağrısı (attachment).
	 * @return {void}
	 */
	function openMediaPicker( onSelect ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}

		var frame = window.wp.media( {
			title: I18N.selectImage,
			button: { text: I18N.useImage },
			library: { type: 'image' },
			multiple: false
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			onSelect( attachment );
		} );

		frame.open();
	}

	/* =====================================================================
	 * Yan panel (drawer)
	 * ================================================================== */

	var Drawer = {
		/**
		 * Yan paneli açar.
		 *
		 * @param {string} title Başlık.
		 * @param {string} body  Gövde HTML'i (çağıran tarafından kaçışlanmış).
		 * @param {string} foot  Alt bölüm HTML'i.
		 * @return {HTMLElement} Panel öğesi.
		 */
		open: function ( title, body, foot ) {
			var drawer = document.querySelector( '[data-kfr-drawer]' );

			if ( ! drawer ) {
				drawer = document.createElement( 'div' );
				drawer.className = 'kfr-drawer';
				drawer.setAttribute( 'data-kfr-drawer', '' );
				drawer.innerHTML =
					'<div class="kfr-drawer__backdrop" data-kfr-drawer-close></div>' +
					'<div class="kfr-drawer__panel" role="dialog" aria-modal="true">' +
					'<div class="kfr-drawer__head">' +
					'<h2 class="kfr-drawer__title" data-kfr-drawer-title></h2>' +
					'<button type="button" class="kfr-drawer__close" data-kfr-drawer-close aria-label="Kapat">&times;</button>' +
					'</div>' +
					'<div class="kfr-drawer__body" data-kfr-drawer-body></div>' +
					'<div class="kfr-drawer__foot" data-kfr-drawer-foot></div>' +
					'</div>';

				document.body.appendChild( drawer );

				drawer.addEventListener( 'click', function ( event ) {
					if ( event.target.closest( '[data-kfr-drawer-close]' ) ) {
						Drawer.close();
					}
				} );
			}

			drawer.querySelector( '[data-kfr-drawer-title]' ).textContent = title;
			drawer.querySelector( '[data-kfr-drawer-body]' ).innerHTML = body || '';

			var footNode = drawer.querySelector( '[data-kfr-drawer-foot]' );
			footNode.innerHTML = foot || '';
			footNode.hidden = ! foot;

			drawer.classList.add( 'kfr-drawer--open' );
			document.body.classList.add( 'kfr-drawer-open' );

			return drawer;
		},

		/**
		 * Yan paneli kapatır.
		 *
		 * @return {void}
		 */
		close: function () {
			var drawer = document.querySelector( '[data-kfr-drawer]' );

			if ( drawer ) {
				drawer.classList.remove( 'kfr-drawer--open' );
			}

			document.body.classList.remove( 'kfr-drawer-open' );
		},

		/**
		 * Panel gövdesini günceller.
		 *
		 * @param {string} html HTML.
		 * @return {void}
		 */
		setBody: function ( html ) {
			var body = document.querySelector( '[data-kfr-drawer-body]' );

			if ( body ) {
				body.innerHTML = html;
			}
		}
	};

	/* =====================================================================
	 * Modal
	 * ================================================================== */

	var Modal = {
		/** Modal açılmadan önce odakta olan öğe (kapanınca geri verilir). */
		lastFocus: null,

		/**
		 * Modalı açar.
		 *
		 * Masaüstünde ortalanır, mobilde tam ekran açılır. Gövde kendi
		 * içinde kaydırılır; başlık ve kaydet butonu her zaman görünür.
		 *
		 * @param {string} title Başlık.
		 * @param {string} body  Gövde HTML'i.
		 * @param {string} foot  Alt bölüm HTML'i.
		 * @return {HTMLElement}
		 */
		open: function ( title, body, foot ) {
			var modal = document.querySelector( '[data-kfr-modal]' );

			if ( ! modal ) {
				modal = document.createElement( 'div' );
				modal.className = 'kfr-modal';
				modal.setAttribute( 'data-kfr-modal', '' );
				modal.innerHTML =
					'<div class="kfr-modal__overlay" data-kfr-modal-close></div>' +
					'<div class="kfr-modal__dialog" role="dialog" aria-modal="true"' +
					' aria-labelledby="kfr-modal-title">' +
					'<div class="kfr-modal__header">' +
					'<h2 class="kfr-modal__title" id="kfr-modal-title" data-kfr-modal-title></h2>' +
					'<button type="button" class="kfr-modal__close" data-kfr-modal-close' +
					' aria-label="' + esc( I18N.close || 'Kapat' ) + '">&times;</button>' +
					'</div>' +
					'<div class="kfr-modal__body" data-kfr-modal-body></div>' +
					'<div class="kfr-modal__footer" data-kfr-modal-foot></div>' +
					'</div>';

				document.body.appendChild( modal );

				modal.addEventListener( 'click', function ( event ) {
					if ( event.target.closest( '[data-kfr-modal-close]' ) ) {
						Modal.close();
					}
				} );

				// Odak tuzağı — sekme tuşu modalın dışına çıkmasın.
				modal.addEventListener( 'keydown', function ( event ) {
					if ( event.key !== 'Tab' ) {
						return;
					}

					var focusable = modal.querySelectorAll(
						'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
					);

					if ( ! focusable.length ) {
						return;
					}

					var first = focusable[ 0 ];
					var last = focusable[ focusable.length - 1 ];

					if ( event.shiftKey && document.activeElement === first ) {
						event.preventDefault();
						last.focus();
					} else if ( ! event.shiftKey && document.activeElement === last ) {
						event.preventDefault();
						first.focus();
					}
				} );
			}

			Modal.lastFocus = document.activeElement;

			modal.querySelector( '[data-kfr-modal-title]' ).textContent = title;
			modal.querySelector( '[data-kfr-modal-body]' ).innerHTML = body || '';

			var footNode = modal.querySelector( '[data-kfr-modal-foot]' );
			footNode.innerHTML = foot || '';
			footNode.hidden = ! foot;

			modal.classList.add( 'kfr-modal--open' );
			document.body.classList.add( 'kfr-modal-open' );

			// İlk alana odaklan.
			var target = modal.querySelector( '[data-kfr-modal-body] input:not([type="hidden"]), [data-kfr-modal-body] textarea' );

			if ( target ) {
				target.focus();
			}

			applyDynamicStyles( modal );

			return modal;
		},

		/**
		 * Modalı kapatır.
		 *
		 * @return {void}
		 */
		close: function () {
			var modal = document.querySelector( '[data-kfr-modal]' );

			if ( ! modal || ! modal.classList.contains( 'kfr-modal--open' ) ) {
				return;
			}

			modal.classList.remove( 'kfr-modal--open' );
			document.body.classList.remove( 'kfr-modal-open' );

			if ( Modal.lastFocus && typeof Modal.lastFocus.focus === 'function' ) {
				Modal.lastFocus.focus();
			}
		},

		/**
		 * Modalın açık olup olmadığını bildirir.
		 *
		 * @return {boolean}
		 */
		isOpen: function () {
			var modal = document.querySelector( '[data-kfr-modal]' );

			return !! ( modal && modal.classList.contains( 'kfr-modal--open' ) );
		},

		/**
		 * Modal gövdesindeki alanları okur.
		 *
		 * @return {Object}
		 */
		collect: function () {
			var body = document.querySelector( '[data-kfr-modal-body]' );

			return body ? serializeForm( body ) : {};
		}
	};

	// ESC ile kapat — önce modal, açık değilse yan panel.
	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key !== 'Escape' ) {
			return;
		}

		if ( Modal.isOpen() ) {
			Modal.close();
			return;
		}

		Drawer.close();
	} );

	/* =====================================================================
	 * Randevu işlemleri
	 * ================================================================== */

	/**
	 * Randevu durumunu değiştirir.
	 *
	 * @param {number}      id     Randevu kimliği.
	 * @param {string}      status Hedef durum.
	 * @param {HTMLElement} button Tetikleyen buton.
	 * @return {void}
	 */
	function changeStatus( id, status, button ) {
		var reason = '';

		// Yıkıcı işlemler için onay ve sebep sorulur.
		if ( status === 'rejected' ) {
			if ( ! window.confirm( I18N.confirmReject ) ) {
				return;
			}

			reason = window.prompt( I18N.rejectReason, '' ) || '';
		} else if ( status === 'cancelled' ) {
			reason = window.prompt( I18N.cancelReason, '' );

			if ( reason === null ) {
				return;
			}
		} else if ( status === 'confirmed' && ! window.confirm( I18N.confirmApprove ) ) {
			return;
		}

		setLoading( button, true );

		request( 'kfr_admin_change_status', { id: id, status: status, reason: reason } )
			.then( function ( data ) {
				toast( data.message, 'success' );
				updatePendingBadge( data.pending );

				// Satırı güncelle veya sayfayı tazele.
				var row = document.querySelector( '[data-kfr-row="' + id + '"]' );

				if ( row && data.appointment ) {
					var badge = row.querySelector( '[data-kfr-status]' );

					if ( badge ) {
						badge.className = 'kfr-badge kfr-badge--' + data.appointment.status;
						badge.textContent = data.appointment.statusLabel;
					}

					refreshRowActions( row, data.appointment );
				} else {
					window.location.reload();
				}
			} )
			.catch( function ( error ) {
				toast( error.message || I18N.error, 'error' );
			} )
			.finally( function () {
				setLoading( button, false );
			} );
	}

	/**
	 * Satırdaki işlem butonlarını yeni duruma göre yeniden çizer.
	 *
	 * @param {HTMLElement} row         Tablo satırı.
	 * @param {Object}      appointment Randevu.
	 * @return {void}
	 */
	function refreshRowActions( row, appointment ) {
		var cell = row.querySelector( '[data-kfr-actions]' );

		if ( ! cell ) {
			return;
		}

		var html = '';
		var id = appointment.id;

		if ( appointment.status === 'pending' ) {
			html += '<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--success" data-kfr-status-action="confirmed" data-id="' + id + '">✓</button>';
			html += '<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-status-action="rejected" data-id="' + id + '">✕</button>';
		} else if ( appointment.status === 'confirmed' ) {
			html += '<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-status-action="completed" data-id="' + id + '">✔</button>';
			html += '<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-status-action="no_show" data-id="' + id + '">✖</button>';
		}

		html += '<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--icon" data-kfr-view="' + id + '">⋯</button>';

		cell.innerHTML = html;
	}

	/**
	 * Menüdeki bekleyen randevu rozetini günceller.
	 *
	 * @param {number} count Sayı.
	 * @return {void}
	 */
	function updatePendingBadge( count ) {
		if ( count === undefined || count === null ) {
			return;
		}

		var badge = document.querySelector( '#toplevel_page_kuafor-randevu .pending-count' );

		if ( ! badge ) {
			return;
		}

		badge.textContent = count;

		// WordPress menü rozeti — sayfa CSS'i bizim değil, sınıfla gizlenir.
		if ( badge.parentNode && badge.parentNode.classList ) {
			badge.parentNode.classList.toggle( 'kfr-hidden', count <= 0 );
		}
	}

	/**
	 * Randevu detay panelini açar.
	 *
	 * @param {number} id Randevu kimliği.
	 * @return {void}
	 */
	function viewAppointment( id ) {
		Drawer.open( I18N.loading, '<div class="kfr-empty-state">' + esc( I18N.loading ) + '</div>', '' );

		request( 'kfr_admin_get_appointment', { id: id } )
			.then( function ( data ) {
				var a = data.appointment || {};
				var c = data.customer || {};

				var rows = [
					[ 'Takip Kodu', a.reference ],
					[ 'Durum', a.statusLabel ],
					[ 'Hizmet', a.service ],
					[ 'Personel', a.staff ],
					[ 'Tarih', a.dateLabel ],
					[ 'Saat', a.start + ' – ' + a.end ],
					[ 'Süre', a.duration ],
					[ 'Ücret', a.price ],
					[ 'Kaynak', a.source ]
				];

				var html = '<table class="kfr-table"><tbody>';

				rows.forEach( function ( row ) {
					if ( ! row[ 1 ] ) {
						return;
					}

					html += '<tr><td class="kfr-muted">' + esc( row[ 0 ] ) + '</td>' +
						'<td class="kfr-strong">' + esc( row[ 1 ] ) + '</td></tr>';
				} );

				html += '</tbody></table>';

				if ( c.id ) {
					html += '<h3 class="kfr-card__title kfr-mt">Müşteri</h3>';
					html += '<div class="kfr-person kfr-mt"><span class="kfr-avatar">' + esc( c.initials ) + '</span>' +
						'<span><span class="kfr-person__name">' + esc( c.name ) + '</span><br>' +
						'<span class="kfr-muted">' + esc( c.phone ) + '</span></span></div>';

					html += '<div class="kfr-metrics">' +
						'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.total ) + '</div><div class="kfr-metric__label">Randevu</div></div>' +
						'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.completed ) + '</div><div class="kfr-metric__label">Tamamlanan</div></div>' +
						'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.noShow ) + '</div><div class="kfr-metric__label">Gelmedi</div></div>' +
						'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.spent ) + '</div><div class="kfr-metric__label">Harcama</div></div>' +
						'</div>';
				}

				if ( a.customerNote ) {
					html += '<div class="kfr-field kfr-mt"><span class="kfr-field__label">Müşteri Notu</span>' +
						'<div class="kfr-inline-alert kfr-inline-alert--info">' + esc( a.customerNote ) + '</div></div>';
				}

				html += '<div class="kfr-field kfr-mt"><label class="kfr-field__label" for="kfr-admin-note">Personel Notu</label>' +
					'<textarea class="kfr-textarea" id="kfr-admin-note" rows="3">' + esc( a.adminNote ) + '</textarea>' +
					'<span class="kfr-field__help">Bu not yalnızca yönetim panelinde görünür.</span></div>';

				var foot = '<button type="button" class="kfr-btn" data-kfr-drawer-close>Kapat</button>' +
					'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-save-note="' + esc( a.id ) + '">Notu Kaydet</button>';

				Drawer.open( 'Randevu #' + esc( a.reference ), html, foot );
			} )
			.catch( function ( error ) {
				Drawer.setBody( '<div class="kfr-inline-alert kfr-inline-alert--warning">' +
					esc( error.message || I18N.error ) + '</div>' );
			} );
	}

	/* =====================================================================
	 * Müşteri detayı ve gizli notlar
	 * ================================================================== */

	/**
	 * Müşteri 360° panelini açar.
	 *
	 * @param {number} id Müşteri kimliği.
	 * @return {void}
	 */
	function viewCustomer( id ) {
		Drawer.open( I18N.loading, '<div class="kfr-empty-state">' + esc( I18N.loading ) + '</div>', '' );

		request( 'kfr_admin_get_customer', { id: id } )
			.then( function ( data ) {
				var c = data.customer || {};

				var html = '<div class="kfr-person"><span class="kfr-avatar kfr-avatar--lg">' + esc( c.initials ) + '</span>' +
					'<span><span class="kfr-person__name kfr-person__name--lg">' + esc( c.name ) + '</span><br>' +
					'<span class="kfr-muted">' + esc( c.phone ) + ( c.email ? ' · ' + esc( c.email ) : '' ) + '</span>' +
					( c.blocked ? '<br><span class="kfr-badge kfr-badge--cancelled">Kara listede</span>' : '' ) +
					'</span></div>';

				html += '<div class="kfr-metrics">' +
					'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.total ) + '</div><div class="kfr-metric__label">Toplam</div></div>' +
					'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.completed ) + '</div><div class="kfr-metric__label">Tamamlanan</div></div>' +
					'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.noShow ) + '</div><div class="kfr-metric__label">Gelmedi</div></div>' +
					'<div class="kfr-metric"><div class="kfr-metric__value">' + esc( c.spent ) + '</div><div class="kfr-metric__label">Harcama</div></div>' +
					'</div>';

				if ( c.lastVisit ) {
					html += '<p class="kfr-muted">Son randevu: <strong>' + esc( c.lastVisit ) + '</strong></p>';
				}

				// GİZLİ NOTLAR — yalnızca yetkili kullanıcıya gönderilir.
				if ( data.canViewNotes ) {
					html += '<h3 class="kfr-card__title kfr-mt">Gizli Notlar</h3>';
					html += '<div class="kfr-private-hint">🔒 Bu notlar yalnızca yetkili yönetim kullanıcıları tarafından görülebilir; müşteriye asla gösterilmez.</div>';
					html += '<div class="kfr-notes" data-kfr-notes>' + renderNotes( data.notes || [] ) + '</div>';

					html += '<div class="kfr-fieldset kfr-mt"><div class="kfr-field">' +
						'<label class="kfr-field__label" for="kfr-note-text">Yeni not</label>' +
						'<textarea class="kfr-textarea" id="kfr-note-text" rows="2" placeholder="Örn: Kullandığı boya 7.34 — amonyak alerjisi var"></textarea>' +
						'</div><div class="kfr-flex kfr-gap kfr-wrap">' +
						'<select class="kfr-select" id="kfr-note-type">' + noteTypeOptions() + '</select>' +
						'<label class="kfr-check"><input type="checkbox" id="kfr-note-pin"> Sabitle</label>' +
						'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-add-note="' + esc( c.id ) + '">Not Ekle</button>' +
						'</div></div>';
				}

				html += '<h3 class="kfr-card__title kfr-mt">Randevu Geçmişi</h3>';

				if ( ( data.history || [] ).length ) {
					html += '<div class="kfr-table-wrap"><table class="kfr-table"><tbody>';

					data.history.forEach( function ( item ) {
						html += '<tr><td class="kfr-nowrap"><span class="kfr-strong">' + esc( item.date ) + '</span><br>' +
							'<span class="kfr-muted">' + esc( item.time ) + '</span></td>' +
							'<td>' + esc( item.service ) + '<br><span class="kfr-muted">' + esc( item.staff ) + '</span></td>' +
							'<td class="kfr-nowrap">' + esc( item.price ) + '</td>' +
							'<td><span class="kfr-badge kfr-badge--' + esc( item.status ) + '">' + esc( item.statusLabel ) + '</span></td></tr>';
					} );

					html += '</tbody></table></div>';
				} else {
					html += '<div class="kfr-empty-state">' + esc( I18N.noResults ) + '</div>';
				}

				var foot = '<button type="button" class="kfr-btn" data-kfr-drawer-close>Kapat</button>' +
					'<button type="button" class="kfr-btn ' + ( c.blocked ? '' : 'kfr-btn--danger' ) + '"' +
					' data-kfr-block="' + esc( c.id ) + '" data-blocked="' + ( c.blocked ? '1' : '0' ) + '">' +
					( c.blocked ? 'Kara listeden çıkar' : 'Kara listeye al' ) + '</button>';

				Drawer.open( esc( c.name ), html, foot );
			} )
			.catch( function ( error ) {
				Drawer.setBody( '<div class="kfr-inline-alert kfr-inline-alert--warning">' +
					esc( error.message || I18N.error ) + '</div>' );
			} );
	}

	/**
	 * Not listesini çizer.
	 *
	 * @param {Array} notes Notlar.
	 * @return {string}
	 */
	function renderNotes( notes ) {
		if ( ! notes.length ) {
			return '<p class="kfr-muted">Henüz not eklenmemiş.</p>';
		}

		return notes.map( function ( note ) {
			return '<div class="kfr-note' + ( note.pinned ? ' kfr-note--pinned' : '' ) + '" data-note-id="' + esc( note.id ) + '">' +
				'<div class="kfr-note__head">' +
				'<span class="kfr-note__type kfr-note__type--' + esc( note.type ) + '">' + esc( note.typeLabel ) + '</span>' +
				( note.pinned ? '<span title="Sabitlenmiş">📌</span>' : '' ) +
				'<span class="kfr-note__meta">' + esc( note.author ) + ' · ' + esc( note.date ) + '</span>' +
				'<button type="button" class="kfr-note__delete" data-kfr-delete-note="' + esc( note.id ) + '" aria-label="Notu sil">&times;</button>' +
				'</div><div class="kfr-note__text">' + esc( note.note ) + '</div></div>';
		} ).join( '' );
	}

	/**
	 * Not tipi seçenekleri.
	 *
	 * @return {string}
	 */
	function noteTypeOptions() {
		var types = {
			general: 'Genel',
			allergy: 'Alerji / Hassasiyet',
			color_formula: 'Boya Formülü',
			behavior: 'Davranış',
			discount: 'İndirim',
			preference: 'Tercih'
		};

		return Object.keys( types ).map( function ( key ) {
			return '<option value="' + key + '">' + esc( types[ key ] ) + '</option>';
		} ).join( '' );
	}

	/* =====================================================================
	 * Olay delegasyonu
	 * ================================================================== */

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// Randevu durum değişikliği.
		var statusBtn = target.closest( '[data-kfr-status-action]' );

		if ( statusBtn ) {
			event.preventDefault();
			changeStatus(
				parseInt( statusBtn.getAttribute( 'data-id' ), 10 ),
				statusBtn.getAttribute( 'data-kfr-status-action' ),
				statusBtn
			);
			return;
		}

		// Randevu detayı.
		var viewBtn = target.closest( '[data-kfr-view]' );

		if ( viewBtn ) {
			event.preventDefault();
			viewAppointment( parseInt( viewBtn.getAttribute( 'data-kfr-view' ), 10 ) );
			return;
		}

		// Müşteri detayı.
		var customerBtn = target.closest( '[data-kfr-customer]' );

		if ( customerBtn ) {
			event.preventDefault();
			viewCustomer( parseInt( customerBtn.getAttribute( 'data-kfr-customer' ), 10 ) );
			return;
		}

		// Personel notu kaydet.
		var noteBtn = target.closest( '[data-kfr-save-note]' );

		if ( noteBtn ) {
			event.preventDefault();

			var noteField = document.getElementById( 'kfr-admin-note' );
			setLoading( noteBtn, true );

			request( 'kfr_admin_update_admin_note', {
				id: noteBtn.getAttribute( 'data-kfr-save-note' ),
				admin_note: noteField ? noteField.value : ''
			} )
				.then( function ( data ) {
					toast( data.message, 'success' );
					Drawer.close();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( noteBtn, false );
				} );

			return;
		}

		// Gizli not ekle.
		var addNote = target.closest( '[data-kfr-add-note]' );

		if ( addNote ) {
			event.preventDefault();

			var textField = document.getElementById( 'kfr-note-text' );
			var typeField = document.getElementById( 'kfr-note-type' );
			var pinField = document.getElementById( 'kfr-note-pin' );

			if ( ! textField || ! textField.value.trim() ) {
				toast( I18N.requiredFields, 'error' );
				return;
			}

			setLoading( addNote, true );

			request( 'kfr_admin_add_note', {
				customer_id: addNote.getAttribute( 'data-kfr-add-note' ),
				note: textField.value,
				type: typeField ? typeField.value : 'general',
				pinned: pinField && pinField.checked ? 1 : 0
			} )
				.then( function ( data ) {
					toast( data.message, 'success' );

					var container = document.querySelector( '[data-kfr-notes]' );

					if ( container ) {
						var placeholder = container.querySelector( 'p' );

						if ( placeholder ) {
							container.innerHTML = '';
						}

						container.insertAdjacentHTML( 'afterbegin', renderNotes( [ data.note ] ) );
					}

					textField.value = '';

					if ( pinField ) {
						pinField.checked = false;
					}
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( addNote, false );
				} );

			return;
		}

		// Gizli not sil.
		var delNote = target.closest( '[data-kfr-delete-note]' );

		if ( delNote ) {
			event.preventDefault();

			if ( ! window.confirm( I18N.confirmDelete ) ) {
				return;
			}

			var noteId = delNote.getAttribute( 'data-kfr-delete-note' );

			request( 'kfr_admin_delete_note', { id: noteId } )
				.then( function ( data ) {
					toast( data.message, 'success' );

					var node = document.querySelector( '[data-note-id="' + noteId + '"]' );

					if ( node ) {
						node.remove();
					}
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} );

			return;
		}

		// Kara liste.
		var blockBtn = target.closest( '[data-kfr-block]' );

		if ( blockBtn ) {
			event.preventDefault();

			var blocked = blockBtn.getAttribute( 'data-blocked' ) === '1';
			setLoading( blockBtn, true );

			request( 'kfr_admin_block_customer', {
				id: blockBtn.getAttribute( 'data-kfr-block' ),
				blocked: blocked ? 0 : 1
			} )
				.then( function ( data ) {
					toast( data.message, 'success' );
					Drawer.close();
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( blockBtn, false );
				} );

			return;
		}

		// Görsel seçici.
		var mediaBtn = target.closest( '[data-kfr-media]' );

		if ( mediaBtn ) {
			event.preventDefault();

			var wrapper = mediaBtn.closest( '.kfr-media' );

			openMediaPicker( function ( attachment ) {
				var input = wrapper.querySelector( 'input[type="hidden"]' );
				var preview = wrapper.querySelector( '.kfr-media__preview' );

				if ( input ) {
					input.value = attachment.id;
				}

				if ( preview ) {
					var url = ( attachment.sizes && attachment.sizes.thumbnail )
						? attachment.sizes.thumbnail.url
						: attachment.url;

					preview.innerHTML = '<img src="' + esc( url ) + '" alt="">';
				}
			} );

			return;
		}

		// Görsel kaldır.
		var mediaClear = target.closest( '[data-kfr-media-clear]' );

		if ( mediaClear ) {
			event.preventDefault();

			var mediaWrap = mediaClear.closest( '.kfr-media' );
			var hidden = mediaWrap.querySelector( 'input[type="hidden"]' );
			var box = mediaWrap.querySelector( '.kfr-media__preview' );

			if ( hidden ) {
				hidden.value = '0';
			}

			if ( box ) {
				box.innerHTML = '+';
			}

			return;
		}

		// Bildirim açılır kutusu.
		if ( target.closest( '[data-kfr-bell]' ) ) {
			event.preventDefault();

			var dropdown = document.querySelector( '[data-kfr-notifications]' );

			if ( dropdown ) {
				dropdown.classList.toggle( 'kfr-dropdown--open' );

				if ( dropdown.classList.contains( 'kfr-dropdown--open' ) ) {
					loadNotifications();
				}
			}

			return;
		}

		// Dışarı tıklayınca bildirim kutusunu kapat.
		if ( ! target.closest( '[data-kfr-notifications]' ) ) {
			var openDropdown = document.querySelector( '[data-kfr-notifications].kfr-dropdown--open' );

			if ( openDropdown ) {
				openDropdown.classList.remove( 'kfr-dropdown--open' );
			}
		}
	} );

	/**
	 * Bildirimleri yükler.
	 *
	 * @return {void}
	 */
	function loadNotifications() {
		var dropdown = document.querySelector( '[data-kfr-notifications]' );

		if ( ! dropdown ) {
			return;
		}

		request( 'kfr_admin_get_notifications', {} )
			.then( function ( data ) {
				if ( ! data.items.length ) {
					dropdown.innerHTML = '<div class="kfr-empty-state">Bildirim yok</div>';
					return;
				}

				dropdown.innerHTML = data.items.map( function ( item ) {
					return '<a class="kfr-dropdown__item' + ( item.read ? '' : ' kfr-dropdown__item--unread' ) + '" href="#"' +
						' data-kfr-view="' + esc( item.appointmentId ) + '">' +
						'<span class="kfr-dropdown__title">' + esc( item.title ) + '</span>' +
						'<span class="kfr-muted">' + esc( item.message ) + '</span><br>' +
						'<span class="kfr-muted">' + esc( item.time ) + ' önce</span></a>';
				} ).join( '' );

				// Açıldığında okundu işaretle.
				request( 'kfr_admin_read_notifications', { id: 0 } ).then( function () {
					var counter = document.querySelector( '[data-kfr-bell-count]' );

					if ( counter ) {
						counter.remove();
					}
				} );
			} )
			.catch( function () {
				dropdown.innerHTML = '<div class="kfr-empty-state">' + esc( I18N.error ) + '</div>';
			} );
	}

	/* =====================================================================
	 * Personel formu
	 * ================================================================== */

	/**
	 * Şablon içeriğini klonlayarak HTML döndürür.
	 *
	 * @param {string} selector Şablon seçicisi.
	 * @return {string}
	 */
	function templateHtml( selector ) {
		var tpl = document.querySelector( selector );

		return tpl ? tpl.innerHTML : '';
	}

	/**
	 * Personel formunu doldurur.
	 *
	 * @param {Object} data Sunucudan gelen personel verisi.
	 * @return {void}
	 */
	function fillStaffForm( data ) {
		var body = document.querySelector( '[data-kfr-drawer-body]' );

		if ( ! body ) {
			return;
		}

		var staff = data.staff || {};

		var set = function ( name, value ) {
			var field = body.querySelector( '[name="' + name + '"]' );

			if ( field ) {
				field.value = value === undefined || value === null ? '' : value;
			}
		};

		set( 'id', staff.id || 0 );
		set( 'first_name', staff.firstName );
		set( 'last_name', staff.lastName );
		set( 'title', staff.title );
		set( 'specialty', staff.specialty );
		set( 'phone', staff.phone );
		set( 'email', staff.email );
		set( 'color', staff.color || '#7c3aed' );
		set( 'photo_id', staff.photoId || 0 );

		var active = body.querySelector( '[name="is_active"]' );

		if ( active ) {
			active.checked = staff.isActive !== false;
		}

		if ( staff.photo ) {
			var preview = body.querySelector( '.kfr-media__preview' );

			if ( preview ) {
				preview.innerHTML = '<img src="' + esc( staff.photo ) + '" alt="">';
			}
		}

		// Yetkili hizmetler.
		( data.serviceIds || [] ).forEach( function ( id ) {
			var box = body.querySelector( '[name="service_ids[]"][value="' + id + '"]' );

			if ( box ) {
				box.checked = true;
			}
		} );

		// Haftalık mesai.
		for ( var day = 0; day <= 6; day++ ) {
			var config = ( data.schedule || {} )[ day ];
			var row = body.querySelector( '.kfr-schedule__row[data-day="' + day + '"]' );

			if ( ! row ) {
				continue;
			}

			var toggle = row.querySelector( '[data-kfr-day-toggle]' );
			var working = config ? !! config.is_working : false;

			if ( toggle ) {
				toggle.checked = working;
			}

			row.classList.toggle( 'kfr-schedule__row--off', ! working );

			if ( config ) {
				set( 'schedule[' + day + '][start_time]', config.start_time );
				set( 'schedule[' + day + '][end_time]', config.end_time );
				set( 'schedule[' + day + '][break_start]', config.break_start );
				set( 'schedule[' + day + '][break_end]', config.break_end );
			}
		}
	}

	/**
	 * Personel düzenleme panelini açar.
	 *
	 * @param {number} id Personel kimliği (0 = yeni).
	 * @return {void}
	 */
	function openStaffForm( id ) {
		var foot = '<button type="button" class="kfr-btn" data-kfr-drawer-close>' +
			'Vazgeç</button><button type="button" class="kfr-btn kfr-btn--primary" data-kfr-staff-save>' +
			'Kaydet</button>';

		Drawer.open(
			id ? 'Personel Düzenle' : 'Yeni Personel',
			templateHtml( '[data-kfr-staff-form]' ),
			foot
		);

		// Yeni kayıtta hafta içi varsayılan olarak çalışıyor işaretlenir.
		if ( ! id ) {
			var body = document.querySelector( '[data-kfr-drawer-body]' );

			[ 1, 2, 3, 4, 5, 6 ].forEach( function ( day ) {
				var row = body.querySelector( '.kfr-schedule__row[data-day="' + day + '"]' );

				if ( row ) {
					var toggle = row.querySelector( '[data-kfr-day-toggle]' );

					if ( toggle ) {
						toggle.checked = true;
					}

					row.classList.remove( 'kfr-schedule__row--off' );
				}
			} );

			var sunday = body.querySelector( '.kfr-schedule__row[data-day="0"]' );

			if ( sunday ) {
				sunday.classList.add( 'kfr-schedule__row--off' );
			}

			return;
		}

		request( 'kfr_admin_get_staff_detail', { id: id } )
			.then( fillStaffForm )
			.catch( function ( error ) {
				toast( error.message || I18N.error, 'error' );
			} );
	}

	/**
	 * Panel formundaki alanları anahtar/değer nesnesine dönüştürür.
	 *
	 * Dizi ve iç içe alan adlarını (schedule[0][start_time]) korur.
	 *
	 * @return {Object}
	 */
	function collectDrawerForm() {
		var body = document.querySelector( '[data-kfr-drawer-body]' );
		var payload = {};

		if ( ! body ) {
			return payload;
		}

		Array.prototype.forEach.call(
			body.querySelectorAll( 'input[name], select[name], textarea[name]' ),
			function ( field ) {
				var name = field.name;

				if ( field.type === 'checkbox' ) {
					if ( name.slice( -2 ) === '[]' ) {
						if ( field.checked ) {
							payload[ name ] = payload[ name ] || [];
							payload[ name ].push( field.value );
						}

						return;
					}

					payload[ name ] = field.checked ? '1' : '0';
					return;
				}

				if ( field.type === 'radio' ) {
					if ( field.checked ) {
						payload[ name ] = field.value;
					}

					return;
				}

				payload[ name ] = field.value;
			}
		);

		return payload;
	}

	/* =====================================================================
	 * Form olayları
	 * ================================================================== */

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// Yeni personel.
		if ( target.closest( '[data-kfr-staff-new]' ) ) {
			event.preventDefault();
			openStaffForm( 0 );
			return;
		}

		// Personel düzenle.
		var editStaff = target.closest( '[data-kfr-staff-edit]' );

		if ( editStaff ) {
			event.preventDefault();
			openStaffForm( parseInt( editStaff.getAttribute( 'data-kfr-staff-edit' ), 10 ) );
			return;
		}

		// Personel kaydet.
		var saveStaff = target.closest( '[data-kfr-staff-save]' );

		if ( saveStaff ) {
			event.preventDefault();

			var staffPayload = collectDrawerForm();

			if ( ! ( staffPayload.first_name || '' ).trim() ) {
				toast( I18N.requiredFields, 'error' );
				return;
			}

			setLoading( saveStaff, true );

			request( 'kfr_admin_save_staff', staffPayload )
				.then( function ( data ) {
					toast( data.message, 'success' );
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( saveStaff, false );
				} );

			return;
		}

		// Personel sil.
		var deleteStaff = target.closest( '[data-kfr-staff-delete]' );

		if ( deleteStaff ) {
			event.preventDefault();

			if ( ! window.confirm( I18N.confirmDelete ) ) {
				return;
			}

			setLoading( deleteStaff, true );

			request( 'kfr_admin_delete_staff', { id: deleteStaff.getAttribute( 'data-kfr-staff-delete' ) } )
				.then( function ( data ) {
					toast( data.message, data.deactivated ? 'info' : 'success' );
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( deleteStaff, false );
				} );

			return;
		}

		// İzin yönetimi paneli.
		var timeoffBtn = target.closest( '[data-kfr-staff-timeoff]' );

		if ( timeoffBtn ) {
			event.preventDefault();

			var staffId = timeoffBtn.getAttribute( 'data-kfr-staff-timeoff' );

			Drawer.open(
				'İzin Günleri',
				templateHtml( '[data-kfr-timeoff-form]' ),
				'<button type="button" class="kfr-btn" data-kfr-drawer-close>Kapat</button>'
			);

			var drawerBody = document.querySelector( '[data-kfr-drawer-body]' );

			if ( drawerBody ) {
				drawerBody.setAttribute( 'data-staff-id', staffId );
			}

			loadTimeoff( staffId );
			return;
		}

		// İzin ekle.
		var addTimeoff = target.closest( '[data-kfr-timeoff-add]' );

		if ( addTimeoff ) {
			event.preventDefault();

			var timeoffBody = document.querySelector( '[data-kfr-drawer-body]' );
			var timeoffStaff = timeoffBody ? timeoffBody.getAttribute( 'data-staff-id' ) : '0';
			var timeoffData = collectDrawerForm();

			if ( ! timeoffData.start_date ) {
				toast( I18N.requiredFields, 'error' );
				return;
			}

			timeoffData.staff_id = timeoffStaff;
			setLoading( addTimeoff, true );

			request( 'kfr_admin_add_timeoff', timeoffData )
				.then( function ( data ) {
					toast( data.message, 'success' );
					loadTimeoff( timeoffStaff );
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( addTimeoff, false );
				} );

			return;
		}

		// İzin sil.
		var delTimeoff = target.closest( '[data-kfr-timeoff-delete]' );

		if ( delTimeoff ) {
			event.preventDefault();

			var parentBody = document.querySelector( '[data-kfr-drawer-body]' );
			var parentStaff = parentBody ? parentBody.getAttribute( 'data-staff-id' ) : '0';

			request( 'kfr_admin_delete_timeoff', {
				id: delTimeoff.getAttribute( 'data-kfr-timeoff-delete' ),
				staff_id: parentStaff
			} )
				.then( function ( data ) {
					toast( data.message, 'success' );
					loadTimeoff( parentStaff );
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} );

			return;
		}

		// Kategoriyi forma yükle.
		var editCategory = target.closest( '[data-kfr-edit-category]' );

		if ( editCategory ) {
			event.preventDefault();

			var categoryForm = document.querySelector( '[data-kfr-category-form]' );
			var categoryData = {};

			try {
				categoryData = JSON.parse( editCategory.getAttribute( 'data-category' ) || '{}' );
			} catch ( e ) {
				categoryData = {};
			}

			fillForm( categoryForm, {
				id: categoryData.id,
				name: categoryData.name,
				description: categoryData.description,
				image_id: categoryData.image_id,
				color: categoryData.color,
				is_active: categoryData.is_active
			} );

			if ( categoryForm ) {
				categoryForm.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			}

			return;
		}

		// Kategori formunu temizle.
		if ( target.closest( '[data-kfr-category-reset]' ) ) {
			event.preventDefault();

			fillForm( document.querySelector( '[data-kfr-category-form]' ), {
				id: 0,
				name: '',
				description: '',
				image_id: 0,
				color: '#c2185b',
				is_active: 1
			} );

			return;
		}

		// Yeni hizmet.
		if ( target.closest( '[data-kfr-service-new]' ) ) {
			event.preventDefault();
			openServiceForm( null, [] );
			return;
		}

		// Hizmet düzenle — kayıt, listeye yüklenen veriden okunur.
		var editService = target.closest( '[data-kfr-edit-service]' );

		if ( editService ) {
			event.preventDefault();

			var editItem = Services.find( editService.getAttribute( 'data-kfr-edit-service' ) );

			if ( editItem ) {
				openServiceForm( editItem, editItem.staffIds || [] );
			}

			return;
		}

		// Kategori kaydet / sil.
		var saveCategory = target.closest( '[data-kfr-category-save]' );

		if ( saveCategory ) {
			event.preventDefault();
			submitInlineForm( saveCategory, 'kfr_admin_save_category', '[data-kfr-category-form]' );
			return;
		}

		var deleteCategory = target.closest( '[data-kfr-category-delete]' );

		if ( deleteCategory ) {
			event.preventDefault();

			if ( ! window.confirm( I18N.confirmDelete ) ) {
				return;
			}

			setLoading( deleteCategory, true );

			request( 'kfr_admin_delete_category', { id: deleteCategory.getAttribute( 'data-kfr-category-delete' ) } )
				.then( function ( data ) {
					toast( data.message, 'success' );
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( deleteCategory, false );
				} );

			return;
		}

		// Hizmet kaydet / sil.
		var saveService = target.closest( '[data-kfr-service-save]' );

		if ( saveService ) {
			event.preventDefault();

			submitInlineForm(
				saveService,
				'kfr_admin_save_service',
				'[data-kfr-service-form]',
				function () {
					Modal.close();
					Services.reload();
				}
			);

			return;
		}

		var deleteService = target.closest( '[data-kfr-service-delete]' );

		if ( deleteService ) {
			event.preventDefault();

			if ( ! window.confirm( I18N.confirmDelete ) ) {
				return;
			}

			setLoading( deleteService, true );

			request( 'kfr_admin_delete_service', { id: deleteService.getAttribute( 'data-kfr-service-delete' ) } )
				.then( function ( data ) {
					toast( data.message, data.deactivated ? 'info' : 'success' );
					Services.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( deleteService, false );
				} );

			return;
		}

		// Ayarları kaydet.
		var saveSettings = target.closest( '[data-kfr-settings-save]' );

		if ( saveSettings ) {
			event.preventDefault();

			var form = saveSettings.closest( 'form' );

			if ( ! form ) {
				return;
			}

			var settingsPayload = serializeForm( form );
			settingsPayload.section = saveSettings.getAttribute( 'data-kfr-settings-save' );

			setLoading( saveSettings, true );

			request( 'kfr_admin_save_settings', settingsPayload )
				.then( function ( data ) {
					toast( data.message, 'success' );
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( saveSettings, false );
				} );

			return;
		}

		// Resmi tatilleri içe aktar.
		var importBtn = target.closest( '[data-kfr-import-holidays]' );

		if ( importBtn ) {
			event.preventDefault();
			setLoading( importBtn, true );

			request( 'kfr_admin_import_holidays', {} )
				.then( function ( data ) {
					toast( data.message, 'success' );
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( importBtn, false );
				} );

			return;
		}

		// Tatil kaydet / sil.
		var saveHoliday = target.closest( '[data-kfr-holiday-save]' );

		if ( saveHoliday ) {
			event.preventDefault();
			submitInlineForm( saveHoliday, 'kfr_admin_save_holiday', '[data-kfr-holiday-form]' );
			return;
		}

		var deleteHoliday = target.closest( '[data-kfr-holiday-delete]' );

		if ( deleteHoliday ) {
			event.preventDefault();

			if ( ! window.confirm( I18N.confirmDelete ) ) {
				return;
			}

			request( 'kfr_admin_delete_holiday', { id: deleteHoliday.getAttribute( 'data-kfr-holiday-delete' ) } )
				.then( function ( data ) {
					toast( data.message, 'success' );
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} );
		}
	} );

	// Mesai anahtarı değişince satırı soluklaştır.
	document.addEventListener( 'change', function ( event ) {
		if ( ! event.target.matches( '[data-kfr-day-toggle]' ) ) {
			return;
		}

		var row = event.target.closest( '.kfr-schedule__row' );

		if ( row ) {
			row.classList.toggle( 'kfr-schedule__row--off', ! event.target.checked );
		}
	} );

	/**
	 * Bir kapsayıcıdaki alanları verilen değerlerle doldurur.
	 *
	 * @param {HTMLElement} container Kapsayıcı.
	 * @param {Object}      values    Alan adı => değer.
	 * @return {void}
	 */
	function fillForm( container, values ) {
		if ( ! container ) {
			return;
		}

		Object.keys( values ).forEach( function ( name ) {
			var field = container.querySelector( '[name="' + name + '"]' );

			if ( ! field ) {
				return;
			}

			var value = values[ name ];

			if ( field.type === 'checkbox' ) {
				field.checked = !! parseInt( value, 10 ) || value === true;
				return;
			}

			field.value = ( value === null || value === undefined ) ? '' : value;
		} );

		// Görsel önizlemesini tazele.
		var imageField = container.querySelector( '[name="image_id"], [name="photo_id"]' );
		var preview = container.querySelector( '.kfr-media__preview' );

		if ( imageField && preview ) {
			var attachmentId = parseInt( imageField.value, 10 );

			// Sunucu görsel adresini gönderdiyse ek istek yapılmaz.
			if ( attachmentId > 0 && values.image_url ) {
				preview.innerHTML = '<img src="' + esc( values.image_url ) + '" alt="">';
			} else if ( attachmentId > 0 && window.wp && window.wp.media ) {
				var attachment = window.wp.media.attachment( attachmentId );

				attachment.fetch().then( function () {
					var url = attachment.get( 'sizes' ) && attachment.get( 'sizes' ).thumbnail
						? attachment.get( 'sizes' ).thumbnail.url
						: attachment.get( 'url' );

					preview.innerHTML = '<img src="' + esc( url ) + '" alt="">';
				} );
			} else {
				preview.innerHTML = '+';
			}
		}
	}

	/**
	 * Hizmet düzenleme modalını açar.
	 *
	 * @param {Object|null} service       Hizmet verisi (null = yeni).
	 * @param {Array}       assignedStaff Atanmış personel kimlikleri.
	 * @return {void}
	 */
	function openServiceForm( service, assignedStaff ) {
		Modal.open(
			service && service.id ? ( I18N.editService || 'Hizmet Düzenle' ) : ( I18N.newService || 'Yeni Hizmet' ),
			templateHtml( '[data-kfr-service-template]' ),
			'<button type="button" class="kfr-btn" data-kfr-modal-close>' +
			esc( I18N.cancel || 'Vazgeç' ) + '</button>' +
			'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-service-save>' +
			esc( I18N.save || 'Kaydet' ) + '</button>'
		);

		var body = document.querySelector( '[data-kfr-modal-body]' );

		if ( ! body || ! service ) {
			return;
		}

		fillForm( body, {
			id: service.id,
			name: service.name,
			category_id: service.categoryId,
			description: service.description,
			duration: service.duration,
			price: service.price,
			sale_price: service.salePrice,
			color: service.color || '#c2185b',
			buffer_before: service.bufferBefore,
			buffer_after: service.bufferAfter,
			image_id: service.imageId,
			image_url: service.imageUrl,
			is_active: service.isActive ? 1 : 0
		} );

		( assignedStaff || [] ).forEach( function ( staffId ) {
			var box = body.querySelector( '[name="staff_ids[]"][value="' + staffId + '"]' );

			if ( box ) {
				box.checked = true;
			}
		} );
	}

	/**
	 * Formu anahtar/değer nesnesine dönüştürür.
	 *
	 * @param {HTMLFormElement} form Form.
	 * @return {Object}
	 */
	function serializeForm( form ) {
		var payload = {};

		Array.prototype.forEach.call(
			form.querySelectorAll( 'input[name], select[name], textarea[name]' ),
			function ( field ) {
				if ( field.type === 'checkbox' ) {
					if ( field.name.slice( -2 ) === '[]' ) {
						if ( field.checked ) {
							payload[ field.name ] = payload[ field.name ] || [];
							payload[ field.name ].push( field.value );
						}

						return;
					}

					payload[ field.name ] = field.checked ? '1' : '0';
					return;
				}

				if ( field.type === 'radio' && ! field.checked ) {
					return;
				}

				payload[ field.name ] = field.value;
			}
		);

		return payload;
	}

	/**
	 * Belirtilen formu AJAX ile gönderir.
	 *
	 * @param {HTMLElement}    button   Tetikleyen buton.
	 * @param {string}         action   AJAX eylemi.
	 * @param {string}         selector Form seçicisi.
	 * @param {Function|null} [onDone]  Başarı geri çağrısı. Verilmezse sayfa
	 *                                  yeniden yüklenir.
	 * @return {void}
	 */
	function submitInlineForm( button, action, selector, onDone ) {
		var form = button.closest( selector ) || document.querySelector( selector );

		if ( ! form ) {
			return;
		}

		setLoading( button, true );

		request( action, serializeForm( form ) )
			.then( function ( data ) {
				toast( data.message, 'success' );

				if ( typeof onDone === 'function' ) {
					setLoading( button, false );
					onDone( data );
					return;
				}

				window.location.reload();
			} )
			.catch( function ( error ) {
				toast( error.message || I18N.error, 'error' );

				if ( error.errors ) {
					Object.keys( error.errors ).forEach( function ( name ) {
						var field = form.querySelector( '[name="' + name + '"]' );

						if ( field ) {
							field.classList.add( 'kfr-input--error' );
						}
					} );
				}

				setLoading( button, false );
			} );
	}

	/**
	 * Personelin izin listesini yükler.
	 *
	 * @param {number|string} staffId Personel kimliği.
	 * @return {void}
	 */
	function loadTimeoff( staffId ) {
		request( 'kfr_admin_get_staff_detail', { id: staffId } )
			.then( function ( data ) {
				var list = document.querySelector( '[data-kfr-timeoff-list]' );

				if ( ! list ) {
					return;
				}

				var items = data.timeoff || [];

				if ( ! items.length ) {
					list.innerHTML = '<p class="kfr-muted">Kayıtlı izin bulunmuyor.</p>';
					return;
				}

				list.innerHTML = '<table class="kfr-table"><tbody>' + items.map( function ( item ) {
					var range = item.start_date === item.end_date
						? esc( item.start_date )
						: esc( item.start_date ) + ' – ' + esc( item.end_date );

					var hours = item.start_time
						? '<br><span class="kfr-muted">' + esc( String( item.start_time ).substring( 0, 5 ) ) +
							' – ' + esc( String( item.end_time ).substring( 0, 5 ) ) + '</span>'
						: '<br><span class="kfr-muted">Tüm gün</span>';

					return '<tr><td>' + range + hours + '</td>' +
						'<td>' + esc( item.reason || '' ) + '</td>' +
						'<td class="kfr-text-right"><button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger"' +
						' data-kfr-timeoff-delete="' + esc( item.id ) + '">Sil</button></td></tr>';
				} ).join( '' ) + '</tbody></table>';
			} )
			.catch( function ( error ) {
				toast( error.message || I18N.error, 'error' );
			} );
	}

	/* =====================================================================
	 * Hizmet yönetimi — canlı arama, filtre, toplu işlem, CSV
	 * ================================================================== */

	var Services = {
		/** Sunucudan gelen son liste. */
		items: [],

		/** Seçili hizmet kimlikleri (kimlik => true). */
		selected: {},

		/** Canlı arama gecikme zamanlayıcısı. */
		timer: null,

		/** Son isteğin sıra numarası (yarış durumu koruması). */
		sequence: 0,

		/**
		 * Liste gövdesini döndürür; sayfa hizmetler ekranı değilse null.
		 *
		 * @return {HTMLElement|null}
		 */
		body: function () {
			return document.querySelector( '[data-kfr-service-rows]' );
		},

		/**
		 * Ekranı hazırlar.
		 *
		 * @return {void}
		 */
		init: function () {
			if ( ! Services.body() ) {
				return;
			}

			Services.bind();
			Services.load();
		},

		/**
		 * Geçerli filtre değerlerini toplar.
		 *
		 * @return {Object}
		 */
		filters: function () {
			var search = document.querySelector( '[data-kfr-service-search]' );
			var category = document.querySelector( '[data-kfr-service-category]' );
			var status = document.querySelector( '[data-kfr-service-status]' );

			return {
				search: search ? search.value : '',
				category_id: category ? category.value : 0,
				status: status ? status.value : 'all'
			};
		},

		/**
		 * Listeyi sunucudan yükler.
		 *
		 * @return {void}
		 */
		load: function () {
			var body = Services.body();

			if ( ! body ) {
				return;
			}

			var ticket = ++Services.sequence;

			request( 'kfr_admin_search_services', Services.filters() )
				.then( function ( data ) {
					// Geç dönen eski istek yeni sonucu ezmesin.
					if ( ticket !== Services.sequence ) {
						return;
					}

					Services.items = data.items || [];
					Services.prune();
					Services.render();
				} )
				.catch( function ( error ) {
					if ( ticket !== Services.sequence ) {
						return;
					}

					body.innerHTML = '<tr><td colspan="7" class="kfr-table__empty">' +
						esc( error.message || I18N.error ) + '</td></tr>';
				} );
		},

		/**
		 * Listeyi yeniden yükler (kaydetme/silme sonrası).
		 *
		 * @return {void}
		 */
		reload: function () {
			if ( Services.body() ) {
				Services.load();
				return;
			}

			window.location.reload();
		},

		/**
		 * Listede olmayan seçimleri temizler.
		 *
		 * @return {void}
		 */
		prune: function () {
			var alive = {};

			Services.items.forEach( function ( item ) {
				if ( Services.selected[ item.id ] ) {
					alive[ item.id ] = true;
				}
			} );

			Services.selected = alive;
		},

		/**
		 * Kimliğe göre hizmet döndürür.
		 *
		 * @param {number|string} id Hizmet kimliği.
		 * @return {Object|null}
		 */
		find: function ( id ) {
			var needle = parseInt( id, 10 );
			var found = null;

			Services.items.forEach( function ( item ) {
				if ( item.id === needle ) {
					found = item;
				}
			} );

			return found;
		},

		/**
		 * Seçili kimlikleri döndürür.
		 *
		 * @return {number[]}
		 */
		ids: function () {
			return Object.keys( Services.selected ).map( function ( key ) {
				return parseInt( key, 10 );
			} );
		},

		/**
		 * Satırları çizer.
		 *
		 * @return {void}
		 */
		render: function () {
			var body = Services.body();

			if ( ! body ) {
				return;
			}

			if ( ! Services.items.length ) {
				body.innerHTML = '<tr><td colspan="7" class="kfr-table__empty">' +
					esc( I18N.noServices || 'Kayıt bulunamadı.' ) + '</td></tr>';
				Services.syncBulkBar();
				return;
			}

			body.innerHTML = Services.items.map( Services.row ).join( '' );

			applyDynamicStyles( body );
			Services.syncBulkBar();
		},

		/**
		 * Tek satırın HTML'ini üretir.
		 *
		 * @param {Object} item Hizmet.
		 * @return {string}
		 */
		row: function ( item ) {
			var checked = Services.selected[ item.id ] ? ' checked' : '';

			var thumb = item.imageUrl
				? '<span class="kfr-avatar"><img src="' + esc( item.imageUrl ) + '" alt=""></span>'
				: '<span class="kfr-avatar kfr-avatar--tinted" data-kfr-color="' + esc( item.color ) +
					'" data-kfr-color-alpha="0.9">' + esc( ( item.name || '?' ).charAt( 0 ).toUpperCase() ) + '</span>';

			var status = item.isActive
				? ''
				: ' <span class="kfr-badge kfr-badge--neutral">' + esc( I18N.passive || 'Pasif' ) + '</span>';

			var description = item.description
				? '<div class="kfr-muted">' + esc( Services.shorten( item.description, 90 ) ) + '</div>'
				: '';

			var price = esc( item.priceLabel );

			if ( item.salePriceLabel ) {
				price = '<s class="kfr-muted">' + esc( item.priceLabel ) + '</s> ' +
					'<strong>' + esc( item.salePriceLabel ) + '</strong>';
			}

			var staff = item.staffCount > 0
				? esc( String( item.staffCount ) ) + ' ' + esc( I18N.staffCountLabel || 'personel' )
				: '<span class="kfr-muted">' + esc( I18N.noStaffAssigned || '—' ) + '</span>';

			return '<tr data-kfr-service-row="' + esc( item.id ) + '"' +
				( checked ? ' class="kfr-table__row--selected"' : '' ) + '>' +
				'<td class="kfr-table__check">' +
				'<input type="checkbox" data-kfr-service-check value="' + esc( item.id ) + '"' + checked +
				' aria-label="' + esc( item.name ) + '"></td>' +
				'<td><div class="kfr-person">' + thumb +
				'<div><div class="kfr-person__name">' + esc( item.name ) + status + '</div>' +
				description + '</div></div></td>' +
				'<td><span class="kfr-badge kfr-badge--category" data-kfr-color="' + esc( item.categoryColor ) +
				'" data-kfr-color-alpha="0.16">' + esc( item.categoryName ) + '</span></td>' +
				'<td class="kfr-nowrap">' + esc( item.durationLabel ) + '</td>' +
				'<td class="kfr-nowrap">' + price + '</td>' +
				'<td class="kfr-nowrap">' + staff + '</td>' +
				'<td class="kfr-text-right"><div class="kfr-actions">' +
				'<button type="button" class="kfr-btn kfr-btn--sm" data-kfr-edit-service="' + esc( item.id ) + '">' +
				esc( I18N.edit || 'Düzenle' ) + '</button>' +
				'<button type="button" class="kfr-btn kfr-btn--sm kfr-btn--danger" data-kfr-service-delete="' +
				esc( item.id ) + '">' + esc( I18N.delete || 'Sil' ) + '</button>' +
				'</div></td></tr>';
		},

		/**
		 * Uzun metni kısaltır.
		 *
		 * @param {string} value  Metin.
		 * @param {number} length Azami uzunluk.
		 * @return {string}
		 */
		shorten: function ( value, length ) {
			var text = String( value ).replace( /\s+/g, ' ' ).trim();

			return text.length > length ? text.substring( 0, length - 1 ) + '…' : text;
		},

		/**
		 * Toplu işlem çubuğunu ve seçim kutularını güncel tutar.
		 *
		 * @return {void}
		 */
		syncBulkBar: function () {
			var bar = document.querySelector( '[data-kfr-bulk-bar]' );
			var count = Services.ids().length;

			if ( bar ) {
				bar.classList.toggle( 'kfr-hidden', count === 0 );
			}

			var counter = document.querySelector( '[data-kfr-bulk-count]' );

			if ( counter ) {
				counter.textContent = String( count );
			}

			var all = document.querySelector( '[data-kfr-select-all]' );

			if ( all ) {
				all.checked = count > 0 && count === Services.items.length;
				all.indeterminate = count > 0 && count < Services.items.length;
			}
		},

		/**
		 * Satır seçimini uygular.
		 *
		 * @param {number|string} id      Hizmet kimliği.
		 * @param {boolean}       checked Seçili mi?
		 * @return {void}
		 */
		select: function ( id, checked ) {
			var key = parseInt( id, 10 );

			if ( checked ) {
				Services.selected[ key ] = true;
			} else {
				delete Services.selected[ key ];
			}

			var row = document.querySelector( '[data-kfr-service-row="' + key + '"]' );

			if ( row ) {
				row.classList.toggle( 'kfr-table__row--selected', !! checked );
			}

			Services.syncBulkBar();
		},

		/**
		 * Toplu işlemi gönderir.
		 *
		 * @param {string}      operation İşlem.
		 * @param {Object}      extra     Ek alanlar.
		 * @param {HTMLElement} button    Tetikleyen buton.
		 * @return {void}
		 */
		runBulk: function ( operation, extra, button ) {
			var ids = Services.ids();

			if ( ! ids.length ) {
				toast( I18N.selectServices || I18N.error, 'error' );
				return;
			}

			setLoading( button, true );

			request(
				'kfr_admin_bulk_services',
				$.extend( { operation: operation, ids: ids.join( ',' ) }, extra || {} )
			)
				.then( function ( data ) {
					toast( data.message, 'success' );
					Modal.close();
					Services.selected = {};
					Services.load();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( button, false );
				} );
		},

		/**
		 * Toplu fiyat/süre güncelleme modalını açar.
		 *
		 * @param {string} mode price | duration.
		 * @return {void}
		 */
		openBulkModal: function ( mode ) {
			var count = Services.ids().length;

			if ( ! count ) {
				toast( I18N.selectServices || I18N.error, 'error' );
				return;
			}

			var isPrice = 'price' === mode;

			Modal.open(
				isPrice
					? ( I18N.bulkPriceTitle || 'Toplu Fiyat Güncelleme' )
					: ( I18N.bulkDurationTitle || 'Toplu Süre Güncelleme' ),
				templateHtml( '[data-kfr-bulk-template]' ),
				'<button type="button" class="kfr-btn" data-kfr-modal-close>' +
				esc( I18N.cancel || 'Vazgeç' ) + '</button>' +
				'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-bulk-apply="' + esc( mode ) + '">' +
				esc( I18N.apply || 'Uygula' ) + '</button>'
			);

			var intro = document.querySelector( '[data-kfr-bulk-intro]' );

			if ( intro ) {
				var pattern = isPrice
					? ( I18N.bulkPriceIntro || '%d' )
					: ( I18N.bulkDurationIntro || '%d' );

				intro.textContent = pattern.replace( '%d', String( count ) );
			}

			// Süre tam sayı, fiyat kuruşlu girilir.
			var amount = document.querySelector( '[data-kfr-bulk-form] [name="amount"]' );

			if ( amount ) {
				amount.step = isPrice ? '0.01' : '1';
			}
		},

		/**
		 * CSV içe aktarma modalını açar.
		 *
		 * @return {void}
		 */
		openImportModal: function () {
			Modal.open(
				I18N.importTitle || 'CSV İçe Aktar',
				templateHtml( '[data-kfr-import-template]' ),
				'<button type="button" class="kfr-btn" data-kfr-modal-close>' +
				esc( I18N.cancel || 'Vazgeç' ) + '</button>' +
				'<button type="button" class="kfr-btn kfr-btn--primary" data-kfr-import-run>' +
				esc( I18N.import || 'İçe Aktar' ) + '</button>'
			);
		},

		/**
		 * Seçilen dosyayı okuyup metin alanına yazar.
		 *
		 * @param {File} file Dosya.
		 * @return {void}
		 */
		readImportFile: function ( file ) {
			if ( ! file || ! window.FileReader ) {
				return;
			}

			var reader = new window.FileReader();

			reader.onload = function () {
				var textarea = document.querySelector( '[data-kfr-import-text]' );

				if ( textarea ) {
					textarea.value = String( reader.result || '' );
				}
			};

			reader.onerror = function () {
				toast( I18N.importReadError || I18N.error, 'error' );
			};

			reader.readAsText( file, 'UTF-8' );
		},

		/**
		 * İçe aktarmayı çalıştırır.
		 *
		 * @param {HTMLElement} button Tetikleyen buton.
		 * @return {void}
		 */
		runImport: function ( button ) {
			var textarea = document.querySelector( '[data-kfr-import-text]' );
			var csv = textarea ? textarea.value : '';

			if ( ! csv.trim() ) {
				toast( I18N.importEmpty || I18N.error, 'error' );
				return;
			}

			setLoading( button, true );

			request( 'kfr_admin_import_services', { csv: csv } )
				.then( function ( data ) {
					toast( data.message, 'success' );
					Modal.close();
					// Kategoriler de değişmiş olabilir; kenar listesi tazelenir.
					window.location.reload();
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
					setLoading( button, false );
				} );
		},

		/**
		 * Olayları bağlar.
		 *
		 * @return {void}
		 */
		bind: function () {
			// Canlı arama — yazma durunca sorgulanır.
			document.addEventListener( 'input', function ( event ) {
				if ( ! event.target.matches( '[data-kfr-service-search]' ) ) {
					return;
				}

				window.clearTimeout( Services.timer );
				Services.timer = window.setTimeout( Services.load, 280 );
			} );

			document.addEventListener( 'change', function ( event ) {
				var field = event.target;

				// Kategori / durum süzgeci.
				if ( field.matches( '[data-kfr-service-category], [data-kfr-service-status]' ) ) {
					Services.load();
					return;
				}

				// Tümünü seç.
				if ( field.matches( '[data-kfr-select-all]' ) ) {
					Services.selected = {};

					if ( field.checked ) {
						Services.items.forEach( function ( item ) {
							Services.selected[ item.id ] = true;
						} );
					}

					Array.prototype.forEach.call(
						document.querySelectorAll( '[data-kfr-service-check]' ),
						function ( box ) {
							box.checked = field.checked;
							var row = box.closest( 'tr' );

							if ( row ) {
								row.classList.toggle( 'kfr-table__row--selected', field.checked );
							}
						}
					);

					Services.syncBulkBar();
					return;
				}

				// Tekil satır seçimi.
				if ( field.matches( '[data-kfr-service-check]' ) ) {
					Services.select( field.value, field.checked );
					return;
				}

				// CSV dosyası seçimi.
				if ( field.matches( '[data-kfr-import-file]' ) ) {
					Services.readImportFile( field.files && field.files[ 0 ] );
				}
			} );

			document.addEventListener( 'click', function ( event ) {
				var target = event.target;

				// Doğrudan toplu işlem (aktif / pasif / sil).
				var bulk = target.closest( '[data-kfr-bulk]' );

				if ( bulk ) {
					event.preventDefault();

					var operation = bulk.getAttribute( 'data-kfr-bulk' );

					var question = 'delete' === operation
						? ( I18N.confirmBulkDelete || I18N.confirmDelete )
						: ( I18N.confirmBulkStatus || I18N.confirmDelete );

					if ( ! window.confirm( question ) ) {
						return;
					}

					Services.runBulk( operation, {}, bulk );
					return;
				}

				// Fiyat / süre modalı.
				var bulkOpen = target.closest( '[data-kfr-bulk-open]' );

				if ( bulkOpen ) {
					event.preventDefault();
					Services.openBulkModal( bulkOpen.getAttribute( 'data-kfr-bulk-open' ) );
					return;
				}

				// Modaldaki uygula butonu.
				var bulkApply = target.closest( '[data-kfr-bulk-apply]' );

				if ( bulkApply ) {
					event.preventDefault();

					var form = document.querySelector( '[data-kfr-bulk-form]' );
					var values = form ? serializeForm( form ) : {};

					Services.runBulk(
						bulkApply.getAttribute( 'data-kfr-bulk-apply' ),
						{
							mode: values.mode || 'set',
							amount: values.amount || '0',
							percent: values.percent || '0'
						},
						bulkApply
					);

					return;
				}

				// CSV içe aktarma.
				if ( target.closest( '[data-kfr-import-open]' ) ) {
					event.preventDefault();
					Services.openImportModal();
					return;
				}

				var importRun = target.closest( '[data-kfr-import-run]' );

				if ( importRun ) {
					event.preventDefault();
					Services.runImport( importRun );
				}
			} );
		}
	};

	/* =====================================================================
	 * Hizmet tasarımı ekranı
	 * ================================================================== */

	var Design = {
		/**
		 * Ekranı hazırlar.
		 *
		 * @return {void}
		 */
		init: function () {
			var form = document.querySelector( '[data-kfr-design-form]' );

			if ( ! form ) {
				return;
			}

			// Enter tuşuyla sayfa yeniden yüklenmesin.
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
			} );

			form.addEventListener( 'click', function ( event ) {
				var card = event.target.closest( '[data-kfr-template]' );

				if ( ! card ) {
					return;
				}

				event.preventDefault();
				Design.choose( form, card.getAttribute( 'data-kfr-template' ) );
			} );

			form.addEventListener( 'change', function ( event ) {
				if ( ! event.target.matches( '[data-kfr-page-picker]' ) ) {
					return;
				}

				var link = form.querySelector( '[name="button_link"]' );

				if ( link && event.target.value ) {
					link.value = event.target.value;
				}
			} );

			document.addEventListener( 'click', function ( event ) {
				var save = event.target.closest( '[data-kfr-design-save]' );

				if ( ! save ) {
					return;
				}

				event.preventDefault();
				Design.save( form, save );
			} );
		},

		/**
		 * Şablonu seçer.
		 *
		 * @param {HTMLElement} form     Form.
		 * @param {string}      template Şablon numarası.
		 * @return {void}
		 */
		choose: function ( form, template ) {
			var field = form.querySelector( '[name="template"]' );

			if ( field ) {
				field.value = template;
			}

			Array.prototype.forEach.call(
				form.querySelectorAll( '[data-kfr-template]' ),
				function ( card ) {
					card.classList.toggle(
						'kfr-template--active',
						card.getAttribute( 'data-kfr-template' ) === template
					);
				}
			);
		},

		/**
		 * Ayarları kaydeder.
		 *
		 * @param {HTMLElement} form   Form.
		 * @param {HTMLElement} button Buton.
		 * @return {void}
		 */
		save: function ( form, button ) {
			setLoading( button, true );

			request( 'kfr_admin_save_services_module', serializeForm( form ) )
				.then( function ( data ) {
					toast( data.message || I18N.designSaved, 'success' );
				} )
				.catch( function ( error ) {
					toast( error.message || I18N.error, 'error' );
				} )
				.finally( function () {
					setLoading( button, false );
				} );
		}
	};

	/* =====================================================================
	 * Veriye bağlı stiller
	 * ================================================================== */

	/**
	 * data-* özniteliklerini CSS özel değişkenlerine uygular.
	 *
	 * Şablonlarda inline CSS kullanılmaz; veriye bağlı ölçüler (bar
	 * genişliği, grafik yüksekliği, kayıt rengi) buradan atanır.
	 *
	 * @param {HTMLElement|Document} scope Aranacak kapsam.
	 * @return {void}
	 */
	function applyDynamicStyles( scope ) {
		var root = scope || document;

		Array.prototype.forEach.call(
			root.querySelectorAll( '[data-kfr-fill]' ),
			function ( el ) {
				var value = parseFloat( el.getAttribute( 'data-kfr-fill' ) );

				el.style.setProperty(
					'--kfr-fill',
					( isNaN( value ) ? 0 : Math.max( 0, Math.min( 100, value ) ) ) + '%'
				);
			}
		);

		Array.prototype.forEach.call(
			root.querySelectorAll( '[data-kfr-height]' ),
			function ( el ) {
				var value = parseInt( el.getAttribute( 'data-kfr-height' ), 10 );

				el.style.setProperty( '--kfr-bar-height', ( isNaN( value ) ? 4 : value ) + 'px' );
			}
		);

		Array.prototype.forEach.call(
			root.querySelectorAll( '[data-kfr-color]' ),
			function ( el ) {
				var color = el.getAttribute( 'data-kfr-color' );

				// Yalnızca geçerli HEX kabul edilir (CSS enjeksiyonuna karşı).
				if ( ! /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( color ) ) {
					return;
				}

				var alpha = parseFloat( el.getAttribute( 'data-kfr-color-alpha' ) );

				el.style.setProperty( '--kfr-dot-color', color );
				el.style.setProperty(
					'--kfr-tint-color',
					isNaN( alpha ) ? color : hexToRgba( color, alpha )
				);
				el.style.setProperty( '--kfr-event-color', color );
			}
		);
	}

	/**
	 * HEX rengi rgba() gösterimine çevirir.
	 *
	 * @param {string} hex   Renk.
	 * @param {number} alpha Saydamlık.
	 * @return {string}
	 */
	function hexToRgba( hex, alpha ) {
		var value = hex.replace( '#', '' );

		if ( value.length === 3 ) {
			value = value[ 0 ] + value[ 0 ] + value[ 1 ] + value[ 1 ] + value[ 2 ] + value[ 2 ];
		}

		return 'rgba(' +
			parseInt( value.substring( 0, 2 ), 16 ) + ',' +
			parseInt( value.substring( 2, 4 ), 16 ) + ',' +
			parseInt( value.substring( 4, 6 ), 16 ) + ',' + alpha + ')';
	}

	/**
	 * Sayfa hazır olduğunda çalışan başlatıcı.
	 *
	 * @return {void}
	 */
	function boot() {
		applyDynamicStyles( document );
		Services.init();
		Design.init();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	/* =====================================================================
	 * Dışa aktarım
	 * ================================================================== */

	window.KFR = {
		applyDynamicStyles: applyDynamicStyles,
		esc: esc,
		request: request,
		toast: toast,
		setLoading: setLoading,
		drawer: Drawer,
		modal: Modal,
		services: Services,
		media: openMediaPicker,
		viewAppointment: viewAppointment,
		viewCustomer: viewCustomer,
		config: CFG,
		i18n: I18N
	};
} )( window.jQuery );
