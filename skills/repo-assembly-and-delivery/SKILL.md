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
├── AGENTS.md
├── AGENT_PLAYBOOK.md
├── README.md
├── .env.example
├── .gitignore
├── phpstan.neon.dist
├── config/
│   └── project.json
├── database/
│   ├── migrations/
│   └── seeds/
├── docs/
│   ├── agent-rules/
│   ├── architecture/
│   └── decisions/
├── private/
│   ├── cron/
│   ├── locales/
│   ├── src/
│   ├── storage/
│   ├── templates/
│   └── uploads/private/
├── public/
│   ├── assets/
│   └── uploads/public/
├── scripts/
├── skills/                      # eight module SKILL.md files
├── tests/
├── bin/                         # optional local esbuild binary; not committed
└── release/                     # generated deployment package; not hand-edited
```

`public/` and `private/` are the canonical runtime source boundary. Frontend entrypoints live in `public/assets/`; PHP code lives in `private/src/`. The versioned `database/` source is copied into `release/private/database/`, and non-secret `config/` is copied into `release/private/config/`. Do not create parallel `backend/` or `frontend/` source roots. The accepted layout is recorded in `docs/decisions/0001-canonical-source-layout.md`.

## 3. Incremental Scaffolding & Delivery Workflow

Instead of building a monolithic, unmaintainable dump in a single pass, assemble and customize projects in deliberate, verifiable stages:

### Stage 1 — Core Foundation & PWA/WebView Shell

* Establish `BaseComponent`, Light DOM `data-ref` caching, `AbortController` teardown, `ElementInternals`, CSS `@layer` tokens, `<dialog>`/`popover`, selective `startViewTransition()`, `app-shell`, `pwa-install-prompt`, `offline-sync-manager`, `sw-cache-controller`, `platform-bridge`, and `permission-guard`.

### Stage 2 — Database Schema, Migrations, Seeds, i18n, RBAC & KVKK

* Apply only migrations approved for the exact target, tracked in `schema_migrations` with `GET_LOCK` and SHA-256 checksum checks. Keep `0001`..`0007` immutable; `0007` is a fixed-local-schema conversion for `shared_web_template_dev`, not a derived-project bootstrap migration. `0001`–`0008` are applied to that local schema and core seed version `0001` has been run once; demo seed remains unrun. `0008` adds the core seed version/checksum ledger and does not broaden the `0007` target guard.

* Core seed versions are checksum-ledgered and applied atomically under a dedicated advisory lock; checksums include the version identity/class and ordered implementation sources. Applied entries/files and dispatcher behavior are immutable; only append versions, and never replay prior steps. The fixture copied structure from the verified empty local source, copied ledger rows `0001`–`0006`, and applied `0008` only to an empty, pre-created loopback `shared_web_template_seed_test`; its history omitted fixed-target `0007`. This verification ran before core seed version `0001` was applied; the helper requires an empty source and must not be rerun against the now-seeded development schema. Future core seed versions require passing focused unit/integration tests and separate approval. Do not run `demo_seed.php` by default.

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

* Execute pre-deploy backup, web-root isolation, target-approved migrations, seed only after its test and approval gates, asset/manifest/SW cache version bumps, post-deploy health checks, `flock`-guarded batched `cron/run.php`, and `risky-data-guard` enforcement on all high-risk/irreversible or sensitive operations.

## 4. Starting a New Project from the Master Template

When starting a new client or internal web/CMS/PWA project from the master repository:

1. **Clone / Branch from Master:** Create a new project repository or branch from the clean master template without modifying shared core rules carelessly.

2. **Configure Environment Safely:** Copy `.env.example` to `.env` (gitignored) with project-specific database credentials, base URL, language defaults, and bootstrap admin settings; never commit `.env` to GitHub.

3. **Run Target-Approved Migrations:** Execute only migrations reviewed for the exact schema and environment. Migration `0007` is fixed to local `shared_web_template_dev`; do not run it against a derived project's schema or the test fixture. Migration `0008` adds the core seed ledger without changing that guard. Do not run `core_seed.php` until focused unit and disposable integration tests prove idempotency and administrator customization preservation and execution is separately approved. `demo_seed.php` is not run by default.

4. **Customize Tokens, Menus, Forms & Legal Copy:** Adjust CSS design tokens (`--*`), activate needed secondary languages (`de`, `fr`, `ru`, `es`, `ar`, etc.), configure `cms_sidecar`/`navbar`/`footer`/`contact_bar` menus and dynamic forms, and replace placeholder KVKK/legal drafts (`is_placeholder = 1`) with verified institutional texts.

5. **Backport Reusable Improvements:** When a new project introduces a general improvement (such as a new card/slider variant or non-project-specific utility), port it back cleanly into the master template without leaking project-specific secrets or client data.

## 5. Skill Authoring & Maintenance Rules

* **Self-Contained & Actionable:** Each `SKILL.md` file must state its purpose, non-negotiable constraints, architectural rules, component/service inventory, edge cases, and verification checklist clearly so an AI agent or engineer can apply it directly.

* **No Secret or Sensitive Data Leakage:** Never embed real passwords, API keys, tokens, private URLs, or personal data inside skill files, examples, or test fixtures.

* **Consistent Terminology Across Skills:** Keep custom element tag names, database table/column names, status enums (`draft`, `published`, `scheduled`, `archived`; `ltr`, `rtl`), role slugs (`viewer`, `author`, `editor`, `moderator`, `admin`, `super_admin`, `system_admin`), and JSON envelope keys (`ok`, `data`, `meta`, `error`) aligned across all skill documents.

## 6. Assembly & Delivery Inventory (Parça 8)

| Artifact / Practice | Role | Responsibilities |
| ----- | ----- | ----- |
| Standard Repo Layout | Directory Blueprint | Separates agent guidance, `docs/`, `skills/`, `database/`, browser-accessible `public/`, private `private/`, scripts, tests and generated release output |
| 6-Stage Delivery Sequence | Execution Roadmap | Moves from core PWA/WebView and DB/i18n/RBAC through CMS grid/media, media/TTS/map/forms, UI catalog, and hosting/risky ops |
| New Project Bootstrap Steps | Onboarding Standard | Safe `.env` setup, target-specific migrations, core seed only after unit/integration tests and approval, no default demo seed, KVKK/menu/form customization |
| Backporting & Repo Hygiene | Maintenance Standard | Keeps public GitHub repos free of secrets/PII while feeding reusable improvements back into the master template |

## 7. Edge Cases & Verification Checklist

* **Secret / `.env` Leak Check:** Before pushing or publishing to GitHub, verify `.gitignore` excludes `.env`, local storage/logs/uploads, and temporary artifacts, and scan staged files for secrets or personal data.

* **Clean Bootstrap on Fresh MySQL 8.4+ DB:** Run only target-approved migrations against a verified empty database. Treat core seeding as blocked until focused unit and disposable integration tests pass and execution is approved; do not use repeated seed execution as a substitute for those tests.

* **Cross-Skill Contract Alignment:** Cross-check table names, role hierarchy levels, API envelope keys, and component tag/event names across all 8 skill files so derived projects have zero naming drift.

* **Shared Hosting Dry Run:** Verify deployment layout, document root separation, and cron execution on a staging shared-hosting account before marking a release ready.