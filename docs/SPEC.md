# Shared-Web Genel CMS Temeli — Ürün ve İlk Dilim Şartnamesi

- **Durum:** Milestone 1 planı onaylandı; HTTP çekirdeği GitHub'a gönderildi; migration `0001`–`0008` yerel geliştirme şemasında uygulandı; core seed sürüm `0001` odaklı testler ve ayrı çalıştırma onayından sonra bir kez uygulandı; demo seed çalıştırılmadı
- **Tarih:** 2026-12-01
- **Profil:** `shared-web`
- **Kaynak:** `AGENTS.md`, `AGENT_PLAYBOOK.md`, kabul edilmiş mimari kararlar ve ilgili `skills/` sözleşmeleri

## 1. Ürün hedefi

Benzer kurumsal web sitesi ve yönetim paneli projelerinde yeniden kullanılabilecek, paylaşımlı hosting üzerinde çalışabilen genel amaçlı bir CMS/uygulama temeli hazırlamak. Temel; proje geliştiricilerinin mevcut modül sözleşmelerini küçük, test edilebilir dilimler halinde hayata geçirmesine imkân vermelidir.

Bu depo belirli bir kurumun veya sektörün içeriğini değil, tekrar kullanılabilir altyapıyı sağlar.

## 2. Kullanıcılar ve güven sınırları

- **Proje geliştiricisi:** Temeli yeni bir projeye uyarlar, yapılandırır ve sürüm paketini hazırlar.
- **Site ziyaretçisi:** Yalnızca açıkça herkese sunulan sayfa ve API işlevlerini kullanır.
- **CMS kullanıcısı/yöneticisi:** İleriki dilimlerde rol ve izinlerine göre içerik yönetir.
- **Güven sınırları:** Tarayıcı girdisi ve istek gövdesi güvenilmezdir; PHP uygulaması `private/` altında kalır. Gerçek parola, token, `.env`, kişisel/KVKK verisi veya dış servis kimlik bilgisi kaynakta tutulmaz.

## 3. Ürün kapsamı ve dışlamalar

### Uzun vadeli ürün kapsamı

Uygulama, onaylı modül sözleşmelerini izleyerek çekirdek HTTP ve veritabanı altyapısını; kimlik/RBAC ve güvenlik servislerini; çok dillilik, içerik/CMS, medya/form ve operasyon modüllerini aşamalı biçimde tamamlar. Bu listenin tamamı ilk değişiklik veya tek sürüm kapsamı değildir.

### Milestone 1 — küçük, dikey dilimler

#### Dilim 1: HTTP çekirdeği

İlk dikey dilim, veritabanı migrasyonu çalıştırmadan genel HTTP uygulama yüzeyini kurar:

- İstek metodu, yol, query/form değerleri ve JSON gövdesini kontrollü biçimde temsil etme.
- Bozuk JSON, desteklenmeyen içerik türü ve yapılandırılmış gövde boyutu sınırı hatalarını açıkça bildirme.
- Metot/yol eşlemesi yapan router; bilinmeyen yol için `404`, eşleşen yolun yanlış metodu için `405`.
- Başarı ve hata yanıtlarında `{ ok, data, meta, error }` zarfı; istemciye stack trace, dosya yolu, SQL veya sır sızdırmama.
- `/api/v1/health` üzerinde yalnızca uygulamanın HTTP katmanının çalıştığını belirten, altyapı/DB sağlığını iddia etmeyen minimal kontrol yanıtı.
- Çekirdek davranışı kapsayan otomatik testler ve yerel HTTP smoke doğrulaması.

Bu dilimin teknik tasarımı ürün sahibi tarafından onaylandı; uygulama ve doğrulama bekliyor.

#### Onaylı HTTP davranış sözleşmesi

- PHP 8.5 tabanıyla uyumlu tipli `Request`, `Response` ve `Router` sınıfları `private/src/Core/` altında; front controller `public/api.php` altındadır.
- JSON ve URL-encoded istek gövdeleri desteklenir; multipart/dosya aktarımı medya dilimine bırakılır. JSON gövde varsayılan üst sınırı 1 MiB'dır ve istek oluşturulurken daha düşük/yüksek güvenli sınırla değiştirilebilir. Okuma sınırı en fazla `limit + 1` bayttır; `Content-Length` tek başına güvenilir kabul edilmez.
- Boş gövde, JSON `null` ve geçersiz JSON birbirinden ayırt edilir. JSON çözümleme/kodlama hataları exception/typed error olarak işlenir; başarı benzeri varsayılan değer üretilmez.
- Tam yol/metot eşleşmesi kullanılır. Bilinmeyen yol `404`; bilinen yolun yanlış metodu `405` ve `Allow`; GET rotasının HEAD karşılığı aynı status/header ile boş gövdedir.
- JSON yanıt şekli: başarı `{ "ok": true, "data": ..., "meta": {}, "error": null }`; hata `{ "ok": false, "data": null, "meta": {}, "error": { "code": "...", "message": "...", "fields": {} } }`. Boş nesne alanları JSON array değil object olmalıdır.
- Hata kodları: `INVALID_JSON`/400, `PAYLOAD_TOO_LARGE`/413, `UNSUPPORTED_MEDIA_TYPE`/415, `NOT_FOUND`/404, `METHOD_NOT_ALLOWED`/405, `INTERNAL_ERROR`/500.
- Her API yanıtı `application/json; charset=utf-8`, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer` ve `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` taşır. CORS ve HSTS bu dilimde açılmaz.
- `public/.htaccess` yalnız `/api/v1/*` yolunu front controller'a yönlendirir; Nginx eşdeğeri dokümante edilir. Gerçek barındırıcı kural desteği deploy öncesi ayrıca doğrulanır.
- `/api/v1/health` yalnız HTTP uygulama yanıtını bildirir. Beklenmeyen hata istemcide genel 500 üretir; yanıt stack/path/SQL/sır içermez. Güvenli sunucu logu hedefi sağlanmadan ayrıntılı hata/stack loglanmaz.
- Yerel smoke testi PHP built-in server'ı yalnız `127.0.0.1` üzerinde kullanır; bu sunucu üretim için kullanılmaz.

#### Dilim 2: Yalnız yerel geliştirme veritabanı ve migration runner

- MySQL 8.4+ yerel geliştirme ortamına bağlanan, PDO prepared statements kullanan PHP `Database` temeli.
- Onaylanan yerel hedef `shared_web_template_dev` şemasıdır. Migration `0001`–`0008` burada uygulanmış ve checksum'ları doğrulanmıştır. Core seed sürüm `0001` ayrı onayla bir kez çalıştırılmıştır; demo seed çalıştırılmamıştır.
- Migration sırası, checksum ve güvenli hata akışı önce DB bağlantısı gerektirmeyen testlerle doğrulandı; migration `0001`–`0007` ardından onaylı yerel şemada, `0008` ise daha sonraki ayrı onayla uygulandı. Her DDL öncesi migration hesabının kapsamı ve salt-okunur preflight doğrulanmalıdır.
- Uygulanmış migration checksum uyuşmazlığı, dosya sıra boşluğu, beklenmeyen ledger durumu veya yarım kalmış DDL saptanırsa otomatik devam/tekrar yerine açık hata ve operatör incelemesi.
- Root yalnızca yerel şema/hesap hazırlığında gerekirse kullanılabilir; PHP uygulaması root kullanmaz. Migration ve runtime hesapları şema kapsamlı, ayrı ve en az yetkili olmalıdır.
- Sırlar yalnız süreç ortamından veya gitignore kapsamındaki yerel yapılandırmadan sağlanır; komut satırı argümanlarına, loglara, kaynak koda veya release'e yazılmaz.
- MySQL DDL implicit commit yaptığı için migration dosyası hatasında otomatik rollback veya körlemesine tekrar yapılmaz. Otomatik down migration yoktur.

#### Dilim 3: Core seed idempotency ve şema sözleşmesi

- Seed kaynakları doğal anahtarlarla yalnız eksik satırları ekler; başarıyla uygulanmış sürüm `core_seed_ledger` içinde SHA-256 ile kaydedilir. Checksum, her sürümün kimliğini, sınıfını, sıralı kaynak dosyası adlarını ve ham içeriklerini kapsar; dispatcher ve uygulanmış sürüm manifestleri değişmez, yeni sürümler eklenir. Her sürüm atomik transaction ve ayrı MySQL advisory lock altında uygulanır; uygulanmış kaynak değişikliği ve belirsiz birden fazla `/` menü adayı açıkça hata verir.
- Mevcut tek `/` menü adayı, kimliği, çocukları ve çevirileriyle korunur; aday yoksa eklenir. Mevcut menü etiketleri, çeviriler, dil/rol/izin metaverisi, ayarlar ve RBAC atamaları güncellenmez. Yeni varsayılanlar yeni, eklemeli bir seed sürümü gerektirir.
- Unit testler bu davranışların çekirdek SQL/transaction katmanını kapsar. `scripts/prepare-core-seed-test.php`, önceden oluşturulmuş boş `shared_web_template_seed_test` şemasını hazırlar: loopback `shared_web_template_dev` kaynağının tam migration `0001`–`0007` geçmişini ve boş uygulama tablolarını doğrular; yalnız tablo yapısını kopyalar, yalnız ledger `0001`–`0006` satırlarını taşır, sabit hedefli `0007` kaydını taşımaz/çalıştırmaz ve tam `0008` SQL'ini yalnız test şemasında uygular. `tests/Integration/core-seed.php` yalnız loopback test şemasında çalışır ve tam `0001`–`0006` + `0008` geçmişini, `0007` yokluğunu zorunlu kılar. Bu fixture ve entegrasyon testi, ana şema boşken başarıyla tamamlandı; test şeması/grant sonradan kaldırıldı. Ana şema artık seed verisi içerdiğinden helper mevcut `shared_web_template_dev` üzerinde tekrar çalıştırılmamalıdır.
- `core_seed.php` ancak odaklı unit ve disposable MySQL entegrasyon testleri geçtikten ve ayrı çalıştırma onayı alındıktan sonra çalıştırılabilir. Bu özgün dilimin kapsamı ana şemada seed çalıştırmayı içermiyordu; sonraki ayrı uygulama görevi ve onayı `docs/TASKS.md` içinde kayıtlıdır.
- `demo_seed.php` varsayılan olarak çalıştırılmaz; temizleme/retention akışı ayrıca onaylanır.
- Mevcut `0001`–`0007` migration dosyaları değiştirilmez. Skill sözleşmeleriyle mevcut tablo/alan farklılıkları, bağımlı CMS servisleri yazılmadan önce ayrı veri modeli kararıyla çözülür; gerekirse ileri yönlü yeni numaralı migration kullanılır.

#### Onaylı MySQL collation dilimi

- Kanonik collation `utf8mb4_0900_ai_ci` ve hedef gereksinimi MySQL 8.4+’tır; bu collation için MariaDB uyumluluğu ayrı bir karar olmadan onaylı değildir.
- Migration `0001`–`0006` byte-for-byte immutable kalır. Sabit hedefli migration `0007`, `shared_web_template_dev` şemasının varsayılanını değiştirir ve bu altı migration'ın bildirdiği tam 34 tabloyu (ledger `schema_migrations` dahil) parent-first dönüştürür; onaylı ana şemada uygulanmıştır ve hiçbir zaman test şemasına uygulanmaz.
- Dönüşüm boyunca `FOREIGN_KEY_CHECKS` kapatılır ve başarılı dönüşüm sonunda tekrar açılır. DDL kısmi kalırsa manuel inceleme gerekir; migration tekrar çalıştırılmaz, şema drop edilmez ve otomatik rollback varsayılmaz.
- Migration `0007`, onaylı `shared_web_template_dev` şemasında sabit hedef/hash kontrolüyle uygulandı. İleri migration `0008` yalnız `core_seed_ledger` tablosunu ekledi; `0001`–`0007` ve `0007`'nin koruması değişmedi. Core seed sürüm `0001`, entegrasyon doğrulamasından ve ayrı çalıştırma onayından sonra bir kez uygulandı.

### İlk dilim dışı

- Kimlik doğrulama, oturum, CSRF, rate limiting, RBAC veya CMS ekranları.
- Uzak, staging veya üretim veritabanına bağlanma; canlıda migration/seed çalıştırma.
- Mevcut veya adı açıkça onaylanmamış yerel veritabanında değişiklik, silme veya sıfırlama.
- PWA, offline kuyruk, WebView köprüsü, medya/form işlevleri.
- Belirli bir müşteriye/kuruma ait içerik ve gerçek kişisel veri.
- Üçüncü taraf çalışma zamanı bağımlılığı, framework, push, deploy veya uzak kaynak üzerinde işlem.

## 4. Kabul ölçütleri — ilk dilim

1. Tüm yeni PHP dosyaları `declare(strict_types=1);` ile başlar; analiz PHPStan Level 10'da hatasızdır.
2. İstek çözümleme; geçerli JSON, boş gövde, bozuk JSON, desteklenmeyen içerik türü ve sınırı aşan gövde durumlarını ayırt eder. Hatalı girdi başarı gibi varsayılan bir değere dönüştürülmez.
3. Router eşleşen handler'ı doğru metot/yolda bir kez çağırır; eşleşmeyen yol `404`, yanlış metot `405` üretir.
4. HTTP yanıtları standart zarfı ve JSON içerik türünü kullanır; JSON kodlama veya uygulama hataları sessizce başarıya çevrilmez.
5. `/api/v1/health` yalnızca HTTP uygulama katmanının durumunu bildirir; DB, sürüm, ortam değişkeni veya sunucu içi ayrıntıyı ifşa etmez.
6. Otomatik testler kabul ölçütlerindeki normal ve hata yollarını doğrular; yerel PHP sunucusu üzerinden smoke testi uç noktayı ve yanıt zarfını doğrular.
7. `public/`–`private/` sınırı ve mevcut `shared-web` kuralları korunur; bağımlılık manifesti veya runtime paketi eklenmez.
8. HTTP dilimi hiçbir DB'ye bağlanmadan doğrulanır; DB dilimi yalnızca ayrıca adı onaylanmış yerel geliştirme şemasında çalışır.
9. Unit testler seed idempotency, yönetici özelleştirmesi, ledger checksum/versiyon ve belirsiz menü hatasını kapsar; MySQL entegrasyonu yalnız loopback `shared_web_template_seed_test` şemasında çalışır. Ana geliştirme şemasındaki seed, ancak bu testler ve ayrı çalıştırma onayı sonrasında uygulanır; mevcut `0001` sürümü onayla bir kez çalıştırılmıştır.
10. Hiçbir sır komuta, loga, kaynak koda veya commit'e eklenmez; uygulama DB bağlantısı root kullanmaz.
11. Uygulanmış migration dosyaları değişmez; şema/skill farkları yeni CMS kodundan önce ayrı veri modeli kararı ve gerekirse ileri migration ile çözülür.

## 5. Hata, kötüye kullanım ve gizlilik durumları

- İstemciden gelen gövde boyutu bellek tüketimini sınırlamak için yapılandırılmış bir üst sınırla denetlenir.
- Bozuk JSON, beklenmeyen içerik türü, bilinmeyen yol ve metot uyuşmazlığı belirgin, tutarlı HTTP hata yanıtı üretir.
- Genel hata sınırı dahili hata ayrıntılarını istemciye yansıtmaz; tam tanılama yalnızca güvenli sunucu loglama tasarımı onaylandıktan sonra eklenir.
- Health yanıtı dağıtım topolojisi veya bileşenlerin varlığı hakkında bilgi vermez.
- İlk HTTP diliminde kalıcı veri ve kişisel veri işleme yoktur. Yerel DB dilimlerinde kişisel/KVKK verisi kullanılmaz. Seed kaynak kodu kendi başına DB bağlantısı açmaz; core seed sürüm `0001` daha sonra testler geçip ayrı onay verildikten sonra yerel şemaya uygulandı.
- Mevcut veritabanı adıyla çakışma veya bağlantının yerel hedef olduğunun kanıtlanamaması halinde işlem başlamadan durur.

## 6. Profil ve değişmez kısıtlar

- `shared-web`: PHP 8.5+, MySQL 8.4+ (`utf8mb4_0900_ai_ci` için); bu collation ile MariaDB uyumluluğu ayrı karara kadar onaylı değildir. Semantik HTML, modern CSS ve native browser API'leri. PHP 8.6, resmi destek takviminde yayımlanmış ve yerel ortamda mevcut olsa da hedef shared host doğrulanana kadar kaynaklar PHP 8.5 tabanıyla uyumlu kalır.
- Kaynak yerleşimi: `public/` web kökü; `private/` doğrudan web erişimi dışında.
- API sözleşmesi: `{ ok, data, meta, error }`; dış tüketiciye açık API yolu sürümlüdür.
- Harici runtime/framework bağımlılığı ve proje Node bağımlılığı eklenmez. Esbuild yalnızca kabul edilmiş build kurallarına göre proje dışı bağımsız binary olabilir.
- Uygulanmış migration'lar immutable kalır. Mevcut seed kaynakları ancak idempotency/özelleştirme koruması testiyle bir ihlal kanıtlanır ve düzeltme ayrı kapsamda onaylanırsa değiştirilebilir; gerçek veri üzerinde işlem yapılmaz.
- TR, EN, KU-KMR, KU-ZZA, KU-CKB ve LTR/RTL davranışları sonraki ilgili dilimlerde korunur.

## 7. Dilimleme ve teslim akışı

1. Ürün sahibi genel CMS hedefini, HTTP çekirdeği tasarımını ve yerel DB diliminin kapsam/sınırlarını onayladı.
2. HTTP dilimi bağımsız uygulanıp test edilir.
3. DB dilimi için Database Administrator incelemesi ve staged tasarım onayı alındı; sahibi yerel migration çalıştırmasına koşullu izin verdi. Bağlantı/DDL öncesinde loopback hedef, MySQL 8.4+, boş şema, canonical collation ve yalnız hedef şemaya yetkili non-root hesap doğrulanmalıdır.
4. Her dilim lint, PHPStan, hedefli test ve uygun kalite/güvenlik incelemesinden geçer.
5. Release kanıtı ve branch/commit kapsamı netleşince commit oluşturulur. Bu şartnamenin ilk onayında push yetkisi verilmemişti; daha sonra core-seed dilimi için ayrı push onayı verildi ve `c41dacf` `feature/shared-web-core` dalına gönderildi. Deploy ve uzak migration hâlâ ayrıca onay gerektirir.

## 8. Açık kararlar

- `shared_web_template_dev` onaylı yerel şemadır; `0001`–`0008` uygulanmış, core seed sürüm `0001` bir kez çalıştırılmış ve demo seed çalıştırılmamıştır. Fixture helper boş kaynak gerektirdiği için mevcut seed'li şemada tekrar çalıştırılmamalıdır.
- Provisioning, migration ve runtime hesap ayrımı ile minimum yetki listesi plan aşamasında netleştirilmelidir; sohbet içinde paylaşılan parola kullanılmamalı ve sahibi tarafından yenilenmelidir.
- Migration/skill tablo-alan uyuşmazlıkları bağımlı CMS kodundan önce incelenip yeni forward migration gerekip gerekmediği karara bağlanmalıdır.
- Mevcut çalışma dalı `feature/shared-web-core`; core-seed commit'i `c41dacf` push edilmiş ve çalışma ağacı temizdir. Sonraki schema/skill sözleşmesi tasarımı ayrı onay kapısındadır.
