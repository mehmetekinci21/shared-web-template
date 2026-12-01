# EK PARÇA (PARÇA 7): Sıfır Bağımlılık Build, `public_html` / `html_public` + `private` Çıktı Mimarisi, PHPStan 10, AI Kod Ajanı Git/Repo Erişimi ve `.sh` Otomasyon Katmanı

## 1. Amaç ve Kapsam

Bu doküman; **HTML5, Modern CSS, Vanilla JS ES2026+, Light DOM Web Components, PHP 8.5, MySQL 8.4** ve **shared hosting** odaklı web uygulaması, CMS paneli ve mobile-first PWA mimarimizin **son** ve eksiksiz tamamlayıcı **parçasıdır**. Bundan sonra ek bir parça açılmasına gerek kalmayacak şekilde şu beş kritik alanı birleştirir:

1. **Paylaşımlı Sunucu (`html_public` / `public_html` + Üst Dizin `private`) Çıktı ve Paketleme Mimarisi**
2. **Sıfır Bağımlılık Derleme (`esbuild` Binary) ve Sürüm Senkronizasyonu**
3. **Tip Güvenliği ve PHPStan Level 10 Doğrulama Kapısı**
4. **AI Kod Ajanları (Antigravity, Codex, Claude vb.) için Merkezi GitHub Repo Bağlantısı ve Tam Yetkili Çalışma Kuralları (`https://github.com/mehmetekinci21/shared-web-template.git`)**
5. **Yerel Geliştirme, Servis Yönetimi, Build, Yapı Kurulumu ve Denetim İçin `.sh` Otomasyon Seti**

## 2. Temel ve Değişmez Kurallar

* **Sıfır Harici Paket ve Framework Bağımlılığı:** Uygulama çalışma zamanında ve arayüz katmanında Tailwind CSS, Bootstrap, jQuery, React, Vue veya harici JS/CSS paketleri kullanılmaz. Derleme aracı olarak geliştirme ortamında bağımlılık şişirmeyen tek başına çalışan **`esbuild` binary** tercih edilir.
* **Web Kökü ve Üst Dizin İzolasyonu:** Paylaşımlı hosting ortamında dışarı açık web dizini (`html_public` veya `public_html`, yapılandırılabilir `TARGET_PUBLIC_DIR`) ile üst dizin (`private` / `storage` / `config` / `database`) kesin olarak ayrılır. Hassas yapılandırmalar, özel dosyalar, loglar, yedekler ve migration/seed betikleri web kökünden doğrudan erişilemez.
* **Uzak Depo Tek Gerçek Kaynak (`Single Source of Truth`):** AI kod ajanları (Antigravity, Codex, Claude vb.) geçici veya izole çalışma alanlarında kopuk kopyalar üretmek yerine doğrudan **`https://github.com/mehmetekinci21/shared-web-template.git`** deposuna bağlanarak, gerekli remote/kimlik/yetki yapılandırmasıyla tüm geliştirme, güncelleme, doğrulama ve sürüm adımlarını bu depo üzerinde yürütür.
* **PHPStan Level 10 Zorunluluğu:** PHP 8.5 kod tabanında `declare(strict_types=1);` ve `phpstan analyse --level=10` sıfır hatayla tamamlanmadan sürüm paketi üretilmez.
* **Özetlemeden Tam Detay:** Teknik dokümanlarda, kurallarda ve kontrol listelerinde eksik veya belirsiz alan bırakılmaz.

## 3. Paylaşımlı Sunucu Çıktı Mimarisi (`html_public` / `public_html` + Üst Dizin `private`)

Paylaşımlı sunucularda (cPanel, Plesk, DirectAdmin veya özel web kökleri) web dizini adı `public_html` ya da `html_public` olabilir. Build/paketleme katmanı bu iki hedefi de destekleyecek biçimde yapılandırılabilir (`WEB_ROOT_DIR=html_public` veya `WEB_ROOT_DIR=public_html`) tasarlanır:

### 3.1 `public` Çıktısı -> Sunucuda `html_public` (veya `public_html`) İçine Yüklenecekler

* Giriş noktaları (`index.php`, `api.php`, `manifest.php` / `manifest.webmanifest`, `sw.js`).
* `esbuild` ile derlenmiş ve sürüm/hash etiketli frontend varlıkları (`assets/js/...`, `assets/css/...`).
* Genel kullanıma açık medya dosyaları (`uploads/public/...`).
* `robots.txt`, güvenlik ve önbellekleme başlık kuralları (`.htaccess` veya sunucu kural dosyaları).
* **Kesinlikle bulunmaması gerekenler:** `.env`, gizli anahtarlar, veritabanı şifreleri, `private/` dosyaları, ham loglar, yedek arşivler, geliştirme/test betikleri ve `.git`.

### 3.2 `private` Çıktısı -> Sunucuda Üst Dizin (`private` / Uygulama Kökü) İçine Yüklenecekler

* Uygulama çekirdeği (`private/src/`, `private/locales/`, `private/templates/`); gizli olmayan kök proje yapılandırması (`config/`) release private paketine eşlenir.
* Depo kaynağındaki veritabanı migrasyonları (`database/migrations/*.sql`) ve tohumlama betikleri (`database/seeds/*.php`), dağıtım paketinde `release/private/database/` altında bulunur.
* Zamanlanmış görev giriş noktası (`cron/run.php`).
* Özel / yetkiye tabi yüklenen dosyalar (`storage/private_uploads/...`), uygulama logları (`storage/logs/...`), önbellekler (`storage/cache/...`) ve sistem/uygulama yedekleri (`storage/backups/...`).
* **Güvenlik kuralı:** `private` dizini web kökünün üstünde konumlandırılır; ayrıca sunucu seviyesinde doğrudan HTTP erişimini reddeden kurallarla korunur.

### 3.3 Dağıtım Paketi (`release/`) Hazırlama ve Doğrulama

* Build çıktısı `release/<TARGET_PUBLIC_DIR>/` ve `release/private/` olarak ayrı klasörlerde üretilir. Kaynak `public/` içeriği web paketi, kaynak `private/` + `database/` + gizli olmayan `config/` içeriği private pakettir.
* Paket doğrulama adımı; `public/` içinde gizli anahtar, `.env`, `.git` veya `private` kaynak sızıntısı olup olmadığını tarar, `private/` içinde gerekli dizinlerin ve çalıştırılabilir/okunabilir izinlerin tutarlılığını kontrol eder.
* Canlı yayına geçişte önce yedek alınır, ardından `private/` (üst dizin) ve `html_public` / `public_html` (web dizini) güncellenir, yalnız hedefe onaylı migrasyonlar uygulanır ve sürüm/önbellek anahtarları yenilenir. `core` seed, idempotency ve yönetici özelleştirme koruması testlerle kanıtlanıp çalıştırma ayrıca onaylanmadan çalıştırılmaz.

## 4. Sıfır Bağımlılık Derleme (`esbuild` Binary) ve Sürüm Yönetimi

* **Bağımlılıksız İkili (`esbuild` Binary):** Geliştirme ortamında proje bağımlılıklarını şişirmeden JS ve CSS paketlemek için tek başına çalışan `esbuild` binary kullanılır (`ESBUILD_BIN` ortam değişkeni veya standart binary yolu üzerinden çağrılır).
* **Giriş Noktaları (`Entrypoints`):**
  * Ana uygulama kabuğu ve bileşen çekirdeği (`BaseComponent`, `app-shell`, `api-client`, `i18n`, `cms-data-grid`, `media-picker-modal`, oynatıcılar, `tts-reader-bar`, `location-map-box`, `dynamic-form-renderer`, UI katalog bileşenleri).
  * PWA katmanı (`sw.js`, `offline-sync-manager`, `sw-cache-controller`, `pwa-install-prompt`, `platform-bridge`, `permission-guard`).
  * Katmanlı stil sistemi (`@layer reset, tokens, base, layout, components, utilities, overrides` ve `LTR`/`RTL` kuralları).
* **Sürüm ve Önbellek Senkronizasyonu:** Her build işleminde `BUILD_ID` / içerik hash'i üretilir. Bu sürüm değeri PHP yapılandırmasına, `manifest.webmanifest` / `manifest.php` çıktısına, `sw.js` önbellek adına ve statik varlık URL'lerine yansıtılarak tarayıcı ve Service Worker önbelleklerinde eski sürümde takılı kalma riski önlenir.
* **Geliştirme (`dev`) vs. Üretim (`prod`) Modu:**
  * `dev`: Hızlı derleme, gelişmiş hata/kaynak bilgisi, yerel geliştirme sunucusuyla hızlı döngü.
  * `prod`: Küçültülmüş/temizlenmiş çıktı, hassas hata/kaynak haritası sızıntısının engellenmesi ve `html_public` + `private` paketinin hazır hale getirilmesi.

## 5. Tip Güvenliği ve PHPStan Level 10 Standardı

* **PHP 8.5 Katı Tip Kuralları:** Her PHP dosyasında `declare(strict_types=1);` bulunur; tüm parametre, dönüş, union/nullable ve sınıf özellikleri açık tiplerle yazılır.
* **PHPStan Level 10 Kapısı:** `phpstan analyse --level=10` (veya proje yapılandırmasındaki level 10 tanımı) çalıştırılır. Dizi anahtarları, dönüş değerleri, `null` kontrolleri, istisna akışları ve genel tipler (`array<string, mixed>`, `list<...>`, `non-empty-string` vb.) level 10 seviyesinde eksiksiz tanımlanır.
* **İstemci Sözleşme ve Tip Tutarlılığı:** Vanilla JS ES2026+ modülleri, API JSON zarfıyla (`{ ok, data, meta, error }`), `CustomEvent` payload'larıyla, `ElementInternals` form alanlarıyla ve PHP endpoint sözleşmeleriyle birebir uyumlu `JSDoc` tip tanımları ve runtime doğrulama kontrolleri taşır.
* **Güvenlik ve Hata Maskeleme:** SQL enjeksiyonu, XSS, CSRF, yetki aşımı, güvensiz dosya yükleme ve yakalanmamış hata sızıntıları hem statik analiz (`PHPStan 10`) hem de denetim betikleriyle kontrol edilir.

## 6. AI Kod Ajanları (Antigravity, Codex, Claude vb.) İçin Merkezi GitHub Repo Bağlantısı ve Tam Yetki Kuralları

Geliştirme sürecinde kullanılan AI kod ajanları (Antigravity, Codex, Claude ve benzeri ajanlar) yerel dosya sisteminde izole/kopuk denemeler yapmak yerine doğrudan **`https://github.com/mehmetekinci21/shared-web-template.git`** deposu ile çalışacak şekilde kurgulanır:

1. **Uzak Depo Bağlantısı (`origin`):** Çalışma ortamında `git remote -v` kontrol edilir; `origin` yoksa veya farklıysa `https://github.com/mehmetekinci21/shared-web-template.git` olarak ayarlanır ve güncel durum (`fetch` / `pull` / branch durumu) doğrulanır.
2. **Tam Erişim ve Çalışma Yetkisi:** Ajan; depo içinde dosya oluşturma, düzenleme, silme/taşıma, migration/seed/PHP/JS/CSS/sh dosyalarını güncelleme, `PHPStan 10` ve `esbuild` denetimlerini çalıştırma ve yetki tanımlı `git` iş akışlarını (`commit` / `push` / branch yönetimi — kullanıcının belirlediği dal ve güvenlik kuralları çerçevesinde) doğrudan bu depo üzerinde yürütür.
3. **Gizli Bilgi ve Repo Hijyeni:** Ajan hiçbir koşulda gerçek şifre, token, API anahtarı, `.env` içeriği veya kişisel/KVKK veriyi repoya yazmaz; repodaki tüm doküman, skill, migration, seed, backend ve frontend kodlarını tek bir tutarlı bütün halinde senkron tutar.
4. **Çakışma ve Kopukluk Önleme:** Ajan değişiklik yapmadan önce mevcut depo durumunu kontrol eder, yarım kalan veya başka bir ajan/adımda üretilmiş dosyaların üzerine körlemesine basmaz ve değişiklikleri ilgili modül/parça sözleşmelerine uygun şekilde kaydeder.

## 7. Yerel Geliştirme, Servis, Build, Yapı Kurulumu ve Denetim İçin `.sh` Otomasyon Seti

Proje kökünde yer alan modüler `.sh` betikleri (örneğin `scripts/env.sh`, `scripts/dev.sh`, `scripts/service.sh`, `scripts/build.sh`, `scripts/audit.sh`, `scripts/scaffold.sh` ve tek girişli `manage.sh`), geliştirme ortamının tüm yaşam döngüsünü tek komut setiyle yönetir:

### 7.1 Çalıştırma, Durdurma ve Yeniden Başlatma

* **Başlatma (`start` / `up`):** Gerekli ortam değişkenlerini yükler, eksikse güvenli şablon/varsayılan kontrollerini yapar, yerel geliştirme sunucusunu/ortamını başlatır ve PID/durum bilgisini kaydeder.
* **Durdurma (`stop` / `down`):** Çalışan yerel geliştirme süreçlerini temiz sinyallerle durdurur, kilit/PID dosyalarını toparlar.
* **Yeniden Başlatma (`restart`):** `stop` ve `start` adımlarını sırayla ve güvenli biçimde uygular.

### 7.2 Servisleri Açma, Kapatma, Durum Denetleme ve Servis Kontrolü

* **Servis Açma / Kapatma (`service up|down <servis_adi>|all`):** Ortamda tanımlı servisleri (örneğin web/PHP servisi, veritabanı servisi veya yerel yardımcı servisler) tek tek ya da toplu olarak açar/kapatır; servis yoksa veya yetki/ortam uygun değilse açık hata kodu ve yönlendirme döndürür.
* **Durum Denetleme ve Servis Kontrolü (`status` / `health`):** Süreçlerin ayakta olup olmadığını, port/bağlantı durumunu, veritabanı/migration erişimini ve servis sağlığını denetleyip net durum raporu üretir.

### 7.3 Build Etme ve Gerekli Yapıyı Oluşturma

* **Gerekli Yapıyı Oluşturma (`init` / `scaffold`):** Depo veya yeni proje dizin yapısını (`docs/`, `skills/`, `database/migrations/`, `database/seeds/`, `public/`, `private/`, `config/`, `scripts/`, `tests/`, `release/`) oluşturur; `.gitignore` ve `.env.example` gibi temel dosyaları güvence altına alır. `backend/` ve `frontend/` paralel kaynak kökleri oluşturulmaz.
* **Build Etme (`build`):** `esbuild` binary ile frontend JS/CSS/PWA varlıklarını derler, sürüm etiketlerini günceller ve `html_public` / `public_html` (`public`) ile üst dizin (`private`) çıktı paketini hazırlar.

### 7.4 Kod, Tip, Mimari ve Güvenlik Denetimi (`audit` / `check`)

* **PHPStan Level 10 Analizi:** Tüm PHP kaynak kodlarını `level 10` ile tarar ve raporlar.
* **Kod ve Yapı Denetimi:**
  * Yasaklı harici framework/paket referanslarını ve `public` dizinine sızmış hassas/özel dosyaları (`private`, `.env`, anahtarlar, loglar) denetler.
  * Migration sıra numarası/bütünlüğünü, seed kurallarını, `LTR`/`RTL` ve `i18n` (`TR`, `EN`, `KU` lehçeleri ve dinamik diller) yapılarını, `BaseComponent` yaşam döngü kurallarını ve `risky-data-guard` / `audit_logs` / `soft-delete` sözleşmelerini kontrol eder.
  * Tüm betiklerde `set -euo pipefail`, anlamlı çıkış kodları (`0` başarılı, `>0` hatalı) ve tekrar çalıştırılabilirlik (`idempotency`) esas alınır.

## 8. Parça 7 Envanteri ve Doğrulama Kontrol Listesi

| Bileşen / Betik / Modül | Tür | Sorumluluklar ve Kapsam |
| :--- | :--- | :--- |
| `public` (`html_public` / `public_html`) & `private` Çıktı Paketi | Dağıtım & Dizin Mimarisi | Genel web varlıklarını `html_public`/`public_html` hedefine, hassas/özel kod, veri, log, yedek ve migration/seed dosyalarını üst dizindeki `private` alanına ayırma |
| `esbuild` Binary Build Hattı | Sıfır Bağımlılık Derleyici | Harici paket yüklemeden JS/CSS/PWA varlıklarını derleme, sürüm/hash üretme, `dev`/`prod` çıktıları oluşturma |
| `phpstan` Level 10 Kapısı | Statik Tip & Kalite Analizi | PHP 8.5 `declare(strict_types=1);` ve sıkı tip kurallarına göre `level 10` doğrulaması |
| AI Ajan Git/Repo Bağlantı Standardı (`shared-web-template.git`) | Çalışma & Erişim Protokolü | Antigravity, Codex, Claude vb. ajanların yerel kopuk ortam yerine doğrudan `https://github.com/mehmetekinci21/shared-web-template.git` üzerinde tam yetkiyle çalışmasını sağlama |
| `.sh` Yaşam Döngüsü, Servis, Build, Yapı & Denetim Betikleri | Otomasyon Seti | Başlatma, durdurma, yeniden başlatma, servis açma/kapatma, durum/servis kontrolü, yapı oluşturma (`init`/`scaffold`), `esbuild` build ve `PHPStan 10` + güvenlik/repo denetimi |

### Doğrulama Kontrol Listesi

* **Web Kökü ve Üst Dizin Ayrımı:** Build çıktısı alındığında `public` (`html_public` / `public_html`) içinde `.env`, gizli anahtar, log, yedek veya `private` kaynak dosyası bulunmadığı doğrulanmalı.
* **`esbuild` Binary Çalışması:** Harici `node_modules` veya framework kurmadan `esbuild` binary ile temiz build alındığı ve sürüm etiketlerinin güncellendiği test edilmeli.
* **PHPStan Level 10:** `phpstan analyse --level=10` komutu 0 hata ile tamamlanmalı.
* **Repo Bağlantısı (`https://github.com/mehmetekinci21/shared-web-template.git`):** Ajan çalışma ortamının `origin` olarak `https://github.com/mehmetekinci21/shared-web-template.git` adresine bağlı olduğu ve değişikliklerin doğrudan bu depo üzerinden yönetildiği doğrulanmalı.
* **`.sh` Komutları ve Durum Kontrolü:** Çalıştırma, durdurma, servis açma/kapatma, durum denetleme, servis kontrolü, build, yapı oluşturma ve denetim `.sh` komutlarının hata durumlarında net mesaj ve sıfır/sıfır-dışı çıkış kodlarıyla eksiksiz çalıştığı doğrulanmalı.