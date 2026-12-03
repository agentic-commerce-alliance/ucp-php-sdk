# Changelog

## Unreleased

### Changed (breaking)

- The token endpoint authenticates the client, as UCP identity linking and RFC 6749 section 3.2.1 require. `IdentityLinkingAuthorizationInterface` has a new method, `authenticateClient(OAuthClientCredentials, RequestContext): ?string`, which every implementation must add (the interface shipped in `1.0.0-beta1` without it). The bundle reads `client_secret_basic`, `client_secret_post`, `private_key_jwt` or `none` from the request, refuses a request that uses more than one with `400 invalid_request` and a method missing from the metadata's `token_endpoint_auth_methods_supported` with `401 invalid_client`, and passes the rest to the host, which checks the secret or verifies the assertion and returns the client id. `null`, or an id that differs from the request's `client_id`, is answered with `401 invalid_client`, with a `WWW-Authenticate: Basic` challenge when the client tried `Basic` (RFC 6749 section 5.2). Before, the token endpoint trusted `client_id` alone while the default metadata advertised `client_secret_post` and `private_key_jwt`. `client_id` in the body is now optional when the credentials name the client.
- OAuth authorization is the host's decision. `/ucp/v1/oauth/authorize` and `/ucp/v1/oauth/token` answer `404` unless a service implements the new `Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface`, and both `/.well-known/oauth-*` documents answer `404` unless identity linking is registered and served by the resolved configuration. Before, the endpoints were live in every installation: authorize issued a code to any `client_id` for any `redirect_uri` (an open redirect), for a subject the caller named in a `subject` parameter, and token answered with a random string no resource server could check. The bundle now keeps PKCE `S256`, single-use hashed codes and the `redirect_uri` binding, and asks the host whether the `redirect_uri` is registered for the client, whether the buyer granted, must sign in first or denied, and which tokens to issue. An unregistered `redirect_uri` or missing `client_id` is answered with `400` and never redirected (RFC 6749 section 4.1.2.1); other authorize errors go back to the client with `state` and `iss`. The token endpoint requires `redirect_uri` (RFC 6749 section 4.1.3). The bundle no longer stores a refresh token with the code.
- `Ucp\Sdk\Symfony\Routing\DynamicVersionRouteLoader` takes `Ucp\Sdk\Protocol\ProtocolPackRegistry` instead of `RuntimeConfig` and is now `@internal`. It mounts the versioned routes for every protocol version the SDK ships a pack for, not only `protocol.enabled_versions`; whether a request may use a version is decided from the resolved `RuntimeConfig`, and a version it does not serve answers `404 endpoint_not_found`. The bundle wires the loader itself, so only code that constructed it by hand is affected.
- Cart, checkout and order share one set of domain types in `Ucp\Sdk\Domain\Common`. `Domain\Checkout\Buyer`, `Total`, `Link`, `LineItem` and `CheckoutMessage` and `Domain\Order\OrderItem` and `OrderTotal` are removed; use `Common\Buyer`, `Total`, `Link`, `LineItem` (with a `Common\Item`) and `Message`, and `Common\Item` and `Total`. `BuyerConsent` and `ConsentPurpose` move from `Domain\Checkout` to `Domain\Common`. `Common\Buyer` takes `$extensions` before the new last argument `$consent` (the checkout buyer called it `$extra`), a checkout `LineItem` is `new LineItem($id, new Item($itemId, $title, $price), $quantity, $totals, $parentId)`, and `Message` takes `MessageType` and `MessageSeverity` instead of strings. `OrderLineItem` stays and takes a `Common\Item`, whose `quantityUnit` is a `QuantityUnit` instead of a `JsonObject`.
- `Ucp\Sdk\Protocol\Version\Checkout\WireInput` is merged into `Ucp\Sdk\Protocol\Version\Shared\WireInput`, which takes JSON-pointer paths. An `invalid_request` from the cart and catalog codecs now names the member by its pointer (`"/buyer/email" must be a string.` instead of `"buyer.email" must be a string.`) and its detail `content` repeats the message instead of `Expected a string.`; one from the checkout codec names the pointer instead of the bare member name. Detail paths are unchanged. `AbstractCheckoutCodec` takes the version's `AbstractCommonCodec` as a second argument.
- `Ucp\Sdk\Security\SignatureNonceStoreInterface` is removed; implement `Ucp\Sdk\Repository\SignatureNonceRepositoryInterface`, whose methods are now `consume($scope, $keyId, $nonce, \DateTimeImmutable $expiresAt, ?string $tenantId)`, `has()` and `purgeExpired(int $nowUnixTimestamp)`, which forgets nonces whose expiry has passed. The DBAL adapter adds a nullable `expires_at` to `ucp_signature_nonces`; rows written without one are purged 600 seconds after their `created_at`, as before.
- `SecurityException::httpStatus()` is removed. The HTTP status of a security failure comes from `Ucp\Sdk\Error\ProtocolErrorCatalog`, as it already did on the wire.
- `SignatureVerificationService` takes the tenant id instead of a clock skew; the skew is the one of its `Rfc9421RequestVerifier`.
- `SecurityConfig::$ap2Enabled` (`security.ap2_enabled`, default `false`) now switches AP2 on. The profile advertises `ap2_mandate` and `Ap2MandateModule` signs and verifies only when it is `true` and a `CheckoutAp2KeysInterface` service exists. Set it to keep AP2 running.
- `SigningKeyConfig::$autoGenerate` and the bundle option `signing_keys.auto_generate` are removed. Nothing read them; provision keys with `ucp:signing-keys:generate`. `$defaultKid` is now `SigningKeyConfig`'s first constructor argument.
- `Ucp\Sdk\Repository\NegotiationSessionRepositoryInterface`, `Repository\Record\NegotiationSessionRecord`, `Ucp\Sdk\Symfony\Storage\DoctrineDbalNegotiationSessionRepository`, `DiscoveryConfig::$negotiationSessionTtl` and `discovery.negotiation_session_ttl` are removed, and the storage schema no longer defines `ucp_negotiation_sessions`. Nothing read a stored session. `DiscoveryConfig`'s later constructor arguments move up one position.
- `ucp-php-sdk/symfony-bundle` requires `ucp-php-sdk/core: ^1.0` instead of `>=0.0.10 <0.1.0`. Upgrade both packages together.
- The bundle registers `CheckoutSplitPaymentsExtension` by default: completing a checkout with more than one payment instrument is refused with `invalid_request` unless `dev.ucp.common.payment.split_payments` was negotiated. Define a service with the class id to pass a `SplitPaymentConfig`.
- `Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge::toSdkRequest()` is an instance method of the new `SymfonyHttpBridge` service; inject the service instead of calling it statically. `toSymfonyResponse()` stays static. The bundle controllers take the bridge as a constructor argument, which only affects code that constructed them by hand.
- `CartCreateCommand::$discountCodes` and `CartUpdateCommand::$discountCodes` are `?list<string>` and default to `null`. `null` means the request carried no `discounts.codes`, so the cart keeps the codes it holds; `[]` means the buyer cleared them, as the discount schema separates the two ("Replaces previously submitted codes. Send empty array to clear."). Before, both decoded to `[]`, so a provider could not tell an update that left the codes alone from one that removed them. `CartModule` now passes an empty list to `DiscountProviderInterface::apply()` too, and skips the provider only when no codes were sent. A cart provider that reads the codes handles `null`, for example with `$command->discountCodes ?? $storedCodes`.

### Added

- `Ucp\Sdk\Domain\Capability\OAuthClientCredentials` and `Ucp\Sdk\Enum\OAuthClientAuthMethod`, the client credentials the bundle hands to `IdentityLinkingAuthorizationInterface::authenticateClient()`. The reference merchant advertises `none` only, because it registers no clients; a production host should register them and require `private_key_jwt`.
- `BusinessOutcomeException::withMessages(list<Message>, ?string $continueUrl = null)` refuses an operation for several reasons at once. The error response's `messages[]` lists every message in order (type, code, content, severity, `path`, `content_type`), as `shopping/types/error_response.json` (2026-04-08) and `common/types/error_response.json` (2026-08-25) allow (`minItems: 1`, no upper bound). The first message names the exception; only error messages are accepted. `BusinessOutcomeException::messages()` returns them; the constructor is unchanged. `ProtocolError` takes a trailing optional `$messages`.
- `Ucp\Sdk\Domain\Common\Money::fromMajorUnits(float, string)` and `Ucp\Sdk\Domain\Common\MinorUnits` (`exponent()` and the signed `fromMajorUnits()`, for `Total::$amount`), the 0.0.x `MonetaryAmount` conversion back in v1. They convert a decimal amount to integer minor units with the ISO 4217 exponent of the currency (0 for JPY, 3 for KWD, 4 for CLF, 2 otherwise), rounding half away from zero, so a platform no longer carries its own exponent table.
- `Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface` with `OAuthAuthorizationRequest`, `OAuthAuthorizationDecision`, `OAuthGrant` and `OAuthTokenResponse` in `Ucp\Sdk\Domain\Capability`, the hook a host implements to run the OAuth authorization code flow. The reference merchant ships `DemoIdentityLinkingAuthorization`, which accepts a `redirect_uri` on the origin of an `https` `client_id`.
- `Ucp\Sdk\Kernel\Operation\ConfiguredCapabilityModuleInterface`, an optional module contract whose `capabilityConfig(RequestContext)` the profile builder publishes as the capability's `config`. `IdentityLinkingModule` and `PermalinkModule` implement it, so the profile now carries `config.scopes` for identity linking and the required `config.endpoint` for permalink.
- `transport.version_endpoints` (`TransportConfig::$versionEndpoints`, a new last optional constructor argument) sets a transport endpoint for one protocol version, and `TransportConfig::endpointFor()` returns the endpoint a version's profile advertises. A host serving MCP under a separate URL per version can now advertise each one; before, every version's profile carried `transport.endpoints`.
- `Ucp\Sdk\Domain\Common\Message::fieldRequired($path, $content)` builds the recoverable `field_required` error a checkout provider returns while a field it needs is missing.
- A versioned permalink route, `/ucp/<version>/v1/permalink/{items}`, for every shipped protocol version. A version the request's `RuntimeConfig` does not serve answers `404 endpoint_not_found`.
- `Ucp\Sdk\Symfony\Bridge\RequestUriExtractorInterface`, the replaceable step that turns a Symfony request into the absolute URI on `HttpRequest`. The default `RawRequestUriExtractor` keeps the current behaviour. A host that strips a path prefix before controllers run, such as Shopware's sales-channel `/de`, returns the original URI there, so the runtime configuration resolver and the public URI resolver both receive it without restoring it themselves.
- `RuntimeConfig::toBuilder()` and `RuntimeConfigBuilder::from(RuntimeConfig)` return a builder seeded with an existing config's groups and tenant id. A per-tenant `RuntimeConfigResolverInterface` can derive its result from the bundle's configured `RuntimeConfig` and override only what it owns; `RuntimeConfig::builder($baseUri)` starts from the defaults and drops the bundle configuration.
- `SecurityConfig`, `TransportConfig` and `IdempotencyConfig` have an immutable `with*()` per field, such as `$config->security->withSignaturePolicy(SignaturePolicy::Strict)->withAllowedProfileHosts([$host])`, which returns a copy validated like the constructor. A resolver that changes some fields of a group no longer restates the others from the configured `RuntimeConfig`. `TransportConfig::withEnabled()` optionally takes the endpoints too, since MCP can be enabled only together with its endpoint.
- `transport.embedded_frame_ancestors` (`TransportConfig::$embeddedFrameAncestors`, a new last optional constructor argument, and `TransportConfig::withEmbeddedFrameAncestors()`) lists the origins allowed to frame the embedded pages, kept apart from `transport.allowed_embedded_origins`, which decides which origins may read them through CORS. The embedded specification requires `frame-ancestors <host_origin>`, and the host that frames the checkout is not necessarily a site that reads it. Empty by default, which keeps the current `frame-ancestors` CSP: `transport.allowed_embedded_origins`, else `security.allowed_agent_domains`.
- `Product::withVariants()` and `ProductVariant::withInputs()` return a copy with the variants or the lookup `inputs` replaced and every other field kept, validated like the constructor (`withVariants()` recomputes `$priceRange` and `$listPriceRange`, and refuses an empty list). A provider that maps a product in steps, the base product first and its variants or the identifiers a lookup matched afterwards, no longer restates all twenty constructor arguments to change one.

### Changed

- `EmbeddedController` sends `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow` on every response, on the primary and the versioned embedded routes, preflight, a refused origin and a refused request included. The page URL carries the cart or checkout id and the host's `ec_auth` token and the page shows buyer data, so it must not be cached, leak through `Referer`, or be indexed. A host that added these headers itself can drop that.
- Checkout and order `totals` write a total's itemised `lines`, and checkout and order items write a `unit_price` and, on 2026-08-25, a typed `quantity_unit`, through the version's common codec as the cart already did. An order item's `quantity_unit` now carries `increment`; an order item without a title or price is refused with a `LogicException` when encoded, since `item.json` requires both.
- `CartModule` no longer calls `DiscountProviderInterface::apply()` when the cart provider returned a cart that already carries discounts, and keeps those. A platform whose codes change the cart totals has to apply them in its cart provider, because `apply()` returns only `Discounts`; before, a discount provider it kept for the capability was still called and had to restate what the cart held. Such a platform now needs no discount provider: registering `Ucp\Sdk\Module\DiscountModule` as a service advertises the capability, and `docs/platform-adapters.md` shows how.
- The reference merchant no longer requires a buyer email: its checkouts are `ready_for_complete` once priced. A platform that needs the email keeps that rule in its own checkout provider.
- Request and response validation uses schemas compiled by upstream's `ucp-schema generate-types` (v2.0.0, pinned in `ucp-lock.json`) into `packages/core/resources/schema/compiled/<version>/`, one type per capability, direction and operation with the `ucp_request` rules applied by upstream, instead of the SDK's own projection of the pinned tree. A 2026-08-25 location search or lookup with an `hours.open_at` without a UTC offset is now accepted, because the generated type does not carry that `pattern`.
- `composer phpstan` checks the v1 layering with [phpat](https://github.com/carlosas/phpat) rules in `tests/Architecture/`: core depends on nothing outside itself and PHP, `Enum` and `Event` only on `Enum`, the stable namespaces on neither `Kernel\Pipeline` nor `Module` and on `Internal` only through the listed helpers, protocol packs not on each other, and only the bundle's `Bridge`, `Controller` and `DependencyInjection` on `Symfony\Component\HttpFoundation`. A change that breaks one of them now fails `composer qa`.

### Fixed

- Compiling a host container no longer dies on a service whose class extends something that is not installed. `RegisterCapabilityModulesPass` looked for provider services with `class_exists()`, which autoloads every definition's class, and a missing parent is a fatal error there. FrameworkBundle's `translation.extractor.visitor.*` services need `nikic/php-parser`, a dev-only dependency on Shopware 6.5 and 6.6, so installing a plugin built on the bundle failed there. The pass now uses `ContainerBuilder::getReflectionClass()`, which skips such classes, as Symfony's own passes do.
- A `RuntimeConfigResolverInterface` can refuse a request by throwing a `UcpErrorCodeProviderInterface`, such as `new UcpProtocolException(ProtocolErrorCode::EndpointNotFound)` for a tenant that does not serve UCP. The discovery, OAuth, permalink, A2A agent card and embedded controllers now render it as that UCP error, as the kernel already did for REST and A2A operations; before, they let it escape and the request failed with `500`.
- AP2 is advertised once per release: `dev.ucp.common.payment.ap2_mandate` in the 2026-08-25 profile and `dev.ucp.shopping.ap2_mandate` in the 2026-04-08 profile. `Ap2MandateModule::capabilities()` now returns the 2026-08-25 id only, so `enabled_capabilities` must name that id to keep AP2 on in either release.
- `protocol.external_supported_versions` keeps its version keys. Symfony turned `2025-12-01` into `2025_12_01`, which `ProtocolConfig` refuses as not a `YYYY-MM-DD` date, so setting the option through the bundle made building the `RuntimeConfig` service throw.
- Forwarded headers count only from a proxy Symfony trusts. `SymfonyPublicRequestUriResolver` read `Forwarded` and `X-Forwarded-Proto`/`-Host`/`-Port`/`-Prefix` from any client, which let a caller choose the `@target-uri` its signature was checked against and, with an empty `protocol.base_uri` (the default), the host every URL in `/.well-known/ucp` was built from. Scheme, host, port and prefix now come from Symfony's trusted-proxy-aware request, so a host behind a reverse proxy configures `framework.trusted_proxies` and `framework.trusted_headers`, `x-forwarded-prefix` included when the proxy strips a path prefix. The reference merchant reads its trusted proxies from `UCP_TRUSTED_PROXIES`.
- Capability negotiation no longer builds the whole business profile on every request. With the default profile builder, payment handlers and configured modules are asked only when the profile is served, not for each operation; a host's own `ProfileBuilderInterface` service is still asked for its full profile.
- A retry is answered as one. A replayed response carries `Idempotency-Replay: 1`. MCP and A2A retries are recognised although each carries a new JSON-RPC `id`: the fingerprint covers the call's method and params, without the envelope `id` and the MCP `meta`, and the replayed response answers under the retry's `id`. Before, every MCP or A2A retry was a `409` `idempotency_conflict`. A2A `message/send` deduplicates on the message's `messageId`, as the A2A binding requires. A blank `Idempotency-Key` header no longer switches off the key MCP and A2A carry in the body.
- A signature whose nonce was already used is re-challenged with `429` `rate_limited` instead of `401` `signature_invalid`, as the signatures page allows: the signature is valid, and the agent should re-sign rather than check its key.
- `Signature-Agent` keys are fetched from the member the signature covers (`"signature-agent";key="<member>"`, else the member named like the signature's label), not from the header's first member. Under the `log` signature policy, a malformed `Signature-Agent` or an unreachable key directory is logged and the request continues unverified; before, it was answered with an error as under `strict`.
- The reference merchant's MCP endpoint runs every message through the kernel. Malformed JSON is `-32700` instead of `-32600`, `initialize` and `tools/list` are held to the body-size limit, and `notifications/initialized` is acknowledged with `202` and no body. MCP tool descriptors require `meta["idempotency-key"]` for `complete_checkout`, `cancel_checkout` and `cancel_cart`, as the binding does. `RequestContext::ATTR_JSON_RPC_METHOD` carries the JSON-RPC method to later stages.
- Loyalty is applied: with a `LoyaltyProviderInterface` service, catalog search and lookup, cart and checkout responses carry the `loyalty` map. `LoyaltyEnrichingModule` was never wired.
- Discovery sends `Cache-Control: public, max-age=` with `discovery.profile_cache_max_age` instead of a hardcoded value.
- `ucp_oauth_state.subject` is a `text` column instead of `varchar(500)`. The authorization flow stores the buyer, PKCE challenge, `redirect_uri` and scope there as JSON, so a long `redirect_uri` or scope made MySQL, MariaDB and PostgreSQL refuse the row and the authorize request fail. The bootstrapper does not alter existing columns; the v1 storage migration recreates the table anyway.

## 0.0.10 - 2026-11-26

### Added

- `allowed_embedded_origins` (`RuntimeConfiguration::$allowedEmbeddedOrigins` and `UcpSdkConfiguration::$allowedEmbeddedOrigins`, last optional argument of both), for hosts whose sites that read the embedded pages are not their agent domains. When it is set, the embedded pages and their preflight check the browser's `Origin` against it instead of `allowed_agent_domains`, so a host can let a site read its cart and checkout pages through CORS without trusting that site to publish platform profiles. It does not let a listed site frame the pages: a browser sends no `Origin` when it loads a page into an iframe, and a request without `Origin` is still answered with `X-Frame-Options: SAMEORIGIN`. Left empty, `allowed_agent_domains` decides, as before. Entries follow the rules of `allowed_agent_domains`, and an entry the SDK cannot act on fails container compilation. The platform-profile gate keeps reading `allowed_agent_domains` only. `RuntimeConfiguration::embeddedOriginAllowList()` returns the list the embedded pages apply ([#259](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/259), fixes [#258](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/258)).
- `CheckoutCompleteRequest::selectedInstrument()`. It returns the instrument marked `selected: true`, else the first instrument, else `null`, the same rule create and update apply to the `payment` they receive. An adapter that calls it no longer has to apply that rule itself. The fallback instrument keeps `selected: false`, so `false` does not mean "nothing chosen" ([#262](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/262), closes [#222](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/222)).

### Fixed

- `POST /ucp/a2a` now authenticates through `HttpRequestContextFactoryInterface`, the same path REST takes. Under the `strict` signature policy REST refused an unsigned request with `401`, while A2A served it: `RequestContextListener` skips `/ucp/a2a`, and `A2aController` built a bare request context with no profile, which skipped the `UCP-Agent` check, the platform allowlist, the profile fetch, RFC 9421 verification and capability negotiation. The controller now authenticates after the transport check and before the JSON-RPC body is parsed, so a disabled transport still answers `404`, and invalid JSON, batches and unknown methods are refused unsigned as well. A2A bodies over `max_request_body_bytes` are refused with `413` before they are digested ([#253](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/253), fixes [#206](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/206)).
- Complete Checkout refuses a request that does not carry exactly one payment instrument, unless `dev.ucp.common.payment.split_payments` is negotiated. The UCP specification requires that, and the SDK completed a checkout with no instrument or with several. It now answers `200` with the checkout and a recoverable `payment_failed` message, and places no order. The refusal runs before mandate verification, so no verifier and no `PaymentMandateVerificationEvent` sees the request. A checkout that is already completed or canceled is not refused this way, and the capability answers as before. For an unknown checkout id, the adapter's not-found error passes through as before ([#264](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/264), fixes [#225](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/225)).

### Upgrade notes

- Install both packages at `0.0.10`. The bundle now requires core `>=0.0.10 <0.1.0`: its payload mapper calls `PaymentInstrumentSelector`, which does not exist in `0.0.9`.
- No protocol change. This release still serves UCP `2026-08-25`.
- `allowed_embedded_origins` is optional and empty by default, so a deployment that does not set it serves the embedded pages exactly as before. A host that sets it should list every origin that reads its pages: an agent domain is no longer admitted there unless it is listed too. A shop that wants no embedder at all leaves the `embedded` transport off; an empty list means "not configured", because the bundle supports Symfony 6.4, where an array setting cannot default to null.
- An agent that completes a checkout with no payment instrument or with several, without split payments negotiated, now gets `payment_failed` instead of an order. A capability that implements only `completeCheckout($id)` and takes payment outside UCP is refused the same way, so its agents must send one instrument.
- A2A clients get the request-context checks of REST under every signature policy, not only `strict`; `Idempotency-Key` handling stays REST-only. A call without a `UCP-Agent` header, or with a profile that `platform_policy` or `allowed_agent_domains` refuses, is refused with `422` or `401` where it was served before.
- Refusals of the request context on A2A use the UCP error body of REST with its HTTP status: an unsigned call under `strict` answers `401` `signature_invalid`, and a context validation failure, such as an unsupported `UCP-Agent` version, answers `422` instead of a JSON-RPC `-32602` error with `400`. Errors from the operation itself keep their JSON-RPC envelope. UCP `2026-08-25` defines no A2A error format, and a JSON-RPC envelope for these refusals on A2A is left to [#254](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/254).

## 0.0.9 - 2026-11-10

### Added

- `platform_policy` (`Ucp\Sdk\Enum\PlatformPolicy`, last optional argument of `RuntimeConfiguration` and `UcpSdkConfiguration`). The default `listed` keeps the gate this SDK always had: a profile host outside `allowed_profile_hosts` is refused, and an empty list refuses every remote platform. `all` is the UCP specification's default, "any platform with a discoverable profile can interact with any business without prior registration": the host list stops gating and becomes the registry of pre-approved platforms. The fetch-safety rules apply in both modes, and `allowed_agent_domains` keeps its own gate. Under `all`, a shop no longer has to list every agent platform by hand before it can buy ([#247](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/247), fixes [#246](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/246)).
- A discovery budget for platforms outside `allowed_profile_hosts`, the specification's "fixed discovery footprint": `discovery.max_fetches_per_window` profile fetches per `discovery.window_seconds` across all origins, and a per-URL backoff of `discovery.backoff_base_seconds`, doubled per consecutive failure up to `discovery.backoff_max_seconds`. A rate-limited fetch throws `AgentProfileException::discoveryBudgetExceeded()`, which the bundle answers as `503` with `Retry-After`; a stale cached copy is served instead when there is one, and nothing is fetched while the budget says no. The backoff is keyed on the profile URL, so a request naming a bad path on a platform's host cannot lock that platform's real profile out. A fresh cache hit is never counted, and neither is a listed platform; a stale copy's revalidation takes a window slot like any other fetch. The DBAL profile cache is bounded by `platform_profile_cache_max_entries` (default 1000); over the limit, the entries that expired or expire first are dropped, never the one just written. A profile or key-directory URI is bounded to 500 ASCII characters before it is fetched, the width of the columns that store it; webhook targets are not stored and not bound. The state lives behind `DiscoveryBudgetRepositoryInterface`, with the DBAL default in two new tables, `ucp_discovery_windows` and `ucp_discovery_backoff`, which `SchemaBootstrapper` creates and `ucp:storage:cleanup` purges ([#247](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/247)).

### Fixed

- Every outbound fetch, of a profile, a key directory or a webhook, now refuses every special-use address, judged by where the connection would end up. PHP's `FILTER_FLAG_NO_PRIV_RANGE` and `FILTER_FLAG_NO_RES_RANGE` admitted shared address space (`100.64.0.0/10`), the IETF protocol block (`192.0.0.0/24`), benchmarking (`198.18.0.0/15`), site-local IPv6 and every IPv6 form that embeds an IPv4 address, so a host whose AAAA record was `::ffff:127.0.0.1` passed the validator and the fetcher connected to loopback. Mapped, compatible, NAT64 and 6to4 addresses are now classified by the IPv4 address they embed, and the special-use ranges are listed explicitly. Under `listed` only hosts the operator chose could reach this; under `all` any caller could, which is why it lands with the policy. The documentation ranges (`192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24`) are refused as well; a test or example that used them as a stand-in public address needs a routable one ([#247](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/247)).

### Upgrade notes

- Install both packages at `0.0.9`. The bundle now requires core `>=0.0.9 <0.1.0`: it wires `PlatformPolicy`, `DiscoveryGuard` and `DiscoveryBudget`, which do not exist in `0.0.8`.
- No protocol change. This release still serves UCP `2026-08-25`.
- No backward-incompatible change to the PHP API: the new constructor arguments are optional and last, the new `UrlSafetyValidator::validateAndResolve()` parameter defaults to the previous behaviour, and the per-request policy reaches the fetcher through the new `PolicyAwareAgentProfileFetcherInterface` rather than a changed method on `RequestScopedAgentProfileFetcherInterface`. Under the default `listed` policy the request path is unchanged, with one exception: the stricter special-use address rules above apply to every URL the SDK fetches, profile, key directory and webhook alike, so a listed platform or a webhook target that resolves into one of the newly refused ranges, such as shared address space (`100.64.0.0/10`), is now refused.
- Deployments on the DBAL storage adapter must run `SchemaBootstrapper::ensureSchema()` before the next `ucp:storage:cleanup`, under either policy: the cleanup now purges the two new tables, `ucp_discovery_windows` and `ucp_discovery_backoff`, and fails while they are missing.
- An implementation of `DiscoveryBudgetRepositoryInterface` of your own replaces the DBAL default by aliasing the interface. Its keys are profile URLs, not hosts.

## 0.0.8 - 2026-11-04

### Added

- `Ucp\Sdk\Model\Common\Media` and an optional, ordered `media` list as the last `Product` constructor argument. The first item is the featured media. Without an explicit `imageUrl`, `image_url` comes from the first item only when it is an image, so a video or 3D model never becomes an image URL. Omitting `media` keeps the previous payload. `Media` refuses what the pinned `common/types/media.json` refuses: an empty `type`, a `url` that is not absolute, or a `width` or `height` below 1 throws `ValidationException`. Variants carry no media yet ([#203](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/203), fixes [#99](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/99)).
- `PaymentInstrument::$selected`, an optional last constructor argument that defaults to `false`. The mapper reads the schema's `selected` flag, create and update pick the selected instrument and fall back to the first one, and complete passes the full instrument list with its selection state. The fallback keeps `selected: false` as sent, so `false` does not mean "nothing chosen" ([#202](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/202), refs [#190](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/190)).
- Package descriptions, keywords, homepage and support links in both published manifests, so Composer and Packagist searches for UCP and agentic commerce find them ([#217](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/217)).

### Changed

- The bundle's long service definitions are wired by parameter name instead of by position. Behaviour is unchanged, but a compiler pass that edits one of those definitions with `replaceArgument(<int>, ...)` must now use the parameter name, for example `replaceArgument('$urlSafetyValidator', ...)` ([#193](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/193)).
- Internal refactors with no change on the wire: request and response signing share one RFC 9421 signing primitive, and request verification runs as named steps with the same order and messages ([#233](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/233), [#238](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/238)); the schema validator is split into keyword steps ([#231](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/231)); the agent profile and key directory fetchers share one bounded JSON read ([#234](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/234)); the controllers share one `HttpRequest` conversion ([#232](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/232)).
- `composer complexity` reports cognitive complexity, parameter counts and duplication, and `composer complexity:gate` joins `composer qa` as a ratchet against `tools/complexity-baseline.json` ([#236](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/236)).
- The pinned `2026-04-08` and `2026-08-25` schema trees are re-synced, because upstream moved both tags after they were pinned. In `2026-08-25`, the media type gains optional `duration`, `name`, `preview` and `sources` fields and per-type subschemas, and the cart schema marks `cart_id` as one to omit on complete checkout. The generated catalog response schemas follow. `2026-04-08` picks up a group of upstream backports, including stricter signing-key rules in its profile schema. Nothing loads that tree at runtime. Nothing changes on the wire: what `Media` emits stays valid, and complete checkout already ignores `cart_id` (refs [#221](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/221)).

### Fixed

- `@target-uri` is now the URI the peer sent. It used to come from Symfony's `Request::getUri()`, which sorts and re-encodes the query. A signed request whose query was not alphabetical failed with `401 signature_invalid`, and the `"@target-uri";req` binding in response signatures pointed at the sorted URI. An OAuth authorize request in the usual parameter order was enough to trigger it ([#201](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/201)).
- `GET /.well-known/oauth-authorization-server` answers `404` while identity linking is not registered or is disabled, instead of `501`. Other authorization servers on the same host publish below that path, and MCP clients probing the root only continue discovery on `404`. `/ucp/v1/oauth/authorize` and `/ucp/v1/oauth/token` keep answering `501` ([#215](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/215), fixes [#214](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/214)).

### Upgrade notes

- Install both packages at `0.0.8`. The bundle now requires core `>=0.0.8 <0.1.0`: its payload mapper
  reads `PaymentInstrument::$selected`, which does not exist in `0.0.7`.
- No protocol change. This release still serves UCP `2026-08-25`.
- No backward-incompatible change to the PHP API against `0.0.7`: the new constructor arguments
  are optional and last. The BC check compares signatures only, so the behaviour changes below are
  not covered by that statement.
- `HttpRequest::$absoluteUri` now carries the query exactly as the peer sent it, no longer sorted
  and re-encoded by Symfony. Adopters see that value in their own
  `HttpRequestContextFactoryInterface`, `ResponseSignatureServiceInterface` and
  `RuntimeConfigurationResolverInterface` implementations. A host that finds the Symfony request
  behind an `HttpRequest` by comparing `absoluteUri` with `Request::getUri()` stops finding it
  whenever the query is not already in Symfony's normalised form.
- An adapter that treated `501` on the root OAuth metadata path as "identity linking off" must now
  expect `404`.
- A compiler pass that replaces an argument of a bundle service by its position must switch to the
  parameter name. Replacing a whole definition, as the Shopware plugin does, is unaffected.

## 0.0.7 - 2026-09-15

### Changed

- `supported_versions` no longer widens the set of protocol versions a request is accepted on. Its keys name versions served by other, self-contained profiles at the URIs they map to; `ShoppingOperationExecutor` used to accept a platform on any listed version and answer it in the configured version's shapes. Exactly the configured `version` is accepted now; anything else is refused with `422 version_unsupported`. The configuration node stays and is validated: keys must be `YYYY-MM-DD`, values a non-empty profile URI. See `docs/ucp-version-support-policy.md`.
- `supported_versions` keys are no longer rewritten by Symfony's key normalisation. `2026-04-08` was advertised as `2026_04_08`, a version no platform could match.

### Added

- `Ucp\Sdk\Event\VersionNegotiationObservedEvent` and `Ucp\Sdk\Enum\VersionNegotiationOutcome`. Dispatched on every shopping operation with the version the platform named, the version served, the platform profile URI and whether it was accepted, and on a refusal of the non-standard `UCP-Agent; version=` parameter. This is the measurement the single-version policy is revisited on.
- `docs/ucp-version-support-policy.md`: the decision to serve one UCP version per release line, its reasons, the cost of serving N−1, the per-version testing strategy, and the revisit trigger.
- `UcpProtocolVersion::isKnown()`, which separates a version this release can name from one it can serve.
- In profile-fetching development mode, a `UCP-Agent` profile URI that points at this deployment's own `/.well-known/ucp` is answered with the deployment's own profile, built in-process. The first request against a fresh install no longer needs a second web server to hand out an agent profile. Strictly development mode and strictly the own discovery URL; every other URI takes the normal fetch path with all of its checks.
- `ucp:dev:request`: prints a ready-to-run `curl` for a UCP operation against this deployment, with the own profile as the agent, sample body and headers included. Lists the operations when called without one.

### Fixed

- A configured `ucp_sdk.version` that this release knows but no longer serves is corrected to the served version with a deprecation, instead of failing the container build. A deployment that had pinned `2026-04-08` and then took the `0.0.6` upgrade got an `InvalidConfigurationException` during `assets:install`, which exits `255` and stops a Shopware core upgrade part-way through: one stale line in one bundle's config, surfaced as an asset-installation failure with nothing naming the line. A version the SDK cannot name at all is still refused at configuration time, because nothing downstream could act on it. Setting `version` is discouraged -- a release serves exactly one protocol version and defaults to it.

### Upgrade notes

- Install both packages at `0.0.7`. The bundle now requires core `>=0.0.7 <0.1.0`: it calls
  `UcpProtocolVersion::isKnown()` and dispatches `VersionNegotiationObservedEvent`, neither of which
  exists in `0.0.6`.
- No protocol change. This release still serves UCP `2026-08-25`; nothing an adopter advertises moves.
- `ucp_sdk.version` no longer needs to be set, and setting a superseded version is now a deprecation
  rather than a failed container build. The recommendation is to remove the key: a release serves one
  protocol version and defaults to it.

## 0.0.6 - 2026-09-11

### Changed (breaking)

- Serve UCP `2026-08-25`. `2026-04-08` remains a known historical version but can no longer be configured as the active version. Adopters must update fulfillment destinations, description objects, payment credentials and cart/checkout update payloads to the new schemas.
- Publish profile signing keys as `keys`; accept legacy `signing_keys` for this release. Negotiate capability versions and `requires` ranges, and remove capabilities whose dependencies are unavailable.
- Replace `BuyerConsent(bool, ?string)` with a reverse-DNS purpose map and purpose-aware `granted()` lookup. Read consent from `buyer.consent`; legacy model parsing does not bypass the new request schema.
- Remove the invented `UcpCapability::CatalogProduct` identifier; product detail uses `CatalogLookup`. Add the specification's discount, fulfillment, consent and identity-linking identifiers.
- Emit fixed-width ECDSA signatures and RFC 9421 algorithm names. Verification temporarily accepts legacy DER signatures and JWA names; stored keys do not need migration.
- Return `200` with a UCP error envelope for incompatible capabilities and `422` for unsupported protocol versions.

### Added

- Real product descriptions with title fallback (#98), and quantity-unit and unit-price models for products, variants and line items.
- Optional request-bound REST response signing, Ed25519 keys through the newly required `ext-sodium`, RFC 7638 thumbprint key IDs, and `Signature-Agent` / `web-bot-auth` verification.
- Profile-cache freshness and ETag revalidation through an optional extended repository interface. The DBAL cache gains a nullable `etag` column; `platform_profile_cache_ttl` has a 60-second minimum.
- Public shopping-operation and schema-bootstrap APIs, warnings for profiles without usable signing keys, reproducible schema generation, upstream drift reporting and broader test/coverage gates.
- A reproducible merchant conformance lane for `2026-08-25`, twelve enforced modules and a separate strict-signature pass.

### Fixed

- Verify the peer's actual covered signature components, require digests when appropriate, accept signatures without `expires`, and accept the default `sig1` tag.
- Serve product detail at `POST /ucp/v1/catalog/product`; retain the legacy GET route behind `legacy_routes.catalog_product_get` for migration.
- Publish all payment handlers, pad EC coordinates correctly, accept usable keys from mixed JWK sets, and unify request-specific agent-domain allowlists (#97).
- Preserve idempotent response bytes, read discount-code strings, add webhook delivery identity/retries, and improve the merchant example's fulfillment and environment handling.
- Remove the core package's phpseclib dependency. Core requires only PHP and extensions; JWK-derived PEM strings now use LF with a trailing newline.

### Upgrade notes

- Install both SDK packages at `0.0.6`; the Symfony bundle requires core `>=0.0.6 <0.1.0`. Enable `ext-sodium` and rerun `SchemaBootstrapper::ensureSchema()` when using default DBAL storage.
- This remains a pre-1.0 release. Full AP2 credentials and platform-specific MCP runtimes are outside the shared SDK. Full conformance is not claimed: see the GitHub Release for measured results and remaining limitations.

## 0.0.5 - 2026-08-06

### Fixed

- Both packages now declare the PHP extensions their sources call: `ext-openssl` (signing and key handling in each), plus `ext-filter`, `ext-iconv` and `ext-mbstring` in `core`. Found by the new used-but-undeclared check on its first run ([#119](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/119))
- `ucp-php-sdk/symfony-bundle` now requires the four packages its `src/` uses directly and did not declare: `symfony/console` (35 use statements — the six signing-key commands extend `Symfony\Component\Console\Command\Command`), `psr/log`, `symfony/event-dispatcher-contracts` and `symfony/http-client-contracts`. They arrived transitively via `symfony/framework-bundle`, which does not hard-require console: installing the bundle on its own produced `Class "Symfony\Component\Console\Command\Command" not found` as soon as a command was autoloaded ([#117](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/117))

- The conformance lane was running the merchant example in `dev`, not `prod`, and every number reported from it was measured that way. `index.php` read `APP_ENV` from `$_SERVER` and `$_ENV` only, and under PHP's built-in server an exported variable reaches neither -- `variables_order` governs the first and CGI-style population the second -- so `APP_ENV=prod` silently resolved to `dev`, which is what the runner's own comment says must not happen because dev enables development-mode profile fetching. `Kernel` had already been fixed to consult `getenv()`; the one read that decides whether those affordances exist at all had not. In genuine prod the lane scores 1 passed / 63 failed, because the suite serves its mock agent profile over plain http on loopback and the SDK refuses that outside development mode -- correctly, since a profile carries the keys that verify every request from that platform. So the affordance is genuinely required for a run against a localhost mock, and is now enabled explicitly through `UCP_PROFILE_FETCHING_DEV_MODE` in the one command that needs it rather than inherited from the whole dev container. With that single relaxation declared and everything else at prod, the lane scores the same 58 passed / 6 failed, which is also the evidence that dev mode was buying nothing else ([#171](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/171))
- `allowed_agent_domains` had two incompatible readings, and both fail closed, so whichever form a merchant configured one feature silently refused everything. The platform-profile gate matched entries as bare domains with subdomain matching, so `https://agent.example` was compared against a host of `agent.example` and matched nothing that could exist; the embedded transport's CORS check normalised entries as full origins and dropped anything without a scheme, so `agent.example` produced an empty allow-list. `agent.example` therefore gated profiles correctly and refused every agent's frame, and `https://agent.example` did the reverse -- and because refusal is the safe direction in both, the symptom was "the embedded transport does not work" rather than anything that looked like a bug. Both now read one shared allow-list. An entry is a domain, which covers its subdomains and admits https only -- plus http for `localhost`, `127.0.0.1` and `::1`, a carve-out the profile-fetching development mode already had -- or a full origin, which is then compared as one, exactly, since spelling out a scheme is a request to be specific. A bare domain does not cover a non-default port, because a port is part of an origin and `localhost:8081` is very likely somebody else's application. An entry the SDK cannot act on now fails container compilation instead of being skipped at request time. An entry may also be an address literal in any of its spellings -- `127.0.0.1`, `::1`, `[::1]` -- which is how the loopback set is configured, since those and `localhost` are one host and which appears depends on how the app was started rather than on who it should trust; an address is matched exactly, because it has no subdomains and suffix-matching one would admit a name that merely ends in those digits ([#169](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/169))
- `ConnectionFactory` no longer carries a fallback for a Doctrine DBAL without `DsnParser`. That class has shipped since DBAL 3.6 and `ucp-php-sdk/symfony-bundle` requires `^3.7 || ^4.0`, so the `class_exists()` guard could never take its other branch. A fallback that cannot run is worse than none: it reads as support for a configuration nothing tests ([#169](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/169))

- A business publishing a profile it cannot sign anything with now says so in the log. With no key provisioned and `signing_keys.auto_generate` off, the profile provider returns an empty key set and nothing downstream treats that as unusual: discovery succeeds, `keys` is published empty, and no platform can verify anything the business sends -- the first visible symptom being a webhook dispatch that reads as the business never announcing the order. The warning fires once per process on the first profile build, and only when `signature_policy` is not `off`, because a business that signs nothing is not misconfigured. It is not a container-build check on purpose: at build time a key provisioned by hand is indistinguishable from no key at all, so the warning would be wrong about as often as it was right, and one that cries wolf teaches operators to filter it ([#170](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/170))
- The merchant example generates its signing key on first use, so it boots into a state where it can sign what it publishes rather than needing a provisioning step nothing tells you about. A real merchant should leave `auto_generate` off and run `ucp:signing-keys:generate`, which is why the SDK warns instead of doing this for everyone: a key that appears by itself is a key nobody decided to trust ([#170](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/170))
- A signature carrying no `expires` is no longer refused. The specification's default signature shape is `created` and `keyid` and nothing else -- `expires` belongs to the web-bot-auth shape -- and this SDK required it, so it rejected every peer signing the way the spec describes, with `Signature-Input is missing required parameters.`, a message that named none of them. It is the same class of defect as emitting DER signatures: self-consistent, green against our own signer, and unable to talk to anyone else. An explicit `expires` is still honoured; without one the signature's age is bounded by the same window, so dropping it does not turn a captured signature into a permanent credential. Found by `shopware/ucp-conformance-agent`, an external agent that derives its signer from the specification rather than from any implementation -- one bug that accounted for five of nine non-passing verdicts, because it blocked every signed request ([#172](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/172))
- The published profile is cacheable. Nothing set `Cache-Control` on `/.well-known/ucp`, so Symfony's default `no-cache, private` went out -- the SDK was telling every platform not to cache the one document they all fetch, and to treat it as private when it is the same for every caller by construction. It is now `public` with a `max-age` from the new `ucp_sdk.profile_cache_max_age` (default 300, floor 60, which is the spec's) plus `must-revalidate` ([#173](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/173))
- `code_challenge_methods_supported: ["S256"]` is advertised in the OAuth authorization-server metadata. RFC 8414 reads an omitted value as "not supported", so a correct agent had to conclude PKCE was unavailable and fall back to a bare authorization code -- the flow PKCE exists to replace. `plain` is deliberately absent, being a downgrade an authorization server should not offer ([#173](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/173))
- An unsupported A2A method answers `200` with a JSON-RPC `-32601` error instead of HTTP `404`. A JSON-RPC client reads the envelope; a 404 says the *endpoint* is missing, which is a different problem with a different remedy, and it discards the error object naming the real one. The parse and invalid-params paths still answer 4xx, because a body that cannot be decoded has no request id to answer with and so no envelope to carry an error ([#173](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/173))
- The merchant example refuses an unknown cart id instead of inventing an empty cart for it. It returned a cart carrying a `cart_not_found` warning, so an agent reading the status rather than the messages would add items to something the business does not have -- and the fabricated cart had no totals, so it failed response validation and the caller received `invalid_request` about our own response rather than `not_found` about their id ([#173](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/173))

### Changed

- `oneOf` and `anyOf` validation failures now say what rejected the payload. When no branch matched, each branch's own first violations are reported — closest branch first, named by the schema's `title` (`"Checkout"`, `"Shipping Destination"`) — and when several matched, the count and the names of the ones that did. The previous message, `$ must match exactly one allowed schema.`, was identical for both, and they need opposite fixes: add the field a branch wants, or remove the field that makes a second branch match ([#114](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/114))

### Changed (breaking)

- `OrderConfirmation::$permalinkUrl` is now required and non-nullable. `types/order_confirmation.json` marks both `id` and `permalink_url` required, so an order confirmation without a permalink can never produce a valid response — while the optional-and-filtered property made that the easiest object to build, and the failure surfaced as an opaque schema error on the *business's own* response. Consumers that relied on the default now get a type error where they construct it ([#114](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/114))

## 0.0.4 - 2026-08-05

### Added

- `UcpErrorDescriptor`, the transport-agnostic mapping from a throwable to the `type`, `code`, `severity` and HTTP status of a UCP failure, plus `toMessage()` to render it as a spec-conformant error `Message`. A consumer serving UCP over something other than HTTP — an MCP tool, an A2A task — no longer has to reimplement `ExceptionListener`'s mapping, or report every failure as an untyped internal error because it has none ([#111](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/111))
- `PaymentInstrument` keeps the `billing_address` the spec puts on it. `types/payment_instrument.json` defines a `postal_address` there, and it was dropped in mapping, so a conformant billing address never reached an adapter — which for a cart with nothing to ship is the only address UCP offers ([#112](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/112))
- `CheckoutCreateRequest` carries `payment`. `checkout.json` annotates it `create: optional`, but the model had no slot, so an instrument supplied on create was discarded before any adapter saw it ([#112](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/112))

### Fixed

- HTTP error bodies now carry `code` and `severity` on every message. `types/message_error.json` requires both, and only `NegotiationException` and `AgentProfileException` supplied them: a validation, signature, not-found, capability, idempotency or configuration failure answered with `type` and `content` alone, which is not a conformant error message ([#111](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/111))
- `checkout.create` and `checkout.update` read payment from the spec-shaped `{"instruments": [...]}`, preferring the instrument marked `selected`. They read a top-level `handler_id` that the shape does not have, so a conformant payload silently became an instrument with an empty handler id — the failure `checkout.complete` was given a list-aware path to avoid, which these two never got. The flat single-instrument shape still works, and a payment object naming no instrument now yields no instrument instead of one with an empty handler id ([#112](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/112))

## 0.0.3 - 2026-08-04

### Added

- `CheckoutCompleteRequest`, plus the opt-in `PaymentAwareCheckoutCapabilityInterface` and `PaymentAwareCheckoutAdapterInterface`, so `checkout.complete` can read the payment the protocol marks as required for it. Implementations that do not opt in are still called through `completeCheckout()` unchanged ([#107](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/107))
- `Cart` accepts an `extra` array for capability extension fields, matching `Checkout` and `OrderView` ([#107](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/107))
- `AgentProfileException` for agent-profile fetch failures, carrying an `errorCode` of `agent_profile_unreachable`, `agent_profile_unavailable`, `agent_profile_too_large`, or `agent_profile_invalid` ([#108](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/108))
- an advisory PHP 8.5 lane in the test matrix, so forward-compatibility regressions surface without blocking pull requests ([#109](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/109))

### Changed

- the generated `checkout.create` and `checkout.update` request schemas now publish the capability extension fields the SDK already reads — `cart_id`, `discounts.codes`, `fulfillment`, and `buyer.consent`. `required` is unchanged and every new field is optional ([#107](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/107))
- completion payments now pass through the registered mandate verifiers and `PaymentMandateVerificationEvent`, as `checkout.update` already did. A no-op when no verifier is registered or no instrument was named ([#107](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/107))
- `checkout.create` accepts `cart_id` as an alternative to `line_items`, so a cart-to-checkout conversion no longer has to re-send the line items the cart already owns ([#101](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/101))

### Fixed

- `cart.update` merges the resource id into the payload, so callers that supply the id in the route or tool argument no longer get `$.id is required`. A request with no id anywhere now fails as a `BadRequestHttpException` rather than a `ValidationException`, matching every other id-bearing operation ([#107](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/107))
- agent-profile fetch failures are now typed as `UcpException` instead of plain `\RuntimeException`, so a transport failure, non-200 status, oversized response, or undecodable body answers `424` with a diagnosable message and a spec-conformant error message object instead of an opaque `500 Internal server error.`; the failure is also logged with the throwable attached ([#108](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/108))
- the public API snapshot is now identical on every supported PHP version; a return type matching its declaring class renders as `self` on all of them, because PHP 8.5 resolves `self` in reflection while 8.2-8.4 report it literally, which made `composer public-api:check` fail on 8.5 regardless of the change under test ([#109](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/109))
- the PHP container now builds on 8.5; `dom` and `xmlwriter` are no longer reinstalled, since they ship enabled in the official images and rebuilding `dom` fails on 8.5 without liblexbor headers ([#109](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/109))
- `ucp-php-sdk/symfony-bundle` now requires `ucp-php-sdk/core` as `>=0.0.2 <0.1.0` instead of `^0.0.2`. Composer's caret pins the patch on `0.0.x`, so the old constraint excluded every future release of core, including this one

## 0.0.2 - 2026-07-22

### Added

- typed order adjustment models for cancellations, refunds, returns, credits, and disputes ([#89](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/89))

### Changed

- `MonetaryAmount` now converts major to minor units using ISO 4217 minor-unit exponents per currency and normalizes currency codes to uppercase ([#92](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/92))

### Fixed

- restored PHP 8.1 compatibility for the published packages and added a PHP 8.1 source-lint CI lane to prevent regressions ([#94](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/94))
- fixed repository resolution in the tag-triggered draft-release workflow ([#88](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/88))

### Dependencies

- updated the monorepo split action and development tooling ([#81](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/81), [#83](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/83), [#86](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/86), [#91](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/91))

## 0.0.1 - 2026-07-13

### Added

- signing-key commands (`ucp:signing-keys:generate` / `list` / `show-public`) now accept an optional `--tenant` identifier and route to the tenant-aware repository when one is provided; without it they behave exactly as before (global scope) ([#73](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/73))
- new `ucp:signing-keys:retire` and `ucp:signing-keys:delete` commands complete the key lifecycle (both tenant-aware) ([#73](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/73))
- the signing-key commands are no longer `final`/`@internal` and expose a `resolveTenantIdentifier()` extension point, so integrators (e.g. the Shopware plugin) can map a domain-specific option to the tenant instead of shipping their own commands ([#73](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/73))
- `resolveTenantIdentifier()` now receives the command's `OutputInterface`, so an override can prompt interactively or print guidance; an override may throw to abort the command (the exception surfaces as a non-zero exit) ([#76](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/76))
- enforce UCP request-time negotiation so requests are validated against the negotiated protocol version and capabilities ([#65](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/65))
- runtime capability enablement, allowing capabilities to be toggled on at runtime rather than only at build time ([#50](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/50))
- improved remote profile validation for discovered/remote UCP profiles ([#47](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/47))
- additional validation schemas covering previously unschema'd payloads ([#42](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/42))
- improved JSON parsing error handling with clearer failure reporting ([#45](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/45))
- storage smoke tests to guard the default storage adapters ([#38](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/38))

### Changed

- lowered the PHP requirement from `^8.2` to `^8.1`; `readonly class` declarations were replaced with individually `readonly`-annotated promoted properties across core, symfony-bundle, and examples ([#13](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/13))
- removed Symfony dependencies from the framework-free core package ([#53](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/53))
- adopted `phpseclib` for signing operations
- marked internal-only classes as `@internal` to clarify the public API surface ([#52](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/52))
- refactored the UCP response envelope and money serialization to be spec-derived ([#67](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/67))
- improved integrator onboarding documentation and closed review gaps ([#72](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/72))

### Fixed

- include the negotiated UCP metadata in REST response envelopes ([#68](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/68))
- make the catalog-product REST binding protocol-conformant and emit the catalog-product capability ([#69](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/69))
- require the UCP agent header on incoming requests ([#66](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/66))
- fail on duplicate registry entries instead of silently overwriting ([#51](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/51))
- fix the OAuth metadata route ([#41](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/41))
- fix idempotency claim handling, including concurrent idempotency safety ([#39](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/39))
- fix digest verification result reporting ([#49](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/49))
- fix A2A update-id validation ([#70](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/70))
- fix discovery signing keys ([#35](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/35))
- limit database introspection to SDK-owned tables only ([#36](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/36))
- fix outbound webhook publishing ([#40](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/40))
- expose MCP endpoints as metadata-only ([#43](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/43))
- match the full request origin during origin validation ([#44](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/44))

### Security

- fail closed when encrypted-storage decryption fails, rather than returning plaintext or empty data ([#48](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/48))
- mitigate SSRF in outbound/remote profile fetching ([#37](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/37))

## 0.0.1-alpha1 - 2026-05-28

- first alpha release track for the shared UCP PHP SDK ([#1](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/1))
- framework-free core package with protocol models, negotiation, signing, idempotency, validation, and adapter contracts ([#1](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/1))
- Symfony bundle with REST routes, default storage adapters, and signing-key commands ([#1](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/1))
- example Symfony apps for bootstrap and merchant flows ([#1](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/1))
- QA tooling for tests, static analysis, dead-code checks, coverage, and mutation reports ([#1](https://github.com/agentic-commerce-alliance/ucp-php-sdk/pull/1))
