# Decision 0005: Core Seed Safety and Disposable MySQL Fixture

- **Date:** 2026-12-01
- **Status:** Accepted
- **Scope:** Core seed versioning, administrator-data preservation, root-menu ownership, and a disposable MySQL integration fixture
- **Owner:** Project owner

## Decision

- Core seed defaults are insert-only. Existing language, role, permission, setting, role-permission, menu, menu-translation, and translation-entry records are not overwritten. A successful seed version is recorded in `core_seed_ledger`; later calls skip that version so intentionally removed defaults are not recreated by rerunning it.
- Each seed version checksum covers its version identifier, implementation class, ordered source-file names, and raw file contents. Applied version registry entries and implementation sources, and the runner behavior that interprets them, are immutable. Future versions are appended and do not enter earlier checksums. Applied steps are never replayed; changes to defaults require a new version with additive behavior.
- Menu policy is **preserve-or-insert**: retain the single existing `/` root candidate, its identity, children and translations; insert a root only when none exists; fail closed without deleting data when multiple candidates make ownership ambiguous. Existing translation labels are never updated.
- Seed versions run under a dedicated MySQL advisory lock and one transaction. Failures, rollback failures and unconfirmed lock release are surfaced.
- `shared_web_template_seed_test` is a separately parent-provisioned disposable schema. Its fixture bootstrap requires loopback and an exact source/target pair. It verifies `shared_web_template_dev` has the expected applied `0001`–`0007` history, fixed `0007` fingerprint, exact table inventory and no application rows. It copies table definitions only, carries migration-ledger rows `0001`–`0006` only, and applies the exact `0008` SQL only in the test schema. The fixture history is exactly `0001`–`0006` plus `0008`; `0007` is explicitly absent.
- The fixture bootstrap never creates or drops a schema and never writes to `shared_web_template_dev`. It refuses pre-existing target objects/data. A partial DDL failure leaves test-schema objects for inspection; the helper does not clean or retry. Credentials remain in the process environment.
- Migrations `0001`–`0007` remain immutable; `0007`'s fixed-target/hash guard is not broadened. Migration `0008` was pending on `shared_web_template_dev` when this decision was accepted and was later applied under task 7. At decision acceptance no core or demo seed had run. `DemoSeeder` remains opt-in.
- The MySQL integration test is a separate verification gate, excluded from the general audit, and may run only against the exact parent-provisioned disposable schema.

## Evidence and Rationale

- Natural-key updates and root-menu deletion/recreation can erase administrator edits, children, labels or intentionally removed defaults.
- A per-version ledger and source checksum distinguish a successful application from a changed seed implementation without replaying prior default steps.
- The approved `0007` migration names and guards only `shared_web_template_dev`; applying it to the disposable schema would violate its fixed-target contract. The fixture therefore copies source table structure without executing `0007` and records only the explicitly selected test history.
- Integration assertions use synthetic administrator edits and removals, never real or personal data.
- The no-migration statements in earlier accepted Decisions 0002 and 0004 record their state at approval time. They remain unchanged as historical decisions; the later applied status is recorded in the current task plan and this decision.

## Consequences

- Run `scripts/prepare-core-seed-test.php` only after the parent has provisioned the exact empty test schema and configured loopback credentials in the process environment. Set `DB_NAME` to the source for fixture preparation; set it to the exact test schema for the guarded integration entrypoint.
- The source schema must remain empty of application data until fixture preparation. A failed/partial fixture must be inspected manually; no automatic drop/reset is allowed.
- The migration runner's approved-target guard is unchanged. The fixture bootstrap is not a general migration mechanism and does not permit migration `0007` on arbitrary schemas.
- Seed execution remains separately approval-gated even after the integration test passes.

## Revalidation Trigger

Revisit this decision if seed defaults, version-checksum boundaries, runner protocol, root-menu ownership policy, the test schema, or migration-target policy changes.

## Subsequent Verification and Execution Status

- The disposable MySQL integration passed using synthetic administrator edits; its test schema and temporary schema-scoped grant were removed afterward.
- Migration `0008` was separately approved, applied and checksum-verified on `shared_web_template_dev`; a subsequent migration-runner invocation was a no-op.
- Core seed version `0001` was separately approved and run once after the test gates passed. Expected default rows and the version checksum ledger were verified. The demo seed remains unrun.
- Fixture preparation requires empty application tables in the source schema; because the approved core seed has now populated defaults, do not rerun the fixture helper against the current development schema.
