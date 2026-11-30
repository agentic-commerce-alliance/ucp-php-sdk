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

## H05 catalog, cart and common

| # | Decision | Reason |
|---|---|---|
| C1 | No `discount.apply` operation. Discounts travel as `discounts.codes` (request) and `discounts.applied` (response) on the cart. `DiscountModule` only advertises the capability; `CartModule` resolves submitted codes through an optional `DiscountProviderInterface` and attaches the result with `Cart::withDiscounts()`. | The plan listed a `discount.apply` operation. The spec defines none: `2026-08-25/schemas/shopping/discount.json:82-93` (`$defs/discounts_object`, `codes`, `applied`) is an extension of the cart schema, referenced at lines 114 and 135. |
| C2 | Operation names follow the spec (`create_cart`, `get_cart`, `update_cart`, `cancel_cart`, `search_catalog`, `lookup_catalog`, `get_product`), not the plan's dotted names. `get_product` belongs to the lookup capability. | `2026-08-25/services/shopping/rest.openapi.json:400,448,481,529,566,610` carry the operation ids. `get_product` is defined in `schemas/shopping/catalog_lookup.json:101` (request) and `:142-175` (response), so `CatalogModule` maps it to `dev.ucp.shopping.catalog.lookup`. |
| C3 | `Policy` is `{type, description{plain|html|markdown}, applies_to, url}`, not the plan's `title`/`summary`/`details`. Policies are emitted for 2026-08-25 only. | `2026-08-25/schemas/common/types/policy.json:5-17`: `type` and `description` are required, `type` is an open reverse-DNS vocabulary. 2026-04-08 has no `policies` member on products or variants. |
| C4 | `Attribution` is an open string-to-string map and a non-string value is refused as `invalid_request` with the JSON pointer of the offender. | `2026-08-25/schemas/shopping/types/attribution.json:6-8` (`additionalProperties: {type: string}`). |
| C5 | The cart id is carried in the path. `update_cart` takes the id from the path, reads an optional body `id` into `CartUpdateCommand::$bodyId`, and `CartModule` rejects a body id that differs from the path id before the provider is called. 2026-08-25 omits `id` from the request body; 2026-04-08 requires it on update. | `2026-08-25/schemas/shopping/cart.json:52-55` (`ucp_request: omit`) against `2026-04-08/schemas/shopping/cart.json:45-51` (`create: omit`, `update: required`). |
| C6 | Actions, policies, `quantity_unit`, structured `unit_price` and `context.location` are emitted and read for 2026-08-25 only. The 2026-04-08 codecs drop them on encode and ignore them on decode (an unread `location` stays in `Context::$extensions`). The 2026-04-08 `unit_price` is `{amount, currency, measure{value,unit}, reference{value,unit}}`. | `2026-08-25/schemas/shopping/types/variant.json:66-69` (`quantity_unit`), `catalog_search.json:53-65` (`actions`, `policies`), `common/types/context.json:16` (`location`). `2026-04-08/schemas/shopping/types/variant.json:72-100` shows the older `unit_price` shape. The seams are the three `carries*` hooks on the common codec. |
| C7 | `Measure::$value` is an integer on the 2026-08-25 wire and the SDK holds it as `int`. | `2026-08-25/schemas/common/types/measure.json:14-15` (`type: integer`). The 2026-04-08 `unit_price.measure.value` is `number` (`2026-04-08/schemas/shopping/types/variant.json:91`), which the older codec renders from the same integer. |
| C8 | `PriceRange` and `listPriceRange` are computed from the variants (`Product` constructor, `PriceRange::fromPrices`) instead of being supplied by the provider. Mixed currencies or `min > max` are refused. | `price_range` is a required member of the product (`2026-08-25/schemas/shopping/types/product.json:11,43`, `common/types/price_range.json`). Computing it makes it impossible for a provider to return a range that contradicts its variants. |
| C9 | The cart `totals` array is not checked for exactly one `subtotal` and one `total` at construction time. The golden tests assert it on the wire; a provider that returns anything else fails response validation in the kernel. | `2026-08-25/schemas/common/types/totals.json:5,52-59` (`minContains: 1`, `maxContains: 1` for both). Enforced by the response schema, not by `Cart`. |
| C10 | `get_product` returns `selected` and `options` nested inside `product`, not beside it. | `2026-08-25/schemas/shopping/catalog_lookup.json:142-175`; `CatalogCartGoldenTest` asserts the nesting. |
| C11 | `create_cart` succeeds with HTTP 201, the other cart operations with 200. | `2026-08-25/services/shopping/rest.openapi.json:427` (`201` under `create_cart`, operation at line 400). |
| C12 | Added `Protocol/Version/Shared/{WireInput,AbstractCommonCodec,AbstractCatalogCodec,AbstractCartCodec}.php`, outside the paths the handoff owned. The version codecs extend them and only declare the three `carries*` hooks. | Keeps the two versions from duplicating the mapping; the differences between versions stay visible in one place (C6). |
| C13 | The operations declare `requestSchema`/`responseSchema` as `<operation>.request` and `<operation>.response`. Resolving these names to pinned schema fragments is the protocol pack's job and is not part of H05; the tests use a pack mock that returns a `SchemaReference` for each. | `UcpOperationBus` only calls `resolveOperationSchema` for operations that declare a schema, so the pack must know the names before an H05 module is registered in a live kernel. |
| C14 | A2A action names for the cart and catalog operations are left empty. I did not determine the pinned names, so none are invented. | H09 owns the A2A transport and can fill them in. |
| C15 | `AbstractCartCodec::decode()` returns an empty `\stdClass` for operations without a body (`get_cart`, `cancel_cart`) instead of throwing. | The kernel calls the same `supports()` for encoder and decoder and then `decode()`; the module receives the empty command and takes the id from the call path. |
| C16 | On the wire the discount total amount is negative and every lookup variant must carry `inputs` (`InputCorrelation`). Both are provider obligations enforced by response validation. | `2026-08-25/schemas/common/types/total.json:30` (`exclusiveMaximum: 0` for discount entries) and `2026-04-08/schemas/shopping/catalog_lookup.json:14-19` (`required: [inputs]`, `minItems: 1`). |
| C17 | `tools/complexity-baseline.json` was re-baselined for nine constructor parameter-count hotspots, all wire DTOs that mirror a spec object whose members are optional: `ProductVariant` (20), `Cart` (15), `Product` (12), `AppliedDiscount` (9), `Message` (9), `CartUpdateCommand` (7), `ProductQuery` (7), `CartCreateCommand` (6), `Item` (6). | Splitting them would add parameter objects with no meaning in the protocol. The constructors take named arguments and everything after the required members has a default. |

Spec paths in the Reason column are relative to `packages/core/resources/schema/pinned/`.

## H04 profile discovery, negotiation, idempotency and schema validation

| # | Decision | Reason |
|---|---|---|
| D1 | `OpisSchemaValidator` in `packages/symfony-bundle/src/Validation` loads the pinned Draft 2020-12 schema tree directly per `UcpProtocolVersion` via `opis/json-schema` (`https://ucp.dev/schemas/` -> `resources/schema/pinned/<version>/schemas/`), caching the compiled validator in memory per version. For `2026-04-08`, `discovery/profile_schema.json` is registered under `https://ucp.dev/discovery/profile.json` so its relative `$ref`s (`../schemas/ucp.json`) resolve despite the upstream `$id` mismatch. | Eliminates cycle placeholders immediately without requiring runtime `ucp-schema` tooling. Replacing the legacy `tools/sync-ucp-schemas.php` flattener with `ucp-lock.json` + `ucp-schema` CLI bundling is left to H12's CI/tooling wave. |
| D2 | `ProfileDocumentCodec` enforces namespace authority binding on entity `schema` URLs (`https`, non-IP host of >= 2 labels, entity name equal to or descendant of reversed host) and excludes non-conforming entities rather than rejecting the whole document; `2026-04-08` binds both `spec` and `schema` on capabilities only, while `2026-08-25` binds `schema` on services, capabilities, and payment handlers. | Matches the pinned spec's Namespace Governance rules for both versions and keeps platform profiles with `2026-08-25` minimal payment handler entries `{id, version, spec, schema}` (#269) working cleanly. |
| D3 | `DefaultAgentProfileFetcher` optionally accepts a `SchemaValidatorInterface`; when present, incoming platform profiles are validated against `profile.json#/$defs/platform_schema` (`2026-08-25`) or `discovery/profile.json#/$defs/platform_profile` (`2026-04-08`), failing with `422 profile_malformed` (#219). | Keeps `packages/core` free of third-party dependencies while letting the bundle enforce Draft 2020-12 profile validation at fetch time. |
| D4 | `DiscoveryDocumentFetcher` defaults its HTTP transport to `StreamDiscoveryHttpClient` (PHP stream wrapper with `follow_location => 0`, TLS verification, and pinned IP SNI/Host override), clamps `Cache-Control` freshness to `[60s, platformProfileCacheTtl]`, revalidates via `If-None-Match` / `304`, and enforces per-window discovery budget and exponential backoff for unlisted hosts under `PlatformPolicy::All`. `DiscoveryHttpResponse` normalizes header keys to lower-case in its constructor. | Keeps core framework-free while satisfying the spec's discovery fetch, caching, and abuse-resistance rules; H09 can swap in a Symfony HttpClient adapter. |
| D5 | `IdempotencyStage` keys records on `(tenantId, platformProfileUri, operation, idempotencyKey)`, persists exact raw response JSON bytes (`{}` vs `[]`), replays with `Idempotency-Replay: 1`, returns `409 idempotency_conflict` on fingerprint mismatch, and releases pending claims on `5xx` or throwables (#220, #223). | Prevents cross-agent and cross-operation key collisions and ensures response signing runs outside idempotency so replays are freshly signed. |
| D6 | `tools/complexity-baseline.json` gained one parameter-count entry for `ProfileEntity::__construct` (8). `DiscoveryDocumentFetcher::fetch` and `store` were refactored below the cognitive (15) and parameter (5) limits instead of baselining them. | `ProfileEntity` mirrors the optional fields of a profile registry entry. |
