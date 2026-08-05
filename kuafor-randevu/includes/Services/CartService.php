<?php
/**
 * Çoklu hizmet sepeti.
 *
 * @package KuaforRandevu\Services
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Services;

use KuaforRandevu\Models\Service;
use KuaforRandevu\Models\Staff;
use KuaforRandevu\Repositories\ServiceRepository;
use KuaforRandevu\Repositories\StaffRepository;
use KuaforRandevu\Support\Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sepete eklenen hizmetleri doğrular, sıralar ve toplamları hesaplar.
 *
 * Sepet kalemleri arka arkaya (sıralı) uygulanır: ilk hizmet seçilen
 * saatte başlar, ikincisi ilkinin bitiminde, üçüncüsü ikincinin
 * bitiminde... Her kalemin kendi personeli olabilir.
 */
final class CartService {

	/** Bir sepette izin verilen azami hizmet sayısı. */
	public const MAX_ITEMS = 8;

	/**
	 * Hizmet deposu.
	 *
	 * @var ServiceRepository
	 */
	private ServiceRepository $services;

	/**
	 * Personel deposu.
	 *
	 * @var StaffRepository
	 */
	private StaffRepository $staff;

	/**
	 * Kurucu.
	 *
	 * @param ServiceRepository $services Hizmet deposu.
	 * @param StaffRepository   $staff    Personel deposu.
	 */
	public function __construct( ServiceRepository $services, StaffRepository $staff ) {
		$this->services = $services;
		$this->staff    = $staff;
	}

	/**
	 * Ham sepet girdisini doğrulanmış kalemlere dönüştürür.
	 *
	 * Girdi biçimi: [ ['service_id' => 3, 'staff_id' => 0], ... ]
	 * staff_id = 0 → "fark etmez", uygun ilk personel atanır.
	 *
	 * @param array<int, array<string, mixed>> $raw Ham kalemler.
	 * @return array{items: array<int, array<string, mixed>>, errors: string[]}
	 */
	public function build( array $raw ): array {
		$items  = array();
		$errors = array();
		$seen   = array();

		if ( empty( $raw ) ) {
			return array(
				'items'  => array(),
				'errors' => array( __( 'Lütfen en az bir hizmet seçiniz.', 'kuafor-randevu' ) ),
			);
		}

		if ( count( $raw ) > self::MAX_ITEMS ) {
			return array(
				'items'  => array(),
				'errors' => array(
					sprintf(
						/* translators: %d: azami hizmet sayısı */
						__( 'Tek randevuda en fazla %d hizmet seçebilirsiniz.', 'kuafor-randevu' ),
						self::MAX_ITEMS
					),
				),
			);
		}

		foreach ( array_values( $raw ) as $index => $entry ) {
			$service_id = isset( $entry['service_id'] ) ? absint( $entry['service_id'] ) : 0;
			$staff_id   = isset( $entry['staff_id'] ) ? absint( $entry['staff_id'] ) : 0;

			if ( $service_id <= 0 ) {
				continue;
			}

			// Aynı hizmet iki kez eklenemez.
			if ( isset( $seen[ $service_id ] ) ) {
				continue;
			}

			$seen[ $service_id ] = true;

			$service = $this->services->find( $service_id );

			if ( ! $service instanceof Service || ! $service->get( 'is_active' ) ) {
				$errors[] = __( 'Seçilen hizmetlerden biri artık mevcut değil.', 'kuafor-randevu' );
				continue;
			}

			// Personel seçildiyse bu hizmeti verebildiğini doğrula.
			if ( $staff_id > 0 && ! $this->staff->can_perform( $staff_id, $service_id ) ) {
				$errors[] = sprintf(
					/* translators: %s: hizmet adı */
					__( '"%s" hizmeti için seçtiğiniz personel bu hizmeti vermemektedir.', 'kuafor-randevu' ),
					(string) $service->get( 'name' )
				);
				continue;
			}

			// Hizmeti verebilen hiç personel yoksa sepete alınamaz.
			if ( 0 === $staff_id && empty( $this->staff->get_by_service( $service_id ) ) ) {
				$errors[] = sprintf(
					/* translators: %s: hizmet adı */
					__( '"%s" hizmetini verebilecek personel bulunmuyor.', 'kuafor-randevu' ),
					(string) $service->get( 'name' )
				);
				continue;
			}

			$pricing = $this->resolve_pricing( $service, $staff_id );

			$items[] = array(
				'service_id'    => $service_id,
				'staff_id'      => $staff_id,
				'service'       => $service,
				'service_name'  => (string) $service->get( 'name' ),
				'duration'      => $pricing['duration'],
				'price'         => $pricing['price'],
				'buffer_before' => (int) $service->get( 'buffer_before', 0 ),
				'buffer_after'  => (int) $service->get( 'buffer_after', 0 ),
				'sort_order'    => $index,
			);
		}

		if ( empty( $items ) && empty( $errors ) ) {
			$errors[] = __( 'Lütfen en az bir geçerli hizmet seçiniz.', 'kuafor-randevu' );
		}

		return array(
			'items'  => $items,
			'errors' => $errors,
		);
	}

	/**
	 * Sepet kalemlerine başlangıç saatinden itibaren zaman ofseti atar.
	 *
	 * Kalem k, kendinden önceki kalemlerin süreleri (tamponlar dahil)
	 * kadar geciktirilir.
	 *
	 * @param array<int, array<string, mixed>> $items         Sepet kalemleri.
	 * @param int                              $start_minutes Başlangıç (dakika).
	 * @return array<int, array<string, mixed>> Ofsetlenmiş kalemler.
	 */
	public function schedule( array $items, int $start_minutes ): array {
		$cursor = $start_minutes;

		foreach ( $items as $index => $item ) {
			$duration = (int) $item['duration'];

			$items[ $index ]['start_minutes'] = $cursor;
			$items[ $index ]['end_minutes']   = $cursor + $duration;

			// Çakışma bloğu tamponları da kapsar.
			$items[ $index ]['block_start'] = $cursor - (int) $item['buffer_before'];
			$items[ $index ]['block_end']   = $cursor + $duration + (int) $item['buffer_after'];

			// Sonraki hizmet, bu hizmetin temizlik payından sonra başlar.
			$cursor += $duration + (int) $item['buffer_after'];
		}

		return $items;
	}

	/**
	 * Sepetin toplam süresini döndürür (tamponlar dahil).
	 *
	 * @param array<int, array<string, mixed>> $items Kalemler.
	 * @return int Dakika.
	 */
	public function total_duration( array $items ): int {
		$total = 0;

		foreach ( $items as $index => $item ) {
			$total += (int) $item['duration'];

			// Son kalem hariç aradaki temizlik payları da süreye dahildir.
			if ( $index < count( $items ) - 1 ) {
				$total += (int) $item['buffer_after'];
			}
		}

		return $total;
	}

	/**
	 * Sepetin toplam ücretini döndürür.
	 *
	 * @param array<int, array<string, mixed>> $items Kalemler.
	 * @return float
	 */
	public function total_price( array $items ): float {
		$total = 0.0;

		foreach ( $items as $item ) {
			$total += (float) $item['price'];
		}

		return round( $total, 2 );
	}

	/**
	 * Sepeti frontend'e uygun özet biçimine dönüştürür.
	 *
	 * @param array<int, array<string, mixed>> $items Kalemler.
	 * @return array<string, mixed>
	 */
	public function summarize( array $items ): array {
		$lines = array();

		foreach ( $items as $item ) {
			$staff_name = __( 'Fark etmez', 'kuafor-randevu' );

			if ( (int) $item['staff_id'] > 0 ) {
				$member = $this->staff->find( (int) $item['staff_id'] );

				if ( $member instanceof Staff ) {
					$staff_name = $member->full_name();
				}
			}

			$lines[] = array(
				'service_id'     => (int) $item['service_id'],
				'name'           => (string) $item['service_name'],
				'staff_id'       => (int) $item['staff_id'],
				'staff_name'     => $staff_name,
				'duration'       => (int) $item['duration'],
				'duration_label' => Formatter::duration( (int) $item['duration'] ),
				'price'          => (float) $item['price'],
				'price_label'    => Formatter::price( (float) $item['price'] ),
			);
		}

		$duration = $this->total_duration( $items );
		$price    = $this->total_price( $items );

		return array(
			'items'                => $lines,
			'count'                => count( $lines ),
			'total_duration'       => $duration,
			'total_duration_label' => Formatter::duration( $duration ),
			'total_price'          => $price,
			'total_price_label'    => Formatter::price( $price ),
		);
	}

	/**
	 * Hizmet fiyat ve süresini personel istisnalarıyla çözümler.
	 *
	 * Tek hizmetli akıştaki hesapla birebir aynı kuralları uygular;
	 * kampanya modülü aynı filtrelere bağlanabilir.
	 *
	 * @param Service $service  Hizmet.
	 * @param int     $staff_id Personel kimliği (0 = henüz atanmadı).
	 * @return array{duration: int, price: float}
	 */
	public function resolve_pricing( Service $service, int $staff_id ): array {
		$duration = (int) $service->get( 'duration', 30 );
		$price    = $service->effective_price();

		if ( $staff_id > 0 ) {
			$override = $this->staff->get_service_override( $staff_id, $service->id() );

			if ( null !== $override ) {
				if ( null !== $override['duration_override'] ) {
					$duration = (int) $override['duration_override'];
				}

				if ( null !== $override['price_override'] ) {
					$price = (float) $override['price_override'];
				}
			}
		}

		/** Kampanya/indirim modülünün bağlantı noktaları. */
		$duration = max( 5, (int) apply_filters( 'kfr_service_duration', $duration, $service, $staff_id ) );
		$price    = max( 0.0, (float) apply_filters( 'kfr_service_price', $price, $service, $staff_id ) );

		return array(
			'duration' => $duration,
			'price'    => $price,
		);
	}
}
