#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
FAILURES=0

log_ok()  { printf '[ OK ] %s\n' "$*"; }
log_warn(){ printf '[WARN] %s\n' "$*"; }
log_err() { printf '[ERR ] %s\n' "$*" >&2; FAILURES=$((FAILURES + 1)); }

required_paths=(
  "AGENTS.md"
  "AGENT_PLAYBOOK.md"
  "README.md"
  ".env.example"
  ".gitignore"
  "phpstan.neon.dist"
  "bin/.gitkeep"
  "config"
  "config/project.json"
  "database/migrations"
  "database/seeds"
  "docs/agent-rules"
  "docs/architecture"
  "docs/decisions"
  "public/.htaccess"
  "private/.htaccess"
  "docs/agent-rules/AGENT_REPO_ACCESS.md"
  "docs/decisions/0001-canonical-source-layout.md"
  "docs/architecture/07-build-public-private-phpstan10-agents-and-sh.md"
  "skills/core-pwa-webview/SKILL.md"
  "skills/db-migration-i18n-rbac/SKILL.md"
  "skills/cms-grid-search-media/SKILL.md"
  "skills/media-tts-map-forms/SKILL.md"
  "skills/ui-components-catalog/SKILL.md"
  "skills/hosting-cron-risky-ops/SKILL.md"
  "skills/php85-backend-foundation/SKILL.md"
  "skills/repo-assembly-and-delivery/SKILL.md"
  "database/migrations/0001_create_schema_migrations_and_languages.sql"
  "database/migrations/0002_create_rbac_users_and_sessions.sql"
  "database/migrations/0003_create_settings_menus_and_legal.sql"
  "database/migrations/0004_create_media_locations_pages_and_blocks.sql"
  "database/migrations/0005_create_posts_events_cards_and_forms.sql"
  "database/migrations/0006_create_revisions_audit_logs_and_redirects.sql"
  "database/migrations/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql"
  "database/migrations/0008_create_core_seed_ledger.sql"
  "docs/decisions/0004-mysql84-utf8mb4-collation.md"
  "docs/decisions/0005-core-seed-safety-and-disposable-test-fixture.md"
  "database/seeds/0001_seed_languages_and_rbac.php"
  "database/seeds/0002_seed_settings_menus_and_translations.php"
  "database/seeds/0001_seed_version.php"
  "database/seeds/core_seed.php"
  "database/seeds/demo_seed.php"
  "scripts/scaffold.sh"
  "scripts/services.sh"
  "scripts/build.sh"
  "scripts/audit.sh"
  "scripts/prepare-core-seed-test.php"
  "tests/Unit"
  "tests/Integration"
  "tests/Integration/CoreSeedTestSchema.php"
  "tests/Integration/core-seed.php"
  "tests/Smoke"
  "release/.gitkeep"
  "public"
  "private/src"
  "private/src/Core"
  "private/src/Database"
  "private/src/Http"
  "private/src/I18n"
  "private/src/Rbac"
  "private/src/Security"
  "private/src/Content"
  "private/src/Ops"
  "private/src/Media"
  "private/src/Forms"
  "private/src/Search"
  "private/src/Contracts"
  "private/cron"
  "private/locales/tr"
  "private/locales/en"
  "private/locales/ku-kmr"
  "private/locales/ku-zza"
  "private/locales/ku-ckb"
  "private/storage"
  "private/storage/backups"
  "private/storage/cache"
  "private/storage/logs"
  "private/storage/sessions"
  "private/storage/tmp"
  "private/templates"
  "private/templates/admin"
  "private/templates/layouts"
  "private/templates/partials"
  "private/uploads/private"
  "public/assets/css/components"
  "public/assets/js/components"
  "public/assets/js/modules"
  "public/uploads/public"
  "tests"
)

for required_path in "${required_paths[@]}"; do
  if [[ ! -e "${PROJECT_ROOT}/${required_path}" ]]; then
    log_err "Gerekli dosya/dizin eksik: ${required_path}"
  fi
done

for obsolete_path in "backend" "frontend" "private/migrations" "private/seeds"; do
  if [[ -e "${PROJECT_ROOT}/${obsolete_path}" ]]; then
    log_err "Kanonik olmayan eski yol mevcut: ${obsolete_path}"
  fi
done

for sh_file in "${PROJECT_ROOT}/scripts/"*.sh; do
  [[ -f "$sh_file" ]] || continue
  if bash -n "$sh_file"; then
    log_ok "Shell syntax gecerli: $(basename "$sh_file")"
  else
    log_err "Shell syntax hatasi: $(basename "$sh_file")"
  fi
done

if command -v php >/dev/null 2>&1; then
  while IFS= read -r -d '' php_file; do
    php -l "$php_file" >/dev/null || log_err "PHP lint hatasi: $php_file"
    if ! grep -q "declare(strict_types=1);" "$php_file"; then
      log_err "strict_types=1 eksik: $php_file"
    fi
  done < <(find "${PROJECT_ROOT}/public" "${PROJECT_ROOT}/private/src" "${PROJECT_ROOT}/private/cron" "${PROJECT_ROOT}/private/templates" "${PROJECT_ROOT}/database" "${PROJECT_ROOT}/scripts" "${PROJECT_ROOT}/tests" -type f -name "*.php" -print0 2>/dev/null)
  log_ok "PHP lint ve strict_types kontrolu tamamlandi."
else
  log_err "PHP komutu bulunamadi; zorunlu PHP denetimleri calistirilamadi."
fi

if command -v phpstan >/dev/null 2>&1; then
  if (cd "$PROJECT_ROOT" && phpstan analyse --configuration="${PROJECT_ROOT}/phpstan.neon.dist" --level=10 --no-progress); then
    log_ok "PHPStan Level 10 analizi basarili."
  else
    log_err "PHPStan Level 10 hatasi tespit edildi."
  fi
else
  log_err "phpstan komutu bulunamadi; zorunlu Level 10 analizi calistirilamadi."
fi

if find "${PROJECT_ROOT}/public" -type f \( -name ".env" -o -name ".env.local" -o -name "*.key" -o -name "*.pem" -o -name "*.sql" \) -print -quit | grep -q .; then
  log_err "public/ dizini icinde gizli dosya veya veritabani kaynagi bulundu."
else
  log_ok "public/ ve private/ sinir kontrolu gecerli."
fi

if command -v git >/dev/null 2>&1 && git -C "$PROJECT_ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  origin_url="$(git -C "$PROJECT_ROOT" remote get-url origin 2>/dev/null || true)"
  if [[ "$origin_url" == "https://github.com/mehmetekinci21/shared-web-template.git" ]]; then
    log_ok "Git origin hedef repoya dogru bagli: $origin_url"
  else
    log_warn "Git origin farkli veya tanimsiz: '${origin_url}'"
  fi
fi

if [[ "$FAILURES" -gt 0 ]]; then
  log_err "Denetim ${FAILURES} hata ile tamamlandi."
  exit 1
fi

log_ok "Tum denetim adimlari basariyla tamamlandi."
