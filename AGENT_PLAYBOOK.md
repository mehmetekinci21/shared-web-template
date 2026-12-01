# AGENT_PLAYBOOK.md — Okuma Sırası, Doküman İlişkilendirme, İlerleme ve Kod Ajanı Yönlendirme Rehberi

- **Kanoni Depo:** `https://github.com/mehmetekinci21/shared-web-template.git`
- **Kapsam:** Hazırlanan **8 adet `SKILL.md` dosyası** ve **Ek Parça 7 (`docs/architecture/07-build-public-private-phpstan10-agents-and-sh.md`)** — toplam **9 adet `.md` dokümanı** — ile sıfır bağımlılık mimarisinin adım adım uygulanması
- **Hedef Ajanlar:** **Antigravity**, **Codex**, **Claude** ve tüm yetkili AI kodlama ajanları
- **Teknoloji Yığını:** PHP 8.5 (`declare(strict_types=1);`), MySQL 8.4, HTML5, Modern CSS, Vanilla JS ES2026+, Light DOM Web Components, `esbuild` binary, PHPStan level 10, paylaşımlı sunucu (`html_public` / `public_html` + üst dizin `private`)

---

## 1. Bu Rehberin Amacı

Bu doküman, projede üretilen **9 adet `.md` dosyasının** hangi sırayla okunacağını, birbirleriyle nasıl ilişkilendirileceğini, geliştirme sürecinde hangi fazlarla ilerleneceğini ve bir kod ajanının (`Antigravity`, `Codex`, `Claude`) **doğrudan `https://github.com/mehmetekinci21/shared-web-template.git` deposuna bağlı tam yetkili çalışma alanında** nasıl yönlendirileceğini tanımlar.

Amaç; oturumlar arasında bağlam kopukluğunu önlemek, ajanların kopya/kopuk ortamlara sapmadan doğrudan ana depoda çalışmasını sağlamak ve hiçbir teknik kuralı özetleyip eksiltmeden uygulamaktır.

## 1.1 Ajanın Başlangıç ve Dosya Seçim Yolu

1. Depo kurallarını ve profili `AGENTS.md` dosyasından doğrula.
2. Bu rehberdeki okuma sırasını ve proje aşamalarını uygula.
3. Kabul edilmiş dizin kararları için `docs/decisions/` kayıtlarını kontrol et.
4. Görevin alanına göre aşağıdaki 1–8 numaralı skill belgelerinden ilgili olanları oku. Veri tabanı, API/CMS veya paylaşımlı hosting/build işlerinde ilgili çapraz bağlantıları da oku; Parça 7 build/dağıtım değişikliklerinde zorunludur.
5. Uygulama kodunu `private/src/`, `private/cron/` veya `public/` altındaki ilgili modülde geliştir. Şema değişikliği `database/migrations/` altında yeni sıra numarası alır; seed değişikliği `database/seeds/` altındadır. Bunları çalıştırılabilir runtime kodu varmış gibi varsayma: henüz uygulanmamış özellikler ilgili skill'den başlayarak dilim dilim geliştirilir.
6. `scripts/scaffold.sh` yalnızca yeni/boş türetilmiş proje iskeleti içindir. Var olan depoda önce `--dry-run` çalıştır; mevcut dosyaları `--force` ile ezme.

## 1.2 Kanonik Kaynak ve Dağıtım Yerleşimi

`docs/decisions/0001-canonical-source-layout.md` ile seçilen tek kaynak yerleşimi:

- `public/`: web kökü giriş noktaları, tarayıcı varlıkları ve açık medya.
- `private/src/`, `private/cron/`, `private/locales/`, `private/templates/`, `private/storage/`, `private/uploads/private/`: web kökü dışındaki uygulama ve runtime dosyaları.
- `database/migrations/` ve `database/seeds/`: sürümlü kaynak; build çıktısında `release/private/database/` altına paketlenir.
- `config/`: gizli olmayan proje yapılandırması; build çıktısında `release/private/config/` altına paketlenir.
- `docs/`, `skills/`, `scripts/`, `tests/`: depo dokümantasyonu, sözleşmeler, otomasyon ve doğrulama.
- `release/<html_public|public_html>/` ile `release/private/`: build tarafından üretilen, kaynak olmayan dağıtım paketi.
- `bin/esbuild`: isteğe bağlı yerel binary; repoya commit edilmez.

---

## 2. 9 `.md` Dosyasının Envanteri, Okuma Sırası ve İlişki Haritası

Dokuz doküman rastgele değil, **bağımlılık ve uygulama sırasına göre 1'den 9'a** okunmalıdır. Her doküman kendinden önceki katmanların sözleşmelerini temel alır.

| Okuma Sırası | Doküman Adı / Yolu | Katman & Odak Alanı | Önceki Adımlarla İlişkisi ve Nasıl Kullanılır |
| :--- | :--- | :--- | :--- |
| **1** | `skills/core-pwa-webview/SKILL.md` | Çekirdek Bileşenler, PWA, WebView, Erişilebilirlik & İzinler | İlk okunacak temeldir. `BaseComponent`, Light DOM `data-ref` ve `AbortController` yaşam döngüsü, CSS `@layer` tokenları, `<dialog>`/`popover`, `startViewTransition()`, `app-shell`, `pwa-install-prompt`, `offline-sync-manager`, `sw-cache-controller`, `platform-bridge` ve `permission-guard` kurallarını belirler. |
| **2** | `skills/db-migration-i18n-rbac/SKILL.md` | MySQL 8.4 Şeması, Migrasyonlar (`0001`–`0008`), Seed, i18n, RBAC & KVKK | Veri ve kimlik temelidir. `0001`–`0006` immutable kalır; `0007` yalnız sabit yerel `shared_web_template_dev` şemasına özeldir ve `0008` core seed sürüm/hash defterini ekler. Test fixture bootstrap'ı kaynaktan yalnız yapı okur, `0001`–`0006` ledger satırlarını taşır, `0007`'yi test şemasına uygulamaz ve test ledger'ını `0001`–`0006` + `0008` olarak bırakır. `TR`, `EN`, `KU` lehçeleri (`ku-kmr`, `ku-zza`, `ku-ckb`) + dinamik diller, `ltr`/`rtl`, `GET_LOCK` ve SHA-256 checksum'lı migrasyon/seed sürümleme, odaklı testler ve ayrıca onay tamamlanana kadar çalıştırılmaması gereken `core` seed ve varsayılan olarak çalıştırılmayan `demo` seed (`is_demo = 1`), RBAC hiyerarşisi ve KVKK/yasal sürümleme kurallarını sağlar. |
| **3** | `skills/cms-grid-search-media/SKILL.md` | API Zarfı, Arama Normalizasyonu, CMS Veri Gridi, Revizyonlar & Dual-Tab Medya Seçici | 1. ve 2. sıradaki veri/kimlik/PWA temeli üzerine API sözleşmesini (`{ ok, data, meta, error }`), çok dilli/lehçeli aramayı, `cms-data-grid`, `record-detail-drawer`, `revision-history-panel` (çakışma tespitiyle) ve `media-picker-modal` + özel dosya erişim kurallarını kurar. |
| **4** | `skills/media-tts-map-forms/SKILL.md` | Hibrit Video/PiP/YouTube, Ses, TTS, Harita/Konum & Dinamik Formlar | Medya oynatma, sesli okuma (`tts-reader-bar`), konum/harita (`location-map-box`) ve dinamik form (`dynamic-form-renderer`, `cms-form-builder`, `input-security-guard` — menü/iletişim yerleşimi, aktiflik, KVKK onayı, rate limit, honeypot, offline kuyruk) kurallarını tanımlar. |
| **5** | `skills/ui-components-catalog/SKILL.md` | Ziyaretçi & CMS UI Bileşen Kataloğu | 1. ve 3.–4. adımlardaki bileşen/medya/i18n temellerine dayanarak `hero-slider` (3 varyant), `content-card` (5 varyant), `site-navbar` (4 varyant), `site-footer`, `sidecar-drawer`, `rich-content-block`, `event-calendar`, `detail-view-layout`, `photo-gallery-viewer`, `document-viewer` (`vertical`/`paged`) ve `cms-page-settings` spesifikasyonlarını verir. |
| **6** | `skills/hosting-cron-risky-ops/SKILL.md` | Paylaşımlı Sunucu Yayını, Cron, Önbellek/Sürümleme, Riskli Veri Koruması & Depo Hijyeni | Uygulama ve veri katmanlarının canlı/shared hosting işletim kurallarını verir: yedekleme, web kökü izolasyonu, sürüm/cache yenileme, `flock` kilitli ve parçalı `cron/run.php`, `risky-data-guard` (onay, gerekçe, snapshot, `audit_logs`) ve repo gizli bilgi güvenliği. |
| **7** | `skills/php85-backend-foundation/SKILL.md` | PHP 8.5 Backend Çekirdeği ve Servis Sözleşmeleri | Backend katmanının sınıf/servis envanterini ve sorumluluk sınırlarını (`Database`, `Router`, `Request`, `Response`, `MigrationRunner`, `CoreSeeder`, `DemoSeeder`, `AuthService`, `RbacGuard`, `CsrfGuard`, `RateLimiter`, `HtmlSanitizer`, `InputSecurityGuard`, `I18nResolver`, `PageBlockService`, `SearchService`, `MediaUploadService`, `RevisionService`, `DynamicFormService`, `RiskyDataGuard`, `AuditLogService`, `CronRunner`, `CacheVersionService`) birleştirir. |
| **8** | `skills/repo-assembly-and-delivery/SKILL.md` | Depo Birleştirme, Kademeli İskelet Kurulumu ve Yeni Proje Teslimi | Tüm modüllerin dizin düzenini, 6 aşamalı teslim sırasını, yeni proje açılış adımlarını ve yeniden kullanılabilir iyileştirmelerin ana repoya geri beslenmesini (`backport`) düzenler. |
| **9** | `docs/architecture/07-build-public-private-phpstan10-agents-and-sh.md` | Ek Parça 7: `html_public`/`public_html` + `private` Çıktı, Sıfır Bağımlılık `esbuild` Binary, PHPStan 10, Ajan Git Erişimi & `.sh` Otomasyonu | Pratik build, tip ve operasyon kapısını kapatır: `public/` -> `html_public`/`public_html` ve `private/` -> üst dizin ayrımı, bağımlılıksız `esbuild` binary derlemesi, **PHPStan level 10**, **Antigravity / Codex / Claude** ajanlarının doğrudan `https://github.com/mehmetekinci21/shared-web-template.git` üzerinde tam yetkili çalışması ve `.sh` yaşam döngüsü/servis/build/yapı/denetim betikleri. |

---

## 3. İlişkilendirme Kuralları: Dokümanlar Birlikte Nasıl Okunmalı?

Ajan bir görev üzerinde çalışırken tek bir `.md` dosyasına körlemesine bağlı kalmamalı, ilgili **çapraz bağlantıları** birlikte değerlendirmelidir:

1. **Veri + UI + Yetki Bağlantısı (`2 + 3 + 5 + 7`):** Herhangi bir UI bileşeni veya CMS ekranı yazılırken; ilgili tablo/alan adları (`2` ve `7`), API zarfı ve arama/revizyon/medya kuralları (`3`) ve görsel/etkileşim varyantları (`5`) aynı anda kontrol edilmelidir.
2. **Medya, Ses, Harita ve Form Bağlantısı (`1 + 2 + 4 + 7`):** Oynatıcılar, TTS, harita ve dinamik formlar geliştirilirken; `LTR`/`RTL` ve dil/lehçe seçimi (`2` ve `4`), `AbortController`/erişilebilirlik (`1`) ve sunucu taraflı doğrulama/güvenlik/RBAC (`4` ve `7`) birlikte uygulanmalıdır.
3. **Hosting, Build, PHPStan 10 ve `.sh` Bağlantısı (`6 + 7 + 8 + 9`):** Bir özellik veya sürüm paketi hazırlanırken; `public/` (`html_public`/`public_html`) ile `private/` (üst dizin) sınırı, `esbuild` binary derlemesi, `PHPStan level 10` analizi ve `.sh` betiklerinin (`scaffold.sh`, `services.sh`, `build.sh`, `audit.sh`) çalışma kuralları birlikte işletilmelidir.
4. **İsimlendirme ve Sözleşme Tutarlılığı:** Tüm dokümanlardaki özel etiket adları, rol hiyerarşisi (`viewer` 10 .. `system_admin` 100), durum enum'ları (`draft`, `published`, `scheduled`, `archived`; `ltr`, `rtl`) ve JSON yanıt anahtarları (`ok`, `data`, `meta`, `error`) birebir korunmalıdır.

---

## 4. Aşamalı İlerleme Protokolü (Adım Adım Uygulama Sırası)

Ajan veya geliştirici, projeyi tek seferde düzensiz bir yığın olarak üretmek yerine aşağıdaki sıralı aşamalarla ilerlemelidir:

### Aşama 0 — Depo Bağlantısı ve Kural Okuma
- Çalışma dizininin **`https://github.com/mehmetekinci21/shared-web-template.git`** uzak deposuna (`origin`) bağlı olduğunu doğrula.
- Dokümanları `1` -> `9` sırasıyla oku; özellikle **Ek Parça 7 (`9. doküman`)** kurallarını aktif çalışma kuralı olarak sabitle.

### Aşama 1 — Yapı Kurulumu (`scaffold`) ve Ajan Yetki Dosyaları
- `scripts/scaffold.sh` ile `public/`, `private/`, `config/`, `scripts/`, `docs/` dizin yapısını, `phpstan.neon.dist` (`level: 10`) dosyasını, `.env.example` şablonunu, `TR`/`EN`/`KU` (`ku-kmr`, `ku-zza`, `ku-ckb`) sözlük iskeletini ve `AGENTS.md` / `CLAUDE.md` / `.antigravity/rules.md` / `.codex/instructions.md` kural dosyalarını oluştur.
- `--public-dir html_public` veya `--public-dir public_html` hedef seçimini netleştir.

### Aşama 2 — Veritabanı, Migrasyon, Seed ve Backend Temeli
- Hedefe uygun MySQL şemasını kur; `0007` yalnız sabit yerel `shared_web_template_dev` içindir ve türetilmiş projelerde körlemesine çalıştırılmaz. Test fixture'ı `0007`'yi asla çalıştırmaz; history `0001`–`0006` + `0008` olur. `0001`–`0006` dosyalarını değiştirme. `core_seed.php` testleri idempotency ve yönetici özelleştirmelerinin korunmasını kanıtlayana ve çalıştırma ayrıca onaylanana kadar seed çalıştırma; `demo_seed.php` varsayılan olarak çalıştırılmaz.
- PHP 8.5 `declare(strict_types=1);` ile çekirdek `Core`, `Database`, `Security`, `Content` ve `Ops` servis sözleşmelerini yaz.

### Aşama 3 — API, Arama, CMS Grid, Revizyonlar ve Medya Seçici
- Standart `{ ok, data, meta, error }` zarfını, çok dilli/lehçeli aramayı, `cms-data-grid`, `record-detail-drawer`, `revision-history-panel` ve `media-picker-modal` + yetkili özel dosya sunumunu inşa et.

### Aşama 4 — Medya Oynatıcılar, TTS, Harita ve Dinamik Formlar
- `hybrid-video-player`, `audio-stream-player`, `tts-reader-bar`, `location-map-box` ve `dynamic-form-renderer` / `cms-form-builder` / `input-security-guard` bileşen ve servislerini ekle.

### Aşama 5 — Ziyaretçi ve CMS UI Bileşen Kataloğu
- `hero-slider`, `content-card`, `site-navbar`, `site-footer`, `sidecar-drawer`, `rich-content-block`, `event-calendar`, `detail-view-layout`, `photo-gallery-viewer`, `document-viewer` ve `cms-page-settings` modüllerini tamamla.

### Aşama 6 — Servis Kontrolü, `esbuild` Binary Build, PHPStan Level 10 ve Denetim
- `scripts/services.sh` ile geliştirme ortamını ve servisleri yönet (`start`/`up`, `stop`/`down`, `restart`, `status`, `check`, `service-start`/`service-stop`).
- `scripts/build.sh` ile `esbuild` binary kullanarak sıfır bağımlılıkla derle ve `release/<TARGET_PUBLIC_DIR>` + `release/private` paketini üret.
- `scripts/audit.sh` ile `PHPStan level 10`, PHP `lint` / `strict_types`, `public/`-`private/` sınır kontrolü ve Git `origin` doğrulamasını koş.

---

## 5. Kod Ajanını (Antigravity, Codex, Claude) Yönlendirme ve Bilgilendirme Protokolü

**Antigravity**, **Codex** veya **Claude** ile çalışırken ajana verilecek talimatlarda şu dört sabit ilke her zaman açık olmalıdır:

1. **Doğrudan Hedef Depo ve Tam Yetki:**
   > "Doğrudan `https://github.com/mehmetekinci21/shared-web-template.git` deposuna bağlı çalışma alanında tam yetkiyle çalış; yerel kopuk/geçici bir alanda bırakma, gerekli düzenleme ve Git işlemlerini bu depo üzerinde yürüt."
2. **Sıfır Harici Paket / Framework ve `esbuild` Binary:**
   > "Harici runtime paket veya CSS/JS framework ekleme; derleme için bağımlılık şişirmeyen `esbuild` binary kullan."
3. **PHP 8.5, MySQL 8.4 ve PHPStan Level 10:**
   > "Tüm PHP kodlarında `declare(strict_types=1);` kullan, MySQL 8.4 uyumlu yaz ve `PHPStan level 10` ile sıfır hata hedefle."
4. **Paylaşımlı Sunucu Ayrımı ve Çok Dilli Destek:**
   > "`public/` çıktısını `html_public` veya `public_html` hedefine, `private/` çıktısını üst dizine ayır; `TR`, `EN` ve `KU` lehçelerini (Kurmanci, Zazaki, Sorani) ve dinamik dilleri destekle."

### Örnek Başlangıç Prompt Şablonu (Ajan İçin)

```text
Bu projede doğrudan https://github.com/mehmetekinci21/shared-web-template.git deposuna bağlı çalışma alanında tam yetkiyle çalış.
Önce kökteki AGENT_PLAYBOOK.md dosyasındaki 1..9 okuma sırasına göre ilgili şartnameleri incele.
Kurallar:
- Harici runtime/CSS/JS paket veya framework kullanma; derlemeyi esbuild binary ile yap.
- PHP 8.5 (declare(strict_types=1);) ve MySQL 8.4 kullan; PHPStan level 10 hatasız olmalı.
- public/ -> html_public (veya public_html) ve private/ -> üst dizin ayrımını koru.
- TR, EN ve KU lehçelerini (Kurmanci, Zazaki, Sorani) + dinamik dilleri ve LTR/RTL yönünü koru.
Şu adımı uygula: [BURAYA İLGİLİ ADIMI / DOSYAYI YAZIN]
```

---

## 6. Teslim Öncesi Kalite ve Uyum Kontrol Listesi

* [ ] **Okuma ve İlişkilendirme Tam mı?** İlgili iş için gereken skill dosyaları ve **Ek Parça 7** birlikte okundu mu?
* [ ] **Doğru Depo ve Yetki Aktif mi?** Değişiklikler `https://github.com/mehmetekinci21/shared-web-template.git` deposuna bağlı çalışma alanında yapıldı mı; `.env`, şifre, anahtar veya kişisel veri repoya girmedi mi?
* [ ] **Sıfır Bağımlılık ve `esbuild` Binary Sağlam mı?** Harici paket/framework eklenmeden `esbuild` binary ile derleme ve `release/<TARGET_PUBLIC_DIR>` + `release/private` ayrımı üretildi mi?
* [ ] **PHPStan Level 10 Geçti mi?** Tüm PHP dosyalarında `declare(strict_types=1);` var mı ve `phpstan analyse --level=10` 0 hata verdi mi?
* [ ] **`.sh` Betikleri Çalışıyor mu?** `scaffold.sh`, `services.sh`, `build.sh` ve `audit.sh` sözdizimi, çıkış kodları ve servis/durum kontrolleriyle doğrulandı mı?
* [ ] **Çok Dilli ve `LTR`/`RTL` Uyumlu mu?** `TR`, `EN`, `KU` lehçeleri (`ku-kmr`, `ku-zza`, `ku-ckb`) ve dinamik diller kırılmadan çalışıyor mu?