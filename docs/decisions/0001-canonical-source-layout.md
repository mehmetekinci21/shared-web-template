# Decision 0001: Canonical Source Layout

- **Date:** 2026-12-01
- **Status:** Accepted
- **Scope:** Repository source layout, scaffold paths, release packaging, and agent documentation
- **Owner:** Project owner

## Decision

Use the shared-hosting `public/` and `private/` layout as the canonical runtime source layout:

- `public/` contains browser-accessible PHP entrypoints, frontend assets, and explicitly public uploads.
- `private/` contains PHP application code, locales, templates, cron entrypoints, private uploads, and mutable runtime storage.
- `database/` remains the canonical source location for ordered migrations and seeds. Release packaging copies it to `release/private/database/`.
- `config/` contains non-secret project metadata/configuration. Runtime secrets are supplied through deployment environment configuration and are never packaged from `.env`.
- `skills/`, `docs/`, `scripts/`, and `tests/` remain repository-level authoring, guidance, automation, and verification areas.
- `release/<html_public|public_html>/` and `release/private/` are generated deployment outputs, not source directories.
- The scaffold's local esbuild location is `bin/esbuild`; the binary is not committed.

## Evidence

- The project declares the `shared-web` profile and requires a browser-accessible `public/` with `private/` outside direct web access in `AGENTS.md`.
- `scripts/scaffold.sh` creates `public/`, `private/src/`, `private/locales/`, `private/storage/`, and `private/uploads/`.
- `scripts/build.sh` already produces `release/<target-public-dir>/` and `release/private/`.
- `docs/architecture/07-build-public-private-phpstan10-agents-and-sh.md` defines this deployment boundary and places migrations/seeds in the private release.
- The user selected this layout on 2026-12-01 after the competing `backend/` + `frontend/` proposal was surfaced.

## Options

- **Accepted:** `public/` + `private/` runtime layout with repository-level `database/` source packaged under private release.
- **Rejected:** `backend/` + `frontend/` as canonical source roots. That layout conflicts with the selected hosting boundary and the existing scaffold/build scripts.

## Consequences

- `backend/` and `frontend/` must not be used as parallel source roots.
- Database migrations and seed files remain editable at `database/`; release builds must include them under `release/private/database/`.
- Documentation, scaffold output, PHPStan paths, audit checks, and build packaging must use these same locations.
- A future move to a different source layout requires a superseding decision and coordinated changes to the deployment/build contract.

## Revalidation Trigger

Revisit this decision only if the product drops shared hosting or the runtime/build architecture changes enough that `public/` and `private/` no longer represent the deployment boundary.
