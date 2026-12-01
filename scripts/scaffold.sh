#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

readonly SCRIPT_VERSION="2.1.0"
readonly DEFAULT_REPO_URL="https://github.com/mehmetekinci21/shared-web-template.git"

PROJECT_ROOT=""
DRY_RUN=0
FORCE=0
MINIMAL=0
SKIP_GIT=0
SKIP_PERMS=0
SKIP_AGENT_RULES=0
TARGET_PUBLIC_DIR="html_public"
REPO_URL="$DEFAULT_REPO_URL"
PROJECT_SLUG=""
CREATED_DIRS=0
CREATED_FILES=0
SKIPPED_FILES=0
UPDATED_FILES=0

log_info() { printf '[INFO] %s\n' "$*"; }
log_ok()   { printf '[ OK ] %s\n' "$*"; }
log_warn() { printf '[WARN] %s\n' "$*"; }
log_err()  { printf '[ERR ] %s\n' "$*" >&2; }

trap 'log_err "Satir ${LINENO} civarinda hata olustu (cikis kodu: $?)."; exit 1' ERR

usage() {
  cat <<'EOF'
Kullanim:
  ./scripts/scaffold.sh [secenekler]

Secenekler:
  --root <dizin>          Hedef proje kok dizini
  --slug <ad>             Proje slug adi
  --public-dir <ad>       Paylasimli sunucu web koku hedef adi (html_public | public_html)
  --repo-url <url>        Git uzak depo URL'si (varsayilan: https://github.com/mehmetekinci21/shared-web-template.git)
  --dry-run               Dosya yazmadan uygulanacak degisiklikleri gosterir
  --force                 Mevcut dosyalari yedekleyerek uzerine yazar
  --minimal               Yalnizca cekirdek dizin ve zorunlu temel dosyalari kurar
  --no-git                Git baslatma / remote kontrol adimini atlar
  --no-perms              chmod dizin/dosya izin ayarlarini atlar
  --no-agent-rules        AI ajan kural dosyalarini yazmaz
  -h, --help              Bu yardimi gosterir
EOF
}

parse_args() {
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --root)
        [[ $# -ge 2 ]] || { log_err "--root parametresi bir dizin bekler."; exit 2; }
        PROJECT_ROOT="$2"; shift 2 ;;
      --slug)
        [[ $# -ge 2 ]] || { log_err "--slug parametresi bir deger bekler."; exit 2; }
        PROJECT_SLUG="$2"; shift 2 ;;
      --public-dir)
        [[ $# -ge 2 ]] || { log_err "--public-dir parametresi bir deger bekler."; exit 2; }
        case "$2" in
          html_public|public_html) TARGET_PUBLIC_DIR="$2" ;;
          *) log_err "Gecersiz --public-dir: '$2' (html_public veya public_html kullanin)."; exit 2 ;;
        esac
        shift 2 ;;
      --repo-url)
        [[ $# -ge 2 ]] || { log_err "--repo-url parametresi bir URL bekler."; exit 2; }
        REPO_URL="$2"; shift 2 ;;
      --dry-run) DRY_RUN=1; shift ;;
      --force) FORCE=1; shift ;;
      --minimal) MINIMAL=1; shift ;;
      --no-git) SKIP_GIT=1; shift ;;
      --no-perms) SKIP_PERMS=1; shift ;;
      --no-agent-rules) SKIP_AGENT_RULES=1; shift ;;
      -h|--help) usage; exit 0 ;;
      *) log_err "Bilinmeyen secenek: '$1'"; exit 2 ;;
    esac
  done
}

resolve_root() {
  if [[ -z "$PROJECT_ROOT" ]]; then
    if command -v git >/dev/null 2>&1 && git rev-parse --show-toplevel >/dev/null 2>&1; then
      PROJECT_ROOT="$(git rev-parse --show-toplevel)"
    else
      PROJECT_ROOT="$(pwd -P)"
    fi
  else
    mkdir -p "$PROJECT_ROOT"
    PROJECT_ROOT="$(cd "$PROJECT_ROOT" && pwd -P)"
  fi

  if [[ -z "$PROJECT_SLUG" ]]; then
    PROJECT_SLUG="$(basename "$PROJECT_ROOT" | tr '[:upper:]' '[:lower:]' | sed -E 's/[^a-z0-9._-]+/-/g; s/^-+//; s/-+$//')"
    [[ -n "$PROJECT_SLUG" ]] || PROJECT_SLUG="shared-web-template"
  fi
}

ensure_dir() {
  local rel="$1"
  local full="${PROJECT_ROOT}/${rel}"
  if [[ -d "$full" ]]; then return 0; fi
  if [[ "$DRY_RUN" -eq 1 ]]; then
    printf '  [DRY-RUN DIR ] %s\n' "$rel"
  else
    mkdir -p "$full"
    CREATED_DIRS=$((CREATED_DIRS + 1))
  fi
}

write_file() {
  local rel="$1"
  local content="$2"
  local mode="${3:-0644}"
  local full="${PROJECT_ROOT}/${rel}"
  local parent
  parent="$(dirname "$rel")"
  [[ "$parent" != "." ]] && ensure_dir "$parent"

  if [[ -f "$full" ]]; then
    if [[ "$(cat "$full")" == "$content" ]]; then
      [[ "$DRY_RUN" -eq 1 ]] && printf '  [DRY-RUN SAME] %s\n' "$rel" || SKIPPED_FILES=$((SKIPPED_FILES + 1))
      return 0
    fi
    if [[ "$FORCE" -eq 0 ]]; then
      [[ "$DRY_RUN" -eq 1 ]] && printf '  [DRY-RUN SKIP] %s\n' "$rel" || { log_warn "Atlandi (--force gerekli): $rel"; SKIPPED_FILES=$((SKIPPED_FILES + 1)); }
      return 0
    fi
    if [[ "$DRY_RUN" -eq 1 ]]; then
      printf '  [DRY-RUN OVWR] %s\n' "$rel"
    else
      local bkp="${PROJECT_ROOT}/private/storage/backups/scaffold-$(date +%Y%m%d_%H%M%S)"
      mkdir -p "$bkp"
      cp -p "$full" "${bkp}/$(basename "$rel").bak"
      printf '%s\n' "$content" > "$full"
      chmod "$mode" "$full" 2>/dev/null || true
      UPDATED_FILES=$((UPDATED_FILES + 1))
    fi
    return 0
  fi

  if [[ "$DRY_RUN" -eq 1 ]]; then
    printf '  [DRY-RUN NEW ] %s\n' "$rel"
  else
    printf '%s\n' "$content" > "$full"
    chmod "$mode" "$full" 2>/dev/null || true
    CREATED_FILES=$((CREATED_FILES + 1))
  fi
}

setup_dirs() {
  local dirs=(
    "bin" "config" "scripts" "docs/architecture" "docs/agent-rules" "docs/decisions"
    "database/migrations" "database/seeds"
    "public" "public/assets/css" "public/assets/js" "public/uploads/public"
    "private" "private/src/Core" "private/src/Database" "private/src/Http"
    "private/src/I18n" "private/src/Rbac" "private/src/Security" "private/src/Content"
    "private/src/Ops" "private/src/Media" "private/src/Forms" "private/src/Search"
    "private/src/Contracts" "private/cron"
    "private/locales/tr" "private/locales/en" "private/locales/ku-kmr"
    "private/locales/ku-zza" "private/locales/ku-ckb"
    "private/storage/cache" "private/storage/logs" "private/storage/sessions"
    "private/storage/tmp" "private/storage/backups" "private/uploads/private"
    "release"
  )
  for d in "${dirs[@]}"; do ensure_dir "$d"; done

  if [[ "$MINIMAL" -eq 0 ]]; then
    local ext=(
      "public/assets/js/components" "public/assets/js/modules" "public/assets/css/components"
      "private/templates/layouts" "private/templates/partials" "private/templates/admin"
      "tests/Unit" "tests/Integration" "tests/Smoke"
    )
    for d in "${ext[@]}"; do ensure_dir "$d"; done
  fi
}

setup_configs_and_code() {
  write_file ".gitignore" $'.env\n.env.local\n*.key\n*.pem\n/release/*\n!/release/.gitkeep\n/public/assets/js/*.bundle.js\n/public/assets/js/*.bundle.js.map\n/public/assets/css/*.bundle.css\n/public/assets/css/*.bundle.css.map\n/private/storage/cache/*\n!/private/storage/cache/.gitkeep\n/private/storage/logs/*\n!/private/storage/logs/.gitkeep\n/private/storage/sessions/*\n!/private/storage/sessions/.gitkeep\n/private/storage/tmp/*\n!/private/storage/tmp/.gitkeep\n/private/storage/backups/*\n!/private/storage/backups/.gitkeep\n/private/uploads/private/*\n!/private/uploads/private/.gitkeep\n/public/uploads/public/*\n!/public/uploads/public/.gitkeep\n/.phpstan-cache/\n*.tmp\n.DS_Store\n'
  write_file "bin/.gitignore" $'esbuild\nesbuild.exe\n'

  write_file "phpstan.neon.dist" $'parameters:\n  level: 10\n  tmpDir: .phpstan-cache\n  paths:\n    - private/src\n    - private/cron\n    - private/templates\n    - database\n    - public\n  excludePaths:\n    - private/storage/*\n    - private/uploads/*\n    - release/*\n  checkExplicitMixed: true\n  reportUnmatchedIgnoredErrors: true\n'

  write_file "config/project.json" "{
  \"projectSlug\": \"${PROJECT_SLUG}\",
  \"repository\": {
    \"url\": \"${REPO_URL}\",
    \"defaultBranch\": \"main\"
  },
  \"runtime\": {
    \"phpMinVersion\": \"8.5\",
    \"mysqlMinVersion\": \"8.4\",
    \"jsStandard\": \"ES2026+\",
    \"domMode\": \"Light DOM Web Components\",
    \"externalRuntimeDependencies\": false
  },
  \"build\": {
    \"bundler\": \"esbuild-binary\",
    \"targetPublicDir\": \"${TARGET_PUBLIC_DIR}\",
    \"privateDirName\": \"private\",
    \"phpstanLevel\": 10
  }
}"

  write_file ".env.example" "APP_ENV=local
APP_DEBUG=true
APP_SLUG=${PROJECT_SLUG}
APP_URL=http://127.0.0.1:8080
APP_DEFAULT_LOCALE=tr
APP_SUPPORTED_LOCALES=tr,en,ku-kmr,ku-zza,ku-ckb
HOSTING_PUBLIC_DIR=${TARGET_PUBLIC_DIR}
HOSTING_PRIVATE_DIR=private
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=${PROJECT_SLUG//-/_}_db
DB_USER=app_user
DB_PASS=change_me_strong_password
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_0900_ai_ci
"

  write_file "private/src/Core/BootstrapContext.php" $'<?php\n\ndeclare(strict_types=1);\n\nnamespace SharedWebTemplate\\Core;\n\nuse RuntimeException;\n\nfinal readonly class BootstrapContext\n{\n    /**\n     * @param non-empty-string $projectRoot\n     * @param non-empty-string $appEnv\n     * @param non-empty-string $defaultLocale\n     * @param list<non-empty-string> $supportedLocales\n     */\n    public function __construct(\n        public string $projectRoot,\n        public string $appEnv,\n        public string $defaultLocale,\n        public array $supportedLocales,\n        public bool $debug,\n    ) {\n        if ($this->supportedLocales === []) {\n            throw new RuntimeException(\'En az bir desteklenen dil tanimlanmalidir.\');\n        }\n    }\n}\n'

  write_file "public/index.php" $'<?php\n\ndeclare(strict_types=1);\n\n$candidates = [\n    dirname(__DIR__) . \'/private\',\n    dirname(__DIR__, 2) . \'/private\',\n];\n\n$privateRoot = null;\nforeach ($candidates as $dir) {\n    if (is_dir($dir) && is_file($dir . \'/src/Core/BootstrapContext.php\')) {\n        $privateRoot = $dir;\n        break;\n    }\n}\n\nif ($privateRoot === null) {\n    http_response_code(500);\n    header(\'Content-Type: text/plain; charset=utf-8\');\n    echo "Private uygulama cekirdegi bulunamadi.\\n";\n    exit(1);\n}\n\nrequire_once $privateRoot . \'/src/Core/BootstrapContext.php\';\n\nheader(\'Content-Type: application/json; charset=utf-8\');\necho json_encode([\n    \'ok\' => true,\n    \'service\' => \'shared-web-template\',\n    \'phpVersion\' => PHP_VERSION,\n    \'locales\' => [\'tr\', \'en\', \'ku-kmr\', \'ku-zza\', \'ku-ckb\'],\n], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\\n";\n'

  write_file "public/assets/js/app.js" $'/**\n * Vanilla JS ES2026+ giris noktasi (esbuild binary ile derlenir).\n */\n\n/** @type {readonly {code: string, dir: \'ltr\'|\'rtl\'}[]} */\nexport const LOCALES = Object.freeze([\n  Object.freeze({ code: \'tr\', dir: \'ltr\' }),\n  Object.freeze({ code: \'en\', dir: \'ltr\' }),\n  Object.freeze({ code: \'ku-kmr\', dir: \'ltr\' }),\n  Object.freeze({ code: \'ku-zza\', dir: \'ltr\' }),\n  Object.freeze({ code: \'ku-ckb\', dir: \'rtl\' }),\n]);\n\n/**\n * @param {string} locale\n * @returns {\'ltr\'|\'rtl\'}\n */\nexport function getDirection(locale) {\n  const hit = LOCALES.find((item) => item.code === locale);\n  return hit?.dir === \'rtl\' ? \'rtl\' : \'ltr\';\n}\n'

  write_file "public/assets/css/app.css" $':root {\n  --bg: #ffffff;\n  --fg: #111827;\n  --accent: #0f766e;\n}\n\n*, *::before, *::after {\n  box-sizing: border-box;\n}\n\nbody {\n  margin: 0;\n  background: var(--bg);\n  color: var(--fg);\n  font-family: system-ui, -apple-system, sans-serif;\n}\n\n[dir="rtl"] { direction: rtl; }\n[dir="ltr"] { direction: ltr; }\n'

  write_file "private/locales/tr/common.json" '{"app.name":"Paylasimli Web Sablonu"}'
  write_file "private/locales/en/common.json" '{"app.name":"Shared Web Template"}'
  write_file "private/locales/ku-kmr/common.json" '{"app.name":"Sarimana Webe ya Hevpar"}'
  write_file "private/locales/ku-zza/common.json" '{"app.name":"Sablonê Webî yo Pêşî"}'
  write_file "private/locales/ku-ckb/common.json" '{"app.name":"قاڵبی هاوبەشی وێب"}'

  for kd in "release" "private/storage/cache" "private/storage/logs" "private/storage/sessions" "private/storage/tmp" "private/storage/backups" "private/uploads/private" "public/uploads/public"; do
    write_file "${kd}/.gitkeep" ""
  done
}

setup_agent_rules() {
  [[ "$SKIP_AGENT_RULES" -eq 1 ]] && return 0

  local rule_text
    rule_text="# AI Ajan Depo Baglantisi ve Calisma Kurali
- Kanoni depo: ${REPO_URL}
  - Browser kaynaklari public/, PHP kaynaklari private/src/, cron private/cron/, migration ve seed kaynaklari database/ altindadir.
  - database/ ve gizli olmayan config/ release/private/ altina paketlenir; backend/ ve frontend/ paralel kaynak kokleri kullanilmaz.
  - Dosya duzenleme yetkisi proje kurallariyla sinirlidir; commit, push, deploy ve yikici islemler icin kullanici onayi gerekir.
- Harici runtime paket/framework kullanilmaz; derleme esbuild binary ile yapilir.
- PHP 8.5 (declare(strict_types=1);) ve PHPStan level 10 zorunludur.
- Paylasimli sunucu ciktisi: public/ -> ${TARGET_PUBLIC_DIR} (veya public_html), private/ -> ust dizin.
  - Kimlik bilgilerini isteme, terminale yazdirma veya kaynak koda ekleme; Git credential helper ya da SSH agent kullan.
- Coklu dil destegi: TR, EN, KU lehceleri (Kurmanci, Zazaki, Sorani) ve dinamik diller."

  write_file "AGENTS.md" "$rule_text"
  write_file "CLAUDE.md" "$rule_text"
  write_file ".antigravity/rules.md" "$rule_text"
  write_file ".codex/instructions.md" "$rule_text"
  write_file "docs/agent-rules/AGENT_REPO_ACCESS.md" "$rule_text"
}

setup_git() {
  [[ "$SKIP_GIT" -eq 1 ]] && return 0
  command -v git >/dev/null 2>&1 || { log_warn "git bulunamadi."; return 0; }
  [[ "$DRY_RUN" -eq 1 ]] && { log_info "[DRY-RUN] git remote origin -> ${REPO_URL}"; return 0; }

  if [[ ! -d "${PROJECT_ROOT}/.git" ]]; then
    git -C "$PROJECT_ROOT" init -b main >/dev/null 2>&1 || git -C "$PROJECT_ROOT" init >/dev/null 2>&1
  fi
  if git -C "$PROJECT_ROOT" remote get-url origin >/dev/null 2>&1; then
    git -C "$PROJECT_ROOT" remote set-url origin "$REPO_URL"
  else
    git -C "$PROJECT_ROOT" remote add origin "$REPO_URL"
  fi
  log_ok "Git origin ayarlandi: ${REPO_URL}"
}

apply_perms() {
  [[ "$SKIP_PERMS" -eq 1 || "$DRY_RUN" -eq 1 ]] && return 0
  chmod 0755 "$PROJECT_ROOT"
  [[ -d "${PROJECT_ROOT}/public" ]] && chmod -R u+rwX,go+rX "${PROJECT_ROOT}/public"
  [[ -d "${PROJECT_ROOT}/private" ]] && chmod -R u+rwX,go-rwx "${PROJECT_ROOT}/private"
  [[ -d "${PROJECT_ROOT}/private/storage" ]] && chmod -R 0770 "${PROJECT_ROOT}/private/storage"
  [[ -d "${PROJECT_ROOT}/scripts" ]] && find "${PROJECT_ROOT}/scripts" -type f -name "*.sh" -exec chmod 0755 {} +
}

main() {
  parse_args "$@"
  resolve_root
  setup_dirs
  setup_configs_and_code
  setup_agent_rules
  setup_git
  apply_perms
  log_ok "Scaffold tamamlandi (v${SCRIPT_VERSION}) | Dizin: ${CREATED_DIRS}, Yeni: ${CREATED_FILES}, Guncellenen: ${UPDATED_FILES}, Atlanan: ${SKIPPED_FILES}"
}

main "$@"
