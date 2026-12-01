# Shared Web Template - Agent Rules

- Canonical repository: https://github.com/mehmetekinci21/shared-web-template.git
- Stack profile: `shared-web`
- Start with `README.md`, then follow the file-selection and reading order in `AGENT_PLAYBOOK.md`.
- The accepted source layout is recorded in `docs/decisions/0001-canonical-source-layout.md`.
- Runtime: PHP 8.5+, MySQL 8.4+, semantic HTML5, modern CSS, Vanilla JavaScript ES2026+, Light DOM Web Components.
- Every PHP file begins with `declare(strict_types=1);`.
- Use PDO prepared statements. Never concatenate untrusted SQL values.
- Keep `public/` browser-accessible and `private/` outside direct web access.
- Use only native browser APIs and the project-wide esbuild binary. Do not add frameworks or project Node dependencies.
- Migrations are immutable, ordered, and checksum tracked. Migration `0007` targets only the fixed local schema `shared_web_template_dev`; do not apply it to a derived project's schema.
- Migration `0008` adds the versioned core-seed checksum ledger; it does not broaden migration `0007`'s fixed-target guard.
- Migrations `0001`–`0008` are applied to the local `shared_web_template_dev`; core seed version `0001` was run once after its test gate and separate approval. The demo seed has not run. The disposable fixture was prepared and tested before core seeding, then its schema and temporary grant were removed. Because fixture preparation requires an empty source, do not rerun it against the now-seeded development schema.
- Core seed data must be idempotent and preserve administrator customizations. Applied seed versions and their sources are immutable and must not be replayed to apply changes; future versions require focused unit and disposable integration tests plus separate approval. The MySQL integration gate is restricted to loopback and exact schema `shared_web_template_seed_test`; never run it against `shared_web_template_dev`. Do not run `demo_seed.php` by default.
- Preserve TR, EN, KU-KMR, KU-ZZA, KU-CKB and LTR/RTL behavior.
- Keep API responses in the `{ ok, data, meta, error }` contract.
- Never commit `.env`, credentials, API keys, private uploads, logs, backups or real KVKK data.
- Do not commit, push, deploy, or run remote migrations unless the user explicitly authorizes that operation.
