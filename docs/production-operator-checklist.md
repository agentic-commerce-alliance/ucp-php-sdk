# Production Operator Checklist

Use this checklist before a production-ready or open-source release, and before enabling the SDK in a live integration.

The checklist is evergreen. Version-specific caveats still belong in the GitHub Release for the tag being prepared.

## Runtime Configuration

- Decide on `security.platform_policy`. `listed` (the default) admits only the platform profile hosts in `security.allowed_profile_hosts`. `all` admits any platform with a discoverable profile whose signature then verifies, which is the UCP specification's default; `security.allowed_profile_hosts` then names the pre-approved platforms that skip discovery and its budget.
- Under `all`, size the `discovery.budget` for the deployment: the global fetches per window bound the outbound requests a wave of unknown platforms can cause, the backoff keeps a failing profile URL from being retried on every request, and `discovery.platform_profile_cache_max_entries` bounds how many profiles are kept. The window is shared by every caller and tenant, so list the platforms the business depends on in `security.allowed_profile_hosts`; they are never deferred. Run `ucp:storage:cleanup` as usual; it also purges old discovery windows and expired backoffs. Under `listed` the `discovery` settings do nothing.
- Configure `security.allowed_agent_domains` with the agent domains allowed to publish platform profiles and to frame browser-facing surfaces. An entry is either a domain such as `agent.example`, which also covers its subdomains and admits https only, or a full origin such as `https://agent.example:8443` when a scheme and port must be pinned exactly. A bare domain does not cover a non-default port, and `localhost`, `127.0.0.1` and `::1` may additionally be framed over http for local development. An entry the SDK cannot act on fails container compilation rather than being skipped, so a typo is reported where it was made.
- Configure `transport.allowed_embedded_origins` only when the sites that read the embedded cart and checkout pages through CORS are not your agent domains. When it is set, the embedded pages and their preflight check the browser's `Origin` against it instead of `security.allowed_agent_domains`, so those sites are not trusted to publish platform profiles; list every origin that reads the pages, agent domains included. The same list goes into the pages' `Content-Security-Policy: frame-ancestors` unless `transport.embedded_frame_ancestors` is set. Entries follow the same rules as `security.allowed_agent_domains`. Left empty, `security.allowed_agent_domains` decides; to allow no embedder at all, leave the `embedded` transport off.
- Configure `transport.embedded_frame_ancestors` when the host that frames the embedded checkout is not one of the origins above. A browser sends no `Origin` when it loads a page into an iframe, so framing is governed by the `frame-ancestors` CSP alone, which then lists these origins next to `'self'` instead of the CORS origins. An entry is a full origin such as `https://host.example:8443`, or a host or `*.domain` pattern, which is allowed over https only.
- Configure `transport.embedded_delegations` with the delegations your embedded pages actually handle (for example `window.open`). Discovery publishes them as the embedded service's `config.delegate`; listing one your page does not implement tells hosts to rely on a message it never sends.
- Register an `EmbeddedPageAuthenticatorInterface` that validates your `ec_auth` token before serving embedded pages that show a cart or checkout; without one, `EmbeddedPage::read()` answers `403 access_denied`.
- Use `security.signature_policy: strict` for production unless the release notes explicitly document a temporary exception.
- Provision a signing key with `ucp:signing-keys:generate` before serving traffic. Without one the profile publishes an empty `keys` list and discovery still succeeds, so the deployment looks healthy while no platform can verify anything it sends; the SDK logs a warning on the first profile build when `security.signature_policy` is not `off`. The SDK never generates a key on demand -- a key that appears by itself is a key nobody decided to trust.
- Keep `discovery.development_mode` disabled outside local development.
- Enable non-REST transports only when the adopter has configured and tested them for that deployment.
- For MCP, provide an explicit `transport.endpoints.mcp` value. The shared SDK publishes metadata only and does not provide a default `/ucp/mcp` runtime endpoint.
- Set `protocol.primary_version` (and `protocol.enabled_versions`, if you narrow them) to protocol versions this release ships schemas for. It is validated when the container is built, so a typo fails at deploy time rather than on the first validated request.
- Set `storage.dsn` (or `storage.connection_service`). The default is an in-memory SQLite database, which is not fit for a deployment.
- Set `storage.encryption_secret`, or make sure `%kernel.secret%` (`APP_SECRET`) is a real per-installation secret: the SDK falls back to it when `storage.encryption_secret` is unset, and refuses to encrypt when both are empty.

## Mutating Requests And Idempotency

- Require `Idempotency-Key` for production mutating routes unless a specific operation is documented as safe to retry without replay protection.
- Treat missing idempotency on cart, checkout, tokenization, payment, or order mutation traffic as an integration defect.
- Note that idempotency is decided by the **operation**, not the HTTP method. `search_catalog`, `lookup_catalog` and `get_product` are served over `POST` but are reads, and upstream attaches the `Idempotency-Key` parameter to the cart and checkout create/update/cancel operations only — so those three do not require one even with `idempotency.required: true`.
- Confirm the configured idempotency TTL is long enough for the longest expected client retry window.
- Confirm stored idempotent response bodies fit within `idempotency.max_stored_response_bytes`.
- Do not rotate `storage.encryption_secret` for the default DBAL storage adapter without migrating or purging encrypted idempotency response rows.

## Storage And Cleanup

- Bootstrap the default DBAL schema (`bin/console ucp:storage:bootstrap`) during install, update, deployment, or startup before using the default repositories.
- Schedule regular cleanup with:

```bash
docker compose run --rm php php bin/console ucp:storage:cleanup
```

- Confirm cleanup covers expired OAuth state, idempotency rows, negotiation sessions, cached platform profiles, signature replay nonces, and retired signing keys beyond the configured retention window.
- Confirm `storage.encryption_secret` rotation impact before rotating it in deployments that use default encrypted DBAL storage. Rotating it without migration invalidates encrypted signing-key PEMs, OAuth refresh tokens and idempotency response rows.

## Signing Keys

- Generate at least one active signing key before publishing live discovery documents or sending live webhooks.
- Document the key owner, tenant scope if any, creation date, and planned retirement date.
- Rotate keys deliberately: add a new active key, publish it, wait for consumers to refresh discovery, then retire old keys after the overlap window.
- Retain retired keys only for the verification window required by consumers, then rely on cleanup to purge old retired keys.
- Confirm key generation, listing, and public-key output commands work in the deployment environment.

## Webhook Publishing

- Allowlist webhook target hosts at the integration or platform layer before enabling outbound order webhooks.
- Reject unsafe webhook targets, including non-HTTP(S) schemes, userinfo URLs, blocked metadata hosts, private address ranges, and unexpected ports.
- Confirm webhook payloads fit within configured request body limits before dispatch.
- Confirm webhook response bodies are capped through the configured webhook response limit.
- Treat `408`, `425`, `429`, and `5xx` responses as retryable unless the host integration documents a stricter policy.
- Confirm webhook dispatch uses the correct active signing key for the tenant or deployment.

## AP2 Mandates

- AP2 runs only when the host registers a `Provider\Extension\CheckoutAp2KeysInterface` service. The bundle then wires `Ap2MandateModule`, which signs `ap2.merchant_authorization` on checkout responses and verifies the SD-JWT checkout mandate, its key binding, and the business's own authorization before `complete_checkout`. See [security-model.md](security-model.md#ap2-mandates).
- Make sure `signingKey()` returns the tenant's active key and `businessKeys()` includes retired keys still in their grace period, or mandates signed against a recently rotated key stop verifying.
- Set `security.ap2_enabled: true` as well. AP2 is opt-in: without the flag the profile does not advertise `ap2_mandate` and the module neither signs nor verifies, even when the keys provider exists.
- The payment mandate at `payment.instruments[*].credential.token` is not verified by the SDK. Leave it to the payment handler or PSP, or register a `Provider\Extension\PaymentMandateVerifierInterface`.
- The bundle does not check the key binding `aud`. Define `Ap2MandateModule` yourself with an audience if your deployment needs it.
- The SDK does not resolve trust anchors for mandate issuers. Document AP2 trust decisions in the platform-specific package.

## Alpha And Release Caveats

- Before tagging a pre-`1.0` release, list remaining alpha caveats in the GitHub Release notes.
- Call out any unresolved production-readiness blockers, unsupported transports, storage limitations, schema coverage boundaries, or temporary compatibility shims.
- Keep those caveats in the GitHub Release for the tag instead of adding version-specific repo files.

## Release Gate Evidence

Before tagging, make sure the release has evidence for:

- profile JSON round-trip signature verification
- SSRF and production allowlist behavior proving unsigned requests cannot fetch arbitrary profiles
- MySQL and Postgres DBAL schema smoke coverage, or explicit documentation that the default adapter is SQLite-only
- duplicate idempotency claim and concurrency behavior for mutating routes
- strict-mode behavior for public well-known discovery endpoints
- request and response validation, or explicit no-schema decisions, for every UCP operation exposed through REST and A2A
- embedded origin matching for both allow-list forms: a domain with its subdomains, and a full origin with its scheme and port pinned, against `transport.allowed_embedded_origins` when it is set and `security.allowed_agent_domains` otherwise
- REST malformed JSON and scalar JSON handling
- full QA and Composer metadata validation as described in [release-process.md](release-process.md)
