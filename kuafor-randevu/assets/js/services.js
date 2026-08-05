/**
 * Kuaför Randevu — Hizmet vitrini ([krs_services])
 *
 * Vitrindeki "Randevu Al" butonu, aynı sayfada bir randevu sihirbazı
 * varsa o hizmeti sepete ekleyip sihirbaza kaydırır. Sihirbaz yoksa
 * buton, ayarlardaki bağlantıya yönlendirir (bu durum PHP tarafında
 * <a> öğesiyle çözülür, bu betik devreye girmez).
 */
( function () {
	'use strict';

	var CFG = window.KFR_SERVICES || {};

	/**
	 * Sayfadaki ilk randevu sihirbazını döndürür.
	 *
	 * @return {HTMLElement|null}
	 */
	function findWizard() {
		return document.querySelector( CFG.wizardSelector || '[data-kfr-wizard]' );
	}

	/**
	 * Hizmeti sihirbaz sepetine ekler ve sihirbaza kaydırır.
	 *
	 * @param {number} serviceId Hizmet kimliği.
	 * @return {void}
	 */
	function sendToWizard( serviceId ) {
		var wizard = findWizard();

		if ( ! wizard ) {
			return;
		}

		/*
		 * Sihirbaz kendi örneğini data-kfr-instance üzerinden yayınlar.
		 * Doğrudan API çağırmak yerine özel olay gönderilir; böylece iki
		 * modül birbirine sıkı bağlanmaz.
		 */
		wizard.dispatchEvent(
			new CustomEvent( 'kfr:add-service', {
				bubbles: false,
				detail: { serviceId: serviceId }
			} )
		);

		wizard.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	/**
	 * Olay dinleyicilerini bağlar.
	 *
	 * @return {void}
	 */
	function init() {
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-krs-book]' );

			if ( ! button ) {
				return;
			}

			var serviceId = parseInt( button.getAttribute( 'data-krs-book' ), 10 );

			if ( ! serviceId ) {
				return;
			}

			var wizard = findWizard();

			// Sihirbaz yoksa butonun varsayılan davranışı korunur.
			if ( ! wizard ) {
				return;
			}

			event.preventDefault();
			sendToWizard( serviceId );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
