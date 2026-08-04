<?php
/**
 * Alan doğrulama.
 *
 * @package KuaforRandevu\Support
 */

declare( strict_types = 1 );

namespace KuaforRandevu\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hata toplayıcı doğrulayıcı.
 *
 * Temizleme (Sanitizer) ile doğrulama bilinçli olarak ayrılmıştır:
 * temizleme veriyi güvenli hâle getirir, doğrulama ise iş kuralına
 * uygunluğunu denetler ve kullanıcıya anlamlı hata üretir.
 */
final class Validator {

	/**
	 * Alan adı => hata mesajı.
	 *
	 * @var array<string, string>
	 */
	private array $errors = array();

	/**
	 * Alanın dolu olmasını zorunlu kılar.
	 *
	 * @param string $field Alan adı.
	 * @param mixed  $value Değer.
	 * @param string $label Kullanıcıya gösterilecek etiket.
	 * @return self
	 */
	public function required( string $field, $value, string $label ): self {
		$empty = is_string( $value ) ? ( '' === trim( $value ) ) : empty( $value );

		if ( $empty ) {
			/* translators: %s: alan adı */
			$this->add( $field, sprintf( __( '%s alanı zorunludur.', 'kuafor-randevu' ), $label ) );
		}

		return $this;
	}

	/**
	 * Metin uzunluğunu denetler.
	 *
	 * @param string $field Alan adı.
	 * @param string $value Değer.
	 * @param string $label Etiket.
	 * @param int    $min   Asgari uzunluk.
	 * @param int    $max   Azami uzunluk.
	 * @return self
	 */
	public function length( string $field, string $value, string $label, int $min = 0, int $max = 191 ): self {
		if ( isset( $this->errors[ $field ] ) ) {
			return $this;
		}

		$length = mb_strlen( trim( $value ) );

		if ( $length > 0 && $length < $min ) {
			$this->add(
				$field,
				/* translators: 1: alan adı, 2: asgari karakter sayısı */
				sprintf( __( '%1$s en az %2$d karakter olmalıdır.', 'kuafor-randevu' ), $label, $min )
			);
		} elseif ( $length > $max ) {
			$this->add(
				$field,
				/* translators: 1: alan adı, 2: azami karakter sayısı */
				sprintf( __( '%1$s en fazla %2$d karakter olabilir.', 'kuafor-randevu' ), $label, $max )
			);
		}

		return $this;
	}

	/**
	 * Türkiye cep telefonu biçimini denetler.
	 *
	 * Normalleştirilmiş numara 10 haneli olmalı ve 5 ile başlamalıdır.
	 *
	 * @param string $field         Alan adı.
	 * @param string $normalized    Sanitizer::phone() çıktısı.
	 * @param bool   $strict_mobile Yalnızca cep telefonu kabul edilsin mi?
	 * @return self
	 */
	public function phone( string $field, string $normalized, bool $strict_mobile = true ): self {
		if ( isset( $this->errors[ $field ] ) ) {
			return $this;
		}

		if ( '' === $normalized ) {
			return $this;
		}

		$valid = $strict_mobile
			? (bool) preg_match( '/^5\d{9}$/', $normalized )
			: (bool) preg_match( '/^\d{10,15}$/', $normalized );

		if ( ! $valid ) {
			$this->add( $field, __( 'Geçerli bir telefon numarası giriniz. Örnek: 0532 123 45 67', 'kuafor-randevu' ) );
		}

		return $this;
	}

	/**
	 * E-posta biçimini denetler.
	 *
	 * @param string $field    Alan adı.
	 * @param string $value    Değer.
	 * @param bool   $required Zorunlu mu?
	 * @return self
	 */
	public function email( string $field, string $value, bool $required = false ): self {
		if ( isset( $this->errors[ $field ] ) ) {
			return $this;
		}

		if ( '' === $value ) {
			if ( $required ) {
				$this->add( $field, __( 'E-posta adresi zorunludur.', 'kuafor-randevu' ) );
			}

			return $this;
		}

		if ( ! is_email( $value ) ) {
			$this->add( $field, __( 'Geçerli bir e-posta adresi giriniz.', 'kuafor-randevu' ) );
		}

		return $this;
	}

	/**
	 * Değerin pozitif bir kimlik olmasını zorunlu kılar.
	 *
	 * @param string $field Alan adı.
	 * @param int    $value Değer.
	 * @param string $label Etiket.
	 * @return self
	 */
	public function id( string $field, int $value, string $label ): self {
		if ( $value <= 0 ) {
			/* translators: %s: alan adı */
			$this->add( $field, sprintf( __( 'Geçerli bir %s seçiniz.', 'kuafor-randevu' ), $label ) );
		}

		return $this;
	}

	/**
	 * Tarih biçimini denetler.
	 *
	 * @param string $field Alan adı.
	 * @param string $value Değer.
	 * @return self
	 */
	public function date( string $field, string $value ): self {
		if ( isset( $this->errors[ $field ] ) ) {
			return $this;
		}

		if ( '' !== $value && ! DateTimeHelper::is_valid_date( $value ) ) {
			$this->add( $field, __( 'Geçerli bir tarih seçiniz.', 'kuafor-randevu' ) );
		}

		return $this;
	}

	/**
	 * Saat biçimini denetler.
	 *
	 * @param string $field Alan adı.
	 * @param string $value Değer.
	 * @return self
	 */
	public function time( string $field, string $value ): self {
		if ( isset( $this->errors[ $field ] ) ) {
			return $this;
		}

		if ( '' !== $value && ! DateTimeHelper::is_valid_time( $value ) ) {
			$this->add( $field, __( 'Geçerli bir saat seçiniz.', 'kuafor-randevu' ) );
		}

		return $this;
	}

	/**
	 * Koşul sağlanmazsa hata ekler.
	 *
	 * @param bool   $condition Koşul (true ise geçerli).
	 * @param string $field     Alan adı.
	 * @param string $message   Hata mesajı.
	 * @return self
	 */
	public function assert( bool $condition, string $field, string $message ): self {
		if ( ! $condition ) {
			$this->add( $field, $message );
		}

		return $this;
	}

	/**
	 * Hata ekler (aynı alan için ilk hata korunur).
	 *
	 * @param string $field   Alan adı.
	 * @param string $message Mesaj.
	 * @return self
	 */
	public function add( string $field, string $message ): self {
		if ( ! isset( $this->errors[ $field ] ) ) {
			$this->errors[ $field ] = $message;
		}

		return $this;
	}

	/**
	 * Hata var mı?
	 *
	 * @return bool
	 */
	public function fails(): bool {
		return ! empty( $this->errors );
	}

	/**
	 * Tüm hataları döndürür.
	 *
	 * @return array<string, string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * İlk hata mesajını döndürür.
	 *
	 * @return string
	 */
	public function first_error(): string {
		foreach ( $this->errors as $message ) {
			return $message;
		}

		return '';
	}
}
