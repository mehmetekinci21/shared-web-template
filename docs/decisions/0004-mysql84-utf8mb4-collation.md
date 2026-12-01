# Decision 0004: MySQL 8.4+ Canonical UTF-8 Collation

- **Date:** 2026-12-01
- **Status:** Accepted
- **Scope:** Database default and table collation for the approved local schema `shared_web_template_dev`
- **Owner:** Project owner

## Decision

- Use `utf8mb4_0900_ai_ci` as the canonical collation and require MySQL 8.4+ for this selected collation. MariaDB compatibility is not approved unless a separate decision explicitly specifies it.
- Supersede only any prior collation guidance associated with Decision 0002; all other target, credential, immutability, seed, and manual-inspection policies in Decision 0002 remain unchanged.
- Preserve migration files `0001`–`0006` byte-for-byte. Add the forward-only migration `0007_convert_collation_to_utf8mb4_0900_ai_ci.sql` to change only the default of the fixed approved schema `shared_web_template_dev` and convert all 34 tables declared by `0001`–`0006`, including `schema_migrations`.
- Convert tables parent-first with `FOREIGN_KEY_CHECKS` disabled for the conversion and re-enabled at its end. No unrelated schema or seed changes are in scope.
- Require the selected collation in PHP database configuration and use it for the fresh migration ledger and scaffolded configuration. Preserve the existing local-target and non-root restrictions.
- Treat any partial DDL failure as manual-inspection-only. Do not retry, drop the schema, or claim the operation rolled back. The owner authorized local migration execution after all preconditions pass; the current account's out-of-scope grant blocks DDL until corrected.

## Evidence

- The project selects the `shared-web` profile and the local migration target `shared_web_template_dev`.
- Migrations `0001`–`0006` define the current 34-table schema using the prior collation; changing those files would violate their immutability contract.
- MySQL DDL can partially apply and implicitly commit. The conversion therefore uses a separate forward migration and requires operator inspection after any failure.
- The migration connection rejects MariaDB/versions below 8.4 and any grant set beyond the exact required privileges on the fixed schema. The runner fingerprints `0007`, then immediately verifies the exact 34-table inventory and that all application tables (excluding the migration ledger) are empty. Operators must quiesce all non-runner writers throughout this window; the advisory lock serializes migration runners but does not stop application connections.
- `utf8mb4_0900_ai_ci` is the project-selected MySQL 8.4+ collation; MariaDB compatibility has not been approved.
- The owner authorized the local migration operation after implementation and preflight; no migration has run because the account is not yet scoped exclusively to the approved schema.
- A read-only DB-client check reported MySQL 8.4.13, an empty target schema with the canonical default collation, but the active session was root with global grants and did not establish a loopback endpoint. The project-configured account was not rechecked in this session; neither connection is accepted for DDL.

## Options

- **Accepted:** Keep `0001`–`0006` immutable and convert the fixed local schema plus all 34 tables in a parent-first `0007`.
- **Rejected:** Editing prior migrations, converting unspecified schemas, changing seed data, automatic retry/rollback/drop after partial DDL, or claiming MariaDB compatibility without a separate decision.

## Consequences

- Fresh and existing local schemas reach the same selected collation after the ordered migrations complete.
- This conversion is approved only for the verified empty local schema. Collation changes can alter case/accent-sensitive uniqueness and ordering; populated schemas require separate data/uniqueness analysis and approval.
- `0007` remains unapplied until the owner-authorized local migration preconditions pass; the current out-of-scope account grant blocks execution.
- On partial failure, stop for manual inspection; do not retry or drop the schema.
- The target server must provide MySQL 8.4 or newer for this migration and collation.

## Revalidation Trigger

Revisit this decision if the database target changes, MariaDB compatibility is needed, or the canonical collation must change.

## Subsequent Status Update

- On 2026-12-01, migration `0007` was applied to the approved local `shared_web_template_dev` schema after its fixed-target, checksum, inventory, collation, emptiness and grant preflights passed. The original migration and this decision's fixed-target/hash controls were not changed.
- Migration `0008` and core seed version `0001` were applied later under separate approvals, as recorded in `docs/TASKS.md`; the demo seed remains unrun.
