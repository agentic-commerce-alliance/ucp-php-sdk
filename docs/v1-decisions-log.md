# UCP PHP SDK v1 — Decisions Log

Companion to [v1-architecture-and-rework-plan.md](v1-architecture-and-rework-plan.md). Every
deviation from the plan, and every choice the plan left open, is recorded here with its reason.
Newest entries go at the bottom of each section.

## Process

| # | Decision | Reason |
|---|---|---|
| P1 | Integration branch is `v1` on `agentic-commerce-alliance/ucp-php-sdk`, cut from `origin/main` at `542f7b5` (0.0.10). Each handoff lands as its own PR into `v1` and is merged by the coordinating agent once CI is green and the change is verified. | Agreed with the maintainer before work started. |
| P2 | Phase 2 (`SwagAgenticCommerce` on v1) is in scope and runs after the SDK waves. | Agreed with the maintainer. |
| P3 | `shopware/ucp-conformance-agent` changes go through their own PRs, merged and released by the coordinating agent so the SDK pins a real tag. | Agreed with the maintainer. |
| P4 | Where the plan conflicts with the pinned spec or with the real behaviour of upstream tools, the spec and the tools win; the deviation is logged here. | Agreed with the maintainer. |

## Verified plan assumptions

| # | Assumption | Result |
|---|---|---|
| V1 | `ucp-schema resolve --bundle` exists | Confirmed in the upstream README (`ucp-schema` v2.0.0): `resolve <schema> --request\|--response --op <op> --bundle`, and `validate <payload> --op <op> --schema-local-base <dir>`. |
| V2 | `ucp-conformance` supports `--spec-version`, `--ca-bundle`, grading and `supported_versions` | Confirmed in `shopware/ucp-conformance-agent@eb6143a` (`__main__.py`, `verdicts.py`, `journeys.py`). Latest tag is `v0.1.0`. |

## Architecture

| # | Decision | Reason |
|---|---|---|
| A1 | v1 is a ground-up replacement, not a parallel namespace. H01 removes the 0.0.x runtime sources from `packages/*/src` and the examples; later handoffs port hardened logic (RFC 9421, SSRF guard, AEAD encryptor, DBAL repositories) from `main` via `git show main:<path>` instead of rewriting it from memory. | Two models side by side would double the dead-code, complexity and public-API surfaces and invite adapters to use the old one. Porting keeps the fixes that external oracles forced (DER vs `r\|\|s`, covered-component base, optional `expires`). |
| A2 | `packages/core` keeps zero Composer runtime packages. Logging goes through `Ucp\Sdk\Service\DiagnosticLoggerInterface` with a PSR-3 bridge in the bundle. | The plan itself recommends it; it preserves the property `CoreComposerDependencySurfaceTest` enforces (#130). |
| A3 | While `v1` is pre-1.0, the Roave BC check against the target branch is informational, not blocking. It becomes blocking against `1.x` once `1.0.0` is tagged. | Every v1 PR breaks the 0.0.x API by design; a blocking check would only teach reviewers to ignore it. |
| A4 | Response signing carries no `;req` component by default; `bindToRequest` is an opt-in. | RFC 9421 does not require it and the UCP profile does not ask for it; the plan and 0.0.x always bound it, which a verifier that does not rebuild the request side cannot check. |
| A5 | `Security/SignatureNonceStoreInterface::consume(scope, keyId, nonce, expiresAt): bool` is the replay storage contract, and a nonce is consumed only when the signature carries a `nonce` parameter (#220). | H03 ships the policy as a plain service; the repository implementations land with H05. |
| A6 | A `Signature-Input` tag other than none or `web-bot-auth` yields `signature_missing`, not `signature_invalid`; `InvalidKeyMaterialException` is an `internal_error` (500). | The verifier does not handle that tag, so no signature was presented to it; bad key material is a deployment fault, not a peer fault. |
| A7 | Web Bot Auth draft appendix A.2.2 is pinned as rejected. Its signature is genuine only over the unquoted dictionary value, which contradicts RFC 9421 section 2.1.2 and the draft's own printed base. | P4: the RFC wins. `WebBotAuthDraftVectorsTest` proves it with libsodium. |
| A8 | RFC 9530 section 2's `sha-256` example digest does not match the body it is printed next to; the tests use computed and independently produced digests. | Verified with an independent SHA-256 of the exact bytes. |
| A9 | `JcsCanonicalizer` sorts member names by UTF-16 code units through a dedicated comparison. | PHP's `<=>` on arrays compares length first; the RFC 8785 vectors caught it. |
| A10 | `composer mutation:security` (`infection.security.json.dist`, 85% on `packages/core/src/Security`) runs as its own CI step next to the full sweep. | The plan sets a stricter bar for the crypto engine; a gate that only exists as a composer script is never enforced. |
| A11 | `Security/Exception/SecurityException` carries its own `ucpErrorCode()` and `httpStatus()` until H02's `UcpProtocolException` and error catalog are on `v1`; the re-parenting is a follow-up PR, not part of H03. | H03 and H02 ran in parallel off H01, so the catalog did not exist on H03's base. |

## H01 foundation

| # | Decision | Reason |
|---|---|---|
| H01-1 | `UcpCapability` has 18 cases, not the plan's 17: `PaymentAp2Mandate` (`dev.ucp.common.payment.ap2_mandate`) plus `Ap2MandateLegacy` (`dev.ucp.shopping.ap2_mandate`). `EnumsTest` checks every case against the pinned schema tree. | The pinned 2026-04-08 tree names the AP2 capability `dev.ucp.shopping.ap2_mandate`; 2026-08-25 moved it to `dev.ucp.common.payment.ap2_mandate`. Both versions are servable, so both ids must exist. |
| H01-2 | No `dev.ucp.shopping.catalog` case, and no capability cases for `three_ds_challenge` or `device_data_collection`. | No pinned release defines an umbrella catalog id. The other two are action keys inside `common/payment_authentication.json`, not capabilities. |
| H01-3 | `UcpResponseStatus` has exactly `success` and `error`. | `ucp.json` (2026-08-25) restricts `ucp.status` to that enum. |
| H01-4 | `WebhookConfig::$maxRetries` defaults to `3` and counts redeliveries after the first attempt; `0` disables retrying. | The plan names the field but not its default or its meaning. |
| H01-5 | The BC job in `ci.yml` runs with `continue-on-error` when the PR targets `v1`. `conformance.yml` skips the upstream suite for PRs into `v1` and pushes to `v1` until H11 brings back a merchant app. | Implements A3. The upstream suite needs the merchant example, which H01 removes. |
| H01-6 | Temporary gate relaxations, to be undone in H12: shipmonk dead-code ignores in `phpstan-dead-code.neon.dist`, coverage report skipping groups with zero statements (the bundle runtime is empty), Infection sources pointed at the new directories. `docker-compose.yml` and `scripts/run-conformance*.sh` still reference the removed merchant example (H11). | The foundation has almost no runtime yet. Gates calibrated for 0.0.x would fail on emptiness, not on defects. |

## H02 kernel and error catalog

| # | Decision | Reason |
|---|---|---|
| K1 | `UcpKernel` knows no stage by name. Stages implement `PipelineStageInterface` (`order()`, `process()`), are sorted by `order()`, and every stage boundary renders what is thrown below it. `StageOrder` reserves 400 agent profile, 500 signature, 550 response signing, 600 idempotency, 700 negotiation, 800 dispatch. | H03 and H04 register stages without touching the kernel. Response signing sits outside idempotency so a replay is signed afresh. |
| K2 | `not_found` and `capabilities_incompatible` are business outcomes: HTTP 200 with a `messages[]` error envelope (REST) or a JSON-RPC `result` (A2A/MCP), never a JSON-RPC `error`. | Spec treats them as outcomes of a successful request; `JsonRpcErrorRenderer::render` throws for them to keep that invariant. |
| K3 | Transport errors render as `{code, content, continue_url?, messages?}` on REST and as `error.data` of a JSON-RPC 2.0 error, with the descriptor's HTTP status. `withRetryAfter` keeps 429/503 and maps any other code to 503 / -32000. | Spec "Error Codes" table and the JSON-RPC 2.0 error object definition. |
| K4 | Unknown throwables become `internal_error` with the default content and are logged at `error`; details never reach the wire. | Avoids leaking internals. |
| K5 | `TransportBindingInterface` has `transport`, `resolve`, `render` only; H02 ships `RestTransportBinding`. Embedded, A2A and MCP bindings are left to H09. | Keeps H02 scoped; the kernel already renders A2A/MCP failures as JSON-RPC. |
| K6 | `tools/complexity-baseline.json` was re-baselined for four constructor parameter-count hotspots: `OperationDefinition` (14), `ProtocolErrorDescriptor` (7), `UcpKernel` (7), `UcpProtocolException` (6). | They are readonly value objects or a composition root; splitting them adds indirection without reducing complexity. |
| K7 | `invalid_profile_url` renders as HTTP `400`, not the `422` in plan §3.8. | The spec's error code table (`overview/index.md`, tag `v2026-08-25`) lists `invalid_profile_url` with HTTP `400` / JSON-RPC `-32001`. |

## H10 additive storage

| # | Decision | Reason |
|---|---|---|
| S1 | Primary keys start with `tenant_id` and the idempotency key covers `(tenant_id, platform profile, operation, key)`, so a 0.0.x table cannot be reconciled into the v1 shape additively. Upgrading an existing 0.0.x installation needs an explicit migration; H13's migration guide owns it. | `ensureSchema()` never drops anything (#260), so it cannot rewrite a primary key. Fresh installs and additive reconciles of v1 tables work. |
| S2 | A column missing from a live table is added as nullable even when the definition says `NOT NULL`; fresh tables use the real definition. | Existing rows would otherwise break the `ALTER`. |
| S3 | `SchemaBootstrapper` refuses to execute any statement containing a standalone `DROP` and reconciles columns and indexes in separate steps. | SQLite's `ALTER` path can recreate a table when indexes change; the guard makes the #260 guarantee mechanical rather than a convention. |
| S4 | `SecretEncryptorInterface` and `SecretEncryptionException` live in the bundle (`Ucp\Sdk\Symfony\Storage`). | Only the DBAL adapter encrypts at rest; core stays free of a storage concern it does not use. |
| S5 | `AgentKeyDirectoryCacheRepositoryInterface::purgeExpired()` exists and cleanup calls it; both document caches take an optional `maxEntries` and evict the soonest-expiring entries. | The spec asks for a bounded cache, and an unpurged cache grows without limit. |
| S6 | `StorageCleanupService` takes a `StorageRepositories` aggregate, `ClockInterface` and `StorageRetention`. | Twelve positional constructor arguments failed the complexity gate. |
| S7 | DI wiring of repositories, `SchemaBootstrapper`, encryptor and cleanup command is deferred to H09. DBAL 3.7 is untested locally (4.4 installed). | H10 was scoped to the storage classes; the bundle extension is H09's. |

## H08 optional capabilities

Spec paths below are relative to `packages/core/resources/schema/pinned/<version>/`. The spec wins over the plan.

| # | Decision | Reason |
|---|---|---|
| O1 | Permalink is not a JSON operation. The plan modelled `POST /permalinks`; `PermalinkModule` has no operation and instead serves a browser `GET` that answers `303 See Other` on the business's advertised `config.endpoint`, via `PermalinkModule::redirect()`. Malformed input lands on `PermalinkProviderInterface::fallback()` instead of an error page. | `services/shopping/permalink.openapi.json:22,42` define only `get` operations and `:32,55` answer `303`; `schemas/shopping/permalink.json:8-11` allows only an `https` endpoint without a trailing slash, which `PermalinkModule::capabilityConfig()` enforces. The schema and binding are identical in 2026-08-25 and 2026-04-08, so both versions get a (trivial) codec. |
| O2 | Location search and lookup exist only in 2026-08-25. There is no `V20260408` location codec, `LocationModule::availableIn()` returns only 2026-08-25, and a request bound to 2026-04-08 is `endpoint_not_found`. The 2026-04-08 pack must not advertise the capabilities. | `schemas/common/location_search.json` and `location_lookup.json` and the routes `/locations/search` and `/locations/lookup` (`services/common/rest.openapi.json:20,64`) exist only under 2026-08-25; `2026-04-08/schemas/common/` holds only `identity_linking.json` and `loyalty.json`. |
| O3 | Lookup responses echo every requested identifier as `inputs: [{id}]` per match, so one location can answer several identifiers; an amenity is `{description}` keyed by id; distance is `{center, max}`; pagination is `{cursor, limit}` in and `{has_next_page, cursor, total_count}` out. `LocationMatch` carries the inputs. | `schemas/common/location_lookup.json:15-17` requires `inputs` on a match; the shapes were taken from the schema and validated by the golden tests, not from the plan. |
| O4 | Loyalty is an extension of other capabilities, not an endpoint. `LoyaltyModule` has no operation; `enrich()` adds a top-level `loyalty` map for the claims in `context.eligibility`, restricted to the claims the buyer asserted. The seam for modules this package does not own (catalog, cart, checkout) is `LoyaltyEnrichingModule`, a decorator that encodes with the pack's encoder and attaches the map. It needs no change to `UcpKernel` or the decorated module. | `schemas/common/loyalty.json:166-171,189-245` add `loyalty` to catalog search and lookup responses, carts and checkouts with reverse-domain keys; no operation is defined. Both versions carry the same `$defs`, so both get a codec. |
| O5 | Identity linking defines no UCP operation. The module declares capability `config` only: `scopes`, plus `providers` in 2026-08-25 and never in 2026-04-08. It also serves the OAuth documents (RFC 8414 server metadata, RFC 9728 protected-resource metadata) as plain arrays, with `code_challenge_methods_supported` fixed to `["S256"]`, and `PkceVerifier` accepts only S256. | `schemas/common/identity_linking.json` (2026-08-25 `:82-93`, 2026-04-08 `:49-51`) defines only `config.scopes` and, in 2026-08-25, `config.providers`; the metadata documents come from the RFCs and are not defined in the pinned tree, so they are checked structurally, not against a UCP schema. |
| O6 | `dev.ucp.common.ask` is not implemented. | It is absent from both pinned trees (`ugrep -rl 'dev.ucp.common.ask'` finds nothing). |
| O7 | The PKCE golden vector uses the RFC 7636 Appendix B verifier `dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk` with challenge `E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM`. The brief's verifier string did not hash to that challenge. | Confirmed against the RFC text. |
| O8 | `tools/complexity-baseline.json` gained five constructor parameter-count entries: `Location` (9), `LocationSearchRequest` (8), `OAuthServerMetadata` (8), `LocationLookupRequest` (6), `LoyaltyMembership` (6). | All five are readonly value objects mirroring a wire shape with optional members; splitting them adds indirection without reducing coupling. |
