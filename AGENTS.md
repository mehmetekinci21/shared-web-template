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
- Core seed data must be idempotent and preserve administrator customizations. Do not execute `core_seed.php` until focused tests prove both properties and execution is separately approved; do not run `demo_seed.php` by default.
- Preserve TR, EN, KU-KMR, KU-ZZA, KU-CKB and LTR/RTL behavior.
- Keep API responses in the `{ ok, data, meta, error }` contract.
- Never commit `.env`, credentials, API keys, private uploads, logs, backups or real KVKK data.
- Do not commit, push, deploy, or run remote migrations unless the user explicitly authorizes that operation.
