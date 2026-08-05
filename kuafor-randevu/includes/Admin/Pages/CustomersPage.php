<?php
/**
 * Müşteri yönetimi ekranı.
 *
 * @package KuaforRandevu\Admin\Pages
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Admin\Pages;

use KuaforRandevu\Core\Capabilities;
use KuaforRandevu\Repositories\CustomerRepository;
use KuaforRandevu\Services\SettingsService;
use KuaforRandevu\Support\Formatter;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Müşteri listesi ve 360° detay paneli.
 */
final class CustomersPage extends AbstractPage {

	/**
	 * Gerekli yetki.
	 *
	 * @return string
	 */
	public function capability(): string {
		return Capabilities::MANAGE_CUSTOMERS;
	}

	/**
	 * Şablon adı.
	 *
	 * @return string
	 */
	protected function template(): string {
		return 'admin/customers';
	}

	/**
	 * Görünüm verisi.
	 *
	 * @return array<string, mixed>
	 */
	protected function view_data(): array {
		/** @var CustomerRepository $customers */
		$customers = $this->container->get( CustomerRepository::class );
		/** @var SettingsService $settings */
		$settings = $this->container->get( SettingsService::class );

		return array(
			'result'        => $customers->search(
				array(
					'search'    => $this->query( 's' ),
					'branch_id' => $settings->branch_id(),
					'page'      => max( 1, $this->query_int( 'paged', 1 ) ),
					'per_page'  => 20,
				)
			),
			'search'        => $this->query( 's' ),
			'note_types'    => Formatter::note_types(),
			// Gizli notlar ayrı yetkiye bağlıdır.
			'can_view_notes' => Security::can( Capabilities::VIEW_CUSTOMER_NOTES ),
			'total'         => $customers->count(),
		);
	}
}
