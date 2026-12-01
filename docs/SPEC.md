# Shared-Web Genel CMS Temeli — Ürün ve İlk Dilim Şartnamesi

- **Durum:** Milestone 1 kapsamı onaylandı — DB tasarımı ve hedef adı bekliyor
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

#### Dilim 2: Yalnız yerel geliştirme veritabanı

- Mevcut MySQL 8.4 yerel geliştirme ortamına bağlanan, PDO prepared statements kullanan PHP `Database` temeli.
- Veritabanı adı ve yerel hedef açıkça onaylanmadan hiçbir veritabanına bağlanma veya şema oluşturma.
- Yalnız yeni, bu proje için ayrılmış, yerel geliştirme şemasında migration `0001`–`0006` sırasını ve SHA-256 checksum sözleşmesini doğrulama/uygulama.
- `core_seed.php` tekrar çalıştırıldığında yinelenen satır oluşturmama ve kullanıcı özelleştirmelerini koruma. Mevcut seed bunu sağlamıyorsa uygulamadan önce testle gösterip ayrı kod düzeltmesi olarak ele alma.
- Demo seed'i varsayılan olarak çalıştırmama.
- Uygulama bağlantısında root hesabı kullanmama; sırları yalnız yerel ve gitignore kapsamındaki yapılandırmada tutma. Ayrı, en az yetkili geliştirme hesabı tasarlama.
- Mevcut, adı çakışan veya içeriği bilinmeyen veritabanlarını değiştirmeme, silmeme, sıfırlamama ya da migration uygulamama.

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
9. Yerel DB testleri migration sırası/checksum ve core seed idempotency/özelleştirme korumasını doğrular; mevcut şema veya kullanıcı verisi silinmez.
10. Hiçbir sır komuta, loga, kaynak koda veya commit'e eklenmez; uygulama DB bağlantısı root kullanmaz.

## 5. Hata, kötüye kullanım ve gizlilik durumları

- İstemciden gelen gövde boyutu bellek tüketimini sınırlamak için yapılandırılmış bir üst sınırla denetlenir.
- Bozuk JSON, beklenmeyen içerik türü, bilinmeyen yol ve metot uyuşmazlığı belirgin, tutarlı HTTP hata yanıtı üretir.
- Genel hata sınırı dahili hata ayrıntılarını istemciye yansıtmaz; tam tanılama yalnızca güvenli sunucu loglama tasarımı onaylandıktan sonra eklenir.
- Health yanıtı dağıtım topolojisi veya bileşenlerin varlığı hakkında bilgi vermez.
- İlk HTTP diliminde kalıcı veri ve kişisel veri işleme yoktur. Yerel DB diliminde yalnız sentetik geliştirme seed'i kullanılır; gerçek kişisel/KVKK verisi kullanılmaz.
- Mevcut veritabanı adıyla çakışma veya bağlantının yerel hedef olduğunun kanıtlanamaması halinde işlem başlamadan durur.

## 6. Profil ve değişmez kısıtlar

- `shared-web`: PHP 8.5+, MySQL 8.4+ (veya hedef barındırıcının desteklediği MariaDB), semantik HTML, modern CSS ve native browser API'leri.
- Kaynak yerleşimi: `public/` web kökü; `private/` doğrudan web erişimi dışında.
- API sözleşmesi: `{ ok, data, meta, error }`; dış tüketiciye açık API yolu sürümlüdür.
- Harici runtime/framework bağımlılığı ve proje Node bağımlılığı eklenmez. Esbuild yalnızca kabul edilmiş build kurallarına göre proje dışı bağımsız binary olabilir.
- Uygulanmış migration'lar immutable kalır. Mevcut seed kaynakları ancak idempotency/özelleştirme koruması testiyle bir ihlal kanıtlanır ve düzeltme ayrı kapsamda onaylanırsa değiştirilebilir; gerçek veri üzerinde işlem yapılmaz.
- TR, EN, KU-KMR, KU-ZZA, KU-CKB ve LTR/RTL davranışları sonraki ilgili dilimlerde korunur.

## 7. Dilimleme ve teslim akışı

1. Ürün sahibi genel CMS hedefini, HTTP çekirdeği tasarımını ve yerel DB diliminin kapsam/sınırlarını onayladı.
2. HTTP dilimi bağımsız uygulanıp test edilir.
3. DB dilimi için Database Administrator incelemesi; bağlantı/secret yaklaşımı, migration güvenliği ve seed idempotency tasarımı alınır. DB adı ve yalnız yeni yerel şema hedefi ayrıca onaylanmadan veritabanına dokunulmaz.
4. Her dilim lint, PHPStan, hedefli test ve uygun kalite/güvenlik incelemesinden geçer.
5. Release kanıtı ve branch/commit kapsamı netleşince yalnız yerel commit oluşturulur. Push, deploy ve uzak migration bu şartname kapsamında yetkilendirilmemiştir.

## 8. Açık kararlar

- Yerel DB diliminin ayrıntılı bağlantı/migration tasarımı ve hedef adı henüz onaylanmamıştır.
- Yerel DB için kullanılacak tam şema adı ve yalnız yeni/boş şema şartı onaylanmalıdır.
- DB erişimi için root dışı yerel geliştirme hesabı ve sırların güvenli sağlanma yöntemi tasarlanmalıdır. Daha önce sohbette paylaşılan parola tekrar kullanılmamalı; gerekiyorsa yenilenmelidir.
- Git çalışma dalı ve mevcut bekleyen yerleşim değişikliklerinin commit kapsamı plan onayından önce netleştirilmelidir; mevcut çalışma ağacı `main` dalında değişiklikler içeriyor.
