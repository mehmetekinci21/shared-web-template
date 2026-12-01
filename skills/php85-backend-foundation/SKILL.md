# SKILL: PHP 8.5 Backend Foundation & Service Contracts

## 1. Purpose and Architectural Scope

This skill defines the backend application architecture, service contracts, request/response handling, authentication/RBAC enforcement, input/output security, media upload/serving, revision/audit logging, and shared-hosting execution patterns for **PHP 8.5 + MySQL 8.4** applications powering dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** frontends and PWAs.

### Non-Negotiable Constraints

* **PHP 8.5 & MySQL 8.4 Native Discipline:** Use strict typing (`declare(strict_types=1);`), PDO prepared statements with `utf8mb4`, explicit error handling, and clean separation between routing/controllers, domain services, and SQL/storage adapters without heavy third-party frameworks or external runtime packages.

* **Shared Hosting Compatibility:** All services, migration runners, seeders, cron scripts, and upload handlers must run reliably in standard PHP-FPM / CGI / shared hosting environments without root access, background daemons, or unguarded long-running loops.

* **Server-Authoritative Security & Soft-Delete:** Never trust client-side validation, hidden UI controls, or unverified file types/URLs. Enforce RBAC hierarchy, CSRF tokens, rate limiting, HTML allowlist sanitization, soft-delete defaults, and `audit_logs` on the server.

## 2. Backend Directory & Layer Structure

Organize the PHP 8.5 backend into clear, predictable layers so every project starts from the same foundation:

```text
public/
├── index.php
├── api.php
└── manifest.php
private/
├── cron/
│   └── run.php
└── src/
    ├── Core/
    │   ├── Database.php
    │   ├── Response.php
    │   ├── Request.php
    │   └── Router.php
    ├── Database/
    │   ├── MigrationRunner.php
    │   ├── CoreSeeder.php
    │   └── DemoSeeder.php
    ├── Security/
    │   ├── AuthService.php
    │   ├── RbacGuard.php
    │   ├── CsrfGuard.php
    │   ├── RateLimiter.php
    │   ├── HtmlSanitizer.php
    │   └── InputSecurityGuard.php
    ├── Content/
    │   ├── I18nResolver.php
    │   ├── PageBlockService.php
    │   ├── SearchService.php
    │   ├── RevisionService.php
    │   ├── MediaUploadService.php
    │   ├── DynamicFormService.php
    │   └── RiskyDataGuard.php
    └── Ops/
        ├── AuditLogService.php
        ├── CronRunner.php
        └── CacheVersionService.php
database/
├── migrations/
└── seeds/
config/
└── project.json
```

`public/` is the only web document-root source. PHP services, cron jobs, locales, templates, and private uploads belong outside direct web access under `private/`. `database/` is versioned source and is packaged under `release/private/database/`; `config/project.json` contains non-secret project metadata only. Do not introduce parallel `backend/` or `frontend/` roots.

## 3. Uniform API Envelope, Request Lifecycle & Error Handling (`Response`, `Request`, `Router`)

### Standard JSON Envelope

Every JSON endpoint must return a single uniform structure:

```json
{
  "ok": true,
  "data": {},
  "meta": {
    "page": 1,
    "per_page": 20,
    "total": 0,
    "total_pages": 0,
    "lang": "tr",
    "dir": "ltr"
  },
  "error": null
}
```

When a validation, authorization, conflict, rate-limit, or server error occurs:

```json
{
  "ok": false,
  "data": null,
  "meta": {
    "lang": "tr",
    "dir": "ltr"
  },
  "error": {
    "code": "FORBIDDEN",
    "message": "Bu işlem için yetkiniz bulunmuyor.",
    "fields": {}
  }
}
```

### Request & Error Rules

* **Input Parsing:** Read JSON bodies safely (checking decode errors and payload size limits) alongside query/form parameters, normalizing strings cleanly without mutating raw binary upload streams.

* **Exception & Error Boundary:** Catch unhandled exceptions and errors at the top boundary; log full diagnostic context (message, file, line, trace, request ID) to secure server logs while returning a sanitized error response without SQL queries, credentials, file paths, or secrets.

* **Content Security & Headers:** Set appropriate security and cache headers on responses (`X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Content-Security-Policy` aligned with Light DOM components, allowed YouTube/map embeds, and TTS/media sources).

## 4. Database, Migration & Seed Contracts (`Database`, `MigrationRunner`, `CoreSeeder`, `DemoSeeder`)

### `Database` Connection Contract

* Establish PDO connections to MySQL 8.4 using `charset=utf8mb4`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`, and `PDO::ATTR_EMULATE_PREPARES => false`.

* Set session SQL mode/time zone consistently (`SET NAMES utf8mb4`, `SET time_zone = '+00:00'`).

### `MigrationRunner` Contract

* Acquire MySQL lock (`GET_LOCK('app_migration_lock', 15)`) before executing migrations and release it (`RELEASE_LOCK`) in `finally`.

* Ensure `schema_migrations` exists with `migration_key`, `batch_no`, `checksum_sha256`, `execution_ms`, `status`, `error_message`, `applied_by`, and `applied_at`.

* Read `0001_*.sql`..`000N_*.sql` in numeric order:

  * Verify `checksum_sha256` for any migration already recorded as `applied`; fail loudly with `CHECKSUM_MISMATCH` if modified.

  * Execute pending migrations, record execution time and status, and stop cleanly on error without marking failed steps as `applied`.

### `CoreSeeder` & `DemoSeeder` Contract

* The current bounded `CoreSeeder` implementation runs per-version source-checksummed steps under a dedicated MySQL advisory lock and a transaction. Checksums cover the version ID/class, ordered source-file names and raw bytes; applied registry entries/files and dispatcher behavior are immutable, and new versions are append-only and never replay old steps. A future runner-protocol change needs a separate versioned implementation included in the new version's checksum while preserving earlier dispatch behavior. It inserts only absent natural keys; it never replaces the root `/` menu candidate, and fails explicitly if multiple candidates exist. Migration `0008` creates the `core_seed_ledger`; migrations `0001`–`0007` and the fixed-target guard on `0007` remain unchanged. Current status: `0001`–`0008` and core seed version `0001` are applied to `shared_web_template_dev`; demo seed remains unrun.

* The broader seed catalog remains a target contract: seed `TR`, `EN`, and `KU` dialects (`ku-kmr`, `ku-zza`, `ku-ckb`) plus manageable languages (`de`, `fr`, `ru`, `es`, `ar`), roles (`viewer`, `author`, `editor`, `moderator`, `admin`, `super_admin`, `system_admin`) and permissions, default `site_settings`, `cms_sidecar`/`navbar`/`footer`/`contact_bar` menu skeletons, placeholder legal/KVKK templates (`is_placeholder = 1`), and initial admin account (`must_change_password = 1` when newly created). The current implementation does not claim that broader catalog is complete.

* Do not execute `core_seed.php` until focused unit and disposable MySQL integration tests prove idempotency and customization preservation and execution is separately approved. `scripts/prepare-core-seed-test.php` reads only verified table structure from the empty main schema, copies ledger rows `0001`–`0006`, and applies `0008` only to a pre-created empty `shared_web_template_seed_test`; it never applies `0007` there. The integration history must contain exactly `0001`–`0006` plus `0008`. `tests/Integration/core-seed.php` is restricted to loopback and the exact test schema; it must never be run against `shared_web_template_dev`.

* `DemoSeeder` must tag sample records (`is_demo = 1`) and allow clean removal prior to production go-live.

## 5. Authentication, RBAC, Password Security & Input Guards (`AuthService`, `RbacGuard`, `CsrfGuard`, `RateLimiter`, `HtmlSanitizer`, `InputSecurityGuard`)

### `AuthService` & Password Policy

* Hash passwords with `password_hash($password, PASSWORD_DEFAULT)` (Argon2id/bcrypt as configured on PHP 8.5) and verify with `password_verify()`.

* Enforce login attempt tracking (`failed_login_count`, `locked_until`) to mitigate brute-force attacks.

* On password change, require current password verification, enforce minimum complexity/length rules, update `password_changed_at`, clear `must_change_password`, optionally revoke other active sessions, and log `password_change` to `audit_logs`.

### `RbacGuard` & Role Hierarchy

* Enforce hierarchy levels (`system_admin` 100 > `super_admin` 80 > `admin` 60 > `moderator` 40 > `editor` 30 > `author` 20 > `viewer` 10) and granular `permission_key` checks on every protected route and service method.

* Block privilege escalation: a user cannot assign a role or modify/deactivate/delete an account whose `hierarchy_level` is equal to or higher than their own (except explicit `system_admin` rules where defined).

### `CsrfGuard`, `RateLimiter`, `HtmlSanitizer` & `InputSecurityGuard`

* `CsrfGuard`: Issue per-session/token CSRF values and validate on all state-changing requests (`POST`, `PUT`, `PATCH`, `DELETE`).

* `RateLimiter`: Throttle repeated auth failures, search bursts, uploads, and public form submissions using hashed client/IP identifiers and time windows.

* `HtmlSanitizer`: Sanitize rich-text HTML (`body_html`) using an explicit allowlist of tags, attributes, and safe URL schemes (`https:`, `http:`, `mailto:`, `tel:`, relative paths), stripping `<script>`, `<iframe>` (unless explicitly validated in dedicated map/media handlers), inline event handlers (`on*`), and `javascript:`/`data:` URIs.

* `InputSecurityGuard`: Validate field types, required flags, lengths, formats, KVKK consent, honeypot/timing signals, and active/placement status (`is_active`, `show_in_menu`, `show_in_contact`) for dynamic forms and end-user submissions.

## 6. Localization, Page Blocks, Search, Media, Revisions, Forms & Risky Operations

### `I18nResolver` & `PageBlockService`

* Resolve active locale (`tr`, `en`, `ku-kmr`, `ku-zza`, `ku-ckb`, or active CMS-managed languages like `de`, `fr`, `ru`, `es`, `ar`), set `dir` (`ltr` or `rtl`), and walk `fallback_code` chains using a `visited` set so cyclic configurations cannot loop infinitely.

* Assemble page data from `pages`, `page_translations`, `page_blocks`, and `page_block_translations`, filtering by active status, publication dates (`published_at`, `expires_at`), device visibility (`all`, `mobile`, `desktop`), and language rules, and checking `url_redirects` for moved slugs.

### `SearchService`

* Normalize search terms and indexed text across Turkish (`İ/I/i/ı` and diacritics), Kurdish dialects (`kmr`, `zza`, `ckb`), Arabic, and other languages.

* Enforce public vs. CMS visibility rules: public search returns only active, published, non-deleted items (`is_active = 1`, `status = 'published'`, `deleted_at IS NULL`); CMS search scopes results to authenticated RBAC permissions.

### `MediaUploadService`

* Handle single and multi-file uploads safely: inspect real MIME/magic bytes (`finfo`), validate allowed extensions and max file sizes, generate safe storage paths and thumbnails/derivatives where applicable, record metadata & SHA-256 checksum in `media_assets`, and serve `is_private = 1` files only after RBAC authorization checks.

### `RevisionService`, `DynamicFormService`, `RiskyDataGuard` & `AuditLogService`

* `RevisionService`: Store `record_revisions` snapshots before updates, support revision restore, and detect concurrent edit conflicts (`updated_at` / edit version mismatch).

* `DynamicFormService`: Manage form definitions, `is_active`, `show_in_menu`, `show_in_contact`, `require_kvkk_consent`, and submission status workflows (`new`, `reviewing`, `approved`, `rejected`, `archived`), rejecting submissions to inactive or removed forms.

* `RiskyDataGuard` & `AuditLogService`: Gate hard deletes, soft-delete restores, bulk mutations, role/permission/security/KVKK changes, and high-risk overrides behind RBAC/hierarchy verification, confirmation, reason capture, snapshot/backup readiness, and `audit_logs` recording with sensitive field redaction.

## 7. Backend Service Inventory (Parça 7)

| Service / Class | Layer | Responsibilities |
| :--- | :--- | :--- |
| `Database` / `Router` / `Request` / `Response` | Core | PDO MySQL 8.4 connection, routing, request parsing, uniform `{ ok, data, meta, error }` JSON envelope, safe error boundary |
| `MigrationRunner` / `CoreSeeder` / `DemoSeeder` | Database | `GET_LOCK`-locked migrations, per-version SHA-256 core seed ledger and atomic inserts; integration remains gated; demo seed is opt-in for an approved QA target |
| `AuthService` / `RbacGuard` | Auth & RBAC | Password hashing, login lockout, password change, role hierarchy & permission checks, privilege escalation guard |
| `CsrfGuard` / `RateLimiter` / `HtmlSanitizer` / `InputSecurityGuard` | Security | CSRF token verification, rate limiting, allowlist HTML sanitization, form/input validation & active/placement checks |
| `I18nResolver` / `PageBlockService` / `SearchService` | Content & Search | Locale/dialect & `ltr`/`rtl` resolution, cycle-safe fallback, ordered/scheduled/device-filtered blocks, redirects, multilingual search |
| `MediaUploadService` / `RevisionService` / `DynamicFormService` | Media & Forms | Multi-file upload, MIME/magic-byte check, thumbnail/metadata, private file streaming, revisions, conflict check, dynamic forms |
| `RiskyDataGuard` / `AuditLogService` / `CronRunner` / `CacheVersionService` | Governance & Ops | Risky action checks/confirmations/reasons/snapshots, audit logging with redaction, `flock` batched cron jobs, asset/SW/CMS cache versions |

## 8. Edge Cases & Verification Checklist

* **Malformed JSON or Oversized Request:** Send invalid JSON or oversized input to an API endpoint and verify a clean `{ ok: false, error: { code, message } }` response without stack traces or internal paths.

* **Privilege Escalation Attempt:** Call a user/role/setting/hard-delete endpoint with insufficient role or equal/lower hierarchy level and verify `403` rejection plus `audit_logs` recording.

* **Private File Direct Access:** Attempt to access a private media record (`is_private = 1`) without authorization and verify access is denied rather than exposing raw file paths.

* **Inactive or Removed Form Submission:** Submit payload to a form with `is_active = 0` or removed from placement/access and verify server-side rejection before any database insert.