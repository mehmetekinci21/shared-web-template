# Milestone 1 — Implementation Plan

- **Status:** Approved — HTTP core pushed; PDO/migration runner implemented and verified without database access; no migration or seed run
- **Date:** 2026-12-01
- **Specification:** `docs/SPEC.md`
- **Accepted decisions:** `docs/decisions/0001-canonical-source-layout.md`, `docs/decisions/0002-local-db-migration-and-seed-policy.md`, `docs/decisions/0003-http-core-contract.md`, `docs/decisions/0004-mysql84-utf8mb4-collation.md`
- **Current baseline:** `0977e78` (`feat: establish canonical source layout and agent repository access guidelines`) is on `main`; approved planning records are committed as `e6d9729` on `feature/shared-web-core`.
- **Target local schema:** `shared_web_template_dev` — owner confirmed new/empty and local-only; if it exists or cannot be verified empty, stop.

## Plan constraints

- Keep the selected `shared-web` profile and `public/` + `private/` boundary.
- Work in small, independently testable slices; no new runtime, framework, or test dependencies.
- No remote/staging/production DB, push, deploy, real personal/KVKK data, or secret in source/logs/arguments.
- Never edit existing migrations `0001`–`0006`; schema reconciliation uses a separately approved forward migration.
- Do not run `core_seed.php` until focused tests prove idempotency and administrator customization preservation. Do not run `demo_seed.php`.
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

### 3. Implementing PDO configuration and the migration runner without DB access

- **Status:** Implemented and locally verified; no database connection or DDL was attempted.
- **Files:** `private/src/Core/Database.php`, `private/src/Database/MigrationRunner.php`, `scripts/migrate.php`, and focused tests under `tests/Unit/`.
- **Actions:** Use PHP process environment with existing `DB_*` names, PDO MySQL strict settings, ordered migration discovery, raw-file SHA-256, ledger validation, advisory lock release in `finally`, and explicit failure on partial DDL. Keep `Pdo\Mysql::ATTR_MULTI_STATEMENTS` disabled for runtime connections; enable it only on the separate migration connection used for trusted repository migration files. Do not write a generic semicolon splitter. Keep provisioning, migration, and future runtime credentials separate. Add no `.env` loader or package in this slice.
- **Acceptance:** Missing/malformed configuration fails explicitly without printing secrets; tests cover ordering, gaps/duplicates, checksums, applied-ledger validation, lock release, and failure paths. All six existing migration files are inventoried and checksummed without DDL; MySQL execution is deferred to task 4 and its preconditions. The runner refuses non-local integration targets and never auto-drops or retries.
- **Verification:** Native unit tests, PHP lint, PHPStan Level 10, audit; no database connection in this task.
- **Rollback impact:** Revert code only; no migration has run.

### 4. Creating and migrating the approved local schema

- **Preconditions:** The owner authorized the local migration after implementation. The endpoint must be loopback; `shared_web_template_dev` must be MySQL 8.4+, empty, and use the canonical collation; the migration account must be non-root, scoped only to this schema, and have only the required scoped `CREATE`, `ALTER`, `SELECT`, `INSERT`, and `REFERENCES` privileges. The migration connection now checks server version and exact grants; the runner checks `0007`'s approved fingerprint, exact table inventory, and empty application tables immediately before conversion. Quiesce application and other writers for the entire check-and-convert window; `GET_LOCK` serializes migration runners only. The project-configured account previously failed the scope preflight. The available DB-client session is root with global grants and is not acceptable; it also did not establish a loopback endpoint. Do not use any credential previously pasted into chat. If any precondition fails, stop without DDL.
- **Files:** Execute `database/migrations/0001`–`0007` through the tested runner after the owner-authorized preconditions pass.
- **Actions:** Provision only the named local schema and a schema-scoped migration account; enter any elevated credential only through a secure prompt, use it only for local provisioning, and never place it in application code. Apply migrations `0001`–`0007` in order. Do not seed.
- **Acceptance:** The migration ledger records all seven checksums and applied states; a second check is a no-op; no other schema is changed; public/private release boundaries remain intact.
- **Verification:** MySQL 8.4+ integration check and read-only schema/ledger verification after the account is scoped only to the target schema. On any partial DDL or checksum issue, stop for human inspection.
- **Rollback impact:** No automatic rollback or schema drop. Recovery is an explicit, separately approved operation; preserve the local schema for diagnosis.

### 5. Deferring seed repair and unrelated schema reconciliation

- **Files:** Future, separately scoped tests and seed code; future model changes use a new migration only after a reviewed data-model decision.
- **Actions:** First add tests that demonstrate current core-seed duplicate/reset behavior. Correct idempotency and required seed coverage in a separate approved slice. Reconcile migration/skill differences before implementing dependent CMS services.
- **Acceptance:** Core seed reruns preserve administrator edits and do not duplicate records. Any schema change uses a new immutable migration and has explicit privacy/retention review.
- **Verification:** Disposable approved test schema with synthetic data only; never use production or real personal/KVKK records.
- **Rollback impact:** Seed source changes can be reverted; applied schema changes require a forward migration, not editing an applied migration.

### 6. Approved MySQL 8.4+ collation conversion

- **Status:** Implemented and locally tested; migration `0007` has not been run because the project-configured account failed the scope preflight and the available DB-client session is root with global grants.
- **Files:** `database/migrations/0007_convert_collation_to_utf8mb4_0900_ai_ci.sql`, `private/src/Database/MigrationRunner.php`, `private/src/Core/Database.php`, `tests/Unit/run.php`, `scripts/scaffold.sh`, `.env.example` only if its DB collation is not already aligned, `docs/decisions/0004-mysql84-utf8mb4-collation.md`, `docs/SPEC.md`, this file, `skills/db-migration-i18n-rbac/SKILL.md`, and `skills/hosting-cron-risky-ops/SKILL.md`.
- **Actions:** Require canonical `utf8mb4_0900_ai_ci`; preserve the fixed local target/root-account restrictions; set the fixed schema default and convert the exact 34 tables from `0001`–`0006` parent-first, including `schema_migrations`, with foreign-key checks disabled only for the conversion.
- **Acceptance:** `0001`–`0006` remain byte-for-byte unchanged; tests verify canonical collation, exact 34-table source/conversion coverage, parent-first dependencies, and contiguous `0001`–`0007` inventory. Documentation restricts this collation to MySQL 8.4+ and states MariaDB support is unapproved absent a separate decision.
- **Failure policy:** DDL partial failure is manual-inspection-only. Do not retry, roll back, or drop the schema. No database access, `scripts/migrate.php`, or database DDL is part of this implementation.
- **Verification:** Focused local unit tests, PHP lint, PHPStan Level 10, and repository audit; no MySQL integration is claimed until the account scope is corrected and the approved local migration is executed.
- **Rollback impact:** Source can be revised before execution. After any DDL starts, no automatic rollback; stop for explicit human inspection.

## Approval gate

The owner approved this plan, authorized local execution of migrations `0001`–`0007` after all preconditions pass, and explicitly authorized pushing only the HTTP core commit `26a6e8b`. The current out-of-scope migration-account grant blocks DDL. Further pushes, deployment, seed execution, destructive recovery, and schema deletion still require separate approval and stated preconditions.
