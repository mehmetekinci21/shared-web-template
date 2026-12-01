# SKILL: Shared Hosting Deployment, Cron, Caching, Risky Data Operations & Repository Safety

## 1. Purpose and Architectural Scope

This skill defines the operational, deployment, scheduled-job, caching/versioning, risky data modification, log/error hygiene, and public GitHub repository safety rules for dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** web applications, CMS panels, and mobile-first PWAs built on **PHP 8.5 + MySQL 8.4+** and deployed to **shared hosting** environments.

### Non-Negotiable Constraints

* **Shared Hosting Reality:** Design for standard shared hosting without assuming root privileges, persistent background daemons, custom system services, Node.js build daemons on the server, or unbounded execution times.

* **Soft-Delete Default & Risky Action Gatekeeping:** Standard record removal is soft-delete (`is_active = 0` / `deleted_at`). High-risk operations—such as permanent deletion (`hard delete`), restoring soft-deleted or archived records, bulk updates/deletes, role/permission changes, security/KVKK changes, or modifying sensitive/risky user or system data—must pass strict RBAC checks, explicit confirmation, reason tracking, snapshot/backup protection, and `audit_logs` recording.

* **Public Repository Hygiene:** Because templates and skills are maintained in a public GitHub repository, never store secrets, credentials, API keys, `.env` values, tokens, or real personal/KVKK data in committed files.

## 2. Shared Hosting Deployment & Environment Checklist (`shared-deploy-checklist`)

### Environment & Directory Layout

* **PHP 8.5 & MySQL 8.4+ Verification:** Confirm PHP 8.5 runtime availability, required PDO/MySQL/mbstring/intl/fileinfo extensions, and MySQL 8.4+ (`utf8mb4` / `utf8mb4_0900_ai_ci`) compatibility prior to rollout. MariaDB compatibility for this selected collation is not approved without a separate decision.

* **Document Root Isolation:** Expose only public entry points and public static assets (`index.php`, public `assets/`, `manifest.webmanifest`, `sw.js`, public media) under the web root (`public_html` or `public`). Keep configuration, migration SQL files, seed scripts, private uploads, and logs outside or explicitly blocked from direct HTTP access.

* **Environment Configuration (`local` / `staging` / `production`):** Separate environment settings cleanly; enforce `display_errors = Off` and `log_errors = On` in production so raw SQL statements, stack traces, or internal paths are never exposed to clients.

### Deployment & Rollback Procedure

1. **Pre-Deploy Backup:** Take a database backup and snapshot critical configuration/media metadata before applying schema or data updates on an active environment.

2. **Code & Asset Rollout:** Upload application files and versioned frontend assets cleanly without leaving temporary archive/backup zips inside public web directories.

3. **Migrations & Seed Gate:** Execute only target-approved ordered SQL migrations under the migration lock with checksum verification. Do not run `core_seed.php` until focused tests prove idempotency and administrator customization preservation and execution is separately approved; do not run `demo_seed.php` by default.

4. **Cache & Version Bump:** Advance asset/manifest/cache version keys so browsers and Service Workers fetch updated scripts, styles, and PWA metadata.

5. **Post-Deploy Health Check:** Verify database connectivity, schema readiness, login/RBAC gate, public/CMS rendering, and cron/log health; keep a clear rollback path (restoring prior code/release and database backup if a critical deployment failure occurs).

## 3. Scheduled Tasks on Shared Hosting (`cron-job-runner`)

Shared hosting relies on scheduled Cron jobs invoking a controlled PHP entry script rather than long-running background workers.

### Execution & Concurrency Rules

* **Single Entry Point & Locking:** Run scheduled tasks through a single entry point (e.g., `cron/run.php`) protected by CLI/token/local execution rules and a lock file (`flock`) or advisory lock so overlapping cron runs never collide.

* **Batching & Execution Time Budgets:** Process queued/cleanup work in bounded batches (`LIMIT` chunks) and respect shared-hosting execution time limits so a large backlog does not time out or exhaust memory/CPU quotas.

* **Idempotency & Logging:** Every scheduled task must be safe to re-run, record start/end/status/metrics, and surface failures in logs/admin monitoring.

### Standard Scheduled Jobs

* **Scheduled Content & Block Publishing:** Transition `status = 'scheduled'` pages/blocks/items whose `published_at <= NOW()` into active published visibility, and handle `expires_at` expiration rules cleanly.

* **Session, Token & Temporary File Cleanup:** Prune expired/revoked sessions, expired verification/reset tokens, and orphaned temporary upload files older than the configured retention window.

* **Log Rotation & Retention:** Rotate/archive or prune old logs and stale transient records according to configured retention and KVKK/operational policies.

## 4. Caching & Version Management (`version-cache-manager`)

Stale caches are a leading cause of broken UI updates, outdated manifests, or mismatched JS/CSS behavior after a release.

* **Asset & Manifest Versioning:** Append or bind release/build version identifiers to static JS/CSS/media URLs and `manifest.webmanifest` / `sw.js` revisions so updates propagate reliably.

* **Service Worker Update Lifecycle:** Version Service Worker caches cleanly, separate immutable static assets (`cache-first`) from dynamic data/API responses (`network-first` with fallback), and surface update notifications cleanly so users or CMS operators can reload into the new version.

* **Server/CMS Cache Invalidation:** Clear or invalidate cached page/API/translation/menu outputs when pages, blocks, settings, menus, translations, or content items are updated or soft-deleted.

## 5. Risky Data Modification Protocol (`risky-data-guard`)

Certain operations carry irreversible data loss, security escalation, compliance impact, or broad operational disruption. Treat all of the following as **risky data operations**:

* Permanent deletion (`hard delete`) of records, media, forms, or submissions.

* Restoring soft-deleted (`deleted_at IS NOT NULL`) or archived records, or executing bulk updates/deletes across multiple rows.

* Changing user roles/permissions, creating/modifying privileged accounts (`Admin`, `SuperAdmin`, `SystemAdmin`), or altering security/auth/KVKK/legal settings.

* Modifying sensitive or risky end-user/application records or overriding a concurrent edit conflict.

### Mandatory Guardrails for Risky Operations

1. **Explicit Permission & Hierarchy Check:** Verify exact RBAC permission keys on the server and enforce role hierarchy limits (preventing lower/equal roles from elevating privileges or altering higher-tier accounts).

2. **Two-Step / Explicit Confirmation:** Require clear confirmation in the UI/API showing what action is being performed, which entity/count is affected, and whether the action is reversible or irreversible.

3. **Reason & Snapshot / Backup:** Require a documented reason (`reason_text`) for high-risk/critical changes, capture a pre-change revision/snapshot where applicable, and ensure backup/recovery readiness before destructive changes.

4. **Mandatory Audit Log (`audit_logs`):** Record `user_id`, `role_slug`, `action_key`, `risk_level` (`low`, `medium`, `high`, `critical`), `entity_type`, `entity_id`, `reason_text`, sanitized `meta_json`, IP address, and timestamp.

## 6. Error Masking, Sensitive Data Redaction & Public Repo Rules

* **Sanitized Error Output:** Never return raw SQL errors, database credentials, file system paths, or internal stack traces to end users or unauthenticated callers; return a structured error code/message and log full diagnostic details securely on the server.

* **Sensitive Data Redaction:** Mask or omit passwords, hashes, session tokens, secret keys, private API credentials, and unnecessary personal/KVKK fields from logs, debug output, and client payloads.

* **Public GitHub Repository Rules:** Keep repositories free of `.env` files, real keys, database dumps with user data, or private credentials; provide `.env.example` / template config structures and clear setup instructions instead.

## 7. Module & Operational Inventory (Parça 6)

| Module / Standard | Type | Responsibilities |
| --- | --- | --- |
| `shared-deploy-checklist` | Deployment Standard | PHP 8.5 + MySQL 8.4 checks, web-root isolation, target-approved migrations, gated seed execution, cache bump, health check & rollback |
| `cron-job-runner` | Scheduled Task Runner | Single entry point, `flock` concurrency guard, batched execution, scheduled publishing, cleanup & log rotation |
| `version-cache-manager` | Cache & Versioning | Asset/manifest/SW version keys, cache-first vs. network-first rules, CMS/API/page cache invalidation |
| `risky-data-guard` | Governance & Security | RBAC/hierarchy checks, explicit confirmation, reason capture, pre-change snapshots & `audit_logs` enforcement |
| `redaction-and-repo-guard` | Security & Repo Hygiene | Sanitized error responses, secret/PII redaction in logs, public GitHub repository safety rules |

## 8. Edge Cases & Verification Checklist

* **Overlapping Cron Invocations:** Trigger two concurrent runs of the scheduled job runner and verify `flock` prevents duplicate execution and overlapping batch corruption.

* **Post-Deploy Stale Cache:** Deploy a new asset/SW version and verify updated JS/CSS/manifest behavior loads cleanly without old cached scripts breaking components.

* **Risky Action Without Permission or Reason:** Attempt a hard delete, role escalation, or high-risk override without required permissions, confirmation, or reason; verify `403`/`422` rejection and no unauthorized mutation or missing audit entry.

* **Sensitive Data Leak Prevention:** Trigger an intentional error or inspect log output and verify no passwords, tokens, DB credentials, or raw SQL strings appear in public responses or unredacted logs.