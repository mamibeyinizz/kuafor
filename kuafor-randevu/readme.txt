=== Kuaför Randevu ===
Contributors: kuaforrandevu
Tags: randevu, appointment, booking, kuaför, salon, güzellik, elementor
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Kadın kuaförleri ve güzellik salonları için AJAX tabanlı, ödeme sistemi içermeyen profesyonel online randevu eklentisi.

== Description ==

Kuaför Randevu, kadın kuaförleri ve güzellik salonlarının online randevu almasını sağlayan, tamamen WordPress'e özel geliştirilmiş bir eklentidir. Kurulum sihirbazı, modern yönetim paneli, Google Calendar benzeri takvim ve tek kısa kodla çalışan 7 adımlı randevu sihirbazı ile gelir.

**Öne çıkan özellikler**

* **Kurulum sihirbazı** — İşletme bilgileri, hizmetler, personeller, randevu kuralları ve bildirimler 5 adımda yapılandırılır.
* **7 adımlı randevu formu** — Kategori → Hizmetler → Personel → Tarih → Saat → Bilgiler → Onay. Sayfa yenilenmeden, tamamen AJAX ile çalışır.
* **Çoklu hizmet seçimi (sepet)** — Müşteri farklı kategorilerden istediği kadar hizmeti tek randevuda birleştirir. Her hizmete ayrı personel atanabilir; toplam süre ve toplam ücret anlık hesaplanır, hizmetler arka arkaya planlanır.
* **Hizmet vitrini kısa kodu** — `[krs_services]` ile hizmetlerinizi herhangi bir sayfada listeleyin. Üç hazır tasarım şablonu (Premium Card, Minimal Grid, Luxury Beauty) ve panelden yönetilen tam görünüm kontrolü.
* **Çakışma koruması** — Beklemede olan saatler anında rezerve edilir. Aynı personele aynı saatte ikinci randevu, veritabanı seviyesindeki benzersiz indeks sayesinde fiziksel olarak imkânsızdır.
* **Modern yönetim paneli** — Gösterge paneli, randevular, takvim (gün/hafta/ay), müşteriler, personeller, hizmetler, raporlar ve ayarlar.
* **Gizli müşteri notları** — "Kullandığı boya", "alerjisi var", "sürekli geç geliyor" gibi notlar ayrı bir yetkiye bağlıdır ve müşteriye asla gösterilmez.
* **Personel yönetimi** — Yetkili olduğu hizmetler, haftalık mesai, mola saatleri ve izin günleri.
* **Türkiye resmi tatilleri** — Sabit tarihli tatiller ve dini bayramlar otomatik olarak randevuya kapatılır.
* **KVKK uyumu** — Açık rıza onayı, IP adresi ve zaman damgasıyla birlikte kaydedilir.
* **Hizmet yönetimi** — Canlı arama, kategori ve durum süzgeci, toplu aktif/pasif, toplu silme, toplu fiyat ve süre güncelleme (sabit değer veya yüzde), CSV içe ve dışa aktarma.
* **Elementor uyumlu** — Kısa kodlarla aynı çıktıyı veren iki özel widget: Randevu Formu ve Hizmet Listesi.
* **Karanlık mod altyapısı** — Ön yüz tasarım belirteçleri açık, koyu ve otomatik (sistem tercihi) modları destekler.
* **Ödeme yok** — Kapora alınmaz, kart bilgisi istenmez, WooCommerce gerekmez.

**Kısa kodlar**

`[kuafor_randevu]` — randevu sihirbazı.
Desteklenen öznitelikler: `branch`, `category`, `service`, `staff`, `hide_prices`, `hide_staff`, `theme`, `accent`, `title`, `heading`.

`[krs_services]` — hizmet vitrini.
Desteklenen öznitelikler: `template`, `category`, `ids`, `limit`, `columns`, `columns_mobile`, `show_image`, `show_category`, `show_price`, `show_duration`, `show_staff`, `show_description`, `show_header`, `show_button`, `button_text`, `button_link`, `title`, `subtitle`, `description`, `orderby`, `order`, `hover`, `animation`, `radius`, `shadow`, `padding`, `margin`.

Örnekler:

`[krs_services category="sac" columns="4"]`
`[krs_services ids="3,7,8" template="3"]`
`[krs_services show_image="no" show_button="no" orderby="title"]` — sade fiyat listesi.

Belirtilmeyen her öznitelik, **Randevular > Hizmet Tasarımı** ekranındaki ayarı kullanmaya devam eder.

**Geliştiriciler için**

* PSR-4 otomatik yükleme, OOP mimari, SOLID prensipleri.
* Repository / Service / Controller katmanları ayrılmıştır.
* 17 action ve 20+ filtre ile genişletilebilir.
* Şablonlar tema tarafından geçersiz kılınabilir: `temaniz/kuafor-randevu/frontend/wizard.php`, `temaniz/kuafor-randevu/frontend/services.php`
* CSS tamamen BEM metodolojisiyle yazılmıştır; şablonlarda inline stil kullanılmaz. Yönetim paneli ve ön yüz stilleri birbirinden tamamen ayrıdır.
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

= Tek randevuda birden fazla hizmet alınabilir mi? =

Evet. Müşteri hizmet adımında istediği kadar hizmeti sepete ekler; farklı kategorilerden seçim yapabilir. Her hizmet için ayrı personel atanabilir, hizmetler arka arkaya planlanır ve toplam süre ile ücret anlık gösterilir. Randevular tek takip kodu altında gruplanır.

= Hizmetlerimi randevu formu olmadan listeleyebilir miyim? =

Evet. `[krs_services]` kısa kodunu herhangi bir sayfaya ekleyin; Elementor kullanıyorsanız "Hizmet Listesi" widget'ını sürükleyin. Görünümün tamamı **Randevular > Hizmet Tasarımı** ekranından yönetilir: üç tasarım şablonu, alan görünürlükleri, sütun sayıları, buton, boşluklar ve efektler. Buton tamamen kaldırılabilir, fotoğrafsız kullanılabilir, yalnızca ad veya yalnızca ad ve fiyattan oluşan bir liste elde edilebilir.

= Hizmet fiyatlarını topluca güncelleyebilir miyim? =

Evet. Hizmetler ekranında listeden istediklerinizi seçip fiyatı ya da süreyi sabit bir değere eşitleyebilir, belirli bir miktar veya yüzde kadar artırabilir ya da azaltabilirsiniz. Aynı ekranda toplu aktif/pasif, toplu silme ve CSV içe/dışa aktarma bulunur.

= Çok şubeli kullanım destekleniyor mu? =

Veritabanı şeması çok şubeli yapıya hazırdır (tüm tablolar `branch_id` taşır). Arayüz tarafı bu sürümde tek şube üzerinden çalışır.

== Screenshots ==

1. Gösterge paneli — bugünkü randevular, bekleyen onaylar, doluluk oranı ve ciro.
2. Takvim — gün, hafta ve ay görünümleri; beklemede olan randevular çizgili desenle işaretlenir.
3. Müşteri detayı — randevu geçmişi ve gizli notlar.
4. Frontend randevu sihirbazı — kart tabanlı çoklu hizmet seçimi ve sepet özeti.
5. Saat seçimi — müsait saatler yeşil, dolu saatler pasif.
6. Hizmet vitrini — üç tasarım şablonu.
7. Hizmet Tasarımı ekranı.
8. Kurulum sihirbazı.

== Changelog ==

= 1.1.0 =
* **Çoklu hizmet seçimi (sepet).** Müşteri farklı kategorilerden istediği kadar hizmeti tek randevuda birleştirebilir; her hizmete ayrı personel atanır, toplam süre ve ücret anlık hesaplanır, hizmetler arka arkaya planlanır ve tümü tek işlem (transaction) içinde çakışma kontrolünden geçer.
* **Yeni kısa kod: `[krs_services]`.** Hizmet vitrini; 27 öznitelikle tam kontrol.
* **Yeni ekran: Hizmet Tasarımı.** Üç tasarım şablonu (Premium Card, Minimal Grid, Luxury Beauty) — her biri tamamen ayrı CSS kullanır — başlık, alan görünürlükleri, buton, sütun sayıları, yuvarlaklık, gölge, boşluklar, hover ve animasyon ayarları.
* **Yeni Elementor widget'ı: Hizmet Listesi.**
* **Hizmet yönetimi yenilendi.** Canlı arama, kategori ve durum süzgeci, toplu aktif/pasif, toplu silme, toplu fiyat ve süre güncelleme, CSV içe ve dışa aktarma.
* **Hizmet düzenleme modalı yeniden yazıldı.** Masaüstünde ortalanmış iki sütunlu düzen, mobilde tam ekran; gövde kendi içinde kaydırılır, kaydet butonu her zaman görünür, ESC ile kapanır, odak modalda tutulur.
* **Arayüz baştan tasarlandı.** Yeni premium palet, yenilenen adım sihirbazı, modernleştirilen takvim, gözden geçirilmiş boşluk ve tipografi ölçeği.
* **Karanlık mod altyapısı.** Açık, koyu ve sistem tercihine uyan otomatik mod.
* **CSS tamamen yeniden yazıldı.** BEM metodolojisi, inline stil kullanımının tamamen kaldırılması, yönetim paneli ve ön yüz stillerinin tam ayrıştırılması.
* Veritabanı şeması değişmedi; mevcut kurulumlar güncelleme sonrası olduğu gibi çalışmaya devam eder.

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

= 1.1.0 =
Çoklu hizmet seçimi, `[krs_services]` hizmet vitrini, Hizmet Tasarımı ekranı ve yenilenen arayüz. Veritabanı şeması değişmedi.

= 1.0.0 =
İlk sürüm.
