# SKILL: Repository Assembly, Scaffolding & Incremental Delivery

## 1. Purpose and Architectural Scope

This skill defines how to assemble, organize, scaffold, maintain, and incrementally extend a dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** frontend and **PHP 8.5 + MySQL 8.4** backend template inside a **public GitHub repository** and across new **shared hosting** web application, CMS, and mobile-first PWA projects—without summarizing away details or introducing external CSS/JS frameworks.

### Non-Negotiable Constraints

* **Zero External UI/CSS/JS Frameworks:** Keep every template, component, and skill free of Tailwind CSS, Bootstrap, jQuery, React, Vue, or external runtime libraries.

* **No Lossy Summarization in Skill & Spec Documents:** When authoring or expanding skill files and architectural specifications, include concrete contracts, component/module inventories, edge cases, and verification rules rather than vague placeholders or skipped sections.

* **Public Repository Safety:** Never commit `.env` files, passwords, API keys, session secrets, private certificates, or real user/KVKK data to a public GitHub repository; provide safe examples, templates, and documentation instead.

* **Shared Hosting Readiness:** Ensure every project bootstrapped from the repository runs cleanly on standard shared hosting with PHP 8.5 + MySQL 8.4 without requiring root access, background daemons, or server-side Node.js build processes.

## 2. Standard Repository & Project Directory Layout

Maintain a consistent directory layout across the master template repository and derived projects:

```text
repo-root/
├── README.md
├── .env.example
├── .gitignore
├── docs/
│   └── architecture/
│       ├── 01-core-pwa-webview-permissions.md
│       ├── 02-db-schema-i18n-rbac-legal.md
│       ├── 03-api-search-grid-media-picker.md
│       ├── 04-players-tts-map-dynamic-forms.md
│       ├── 05-ui-catalog-slider-cards-menus-viewer.md
│       └── 06-shared-hosting-cron-cache-risky-ops.md
├── skills/
│   ├── core-pwa-webview/
│   │   └── SKILL.md
│   ├── db-migration-i18n-rbac/
│   │   └── SKILL.md
│   ├── cms-grid-search-media/
│   │   └── SKILL.md
│   ├── media-tts-map-forms/
│   │   └── SKILL.md
│   ├── ui-components-catalog/
│   │   └── SKILL.md
│   ├── hosting-cron-risky-ops/
│   │   └── SKILL.md
│   ├── php85-backend-foundation/
│   │   └── SKILL.md
│   └── repo-assembly-and-delivery/
│       └── SKILL.md
├── database/
│   ├── migrations/
│   │   ├── 0001_create_schema_migrations_and_languages.sql
│   │   ├── 0002_create_rbac_users_and_sessions.sql
│   │   ├── 0003_create_settings_menus_and_legal.sql
│   │   ├── 0004_create_media_locations_pages_and_blocks.sql
│   │   ├── 0005_create_posts_events_cards_and_forms.sql
│   │   └── 0006_create_revisions_audit_logs_and_redirects.sql
│   └── seeds/
│       ├── core_seed.php
│       └── demo_seed.php
├── backend/
│   ├── config/
│   ├── public/
│   ├── src/
│   └── cron/
└── frontend/
    └── src/
        ├── core/
        ├── components/
        ├── modules/
        ├── pwa/
        └── styles/
```

## 3. Incremental Scaffolding & Delivery Workflow

Instead of building a monolithic, unmaintainable dump in a single pass, assemble and customize projects in deliberate, verifiable stages:

### Stage 1 — Core Foundation & PWA/WebView Shell

* Establish `BaseComponent`, Light DOM `data-ref` caching, `AbortController` teardown, `ElementInternals`, CSS `@layer` tokens, `<dialog>`/`popover`, selective `startViewTransition()`, `app-shell`, `pwa-install-prompt`, `offline-sync-manager`, `sw-cache-controller`, `platform-bridge`, and `permission-guard`.

### Stage 2 — Database Schema, Migrations, Seeds, i18n, RBAC & KVKK

* Apply ordered SQL migrations (`0001`..`0006`) tracked in `schema_migrations` with `GET_LOCK` and SHA-256 checksum checks.

* Run idempotent `core` seed (`TR`, `EN`, `KU` dialects `kmr`, `zza`, `ckb` + manageable languages `de`, `fr`, `ru`, `es`, `ar`, roles/permissions, default settings, menus, legal placeholders, initial admin), keeping `demo` seed (`is_demo = 1`) optional and removable.

* Configure RBAC enforcement, password change security, KVKK/legal versioning, consent tracking, and `audit_logs`.

### Stage 3 — API Envelope, Multilingual Search, Rich CMS Grid, Revisions & Dual-Tab Media Picker

* Wire uniform `{ ok, data, meta, error }` JSON responses, CSRF tokens, rate limiting, and double-submit locks.

* Enable multilingual/dialect normalization and search across pages, posts, events, cards, and CMS filters.

* Wire `cms-data-grid` (per-column search, sorting, multi-filters, add/edit/soft-delete, bulk actions, flash badge/label, thumbnail preview), `record-detail-drawer`, `revision-history-panel` with conflict detection, and `media-picker-modal` (Tab 1 multi-upload with drag/drop, progress, and partial error reporting; Tab 2 existing library with live search, preview, and multi-selection) backed by `media-upload-service` and authorized private file serving.

### Stage 4 — Hybrid Video/PiP, Audio, TTS, Location/Map & Dynamic Forms

* Enable `hybrid-video-player` (local video + YouTube link, switch to YouTube/source link, PiP / mini-player fallback, fullscreen), `audio-stream-player`, `tts-reader-bar` (active language/dialect voice matching + `aria-live`), `location-map-box` (validated `iframe` map + Google Maps location link), and `dynamic-form-renderer` / `cms-form-builder` / `input-security-guard` (menu/contact placement toggles, active/inactive status, client + server validation, honeypot/rate-limit/sanitization, KVKK consent, and offline queue).

### Stage 5 — Visitor & CMS UI Component Catalog

* Configure `hero-slider` (3 animated variants), `content-card` (5 variants with thumbnail + flash support), `site-navbar` (4 variants, language/dialect switcher, search & PWA install), `site-footer` (contact, map links, contact forms, KVKK/legal links), `sidecar-drawer` (site & CMS sidecar menus with RBAC filtering), `rich-content-block`, `event-calendar`, `detail-view-layout`, `photo-gallery-viewer`, `document-viewer` (`vertical` scroll & `paged` horizontal page-turn modes), and `cms-page-settings` (SEO/meta, slug + `url_redirects`, per-locale editing, scheduling, block ordering, menu/contact links).

### Stage 6 — Shared Hosting Deployment, Cron, Cache & Risky Operations

* Execute pre-deploy backup, web-root isolation, migrations + core seed, asset/manifest/SW cache version bumps, post-deploy health checks, `flock`-guarded batched `cron/run.php`, and `risky-data-guard` enforcement on all high-risk/irreversible or sensitive operations.

## 4. Starting a New Project from the Master Template

When starting a new client or internal web/CMS/PWA project from the master repository:

1. **Clone / Branch from Master:** Create a new project repository or branch from the clean master template without modifying shared core rules carelessly.

2. **Configure Environment Safely:** Copy `.env.example` to `.env` (gitignored) with project-specific database credentials, base URL, language defaults, and bootstrap admin settings; never commit `.env` to GitHub.

3. **Run Migrations & Core Seed:** Execute `0001`..`0006` migrations and `core` seed; optionally load `demo` seed during early UI/layout review and purge `is_demo = 1` records before production launch.

4. **Customize Tokens, Menus, Forms & Legal Copy:** Adjust CSS design tokens (`--*`), activate needed secondary languages (`de`, `fr`, `ru`, `es`, `ar`, etc.), configure `cms_sidecar`/`navbar`/`footer`/`contact_bar` menus and dynamic forms, and replace placeholder KVKK/legal drafts (`is_placeholder = 1`) with verified institutional texts.

5. **Backport Reusable Improvements:** When a new project introduces a general improvement (such as a new card/slider variant or non-project-specific utility), port it back cleanly into the master template without leaking project-specific secrets or client data.

## 5. Skill Authoring & Maintenance Rules

* **Self-Contained & Actionable:** Each `SKILL.md` file must state its purpose, non-negotiable constraints, architectural rules, component/service inventory, edge cases, and verification checklist clearly so an AI agent or engineer can apply it directly.

* **No Secret or Sensitive Data Leakage:** Never embed real passwords, API keys, tokens, private URLs, or personal data inside skill files, examples, or test fixtures.

* **Consistent Terminology Across Skills:** Keep custom element tag names, database table/column names, status enums (`draft`, `published`, `scheduled`, `archived`; `ltr`, `rtl`), role slugs (`viewer`, `author`, `editor`, `moderator`, `admin`, `super_admin`, `system_admin`), and JSON envelope keys (`ok`, `data`, `meta`, `error`) aligned across all skill documents.

## 6. Assembly & Delivery Inventory (Parça 8)

| Artifact / Practice | Role | Responsibilities | 
| ----- | ----- | ----- | 
| Standard Repo Layout | Directory Blueprint | Separates `docs/architecture/`, `skills/`, `database/migrations/`, `database/seeds/`, `backend/`, and `frontend/` cleanly | 
| 6-Stage Delivery Sequence | Execution Roadmap | Moves from core PWA/WebView and DB/i18n/RBAC through CMS grid/media, media/TTS/map/forms, UI catalog, and hosting/risky ops | 
| New Project Bootstrap Steps | Onboarding Standard | Safe `.env` setup, ordered migrations, idempotent `core` seed, optional `demo` seed cleanup, KVKK/menu/form customization | 
| Backporting & Repo Hygiene | Maintenance Standard | Keeps public GitHub repos free of secrets/PII while feeding reusable improvements back into the master template | 

## 7. Edge Cases & Verification Checklist

* **Secret / `.env` Leak Check:** Before pushing or publishing to GitHub, verify `.gitignore` excludes `.env`, local storage/logs/uploads, and temporary artifacts, and scan staged files for secrets or personal data.

* **Clean Bootstrap on Fresh MySQL 8.4 DB:** Run migrations `0001`..`0006` and `core_seed.php` against a fresh empty database, then re-run `core_seed.php` to verify idempotency and zero duplicate records.

* **Cross-Skill Contract Alignment:** Cross-check table names, role hierarchy levels, API envelope keys, and component tag/event names across all 8 skill files so derived projects have zero naming drift.

* **Shared Hosting Dry Run:** Verify deployment layout, document root separation, and cron execution on a staging shared-hosting account before marking a release ready.