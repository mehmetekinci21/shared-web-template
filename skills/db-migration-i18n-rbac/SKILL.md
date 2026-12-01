# SKILL: Database Migration, i18n/Dialects, Page Blocks, RBAC & KVKK Security

## 1. Purpose and Architectural Scope

This skill defines the backend data foundation, schema versioning, seeding rules, multilingual/dialect (`i18n`) architecture, page-block schema, role-based access control (`RBAC`), KVKK/legal compliance, and server-side security rules for **PHP 8.5 + MySQL 8.4+** applications deployed on **shared hosting** environments.

### Non-Negotiable Constraints

* **PHP 8.5 & MySQL 8.4+ Standard:** Use `InnoDB`, `utf8mb4` character set, and `utf8mb4_0900_ai_ci` collation across all tables, prepared statements (`PDO`) for all queries, and explicit foreign keys and composite indexes. This selected collation requires MySQL 8.4+; MariaDB compatibility is not approved without a separate decision.
* **Shared Hosting Compatibility:** Migrations, seeds, and security guards must work both via CLI scripts and via authenticated, lock-protected administrative endpoints without requiring root privileges, persistent daemons, or external message brokers.
* **Soft-Delete by Default:** Standard deletion marks records as inactive (`is_active = 0`, `status = 'archived'` / `deleted_at = NOW()`). Permanent deletion (`hard delete`) is strictly separated, restricted to high-privilege roles, and audited.
* **Public Repository Safety:** Never commit credentials, `.env` values, API secrets, or real personal/KVKK user data to the repository.

---

## 2. Database Migration Architecture

### Ordered Migration Files (`database/migrations/`)

* Store sequential, immutable SQL files prefixed with four-digit numbers:
  * `0001_create_schema_migrations_and_languages.sql`
  * `0002_create_rbac_users_and_sessions.sql`
  * `0003_create_settings_menus_and_legal.sql`
  * `0004_create_media_locations_pages_and_blocks.sql`
  * `0005_create_posts_events_cards_and_forms.sql`
  * `0006_create_revisions_audit_logs_and_redirects.sql`
  * `0007_convert_collation_to_utf8mb4_0900_ai_ci.sql`
  * `0008_create_core_seed_ledger.sql`
* Never edit an already-applied migration file in production; always create a new numbered migration file for subsequent schema changes.

### Approved Collation Conversion (`0007`)

* Keep migrations `0001`–`0006` byte-for-byte immutable. Migration `0007` is a forward-only conversion for the fixed, approved local schema `shared_web_template_dev`; it changes that schema default and converts all 34 tables declared by `0001`–`0006`, including `schema_migrations`.
* The table inventory is: `schema_migrations`, `languages`, `translation_entries`; `roles`, `permissions`, `role_permissions`, `users`, `user_roles`, `user_sessions`; `site_settings`, `menus`, `menu_items`, `menu_item_translations`, `legal_documents`, `legal_document_translations`, `user_consents`; `media_assets`, `locations`, `location_translations`, `pages`, `page_translations`, `page_blocks`, `page_block_translations`; `posts`, `post_translations`, `events`, `event_translations`, `cards`, `card_translations`, `form_definitions`, `form_submissions`; `record_revisions`, `audit_logs`, `url_redirects`.
* Before conversion, require the migration connection's MySQL 8.4+ version and exact target-schema grants; immediately before `0007`, verify its approved fingerprint, the exact table inventory, and that every application table is empty (the migration ledger may contain the `0001`–`0006` records). Quiesce non-runner writers for the full check-and-convert window because `GET_LOCK` only serializes migration runners.
* Disable `FOREIGN_KEY_CHECKS` for conversion, convert parent tables before dependents, and re-enable checks at the end. MySQL DDL may partially apply: on any failure, stop for manual inspection. Do not retry, drop the schema, or claim rollback.
* The selected collation is supported here only on MySQL 8.4+. MariaDB compatibility is not approved unless a separate decision explicitly approves and specifies it.

### Forward Migration `0008` — Core Seed Ledger

* `0008_create_core_seed_ledger.sql` adds the InnoDB `core_seed_ledger` table with a version key, raw-source SHA-256 checksum, and application timestamp. It is additive after `0007`; it does not change `0007`'s filename, fingerprint, fixed `shared_web_template_dev` target, or 34-table conversion guard.
* Keep `0001`–`0007` immutable. The migration runner remains restricted to its existing approved target; the disposable integration schema is not an allowed migration target.
* Current local status: `0001`–`0008` and core seed version `0001` are applied to `shared_web_template_dev`; demo seed remains unrun.

### `schema_migrations` Table Contract

| Column | MySQL 8.4 Type | Constraints / Default | Responsibility |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `AUTO_INCREMENT PRIMARY KEY` | Execution sequence identifier |
| `migration_key` | `VARCHAR(190)` | `NOT NULL UNIQUE` | Unique filename/step key (e.g., `0001_create_schema_migrations_and_languages.sql`) |
| `batch_no` | `INT UNSIGNED` | `NOT NULL DEFAULT 1` | Groups migrations executed together in a single deployment batch |
| `checksum_sha256` | `CHAR(64)` | `NOT NULL` | SHA-256 hash of raw file contents to detect post-apply tampering or drift |
| `execution_ms` | `INT UNSIGNED` | `NOT NULL DEFAULT 0` | Execution duration in milliseconds |
| `status` | `ENUM('applied', 'failed')` | `NOT NULL DEFAULT 'applied'` | Tracks successful vs. failed runs |
| `error_message` | `TEXT` | `NULL` | Sanitized error summary on failure |
| `applied_by` | `VARCHAR(100)` | `NULL` | Execution source (`cli:deploy`, `cli:cron`, `web:sysadmin#12`) |
| `applied_at` | `DATETIME(3)` | `NOT NULL DEFAULT CURRENT_TIMESTAMP(3)` | Execution timestamp |

### Migration Runner & Bootstrap Flow

1. **Locking:** Acquire a MySQL advisory lock (`SELECT GET_LOCK('app_migration_lock', 15)`) before running migrations and release it (`RELEASE_LOCK`) in a `finally` block.
2. **Checksum Verification:** For every migration already recorded with `status = 'applied'`, verify `checksum_sha256` against the current file hash. Abort immediately with `CHECKSUM_MISMATCH` if an applied migration was altered.
3. **DDL Implicit Commit Awareness:** Because MySQL DDL statements (`CREATE TABLE`, `ALTER TABLE`, `CREATE INDEX`) trigger implicit commits, keep each migration file focused on a cohesive module and log exact failure points without marking failed runs as `applied`.
4. **Schema Drift Guard:** If the database schema lags behind the required application version, block broken queries and return a clean maintenance/upgrade-required response instead of leaking raw SQL errors.
5. **Bootstrap Sequence (First Install):**
   1. Verify PHP 8.5, MySQL 8.4+, writable `storage/` & `cache/`, and web-root isolation of sensitive folders.
   2. Connect with `utf8mb4` and acquire `app_migration_lock`.
   3. Ensure `schema_migrations` exists.
   4. Apply pending `0001`..`000N` migrations in numeric order.
   5. Do not run `core` seeder until focused tests prove idempotency and preservation of administrator customizations, and execution is separately approved.
   6. Do not run `demo` seeder by default; require explicit approval for a disposable QA target.
   7. Verify no weak/default credentials remain unflagged and initialize asset/cache version keys.

---

## 3. Seed Requirements and Execution Gate (`core` vs. `demo`)

The rules below define the seed contract. Migration `0008` supplies the version/checksum ledger. Core seed version `0001` has passed the focused unit and disposable MySQL integration gates and was separately approved and applied once; future versions remain gated on their own tests and approval.

### Core Seed (`core_seed.php`) — Required Behavior; Version 0001 Applied Once

* **Natural Keys & Non-Destructive Inserts:** Insert defaults only when their unique natural keys are absent. Existing language, role, permission, setting, menu, translation, and relationship rows are never updated by a seed run.
* **Preserve Admin Customizations:** Preserve existing administrator-edited metadata, menu state, labels, translations, active/inactive toggles, settings, legal copy, and user credentials.
* **Version and Checksum Ledger:** Record each successful core-seed version and SHA-256 checksum covering that version ID, class, ordered source-file names and raw implementation bytes in `core_seed_ledger`. Dispatcher behavior and every applied registry entry/file are immutable. Append new version entries for defaults; a runner-protocol change requires a separate versioned implementation included in the new version's source files, while old dispatch behavior remains unchanged. A future appended version does not enter earlier version checksums. A matching applied version is skipped and never replayed. A changed source for an applied version, malformed/unknown ledger row, or transaction/lock failure fails explicitly.
* **Atomicity and Serialization:** Acquire a dedicated MySQL advisory lock before opening the transaction. Apply pending versions and their ledger records atomically; roll back and surface failures. Release the lock after success or failure and report an unconfirmed release.
* **Root Menu Ownership:** Never delete or recreate the `/` root item. Preserve a single existing candidate, including its ID, children, and translations; insert one only when none exists. Multiple root candidates are ambiguous and fail without deleting existing data. Insert missing menu translations only; never update an existing label.
* **Required Core Seed Data:**
  1. **Languages & Dialects:** Core records (`is_core = 1`) for `tr` (`ltr`), `en` (`ltr`), and `ku` dialects (`ku-kmr` Kurmanci `ltr`, `ku-zza` Zazaki `ltr`, `ku-ckb` Sorani `rtl`), plus CMS-manageable optional language templates (`de`, `fr`, `ru`, `es`, `ar` with `text_dir = 'rtl'`, initially `is_active = 0`).
  2. **Roles & Permissions:** Hierarchy levels `viewer` (10), `author` (20), `editor` (30), `moderator` (40), `admin` (60), `super_admin` (80), `system_admin` (100) and granular permission keys (`content.read`, `content.write`, `content.publish`, `content.soft_delete`, `content.hard_delete`, `media.upload`, `menu.manage`, `form.manage`, `users.manage`, `roles.assign`, `legal.manage`, `settings.manage`, `audit.read`, `system.maintenance`).
  3. **Default System & PWA Settings:** `app.default_lang`, `app.fallback_chain`, `pwa.manifest`, `security.max_login_attempts`, `security.lock_minutes`, `media.max_upload_mb`, and cache/asset version keys.
  4. **Default CMS Sidecar & Site Menus:** `cms_sidecar`, `navbar`, `footer`, and `contact_bar` skeletons linked to permission keys.
  5. **Legal & KVKK Skeletons:** Version `1` draft records (`is_placeholder = 1`) for `kvkk_notice`, `explicit_consent`, `cookie_policy`, `terms`, and `legal_impressum`.
  6. **Initial Admin Account:** Created only if no `system_admin`/`super_admin` exists or configured bootstrap email is absent, hashed with `password_hash(..., PASSWORD_ARGON2ID)` (or `PASSWORD_DEFAULT`) and flagged with `must_change_password = 1`.

The bounded current implementation applies the repository's existing language/RBAC/settings/primary-navigation/translation defaults. The broader catalog above remains a target contract and is not implied by this slice.

`scripts/prepare-core-seed-test.php` is the parent-run fixture bootstrap. It requires loopback, `DB_NAME=shared_web_template_dev`, the exact pre-created empty target `shared_web_template_seed_test`, a verified empty application-data source with exact migrations `0001`–`0007`, and the unchanged `0007` checksum. It reads source table definitions only, copies no app rows, carries only migration-ledger rows `0001`–`0006`, and applies the exact `0008` SQL only to the test schema; it never creates or drops a schema and never executes `0007` there. The integration schema has exactly migration history `0001`–`0006` plus `0008`, with `0007` explicitly absent. `tests/Integration/core-seed.php` enforces loopback and exact test schema, then cleans only seed fixtures. This verification completed before core seed version `0001` was applied; because the current development schema now contains core defaults, do not rerun fixture preparation against it. Never target `shared_web_template_dev` with the integration test. The migration runner's approved-target guard is unchanged.

### Demo Seed (`demo_seed.php`) — Explicitly Approved QA Use Only

* Populates sample pages, blocks, posts, events, cards, media, menus, and forms for UI/QA verification.
* Tags all demo entries (`is_demo = 1`) so they can be purged cleanly before production launch.

---

## 4. Multilingual & Dialect (`i18n`) Architecture

* **Core + CMS-Managed Languages:** `TR`, `EN`, and `KU` (`ku-kmr`, `ku-zza`, `ku-ckb`) are always present; `DE`, `FR`, `RU`, `ES`, `AR`, and custom locales can be toggled active/inactive and translated in the CMS.
* **Text Direction (`ltr` / `rtl`):** Every language/dialect defines `text_dir` (`rtl` for `ar` and `ku-ckb`, `ltr` for `tr`, `en`, `ku-kmr`, `ku-zza`, `de`, `fr`, `ru`, `es`) so `<html lang="..." dir="...">`, CSS logical properties, icons, and sliders adapt automatically.
* **Cycle-Safe Fallback Chain:** Each locale defines `fallback_code` (e.g., `ku-ckb` -> `ku-kmr` -> `tr` -> `en`). Resolution logic must maintain a `visited` set to prevent infinite loops if misconfigured.
* **Translation Separation:** Structural metadata (`pages`, `content_items`, `locations`, `menu_items`, `dynamic_forms`, `legal_documents`) lives in base tables, while localized strings, slugs, summaries, HTML bodies, TTS text, and SEO fields live in `*_translations` tables with `UNIQUE (entity_id, lang_code)` and `UNIQUE (lang_code, slug)`.

---

## 5. Page Block Schema & Content Model

* **`pages` & `page_translations`:** Manages `page_key`, `template_key`, `status` (`draft`, `published`, `scheduled`, `archived`), publication windows (`published_at`, `expires_at`), localized `slug`, `title`, `meta_title`, `meta_description`, and `og_image_media_id`.
* **`page_blocks` & `page_block_translations`:** Composes pages from ordered blocks (`sort_order`), each declaring:
  * `block_type` (e.g., `hero-slider`, `card-grid`, `rich-text`, `event-calendar`, `photo-gallery`, `document-viewer`, `location-map`, `dynamic-form`) and `variant_key`.
  * `device_visibility` (`all`, `mobile`, `desktop`) and optional `lang_filter`.
  * Publication window (`published_at`, `expires_at`) and active flag (`is_active`).
  * Structural configuration in `settings_json` and localized content in `payload_json`.
* **`content_items` & `content_item_translations`:** Unified core for `post`, `event`, `card`, and `announcement` items with `is_flash`, localized `flash_label`, `thumbnail_media_id`, `location_id`, `event_start_at`/`event_end_at`, `tts_text`, and `FULLTEXT` search index on `(title, flash_label, summary_text)`.
* **`locations` & `location_translations`:** Stores coordinates, validated `google_maps_url`, validated `map_iframe_url`, `show_in_contact`, and localized address/directions.
* **`dynamic_forms`, `dynamic_form_translations` & `form_submissions`:** Stores form definitions (`fields_json`), active status, placement flags (`show_in_menu`, `show_in_contact`), `require_kvkk_consent`, localized labels, and submitted entries with review statuses (`new`, `reviewing`, `approved`, `rejected`, `archived`).
* **`record_revisions`, `audit_logs` & `url_redirects`:** Captures JSON snapshots before edits, logs sensitive/risky actions with risk levels (`low`, `medium`, `high`, `critical`), and preserves `301`/`302` redirects when slugs change.

---

## 6. RBAC, KVKK/Legal & Security Hardening Rules

### Role-Based Access Control (`RBAC`)

* **Hierarchy & Enforcement:** `SystemAdmin` (100) > `SuperAdmin` (80) > `Admin` (60) > `Moderator` (40) > `Editor` (30) > `Author` (20) > `Viewer` (10).
* **Privilege Escalation Prevention:** Enforce permissions on the server at every route/service boundary—never rely solely on hiding CMS sidecar items or buttons. No user may assign a role or modify an account with a `hierarchy_level` higher than their own.
* **Authentication & Password Hygiene:**
  * Hash passwords with Argon2id/bcrypt (`password_hash`).
  * Enforce current-password verification and strength rules on password change, revoke stale sessions if needed, and log `password_change` in `audit_logs`.
  * Track `failed_login_count` and `locked_until` to throttle brute-force attempts.

### KVKK & Legal Versioning

* Maintain immutable historical versions in `legal_documents` (`doc_slug`, `version_no`, `is_current_version`). Updating a legal notice creates a new version rather than overwriting prior versions.
* Flag placeholder legal texts (`is_placeholder = 1`) with a prominent CMS warning until institutional text is finalized.
* Record user/visitor cookie preferences and form consent timestamps (`consent_logs`, `kvkk_accepted_at`) linked to the active `legal_document_id` and hashed IP (`ip_hash`).

### Server-Side Input & Output Security

* **CSRF & Rate Limiting:** Require valid CSRF tokens on all state-changing requests (`POST`, `PUT`, `PATCH`, `DELETE`) and apply rate limits on login, search, media upload, and public form endpoints.
* **Allowlist HTML Sanitization & CSP:** Sanitize rich-text HTML (`body_html`) on the server using a strict tag/attribute/URL allowlist to block XSS, dangerous event handlers, and unapproved `iframe` sources, aligned with strict `Content-Security-Policy` headers.

---

## 7. Module & Table Inventory (Parça 2)

| Module / Table Group | Type | Responsibilities |
| :--- | :--- | :--- |
| `schema_migrations` & `MigrationRunner` | DB + PHP 8.5 | Sequential `0001`–`0008` execution; migration `0007` retains its fixed-target guard; migration lock and SHA-256 verification |
| `core_seed_ledger` & `CoreSeeder` | DB + PHP 8.5 | Per-version SHA-256 ledger, transaction/advisory lock, non-destructive natural-key inserts, explicit checksum and menu-ambiguity failures |
| `DemoSeeder` | PHP 8.5 | Existing opt-in behavior; demo records require an explicitly approved QA target and are not run by default |
| `languages` & `i18n_translations` | MySQL 8.4 | `TR`, `EN`, `KU` (`kmr`, `zza`, `ckb`) + dynamic languages (`DE`, `FR`, `RU`, `ES`, `AR`), `ltr`/`rtl`, cycle-safe fallback chain |
| `roles`, `permissions`, `users`, `user_sessions` | MySQL + PHP | Hierarchical RBAC, session token hashes, login lockout, password change enforcement |
| `pages`, `page_translations`, `page_blocks` | MySQL + PHP | Localized pages, SEO meta, ordered/scheduled/device-aware page blocks |
| `content_items`, `locations`, `dynamic_forms` | MySQL + PHP | Posts, events, cards (flash + thumbnail), maps/addresses, and menu/contact-toggleable forms |
| `legal_documents` & `consent_logs` | MySQL + PHP | Versioned KVKK/cookie/legal documents, placeholder guard, consent audit trail |
| `record_revisions`, `audit_logs`, `url_redirects` | MySQL + PHP | Pre-edit snapshots, risk-tagged audit trail, and slug-change redirect preservation |

---

## 8. Edge Cases & Verification Checklist

* **Migration Tampering:** Modify a byte in an already-applied `000x_*.sql` file and verify the runner halts with `CHECKSUM_MISMATCH`.
* **Idempotent Seeding:** Unit tests cover insert-only SQL, a completed-version no-op, source checksum mismatch, and ambiguity rollback. The disposable MySQL integration test verifies real row preservation/removal behavior, menu identity/children/translations, duplicates, first run, and ambiguity. Run `tests/Integration/core-seed.php` only against its exact disposable loopback schema after review; do not execute the seed against any other database or treat coverage as execution approval.
* **Fallback Cycle Protection:** Temporarily point two locales' `fallback_code` at each other and verify the resolver terminates cleanly using the visited-set guard.
* **Privilege Boundary Test:** Attempt as `Admin` (level 60) to edit a `SuperAdmin` (level 80) or grant `system.maintenance`; verify server-side `403` rejection and `audit_logs` entry.
* **Soft-Delete Isolation:** Soft-delete a page, post, or form and verify public endpoints exclude it immediately while privileged CMS views can still inspect or restore it.