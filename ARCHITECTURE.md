# Kuaför Randevu — Mimari Dokümanı

> **Eklenti:** Kuaför Randevu — Kadın Kuaförü & Güzellik Salonu Randevu Sistemi
> **Namespace:** `KuaforRandevu\`
> **Tablo öneki:** `{$wpdb->prefix}kfr_`
> **Metin alanı (text domain):** `kuafor-randevu`
> **Minimum:** PHP 7.4 · WordPress 5.8 · MySQL 5.7 / MariaDB 10.3

---

## 1. Tasarım İlkeleri

| İlke | Uygulama |
|---|---|
| **SRP** | Her sınıfın tek sorumluluğu var: `Repository` = veri erişimi, `Service` = iş kuralı, `Controller` = istek/yanıt, `Model` = veri taşıyıcı. |
| **OCP** | Bildirim kanalları `ChannelInterface` üzerinden eklenir; çekirdek kod değişmez. Yeni kanal = yeni sınıf + 1 filtre. |
| **LSP** | Tüm repository'ler `AbstractRepository` sözleşmesini bozmadan genişletir. |
| **ISP** | `ChannelInterface`, `ServiceProviderInterface`, `RendersTemplate` gibi dar arayüzler. |
| **DIP** | Sınıflar somut `wpdb`'ye değil, repository soyutlamasına bağlanır; bağımlılıklar `Container` üzerinden enjekte edilir. |
| **Güvenlik** | Her yazma işleminde nonce + capability + sanitize; her çıktıda escape; her sorguda `$wpdb->prepare()`. |
| **İzolasyon** | Tüm CSS sınıfları `kfr-` önekli, wizard kökü `#kfr-wizard` altında scope'lanmış. Tema çakışması yok. |

---

## 2. Dosya Yapısı

```
kuafor-randevu/
├── kuafor-randevu.php                  # Bootstrap: sabitler, autoloader, activation hook
├── uninstall.php                       # Temiz kaldırma (opsiyonel veri silme)
├── readme.txt                          # WordPress.org standardı
├── composer.json                       # PSR-4 autoload tanımı
├── ARCHITECTURE.md                     # (bu doküman)
│
├── includes/
│   ├── Core/
│   │   ├── Autoloader.php              # Composer'sız PSR-4 fallback
│   │   ├── Container.php               # Hafif DI konteyneri (lazy singleton)
│   │   ├── Plugin.php                  # Ana orkestratör, servis kayıtları
│   │   ├── Activator.php               # Aktivasyon: kurulum + rol + cron
│   │   ├── Deactivator.php             # Deaktivasyon: cron temizliği
│   │   ├── Installer.php               # dbDelta şeması + seed veriler
│   │   ├── Migrator.php                # Sürümlü şema göçleri
│   │   ├── Capabilities.php            # Özel yetkiler + rol yönetimi
│   │   ├── Assets.php                  # CSS/JS kayıt & koşullu yükleme
│   │   └── Cron.php                    # Zamanlanmış görevler
│   │
│   ├── Models/
│   │   ├── AbstractModel.php           # ArrayAccess + hydrate + toArray
│   │   ├── Branch.php                  # Şube (çok şubeli yapıya hazır)
│   │   ├── Category.php
│   │   ├── Service.php
│   │   ├── Staff.php
│   │   ├── Customer.php
│   │   ├── Appointment.php             # Durum makinesi sabitleri
│   │   ├── CustomerNote.php
│   │   └── Holiday.php
│   │
│   ├── Repositories/
│   │   ├── AbstractRepository.php      # CRUD + prepare + sayfalama
│   │   ├── BranchRepository.php
│   │   ├── CategoryRepository.php
│   │   ├── ServiceRepository.php
│   │   ├── StaffRepository.php         # + staff_services / schedules / timeoff
│   │   ├── CustomerRepository.php
│   │   ├── CustomerNoteRepository.php
│   │   ├── AppointmentRepository.php   # + overlap & FOR UPDATE sorguları
│   │   ├── HolidayRepository.php
│   │   └── NotificationRepository.php
│   │
│   ├── Services/
│   │   ├── SettingsService.php         # Ayarların tek doğruluk kaynağı
│   │   ├── ScheduleService.php         # Salon + personel çalışma takvimi çözümleme
│   │   ├── AvailabilityService.php     # Slot üretimi, dolu/boş hesabı (tekil + sepet)
│   │   ├── CartService.php             # Çoklu hizmet sepeti: doğrulama + sıralı planlama
│   │   ├── BookingService.php          # Randevu oluştur/onayla/reddet (transaction)
│   │   ├── CustomerService.php         # Müşteri eşleştirme/oluşturma, istatistik
│   │   ├── ReportService.php           # Dashboard & rapor sorguları
│   │   └── HolidayService.php          # TR resmi tatilleri (dinamik hesap)
│   │
│   ├── Notifications/
│   │   ├── ChannelInterface.php        # send(NotificationEvent): bool
│   │   ├── NotificationEvent.php       # DTO: tip, randevu, alıcı, payload
│   │   ├── NotificationManager.php     # Kanal kayıt/dispatch (event bus)
│   │   └── Channels/
│   │       ├── AdminPanelChannel.php   # AKTİF — panel bildirimi
│   │       ├── EmailChannel.php        # HAZIR-PASİF — wp_mail iskeleti
│   │       ├── SmsChannel.php          # HAZIR-PASİF — API anahtarı bekliyor
│   │       └── WhatsAppChannel.php     # HAZIR-PASİF — API anahtarı bekliyor
│   │
│   ├── Admin/
│   │   ├── AdminMenu.php               # Menü + sayfa yönlendirme
│   │   ├── AdminNotices.php            # Kurulum uyarısı, bekleyen randevu rozeti
│   │   ├── Exporter.php                # CSV dışa aktarma (randevu, müşteri, hizmet)
│   │   └── Pages/
│   │       ├── AbstractPage.php
│   │       ├── DashboardPage.php
│   │       ├── AppointmentsPage.php
│   │       ├── CalendarPage.php
│   │       ├── CustomersPage.php
│   │       ├── StaffPage.php
│   │       ├── ServicesPage.php
│   │       ├── ServiceDesignPage.php
│   │       ├── ReportsPage.php
│   │       └── SettingsPage.php
│   │
│   ├── Frontend/
│   │   ├── Shortcode.php               # [kuafor_randevu]
│   │   ├── ServicesShortcode.php       # [krs_services] — hizmet vitrini
│   │   ├── WizardRenderer.php          # Adım HTML üretimi
│   │   └── Elementor/
│   │       ├── ElementorLoader.php     # Widget kaydı + kategori
│   │       ├── BookingWidget.php       # Sihirbaz widget sarmalayıcı
│   │       └── ServicesWidget.php      # Vitrin widget sarmalayıcı
│   │
│   ├── Ajax/
│   │   ├── AbstractAjaxController.php  # nonce + cap + rate-limit + JSON zarfı
│   │   ├── PublicAjaxController.php    # Wizard uçları (nopriv + priv)
│   │   └── AdminAjaxController.php     # Panel uçları (cap korumalı)
│   │
│   ├── Setup/
│   │   ├── SetupWizard.php             # 5 adımlı kurulum sihirbazı
│   │   └── SetupSteps.php              # Adım tanımları & kaydediciler
│   │
│   └── Support/
│       ├── Sanitizer.php               # Tip bazlı temizleme yardımcıları
│       ├── Validator.php               # Alan doğrulama + TR telefon
│       ├── DateTimeHelper.php          # WP saat dilimi güvenli tarih işlemleri
│       ├── Formatter.php               # Para, süre, tarih biçimleme
│       ├── Security.php                # Nonce/cap/rate-limit sarmalayıcıları
│       ├── Template.php                # Tema-override destekli şablon yükleyici
│       └── Logger.php                  # Denetim kaydı (appointment_logs)
│
├── assets/
│   ├── css/                            # ── FRONTEND ──
│   │   ├── frontend.css                # Tasarım belirteçleri + scope reset + dark mode
│   │   ├── wizard.css                  # Randevu sihirbazı (BEM)
│   │   ├── services.css                # Hizmet vitrini + 3 ayrı şablon bloğu (BEM)
│   │   │                               # ── ADMIN ──
│   │   ├── admin.css                   # SaaS panel (modal, tablo, takvim, toplu işlem)
│   │   └── setup.css                   # Kurulum sihirbazı
│   └── js/
│       ├── wizard.js                   # Sepet state machine + AJAX
│       ├── services.js                 # Vitrin → sihirbaz köprüsü (CustomEvent)
│       ├── admin.js                    # Panel etkileşimleri + modal + hizmet yönetimi
│       ├── calendar.js                 # Gün/Hafta/Ay takvimi (bağımlılıksız)
│       └── setup.js                    # Kurulum sihirbazı
│
├── templates/
│   ├── frontend/wizard.php             # Sihirbaz kabuğu (tema override edilebilir)
│   ├── frontend/services.php           # Vitrin kabuğu (tema override edilebilir)
│   ├── admin/*.php                     # Panel ekranları
│   └── setup/*.php                     # Kurulum adımları
│
└── languages/kuafor-randevu.pot
```

---

## 3. Veritabanı Şeması

Tüm tablolar `{$wpdb->prefix}kfr_` önekli, `utf8mb4_unicode_ci`, InnoDB.

### 3.1 İlişki Diyagramı

```
                     ┌──────────────┐
                     │  kfr_branches│  (çok şubeli yapıya hazır)
                     └──────┬───────┘
        ┌───────────────────┼────────────────────┬──────────────────┐
        │                   │                    │                  │
┌───────▼────────┐  ┌───────▼──────┐   ┌─────────▼──────┐  ┌────────▼───────┐
│ kfr_categories │  │  kfr_staff   │   │ kfr_customers  │  │  kfr_holidays  │
└───────┬────────┘  └──┬────────┬──┘   └────┬───────────┘  └────────────────┘
        │              │        │           │
┌───────▼────────┐     │        │      ┌────▼──────────────┐
│  kfr_services  │     │        │      │ kfr_customer_notes│ (gizli admin notu)
└───────┬────────┘     │        │      └───────────────────┘
        │              │        │
        │   ┌──────────▼─────┐  │  ┌──────────────────────┐
        └──►│kfr_staff_servs │  └─►│ kfr_staff_schedules  │ (haftalık mesai)
            │   (pivot M:N)  │     ├──────────────────────┤
            └────────────────┘     │  kfr_staff_timeoff   │ (izin aralıkları)
                                   └──────────────────────┘
        ┌──────────────────────────────────────────────────┐
        │              kfr_appointments                    │
        │  branch_id, customer_id, staff_id, service_id    │
        │  slot_hash (UNIQUE, NULL) ◄── çakışma kilidi     │
        └───────┬──────────────────────────────┬───────────┘
                │                              │
    ┌───────────▼────────────┐   ┌─────────────▼──────────┐
    │ kfr_appointment_items  │   │ kfr_appointment_logs   │
    │ (çoklu hizmet — ileri) │   │ (denetim izi)          │
    └────────────────────────┘   └────────────────────────┘

                     ┌──────────────────────┐
                     │  kfr_notifications   │ (panel bildirim kuyruğu)
                     └──────────────────────┘
```

### 3.2 Tablolar

#### `kfr_branches` — Şubeler
| Sütun | Tip | Not |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `name` | VARCHAR(191) | Salon adı |
| `slug` | VARCHAR(191) UNIQUE | |
| `phone` / `whatsapp` | VARCHAR(32) | |
| `email` | VARCHAR(191) | |
| `address` | TEXT | |
| `map_url` | TEXT | Google Maps embed/link |
| `latitude`/`longitude` | DECIMAL(10,7) | |
| `logo_id` | BIGINT UNSIGNED | WP media ID |
| `timezone` | VARCHAR(64) | |
| `business_hours` | LONGTEXT (JSON) | 7 gün × {open, close, closed, breaks[]} |
| `is_active` | TINYINT(1) | |
| `created_at`/`updated_at` | DATETIME | |

> Tek şubeli kurulumda `id=1` otomatik oluşturulur. Çok şubeli sürüm için tek satır ekleme yeterli.

#### `kfr_categories` — Hizmet kategorileri
`id`, `branch_id`, `name`, `slug`, `description`, `image_id`, `color` (CHAR7, takvim rengi), `sort_order`, `is_active`, timestamps
**İndeks:** `idx_branch_active (branch_id, is_active)`

#### `kfr_services` — Hizmetler
`id`, `branch_id`, `category_id` (FK), `name`, `slug`, `description`, `duration` (SMALLINT dk), `buffer_before`/`buffer_after` (dk — temizlik/hazırlık payı), `price` DECIMAL(10,2), `sale_price` DECIMAL(10,2) NULL, `image_id`, `color`, `capacity` (TINYINT, grup hizmeti için ileriye dönük), `sort_order`, `is_active`, timestamps
**İndeks:** `idx_category (category_id, is_active)`

#### `kfr_staff` — Personeller
`id`, `branch_id`, `user_id` (WP kullanıcı eşlemesi — personel paneli için ileriye dönük), `first_name`, `last_name`, `phone`, `email`, `title` (ünvan), `specialty` (uzmanlık), `bio`, `photo_id`, `color`, `sort_order`, `is_active`, timestamps
**İndeks:** `idx_branch_active`

#### `kfr_staff_services` — Personel ↔ Hizmet (M:N)
`id`, `staff_id`, `service_id`, `price_override` DECIMAL NULL, `duration_override` SMALLINT NULL
**UNIQUE:** `(staff_id, service_id)` — kıdeme göre farklı fiyat/süre desteği

#### `kfr_staff_schedules` — Haftalık mesai
`id`, `staff_id`, `day_of_week` (0=Pazar … 6=Cumartesi), `start_time` TIME, `end_time` TIME, `break_start` TIME NULL, `break_end` TIME NULL, `is_working` TINYINT
**UNIQUE:** `(staff_id, day_of_week)`

#### `kfr_staff_timeoff` — İzin / tatil aralıkları
`id`, `staff_id`, `start_date` DATE, `end_date` DATE, `start_time`/`end_time` TIME NULL (kısmi izin), `reason` VARCHAR(191), `created_at`
**İndeks:** `idx_staff_range (staff_id, start_date, end_date)`

#### `kfr_holidays` — Salon tatilleri + resmi tatiller
`id`, `branch_id`, `title`, `date` DATE, `end_date` DATE NULL, `is_recurring` TINYINT (her yıl), `type` ENUM('official','custom'), `created_at`
**İndeks:** `idx_branch_date`

#### `kfr_customers` — Müşteriler
`id`, `branch_id`, `user_id` NULL, `first_name`, `last_name`, `phone` (normalize E.164-benzeri), `email`, `birth_date` DATE NULL (doğum günü kampanyası — ileri), `gender`, `total_appointments` INT, `completed_appointments` INT, `no_show_count` INT, `total_spent` DECIMAL(12,2), `last_appointment_at` DATETIME, `is_blocked` TINYINT (kara liste), `kvkk_consent` TINYINT, `kvkk_consent_at` DATETIME, `marketing_consent` TINYINT, timestamps
**UNIQUE:** `(branch_id, phone)` — telefon = doğal anahtar
**İndeks:** `idx_email`, `idx_name`

#### `kfr_customer_notes` — Gizli admin notları
`id`, `customer_id`, `author_id` (WP user), `note` TEXT, `is_pinned` TINYINT, `type` VARCHAR(32) (`general|allergy|color_formula|behavior|discount`), `created_at`
**İndeks:** `idx_customer (customer_id, created_at)`
> Bu tablo **hiçbir** frontend uç noktasından okunmaz; sadece `kfr_view_customer_notes` yetkisi olan kullanıcılar erişir.

#### `kfr_appointments` — Randevular (çekirdek)
| Sütun | Tip | Not |
|---|---|---|
| `id` | BIGINT PK AI | |
| `reference_code` | VARCHAR(20) UNIQUE | Müşteriye gösterilen takip kodu (`KFR-8H2K4M`) |
| `branch_id`, `customer_id`, `staff_id`, `service_id`, `category_id` | BIGINT | |
| `appointment_date` | DATE | Sorgu/indeks kolaylığı |
| `start_time`, `end_time` | TIME | |
| `start_datetime`, `end_datetime` | DATETIME | Çakışma hesabı (tampon dahil) |
| `duration` | SMALLINT | Anlık kopya (hizmet sonradan değişse de randevu bozulmaz) |
| `price` | DECIMAL(10,2) | Anlık kopya |
| `service_name`, `staff_name` | VARCHAR(191) | Anlık kopya (geçmiş raporlar için) |
| `status` | VARCHAR(20) | `pending·confirmed·completed·cancelled·rejected·no_show` |
| `slot_hash` | CHAR(32) **NULL, UNIQUE** | **Çift rezervasyon kilidi** — aktif randevuda dolu, iptal/redde `NULL` |
| `customer_note` | TEXT | Müşteri notu |
| `admin_note` | TEXT | Personel/admin notu |
| `source` | VARCHAR(20) | `frontend·admin·phone` |
| `kvkk_consent`, `kvkk_consent_at` | TINYINT / DATETIME | |
| `ip_address` | VARCHAR(45) | KVKK log |
| `created_by`, `approved_by`, `cancelled_by` | BIGINT | |
| `approved_at`, `cancelled_at`, `completed_at` | DATETIME | |
| `cancel_reason` | VARCHAR(255) | |
| `created_at`, `updated_at` | DATETIME | |

**İndeksler:**
`idx_staff_date (staff_id, appointment_date, status)` · `idx_date_status (appointment_date, status)` · `idx_customer (customer_id)` · `idx_range (start_datetime, end_datetime)` · `idx_branch (branch_id)`

**Çift rezervasyon garantisi — iki katmanlı:**
1. **Uygulama katmanı:** `START TRANSACTION` → `SELECT ... FOR UPDATE` ile aralık çakışması sorgusu.
2. **Veritabanı katmanı:** `slot_hash = md5(branch|staff|start_datetime)` üzerinde `UNIQUE` indeks. MySQL çoklu `NULL`'a izin verdiği için iptal edilen randevular kilidi bırakır. Yarış koşulunda ikinci INSERT `duplicate key` ile *veritabanı seviyesinde* reddedilir — uygulama mantığı atlansa bile çakışma imkânsız.

#### `kfr_appointment_items` — Çoklu hizmet (ileriye dönük)
`id`, `appointment_id`, `service_id`, `staff_id`, `duration`, `price`, `sort_order`
> v1'de randevu başına tek satır yazılır; "paket randevu" özelliği şema değişikliği gerektirmez.

#### `kfr_appointment_logs` — Denetim izi
`id`, `appointment_id`, `user_id`, `action` (`created·approved·rejected·cancelled·completed·updated·no_show`), `from_status`, `to_status`, `note`, `ip_address`, `created_at`

#### `kfr_notifications` — Panel bildirimleri
`id`, `type`, `title`, `message`, `appointment_id` NULL, `customer_id` NULL, `is_read` TINYINT, `read_by`, `read_at`, `created_at`
**İndeks:** `idx_unread (is_read, created_at)`

### 3.3 Ayarlar (wp_options)
Tek anahtar `kfr_settings` (autoload=yes) altında iç içe dizi:
```php
[
  'general'  => [ 'branch_id', 'currency', 'currency_position', 'date_format', 'time_format', 'week_starts_on' ],
  'booking'  => [ 'min_lead_days'=>1, 'max_advance_days'=>14, 'allow_same_day'=>false,
                  'slot_interval'=>15, 'require_admin_approval'=>true,
                  'customer_can_cancel'=>false, 'customer_can_reschedule'=>false,
                  'max_pending_per_customer'=>2, 'block_after_no_show'=>3,
                  'hold_pending_slots'=>true, 'pending_expiry_hours'=>0 ],
  'wizard'   => [ 'steps_enabled', 'show_prices', 'show_staff_step', 'require_email',
                  'kvkk_text', 'kvkk_page_id', 'success_message', 'primary_color', 'radius' ],
  'notify'   => [ 'admin_panel'=>true, 'email'=>false, 'sms'=>false, 'whatsapp'=>false,
                  'providers'=> [ 'sms'=>['driver','api_key','sender'], ... ] ],
]
```

---

## 4. Sınıf Diyagramı

```
┌────────────────────────────────────────────────────────────────────────┐
│                              Core\Plugin                               │
│  - container: Container      + instance(): Plugin                      │
│  - version, file, path, url  + boot(): void   + get(string): mixed     │
│  Servisleri kaydeder, hook'ları bağlar, isteği yönlendirir.            │
└───────────────┬────────────────────────────────────────────────────────┘
                │ oluşturur / çözer
    ┌───────────┴─────────────┬───────────────┬──────────────┬───────────┐
    ▼                         ▼               ▼              ▼           ▼
┌─────────┐          ┌──────────────┐  ┌───────────┐  ┌──────────┐ ┌─────────┐
│Installer│          │  AdminMenu   │  │ Shortcode │  │  Ajax    │ │ Assets  │
│Migrator │          │  + Pages/*   │  │ Wizard    │  │Controllers│ │ Cron    │
└─────────┘          └──────────────┘  └───────────┘  └────┬─────┘ └─────────┘
                                                            │
                                        ┌───────────────────┴──────────────┐
                                        ▼                                  ▼
                         ┌──────────────────────────┐      ┌──────────────────────┐
                         │      Services (iş)       │      │  Support (yardımcı)  │
                         ├──────────────────────────┤      ├──────────────────────┤
                         │ SettingsService          │      │ Security             │
                         │ ScheduleService          │      │ Sanitizer            │
                         │ AvailabilityService      │◄─────┤ Validator            │
                         │ BookingService           │      │ DateTimeHelper       │
                         │ CustomerService          │      │ Formatter            │
                         │ ReportService            │      │ Template · Logger    │
                         │ HolidayService           │      └──────────────────────┘
                         └────────────┬─────────────┘
                                      │ kullanır
                         ┌────────────▼─────────────┐
                         │  Repositories (veri)     │
                         │  AbstractRepository      │
                         │   ├ CategoryRepository   │
                         │   ├ ServiceRepository    │
                         │   ├ StaffRepository      │
                         │   ├ CustomerRepository   │
                         │   ├ AppointmentRepository│
                         │   └ ...                  │
                         └────────────┬─────────────┘
                                      │ üretir
                         ┌────────────▼─────────────┐
                         │  Models (AbstractModel)  │
                         └──────────────────────────┘

┌───────────────────────── Notifications (Observer) ─────────────────────┐
│  NotificationManager ──dispatch(NotificationEvent)──►  ChannelInterface│
│         registerChannel(ChannelInterface)                              │
│    ┌──────────────┬──────────────┬──────────────┬──────────────┐      │
│    │AdminPanel ✅ │  Email 🔌    │   Sms 🔌     │ WhatsApp 🔌  │      │
│    └──────────────┴──────────────┴──────────────┴──────────────┘      │
│  🔌 = arayüz hazır, sürücü/API anahtarı eklenince aktifleşir           │
└────────────────────────────────────────────────────────────────────────┘
```

**Anahtar sözleşmeler**

```php
interface ChannelInterface {
    public function get_id(): string;
    public function get_label(): string;
    public function is_available(): bool;      // API anahtarı var mı?
    public function supports(string $event): bool;
    public function send(NotificationEvent $event): bool;
}

abstract class AbstractRepository {
    protected string $table;  protected string $model;
    public function find(int $id): ?AbstractModel;
    public function find_by(array $where): ?AbstractModel;
    public function all(array $args = []): array;
    public function paginate(array $args): array;   // ['items','total','pages']
    public function insert(array $data): int;
    public function update(int $id, array $data): bool;
    public function delete(int $id): bool;
    public function count(array $where = []): int;
}
```

---

## 5. Hook Listesi

### 5.1 Action'lar (`do_action`)
| Hook | Argümanlar | Ne zaman |
|---|---|---|
| `kfr_activated` | `$version` | Eklenti aktive edildikten sonra |
| `kfr_installed` | `$version` | Tablolar ilk kez kurulduğunda |
| `kfr_migrated` | `$from`, `$to` | Şema göçü tamamlanınca |
| `kfr_setup_completed` | `$settings` | Kurulum sihirbazı bitince |
| `kfr_setup_step_saved` | `$step`, `$data` | Her sihirbaz adımı kaydedilince |
| `kfr_before_booking_create` | `$data` | Doğrulama sonrası, INSERT öncesi |
| `kfr_appointment_created` | `Appointment`, `$context` | Randevu oluşturuldu |
| `kfr_appointment_status_changed` | `Appointment`, `$from`, `$to` | Her durum geçişi |
| `kfr_appointment_approved` | `Appointment` | Admin onayladı |
| `kfr_appointment_rejected` | `Appointment`, `$reason` | Admin reddetti |
| `kfr_appointment_cancelled` | `Appointment`, `$reason` | İptal |
| `kfr_appointment_completed` | `Appointment` | Tamamlandı |
| `kfr_appointment_no_show` | `Appointment` | Gelmedi |
| `kfr_customer_created` | `Customer` | Yeni müşteri |
| `kfr_notification_dispatched` | `NotificationEvent`, `$results` | Bildirim gönderildi |
| `kfr_daily_maintenance` | — | Günlük cron |
| `kfr_register_notification_channels` | `NotificationManager` | Kanal kaydı için genişletme noktası |

### 5.2 Filtre'ler (`apply_filters`)
| Hook | Değer | Amaç |
|---|---|---|
| `kfr_settings` | `array` | Ayarları çalışma anında değiştir |
| `kfr_default_settings` | `array` | Varsayılanları değiştir |
| `kfr_booking_rules` | `array` | Randevu kurallarını dinamikleştir |
| `kfr_available_slots` | `array $slots, $date, $staff_id, $service_id` | Slot listesini filtrele |
| `kfr_slot_interval` | `int` | Slot adımı (dk) |
| `kfr_is_date_bookable` | `bool, $date` | Tarih uygunluğu geçersiz kıl |
| `kfr_service_price` | `float, Service, Staff` | Dinamik fiyat (kampanya modülü buradan bağlanır) |
| `kfr_service_duration` | `int, Service, Staff` | Dinamik süre |
| `kfr_booking_validation_errors` | `array $errors, $data` | Ek doğrulama |
| `kfr_appointment_reference_code` | `string` | Takip kodu formatı |
| `kfr_wizard_steps` | `array` | Sihirbaz adımlarını ekle/çıkar |
| `kfr_wizard_settings` | `array` | JS'e giden yapılandırma |
| `kfr_admin_capability` | `string` | Panel yetkisi |
| `kfr_notification_channels` | `ChannelInterface[]` | Kanal listesi |
| `kfr_notification_recipients` | `array, NotificationEvent` | Alıcılar |
| `kfr_template_path` | `string, $name` | Şablon override |
| `kfr_dashboard_cards` | `array` | Dashboard kartları |
| `kfr_report_metrics` | `array` | Rapor metrikleri |
| `kfr_official_holidays` | `array, $year` | Resmi tatil listesi |

### 5.3 WordPress hook bağlantıları
```
register_activation_hook   → Activator::activate
register_deactivation_hook → Deactivator::deactivate
plugins_loaded             → Plugin::boot  (öncelik 5)
init                       → Shortcode kaydı, metin alanı, capability senkronu
admin_menu                 → AdminMenu::register
admin_init                 → SetupWizard::maybe_redirect, Migrator::maybe_migrate
admin_enqueue_scripts      → Assets::admin
wp_enqueue_scripts         → Assets::frontend (koşullu — shortcode varsa)
admin_notices              → AdminNotices::render
wp_ajax_{kfr_*}            → Admin & Public controller
wp_ajax_nopriv_{kfr_*}     → Public controller
elementor/widgets/register → ElementorLoader::register_widgets
elementor/elements/categories_registered → kategori kaydı
kfr_daily_maintenance (cron)→ Cron::daily
```

---

## 6. Shortcode Mimarisi

```
[kuafor_randevu]
```

### 6.1 Randevu sihirbazı

**Desteklenen öznitelikler (hepsi opsiyonel):**

| Öznitelik | Varsayılan | Açıklama |
|---|---|---|
| `branch` | `0` (aktif şube) | Şube ID'si |
| `category` | `0` | Ön seçili kategori → Step 1 atlanır |
| `service` | `0` | Ön seçili hizmet → Step 1-2 atlanır |
| `staff` | `0` | Ön seçili personel → Step 3 atlanır |
| `hide_prices` | `no` | Fiyatları gizle |
| `hide_staff` | `no` | Personel adımını atla (otomatik atama) |
| `theme` | `light` | `light` / `dark` |
| `accent` | ayarlardan | HEX vurgu rengi |
| `title` | `yes` | Başlık göster |

**Render akışı:**
```
Shortcode::render($atts)
  ├─ Assets::enqueue_frontend()          # yalnız shortcode varsa yüklenir
  ├─ atts normalizasyonu + sanitize
  ├─ SettingsService::get_wizard_config()
  ├─ wp_localize_script('kfr-wizard', 'KFR_WIZARD', [...])  # ajax_url, nonce, i18n, kurallar
  └─ Template::render('frontend/wizard', $context)  # tema override: yourtheme/kuafor-randevu/frontend/wizard.php
```

### 6.2 Hizmet vitrini

```
[krs_services]
```

Randevu sihirbazından **bağımsız** çalışır; yalnızca hizmetleri listeler. Görünümün tamamı yönetim panelindeki **Hizmet Tasarımı** ekranından yönetilir, kısa kod öznitelikleri bu ayarları tek tek geçersiz kılar. Boş bırakılan her öznitelik panel ayarını korur.

| Öznitelik | Değer | Açıklama |
|---|---|---|
| `template` | `1` \| `2` \| `3` | Premium Card · Minimal Grid · Luxury Beauty |
| `category` | slug, ad veya ID (virgüllü) | `category="sac"`, `category="sac,tirnak"` |
| `ids` | `3,7,8` | Yalnızca bu hizmetler, verilen sırayla |
| `limit` | `0`–`200` | `0` = sınırsız |
| `columns` / `columns_mobile` | `1`–`6` / `1`–`3` | Izgara sütun sayısı |
| `show_image` / `show_category` / `show_price` / `show_duration` / `show_staff` / `show_description` / `show_header` / `show_button` | `yes` \| `no` | Alan görünürlüğü |
| `button_text` / `button_link` | metin / URL | Link boşsa buton hizmeti aynı sayfadaki sihirbaza ekler |
| `title` / `subtitle` / `description` | metin | Başlık bloğu |
| `orderby` | `sort_order` \| `title` \| `price` \| `duration` \| `id` | `title`, `name` sütununun takma adıdır |
| `order` | `ASC` \| `DESC` | Yön |
| `hover` | `none` \| `lift` \| `zoom` \| `glow` | Hover efekti |
| `animation` | `none` \| `fade` \| `fade-up` \| `scale` | Kademeli giriş animasyonu |
| `radius` / `padding` / `margin` | px | En yakın önceden tanımlı adıma yuvarlanır → sınıf değiştirici |
| `shadow` | `none` \| `soft` \| `medium` \| `strong` | Kart gölgesi |

**Şablonlar** — üçü de **tamamen ayrı CSS blokları** kullanır; ortak olan yalnızca iskelet sınıflarıdır:

| # | Slug | Karakter |
|---|---|---|
| 1 | `premium-card` | Büyük 3:2 görsel, üstünde degrade, cam efektli kategori çipi, geniş dolu buton |
| 2 | `minimal-grid` | Görselsiz satır düzeni, noktalı ayraç, sağa hizalı fiyat, tek sütuna zorlar |
| 3 | `luxury-beauty` | `::before` ile altın iç çerçeve, serif başlık, ortalanmış içerik, altın ayraç |

**Render akışı:**
```
ServicesShortcode::render($atts)
  ├─ Assets::enqueue_services()          # frontend.css + services.css + services.js
  ├─ shortcode_atts(defaults())
  ├─ resolve_config($atts, $settings)    # kısa kod > panel ayarı > varsayılan
  ├─ query_services()                    # ids / category filtresi, sıralama, limit
  └─ Template::get('frontend/services', …)
```

**Değer → sınıf dönüşümü:** şablonda `style=""` kullanılmaz. Sayısal ayarlar (`radius`, `padding`, `margin`) önceden tanımlı adımlara yuvarlanıp `krs-services--radius-16` gibi değiştirici sınıflara çevrilir; sayım/efekt ayarları doğrudan sınıf olur.

**Elementor entegrasyonu:** `BookingWidget` → `Shortcode::render()`, `ServicesWidget` → `ServicesShortcode::render()`. İkisi de kendi HTML'ini üretmez, kısa kodun render'ını çağırır → tek kaynak, çift bakım yok. Widget kontrolleri (kategori/hizmet ön seçimi, şablon, görünürlük, renk, tema) shortcode özniteliklerine map'lenir; "Panel ayarı" seçeneği boş dize göndererek ayarı korur.

---

## 7. AJAX Akışı

Tüm uçlar `admin-ajax.php` üzerinden, `kfr_` önekli. Ortak zarf:

```jsonc
// Başarılı
{ "success": true,  "data": { ... } }
// Hata
{ "success": false, "data": { "code": "slot_taken", "message": "…", "errors": {…} } }
```

**Her istekte sunucu tarafı zinciri:**
`check_ajax_referer(nonce)` → `capability` (admin uçları) → `rate limit` (transient, IP başına) → `Sanitizer` → `Validator` → `Service` → `wp_send_json_*`

### 7.1 Genel (frontend) uçlar

| Action | Girdi | Çıktı | Not |
|---|---|---|---|
| `kfr_get_categories` | `branch` | `[{id,name,image,service_count,color}]` | nopriv |
| `kfr_get_services` | `category_id` | `[{id,name,desc,duration,price,image}]` | nopriv |
| `kfr_get_staff` | `service_id` | `[{id,name,title,specialty,photo}]` | Yalnız o hizmete yetkili personel |
| `kfr_get_available_dates` | `staff_id, service_id, month` | `{ "2026-08-12": true, … }` | Ay bazlı takvim boyama |
| `kfr_get_time_slots` | `staff_id, service_id, date` | `[{time,label,available,reason}]` | Beklemede olanlar `available:false` |
| `kfr_create_appointment` | tüm form + `nonce` + `kvkk` | `{reference_code, summary}` | Transaction + kilit |
| `kfr_cart_validate` | `items[i][service_id\|staff_id]` | `{items, total_duration, total_price}` | Sepeti doğrular, süre/ücret toplar |
| `kfr_cart_dates` | `items[…], month` | `{ "2026-08-12": true, … }` | Sepetin **tamamının** sığdığı günler |
| `kfr_cart_slots` | `items[…], date` | `[{time,label,available}]` | Sunucu ataması yanıttan **çıkarılır** |
| `kfr_cart_create` | `items[…]` + form + `kvkk` | `{reference_code, summary}` | Grup randevu, tek transaction |

**Sepet güven sınırı:** `kfr_cart_slots` istemciye personel atamasını sızdırmaz, `kfr_cart_create` istemciden gelen atamayı **atar** (`unset( $assign )`) ve sunucuda yeniden hesaplar. İstemci yalnızca hizmet ve (varsa) tercih edilen personeli belirtebilir.

### 7.2 Randevu oluşturma — ayrıntılı akış

```
Tarayıcı                          Sunucu (BookingService::create)
   │  POST kfr_create_appointment      │
   ├──────────────────────────────────►│ 1. check_ajax_referer('kfr_wizard')
   │                                   │ 2. Rate limit (IP: 5 istek / 10 dk)
   │                                   │ 3. Sanitizer::booking_payload()
   │                                   │ 4. Validator: zorunlu alanlar, TR telefon,
   │                                   │    e-posta, KVKK onayı
   │                                   │ 5. Kural kontrolü:
   │                                   │    • geçmiş tarih?            → hata
   │                                   │    • min_lead_days (≥1 gün)?  → hata
   │                                   │    • max_advance_days (≤14)?  → hata
   │                                   │    • aynı gün yasak?          → hata
   │                                   │    • tatil / izin günü?       → hata
   │                                   │    • personel mesaisi içinde? → hata
   │                                   │    • personel bu hizmeti yapıyor mu?
   │                                   │    • müşteri bekleyen limit / kara liste
   │                                   │ ┌─ START TRANSACTION ──────────────┐
   │                                   │ │ 6. SELECT … FOR UPDATE overlap   │
   │                                   │ │ 7. Müşteri bul/oluştur (telefon) │
   │                                   │ │ 8. INSERT appointments           │
   │                                   │ │    slot_hash UNIQUE ⇒ DB kilidi  │
   │                                   │ │ 9. INSERT appointment_items      │
   │                                   │ │10. INSERT appointment_logs       │
   │                                   │ │11. Müşteri istatistik güncelle   │
   │                                   │ └─ COMMIT (hata ⇒ ROLLBACK) ───────┘
   │                                   │12. do_action('kfr_appointment_created')
   │                                   │13. NotificationManager::dispatch()
   │◄──────────────────────────────────┤    → AdminPanelChannel (aktif)
   │  { reference_code, summary }      │    → Email/SMS/WhatsApp (pasif iskelet)
```

**Yarış koşulu senaryosu:** İki müşteri aynı saniyede aynı slotu gönderirse — biri COMMIT eder, diğerinin INSERT'i `slot_hash` UNIQUE ihlaliyle düşer, `slot_taken` hatası döner ve frontend saat ızgarasını otomatik tazeler.

### 7.3 Admin uçları (hepsi `manage_kfr_appointments` / ilgili capability korumalı)

| Action | Amaç |
|---|---|
| `kfr_admin_approve_appointment` | Beklemede → Onaylandı |
| `kfr_admin_reject_appointment` | Beklemede → Reddedildi (**slot_hash = NULL → saat serbest kalır**) |
| `kfr_admin_cancel_appointment` | İptal (+ sebep) |
| `kfr_admin_complete_appointment` | Tamamlandı (+ ciro sayacı) |
| `kfr_admin_no_show` | Gelmedi (+ müşteri sayacı) |
| `kfr_admin_create_appointment` | Panelden manuel randevu (telefonla gelen) |
| `kfr_admin_update_appointment` | Tarih/saat/personel değiştir (çakışma kontrolü tekrar) |
| `kfr_admin_get_calendar` | Gün/hafta/ay verisi |
| `kfr_admin_get_dashboard_stats` | Kart metrikleri |
| `kfr_admin_save_service` / `_delete_service` | Hizmet CRUD |
| `kfr_admin_search_services` | Canlı arama + kategori/durum süzgeci (tek sorguda personel haritası) |
| `kfr_admin_bulk_services` | Toplu sil / aktif / pasif / fiyat / süre (`set`, `increase`, `decrease`, yüzde) |
| `kfr_admin_import_services` | CSV içe aktarma (`;` veya `,` otomatik algılanır, kategori otomatik oluşur) |
| `kfr_admin_save_services_module` | Hizmet Tasarımı ayarları (~24 alan) |
| `kfr_admin_save_category` / `_delete_category` | Kategori CRUD |
| `kfr_admin_save_staff` / `_delete_staff` | Personel CRUD + yetkili hizmetler + mesai |
| `kfr_admin_save_customer` | Müşteri düzenle |
| `kfr_admin_add_customer_note` / `_delete_note` | **Gizli not** (`kfr_view_customer_notes` yetkisi şart) |
| `kfr_admin_get_customer_detail` | Müşteri 360° görünüm |
| `kfr_admin_save_settings` | Ayarlar |
| `kfr_admin_get_notifications` / `_mark_read` | Bildirim rozeti (30 sn poll) |
| `kfr_admin_get_report` | Rapor verisi |
| `kfr_setup_save_step` | Kurulum sihirbazı adımı |

---

## 8. Admin Panel Ekranları

Menü: **Randevular** (dashicons-calendar-alt) — bekleyen sayısı rozet olarak görünür.

| # | Ekran | İçerik |
|---|---|---|
| 1 | **Dashboard** | 6 KPI kartı: *Bugünkü Randevular · Bekleyen Onaylar · Yaklaşan Randevular (7 gün) · Günlük Doluluk Oranı (%) · Bugünkü Ciro · Toplam Müşteri*. Altında: **Son Randevular** tablosu (hızlı Onayla/Reddet butonları), **Bugünün Programı** zaman çizelgesi, **7 günlük randevu grafiği** (bağımlılıksız SVG), **Popüler Hizmetler** listesi. |
| 2 | **Randevular** | Filtreli liste: durum sekmeleri (Tümü/Beklemede/Onaylı/Tamamlandı/İptal), tarih aralığı, personel, hizmet, arama (ad/telefon/kod). Toplu işlem, satır içi durum değiştirme, detay yan paneli (drawer), sayfalama, CSV dışa aktarma. |
| 3 | **Takvim** | Google Calendar benzeri. **Gün** (personel sütunlu kaynak görünümü) · **Hafta** (7 sütun × saat ızgarası) · **Ay** (klasik grid). Randevular personel/hizmet rengiyle. Tıkla → detay popover; boş slota tıkla → hızlı randevu oluştur. Bekleyenler çizgili desen, onaylılar dolu renk. |
| 4 | **Müşteriler** | Liste: ad, telefon, e-posta, toplam randevu, son randevu, durum. Detay drawer'ı: iletişim, istatistikler (toplam/tamamlanan/gelmedi/harcama), randevu geçmişi, **gizli notlar** (tip etiketli: alerji, boya formülü, davranış, indirim; sabitlenebilir), kara listeye alma. |
| 5 | **Personeller** | Kart ızgarası + düzenleme modalı: kimlik, foto, ünvan, uzmanlık, iletişim, **yetkili hizmetler** (kategori gruplu checkbox), **haftalık mesai** (gün bazlı açılış/kapanış + mola), **izin günleri** (tarih aralığı ekle/sil), renk. |
| 6 | **Hizmetler** | Sol: kategoriler (renk, görsel, satır içi ekle/düzenle). Sağ: **canlı arama** (280 ms debounce, AJAX), kategori ve durum süzgeci, satır seçimi + **toplu işlem çubuğu** (aktif/pasif/sil/fiyat/süre), **CSV içe & dışa aktarma**. Düzenleme **modalda** açılır: masaüstünde ortalanmış iki sütun, mobilde tam ekran sayfa, gövde kendi içinde kaydırılır, kaydet butonu her zaman görünür, ESC ile kapanır, odak tuzağı vardır. |
| 7 | **Hizmet Tasarımı** | `[krs_services]` vitrininin tüm görünümü: 3 şablon seçici (saf CSS önizlemeli), başlık/alt başlık/açıklama, alan görünürlüğü (fotoğraf, kategori, fiyat, süre, açıklama, personel), buton (yazı, link, sayfa seçici, tamamen kapatılabilir), düzen (sütun sayısı masaüstü/mobil, yuvarlaklık, gölge, padding, margin), efektler (hover, giriş animasyonu), sıralama ve limit. Altında kısa kod parametre referansı ve kategori slug listesi. |
| 8 | **Raporlar** | Tarih aralığı seçici. Metrikler: randevu sayısı & durum dağılımı (donut), ciro trendi (çizgi), personel performansı (bar + tablo), hizmet dağılımı, doluluk oranı, yeni vs. tekrar eden müşteri, gelmeme oranı, en yoğun saat/gün ısı haritası. CSV dışa aktarma. |
| 9 | **Ayarlar** | Sekmeler: *İşletme* (salon bilgisi, logo, harita, çalışma saatleri, tatiller) · *Randevu Kuralları* (min/maks gün, aynı gün, slot aralığı, onay zorunluluğu, iptal/değişiklik izni, bekleyen limiti) · *Sihirbaz* (adımlar, KVKK metni, renkler, başarı mesajı) · *Bildirimler* (panel aktif; e-posta/SMS/WhatsApp kartları "yakında" durumunda, API anahtarı alanları hazır) · *Gelişmiş* (veri silme, dışa aktarma, sistem durumu). |

**Kurulum Sihirbazı** (`admin.php?page=kfr-setup`, ilk aktivasyonda otomatik yönlendirme):
Hoş Geldiniz → 1. İşletme Bilgileri → 2. Hizmet Kategorileri & Hizmetler → 3. Personeller → 4. Randevu Kuralları → 5. Bildirimler → Tamamlandı (shortcode kopyalama ekranı).

---

## 9. Frontend Ekranları

`[kuafor_randevu]` — 7 adımlı sihirbaz, tek sayfa, sayfa yenilenmeden.

```
┌──────────────────────────────────────────────────────────────┐
│  ●━━━━●━━━━●━━━━○────○────○────○     Progress Bar %43        │
│  1    2    3    4    5    6    7                             │
│ Kat. Hizm. Pers. Tarih Saat Bilgi Onay                       │
├──────────────────────────────────────────────────────────────┤
│                                                              │
│   [ Adım içeriği — fade/slide geçiş animasyonu ]             │
│                                                              │
├──────────────────────────────────────────────────────────────┤
│  ← Geri                                    Devam Et →        │
└──────────────────────────────────────────────────────────────┘
```

| Adım | Ekran | Etkileşim |
|---|---|---|
| 1 | **Kategori Seç** | Görsel + ad + hizmet sayısı kartları; hover yükselme, seçimde vurgu çerçevesi |
| 2 | **Hizmet Seç (sepet)** | Kart: görsel, ad, açıklama, ⏱ süre rozeti, ₺ fiyat rozeti (indirimliyse üstü çizili). Kart **eklenip çıkarılabilir** — seçilenler sağdaki sepette listelenir, **toplam süre ve toplam ücret anlık hesaplanır**. Kategori değiştirilip başka kategoriden hizmet eklenebilir; en fazla `CartService::MAX_ITEMS` (8) hizmet. |
| 3 | **Personel Seç** | Sepetteki **her hizmet için ayrı** personel seçimi. Kart: yuvarlak foto, ad soyad, ünvan, uzmanlık. "Fark etmez" seçeneği (o hizmet için ilk müsait personel). |
| 4 | **Tarih Seç** | Özel takvim: geçmiş/tatil/izin/dolu günler pasif ve gri, uygun günler tıklanabilir; ay ileri-geri; min/maks aralık dışı kilitli. **Sepetin tamamının** sığdığı günler açık kalır. Mobilde tam genişlik. |
| 5 | **Saat Seç** | Saat ızgarası — **yeşil** müsait, **gri/çizgili** dolu (beklemede olanlar dahil), seçilen dolu vurgulu. Sabah/Öğle/Akşam gruplaması. Bir saat, ancak sepetteki **tüm** hizmetler arka arkaya yerleştirilebiliyorsa müsait sayılır. |
| 6 | **Bilgiler** | Ad Soyad, Telefon (TR maskesi), E-Posta, Not, **KVKK onay kutusu** (metin/link ayarlardan). Anlık doğrulama. |
| 7 | **Onay** | Özet kartı: **hizmet listesi** (her satırda personel, süre, ücret), toplam süre, toplam ücret, tarih, saat aralığı, müşteri bilgileri → **"Randevu Oluştur"**. Gönderim sırasında buton spinner'a döner, çift gönderim engellenir. |
| ✓ | **Başarılı** | Onay animasyonu, takip kodu, "randevunuz onay bekliyor" bilgisi, salon iletişim bilgileri, WhatsApp/telefon butonları. |

### 9.1 Çoklu hizmet (sepet) — veri modeli

Kullanıcı N hizmet seçtiğinde, **her hizmet için ayrı bir randevu satırı** oluşur; çünkü her hizmetin personeli farklı olabilir ve her personelin takvimi ayrı bloke edilmelidir. Satırlar **veritabanı şeması değiştirilmeden** `reference_code` öneki ile gruplanır:

```
KFR-A1B2C3      → 1. hizmet   (Saç Kesimi   · Ayşe · 14:00–14:45)
KFR-A1B2C3.2    → 2. hizmet   (Fön          · Ayşe · 14:45–15:15)
KFR-A1B2C3.3    → 3. hizmet   (Manikür      · Elif · 15:15–15:45)
```

* Müşteriye **tek** takip kodu (`KFR-A1B2C3`) gösterilir.
* Mevcut çakışma, takvim, rapor ve durum sorguları **değişmeden** çalışmayı sürdürür.
* `kfr_appointment_items` tablosuna hizmet başına bir satır yazılır (anlık görüntü: ad, süre, ücret).
* Planlama sıralıdır: her hizmet, bir öncekinin bitişi + `buffer_after` anından başlar.
* Tüm ekleme işlemleri **tek transaction** içinde, her satır için `SELECT … FOR UPDATE` çakışma kontrolüyle yapılır; biri başarısız olursa tamamı geri alınır.
* Grup için **tek** bildirim gönderilir (`kfr_appointment_group_created`).

### 9.2 Vitrin → sihirbaz köprüsü

`[krs_services]` kartındaki butona `button_link` verilmemişse, `services.js` aynı sayfadaki `[data-kfr-wizard]` öğesine `kfr:add-service` CustomEvent'i gönderir; sihirbaz hizmeti sepete ekleyip kendine kaydırır. Sayfada sihirbaz yoksa buton varsayılan bağlantı davranışına düşer.

### 9.3 Tasarım sistemi

**Palet (tasarım belirteçleri, `frontend.css` → `.kfr-scope`):**

| Belirteç | Değer | Kullanım |
|---|---|---|
| `--kfr-primary` | `#C2185B` | Ana eylem, vurgu, seçim |
| `--kfr-secondary` | `#F8F5F2` | Yumuşak zemin |
| `--kfr-accent` | `#D4AF37` | Altın detay, lüks şablon |
| `--kfr-text` | `#1F2937` | Gövde metni |
| `--kfr-border` | `#E5E7EB` | Kenarlıklar |
| `--kfr-success` / `--kfr-warning` / `--kfr-danger` | `#16A34A` / `#F59E0B` / `#DC2626` | Durum renkleri |

**İlkeler:** mobil öncelikli, kartlar tamamen beyaz, 4px boşluk ızgarası, katmanlı gölgeler, `cubic-bezier` geçişler, skeleton loading, `prefers-reduced-motion` desteği, tam klavye erişilebilirliği (`role`, `aria-*`, focus halkaları).

**Karanlık mod altyapısı:** `.kfr-scope--dark` sınıfı belirteçleri koyu palete çevirir; `.kfr-scope--auto` ise `@media (prefers-color-scheme: dark)` altında aynı değerleri uygular. Kısa kodun `theme` özniteliği `light` \| `dark` \| `auto` kabul eder.

**CSS kuralları:**

| Kural | Uygulama |
|---|---|
| **Inline CSS yok** | Şablonlarda tek bir `style=""` yok. Statik değerler → yardımcı/BEM sınıfı; marka renkleri → `wp_add_inline_style()` ile CSS özel değişkeni; kayda özel/hesaplanmış değerler → `data-kfr-*` özniteliği + JS `style.setProperty()`. |
| **BEM** | `blok__eleman--degistirici`. Örn. `krs-card__price`, `krs-services--cols-4`, `kfr-modal__footer`. |
| **Admin / Frontend ayrımı** | `frontend.css` + `wizard.css` + `services.css` yalnızca ön yüzde; `admin.css` + `setup.css` yalnızca panelde yüklenir. Ortak dosya, ortak sınıf ve çapraz bağımlılık yoktur. |
| **İzolasyon** | Ön yüzdeki her kök `.kfr-scope` sınıfını taşır; tüm belirteçler ve reset bu kapsam altında tanımlıdır. Tema çakışması yok, Tailwind kullanılmaz. |
| **CSS enjeksiyonu koruması** | `data-kfr-color` değerleri JS tarafında `/^#([0-9a-f]{3}\|[0-9a-f]{6})$/i` ile doğrulanmadan özel değişkene yazılmaz. |

---

## 10. İstenmeyen Ama Eklenen Profesyonel Özellikler (Eksik Analizi)

Talep edilenlerin ötesinde, ticari bir salon yazılımında **olmazsa olmaz** olup listede bulunmayan ve mimariye dahil edilen unsurlar:

| # | Özellik | Neden gerekli |
|---|---|---|
| 1 | **Tampon süre** (`buffer_before/after`) | Boya/temizlik arası hazırlık payı olmadan gerçek salonlarda program tutmaz |
| 2 | **Randevu takip kodu** (`KFR-XXXXXX`) | Müşteri telefonla arayınca randevuyu bulmanın tek pratik yolu |
| 3 | **Denetim izi** (`appointment_logs`) | "Bu randevuyu kim iptal etti?" sorusunun cevabı; anlaşmazlık çözümü |
| 4 | **Gelmedi (no-show) takibi + otomatik kara liste** | Salonların en büyük kayıp kalemi; N kez gelmeyen müşteri engellenebilir |
| 5 | **Panelden manuel randevu** (`source: phone`) | Randevuların çoğu hâlâ telefonla gelir; sistem dışı kalırsa takvim yalan söyler |
| 6 | **Anlık veri kopyası** (`service_name`, `price`, `duration` randevuya yazılır) | Hizmet fiyatı değişince geçmiş raporlar bozulmaz |
| 7 | **Personel bazlı fiyat/süre override** | Kıdemli personel farklı ücretlendirilir — sektör standardı |
| 8 | **Müşteri 360° kartı** (geçmiş, harcama, sıklık) | Gizli notların değeri ancak geçmişle birlikte ortaya çıkar |
| 9 | **Not tipleri** (alerji / boya formülü / davranış / indirim) | Serbest metin yerine sınıflandırma → aranabilir, renk kodlu, sabitlenebilir |
| 10 | **TR resmi tatilleri otomatik hesabı** | Sabit tarihliler + Ramazan/Kurban Bayramı yıllara göre; manuel giriş hataya açık |
| 11 | **Mola saatleri** (personel mesaisinde `break_start/end`) | Öğle arası slotları açık kalırsa çakışma yaşanır |
| 12 | **Bekleyen randevu limiti / IP rate-limit** | Sahte toplu randevu spam'ine karşı tek koruma |
| 13 | **KVKK onayı + IP + zaman damgası kaydı** | Türkiye'de yasal zorunluluk; ispat yükü işletmede |
| 14 | **Çift katmanlı çakışma kilidi** (transaction + UNIQUE index) | Tek katman yarış koşulunda yetersiz kalır |
| 15 | **CSV dışa aktarma** | Muhasebe/analiz için ilk istenen şey |
| 16 | **Şablon override sistemi** (`yourtheme/kuafor-randevu/`) | Ticari satılabilirlik için tema geliştiricisi dostu olmalı |
| 17 | **Özel yetkiler (capabilities)** | Salon sahibi ≠ resepsiyonist; gizli notlar ayrı yetkide |
| 18 | **Sürümlü göç sistemi** (`Migrator`) | Güncellemelerde veri kaybı olmadan şema evrimi |
| 19 | **Doğum tarihi alanı + pazarlama onayı** | Kampanya modülü eklendiğinde şema değişikliği gerekmesin |
| 20 | **Şube tablosu (`branches`)** | Çok şubeli sürüme geçiş = yeni satır, migration yok |
| 21 | **`appointment_items` tablosu** | "Paket randevu" (kesim+boya+bakım) için şema hazır |
| 22 | **`capacity` alanı** | Grup hizmetleri (kurs/atölye) için hazır |
| 23 | **Erişilebilirlik + reduced-motion** | Ticari ürün kalitesi eşiği |
| 24 | **Günlük cron bakımı** | Geçmiş bekleyenleri temizleme, tamamlandı işaretleme, istatistik tazeleme |

---

## 11. Genişleme Yol Haritası (mimari hazır)

| Modül | Gereken iş |
|---|---|
| **SMS / WhatsApp / E-Posta** | `Channels/` içine sürücü yaz, `is_available()` API anahtarını kontrol etsin. Çekirdek kod değişmez. |
| **Çok şubeli** | `branches` tablosuna satır ekle, ayarlarda şube seçici aç. Tüm sorgular zaten `branch_id` taşıyor. |
| **Ödeme / kapora** | `appointments`'a `payment_status` sütunu + `PaymentGatewayInterface`. Şu an bilinçli olarak **yok**. |
| **Kampanya / indirim** | `kfr_service_price` filtresine bağlan. |
| **Personel paneli** | `staff.user_id` eşlemesi + `kfr_staff` rolü zaten mevcut. |
| **Google Calendar senkronu** | `kfr_appointment_status_changed` hook'una bağlan. |
| **Sadakat puanı** | `customers.total_spent` sayacı hazır. |

---

*Bu mimari doğrultusunda üretim seviyesinde kod aşağıdaki dizin yapısında yazılmıştır.*
