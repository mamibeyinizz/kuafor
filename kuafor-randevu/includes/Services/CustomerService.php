<?php
/**
 * Müşteri iş mantığı.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Models\Customer;
use KuaforRandevu\Repositories\CustomerRepository;
use KuaforRandevu\Support\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Müşteri eşleştirme, oluşturma ve istatistik yönetimi.
 */
final class CustomerService {

	/**
	 * Müşteri deposu.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $customers;

	/**
	 * Ayar servisi.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Kurucu.
	 *
	 * @param CustomerRepository $customers Müşteri deposu.
	 * @param SettingsService    $settings  Ayarlar.
	 */
	public function __construct( CustomerRepository $customers, SettingsService $settings ) {
		$this->customers = $customers;
		$this->settings  = $settings;
	}

	/**
	 * Telefona göre müşteriyi bulur, yoksa oluşturur.
	 *
	 * Telefon numarası doğal anahtardır: aynı numaradan gelen ikinci
	 * randevu yeni müşteri kaydı oluşturmaz, mevcut kayda bağlanır.
	 * Böylece müşteri geçmişi ve gizli notlar tek yerde toplanır.
	 *
	 * @param array<string, mixed> $data Müşteri verisi.
	 * @return Customer|null
	 */
	public function find_or_create( array $data ): ?Customer {
		$phone     = (string) ( $data['phone'] ?? '' );
		$branch_id = (int) ( $data['branch_id'] ?? $this->settings->branch_id() );

		if ( '' === $phone ) {
			return null;
		}

		$existing = $this->customers->find_by_phone( $phone, $branch_id );

		if ( $existing instanceof Customer ) {
			$this->update_contact_details( $existing, $data );

			return $existing;
		}

		$now = current_time( 'mysql' );

		$id = $this->customers->insert(
			array(
				'branch_id'         => $branch_id,
				'user_id'           => get_current_user_id(),
				'first_name'        => (string) ( $data['first_name'] ?? '' ),
				'last_name'         => (string) ( $data['last_name'] ?? '' ),
				'phone'             => $phone,
				'email'             => (string) ( $data['email'] ?? '' ),
				'kvkk_consent'      => ! empty( $data['kvkk_consent'] ) ? 1 : 0,
				'kvkk_consent_at'   => ! empty( $data['kvkk_consent'] ) ? $now : null,
				'marketing_consent' => ! empty( $data['marketing_consent'] ) ? 1 : 0,
			)
		);

		if ( $id <= 0 ) {
			return null;
		}

		$customer = $this->customers->find( $id );

		if ( $customer instanceof Customer ) {
			/**
			 * Yeni müşteri oluşturulduğunda tetiklenir.
			 *
			 * @param Customer $customer Müşteri.
			 */
			do_action( 'kfr_customer_created', $customer );
		}

		return $customer instanceof Customer ? $customer : null;
	}

	/**
	 * Mevcut müşterinin iletişim bilgilerini tazeler.
	 *
	 * Yalnızca boş olan alanlar veya isim değişikliği güncellenir;
	 * yönetici tarafından girilmiş veriler gereksiz yere ezilmez.
	 *
	 * @param Customer             $customer Müşteri.
	 * @param array<string, mixed> $data     Yeni veri.
	 * @return void
	 */
	private function update_contact_details( Customer $customer, array $data ): void {
		$update = array();

		$first = trim( (string) ( $data['first_name'] ?? '' ) );
		$last  = trim( (string) ( $data['last_name'] ?? '' ) );
		$email = trim( (string) ( $data['email'] ?? '' ) );

		if ( '' !== $first && $first !== (string) $customer->get( 'first_name' ) ) {
			$update['first_name'] = $first;
		}

		if ( '' !== $last && $last !== (string) $customer->get( 'last_name' ) ) {
			$update['last_name'] = $last;
		}

		if ( '' !== $email && '' === (string) $customer->get( 'email' ) ) {
			$update['email'] = $email;
		}

		// KVKK onayı her randevuda tazelenir (yasal ispat yükü işletmede).
		if ( ! empty( $data['kvkk_consent'] ) ) {
			$update['kvkk_consent']    = 1;
			$update['kvkk_consent_at'] = current_time( 'mysql' );
		}

		if ( ! empty( $update ) ) {
			$this->customers->update( $customer->id(), $update );
			$customer->hydrate( $update );
		}
	}

	/**
	 * Müşterinin randevu almasının engellenip engellenmediğini denetler.
	 *
	 * @param Customer $customer Müşteri.
	 * @return array{allowed: bool, reason: string}
	 */
	public function check_booking_eligibility( Customer $customer ): array {
		if ( $customer->get( 'is_blocked' ) ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Randevu talebiniz alınamadı. Lütfen salonumuzla iletişime geçiniz.', 'kuafor-randevu' ),
			);
		}

		$rules = $this->settings->booking_rules();
		$limit = (int) ( $rules['block_after_no_show'] ?? 0 );

		if ( $limit > 0 && (int) $customer->get( 'no_show_count', 0 ) >= $limit ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Randevu talebiniz alınamadı. Lütfen salonumuzla iletişime geçiniz.', 'kuafor-randevu' ),
			);
		}

		return array(
			'allowed' => true,
			'reason'  => '',
		);
	}

	/**
	 * Müşteri istatistiklerini tazeler.
	 *
	 * @param int $customer_id Müşteri kimliği.
	 * @return void
	 */
	public function refresh_stats( int $customer_id ): void {
		$this->customers->refresh_stats( $customer_id );
	}

	/**
	 * Yeni randevu için hız sınırı denetimi.
	 *
	 * IP ve telefon birlikte değerlendirilir: aynı numaradan arka
	 * arkaya sahte talep gönderilmesini engeller.
	 *
	 * @param string $phone Normalleştirilmiş telefon.
	 * @return bool Sınır aşılmadıysa true.
	 */
	public function check_rate_limit( string $phone ): bool {
		return Security::check_rate_limit( 'create_appointment', 5, 10 * MINUTE_IN_SECONDS, $phone );
	}
}
