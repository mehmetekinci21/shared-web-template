# Decision 0002: Local Database Migration and Seed Policy

- **Date:** 2026-12-01
- **Status:** Accepted for Milestone 1; implementation plan approval pending
- **Scope:** Local development database setup, migration execution, seed safety, and future schema reconciliation
- **Owner:** Project owner

## Decision

- The initial database integration target is a **new, empty, local-only** schema named `shared_web_template_dev`. If the name already exists, contains objects/data, or cannot be proven local, stop without modifying it.
- Build and test the PDO connection and migration runner before connecting to MySQL. After the plan is approved, apply only the existing ordered migrations `0001`–`0006` to the confirmed new schema. Do not connect to remote, staging, or production databases.
- Keep migration files `0001`–`0006` immutable. Resolve differences between their schema and the `skills/` contracts before dependent CMS services are implemented; use a separately reviewed, forward-only migration (`0007` or later) if alignment requires schema changes.
- Do not run `core_seed.php` until tests prove it is idempotent and preserves administrator customizations. Correct seed behavior in a separate test-first slice. Do not run `demo_seed.php` by default.
- Never use a database root account for application runtime. Provisioning, migration, and runtime access must be separated and scoped to the approved schema; runtime access is deferred until application queries exist.
- Do not assume migrations are transactional: on partial DDL failure, stop and require explicit inspection. Do not automatically retry, roll back, or drop the schema.
- Keep credentials out of source, command-line arguments, logs, release artifacts, and Git. Use process-level environment or untracked local configuration; no dotenv/runtime dependency is approved.

## Evidence

- `AGENTS.md` and `docs/decisions/0001-canonical-source-layout.md` select `shared-web`, `public/` + `private/`, PDO prepared statements, immutable migrations, and secret exclusion.
- `docs/SPEC.md` defines the approved generic CMS foundation and local-only database scope.
- The six existing migration files form the current schema source but differ from some page, content, form, legal-version, and privacy contracts in `skills/`.
- The existing core seed can overwrite selected values and menu state on rerun; it must not be used as an idempotency proof or bootstrap step until tested and corrected.
- MySQL DDL may leave partial schema state after a failure; the migration runner must not present a false rollback or success.
- The owner confirmed `shared_web_template_dev` as a new/empty local-only target. No database connection or mutation has yet occurred.

## Options

- **Accepted:** Preserve `0001`–`0006`; test the runner first; apply them only to the approved new local schema; defer seed execution until a separate idempotency fix and tests.
- **Rejected:** Editing existing migrations in place, applying to an unspecified/existing database, automatically dropping or retrying after partial DDL, running the current core seed, using root in application code, or embedding credentials in project files.

## Consequences

- The first database slice may establish only the schema; seeded application data follows after the seed contract is safe.
- Schema/skill mismatches remain a documented blocker for dependent CMS services until resolved by a separate model decision and, if needed, a new forward migration.
- Any partial migration failure requires explicit human inspection before the runner is invoked again.
- No personal/KVKK records or production data may be used for local integration verification.
- Exact provisioning and migration account grants, and the local host/socket, must be specified in the approved implementation plan. The runtime account is deferred.

## Revalidation Trigger

Revisit this decision if the local-only target changes, the project adopts a different database profile, the model contracts are revised, or a migration must handle real/personal data.
