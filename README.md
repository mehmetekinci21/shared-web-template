# Scaffold Otomasyon Paketi (`scripts/scaffold.sh`)

Bu paket, `shared-web-template` mimarisine uygun proje iskeletini (`scaffold`) **sıfır dış paket/framework bağımlılığı** ile oluşturan kapsamlı ve tekrarlanabilir (`idempotent`) `scaffold.sh` betiğini ve yardımcı kurulum dosyalarını içerir.

## Öne Çıkan Özellikler

1. **`public/` ve `private/` İzolasyonu + Paylaşımlı Sunucu Çıktı Hedefi**
   - Web erişimine açık `public/` dizini ile üst dizine taşınacak `private/` (`src/`, `migrations/`, `seeds/`, `locales/`, `storage/`, `uploads/private/`) yapısını net biçimde ayırır.
   - `--public-dir html_public` veya `--public-dir public_html` seçenekleriyle paylaşımlı sunucu hedefini yapılandırır.

2. **Sıfır Bağımlılık & `esbuild` Binary + PHPStan Level 10 Hazırlığı**
   - Runtime/derleme aşamasında harici JS/CSS framework veya Node.js paket bağımlılığı olmadan `esbuild` binary ile derlenecek Vanilla JS ES2026+ ve CSS başlangıç katmanını oluşturur.
   - `phpstan.neon.dist` (`level: 10`, `strictBooleans: true`, `checkExplicitMixed: true`) ve PHP 8.5 `declare(strict_types=1);` başlangıç dosyalarını üretir.

3. **Çok Dilli Mimari (`TR`, `EN`, `KU` Lehçeleri + Dinamik Diller)**
   - `tr`, `en`, `ku-kmr` (Kurmanci), `ku-zza` (Zazaki) ve `ku-ckb` (Sorani / RTL) için temel dizin ve sözlük yapılarını kurar.

4. **AI Ajanlar (Antigravity, Codex, Claude) İçin Doğrudan Repo Bağlantısı ve Tam Yetki Kuralları**
   - Tüm geliştirme ve düzenlemelerin doğrudan `https://github.com/mehmetekinci21/shared-web-template.git` deposuna bağlı çalışma alanında yapılmasını ve **Antigravity**, **Codex**, **Claude** ajanlarına tam erişim yetkisi verilmesini `AGENTS.md`, `CLAUDE.md`, `.antigravity/rules.md`, `.codex/instructions.md` ve `docs/agent-rules/AGENT_REPO_ACCESS.md` dosyalarıyla standartlaştırır.
   - Git `origin` adresini otomatik kontrol eder ve gerekirse `https://github.com/mehmetekinci21/shared-web-template.git` ile eşitler.

5. **Güvenli Çalıştırma, `--dry-run`, `--force` ve Yedekleme**
   - `--dry-run` ile hiçbir dosya yazmadan yapılacak işlemleri gösterir.
   - `--force` ile mevcut dosyaları üzerine yazarken `private/storage/backups/scaffold-...` altına otomatik `.bak` yedeği alır.

## Kullanım Örnekleri

```bash
chmod +x scripts/scaffold.sh

# Değişiklikleri önizle
./scripts/scaffold.sh --dry-run

# html_public hedefiyle kurulum yap
./scripts/scaffold.sh --public-dir html_public

# public_html hedefiyle mevcut dosyaları yedekleyerek güncelle
./scripts/scaffold.sh --public-dir public_html --force
```
