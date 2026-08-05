=== Kuaför Randevu ===
Contributors: kuaforrandevu
Tags: randevu, appointment, booking, kuaför, salon, güzellik, elementor
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Kadın kuaförleri ve güzellik salonları için AJAX tabanlı, ödeme sistemi içermeyen profesyonel online randevu eklentisi.

== Description ==

Kuaför Randevu, kadın kuaförleri ve güzellik salonlarının online randevu almasını sağlayan, tamamen WordPress'e özel geliştirilmiş bir eklentidir. Kurulum sihirbazı, modern yönetim paneli, Google Calendar benzeri takvim ve tek kısa kodla çalışan 7 adımlı randevu sihirbazı ile gelir.

**Öne çıkan özellikler**

* **Kurulum sihirbazı** — İşletme bilgileri, hizmetler, personeller, randevu kuralları ve bildirimler 5 adımda yapılandırılır.
* **7 adımlı randevu formu** — Kategori → Hizmet → Personel → Tarih → Saat → Bilgiler → Onay. Sayfa yenilenmeden, tamamen AJAX ile çalışır.
* **Çakışma koruması** — Beklemede olan saatler anında rezerve edilir. Aynı personele aynı saatte ikinci randevu, veritabanı seviyesindeki benzersiz indeks sayesinde fiziksel olarak imkânsızdır.
* **Modern yönetim paneli** — Gösterge paneli, randevular, takvim (gün/hafta/ay), müşteriler, personeller, hizmetler, raporlar ve ayarlar.
* **Gizli müşteri notları** — "Kullandığı boya", "alerjisi var", "sürekli geç geliyor" gibi notlar ayrı bir yetkiye bağlıdır ve müşteriye asla gösterilmez.
* **Personel yönetimi** — Yetkili olduğu hizmetler, haftalık mesai, mola saatleri ve izin günleri.
* **Türkiye resmi tatilleri** — Sabit tarihli tatiller ve dini bayramlar otomatik olarak randevuya kapatılır.
* **KVKK uyumu** — Açık rıza onayı, IP adresi ve zaman damgasıyla birlikte kaydedilir.
* **Elementor uyumlu** — Kısa kodla aynı çıktıyı veren özel widget.
* **Ödeme yok** — Kapora alınmaz, kart bilgisi istenmez, WooCommerce gerekmez.

**Kısa kod**

`[kuafor_randevu]`

Desteklenen öznitelikler: `branch`, `category`, `service`, `staff`, `hide_prices`, `hide_staff`, `theme`, `accent`, `title`, `heading`.

**Geliştiriciler için**

* PSR-4 otomatik yükleme, OOP mimari, SOLID prensipleri.
* Repository / Service / Controller katmanları ayrılmıştır.
* 17 action ve 20+ filtre ile genişletilebilir.
* Şablonlar tema tarafından geçersiz kılınabilir: `temaniz/kuafor-randevu/frontend/wizard.php`
* Bildirim kanalları `ChannelInterface` üzerinden eklenir; SMS, WhatsApp ve e-posta altyapısı hazırdır.

== Installation ==

1. Eklenti klasörünü `/wp-content/plugins/` dizinine yükleyin.
2. WordPress panelinden eklentiyi etkinleştirin.
3. Otomatik açılan kurulum sihirbazını tamamlayın.
4. Randevu formunu göstermek istediğiniz sayfaya `[kuafor_randevu]` kısa kodunu ekleyin.

== Frequently Asked Questions ==

= Beklemede olan randevunun saati başkası tarafından seçilebilir mi? =

Hayır. Müşteri randevusunu oluşturduğu anda saat rezerve edilir. Yönetici randevuyu reddederse saat otomatik olarak yeniden açılır.

= Aynı anda iki kişi aynı saati seçerse ne olur? =

Yalnızca biri kaydedilir. Koruma iki katmanlıdır: işlem (transaction) içinde satır kilidi ve `slot_hash` sütunundaki benzersiz indeks. İkinci istek anlaşılır bir hata alır ve saat ızgarası otomatik tazelenir.

= Ödeme veya kapora alınıyor mu? =

Hayır. Eklenti bilinçli olarak ödeme içermez; kart bilgisi istemez ve WooCommerce gerektirmez.

= SMS ve WhatsApp bildirimleri çalışıyor mu? =

Bu sürümde entegrasyon bulunmamaktadır. Altyapı hazırdır: Ayarlar > Bildirimler ekranından API anahtarınızı girip bir gönderim sürücüsü bağladığınızda, çekirdek kodda hiçbir değişiklik yapmadan devreye girer.

= Müşteri randevusunu iptal edebilir mi? =

Varsayılan olarak hayır. Ayarlar > Randevu Kuralları ekranından açabilirsiniz.

= Eklentiyi silersem verilerim kaybolur mu? =

Hayır. Randevu ve müşteri verileri varsayılan olarak korunur. Tüm verilerin silinmesini istiyorsanız `wp-config.php` dosyanıza `define( 'KFR_REMOVE_ALL_DATA', true );` satırını ekleyin.

= Çok şubeli kullanım destekleniyor mu? =

Veritabanı şeması çok şubeli yapıya hazırdır (tüm tablolar `branch_id` taşır). Arayüz tarafı bu sürümde tek şube üzerinden çalışır.

== Screenshots ==

1. Gösterge paneli — bugünkü randevular, bekleyen onaylar, doluluk oranı ve ciro.
2. Takvim — gün, hafta ve ay görünümleri; beklemede olan randevular çizgili desenle işaretlenir.
3. Müşteri detayı — randevu geçmişi ve gizli notlar.
4. Frontend randevu sihirbazı — kart tabanlı hizmet seçimi.
5. Saat seçimi — müsait saatler yeşil, dolu saatler pasif.
6. Kurulum sihirbazı.

== Changelog ==

= 1.0.0 =
* İlk sürüm.
* 5 adımlı kurulum sihirbazı.
* 7 adımlı frontend randevu sihirbazı ve `[kuafor_randevu]` kısa kodu.
* Elementor widget'ı.
* Gösterge paneli, randevu listesi, gün/hafta/ay takvimi, müşteri yönetimi, personel yönetimi, hizmet yönetimi, raporlar ve ayarlar.
* Çift katmanlı çakışma koruması (transaction + benzersiz indeks).
* Gizli müşteri notları ve ayrı yetkilendirme.
* Türkiye resmi tatilleri ve dini bayram hesabı.
* Randevu denetim izi (audit log).
* KVKK onay kaydı.
* Modüler bildirim altyapısı (panel aktif; e-posta, SMS ve WhatsApp hazır).

== Upgrade Notice ==

= 1.0.0 =
İlk sürüm.
