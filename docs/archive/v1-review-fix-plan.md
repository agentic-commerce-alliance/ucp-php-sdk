> **Archived.** Kept as a historical record; it is not maintained and may describe code that
> no longer exists. Current decisions are in [the v1 decisions log](../v1-decisions-log.md).

# v1 Early Review — Validation and Fix Plan

Checked against `origin/v1` at `0d55db4`; round-2 findings 17–22 against `dd33b65`. Every verdict below was re-read against the code at that
commit. [PR 304](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/304) (H12 gates) is
still open; nothing here conflicts with it, so merge it first so the restored gates apply to these
fixes.

## Validation summary

| # | Finding | Verdict | Correction |
|---|---------|---------|------------|
| 1 | Payment handlers `{}` in discovery and on checkout | **Confirmed** | `DefaultProfileBuilder` never gets handlers (`UcpSdkExtension.php:374`); the empty `JsonObject` from negotiation beats the `??` fallback. The "namespace binding rejects `dev.ucp.demo.card`" part is **refuted**: the binding only fires when a `schema` is present, and only on platform profiles. |
| 2 | `DirectReplyBindingInterface` unreachable | **Stale** | Fixed by `48e818b`. Still open: `binding->resolve()` runs 3× per request (about 8 JSON decodes on A2A). |
| 3 | Checkout has no runtime schema validation | **Confirmed** | `CheckoutModule.php:61-65` passes `null, null`. `TokenizationModule` does the same. |
| 4 | Discovery: AP2 ids, `config: null`, location skip, N−1 MCP endpoint | **Confirmed** (all four) | `availableIn()` exists only on `LocationModule`, not on the module interface. |
| 5 | `{}` → `[]` fails `type: object`; `omit` not removed from `properties` | **Confirmed** | ucp-schema v2.0.0 defines `omit` as "field removed". |
| 6 | Forwarded headers trusted unconditionally | **Confirmed**, regression from `main` | Enables a one-time cross-host signature replay and poisons `/.well-known/ucp` when `base_uri` is empty (the default). |
| 7 | Reference MCP controller bypasses the kernel | **Partly stale** | `tools/call` was fixed by `100f186`. `tools/list` still ignores version and `enabledCapabilities`. |
| 8 | OAuth: live without identity linking, open redirect, `redirect_uri` at token | **Confirmed**, regression from `main` | The 404 fix was in 0.0.8, not 0.0.7. No client/redirect validation hook exists. Tokens are stubs. |
| 9 | Hardcoded encryption secret; open `SimulationController` | **Confirmed**, both regressions | `main` used `%kernel.secret%` and failed closed. The secret encrypts private signing keys. |
| 10 | Idempotency replay header, A2A key, nonce order | **Partly** | No `Idempotency-Replay: 1`, and the A2A body key is dropped (confirmed). "Nothing sets `ATTR_IDEMPOTENCY_KEY`" is **wrong**: MCP sets it (`JsonRpcEnvelopeStage.php:89`). A retry with a nonce is rejected before replay (confirmed). |
| 11 | `Signature-Agent` first member; key resolution throws under `Log` | **Confirmed** | |
| 12 | A2A extension `str_contains`, lost JSON-RPC `id`, agent card version/skills | **Confirmed** | A2A `protocolVersion` should be `0.3.0`. |
| 13 | 2026-04-08 `/locations/*` not 404 | **Partly** | Through the bundle it is always `200 capabilities_incompatible`; the 500 needs a pipeline without negotiation. Either way, O2 is violated. |
| 14 | Unwired modules, config and route loader | **Confirmed**, except the route loader | Loyalty enrichment and split payments are described as working in O4/X4. The static route loader matches the plan (`:912`), so changing it needs a decision, not a fix. The versioned permalink route is absent. |
| 15 | Duplicate domain DTOs, two `WireInput`s | **Confirmed** | Exception: `OrderLineItem` is legitimately different (`status`, object `quantity`). New gap: checkout and order totals cannot carry `lines`. PR 304 does not touch the `WireInput` duplication. |
| 16 | Nonce interfaces, `httpStatus()`, core constraint, H12 items | **Confirmed** | Real drift: `InvalidProfileUrlException::httpStatus()` returns 422, but the catalog says 400. Gate relaxations are removed by PR 304. The conformance agent job exits 0 without `UCP_AGENT_TOKEN`, so the green check proves nothing yet. `ucp-lock.json` is still missing, with no decision-log entry. |
| 17 | A2A business outcomes thrown by a stage render as an MCP `CallToolResult` | **Confirmed** (round 2) | `UcpKernel::renderFailure()` sends every JSON-RPC business outcome through `JsonRpcErrorRenderer::renderBusinessOutcome()` (`content`/`structuredContent`). Outcomes from inside the bus go through `A2aTransportBinding::render()` and are an A2A `Message`. Reached by `capabilities_incompatible` from `CapabilityNegotiationStage` on A2A. |
| 18 | JSON-RPC idempotency: fingerprint and replay include the envelope `id`; A2A key unread | **Partly new** (round 2) | `IdempotencyStage` hashes the whole body (`:78`) and replays the stored bytes (`:117`), so an MCP retry with a fresh `id` is a false `409`, and a replay would echo the first `id`. The unread `a2a.ucp.idempotency_key` is finding 10 and already planned under R1-g. |
| 19 | MCP `isError` dropped | **Confirmed** (round 2), regression from `100f186` ([PR 293](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/293)) | Before it, the reference controller set `isError` for `status: error`. Neither `McpTransportBinding::render()` nor `renderBusinessOutcome()` sets it now. The pinned UCP tree does not mention `isError`, so this is a decision, not a spec violation. |
| 20 | Reference MCP controller pre-decodes the body | **Confirmed** (round 2), except `tools/list` | Malformed JSON gets `-32600` instead of `-32700`, non-`tools/call` methods skip `BodySizeLimitStage`, and `notifications/initialized` gets an error instead of `202`. `tools/list` honouring version and `enabledCapabilities` is stale: fixed by [PR 310](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/310). |
| 21 | Every request builds payment handler descriptors it discards | **Confirmed** (round 2), from [PR 308](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/308) | `CapabilityNegotiationStage` calls `ProfileBuilder::build()` per request, and `build()` always runs `paymentHandlers()`. Negotiation drops them (RA2), and checkout calls `handlersFor()` a second time. |
| 22 | Small edge cases | **Confirmed** except the last | (a) An empty `Idempotency-Key` header shadows `meta["idempotency-key"]` (`IdempotencyStage.php:63`; `AgentProfileStage.php:42` trims). (b) `ToolDescriptorGenerator::META_SCHEMA` requires only `ucp-agent`; pinned `mcp.openrpc.json` also requires `idempotency-key` for `complete_checkout`, `cancel_checkout` and `cancel_cart`. (c) `conformance.yml` runs on push to `main` only, not `v1`. (d) "Two external oracles" in `AGENTS.md` is **stale**: [PR 309](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/309) rewrote it. |

## Where and how

Use one focused PR per row below, cut from `v1`, targeting `v1`, the same flow as the H-handoffs. Each
PR adds its test through the kernel or bundle, not the isolated stage (`48e818b` exists because a
stage-only test passed). Any deviation from the plan goes into `docs/v1-decisions-log.md` in the same PR.

### Wave R1 — protocol correctness (blocks a meaningful conformance-agent run)

| PR | Covers | Scope | Status |
|----|--------|-------|--------|
| R1-a payment handlers | 1 | Bundle DI feeds tagged handlers to the profile builder (or the builder reads `PaymentHandlerCatalog`). Negotiation intersects but keeps per-request `config`. The merchant test asserts a non-empty map on discovery and checkout. | Done, [PR 308](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/308) |
| R1-b version availability as a module contract | 4 (location skip), 7 (`tools/list`), 12 (card skills), 13 | Lift `availableIn()` onto the module interface. The profile builder, MCP tool list, A2A card and dispatch all consult it. An unavailable operation becomes `404 endpoint_not_found` before schema resolution. | Done, [PR 310](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/310) and [PR 311](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/311) |
| R1-c profile document | 4 (AP2 ids, config, endpoints), 21 | AP2 emits one id per version. The builder reads `capabilityConfig()`. Per-version transport endpoints, so N−1 advertises `/ucp/2026-04-08/mcp`. Split the capability profile negotiation needs from the discovery document, so payment handler descriptors are built for discovery and checkout only (21). | Done, [PR 315](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/315) |
| R1-d object-preserving payloads | 5 | Keep `{}` as an object from decode through Opis normalisation. The projector removes `omit` fields. | Done, [PR 321](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/321) |
| R1-e checkout schemas | 3 | Set request and response schemas on checkout (and tokenization). Lands after R1-d; expect fixture fallout. | Done, [PR 322](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/322) |
| R1-f A2A framing and resolve-once | 2 (residual), 12, 17, 19 | Exact extension URI match. Attach the JSON-RPC id to the error. A2A `protocolVersion` `0.3.0`. Resolve the operation once into a context attribute. Render every business outcome through the request's transport binding, so A2A always answers a `Message` (17). Decide and log whether MCP business errors set `isError: true` (19). | Done, [PR 323](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/323) |
| R1-g idempotency | 10, 18, 22a | `Idempotency-Replay: 1` (our D5 extension; the spec does not define it) plus a re-signed replay. A2A deduplicates on the incoming `messageId` (spec `checkout/a2a.md:130`), not on the undefined `a2a.ucp.idempotency_key`. Keep nonce before idempotency; answer a replayed nonce with 429, not 401. For JSON-RPC transports, fingerprint the call (method and arguments without `meta` and the envelope `id`) and rewrite the replayed `id` to the retry's (18). Treat an empty or whitespace `Idempotency-Key` header as absent (22a). | Done, [PR 324](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/324) |
| R1-h signature stage | 11 | Select the `Signature-Agent` member by `Signature-Input` label. Key resolution inside policy-aware handling. Checked against the conformance agent, not our own signer. | Done, [PR 325](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/325) |
| R1-i reference MCP endpoint | 20, 22b | Run every MCP method through the kernel, or at least decode once with `-32700` on parse errors, the body-size limit, and `202` with no body for notifications. Per-tool `meta.required` from the pinned binding, including `idempotency-key` where it is required. | Done, [PR 326](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/326) |

### Wave R2 — security regressions (parallel to R1; disjoint files)

| PR | Covers | Scope | Status |
|----|--------|-------|--------|
| R2-a trusted proxies | 6 | Use Symfony's trusted-proxy-aware getters; forwarded headers only from trusted proxies, including `X-Forwarded-Prefix`. | Done, [PR 317](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/317) |
| R2-b OAuth | 8 | No routes, or 404, without identity linking. Provider hooks for client/redirect validation and the subject/consent step. `redirect_uri` is required at token when it was sent to authorize. | Done, [PR 318](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/318) |
| R2-c secrets | 9 | No public default: `%kernel.secret%` fallback or fail outside dev/test. `SimulationController` fails closed. | Done, [PR 306](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/306) |

### Wave R3 — before the 1.0.0 public API freeze

| PR | Covers | Scope | Status |
|----|--------|-------|--------|
| R3-a domain consolidation | 15 | One `Buyer`, `Total` (with `lines`), `Link`, `Message`, `LineItem`, `Item` in `Domain\Common`. Keep `OrderLineItem`. One `WireInput`. Update the snapshot. | Done, [PR 327](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/327) |
| R3-b error and nonce surface | 16 | Finish the A11 re-parenting (drop `httpStatus()`, which also removes the 422/400 drift). One nonce interface; also fix `expiresAt` being stored as `created_at`. | Done, [PR 328](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/328) |
| R3-c wire or remove | 14 | Wire `LoyaltyEnrichingModule` and `CheckoutSplitPaymentsExtension`. Read or delete `profileCacheMaxAge`, `ap2Enabled`, `autoGenerate`. Implement or drop `NegotiationSessionRepositoryInterface`. Add a versioned permalink route. | Done, [PR 329](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/329) |
| R3-d release readiness | 16, 22c | Core constraint `^1.0` in the bundle. A release-process step for inter-package constraints. Conformance agent job fails without the token once the secret exists. Run `conformance.yml` on push to `v1` while it is the integration branch (22c). | Done, [PR 330](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/330) and [PR 331](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/331) |
| R3-e compiled schemas | 5, E2 | `ucp-lock.json`, `ucp-schema resolve --bundle` into `resources/schema/compiled/<version>/`, CI freshness check; delete `UcpRequestSchemaProjector` and `tools/sync-ucp-schemas.php`. | Done, [PR 333](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/333) |

## Decisions needed

Resolved by the spec (no decision needed):

- **Nonce vs idempotent replay.** `signatures.md` §6: the nonce is transport anti-replay, unique
  within the signature window, and `Idempotency-Key` "does not substitute". A verifier MAY
  re-challenge a replayed nonce with HTTP 429. A retry must be re-signed with a fresh nonce and the same
  `Idempotency-Key`. The current stage order is correct.

Decided by the maintainer and recorded as E1–E5 in [v1-decisions-log.md](../v1-decisions-log.md):

1. **Routes:** mount every shipped version; the per-request stage enforces (E1). Lands with R1-b.
2. **Compiled schemas:** adopt `ucp-schema --bundle` + `ucp-lock.json` (E2). R1-d still fixes the
   `omit` line first so R1-e is not blocked; a new R3-e PR does the compilation and retires the
   projector.
3. **`UCP_AGENT_TOKEN`:** the maintainer adds the repo secret; R3-d then makes the step fail on
   non-fork runs without it.
4. **`security.ap2_enabled`:** wired as opt-in (E3). Part of R3-c.
5. **`signing_keys.auto_generate`:** removed (E4). Part of R3-c, together with the migration guide fix.
