# Decision 0003: Versioned HTTP Core Contract

- **Date:** 2026-12-01
- **Status:** Accepted for Milestone 1; implementation plan approved
- **Scope:** Native PHP request parsing, routing, JSON response envelope, health endpoint, and local smoke testing
- **Owner:** Project owner

## Decision

- Implement `Request`, `Response`, and `Router` in `private/src/Core/`; expose the first API through `public/api.php` at `/api/v1/health`.
- Keep PHP 8.5 as the source compatibility baseline until the actual shared-hosting PHP version is verified. PHP 8.6 may be used for local validation but not for syntax unavailable in 8.5.
- Support JSON and URL-encoded bodies only in this slice. Set the default request body cap to 1 MiB, allow an explicit per-request cap, and read no more than `limit + 1` bytes. Do not treat `Content-Length` as authoritative. Keep empty body distinct from JSON `null`; reject malformed JSON explicitly.
- Use exact method/path routing; return 404 for unknown paths, 405 with `Allow` for a known path with the wrong method, and HEAD as the bodyless equivalent of GET.
- Use the exact `{ ok, data, meta, error }` response shape. Empty object fields (`meta`, `fields`) serialize as `{}`, not `[]`. Return stable error codes and never expose stack traces, SQL, internal paths, or secrets.
- Apply `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, and `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` to API responses.
- Use an API-specific Apache rewrite and provide an equivalent Nginx routing note. Verify host-specific routing before deployment; this decision does not authorize deployment.
- Do not add CORS or HSTS without a named consumer/verified HTTPS domain. Do not let the health endpoint reveal database or infrastructure status.
- Run HTTP smoke checks only against PHP's development server bound to `127.0.0.1`; never use it in production. Do not log detailed exception messages or traces until a secure server-side log destination is established.

For Nginx deployments, route the versioned API path to the same front controller:

```nginx
location = /api/v1 {
    rewrite ^ /api.php?$query_string last;
}

location ^~ /api/v1/ {
    rewrite ^/api/v1/.*$ /api.php?$query_string last;
}
```

This assumes the server's standard PHP-FPM handler executes `public/api.php`; confirm the FastCGI `SCRIPT_FILENAME` and `REQUEST_URI` behavior on the target host.

## Evidence

- `AGENTS.md`, `AGENT_PLAYBOOK.md`, `docs/SPEC.md`, and the PHP backend skill require strict PHP types, versioned APIs, the common JSON envelope, no framework dependency, and the `public/` + `private/` boundary.
- The project has no existing request, response, router, front controller, or test implementation; the approved slice therefore establishes rather than changes an application contract.
- PHP's [supported versions](https://www.php.net/supported-versions.php) lists PHP 8.6 as released on 2026-11-19, while the declared shared-host baseline remains PHP 8.5+.
- PHP documents [`php://input`](https://www.php.net/manual/en/wrappers.php.php) as the raw request-body stream and JSON error handling in its [JSON constants](https://www.php.net/manual/en/json.constants.php).
- PHP documents that its [built-in web server](https://www.php.net/manual/en/features.commandline.webserver.php) is for development/testing and not production.
- HTTP method/status semantics follow [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110.html); JSON representation follows [RFC 8259](https://www.rfc-editor.org/rfc/rfc8259.html).
- The owner approved this HTTP design. The host's Apache/Nginx rewrite capabilities have not been verified.

## Options

- **Accepted:** Dependency-free PHP 8.5-compatible HTTP core, explicit bounded input, stable JSON envelope, minimal health endpoint, and API-only routing.
- **Rejected:** Framework/router packages, unbounded body reads, silent JSON fallbacks, stack-bearing error responses, database-dependent health checks, and premature CORS/HSTS configuration.

## Consequences

- The 1 MiB cap is an initial application default; host `post_max_size` and the future media-upload policy must be aligned separately.
- Multipart uploads, authentication, sessions, CSRF, rate limiting, database access, and real operational logging remain separate slices.
- API routing needs an Apache rewrite rule or equivalent Nginx configuration; no real hosting environment has been tested.
- Native test scripts add no third-party dependency.

## Revalidation Trigger

Revisit this decision if the minimum supported PHP version changes, an API consumer requires CORS, the deployment host's routing behavior differs, payload classes exceed the cap, or a secure logging destination is approved.
