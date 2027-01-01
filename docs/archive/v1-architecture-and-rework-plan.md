> **Archived.** Kept as a historical record; it is not maintained and may describe code that
> no longer exists. Current decisions are in [the v1 decisions log](../v1-decisions-log.md).

# UCP PHP SDK v1 — Ground-Up Architecture, Rework Plan & Subagent Handoffs

> **Status:** Architectural Blueprint & Execution Plan
> **Target Release:** `ucp-php-sdk` `1.0.0`
> **Tracking Epic:** [agentic-commerce-alliance/ucp-php-sdk#280](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/280) (all 28 sub-issues + [#192](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/192) + [#260](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/260))
> **Primary Protocol Targets:** UCP `2026-08-25` (primary) + `2026-04-08` (simultaneous N−1 via `supported_versions`) + forward-ready for post-`2026-08-25` releases ([#279](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/279))
> **External Conformance Oracles:** [`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent) (Grade **A** target) + [`Universal-Commerce-Protocol/conformance`](https://github.com/Universal-Commerce-Protocol/conformance)

---

## Table of Contents

1. [Executive Summary & Why a Clean v1 Rework](#1-executive-summary--why-a-clean-v1-rework)
2. [Post-Mortem: Structural Lessons from 0.0.x](#2-post-mortem-structural-lessons-from-00x)
3. [v1 Architecture Design](#3-v1-architecture-design)
   - [3.1 Package & Namespace Topology](#31-package--namespace-topology)
   - [3.2 Multi-Version Protocol Pack System (N & N−1 Side-by-Side)](#32-multi-version-protocol-pack-system-n--n1-side-by-side)
   - [3.3 Canonical Domain Model (Wire-Free)](#33-canonical-domain-model-wire-free)
   - [3.4 Unified Request Pipeline & Transport Layer](#34-unified-request-pipeline--transport-layer)
   - [3.5 Unified Capability & Provider SPI (No More 3x Duplication)](#35-unified-capability--provider-spi-no-more-3x-duplication)
   - [3.6 Grouped Immutable Configuration (`#192`)](#36-grouped-immutable-configuration-192)
   - [3.7 Real JSON Schema 2020-12 Validation](#37-real-json-schema-2020-12-validation)
   - [3.8 Security, Signatures, Idempotency & Error Catalog](#38-security-signatures-idempotency--error-catalog)
   - [3.9 Safe Additive Storage & Multi-Tenancy (`#260`)](#39-safe-additive-storage--multi-tenancy-260)
4. [Complete Issue Parity Matrix (30 / 30 Open Issues)](#4-complete-issue-parity-matrix-30--30-open-issues)
5. [Quality Gates & External Conformance Architecture](#5-quality-gates--external-conformance-architecture)
6. [Plain Symfony Reference Merchant App (`examples/merchant-symfony-app`)](#6-plain-symfony-reference-merchant-app-examplesmerchant-symfony-app)
7. [Execution Waves & Parallel Subagent Topology](#7-execution-waves--parallel-subagent-topology)
8. [Subagent Handoff Packets (`H01`–`H13`)](#8-subagent-handoff-packets-h01h13)
9. [Phase 2: Seamless Shopware Integration Blueprint (`SwagAgenticCommerce`)](#9-phase-2-seamless-shopware-integration-blueprint-swagagenticcommerce)
10. [Definition of Done & Release Readiness Checklist](#10-definition-of-done--release-readiness-checklist)

---

## 1. Executive Summary & Why a Clean v1 Rework

The `0.0.x` series proved the UCP merchant model in production (including `SwagAgenticCommerce`), but it evolved organically across two breaking UCP releases (`2026-04-08` → `2026-08-25`). Because BC breaks were patched incrementally on top of early assumptions, **30 open issues** now trace back to just **six structural bottlenecks**:

1. **Wire serialization is baked into domain DTOs (`toArray()`) and a single bundle-level `HttpPayloadMapper`**, making side-by-side multi-version support (`2026-08-25` + `2026-04-08`) impossible and causing recurring serialization/deserialization bugs (`#100`, `#224`, `#261`, `#269`, `#270`, `#271`, `#273`).
2. **Request handling is split across listeners and controllers** with duplicated auth checks, missing transport guards, wrong replay-vs-idempotency order, and inconsistent REST vs JSON-RPC error envelopes (`#213`, `#218`, `#219`, `#220`, `#223`, `#230`, `#239`, `#242`, `#254`, `#263`).
3. **A single 434-line `ShoppingOperationExecutor` hardcodes 14 operations** and forces 3x interface boilerplate (`CapabilityInterface` + `AdapterInterface` + `AdapterBacked*Capability`), making every new capability (`#212`, `#275`, `#276`, `#277`, `#278`, `#279`) touch 7+ central files.
4. **Configuration is a flat 29-parameter constructor (`UcpSdkConfiguration`)** and 13-parameter `RuntimeConfiguration` (`#192`).
5. **A 727-line hand-rolled partial JSON Schema validator + 1,000-line flattening script** silently drops `if`/`then`/`else` rules, cuts recursive `$ref`s into accept-anything placeholders, and never validates incoming platform profiles at runtime (`#219`).
6. **`SchemaBootstrapper::ensureSchema()` executes full destructive DBAL diffs**, silently dropping extra columns and indexes added by host apps (`#260`).

Because `v1.0.0` is our first major release, **we are free to redesign these six foundations cleanly** so that:

- Every single sub-issue of [#280](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/280) (plus `#192` and `#260`) is solved *by construction* rather than via patches.
- The SDK serves **multiple UCP versions simultaneously** (`2026-08-25` + `2026-04-08`, and future `2026-xx-xx` / `2027-xx-xx`) while platform adapters are written **once** against a stable canonical domain model.
- Future UCP upgrades take **days, not weeks**: drop in a new `ProtocolPack` (`V2027xxxx`), run the conformance matrix, deprecate old packs on a predictable schedule.
- The **plain Symfony reference merchant app** passes [`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent) with **Grade A** across all transports and both `2026-08-25` and `2026-04-08`, plus the upstream conformance suite.
- Downstream **Shopware (`SwagAgenticCommerce`) integration** drops from invasive workarounds and `@internal` hacks to thin, idiomatic Store-API providers and a few focused resolvers.

---

## 2. Post-Mortem: Structural Lessons from 0.0.x

| What went wrong in 0.0.x | Root cause | How v1 eliminates the entire class of bug |
|---|---|---|
| ECDSA DER signatures, hardcoded signature base, mandatory `expires`/`created`, missing webhook components (`#229`, `#240`) | Self-validating tests (our signer tested against our verifier); no external black-box oracle in CI | External RFC 9421 vectors + [`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent) blocking in CI from Wave 4 onward |
| `ucp.payment_handlers` empty `{}` on checkout (`#270`), `{event, order_id}` webhook wrapper (`#271`), `OrderView` hardcoded `fulfilled: 0` (`#273`), `Product` fake single variant (`#100`) | Domain models owned ad-hoc `toArray()` methods; envelope construction duplicated between `ShoppingOperationExecutor` and `UcpResponseFactory` | Wire-free canonical domain models + versioned `WireEncoder`/`WireDecoder` + single `ResponseEnvelopeAssembler` + real JSON Schema 2020-12 validation on responses & webhooks |
| Repeated signed request rejected `401` (`#220`), idempotency leaked across agents (`#223`), REST answered when disabled (`#242`), A2A returned REST errors (`#254`) | Separate request paths for REST (`RequestContextListener`), A2A (`A2aController`), Embedded (`EmbeddedController`), and host MCP proxies | Single `UcpKernel` middleware pipeline in `core`; one `TransportAvailabilityGuard`; idempotency scoped to `(tenant, agentProfileUri, operation, key)` running before nonce replay; single `ProtocolErrorCatalog` |
| Shopware path prefixes (`/de/ucp/v1/...`) broke signature verification (`#213`) | `TargetUri::of($request)` hardcoded Symfony's `$request->getUri()` | First-class public `PublicRequestUriResolverInterface` injected everywhere |
| `SignaturePolicy::Log` logged nothing (`#218`) | `DefaultHttpRequestContextFactory` had no PSR-3 logger | `SignatureVerificationStage` accepts `Psr\Log\LoggerInterface` (optional in `core`, autowired in `symfony-bundle`) |
| `2026-04-08` → `2026-08-25` required a painful hard switch and broke adopters | Version was container-scoped; models had one `toArray()`; schemas were flattened for one version | Request-scoped `ProtocolPack` registry; `supported_versions` auto-mounts versioned profile & endpoint trees; zero version logic in adapters |
| `SchemaBootstrapper` dropped custom columns/indexes (`#260`) | Blindly executed full DBAL `Comparator::compareSchemas()` diff | Strictly additive schema reconciler (`CREATE TABLE` / `ADD COLUMN` / `ADD INDEX` only; zero `DROP` statements) |
| `UcpSdkConfiguration` had 29 positional params (`#192`) | Flat mirror of YAML config tree | Nested `readonly` value objects (`ProtocolConfig`, `SecurityConfig`, `TransportConfig`, `DiscoveryConfig`, `IdempotencyConfig`, `WebhookConfig`, `SigningKeyConfig`, `OAuthConfig`) |
| `SwagAgenticCommerce` depended on `@internal` classes (`ShoppingOperationExecutor`, `SchemaBootstrapper`) | Missing public transport-execution & storage-installer seams | Explicit public `UcpOperationBus`, `ToolDescriptorGenerator`, `JsonRpcErrorRenderer`, `PublicRequestUriResolverInterface`, `SchemaBootstrapper` |
| `php -S` ignored `APP_ENV` via `$_ENV`/`$_SERVER` | Missing unified env helper | Single `Env::get()` helper consulting `getenv()` + `$_ENV` + `$_SERVER` |

---

## 3. v1 Architecture Design

### 3.1 Package & Namespace Topology

**PHP Baseline:** Raise minimum PHP from `^8.1` to **`^8.2`** (Shopware 6.6/6.7 and Symfony 6.4/7.x all require PHP ≥ 8.2; PHP 8.1 is EOL). This enables `readonly class`, DNF types, and drops the separate PHP 8.1 lint-only CI job.

> Reversed by PV1 in [v1-decisions-log.md](../v1-decisions-log.md): the floor stays `^8.1`. Symfony 6.4 requires PHP 8.1, not 8.2, and Shopware 6.5.8.19 still allows 8.1.

**Package Split (still 2 primary installable packages + 1 optional standalone schema bridge):**

| Package | Runtime Dependencies | Purpose |
|---|---|---|
| `ucp-php-sdk/core` | `php: ^8.2`, `ext-filter`, `ext-iconv`, `ext-mbstring`, `ext-openssl`, `ext-sodium`, `psr/log: ^2.0 \|\| ^3.0` *(zero framework / vendor-lock packages; `psr/log` is pure PSR interface — verify via `CoreComposerDependencySurfaceTest`)* | Canonical domain model, Protocol Packs (`2026-08-25`, `2026-04-08`), unified `UcpKernel` pipeline, capability/provider SPI, RFC 9421/9530/7638/8785/SD-JWT security, negotiation, idempotency, webhook publisher, repository contracts, error catalog, tool schema generator |
| `ucp-php-sdk/symfony-bundle` | `ucp-php-sdk/core`, `symfony/*: ^6.4 \|\| ^7.0`, `doctrine/dbal: ^3.7 \|\| ^4.0`, `opis/json-schema: ^2.3` | Symfony DI & nested config, REST/A2A/Embedded/OAuth/Discovery controllers (thin adapters over `UcpKernel`), full JSON Schema 2020-12 `OpisSchemaValidator`, additive DBAL storage adapters, console commands, Symfony HttpClient/EventDispatcher bridges |

> **Why `psr/log` in `core`?** Logging failed signatures under `SignaturePolicy::Log` (`#218`), discovery backoff warnings, and webhook retry diagnostics are core runtime concerns, not Symfony-only. `psr/log` is a pure interface standard with zero transitive dependencies. If strict zero-package policy is preferred for `core`, define a tiny `Ucp\Sdk\Service\LoggerInterface` in `core` with a `PsrLoggerAdapter` in `symfony-bundle` — **recommendation: use `Ucp\Sdk\Service\DiagnosticLoggerInterface` in `core` + PSR-3 bridge in `symfony-bundle` to keep `core` at literally zero Composer package dependencies!**

**Clean `packages/core/src/` Directory Layout:**

```text
packages/core/src/
├── Config/                         # Grouped immutable config VOs (#192)
│   ├── RuntimeConfig.php
│   ├── RuntimeConfigBuilder.php
│   ├── ProtocolConfig.php
│   ├── TransportConfig.php
│   ├── SecurityConfig.php
│   ├── DiscoveryConfig.php
│   ├── IdempotencyConfig.php
│   ├── WebhookConfig.php
│   ├── SigningKeyConfig.php
│   └── OAuthConfig.php
├── Domain/                         # Wire-free canonical commerce & protocol models
│   ├── Common/                     # Money, MonetaryAmount, Unit, Measure, UnitPrice, LineItem,
│   │                               # Buyer, Address, Media, MediaPreview, MediaSource,
│   │                               # Link, Message, Signals, Policy, Attribution, Action, JsonObject
│   ├── Catalog/                    # Product, ProductVariant, VariantOption, PriceRange,
│   │                               # CatalogSearchQuery, CatalogSearchResult, CatalogLookupQuery, ProductQuery
│   ├── Cart/                       # Cart, CartCreateCommand, CartUpdateCommand, DiscountCode
│   ├── Checkout/                   # Checkout, CheckoutCreateCommand, CheckoutUpdateCommand,
│   │                               # CheckoutCompleteCommand, PaymentInstrument, FulfillmentSelection,
│   │                               # BuyerConsent, ConsentPurpose, PaymentAuthentication,
│   │                               # SplitPaymentConfig, InstrumentGroup, PaymentTerm, PaymentSchedule,
│   │                               # Ap2CheckoutMandate, OrderConfirmation
│   ├── Order/                      # Order, OrderLineItem, OrderQuantity, OrderLineStatus,
│   │                               # Adjustment, AdjustmentLineItem, OrderFulfillment
│   ├── Capability/                 # Permalink, Location, LocationSearchQuery, LoyaltyContext,
│   │                               # AskQuery, AskAnswer (forward-ready #279)
│   ├── Profile/                    # BusinessProfile, PlatformProfile, CapabilityDescriptor,
│   │                               # CapabilityRequirements, VersionRange, PaymentHandlerDescriptor,
│   │                               # ServiceEndpoint, CachedPlatformProfile
│   ├── Negotiation/                # NegotiatedCapabilities, NegotiationSession
│   ├── Identity/                   # OAuthAuthorizationRequest, OAuthTokenRequest, OAuthTokenResponse,
│   │                               # OAuthMetadata, OAuthState
│   ├── Security/                   # PublicSigningKey, ManagedSigningKey, AgentKeyDirectory,
│   │                               # SignatureVerificationResult, MandateVerificationResult
│   ├── Webhook/                    # OrderWebhookDelivery, WebhookDispatchResult
│   └── Http/                       # HttpRequest, HttpResponse, TransportRequest, TransportResponse
├── Enum/                           # UcpProtocolVersion, UcpCapability, Transport, SignaturePolicy,
│   │                               # PlatformPolicy, SignatureAlgorithm, UcpResponseStatus,
│   │                               # OrderLineStatus, VersionNegotiationOutcome
├── Error/                          # ProtocolErrorCode, ProtocolErrorDescriptor, ProtocolErrorCatalog,
│   │                               # JsonRpcErrorRenderer + typed Exception hierarchy
├── Event/                          # Domain & observability events (VersionNegotiationObservedEvent,
│   │                               # SignatureVerificationFailedEvent, OrderWebhookDispatchedEvent, ...)
├── Protocol/                       # Versioned Protocol Pack system (THE KEY v1 INNOVATION)
│   ├── ProtocolPackInterface.php
│   ├── ProtocolPackRegistry.php
│   ├── WireDecoderInterface.php
│   ├── WireEncoderInterface.php
│   ├── ProfileWireCodecInterface.php
│   ├── ProtocolSpecMetadata.php
│   └── Version/
│       ├── V20260825/              # Primary 2026-08-25 pack (spec, encoders, decoders, schemas)
│       └── V20260408/              # N-1 2026-04-08 pack (spec, encoders, decoders, schemas)
├── Kernel/                         # Unified transport-neutral request pipeline
│   ├── UcpKernel.php
│   ├── UcpOperationBus.php         # Public seam for REST, A2A, Embedded, and host MCP runtimes
│   ├── OperationCall.php
│   ├── OperationResult.php
│   ├── OperationRegistry.php       # Self-registering capability modules (no giant match!)
│   ├── CapabilityModuleInterface.php
│   ├── OperationDefinition.php
│   ├── RequestContext.php
│   ├── ResponseEnvelopeAssembler.php
│   ├── ToolDescriptorGenerator.php # Generates MCP/A2A tool schemas from OperationRegistry
│   └── Pipeline/                   # Ordered middleware stages
│       ├── TransportAvailabilityStage.php
│       ├── BodySizeLimitStage.php
│       ├── ProtocolVersionStage.php
│       ├── AgentProfileStage.php
│       ├── SignatureVerificationStage.php
│       ├── IdempotencyStage.php
│       ├── CapabilityNegotiationStage.php
│       └── ResponseSigningStage.php
├── Module/                         # Built-in self-contained capability modules
│   ├── CatalogModule.php
│   ├── CartModule.php
│   ├── CheckoutModule.php
│   ├── DiscountModule.php
│   ├── OrderModule.php
│   ├── TokenizationModule.php
│   ├── IdentityLinkingModule.php
│   ├── PermalinkModule.php         # #278
│   ├── LocationModule.php          # #278
│   ├── LoyaltyModule.php           # #278
│   └── Ap2MandateModule.php        # #212
├── Provider/                       # Clean, single Commerce Provider SPI (replaces Contract+Adapter duplication)
│   ├── CatalogProviderInterface.php
│   ├── CartProviderInterface.php
│   ├── CheckoutProviderInterface.php
│   ├── OrderProviderInterface.php
│   ├── DiscountProviderInterface.php
│   ├── PaymentHandlerInterface.php
│   ├── TokenizationProviderInterface.php
│   ├── IdentityLinkingProviderInterface.php
│   ├── PermalinkProviderInterface.php
│   ├── LocationProviderInterface.php
│   ├── LoyaltyProviderInterface.php
│   └── Extension/                  # ProfileContributor, CheckoutRequestValidator,
│                                   # CheckoutResponseAugmenter, OrderWebhookEnricher,
│                                   # PaymentMandateVerifier, EmbeddedPageRenderer
├── Security/                       # RFC 9421, RFC 9530, RFC 7638, RFC 8785 JCS, SD-JWT+KB
│   ├── Rfc9421RequestSigner.php
│   ├── Rfc9421RequestVerifier.php
│   ├── Rfc9421ResponseSigner.php
│   ├── EcdsaSignatureCodec.php
│   ├── Ed25519KeyCodec.php
│   ├── ContentDigestService.php
│   ├── JwkThumbprint.php
│   ├── JcsCanonicalizer.php
│   ├── SdJwtMandateVerifier.php    # #212
│   ├── DetachedJwsSigner.php       # #212
│   ├── SignatureComponentResolver.php
│   ├── UrlSafetyValidator.php
│   └── SpecialUseAddress.php
├── Repository/                     # Tenant-scoped replaceable storage contracts
│   ├── ManagedSigningKeyRepositoryInterface.php
│   ├── IdempotencyRepositoryInterface.php
│   ├── NegotiationSessionRepositoryInterface.php
│   ├── PlatformProfileCacheRepositoryInterface.php
│   ├── DiscoveryBudgetRepositoryInterface.php
│   ├── AgentKeyDirectoryCacheRepositoryInterface.php
│   ├── OAuthStateRepositoryInterface.php
│   └── SignatureNonceRepositoryInterface.php
├── Service/                        # Public replaceable infrastructure service contracts
│   ├── RuntimeConfigResolverInterface.php
│   ├── PublicRequestUriResolverInterface.php   # #213
│   ├── SchemaValidatorInterface.php
│   ├── ProfileBuilderInterface.php
│   ├── CapabilityNegotiatorInterface.php
│   ├── AgentProfileFetcherInterface.php
│   ├── AgentKeyDirectoryFetcherInterface.php
│   ├── SigningKeyManagerInterface.php
│   ├── OrderWebhookPublisherInterface.php
│   ├── HttpClientInterface.php
│   ├── EventDispatcherInterface.php
│   ├── DiagnosticLoggerInterface.php           # #218 (zero-dep logging seam)
│   └── ClockInterface.php                      # Deterministic time for crypto/TTL testing!
└── Internal/                       # Non-BC default implementations
```

---

### 3.2 Multi-Version Protocol Pack System (N & N−1 Side-by-Side)

How UCP multi-version actually works per the specification (and tested by `shopware/ucp-conformance-agent`):

1. `GET /.well-known/ucp` serves the merchant's **primary** protocol version (e.g., `2026-08-25`) and lists any additional enabled versions in `ucp.supported_versions`:
   ```json
   {
     "ucp": {
       "version": "2026-08-25",
       "supported_versions": {
         "2026-04-08": "https://shop.example/.well-known/ucp/2026-04-08"
       }
     }
   }
   ```
2. `GET /.well-known/ucp/2026-04-08` serves a **complete, self-contained leaf profile** (no `supported_versions` field per conformance rule!) whose `ucp.version` is `"2026-04-08"`, uses `signing_keys[]`, uses `dev.ucp.shopping.*` payment namespaces, and points its REST/A2A/Embedded endpoints at `/ucp/2026-04-08/v1`, `/ucp/2026-04-08/agent-card.json`, `/ucp/2026-04-08/embedded`.
3. Every versioned route prefix binds the request to its exact `ProtocolPackInterface`:

```php
interface ProtocolPackInterface
{
    public function version(): UcpProtocolVersion;
    public function spec(): ProtocolSpecMetadata;
    public function profileCodec(): ProfileWireCodecInterface;
    public function wireDecoder(): WireDecoderInterface;
    public function wireEncoder(): WireEncoderInterface;
    public function schemaRootDirectory(): string;
    public function mapCapabilityName(UcpCapability $capability): string;
    public function resolveOperationSchema(string $operation, SchemaDirection $direction): SchemaReference;
}
```

```mermaid
flowchart LR
    Agent202608["Agent (2026-08-25)"] -->|"/.well-known/ucp + /ucp/v1/*"| Pack08["ProtocolPack V20260825"]
    Agent202604["Agent (2026-04-08)"] -->|"/.well-known/ucp/2026-04-08 + /ucp/2026-04-08/v1/*"| Pack04["ProtocolPack V20260408"]
    Pack08 -->|"decode → canonical Domain"| Kernel["UcpKernel & OperationBus"]
    Pack04 -->|"decode → canonical Domain"| Kernel
    Kernel --> Providers["Single Commerce Provider Impl (Shopware / Merchant App)"]
    Providers -->|"canonical Domain"| Kernel
    Kernel -->|"encode via request's Pack"| Pack08
    Kernel -->|"encode via request's Pack"| Pack04
```

**What this buys us:**
- **Zero version branches in merchant/Shopware code.** A Shopware adapter returns `Order` or `Checkout` once; `V20260825\WireEncoder` emits `2026-08-25` shapes (`keys[]`, reverse-DNS consent, `dev.ucp.common.payment.*`, structured fulfillment description, `cart.update` without `id`) while `V20260408\WireEncoder` emits `2026-04-08` shapes (`signing_keys[]`, boolean consent, `dev.ucp.shopping.*`, `allows_*` fulfillment flags, `cart.update` with `id`).
- **Exact version enforcement stays strict.** A `2026-04-08` agent hitting the `2026-08-25` endpoint still gets `422 version_unsupported` (observed via `VersionNegotiationObservedEvent`). It must use the `2026-04-08` profile URI advertised in `supported_versions`.
- **Single-version operators pay zero cost.** Configuring `enabled_versions: ['2026-08-25']` disables the `2026-04-08` mount completely (returns `404` and omits `supported_versions`).
- **Next UCP release (`#279`) is purely additive.** Adding `V202612xx` or `V2027xxxx` means adding a new folder under `Protocol/Version/`, wiring its schemas + codec, and flipping `primary_version` when ready. Existing `2026-08-25` integrations keep running untouched during migration!

---

### 3.3 Canonical Domain Model (Wire-Free)

> **Upstream Benchmark (`python-sdk` & `js-sdk`):** The official [`python-sdk`](https://github.com/Universal-Commerce-Protocol/python-sdk) and [`js-sdk`](https://github.com/Universal-Commerce-Protocol/js-sdk) are generated **wire-DTO-only** libraries (Pydantic / Zod) that release a breaking `YYYYMMDD.MINOR.PATCH` package per spec snapshot and ship no server runtime, signing, negotiation, or storage. Because `ucp-php-sdk` is a full merchant server SDK consumed by Symfony apps and Shopware, v1 deliberately keeps **hand-crafted, wire-free canonical Domain Models** paired with versioned `ProtocolPack` codecs — insulating host adapters from UCP wire renames — while adopting upstream's **validate-first**, **tolerant-reader**, and **open-union fallback** patterns.

All domain models under `Ucp\Sdk\Domain\*` are `final readonly class` value objects (PHP 8.2+) with **strict typing, no `toArray()` wire hacks, and full UCP `2026-08-25` richness**:

- **Validate-First, Tolerant-Reader & Open Unions:** Incoming payloads are validated against the compiled Draft 2020-12 JSON Schema **before** decoding. Decoders then act as tolerant readers: unknown forward-compatible fields added within a spec date are preserved in an isolated `extensions: array<string, mixed>` property (never flattened via `array_merge($data, $extra)` over core keys!), and open discriminated unions (`FulfillmentDestination`, `FulfillmentMethod`, `PaymentInstrument`, `Action`) provide typed known variants plus an explicit `Custom*` / fallback variant carrying the unrecognized `type` and raw `payload`.
- **JSON Object Preservation (`JsonObject`):** Explicit `JsonObject` wrapper (serializing via `\stdClass` when empty) eliminates the classic PHP `[]` vs `{}` ambiguity in `ucp.services`, `ucp.payment_handlers`, `capabilities`, and idempotency replays!
- **Catalog (`#100`, `#274`, `#276`):**
  - `Product(id, title, description, variants: non-empty-list<ProductVariant>, media: list<Media>, policies: list<Policy>, quantityUnit, unitPrice, actions: list<Action>, metadata)` — `priceRange()` is computed directly from `variants` (`min` / `max`), never degenerate when multiple variants exist!
  - `ProductVariant(id, title, price: MonetaryAmount, description, options: array<string, string>, available: bool, stockQuantity, sku, media: list<Media>, quantityUnit, unitPrice, listPrice: ?MonetaryAmount)` *(already forward-ready for `#279` `list_price`!)*.
  - `Media(type, url, altText, name, width, height, duration, preview: ?MediaPreview, sources: list<MediaSource>)`.
- **Cart (`#224`, `#275`, `#276`):**
  - `CartCreateCommand(lineItems, discountCodes, buyer, context, signals, attribution)`.
  - `CartUpdateCommand(id, lineItems, discountCodes, buyer, context, signals, attribution)`.
  - `Cart(id, currency, lineItems, totals, appliedDiscounts, messages, links, policies, actions, loyalty, expiresAt, buyer, metadata)`.
- **Checkout & Payments (`#212`, `#261`, `#270`, `#275`, `#276`, `#277`):**
  - `PaymentInstrument(id, handlerId, type, credential, display: ?PaymentInstrumentDisplay, billingAddress, selected: bool, groupId: ?string)`.
  - `Checkout` carries `actions: list<Action>`, `policies: list<Policy>`, `paymentAuthentication: ?PaymentAuthentication`, `splitPayments: ?SplitPaymentConfig`, `paymentTerms: ?PaymentTerms`, `ap2MerchantAuthorization: ?string`, `loyalty: ?LoyaltyContext`, `fulfillment`, `buyerConsent`, `discounts`, `totals`, `messages`, `links`, `continueUrl`, `orderConfirmation`.
- **Order & Webhooks (`#271`, `#273`):**
  - `OrderLineItem(id, item, quantity: OrderQuantity(original, total, fulfilled), totals, status: OrderLineStatus, parentId)`.
  - `Order(id, checkoutId, currency, lineItems, totals, fulfillment, adjustments, permalinkUrl, buyer, policies, messages, links, createdAt)`.
  - `OrderWebhookPublisherInterface::publish(Order $order, string $targetUrl, RuntimeConfig $config, ?string $eventId = null, ?UcpProtocolVersion $targetVersion = null): WebhookDispatchResult` — encodes the real UCP `order` document with its `ucp` envelope!
- **Additional Capabilities (`#278`, `#279`):**
  - `Permalink(url, cartId, expiresAt)` (`dev.ucp.shopping.permalink`).
  - `Location(id, name, address, geo, hours, services, distance)` (`dev.ucp.common.location.search` / `.lookup`).
  - `LoyaltyContext(programId, memberId, tier, pointsBalance, rewards)` (`dev.ucp.common.loyalty`).
  - Forward-ready stubs/interfaces for `dev.ucp.common.ask` (`#279`).

---

### 3.4 Unified Request Pipeline & Transport Layer

Every HTTP request entering ANY UCP transport passes through **one** `UcpKernel` pipeline:

```mermaid
flowchart TD
    Req["Incoming HTTP Request"] --> Uri["PublicRequestUriResolverInterface (#213)"]
    Uri --> S1["1. TransportAvailabilityStage (#242)"]
    S1 --> S2["2. BodySizeLimitStage (413)"]
    S2 --> S3["3. ProtocolVersionStage (route Pack + VersionNegotiationObservedEvent)"]
    S3 --> S4["4. AgentProfileStage (UCP-Agent + PlatformPolicy + SSRF + Budget + Profile Schema #219)"]
    S4 --> S5["5. SignatureVerificationStage (RFC 9421, optional created #229, log policy #218, exact codes #219)"]
    S5 --> S6["6. IdempotencyStage (scoped tenant+agent+op+key #223, replay before nonce #220)"]
    S6 --> S7["7. CapabilityNegotiationStage (version ranges + 2026-08-25 payment handlers #269)"]
    S7 --> S8["8. OperationDispatchStage (decode → validate → handler → AP2 → envelope w/ handlers #270 → encode → validate)"]
    S8 --> S9["9. ResponseSigningStage (RFC 9421 @status + req bindings, covers replays too)"]
    S9 --> Res["Transport Response (REST / A2A JSON-RPC / Embedded HTML+CSP / Host MCP)"]

    S1 -. error .-> Err["ProtocolErrorCatalog → REST or JSON-RPC Renderer (#219, #230, #254)"]
    S4 -. error .-> Err
    S5 -. error .-> Err
    S6 -. error .-> Err
    S7 -. error .-> Err
    S8 -. error .-> Err
```

**Transport-Specific Contracts:**
- **REST (`/ucp/v1/*` and `/ucp/{version}/v1/*`):** Enforces `Transport::Rest` (`#242`), serves `POST /catalog/search`, `POST /catalog/lookup`, `POST /catalog/product`, `POST/GET/PUT/DELETE /carts`, `POST/GET/PUT/POST-complete/POST-cancel /checkout-sessions`, `GET /orders/{id}`, `POST /tokenize`, `POST /permalinks`, `POST /locations/search`, `POST /locations/lookup`.
- **A2A (`/.well-known/agent-card.json` + `/ucp/a2a`, plus versioned mounts) (`#239`, `#254`):**
  - Profile `services.dev.ucp.shopping` `a2a` transport advertises `endpoint: "<base>/.well-known/agent-card.json"` (the agent card URL, per spec!).
  - Agent card includes `capabilities.extensions` declaring the UCP extension URI (`https://ucp.dev/{version}/specification/reference`) and JSON-RPC `url: "<base>/ucp/a2a"`.
  - `POST /ucp/a2a` handles `X-A2A-Extensions`, parses JSON-RPC 2.0 `message/send` (mapping UCP A2A data-part actions like `create_checkout`, `add_to_checkout`, `update_checkout`, `complete_checkout`, `get_checkout`, `search_catalog`, `create_cart`, etc. onto `UcpOperationBus` and returning A2A `Message`/`Task` with `data` parts carrying the UCP response!).
  - **Every refusal** (including pre-body auth/profile/size failures) returns a **JSON-RPC 2.0 error envelope** with `id: null` and `error.code` from `ProtocolErrorCatalog` (`#254`).
- **Embedded (`/ucp/embedded/{cart|checkout|payment-action}/{id}`) (`#263`, `#275`):**
  - **ALWAYS** sets `Content-Security-Policy: frame-ancestors 'self' <allowed origins>` on every embedded response — with or without an `Origin` header — and **NEVER** sets `X-Frame-Options: SAMEORIGIN`.
  - Sets `Access-Control-Allow-Origin: <origin>` + `Vary: Origin` only when an allowlisted `Origin` header is present; rejects disallowed `Origin` headers with `403`.
- **MCP (Metadata + Reusable Execution Seam, No Server Runtime in Shared SDK):**
  - Shared SDK publishes MCP endpoint metadata in discovery when configured, provides `ToolDescriptorGenerator` (exposing structured object `payload` + `id` schemas from `OperationRegistry`), `UcpOperationBus`, and `JsonRpcErrorRenderer`.
  - Host apps (Shopware Store API MCP proxy, or our example app's reference MCP controller) wire their own streamable-HTTP/session transport directly onto `UcpOperationBus` in ~60 lines!
- **Identity Linking / OAuth 2.0 + PKCE:**
  - `GET /.well-known/oauth-protected-resource` (RFC 9728, declaring `authorization_servers`), `GET /.well-known/oauth-authorization-server` (RFC 8414, declaring `issuer`, `authorization_endpoint`, `token_endpoint`, `code_challenge_methods_supported: ['S256']`, `authorization_response_iss_parameter_supported: true`), authorization endpoint, and token endpoint enforcing PKCE `code_verifier` validation (required by `ucp-conformance-agent`'s `identity` journey!).

---

### 3.5 Unified Capability & Provider SPI (No More 3x Duplication)

In 0.0.x, adding one capability meant writing `FooCapabilityInterface`, `FooAdapterInterface`, `AdapterBackedFooCapability`, updating `ShoppingOperationExecutor`, `HttpPayloadMapper`, `UcpCapability`, `ShoppingOperationToolSchemas`, `A2aController`, and `UcpSdkExtension`.

In **v1**:
1. **Commerce platforms implement ONE interface per capability** — e.g. `CatalogProviderInterface`, `CartProviderInterface`, `CheckoutProviderInterface`, `OrderProviderInterface`, `LocationProviderInterface`, `PermalinkProviderInterface`, `LoyaltyProviderInterface`.
2. **Each capability is a self-contained `CapabilityModuleInterface`** shipped by `core` (e.g., `CatalogModule`, `CartModule`, `CheckoutModule`, `OrderModule`, `LocationModule`, `PermalinkModule`, `LoyaltyModule`, `Ap2MandateModule`).
   - A module declares: its `UcpCapability` ID, its `OperationDefinition[]` (operation name, HTTP route, HTTP method, idempotency flag, request/response schema names, MCP tool name, A2A action names), and its execution closure delegating to the registered `ProviderInterface`.
   - When a host app registers a `CatalogProviderInterface` service in Symfony, autoconfiguration automatically activates `CatalogModule`, advertises `dev.ucp.shopping.catalog.search` and `dev.ucp.shopping.catalog.lookup` in discovery, registers its operations in `OperationRegistry`, generates its MCP tool schemas, and wires its A2A actions!
3. **Custom / third-party capabilities** (e.g., vendor extensions or future `dev.ucp.common.ask`) just implement `CapabilityModuleInterface` and tag it — **zero core edits required**.

---

### 3.6 Grouped Immutable Configuration (`#192`)

Replace the 29-param `UcpSdkConfiguration` and 13-param `RuntimeConfiguration` with a clean, nested `readonly` tree:

```php
final readonly class RuntimeConfig
{
    public function __construct(
        public ProtocolConfig $protocol,
        public SecurityConfig $security,
        public TransportConfig $transport,
        public DiscoveryConfig $discovery = new DiscoveryConfig(),
        public IdempotencyConfig $idempotency = new IdempotencyConfig(),
        public WebhookConfig $webhooks = new WebhookConfig(),
        public SigningKeyConfig $signingKeys = new SigningKeyConfig(),
        public OAuthConfig $oauth = new OAuthConfig(),
        public ?string $tenantId = null,
    ) {}

    public static function builder(string $baseUri): RuntimeConfigBuilder { ... }
}
```

| Sub-config | Fields |
|---|---|
| `ProtocolConfig` | `primaryVersion: UcpProtocolVersion`, `enabledVersions: list<UcpProtocolVersion>`, `baseUri: string`, `enabledCapabilities: list<string>`, `externalSupportedVersions: array<string, string>` |
| `SecurityConfig` | `signaturePolicy: SignaturePolicy`, `responseSigningEnabled: bool`, `signatureMaxLifetimeSeconds: int`, `platformPolicy: PlatformPolicy`, `allowedProfileHosts: list<string>`, `allowedAgentDomains: list<string>`, `maxRequestBodyBytes: int`, `ap2Enabled: bool` |
| `TransportConfig` | `enabled: list<Transport>`, `endpoints: array<string, string>`, `allowedEmbeddedOrigins: list<string>` |
| `DiscoveryConfig` | `profileCacheMaxAge: int` (floor ≥ 60), `platformProfileCacheTtl: int`, `platformProfileCacheMaxEntries: int`, `negotiationSessionTtl: int`, `budget: DiscoveryBudget`, `developmentMode: bool` |
| `IdempotencyConfig` | `required: bool`, `ttlSeconds: int`, `maxStoredResponseBytes: int` |
| `WebhookConfig` | `timeoutSeconds: int`, `maxResponseBodyBytes: int`, `maxRetries: int` |
| `SigningKeyConfig` | `defaultKid: string`, `algorithm: SignatureAlgorithm`, `retireAfter: string`, `retiredRetention: string` |
| `OAuthConfig` | `authorizationCodeTtlSeconds: int`, `issuer: ?string` |

Symfony's YAML tree maps **1:1** to these sub-configs — zero positional parameter drift forever.

---

### 3.7 Real JSON Schema 2020-12 Validation (Powered by Upstream `ucp-schema` + `opis/json-schema`)

- **Drop the 727-line hand-rolled JSON-Schema subset**, **drop recursive `$ref` cycle-cutting placeholders**, and **retire the ~1,000-line custom PHP `ucp_request` projector (`tools/sync-ucp-schemas.php`)**!
- **Build-Time Compilation via Upstream [`ucp-schema`](https://github.com/Universal-Commerce-Protocol/ucp-schema) + `ucp-lock.json`:**
  - Adopt the exact pattern used by official `python-sdk` and `js-sdk`: pin the upstream `ucp` commit SHAs and `ucp-schema` version in a single `ucp-lock.json` at the repo root.
  - Run `ucp-schema resolve --bundle` (inside a lightweight Docker tooling image) at schema-sync time to emit authoritative, self-contained Draft 2020-12 schema bundles under `packages/core/resources/schema/compiled/<version>/` for BOTH `2026-04-08` and `2026-08-25` (while keeping `pinned/<version>/` as the human-reviewable snapshot).
  - Because `ucp-schema` is upstream's own normative compiler for `allOf` capability composition and directional `ucp_request` / `ucp_response` visibility, our schemas can **never** drift from upstream's resolution semantics, and `$defs`, `if`/`then`/`else`, `dependentRequired`, and recursive `$ref`s remain 100% intact (0 cycle placeholders).
- **In-Memory Runtime Validation via `opis/json-schema: ^2.3`:**
  - In `packages/symfony-bundle`, wire `OpisSchemaValidator` backed by `opis/json-schema: ^2.3` (full Draft 2020-12, zero silent passes) loading the pre-compiled bundles in memory once per worker — matching the exact startup-bundle + per-request validation flow recommended by `python-sdk` (`jsonschema`) and `js-sdk` (`Ajv2020`).
  - `packages/core` remains strictly zero-dependency (declaring `SchemaValidatorInterface` only).
- **Namespace Authority Binding (from `ucp-schema`):**
  - Enforce that every capability, service, and payment handler `schema` URL origin matches its reverse-DNS namespace authority (e.g., `dev.ucp.*` schemas MUST originate from `ucp.dev`) inside `AgentProfileStage` / `ProfileCodec`.
- **What Gets Validated:**
  1. Every incoming **platform profile** against `profile.json` + namespace authority binding (on failure → `422 profile_malformed`, `#219`).
  2. Every operation **request** (before tolerant-reader decoding!) and **response** against the request's `ProtocolPack` Draft 2020-12 bundle.
  3. Every outbound **order webhook** payload against `shopping/order.json` before dispatch (`#271`).
  4. In CI, validate our generated business profiles AND all golden request/response/webhook fixtures directly with **`ucp-schema validate`** as an independent Rust oracle!

---

### 3.8 Security, Signatures, Idempotency & Error Catalog

1. **RFC 9421 Request Verification (`#218`, `#219`, `#229`):**
   - Supported algorithms: `ES256` (`ecdsa-p256-sha256`, mandatory), `ES384` (`ecdsa-p384-sha384`, optional), `EdDSA` (`ed25519`, optional).
   - Fixed-width raw `r||s` ECDSA only (64 / 96 bytes — drop the temporary 0.0.x DER fallback in v1!).
   - **`created` is optional** on default UCP signatures (`#229`); `expires` is optional; when present, enforce clock-skew & `signatureMaxLifetimeSeconds`.
   - Web Bot Auth (`tag="web-bot-auth"`, `Signature-Agent` dictionary + `;key` binding, RFC 7638 JWK SHA-256 thumbprint `keyid`) supported cleanly alongside default UCP signatures.
   - `Content-Digest` (RFC 9530) required iff request has non-empty body; bodyless requests omit it.
   - `SignaturePolicy::Log` logs structured warning via `DiagnosticLoggerInterface` with `error_code`, `reason`, `keyid`, `profile_uri`, `request_id` (`#218`).
2. **Idempotency & Replay Protection (`#220`, `#223`):**
   - Idempotency key scope is **`(tenantId, platformProfileUri, operationName, idempotencyKey)`** (`#223`).
   - Request fingerprint hashes `(method, canonicalPublicPath, sortedQuery, rawBody)`.
   - On mutating operations (`cart.*`, `checkout.*`, `permalink.create`):
     - Signature verification validates cryptographic authenticity + freshness (if `created`/`expires` present), **without** burning a single-use signature nonce (`#220`).
     - `IdempotencyStage` then checks storage:
       - Same scope + same fingerprint + completed → replay stored status & exact wire JSON with `Idempotency-Replay: 1` (and re-sign response if response signing is on!).
       - Same scope + different fingerprint → `409 idempotency_conflict`.
       - Same scope + in-flight → `409 idempotency_conflict` (or `425`/`409` per spec).
   - Signature replay nonce guard applies only when `nonce` parameter is explicitly sent or on non-idempotent signed requests where replay protection is explicitly configured.
3. **Outbound Order Webhooks (`#240`, `#241`, `#271`, `#272`):**
   - Body: canonical `Order` encoded by target version's `WireEncoder` with full `ucp` envelope (`#271`).
   - Delivery ID: unique `Webhook-Id` (`msg_<uuidv7>`) generated per publish call (or caller-supplied `$eventId`), reused **only** across retries of that single publish attempt (`#241`).
   - Headers: `Webhook-Id`, `Webhook-Timestamp`, `Content-Type: application/json`, `Content-Digest`, `Signature-Input`, `Signature`, optional `UCP-Agent`.
   - Signature covered components: `("@method" "@authority" "@path" "content-digest" "content-type" "webhook-id" "webhook-timestamp")` (+ `"ucp-agent"` when present), with `created` and `keyid`, and **no `alg` parameter** (`#240`, forward-aligned with `#279` / `ucp#659`).
   - Destination safety: validated via `UrlSafetyValidator` honoring `RuntimeConfig::security->platformPolicy` and `allowedAgentDomains` (`#272`).
4. **AP2 Mandates (`#212`):**
   - Capability `dev.ucp.common.payment.ap2_mandate`.
   - When negotiated, `Ap2MandateModule` automatically computes detached JWS `ap2.merchant_authorization` over JCS-canonicalized checkout payload (RFC 8785) signed with the merchant's active signing key.
   - On `checkout.complete`, requires `ap2.checkout_mandate`, verifies SD-JWT + Key Binding JWT (KB-JWT) against the platform's published JWK and verifies the embedded checkout payload matches the checkout & `merchant_authorization`, and passes `payment_mandate` untouched to the payment handler.
5. **Single `ProtocolErrorCatalog` (`#219`, `#230`, `#254`):**

| Condition | UCP Error Code | REST HTTP Status | JSON-RPC Code | Business Outcome (200 envelope)? |
|---|---|---|---|---|
| Missing signature headers (`strict`) | `signature_missing` | `401` | `-32000` | No |
| Invalid signature / expired / unknown tag | `signature_invalid` | `401` | `-32000` | No |
| Signing `kid` not found in profile/directory | `key_not_found` | `401` | `-32000` | No |
| Body `Content-Digest` mismatch | `digest_mismatch` | `400` | `-32600` | No |
| Unsupported signature algorithm | `algorithm_unsupported` | `400` | `-32600` | No |
| Missing/invalid `UCP-Agent` URL | `invalid_profile_url` | `422` | `-32001` | No |
| Profile host not trusted / blocked by policy | `profile_not_trusted` | `403` | `-32000` | No |
| Profile fetch failed / HTTP error / timeout | `profile_unreachable` | `424` | `-32001` | No |
| Profile fetch rate-limited by discovery budget | `profile_unreachable` | `503` (+ `Retry-After`) | `-32000` (+ `data.retry_after`) | No |
| Profile JSON violates `profile.json` schema | `profile_malformed` | `422` | `-32001` | No |
| Protocol version not served at endpoint | `version_unsupported` | `422` | `-32001` | No |
| Empty capability intersection | `capabilities_incompatible` | `200` | `-32000` (or tool error) | **Yes** (`ucp.status = "error"`) |
| Cart / Checkout / Order / Product not found (`#230`) | `not_found` | `200` | tool business error | **Yes** (`ucp.status = "error"`) |
| Out of stock / invalid discount / business rule | domain code (`out_of_stock`, `discount_invalid`, ...) | `200` | tool business error | **Yes** (`ucp.status = "error"`) |
| Reused `Idempotency-Key` with different payload | `idempotency_conflict` | `409` | `-32000` | No |
| Body exceeds `maxRequestBodyBytes` | `payload_too_large` | `413` | `-32600` | No |
| Schema / request validation error | `invalid_request` | `422` | `-32602` | No |
| Unexpected internal fault (never leak details!) | `internal_error` | `500` | `-32603` | No |

---

### 3.9 Safe Additive Storage & Multi-Tenancy (`#260`)

- **Every repository interface is tenant-aware from day one** (`?string $tenantId = null`) — no separate `TenantAware*RepositoryInterface` afterthought interfaces!
- **`IdempotencyRepositoryInterface`** primary key includes `(tenant_id, agent_profile_hash, operation, idempotency_key)` (`#223`).
- **`SchemaBootstrapper::ensureSchema()` (`#260`):**
  - Inspects existing tables via DBAL `SchemaManager`.
  - For missing SDK tables → runs `createTable()`.
  - For existing SDK tables → adds **only missing columns and missing indexes** (never emits `DROP COLUMN`, `DROP INDEX`, `DROP FOREIGN KEY`, or `DROP TABLE`).
  - Explicitly tested on SQLite, MySQL 8.4, MariaDB, and PostgreSQL 16 with custom host-added columns & indexes surviving repeated `ensureSchema()` runs!
- All sensitive values at rest (private signing keys, OAuth refresh tokens, stored idempotency response bodies) remain authenticated-encrypted (AEAD) and fail closed.

---

## 4. Complete Issue Parity Matrix (30 / 30 Open Issues)

Every single sub-issue of [#280](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/280), plus [#192](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/192) and [#260](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/260), is assigned to an explicit handoff packet:

| # | Issue | Category | v1 Architectural Resolution | Handoff |
|---|---|---|---|---|
| **#192** | Flat 29-param config objects | Core / Config | Nested `RuntimeConfig` + `RuntimeConfigBuilder` + 1:1 YAML config | **H01** |
| **#213** | Host supplies request URI for signatures | Core / Bundle | Public `PublicRequestUriResolverInterface` used everywhere | **H02, H09** |
| **#218** | `signature_policy: log` writes no log | Security | `DiagnosticLoggerInterface` + PSR-3 bridge in `SignatureVerificationStage` | **H03** |
| **#219** | Signature & profile error codes deviate | Error Table | Single `ProtocolErrorCatalog` + `profile.json` schema validation | **H02, H03, H04** |
| **#220** | Repeated signed request returns `401` | Pipeline | Idempotency replay runs before nonce rejection; mutating ops rely on idempotency | **H03, H04** |
| **#223** | Idempotency leaks across agents / ops | Idempotency | Composite key `(tenantId, platformProfileUri, operation, idempotencyKey)` | **H04** |
| **#229** | Default UCP signature without `created` fails | Security | Make `created` optional on default UCP signature shape | **H03** |
| **#230** | Missing cart returns `404` | Error Table | `ResourceNotFoundException` maps to HTTP `200` + UCP error envelope (`not_found`) | **H02, H05** |
| **#224** | Cart update ignores discount codes | Cart | `CartCreateCommand`/`CartUpdateCommand` carry `discountCodes` + codec wiring | **H05** |
| **#100** | `Catalog\Product` real variants & `price_range` | Catalog | `ProductVariant[]`, `VariantOption`, computed non-degenerate `PriceRange` | **H05** |
| **#274** | `Common\Media` rich fields | Catalog / Common | `Media` with `name`, `duration`, `MediaPreview`, `MediaSource[]` | **H05** |
| **#276** | `policies[]` snapshots & `attribution` | Shopping Common | `Policy` on Product/Cart/Checkout/Order; `Attribution` on inbound requests | **H05** |
| **#269** | 2026-08-25 platform payment handlers refused | Profile / Negotiation | Versioned profile decoder accepts `{id, version, spec, schema}` + negotiates by namespace & version | **H04, H06** |
| **#270** | Checkout responses answer empty `ucp.payment_handlers` | Checkout | `ResponseEnvelopeAssembler` always includes negotiated payment handlers on checkout responses | **H06** |
| **#261** | Payment instrument `id` & `display` dropped | Checkout | Canonical `PaymentInstrument` carries `id` and `PaymentInstrumentDisplay` | **H06** |
| **#212** | AP2 mandates extension | Checkout / Security | `Ap2MandateModule`: detached JWS `merchant_authorization` + SD-JWT/KB `checkout_mandate` verifier + `payment_mandate` pass-through | **H06** |
| **#275** | `actions[]` primitive & 3DS2 (`payment.authentication`) | Checkout / Actions | `Action[]` on Catalog/Cart/Checkout + 3DS2 DDC/Challenge models + embedded payment-actions support | **H06** |
| **#277** | `split_payments` & `payment.terms` | Checkout / Payments | `SplitPaymentConfig`, `InstrumentGroup`, `PaymentTerm`, `PaymentSchedule`, capability descriptors | **H06** |
| **#273** | `OrderView` hardcodes `fulfilled: 0` & `"processing"` | Order | `OrderLineItem` with `OrderQuantity(original, total, fulfilled)` & `OrderLineStatus` enum | **H07** |
| **#271** | Webhook sends `{event, order_id}` instead of UCP `order` | Order / Webhooks | `OrderWebhookPublisher` encodes full UCP `order` document with `ucp` envelope | **H07** |
| **#272** | Webhook dispatcher ignores `platformPolicy`/`allowedAgentDomains` | Order / Webhooks | Shared `UrlSafetyValidator` policy enforcement from `RuntimeConfig::security` | **H07** |
| **#240** | Webhook signature lacks components & emits `alg` | Order / Webhooks | Normative covered set (`@method`, `@authority`, `@path`, `content-digest`, `content-type`, `webhook-id`, `webhook-timestamp`, opt `ucp-agent`), no `alg` | **H07** |
| **#241** | Later `order.updated` repeats first `Webhook-Id` | Order / Webhooks | Unique `Webhook-Id` (`msg_<uuidv7>`) per event; reused only on retries of same delivery | **H07** |
| **#278** | `permalink`, `location`, and `loyalty` capabilities | Capabilities | Modular `PermalinkModule`, `LocationModule`, `LoyaltyModule` + Provider SPIs + routes + schemas | **H08** |
| **#242** | REST routes answer when `rest` disabled | Transports | `TransportAvailabilityStage` enforces `Transport::Rest` on all REST routes | **H09** |
| **#239** | A2A `message/send` unsupported + card/endpoint | Transports | Profile advertises agent card URL; card has UCP extension; `message/send` + `X-A2A-Extensions` | **H09** |
| **#254** | JSON-RPC error format for A2A refusals | Transports | `JsonRpcErrorRenderer` from `ProtocolErrorCatalog` wraps every refusal on `/ucp/a2a` | **H09** |
| **#263** | Embedded pages send `X-Frame-Options: SAMEORIGIN` | Transports | Always emit `CSP: frame-ancestors 'self' <allowed>` regardless of `Origin`; drop `X-Frame-Options: SAMEORIGIN` | **H09** |
| **#260** | `SchemaBootstrapper` drops custom columns/indexes | Storage | Strictly additive schema reconciler + multi-DB portability tests | **H10** |
| **#221** | Upstream conformance suite pin drift | Conformance / CI | Dual-oracle CI (`ucp-conformance-agent` + upstream suite) + automated drift check | **H12** |
| **#279** | Post-`2026-08-25` upstream spec changes | Forward-Compat | `ProtocolPack` architecture + forward-ready fields (`list_price`, webhook signing components, `AskProviderInterface` seam, cart-only checkout, email-authority identity) | **H02, H07, H12** |

---

## 5. Quality Gates & External Conformance Architecture

The single biggest lesson from `0.0.x`: **unit tests and self-signed tests CANNOT prove wire interoperability.** v1 enforces a **4-Tier Quality Pyramid**:

```mermaid
flowchart BT
    T1["Tier 1: Static & Package Hygiene (PR Blocking, ~30s)<br/>PHPStan Max · PHP-CS-Fixer · Require-Check (per package) · Unused-Deps · Core Zero-Dep Guard · Schema Sync Verify"]
    T2["Tier 2: Behavioral, Golden Vectors & Mutation (PR Blocking, ~3m)<br/>PHPUnit (PHP 8.2–8.5) · RFC 9421/7638/8785/SD-JWT Vectors · Draft 2020-12 Schema Tests · DBAL Portability (SQLite/MySQL/MariaDB/Postgres) · Dead-Code · Complexity Ratchet · Coverage Gate · Infection MSI"]
    T3["Tier 3: External Black-Box Conformance Oracles (PR Blocking, ~3m)<br/>shopware/ucp-conformance-agent (2026-08-25 + 2026-04-08, Grade A!) · Upstream UCP Conformance Suite · Live Webhook Receiver Verification"]
    T4["Tier 4: Release & Drift Governance (Scheduled + Pre-Tag)<br/>Weekly Spec-Drift Detector · Roave BC Check (vs base & vs latest v1.x tag) · Public API Snapshot · Full Mutation Sweep"]
    T1 --> T2 --> T3 --> T4
```

### Tier 1 — Static & Packaging Gates
- **PHPStan Level 9 (max)** across `packages/core/src`, `packages/symfony-bundle/src`, and `examples/merchant-symfony-app/src`.
- **PHP-CS-Fixer** (`composer cs:check`).
- **Standalone `require-check` per package**: installs `packages/core` and `packages/symfony-bundle` independently to guarantee zero undeclared dependencies.
- **`CoreDependencySurfaceTest`**: asserts `packages/core/composer.json` has zero external runtime packages (PHP + extensions only).
- **No-Hardcoded-Version & No-Hardcoded-URI Guard**: AST/regex check ensuring protocol version literals live ONLY in `UcpProtocolVersion` and `Protocol/Version/V*/`, and no bundle controller calls `$request->getUri()` directly (must go through `PublicRequestUriResolverInterface`).
- **`composer sync:verify`**: offline verification that `compiled/<version>/` bundles reproduce byte-for-byte from `pinned/<version>/` via the pinned `ucp-schema` version in `ucp-lock.json` (**0 cycle placeholders**).

### Tier 2 — Behavioral, External Vector, Storage & Mutation Gates
- **Published External Crypto Vectors (never self-generated!):**
  - RFC 9421 Appendix B test vectors + independently generated Python `cryptography` / `ucp-conformance-agent` signatures (ES256, ES384, EdDSA, short-r/short-s/high-bit ECDSA, WBA `Signature-Agent` + `tag="web-bot-auth"`, response `@status` + `req` bindings, webhook signatures).
  - RFC 7638 Section 3.1 worked JWK thumbprint example (byte-for-byte match).
  - RFC 8785 JCS canonicalization vectors (Unicode, float formatting, nested key sorting).
  - SD-JWT + KB-JWT vectors for AP2 mandates (`#212`).
- **Multi-Version Golden Wire Fixtures + `ucp-schema validate` Oracle:** For EVERY `ProtocolPack` (`V20260825`, `V20260408`), golden request/response/profile/webhook JSON fixtures are round-tripped through `WireDecoder` / `WireEncoder`, validated by `OpisSchemaValidator` in PHPUnit, **and** independently validated in CI by upstream's Rust `ucp-schema validate` CLI!
- **Storage Portability Suite:** Integration tests run in CI against **SQLite, MySQL 8.4, MariaDB 11, and PostgreSQL 16** — including an explicit `#260` regression test that adds a custom column + index to `ucp_signing_keys`, runs `SchemaBootstrapper::ensureSchema()` twice, and asserts both survive with data intact.
- **Dead-Code & Complexity Gates:** `shipmonk/dead-code-detector` + internal reference scanner + cognitive complexity ratchet (`tools/complexity-baseline.json` reset fresh for clean v1!).
- **Coverage & Mutation Gates (calibrated on the full merged v1 tree!):**
  - Line coverage gate on internal/runtime namespaces: **≥ 90%** (recalibrated once Wave 5 merges — never calibrated on a single branch).
  - `mutation:security` (RFC 9421, digests, JWK, URL safety, AP2 SD-JWT): **≥ 85% MSI / ≥ 85% Covered MSI** (`MUTATION_THREADS=4` in CI).
  - `mutation:protocol` (negotiation, idempotency, pipeline stages, error catalog): **≥ 80% MSI / ≥ 80% Covered MSI**.
  - `mutation:changed` on pull requests; `mutation:protocol`, `mutation:security` and `mutation:full` weekly, opening an issue on failure (decision G5).

### Tier 3 — External Black-Box Conformance Oracles (THE PROOF!)

#### Oracle A: [`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent) (Primary Blocking Gate)

We add a dedicated Docker Compose service `conformance-agent` (pinned to a tagged release in `.conformance-agent-version`) + TLS local proxy (Caddy with an internal dev CA so every URL is real `https://`, matching the kit's HTTPS hosting MUST!) + agent-profile HTTPS server:

1. **Pass 1 — Primary Version (`--spec-version 2026-08-25`):**
   - Runs ALL journeys: `j1`, `baseline`, `sig`, `j4`, `a2a`, `mcp`, `identity`, `adversarial`.
   - **Blocking assertions:**
     - `summary.grade == "A"` (`required_failures == 0`, `recommended_not_met == 0`, `blocked == 0`).
     - Every optional capability advertised by the merchant app (`ES384`, `EdDSA`, Web Bot Auth `tag="web-bot-auth"`, REST response signing) ALSO passes (`optional_not_supported == 0` on the reference merchant app!).
2. **Pass 2 — N−1 Simultaneous Version (`--spec-version 2026-04-08`):**
   - Runs against the **exact same booted merchant server**! The agent discovers `2026-04-08` from `ucp.supported_versions`, fetches the leaf profile at `/.well-known/ucp/2026-04-08`, and runs `j1`, `baseline`, `sig`, `j4`, `a2a`, `identity`, `adversarial` against `/ucp/2026-04-08/*`.
   - **Blocking assertion:** `summary.grade == "A"` (`required_failures == 0`, `recommended_not_met == 0`, `blocked == 0`).
3. **Pass 3 — Outbound Webhook & Embedded & AP2 Verification Script:**
   - Exercises the journeys not yet covered by `ucp-conformance-agent`:
     - Receives a live order webhook from the merchant app on a Python verifier server, verifies the RFC 9421 signature independently (no `alg`, exact covered components), validates body against `shopping/order.json`, triggers a second `order.updated` event, and asserts distinct `Webhook-Id` (`#241`) while retries keep the same `Webhook-Id`.
     - Requests `/ucp/embedded/cart/{id}` and `/ucp/embedded/checkout/{id}` **without** `Origin` header and asserts `Content-Security-Policy: frame-ancestors 'self' ...` and **absence** of `X-Frame-Options: SAMEORIGIN` (`#263`).
     - Completes an AP2-negotiated checkout with a Python-generated SD-JWT + KB-JWT mandate and verifies the merchant's detached JWS `ap2.merchant_authorization` (`#212`).

#### Oracle B: Upstream [`Universal-Commerce-Protocol/conformance`](https://github.com/Universal-Commerce-Protocol/conformance)
- **Removed** (decision C2 in [v1-decisions-log.md](../v1-decisions-log.md)). Previously: kept pinned in `.conformance-version`, running enforced modules in CI alongside `ucp-conformance-agent` to catch any upstream test additions (e.g., payment terms invariants, cart/checkout updates).

### Tier 4 — Governance & Drift
- Weekly `spec-drift.yml` checking `Universal-Commerce-Protocol/ucp`, `Universal-Commerce-Protocol/conformance`, and `shopware/ucp-conformance-agent` releases.
- Once `v1.0.0` is tagged: **Roave BC check** becomes strictly blocking against the `1.x` baseline with **zero unannounced breaks**, paired with `public-api:check`.

---

## 6. Plain Symfony Reference Merchant App (`examples/merchant-symfony-app`)

The plain Symfony merchant app is **both** the canonical onboarding reference for PHP/Symfony adopters **and** our live Grade-A conformance target.

### Design Principles
- **100% plain Symfony** (FrameworkBundle + UcpSdkBundle; zero Shopware dependencies).
- **Real HTTPS in Docker Compose:** A lightweight `caddy` (or `nginx`) sidecar terminates TLS with a generated local CA (`var/conformance-ca/ca.pem`), proxying:
  - `https://merchant.ucp.test` → `examples/merchant-symfony-app`
  - `https://agent.ucp.test` → static agent profile server (for `ucp-conformance-agent`)
  - `https://webhook.ucp.test` → live webhook verifier inbox
  - Passing `--ca-bundle var/conformance-ca/ca.pem` to `ucp-conformance-agent` tests **real production mode** (`profile_fetching_development_mode: false`, real HTTPS, real `Cache-Control: public, max-age=300`, real `allowed_profile_hosts: ['agent.ucp.test']`) — **zero dev-mode relaxations!**
- **Clear State Boundary:**
  - SDK infrastructure state (signing keys, idempotency, OAuth, profile cache, discovery budget, negotiation sessions, nonces) → Doctrine DBAL SQLite (or MySQL/Postgres via `UCP_STORAGE_DSN`).
  - Merchant domain state (products, carts, checkouts, orders, locations, loyalty members, permalinks) → clean JSON state store in `var/state`.

### Capabilities & Fixtures Included

| Area | Implemented Behavior in Reference App |
|---|---|
| **Multi-Version Discovery** | Serves `2026-08-25` at `/.well-known/ucp` with `supported_versions["2026-04-08"]` pointing to `/.well-known/ucp/2026-04-08`; publishes ES256 + ES384 + Ed25519 keys with RFC 7638 thumbprint `kid`s; `Cache-Control: public, max-age=300` |
| **Catalog** | Multi-variant products (e.g., Trail Jacket in S/M/L with distinct prices → real `price_range`, variant media, rich `Media` with `preview`/`sources`/`duration`, `quantity_unit`/`unit_price`, `policies[]`), plus deterministic out-of-stock SKU (`sku-out-of-stock`) |
| **Cart & Discounts** | Create/get/update/cancel; discount codes `SAVE10` (10%), `TEST1` (€5), `TEST2` (15%), invalid code returns business message (`200`); unknown cart returns `200` `not_found` (`#230`); carries `attribution` & `policies` |
| **Checkout & Payments** | Cart-to-checkout & direct line-item checkout; shipping (`standard`, `express`) & pickup fulfillment; reverse-DNS buyer consent; advertises synthetic card + wallet payment handlers (populated in `ucp.payment_handlers` `#270`); preserves instrument `id`/`display` (`#261`); supports split payments (`#277`), payment terms (`#277`), 3DS2 challenge `actions[]` trigger (`#275`), and AP2 mandate flow (`#212`) |
| **Orders & Webhooks** | Real per-line `OrderQuantity(original, total, fulfilled)` & `OrderLineStatus` (`#273`); simulation endpoint to advance fulfillment (triggers signed UCP `order` document webhooks with unique `Webhook-Id`s `#240`/`#241`/`#271`/`#272`) |
| **Optional Capabilities** | `permalink`, `location.search` / `location.lookup` (2 demo stores with hours & geo), `loyalty` (member tier & points) (`#278`) |
| **All Transports** | REST (`/ucp/v1/*` + `/ucp/2026-04-08/v1/*`), A2A (`/.well-known/agent-card.json` + `POST /ucp/a2a` with `message/send`), Embedded (`/ucp/embedded/*` with CSP `frame-ancestors`), Identity Linking (RFC 9728 + RFC 8414 + OAuth2 PKCE S256), AND a thin ~70-line **Reference MCP Controller** (`/ucp/mcp`) demonstrating how adopters wire streamable-HTTP MCP onto `UcpOperationBus` + `ToolDescriptorGenerator` + `JsonRpcErrorRenderer`! |

---

## 7. Execution Waves & Parallel Subagent Topology

**Branch & PR Discipline (Risk Mitigation):**
- Create a dedicated long-lived **`v1`** integration branch off `main`.
- **Every handoff (`H01`–`H13`) lands as its own focused, reviewed, CI-green PR targeting `v1`** — never as one mega-PR.
- To prevent merge conflicts and clobbered `var/reports/`, **every concurrent subagent MUST run in its own git worktree** with strict directory ownership.
- Wire `shopware/ucp-conformance-agent` against `examples/merchant-symfony-app` immediately as soon as `H09` + minimal `H11` boot, so every remaining Wave 4 fix is verified live against the black-box oracle.

```mermaid
flowchart TD
    W0["Wave 0 — Foundation<br/>H01: Repo Reset, Config VOs, PHP 8.2, Skeleton"]
    W1A["H02: Kernel Pipeline, Error Catalog & ProtocolPack Core"]
    W1B["H03: Security & Crypto Engine (RFC 9421, WBA, AP2 Crypto)"]
    W1C["H10: Additive Storage & DBAL Adapters"]
    W2A["H04: Profile Discovery, Negotiation, Idempotency & Schema Validator"]
    W2B["H05: Catalog, Cart, Common Models & Modules"]
    W2C["H06: Checkout, Payments, Actions, 3DS2, Split/Terms & AP2 Module"]
    W2D["H07: Order Domain & Webhook Publisher"]
    W2E["H08: Optional Modules (Permalink, Location, Loyalty)"]
    W3A["H09: Symfony Bundle, Transports (REST/A2A/Embedded/OAuth) & CLI"]
    W4A["H11: Plain Symfony Reference Merchant App (HTTPS + All Features)"]
    W4B["H12: Quality Gates, Conformance Agent CI & Spec-Drift"]
    W5A["H13: Docs, Migration Guide & Shopware Integration Blueprint"]

    W0 --> W1A & W1B & W1C
    W1A & W1B & W1C --> W2A
    W1A --> W2B & W2C & W2D & W2E
    W1B --> W2C & W2D
    W2A & W2B & W2C & W2D & W2E --> W3A
    W3A --> W4A & W4B
    W4A & W4B --> W5A
```

| Wave | Handoffs (Parallelizable) | Serial Gate to Next Wave |
|---|---|---|
| **Wave 0** | `H01` | v1 branch (`v1` or `feat/v1-rework`), PHP 8.2 composer manifests, Config VOs, empty namespace skeleton, PHPStan max green |
| **Wave 1** | `H02` ∥ `H03` ∥ `H10` | Pipeline + ErrorCatalog + ProtocolPack interfaces, Security engine (`≥85%` MSI + external vectors), Additive DBAL storage (4 DBs green) |
| **Wave 2** | `H04` ∥ `H05` ∥ `H06` ∥ `H07` ∥ `H08` | All domain models, both `V20260825` & `V20260408` codecs, Draft 2020-12 schema validator, all capability modules & unit/golden tests green |
| **Wave 3** | `H09` | Symfony bundle wired end-to-end: REST, A2A, Embedded, OAuth, CLI, `PublicRequestUriResolverInterface`, `JsonRpcErrorRenderer`, `ToolDescriptorGenerator` |
| **Wave 4** | `H11` → `H12` | Reference Merchant App boots over real HTTPS; `shopware/ucp-conformance-agent` scores **Grade A** on BOTH `2026-08-25` AND `2026-04-08`; full QA & mutation gates green |
| **Wave 5** | `H13` | Complete docs, `0.0.x → 1.0.0` migration guide, Shopware integration guide, public API snapshot frozen |

---

## 8. Subagent Handoff Packets (`H01`–`H14`)

Each handoff below is a **self-contained brief** that can be assigned directly to a subagent in its own git worktree.

---

### Handoff `H01` — v1 Foundation, Package Topology & Grouped Configuration

- **Wave:** 0 (Serial prerequisite)
- **Depends on:** None
- **Issues Closed:** `#192`
- **Owned Paths:**
  - `composer.json`, `packages/core/composer.json`, `packages/symfony-bundle/composer.json`
  - `packages/core/src/Config/*`, `packages/core/src/Enum/*`, `packages/core/src/Service/ClockInterface.php`, `packages/core/src/Service/DiagnosticLoggerInterface.php`
  - `packages/core/src/Domain/Common/JsonObject.php`, `packages/core/src/Domain/Http/*`
  - `phpstan.neon.dist`, `.php-cs-fixer.dist.php`, `phpunit.xml.dist`, `docker-compose.yml`
- **Deliverables:**
  1. Raise PHP minimum to `^8.2` across all three `composer.json` files; keep `packages/core` at zero external Composer dependencies (`php` + `ext-*` only); add `opis/json-schema: ^2.3` to `packages/symfony-bundle/composer.json`.
  2. Implement grouped `readonly class` configuration value objects in `packages/core/src/Config/`: `RuntimeConfig`, `RuntimeConfigBuilder`, `ProtocolConfig`, `SecurityConfig`, `TransportConfig`, `DiscoveryConfig`, `DiscoveryBudget`, `IdempotencyConfig`, `WebhookConfig`, `SigningKeyConfig`, `OAuthConfig`.
  3. Implement complete v1 enums: `UcpProtocolVersion` (`V20260408`, `V20260825`, with `current()`, `servableVersions()`), `UcpCapability` (including `CatalogSearch`, `CatalogLookup`, `Cart`, `Checkout`, `Order`, `Discount`, `Fulfillment`, `BuyerConsent`, `IdentityLinking`, `PaymentAuthentication`, `PaymentSplitPayments`, `PaymentTerms`, `PaymentAp2Mandate`, `Permalink`, `LocationSearch`, `LocationLookup`, `Loyalty`), `Transport`, `SignaturePolicy`, `PlatformPolicy`, `SignatureAlgorithm`, `UcpResponseStatus`, `OrderLineStatus`, `VersionNegotiationOutcome`.
  4. Add `JsonObject` (explicit `{}` serialization wrapper), `ClockInterface` + `SystemClock`, `DiagnosticLoggerInterface` + `NullDiagnosticLogger`, and `HttpRequest`/`HttpResponse`/`TransportRequest`/`TransportResponse`.
  5. Update `phpstan.neon.dist` to Level 9 (`max`) and verify `CoreDependencySurfaceTest`.
- **Acceptance Criteria:**
  - `composer cs:check && composer phpstan && composer test:core` pass.
  - `RuntimeConfig::builder('https://shop.example')->build()` produces valid defaults with `profileCacheMaxAge >= 60`, `primaryVersion = V20260825`, `Transport::Rest`.
  - `CoreDependencySurfaceTest` passes asserting zero third-party runtime dependencies in `packages/core`.

---

### Handoff `H02` — Unified Kernel Pipeline, Error Catalog & ProtocolPack Core

- **Wave:** 1 (Parallel with `H03`, `H10`)
- **Depends on:** `H01`
- **Issues Closed:** `#213` (core contract), `#219` (error catalog), `#230` (`not_found` = `200`), `#242` (transport guard), `#254` (JSON-RPC error renderer), `#279` (version extensibility seam)
- **Owned Paths:**
  - `packages/core/src/Error/*`
  - `packages/core/src/Protocol/ProtocolPackInterface.php`, `ProtocolPackRegistry.php`, `WireDecoderInterface.php`, `WireEncoderInterface.php`, `ProfileWireCodecInterface.php`, `ProtocolSpecMetadata.php`
  - `packages/core/src/Kernel/*` (core kernel, `UcpOperationBus`, `OperationRegistry`, `CapabilityModuleInterface`, `OperationDefinition`, `RequestContext`, `ResponseEnvelopeAssembler`, `ToolDescriptorGenerator`, `Pipeline/TransportAvailabilityStage.php`, `Pipeline/BodySizeLimitStage.php`, `Pipeline/ProtocolVersionStage.php`)
  - `packages/core/src/Event/*`
  - `packages/core/src/Service/PublicRequestUriResolverInterface.php`, `RuntimeConfigResolverInterface.php`, `SchemaValidatorInterface.php`, `EventDispatcherInterface.php`
- **Deliverables:**
  1. `ProtocolErrorCode` enum + `ProtocolErrorDescriptor` + `ProtocolErrorCatalog` implementing the full UCP `2026-08-25` error table (Section 3.8) including `httpStatus`, `jsonRpcCode`, `ucpCode`, `severity`, `isBusinessOutcome`, and `retryAfterSeconds`.
  2. `JsonRpcErrorRenderer` converting any `Throwable` / `ProtocolErrorDescriptor` into a spec-compliant JSON-RPC 2.0 error envelope (`id`, `error.code`, `error.message`, `error.data.code`, `error.data.messages`, optional `error.data.retry_after`).
  3. `ProtocolPackInterface` and `ProtocolPackRegistry` supporting simultaneous multiple versions (`2026-08-25` + `2026-04-08` + future packs).
  4. `UcpKernel` middleware pipeline + `UcpOperationBus` (public!) + `OperationRegistry` + `CapabilityModuleInterface` + `ToolDescriptorGenerator` (emitting structured object `payload` + optional `id` JSON Schemas for MCP/A2A tools).
  5. `TransportAvailabilityStage` enforcing `RuntimeConfig::transport->enabled` for ALL transports (REST, A2A, Embedded).
  6. `ResponseEnvelopeAssembler` guaranteeing consistent `ucp` envelope (`version`, `capabilities`, `payment_handlers` on checkout responses, `status` on business errors) using `JsonObject` so empty maps serialize as `{}`.
  7. `PublicRequestUriResolverInterface` contract.
- **Acceptance Criteria:**
  - Unit tests covering every row of the Section 3.8 error table for both REST and JSON-RPC rendering.
  - `ResourceNotFoundException` renders as HTTP `200` with `ucp.status = "error"` and `messages[0].code = "not_found"`.
  - Pipeline rejects REST requests with `404` when `Transport::Rest` is not in `RuntimeConfig::transport->enabled`.
  - `OperationRegistry` dynamically registers/dispatches custom `CapabilityModuleInterface` implementations with zero changes to `UcpKernel`.

---

### Handoff `H03` — Security & Crypto Engine (RFC 9421, WBA, AP2 Crypto)

- **Wave:** 1 (Parallel with `H02`, `H10`)
- **Depends on:** `H01`
- **Issues Closed:** `#218`, `#219` (typed signature exceptions), `#220` (decouple nonce from idempotent ops), `#229` (optional `created`), `#212` (crypto primitives: JCS, detached JWS, SD-JWT + KB verifier)
- **Owned Paths:**
  - `packages/core/src/Security/*`
  - `packages/core/src/Domain/Security/*`
  - `packages/core/src/Kernel/Pipeline/SignatureVerificationStage.php`, `ResponseSigningStage.php`
  - `packages/core/src/Service/SigningKeyManagerInterface.php`
  - `packages/core/tests/Unit/Security/*`, `packages/core/tests/Fixtures/Security/*`
- **Deliverables:**
  1. `Rfc9421RequestVerifier`:
     - Supports `ES256`, `ES384`, `EdDSA` (`ext-openssl` + `ext-sodium`); raw fixed-width `r||s` ECDSA only (64 / 96 bytes).
     - **Optional `created`** and optional `expires` on default UCP signatures (`#229`).
     - Rebuilds signature base strictly from peer's ordered covered components; preserves `@signature-params` verbatim; rejects unknown covered components.
     - Enforces `Content-Digest` (RFC 9530) iff body is non-empty; throws typed `DigestMismatchException` (`400 digest_mismatch`) when body doesn't match, `MissingSignatureException` (`401 signature_missing`) when absent, `KeyNotFoundException` (`401 key_not_found`) when `kid` missing, `UnsupportedAlgorithmException` (`400 algorithm_unsupported`).
     - Supports Web Bot Auth (`Signature-Agent` dictionary + `;key` param + `tag="web-bot-auth"` + RFC 7638 thumbprint `kid`).
  2. `Rfc9421RequestSigner` (for webhooks & outbound requests) — configurable covered component list, omits `alg` parameter when spec requires key-derived algorithm (`#240`).
  3. `Rfc9421ResponseSigner` + `ResponseSigningStage` — signs REST responses covering `@status` + request-bound `req` components, runs **after** `IdempotencyStage` so replays are signed too.
  4. `SignatureVerificationStage` — on `SignaturePolicy::Log` failure, logs structured warning via `DiagnosticLoggerInterface` (`#218`); does **not** burn replay nonces on idempotency-protected operations (`#220`).
  5. `JwkThumbprint` (RFC 7638), `JcsCanonicalizer` (RFC 8785), `DetachedJwsSigner` (for `ap2.merchant_authorization`), and `SdJwtMandateVerifier` (verifying SD-JWT disclosures + KB-JWT signature against platform JWK + payload digest for `#212`).
  6. `UrlSafetyValidator` + `SpecialUseAddress` supporting `PlatformPolicy::Listed` and `PlatformPolicy::All` with full IPv4/IPv6/NAT64/SIIT/metadata SSRF blocks.
- **Acceptance Criteria:**
  - Verified against **external** RFC 9421 vectors, short-`r`/high-bit ECDSA fixtures, RFC 7638 §3.1 worked example, RFC 8785 vectors, and external Python-generated SD-JWT+KB fixtures.
  - `composer mutation:security` achieves **≥ 85% MSI and ≥ 85% Covered MSI**.

---

### Handoff `H04` — Profile Discovery, Negotiation, Idempotency & Draft 2020-12 Schema System

- **Wave:** 2 (Parallel with `H05`, `H06`, `H07`, `H08`)
- **Depends on:** `H01`, `H02`, `H03`, `H10`
- **Issues Closed:** `#219` (profile errors + `profile.json` validation), `#220`, `#223` (scoped idempotency), `#269` (2026-08-25 payment handlers in profile & negotiation)
- **Owned Paths:**
  - `packages/core/src/Domain/Profile/*`, `packages/core/src/Domain/Negotiation/*`
  - `packages/core/src/Protocol/Version/V20260825/ProfileCodec.php`, `SpecMetadata.php`
  - `packages/core/src/Protocol/Version/V20260408/ProfileCodec.php`, `SpecMetadata.php`
  - `packages/core/src/Kernel/Pipeline/AgentProfileStage.php`, `IdempotencyStage.php`, `CapabilityNegotiationStage.php`
  - `packages/core/src/Service/ProfileBuilderInterface.php`, `CapabilityNegotiatorInterface.php`, `AgentProfileFetcherInterface.php`, `AgentKeyDirectoryFetcherInterface.php`
  - `packages/symfony-bundle/src/Validation/OpisSchemaValidator.php`
  - `ucp-lock.json`, `scripts/sync-ucp-schemas.sh`, `packages/core/resources/schema/{pinned,compiled}/{2026-04-08,2026-08-25}/*`
- **Deliverables:**
  1. **`ucp-schema` Build-Time Compilation & `OpisSchemaValidator`:**
     - Introduce `ucp-lock.json` pinning upstream `ucp` SHAs (`2026-04-08`, `2026-08-25`) and the `ucp-schema` CLI version; replace the ~1,000-line custom PHP `tools/sync-ucp-schemas.php` flattener with `scripts/sync-ucp-schemas.sh` calling `ucp-schema resolve --bundle` to produce authoritative Draft 2020-12 bundles under `compiled/<version>/` (0 cycle placeholders!).
     - Implement `OpisSchemaValidator` in `packages/symfony-bundle` backed by `opis/json-schema: ^2.3`, loading pre-compiled Draft 2020-12 bundles in memory once per worker.
     - Validate incoming platform profiles against `profile.json` (`2026-08-25`) or `discovery/profile_schema.json` (`2026-04-08`) → `422 profile_malformed` on violation (`#219`).
  2. **Versioned `ProfileCodec` (`V20260825` & `V20260408`) + Namespace Authority Binding:**
     - Enforce **Namespace Authority Binding** (from `ucp-schema`): verify every capability, service, and payment-handler `schema` URL origin matches its reverse-DNS namespace authority (e.g., `dev.ucp.*` → `ucp.dev`), rejecting mismatches as `422 profile_malformed`.
     - `V20260825\ProfileCodec`: emits `keys[]`, `dev.ucp.common.payment.*`, pins all `dev.ucp.*` entry versions to `2026-08-25`, accepts UCP `2026-08-25` platform `payment_handlers` entries carrying only `{id, version, spec, schema}` (`#269`), tolerates unknown JWK `kty`/`crv`/`alg`, omits `supported_versions` when emitting a leaf profile.
     - `V20260408\ProfileCodec`: emits `signing_keys[]`, `dev.ucp.shopping.*`, leaf profile without `supported_versions`, versioned endpoint prefix `/ucp/2026-04-08/*`.
  3. **`DefaultCapabilityNegotiator` (`#269`):**
     - Intersects capabilities + `requires` version ranges (with transitive closure exclusion).
     - Negotiates payment handlers by **handler namespace & version compatibility** (allowing business and platform handler instance `id`s to differ per UCP Payment Handler Guide!), preserving the business's advertised handler instances for checkout responses (`#270`).
  4. **`AgentProfileStage`:**
     - Exact error codes (`422 invalid_profile_url`, `403 profile_not_trusted`, `424 profile_unreachable`, `503 profile_unreachable` + `Retry-After`, `422 profile_malformed`).
     - Supports HTTP `ETag`/`If-None-Match` + `Cache-Control` revalidation + bounded discovery budget.
  5. **`IdempotencyStage` (`#220`, `#223`):**
     - Composite key `(tenantId, platformProfileUri, operation, idempotencyKey)`.
     - Stores exact raw response JSON bytes (preserving `{}` vs `[]`), status code, and headers; replays cleanly on identical signed retry without `401`; returns `409 idempotency_conflict` on fingerprint mismatch; aborts pending claim on `5xx`.
- **Acceptance Criteria:**
  - `composer sync:verify` passes for BOTH `2026-04-08` and `2026-08-25` with **0 cycle placeholders**.
  - Cross-agent same-key idempotency test proves Agent B never sees Agent A's response (`#223`); same-agent cross-operation same-key succeeds (`#223`); identical signed retry replays `200/201` with `Idempotency-Replay: 1` (`#220`).
  - Platform profile with `2026-08-25` `{id, version, spec, schema}` payment handler parses and negotiates cleanly (`#269`).

---

### Handoff `H05` — Catalog, Cart, Common Models & Modules (Both Wire Versions)

- **Wave:** 2 (Parallel with `H04`, `H06`, `H07`, `H08`)
- **Depends on:** `H01`, `H02`
- **Issues Closed:** `#100`, `#224`, `#230`, `#274`, `#276`
- **Owned Paths:**
  - `packages/core/src/Domain/Common/*` (except `JsonObject`), `packages/core/src/Domain/Catalog/*`, `packages/core/src/Domain/Cart/*`
  - `packages/core/src/Provider/CatalogProviderInterface.php`, `CartProviderInterface.php`, `DiscountProviderInterface.php`
  - `packages/core/src/Module/CatalogModule.php`, `CartModule.php`, `DiscountModule.php`
  - `packages/core/src/Protocol/Version/{V20260825,V20260408}/{Catalog,Cart,Common}Codec.php`
- **Deliverables:**
  1. `Product` with real `ProductVariant[]` (options, variant-level pricing/availability/media/SKU/optional `listPrice`) and computed non-degenerate `PriceRange(min, max)` (`#100`).
  2. Rich `Media` (`type`, `url`, `altText`, `name`, `width`, `height`, `duration`, `MediaPreview`, `MediaSource[]`) (`#274`).
  3. `Policy` (`type`, `title`, `summary`, `url`, `details`) on `Product`, `Cart` (and shared for `Checkout`/`Order`) + `Attribution` (`source`, `medium`, `campaign`, `referrer`, `extra`) on inbound catalog/cart requests (`#276`).
  4. `CartCreateCommand` and `CartUpdateCommand` carrying `discountCodes`, `buyer`, `context`, `signals`, `attribution` (`#224`).
  5. `CatalogModule` (`catalog.search`, `catalog.lookup`, `catalog.product` via `POST /catalog/product`), `CartModule` (`cart.create`, `cart.get`, `cart.update`, `cart.cancel` with `ResourceNotFoundException` → `200 not_found` `#230`), `DiscountModule` (`discount.apply`).
  6. `V20260825` and `V20260408` wire encoders/decoders (handling `cart.update` omitting `id` on `2026-08-25` vs including `id` on `2026-04-08`).
- **Acceptance Criteria:**
  - Golden fixture tests validate `Product` (multi-variant + rich media + policies), `Cart` (with discounts + attribution), and `not_found` envelope against BOTH `2026-08-25` and `2026-04-08` Draft 2020-12 schemas.

---

### Handoff `H06` — Checkout, Payments, Actions, 3DS2, Split/Terms & AP2 Module

- **Wave:** 2 (Parallel with `H04`, `H05`, `H07`, `H08`)
- **Depends on:** `H01`, `H02`, `H03`
- **Issues Closed:** `#212`, `#261`, `#270`, `#275`, `#277`
- **Owned Paths:**
  - `packages/core/src/Domain/Checkout/*`
  - `packages/core/src/Provider/CheckoutProviderInterface.php`, `PaymentHandlerInterface.php`, `TokenizationProviderInterface.php`, `Extension/Checkout*`, `Extension/PaymentMandateVerifierInterface.php`
  - `packages/core/src/Module/CheckoutModule.php`, `TokenizationModule.php`, `Ap2MandateModule.php`
  - `packages/core/src/Protocol/Version/{V20260825,V20260408}/CheckoutCodec.php`
- **Deliverables:**
  1. Canonical `PaymentInstrument` carrying `id`, `handlerId`, `type`, `credential`, `PaymentInstrumentDisplay`, `billingAddress`, `selected`, `groupId` (`#261`).
  2. `CheckoutModule` wiring `ResponseEnvelopeAssembler` so **every checkout response populates `ucp.payment_handlers`** with the negotiated handler descriptors (`#270`).
  3. Horizontal `Action` primitive (`id`, `type`, `status`, `payload`, `embeddedUrl`, `expiresAt`) on `Checkout` (and reusable on `Cart`/`Catalog`) + `dev.ucp.common.payment.authentication` (3DS2 Device Data Collection & Challenge models + completion continuation data) (`#275`).
  4. `dev.ucp.common.payment.split_payments` (`SplitPaymentConfig`, `InstrumentGroup`, relaxing single-instrument validation when negotiated) and `dev.ucp.common.payment.terms` (`PaymentTerm`, `PaymentSchedule`) (`#277`).
  5. `Ap2MandateModule` (`dev.ucp.common.payment.ap2_mandate`, `#212`):
     - When negotiated, automatically signs checkout response with detached JWS `ap2.merchant_authorization` via `DetachedJwsSigner` + `JcsCanonicalizer`.
     - On `checkout.complete`, requires `ap2.checkout_mandate`, verifies SD-JWT + KB-JWT against platform JWK + checkout payload integrity, and forwards `payment_mandate` credential untouched to the payment handler.
  6. `V20260825` vs `V20260408` checkout codecs: reverse-DNS `BuyerConsent` vs legacy booleans, fulfillment `multi_destination`/structured `description`/explicit `shipping`|`pickup` vs `allows_*` flags, `dev.ucp.common.payment.*` vs `dev.ucp.shopping.*`, cart-only checkout creation, optional `cart_id` omission on `complete_checkout` (`#279`).
- **Acceptance Criteria:**
  - Golden checkout fixtures (standard, discount, fulfillment, 3DS2 action, split payments, payment terms, AP2 mandate) validate against Draft 2020-12 schemas for both versions.
  - Checkout responses always contain non-empty `ucp.payment_handlers` when a handler was negotiated (`#270`).
  - AP2 tests verify valid mandate acceptance, tampered checkout rejection, missing mandate rejection, and wrong-key KB-JWT rejection (`#212`).

---

### Handoff `H07` — Order Domain & Spec-Compliant Order Webhook Publisher

- **Wave:** 2 (Parallel with `H04`, `H05`, `H06`, `H08`)
- **Depends on:** `H01`, `H02`, `H03`
- **Issues Closed:** `#240`, `#241`, `#271`, `#272`, `#273`, `#279` (`ucp#659` webhook signing gate)
- **Owned Paths:**
  - `packages/core/src/Domain/Order/*`, `packages/core/src/Domain/Webhook/*`
  - `packages/core/src/Provider/OrderProviderInterface.php`, `Extension/OrderWebhookEnricherInterface.php`
  - `packages/core/src/Module/OrderModule.php`
  - `packages/core/src/Service/OrderWebhookPublisherInterface.php`, `packages/core/src/Internal/Webhook/DefaultOrderWebhookPublisher.php`
  - `packages/core/src/Protocol/Version/{V20260825,V20260408}/OrderCodec.php`
- **Deliverables:**
  1. `OrderLineItem` carrying real `OrderQuantity(original, total, fulfilled)` and `OrderLineStatus` enum — eliminating hardcoded `fulfilled = 0` and `"processing"` (`#273`).
  2. `OrderModule` (`order.get` with `200 not_found` on missing order).
  3. `DefaultOrderWebhookPublisher`:
     - Serializes canonical `Order` via target `ProtocolPack::wireEncoder()` with full `ucp` response envelope (validating against `shopping/order.json` before dispatch!) — NO `{event, order_id}` wrapper (`#271`).
     - Enforces `UrlSafetyValidator` with `RuntimeConfig::security->platformPolicy` & `allowedAgentDomains` (`#272`).
     - Generates a unique `Webhook-Id` (`msg_<uuidv7>`) per publish call (or uses caller-provided `$eventId`), keeping the same `Webhook-Id` across retries of that delivery (`#241`).
     - Signs with RFC 9421 covering `("@method" "@authority" "@path" "content-digest" "content-type" "webhook-id" "webhook-timestamp")` (+ `"ucp-agent"` if sent), with `created` & `keyid` and **no `alg`** (`#240`, `#279`).
     - Requires an active signing key in storage (no lazy key generation).
- **Acceptance Criteria:**
  - Webhook payload validates against `shopping/order.json` for both `2026-08-25` and `2026-04-08`.
  - Two sequential `publish()` calls for the same order emit distinct `Webhook-Id`s; a simulated 503 retry emits the identical `Webhook-Id`.
  - Outbound webhook signature verifies against an independent Python RFC 9421 verifier expecting the normative component list and no `alg`.

---

### Handoff `H08` — Optional Capabilities (`permalink`, `location`, `loyalty`) + Forward Seams

- **Wave:** 2 (Parallel with `H04`, `H05`, `H06`, `H07`)
- **Depends on:** `H01`, `H02`
- **Issues Closed:** `#278`, `#279` (forward-ready `AskProviderInterface` seam)
- **Owned Paths:**
  - `packages/core/src/Domain/Capability/*`
  - `packages/core/src/Provider/PermalinkProviderInterface.php`, `LocationProviderInterface.php`, `LoyaltyProviderInterface.php`, `IdentityLinkingProviderInterface.php`
  - `packages/core/src/Module/PermalinkModule.php`, `LocationModule.php`, `LoyaltyModule.php`, `IdentityLinkingModule.php`
  - `packages/core/src/Protocol/Version/{V20260825,V20260408}/{Permalink,Location,Loyalty}Codec.php`
- **Deliverables:**
  1. `PermalinkModule` (`dev.ucp.shopping.permalink`, `POST /permalinks`, idempotent) + `PermalinkProviderInterface`.
  2. `LocationModule` (`dev.ucp.common.location.search` → `POST /locations/search`, `dev.ucp.common.location.lookup` → `POST /locations/lookup`) + `LocationProviderInterface`.
  3. `LoyaltyModule` (`dev.ucp.common.loyalty`) — enriches Catalog/Cart/Checkout requests & responses with loyalty program/member context via `LoyaltyProviderInterface`.
  4. `IdentityLinkingModule` (`dev.ucp.common.identity_linking`) — OAuth 2.0 + PKCE (`S256`) + RFC 9728 protected-resource metadata + RFC 8414 authorization-server metadata (`issuer`, `authorization_endpoint`, `token_endpoint`, `code_challenge_methods_supported`, `authorization_response_iss_parameter_supported`).
  5. Prove module modularity: none of `PermalinkModule`, `LocationModule`, or `LoyaltyModule` modify `UcpKernel`.
- **Acceptance Criteria:**
  - Schema-validated golden tests for permalink creation, location search/lookup, loyalty enrichment, and OAuth metadata/PKCE verification.

---

### Handoff `H09` — Symfony Bundle, Transports (REST, A2A, Embedded, OAuth) & CLI

- **Wave:** 3 (Join point after Wave 2)
- **Depends on:** `H02`, `H03`, `H04`, `H05`, `H06`, `H07`, `H08`, `H10`
- **Issues Closed:** `#192` (Symfony config), `#213` (default `SymfonyPublicRequestUriResolver`), `#239` (A2A `message/send` + agent card), `#242` (REST transport guard), `#254` (A2A JSON-RPC errors), `#263` (Embedded CSP `frame-ancestors`)
- **Owned Paths:**
  - `packages/symfony-bundle/src/DependencyInjection/*`, `packages/symfony-bundle/src/UcpSdkBundle.php`
  - `packages/symfony-bundle/src/Controller/*`, `packages/symfony-bundle/src/Resources/config/routes.php`
  - `packages/symfony-bundle/src/Bridge/*` (excluding `DoctrineDbal` owned by `H10`)
  - `packages/symfony-bundle/src/Command/*`
  - `packages/symfony-bundle/tests/*`
- **Deliverables:**
  1. **Nested Symfony Configuration** mirroring `RuntimeConfig` sub-configs 1:1; autoconfigures all `Provider\*Interface`, `CapabilityModuleInterface`, and `Extension\*Interface` services automatically.
  2. **Dynamic Multi-Version Routing:**
     - Primary discovery at `/.well-known/ucp` + primary REST at `/ucp/v1/*`, A2A at `/.well-known/agent-card.json` & `/ucp/a2a`, Embedded at `/ucp/embedded/*`, OAuth at `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`, `/ucp/v1/oauth/*`.
     - Versioned N−1 mounts automatically served at `/.well-known/ucp/{version}`, `/ucp/{version}/v1/*`, `/ucp/{version}/agent-card.json`, `/ucp/{version}/a2a`, `/ucp/{version}/embedded/*` for every version in `protocol.enabled_versions` (404 when not enabled!).
  3. **Single `RestFrontController`** (or thin capability controllers) delegating 100% of requests to `UcpKernel` through `PublicRequestUriResolverInterface` (`#213`, `#242`). Zero `$request->getUri()` calls anywhere in controllers or listeners!
  4. **Spec-Compliant `A2aController` (`#239`, `#254`):**
     - `GET /.well-known/agent-card.json` declares UCP extension URI in `capabilities.extensions` and points `url` to `/ucp/a2a`.
     - Profile `a2a` service advertises `/.well-known/agent-card.json`.
     - `POST /ucp/a2a` validates `X-A2A-Extensions`, executes `message/send` JSON-RPC requests (mapping UCP A2A data-part actions onto `UcpOperationBus` and returning A2A message/data parts), and renders **every refusal** (auth, profile, body-size, JSON parse, operation error) via `JsonRpcErrorRenderer` (`#254`).
  5. **Spec-Compliant `EmbeddedController` (`#263`):**
     - **Always** sets `Content-Security-Policy: frame-ancestors 'self' <allowed origins>` regardless of `Origin` presence; **never** sets `X-Frame-Options: SAMEORIGIN`.
     - Handles CORS `Access-Control-Allow-Origin` only for allowlisted `Origin`; rejects disallowed `Origin` with `403`.
     - Supports `/ucp/embedded/cart/{id}`, `/ucp/embedded/checkout/{id}`, and `/ucp/embedded/payment-action/{id}` (for 3DS2 `#275`).
  6. **Spec-Compliant `OAuthController`:** RFC 9728 protected-resource metadata, RFC 8414 authorization-server metadata, authorize endpoint, token endpoint with mandatory PKCE `S256` verification.
  7. **CLI Commands:** `ucp:signing-keys:{generate,list,show-public,retire,delete}` (supporting `ES256`, `ES384`, `Ed25519` + RFC 7638 thumbprint display), `ucp:storage:cleanup`, `ucp:storage:bootstrap`, `ucp:dev:request`, `ucp:profile:validate` (new operator diagnostic command!).
- **Acceptance Criteria:**
  - Every controller has dedicated unit + kernel integration tests.
  - Request signed over a host-rewritten public URI (`/de/ucp/v1/carts`) verifies cleanly while Symfony's `$request->getUri()` returns `/ucp/v1/carts` (`#213`).
  - Embedded frame load without `Origin` carries `CSP: frame-ancestors 'self' https://host.example` and no `X-Frame-Options` (`#263`).
  - A2A `message/send` succeeds and unauthenticated `/ucp/a2a` returns a JSON-RPC 2.0 error envelope with `code: -32000` (`#239`, `#254`).

---

### Handoff `H10` — Safe Additive Storage & Multi-DB Portability

- **Wave:** 1 (Parallel with `H02`, `H03`)
- **Depends on:** `H01`
- **Issues Closed:** `#260`, `#223` (schema), `#218`/`#241` (storage support)
- **Owned Paths:**
  - `packages/core/src/Repository/*`
  - `packages/symfony-bundle/src/Storage/*` (cleanly renamed from `Bridge/DoctrineDbal` + `Bridge/DefaultStorage`)
  - `packages/symfony-bundle/tests/Integration/Storage/*`
- **Deliverables:**
  1. Tenant-scoped repository contracts in `packages/core/src/Repository/*` (all 8 repositories carry `?string $tenantId = null` natively; `IdempotencyRepositoryInterface` keys on `(tenantId, agentProfileHash, operation, idempotencyKey)` `#223`).
  2. **Additive-Only `SchemaBootstrapper` (`#260`):**
     - Public API (`@internal` removed permanently).
     - Compares desired SDK tables against live DBAL schema and executes ONLY `createTable`, `addColumn`, `addIndex` — **never drops columns, indexes, or tables** added by host apps.
     - Works cleanly on both DBAL 3.7+ and DBAL 4.x.
  3. AEAD-encrypted at-rest storage (`DefaultSecretEncryptor`) with fail-closed semantics for private keys, OAuth refresh tokens, and idempotency response bodies (storing exact raw JSON bytes so `{}` survives replay!).
  4. `StorageCleanupService` purging expired OAuth codes, idempotency rows, negotiation sessions, cached profiles, discovery budget windows, signature nonces, and retired signing keys.
- **Acceptance Criteria:**
  - `DoctrineDbalSchemaPortabilityTest` passes on **SQLite, MySQL 8.4, MariaDB 11, and PostgreSQL 16**.
  - Explicit `#260` regression test: `ALTER TABLE ucp_signing_keys ADD COLUMN host_extra ... ADD INDEX idx_host_extra ...`, run `SchemaBootstrapper::ensureSchema()` twice, assert column, index, and row values are intact!

---

### Handoff `H11` — Plain Symfony Reference Merchant App (Real HTTPS & Full Parity)

- **Wave:** 4 (Before `H12` final CI gate verification)
- **Depends on:** `H09`
- **Issues Closed:** Reference target proving all 30 issues end-to-end
- **Owned Paths:**
  - `examples/merchant-symfony-app/*`
  - `examples/bootstrap-symfony-app/*`
  - `docker/conformance/*` (Caddy TLS proxy + local CA bootstrap + webhook verifier)
- **Deliverables:**
  1. Rebuild `examples/merchant-symfony-app` cleanly on v1's Provider SPI & nested config — serving BOTH `2026-08-25` (primary) and `2026-04-08` (`supported_versions`) simultaneously with zero version branches in merchant providers!
  2. Implement all providers & fixtures listed in Section 6: multi-variant catalog with rich media & policies + out-of-stock SKU, cart with `SAVE10`/`TEST1`/`TEST2` discounts, checkout with fulfillment + payment handlers + split payments + payment terms + 3DS2 action trigger + AP2 mandate flow, orders with real fulfillment quantities/statuses + live signed webhook dispatch, permalink, location search/lookup, loyalty, OAuth2/PKCE, A2A, Embedded, and a thin ~70-line **Reference MCP Controller** wired to `UcpOperationBus` + `ToolDescriptorGenerator` + `JsonRpcErrorRenderer`.
  3. Unified `Env::get()` helper consulting `getenv()` + `$_ENV` + `$_SERVER` (preventing the `php -S` `APP_ENV` trap!).
  4. Local HTTPS stack in `docker-compose.yml` (`caddy` + local dev CA) so `merchant.ucp.test`, `agent.ucp.test`, and `webhook.ucp.test` communicate over real TLS with `profile_fetching_development_mode: false`.
  5. Keep `examples/bootstrap-symfony-app` minimal (~100 lines total) showing the fastest possible "hello UCP" Symfony integration.
- **Acceptance Criteria:**
  - `examples/merchant-symfony-app` boots cleanly via `docker compose up -d --wait merchant-https`.
  - Manual run of `ucp-conformance run --spec-version 2026-08-25` AND `--spec-version 2026-04-08` both reach **Grade A** (`required_failures=0`, `recommended_not_met=0`, `blocked=0`).

---

### Handoff `H12` — Quality Gates, Dual-Oracle Conformance CI & Spec-Drift

- **Wave:** 4 (Pairs with `H11`)
- **Depends on:** `H09`, `H11`
- **Issues Closed:** `#221`, `#279` (drift monitoring)
- **Owned Paths:**
  - `.github/workflows/ci.yml`, `.github/workflows/conformance.yml`, `.github/workflows/spec-drift.yml`
  - `scripts/*`, `tools/*`, `tests/conformance/*`
  - `.conformance-agent-version`, `.conformance-version`, `infection*.json.dist`
- **Deliverables:**
  1. Add `.conformance-agent-version` pinning a tagged release of `shopware/ucp-conformance-agent` and wire `conformance-agent` Docker service + `scripts/run-conformance-agent.sh`.
  2. Make **Grade A on `2026-08-25` AND Grade A on `2026-04-08`** blocking in `.github/workflows/conformance.yml`, plus the live webhook + embedded CSP + AP2 black-box verification pass.
  3. Update upstream `Universal-Commerce-Protocol/conformance` pin (`#221`) and keep enforced modules blocking.
  4. Calibrate `coverage:gate`, `complexity:baseline`, `mutation:security` (≥85% MSI), `mutation:protocol` (≥80% MSI), and `public-api-snapshot.expected.txt` on the full merged v1 tree.
  5. Add a CI step validating all golden request/response/profile/webhook fixtures against upstream's Rust `ucp-schema validate` CLI (pinned in `ucp-lock.json`).
  6. Update `tools/check-spec-drift.php` and `.github/workflows/spec-drift.yml` to track `Universal-Commerce-Protocol/ucp`, `Universal-Commerce-Protocol/ucp-schema`, `Universal-Commerce-Protocol/conformance`, AND `shopware/ucp-conformance-agent`.
  7. Remove PHP 8.1 lint job; run full QA matrix on PHP `8.2`, `8.3`, `8.4`, `8.5` (with `MUTATION_THREADS=4` forwarded via `docker-compose.yml`).
- **Acceptance Criteria:**
  - `composer qa`, `composer test:storage-platforms`, `sh scripts/run-conformance-agent.sh`, and `sh scripts/run-conformance.sh` all exit `0`.

---

### Handoff `H13` — Documentation, 0.0.x → 1.0.0 Migration Guide & Shopware Blueprint

- **Wave:** 5 (Final polish)
- **Depends on:** `H11`, `H12`
- **Issues Closed:** Documentation alignment across the repo
- **Owned Paths:**
  - `README.md`, `AGENTS.md`, `packages/*/AGENTS.md`, `docs/*`, `CHANGELOG.md`
- **Deliverables:**
  1. Update `docs/getting-started.md`, `docs/mapping-flow.md`, `docs/platform-adapters.md`, `docs/storage-adapters.md`, `docs/security-model.md`, `docs/extension-contract.md`, `docs/conformance.md`, `docs/ucp-version-support-policy.md` (updated to reflect v1's multi-version `ProtocolPack` architecture!).
  2. Write `docs/upgrading-to-v1.md` (clear before/after tables for `0.0.x` → `1.0.0`).
  3. Update `docs/shopware-plugin-blueprint.md` with the concrete v1 integration pattern from Section 9 below.
  4. Update `AGENTS.md` and subfolder `AGENTS.md` files to reflect the v1 structure and gates.
- **Acceptance Criteria:**
  - Zero stale references to 0.0.x classes (`HttpPayloadMapper`, `ShoppingOperationExecutor`, `UcpSdkConfiguration`, `AdapterBacked*Capability`, `GeneratedSchemaValidator`).
  - Following `docs/getting-started.md` verbatim boots a passing merchant.

---

### Handoff `H14` — Architecture Rules with `phpat`

- **Wave:** 5 (After `H12`; any time before the `1.0.0` tag)
- **Depends on:** `H12`
- **Owned Paths:**
  - `phpstan.neon.dist`, `tests/Architecture/*` (or `packages/*/tests/Architecture/*`), `composer.json` (`require-dev`)
- **Deliverables:**
  1. Add `carlosas/phpat` (a PHPStan extension; `0.12.x` requires `phpstan/phpstan ^2.1`) so the rules run inside `composer phpstan` with no new CI step.
  2. Encode the v1 layering as rules, starting with: `packages/core` depends on nothing outside `Ucp\Sdk` and PHP itself; `Enum` and `Event` depend only on `Enum`; no stable namespace (`Config`, `Domain`, `Enum`, `Error`, `Event`, `Provider`, `Repository`, `Service`) depends on `Kernel\Pipeline` or `Module`; `Protocol\Version\<v>` packs do not depend on each other; only the bundle's `Bridge`, `Controller` and DI layer touch `Symfony\Component\HttpFoundation`.
  3. Decide the two existing exceptions explicitly instead of by blanket rule: stable code using `Internal` helpers in method bodies (`Config/*` → `Internal\Config\ConfigAssert`; `Error/*ErrorRenderer` → `Internal\Json`, `Internal\ErrorMessages`), and the `Domain` ↔ `Error` import cycle.
- **Acceptance Criteria:**
  - `composer phpstan` is green with the rules on, and a planted violation of each rule fails it.

## 9. Phase 2: Seamless Shopware Integration Blueprint (`SwagAgenticCommerce`)

Once v1 ships and scores **Grade A** on the plain Symfony reference app, integrating it into Shopware (`SwagAgenticCommerce`) becomes dramatically simpler, safer, and future-proof.

### What Pain Points Disappear for Shopware in v1

| Pain point in `SwagAgenticCommerce` on 0.0.x | How v1 eliminates it |
|---|---|
| **Path-prefixed sales channel domains (`/de`, `/en`) broke RFC 9421 verification (`#213`)** because Shopware's `RequestTransformer` strips the prefix before controllers run | Implement one 15-line `SalesChannelPublicRequestUriResolver implements PublicRequestUriResolverInterface` reading Shopware's `RequestTransformer::ORIGINAL_REQUEST_URI` / `SALES_CHANNEL_BASE_URL` attribute! Zero decoration of `HttpRequestContextFactoryInterface`. |
| **13 MCP tool classes depended on `@internal ShoppingOperationExecutor`** and rendered REST error bodies on JSON-RPC failures (`#254`) | Call public `UcpOperationBus::execute()` and render failures via public `JsonRpcErrorRenderer` + `ToolDescriptorGenerator`! |
| **Plugin `install()`/`update()` depended on `@internal SchemaBootstrapper`**, and custom columns/indexes were wiped on bootstrap (`#260`) | `SchemaBootstrapper` is public, additive-only, and safe alongside Shopware migrations — OR swap individual repositories for Shopware DAL-backed implementations cleanly with native `tenantId = $salesChannelId` support! |
| **Per-sales-channel configuration required constructing a 29-param/13-param flat object (`#192`)** | `SalesChannelRuntimeConfigResolver` returns `RuntimeConfig::builder($domainUrl)->withTenantId($channelId)->withProtocol(...)->withSecurity(...)->withTransport(...)->build()`. |
| **Switching UCP versions (`2026-04-08` → `2026-08-25`) broke ~13 mapper files in the plugin** and forced merchants into a hard switch | Shopware implements Store-API-backed **Providers once** against v1's canonical Domain DTOs. Merchants can toggle `enabled_versions: ['2026-08-25', '2026-04-08']` per sales channel in Shopware Admin with **zero version branches in plugin PHP code**! |
| **Per-channel transport toggles didn't disable REST (`#242`)**, embedded pages sent `X-Frame-Options: SAMEORIGIN` (`#263`), checkout responses omitted `ucp.payment_handlers` (`#270`) | Fixed universally in `UcpKernel` and `EmbeddedController` — zero Shopware-specific listener workarounds needed (`EmbeddedResponseListener` and custom cache header hacks can be deleted!). |
| **Order webhooks required manual payload shaping, ignored channel policies, had broken signatures & repeated `Webhook-Id` (`#240`, `#241`, `#271`, `#272`, `#273`)** | Shopware's `OrderStateChangedSubscriber` maps the Shopware `OrderEntity` to canonical `Order` (with real line-item delivery quantities & statuses) and calls `$orderWebhookPublisher->publish($order, $webhookUrl, $runtimeConfig)`. The SDK handles version encoding, SSRF policy, RFC 9421 signing, unique `Webhook-Id`, and retries! |

### Target `SwagAgenticCommerce` Plugin Architecture on v1

```mermaid
flowchart TD
    subgraph Shopware["SwagAgenticCommerce Plugin (Shopware 6.6 / 6.7)"]
        RCR["SalesChannelRuntimeConfigResolver<br/>(tenantId = salesChannelId)"]
        URR["SalesChannelPublicRequestUriResolver<br/>(restores /de prefix from RequestTransformer)"]
        P1["StoreApiCatalogProvider (real variants, media, policies)"]
        P2["StoreApiCartProvider (Store API cart + promotions)"]
        P3["StoreApiCheckoutProvider (payment handlers, fulfillment, consent)"]
        P4["StoreApiOrderProvider (real line-item fulfillment & status)"]
        P5["StoreApiLocationProvider / LoyaltyProvider / PermalinkProvider"]
        MCP["UcpMcpProxyController<br/>(thin proxy → UcpOperationBus + JsonRpcErrorRenderer)"]
        SUB["OrderEventSubscriber → OrderWebhookPublisherInterface"]
        DAL["Optional DAL-backed Repositories (tenant-scoped by salesChannelId)"]
    end

    subgraph SDK["ucp-php-sdk v1 (core + symfony-bundle)"]
        Kernel["UcpKernel + ProtocolPacks (2026-08-25 & 2026-04-08)"]
        Bus["UcpOperationBus + ToolDescriptorGenerator + JsonRpcErrorRenderer"]
        Sec["RFC 9421 / WBA / AP2 / Idempotency / Draft 2020-12 Schema Validation"]
        Hook["OrderWebhookPublisher"]
    end

    RCR & URR --> Kernel
    P1 & P2 & P3 & P4 & P5 --> Bus
    MCP --> Bus
    SUB --> Hook
    DAL --> SDK
    Kernel --> Bus --> Sec
```

### Shopware Integration Build Order (Phase 2)

1. **Step 1 — Wire `RuntimeConfigResolver` + `PublicRequestUriResolver`:** Connect Shopware's `SalesChannelContext` and `RequestTransformer` original URI; delete legacy `HttpRequestContextFactory` decorator & `EmbeddedResponseListener` workarounds.
2. **Step 2 — Migrate to v1 Store-API Providers:** Replace 0.0.x adapters with v1 canonical providers (all buyer-facing catalog/cart/checkout/order flows through Shopware's Store API routes, respecting the Platform Boundary Rule!). Add real product variants (`#100`), rich media (`#274`), cart discount codes (`#224`), payment instrument `id`/`display` (`#261`), and real order line-item fulfillment quantities (`#273`).
3. **Step 3 — Wire MCP Proxy onto `UcpOperationBus` + `JsonRpcErrorRenderer`:** Replace custom tool schema & error formatting with SDK public APIs.
4. **Step 4 — Wire Order Event Subscriber → `OrderWebhookPublisherInterface`:** Emit normative UCP `order` documents with channel-scoped `RuntimeConfig` and real delivery IDs.
5. **Step 5 — Storage & Migrations:** Use v1's additive `SchemaBootstrapper` (or DAL-backed replacements for sales-channel-integrated admin views) with `tenantId = $salesChannelId`.
6. **Step 6 — Shopware Conformance Verification:** Run `ucp-conformance-agent` against a live `sw-dev agentic bootstrap` Shopware lane across both `2026-08-25` and `2026-04-08` (including a path-prefixed `/de` sales channel!) and verify **Grade A** on both!

---

## 10. Definition of Done & Release Readiness Checklist

Before tagging `v1.0.0`:

- [ ] **All 30 open issues resolved** (`#280` + all 28 sub-issues + `#192` + `#260`) and linked to commits/PRs.
- [ ] **Zero external Composer dependencies in `ucp-php-sdk/core`** (`CoreDependencySurfaceTest` green).
- [ ] **`composer qa` green** on PHP `8.2`, `8.3`, `8.4`, `8.5` (PHPStan max, CS, dead-code, require-check, unused-deps, sync:verify with 0 placeholders, unit + integration tests, coverage gate, complexity ratchet, `mutation:security ≥ 85%`, `mutation:protocol ≥ 80%`).
- [ ] **Storage portability green** on SQLite, MySQL 8.4, MariaDB 11, PostgreSQL 16 (including `#260` additive-only test).
- [ ] **`shopware/ucp-conformance-agent` Grade A** (`required_failures=0`, `recommended_not_met=0`, `blocked=0`) against `examples/merchant-symfony-app` over real HTTPS for **BOTH `2026-08-25` AND `2026-04-08`** (including `j1`, `baseline`, `sig`, `j4`, `a2a`, `mcp`, `identity`, `adversarial`).
- [ ] **Live webhook + embedded CSP + AP2 black-box checks green** against `examples/merchant-symfony-app`.
- [ ] **Upstream `Universal-Commerce-Protocol/conformance` enforced modules green**.
- [ ] **Public API snapshot (`tools/public-api-snapshot.expected.txt`) frozen** as the `v1.0.0` BC contract.
- [ ] **Docs, `CHANGELOG.md`, `docs/upgrading-to-v1.md`, and `docs/shopware-plugin-blueprint.md` complete** and verified against the final code.
