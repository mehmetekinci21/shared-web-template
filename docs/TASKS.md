# Milestone 1 — Implementation Plan

- **Status:** Approved — HTTP core pushed; migrations `0001`–`0008` applied and core seed version `0001` executed once on `shared_web_template_dev`; demo seed remains unrun
- **Date:** 2026-12-01
- **Specification:** `docs/SPEC.md`
- **Accepted decisions:** `docs/decisions/0001-canonical-source-layout.md`, `docs/decisions/0002-local-db-migration-and-seed-policy.md`, `docs/decisions/0003-http-core-contract.md`, `docs/decisions/0004-mysql84-utf8mb4-collation.md`, `docs/decisions/0005-core-seed-safety-and-disposable-test-fixture.md`
- **Current baseline:** `0977e78` (`feat: establish canonical source layout and agent repository access guidelines`) is on `main`; approved planning records are committed as `e6d9729` on `feature/shared-web-core`.
- **Target local schema:** `shared_web_template_dev` — approved local-only schema with migrations `0001`–`0008` applied; core seed version `0001` is applied and demo seed remains unrun.

## Plan constraints

- Keep the selected `shared-web` profile and `public/` + `private/` boundary.
- Work in small, independently testable slices; no new runtime, framework, or test dependencies.
- No remote/staging/production DB, push, deploy, real personal/KVKK data, or secret in source/logs/arguments.
- Never edit existing migrations `0001`–`0006`; schema reconciliation uses a separately approved forward migration.
- Core seed version `0001` was run once only after focused tests passed and separate approval was granted. Applied versions and sources are immutable; future versions require the same gate. Do not run `demo_seed.php` by default.
- The prior layout reorganization is committed in `0977e78`, planning records in `e6d9729`, and the HTTP core in `26a6e8b` on `origin/feature/shared-web-core`.
- Work on `feature/shared-web-core`; the owner explicitly authorized the HTTP push only. The DB runner remains local and unpushed.

## Ordered tasks

### 0. Isolating the approved work

- **Status:** Complete.
- **Files:** Current specification/decision/task docs; no application behavior.
- **Actions:** Create and use `feature/shared-web-core` from `0977e78`; preserve pre-existing tree/index state.
- **Acceptance:** `0977e78` remains the parent baseline; staged/unstaged content is preserved; no generated output, local binary, `.env`, log, backup, credential, or personal data is staged.
- **Verification:** Branch and clean worktree confirmed before implementation.
- **Rollback impact:** Branch-only until commit; no database/filesystem data operations. Never reset, discard, or overwrite pre-existing changes.

### 1. Committing the approved specification and design

- **Status:** Complete — commit `e6d9729`.
- **Files:** `docs/SPEC.md`, `docs/TASKS.md`, `docs/decisions/0002-local-db-migration-and-seed-policy.md`, `docs/decisions/0003-http-core-contract.md`.
- **Actions:** Commit the accepted scope/design records as a documentation-only commit, separate from HTTP and database implementation commits.
- **Acceptance:** Records state the approved HTTP slice, exact local schema name and no-seed/migration policy, outstanding account/host details, and no-push boundary.
- **Verification:** Markdown diff review, `git diff --cached --check`, and inspect the commit file list.
- **Rollback impact:** Documentation-only; supersede a decision record rather than rewriting accepted history.

### 2. Implementing the HTTP core

- **Status:** Implemented, verified, committed and pushed — `26a6e8b`.
- **Files:** `private/src/Core/Request.php`, `private/src/Core/Response.php`, `private/src/Core/Router.php`, `public/api.php`, the API-specific routing rule in `public/.htaccess`, focused tests under `tests/Unit/` and `tests/Smoke/`.
- **Actions:** Implement bounded request parsing, exact method/path routing, the standard response envelope, sanitized top-level errors, and `/api/v1/health`. Keep 1 MiB as the proposed default body cap, injectable for tests; support JSON and URL-encoded bodies, not multipart.
- **Acceptance:** Approved `docs/SPEC.md` cases pass, including malformed/oversize input, unsupported media type, 404/405 with `Allow`, `HEAD`, JSON encoding failure, and no internal details in responses. Health reveals no database or deployment details.
- **Verification:** Native PHP test runner; PHP lint; PHPStan Level 10; local HTTP smoke on `127.0.0.1`; `./scripts/audit.sh`; security and quality review.
- **Rollback impact:** Revert only this slice's commit; no schema or persistent data change.

### 3. Implementing PDO configuration and the migration runner

- **Status:** Implemented and locally verified before database access; the subsequent approved schema application is recorded under tasks 4 and 6.
- **Files:** `private/src/Core/Database.php`, `private/src/Database/MigrationRunner.php`, `scripts/migrate.php`, and focused tests under `tests/Unit/`.
- **Actions:** Use PHP process environment with existing `DB_*` names, PDO MySQL strict settings, ordered migration discovery, raw-file SHA-256, ledger validation, advisory lock release in `finally`, and explicit failure on partial DDL. Keep `Pdo\Mysql::ATTR_MULTI_STATEMENTS` disabled for runtime connections; enable it only on the separate migration connection used for trusted repository migration files. Do not write a generic semicolon splitter. Keep provisioning, migration, and future runtime credentials separate. Add no `.env` loader or package in this slice.
- **Acceptance:** Missing/malformed configuration fails explicitly without printing secrets; tests cover ordering, gaps/duplicates, checksums, applied-ledger validation, lock release, and failure paths. All six existing migration files are inventoried and checksummed without DDL; MySQL execution is deferred to task 4 and its preconditions. The runner refuses non-local integration targets and never auto-drops or retries.
- **Verification:** Native unit tests, PHP lint, PHPStan Level 10, audit; no database connection in this task.
- **Rollback impact:** This code-only step did not mutate a schema; migrations were applied later under tasks 4 and 6.

### 4. Creating and migrating the approved local schema

- **Status:** Complete — migrations `0001`–`0007` were applied to `shared_web_template_dev` under this task; migration `0008` was applied later under task 7. Application tables were unseeded at this task's completion; core seed version `0001` was applied later under task 7.

- **Preconditions:** The owner authorized local migration after implementation. The loopback endpoint, MySQL 8.4+, empty application tables, canonical collation, non-root schema-scoped account and exact grant preflight were verified before the approved migrations ran. The runner checked `0007`'s fixed fingerprint, table inventory and empty application tables; migration runners were serialized, and any partial DDL remains manual-inspection-only.
- **Files:** Execute `database/migrations/0001`–`0007` through the tested runner after the owner-authorized preconditions pass.
- **Actions:** Provision only the named local schema and a schema-scoped migration account; enter any elevated credential only through a secure prompt, use it only for local provisioning, and never place it in application code. Apply migrations `0001`–`0007` in order. Do not seed.
- **Acceptance:** The migration ledger records all seven checksums and applied states; a second check is a no-op; no other schema is changed; public/private release boundaries remain intact.
- **Verification:** Migrations `0001`–`0007` were applied and recorded on `shared_web_template_dev` under this task; migration `0008` was later applied and checksum-verified under task 7. No application seed was run under this task; core seed version `0001` was later run under task 7. On any future partial DDL or checksum issue, stop for human inspection.
- **Rollback impact:** No automatic rollback or schema drop. Recovery is an explicit, separately approved operation; preserve the local schema for diagnosis.

### 5. Deferring seed repair and unrelated schema reconciliation

- **Status:** Seed-safety implementation was later approved and is recorded as task 7; core seed version `0001` was subsequently run once after verification and separate approval. Demo seed remains unrun. Unrelated schema reconciliation remains deferred.

- **Files:** Future, separately scoped tests and seed code; future model changes use a new migration only after a reviewed data-model decision.
- **Actions:** First add tests that demonstrate current core-seed duplicate/reset behavior. Correct idempotency and required seed coverage in a separate approved slice. Reconcile migration/skill differences before implementing dependent CMS services.
- **Acceptance:** Core seed reruns preserve administrator edits and do not duplicate records. Any schema change uses a new immutable migration and has explicit privacy/retention review.
- **Verification:** Disposable approved test schema with synthetic data only; never use production or real personal/KVKK records.
- **Rollback impact:** Seed source changes can be reverted; applied schema changes require a forward migration, not editing an applied migration.

### 6. Approved MySQL 8.4+ collation conversion

- **Status:** Complete — migration `0007` was applied to `shared_web_template_dev` after its fixed-target, checksum, inventory, emptiness and account-scope preflights passed. The test fixture must not run or record `0007`.
- **Files:** `database/migrations/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql`, `private/src/Database/MigrationRunner.php`, `private/src/Core/Database.php`, `tests/Unit/run.php`, `scripts/scaffold.sh`, `.env.example` only if its DB collation is not already aligned, `docs/decisions/0004-mysql84-utf8mb4-collation.md`, `docs/SPEC.md`, this file, `skills/db-migration-i18n-rbac/SKILL.md`, and `skills/hosting-cron-risky-ops/SKILL.md`.
- **Actions:** Require canonical `utf8mb4_0900_ai_ci`; preserve the fixed local target/root-account restrictions; set the fixed schema default and convert the exact 34 tables from `0001`–`0006` parent-first, including `schema_migrations`, with foreign-key checks disabled only for the conversion. `0007` remains fixed to `shared_web_template_dev`.
- **Acceptance:** `0001`–`0006` remain byte-for-byte unchanged; tests verify canonical collation, exact 34-table source/conversion coverage, parent-first dependencies, and contiguous `0001`–`0007` inventory. Documentation restricts this collation to MySQL 8.4+ and states MariaDB support is unapproved absent a separate decision.
- **Failure policy:** DDL partial failure is manual-inspection-only. Do not retry, roll back, or drop the schema.
- **Verification:** The approved local `0007` application completed on `shared_web_template_dev`. The core-seed fixture has a separate bootstrap path: it reads only the verified empty source schema, omits `0007` from test history, and applies `0008` only to `shared_web_template_seed_test`.
- **Rollback impact:** Source can be revised before execution. After any DDL starts, no automatic rollback; stop for explicit human inspection.

### 7. Approved core-seed safety slice

- **Status:** Implemented and verified. All 20 focused unit tests pass; PHP lint/strict-types, PHPStan Level 10, and `./scripts/audit.sh` pass. The guarded MySQL integration passed on `shared_web_template_seed_test`; that disposable schema was then dropped and its temporary account grant revoked. Migrations `0001`–`0008` and core seed version `0001` are applied on `shared_web_template_dev`; postconditions confirmed the expected defaults and an empty ledger before the run. Demo seed remains unrun.
- **Scope:** Add forward migration `0008` for `core_seed_ledger`; make each core seed version source-checksummed, atomic, serialized, and insert-only; retain one existing `/` menu candidate or fail on ambiguity; add a disposable integration entrypoint. Preserve `0001`–`0007`, `0007`'s fixed-target/hash guard, and `DemoSeeder` opt-in behavior.
- **Files:** `database/migrations/0008_create_core_seed_ledger.sql`, `database/seeds/core_seed.php`, `database/seeds/0001_seed_version.php`, `database/seeds/0001_seed_languages_and_rbac.php`, `database/seeds/0002_seed_settings_menus_and_translations.php`, `tests/Unit/run.php`, `tests/Integration/core-seed.php`, and only directly related seed/migration documentation and inventories.
- **Acceptance:** Unit coverage for the version-scoped checksum and applied-version no-replay, insert-only SQL, and ambiguity rollback. The guarded fixture bootstrap reads structure only from the verified empty `shared_web_template_dev`, copies only ledger rows `0001`–`0006`, and applies the exact `0008` SQL only to the pre-created empty test schema. The MySQL integration entrypoint covers first run, duplicate prevention, administrator edits/removals, retained menu identity/children/translations, and ambiguity; it enforces loopback plus exact schema `shared_web_template_seed_test` and requires exactly `0001`–`0006` plus `0008`, explicitly excluding `0007`.
- **Safety boundary:** Core seed version `0001` was run once on `shared_web_template_dev` after the separately approved integration gate and explicit execution approval. Do not edit or replay applied seed versions; future defaults require an appended version and approval. Do not run `demo_seed.php`. The integration used only loopback `shared_web_template_seed_test` with history `0001`–`0006` plus `0008`, never `0007`; the test schema and temporary test-only grant were removed. Fixture preparation requires an empty source and must not be rerun against the now-seeded development schema.
- **Verification:** `php tests/Unit/run.php` passed all 20 tests; `./scripts/audit.sh` passed shell/PHP lint, PHPStan Level 10 and repository checks; `php tests/Integration/core-seed.php` passed against the disposable MySQL schema. Migration `0008` applied and was checksum-verified; a second migration-runner invocation was a no-op. One core seed execution produced the expected defaults (10 languages, 7 roles, 25 permissions, 36 role-permission links, 7 settings, one menu root, 5 menu translations, 5 translation entries, and one checksum-ledger row). Other application tables remained empty; demo seed was not run.
- **Rollback impact:** Migration `0008` and seed version `0001` are applied to the local development schema; neither has an automatic rollback. Do not edit applied migrations or seed sources or delete seeded defaults. Correct future defaults through an approved forward migration or appended seed version.

## Approval gate

The owner approved this plan, authorized local execution of migrations `0001`–`0007` after all preconditions pass, and explicitly authorized pushing the HTTP core commit `26a6e8b`. The owner later separately authorized applying migration `0008` and, after its verification gate, running core seed version `0001` once on `shared_web_template_dev`; both completed successfully. The owner then explicitly authorized committing and pushing this seed-safety slice as `c41dacf` to `feature/shared-web-core`; the remote head was verified to match and the worktree is clean. Further pushes, deployment, demo seed execution, new seed versions, destructive recovery, and schema deletion still require separate approval and stated preconditions.
