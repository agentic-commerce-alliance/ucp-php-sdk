# Security Model

The shared SDK currently provides the common protocol security pieces needed by REST integrations.

## Current Pieces

- `Content-Digest` support
- RFC 9421 request verification through `Security\SignatureVerificationService` and `Rfc9421RequestVerifier`, and signing through `Rfc9421RequestSigner` and `Rfc9421ResponseSigner`
- deterministic JSON output for SDK-local canonicalization through `Security\JcsCanonicalizer` (RFC 8785)
- replay protection through `Repository\SignatureNonceRepositoryInterface`, which remembers a nonce until the signature it came with can no longer verify
- managed signing key generation and public JWK projection
- discovery signing key publishing
- idempotency handling
- remote platform-profile fetch allowlists, and a `security.platform_policy` that decides whether they gate (`listed`) or name the pre-approved fast lane (`all`)
- a bounded discovery budget for platforms outside the allowlist: a fixed-size profile cache (in the bundle's DBAL adapter, which drops the entries that expired or expire first, the closest the table comes to least recently used), fetches per window across all callers, and a backoff per profile URL after failures.
  The window is global, not per tenant or per caller: it is the specification's fixed footprint, so one party sending many cold profile URIs uses up the window for every unknown platform.
  Pre-approved platforms in `security.allowed_profile_hosts` are never deferred, so listing the platforms a business depends on is what keeps them reachable.
  A profile is fetched before the request's signature is verified, under either policy; the fetch-safety rules are therefore the only thing between an unauthenticated request and an outbound connection, and under `all` loopback stays refused outside development mode for that reason.
- request body size enforcement before signature verification and validation
- a `security.signature_policy` that covers every UCP route the SDK serves: REST under `/ucp/v1` through `RestFrontController`, and `POST /ucp/a2a` through `A2aController`. Both hand the request to `UcpKernel`, whose `SignatureVerificationStage` enforces the policy.
  The embedded pages and the `/.well-known/*` discovery documents are not signed.
  The SDK serves no MCP route, so a host that does must run the same checks itself; `UcpOperationBus` does not verify signatures.
- AP2 mandates on checkout through `Module\Ap2MandateModule` and `Security\SdJwtMandateVerifier` (see [AP2 Mandates](#ap2-mandates))

## Signature Wire Format

What goes on the wire, because getting any of it wrong produces a signature that verifies
locally and nowhere else.

- **ECDSA signatures are fixed-width `r || s`** — 64 bytes on P-256, 96 on P-384 — as RFC 9421
  section 3.3.1 requires. `openssl_sign()` returns DER, which is a different encoding of the
  same signature, so it is converted on the way out and back on the way in.
- **`Signature-Input` names the algorithm from RFC 9421's registry** (`ecdsa-p256-sha256`), not
  by its JWA name (`ES256`). Managed keys still *store* the JWA name, which is what a JWK's
  `alg` member carries.
- **Verification rebuilds the signature base from the components the peer covered**, in the
  order it listed them. A component this SDK cannot resolve is refused rather than skipped: a
  base that silently omits a covered component confirms nothing about it.
- **`@signature-params` is reproduced byte for byte** from the received header. Re-serialising
  it would reorder parameters and drop unrecognised ones, and either changes the base.
- **`Content-Digest` is required exactly when the signature covers it.** It is representation
  metadata (RFC 9530), so a bodyless `GET` has none. A request that carries a body whose covered
  components omit `content-digest` is refused — otherwise dropping it from the list would leave
  the body unattested while the signature still verified.
- **Keys come from the `UCP-Agent` profile only.** Every signature, untagged or
  `tag="web-bot-auth"`, is verified against the `keys[]` of the platform profile the `UCP-Agent`
  header names, because that profile is the identity every later stage acts on (idempotency
  scope, negotiated capabilities, the platform a host sees). A `Signature-Agent` key directory
  is never fetched: the UCP overview (Identity Resolution Algorithm) says a key resolved through
  it proves control of that key source, not of the `UCP-Agent` profile, and leaves it to policy
  whether that distinct identity suffices. Here it does not, since otherwise anyone controlling a
  key directory could sign requests the SDK attributes to another platform. When the member
  names the profile itself, which is the dual-audience shape, its key set is the profile's
  `keys[]` anyway. A covered `signature-agent` is verified as an ordinary component, and a
  `web-bot-auth` signature must still name its key by RFC 7638 thumbprint. A platform that signs
  with a key published only in a separate directory has to add it to its profile's `keys[]`.

For one release, verification also accepts DER-encoded signatures and the JWA algorithm name,
so a peer running an older build of this SDK keeps working.

## Negotiation Failures Are Not All Transport Errors

The spec assigns different statuses by kind, and this SDK follows them:

| Code | REST status | Why |
| --- | --- | --- |
| `capabilities_incompatible` | `200` | A business outcome — the handler ran on the inputs it was given and reported what it found. Carried inside a UCP response with `ucp.status: "error"`. |
| `version_unsupported` | `422` | A transport error: the platform's profile version is not one this business can use. |

## Key Lifecycle

Managed keys are stored through `ManagedSigningKeyRepositoryInterface`.

Public discovery keys are derived from managed keys through `SigningKeyManagerInterface`.

The bundle ships commands for:

- generating keys
- listing keys
- showing public discovery keys

Webhook publishing does not generate keys on demand anymore.
Operators should create keys ahead of time and rotate them deliberately.

## Replay And Idempotency

- signature replay state is stored separately from idempotency records
- a replayed signature nonce is re-challenged with `429` `rate_limited`, before idempotency runs; a retry re-signs with a fresh nonce and the same idempotency key, and gets the stored response with `Idempotency-Replay: 1`, signed afresh
- the idempotency key comes from the `Idempotency-Key` header, else from MCP `meta["idempotency-key"]` or the A2A message's `messageId`; a blank header counts as absent
- REST requests are fingerprinted by their raw body bytes; A2A and MCP calls by their method and params without the envelope `id` and MCP `meta`, and a replay answers with the retry's JSON-RPC `id`
- request idempotency is only applied to mutating requests
- `IdempotencyStage` releases a pending idempotency claim on `5xx`
- idempotent response bodies are encrypted at rest in the default storage adapter
- unreadable encrypted idempotency response bodies fail closed instead of falling back to plaintext JSON
- changing `ucp_sdk.storage.encryption_secret` without migrating default storage invalidates encrypted idempotency rows
- oversized idempotent responses are marked non-replayable instead of being re-executed silently

## OAuth Authorization

- the OAuth endpoints are off by default: authorize and token answer `404` without an `IdentityLinkingAuthorizationInterface` service, and the metadata documents answer `404` while identity linking is not registered or not served
- the host decides whether a `redirect_uri` is registered for a `client_id`, who the buyer is, whether they consented, and which tokens to issue; the SDK never names a subject from request parameters
- an unregistered `redirect_uri` or a missing `client_id` is answered with `400` and never redirected (RFC 6749 section 4.1.2.1)
- PKCE `S256` is required; `plain` is not offered
- the token endpoint requires the `redirect_uri` the code was issued for, and the same `client_id`
- the token endpoint authenticates the client with exactly one method the metadata advertises in `token_endpoint_auth_methods_supported`; the bundle parses `client_secret_basic`, `client_secret_post`, `private_key_jwt` and `none`, the host checks the credential, and every failure is `401 invalid_client` (RFC 6749 sections 2.3 and 5.2)
- the token endpoint serves a grant type only when the metadata lists it in `grant_types_supported` and the bundle can redeem it; `refresh_token` needs an `IdentityLinkingRefreshInterface` service, which must refuse a token issued to another client, refuse a wider scope, and rotate refresh tokens with reuse detection (RFC 6749 section 6, RFC 9700 section 2.2.2). The default metadata lists `authorization_code` only
- `/ucp/v1/oauth/revoke` (RFC 7009) authenticates the client like the token endpoint and asks the host to revoke the token, which must refuse another client's token and, for a refresh token, invalidate every access token issued from it. The metadata advertises `revocation_endpoint_auth_methods_supported` as the token endpoint's methods
- every authorize redirect carries `iss` (RFC 9207)
- the issuer and every OAuth endpoint in `OAuthServerMetadata` must be https (RFC 8414 section 2), with no development-mode escape: serve a local environment over https to test identity linking (decision IL18)

## User Identity Tokens

- an operation gated by a scope in the identity linking `config.scopes` needs a user identity token (`Authorization: Bearer`); the kernel's `IdentityStage` enforces the well-known scopes of each capability specification: `cart:manage` and `checkout:manage` for every operation, `catalog.search:read` and `catalog.lookup:read` for the catalog, `order:read` for reading an order and `order:manage` for anything else on it
- the host verifies the token through `IdentityLinkingTokenVerifierInterface` (signature or lookup, `iss`, `aud`, `exp`, the client it was issued to, per-scope policy) and returns a `BuyerIdentity`, which providers read from `RequestContext::buyerIdentity()`
- without a verifier, a gated operation is refused: the SDK does not let an advertised gate stay open
- no token on a gated operation is `401 identity_required` with `WWW-Authenticate: Bearer realm="<issuer>", resource_metadata="..."`; an invalid, expired or unverifiable token adds `error="invalid_token"`; a valid token without the scope is `403 insufficient_scope` with `error="insufficient_scope"` and `scope` listing the full required set (RFC 6750 section 3, RFC 9728 section 5.1)
- a token on an operation no scope gates is still verified, and refused when invalid; without a verifier it is ignored and the request stays agent-authenticated
- the check runs after operation resolution and before idempotency, so a refusal is never stored as the answer to an `Idempotency-Key`
- a custom scope is the host's to enforce: throw `BearerChallengeException::insufficientScope()` from the provider

## OAuth State

- authorization codes are stored as SHA-256 hashes, not in plaintext
- refresh tokens are encrypted at rest in the default storage adapter
- unreadable encrypted refresh tokens fail closed instead of falling back to stored plaintext
- changing `ucp_sdk.storage.encryption_secret` without migrating default storage invalidates encrypted refresh tokens
- authorization codes are single-use and short-lived by default

## Cleanup

The bundle exposes `ucp:storage:cleanup` to purge expired OAuth state, idempotency rows, negotiation sessions, cached platform profiles, signature replay nonces, and retired signing keys beyond the configured retention window.

## AP2 Mandates

The bundle wires `Ucp\Sdk\Module\Ap2MandateModule` only when the host registers a service that
implements `Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface`. `RegisterCapabilityModulesPass`
then passes it that service and the bundle's `Ucp\Sdk\Security\SdJwtMandateVerifier`, and tags the
module as a capability module, a checkout extension, and a response sealer. Without that service
there is no AP2 module at all.

`CheckoutAp2KeysInterface` supplies the key material:

- `signingKey()`: the business's active managed key, used to sign `ap2.merchant_authorization`
- `businessKeys()`: the business's published verification keys, including retired keys still in
  their grace period
- `platformKeys()`: the keys from the requesting platform's profile

The reference implementation is
[DemoAp2KeysProvider](../examples/merchant-symfony-app/src/Bridge/DemoAp2KeysProvider.php).

The module declares `dev.ucp.common.payment.ap2_mandate`, which the 2026-04-08 profile publishes as
`dev.ucp.shopping.ap2_mandate`; each profile carries one of the two. The module acts only when that
release's id is negotiated for the request:

- **Every checkout response** gets `ap2.merchant_authorization`, a detached JWS over the
  JCS-canonicalised checkout without its `ap2` member, signed with `signingKey()` (`Security\DetachedJwsSigner`).
- **`complete_checkout`** is refused unless all of these hold:
  1. the request carries `ap2.checkout_mandate` (otherwise `mandate_required`)
  2. the platform profile has at least one key (otherwise `agent_missing_key`)
  3. the mandate verifies as an SD-JWT presentation with key binding against `platformKeys()`
  4. the verified claims embed a `checkout` object (otherwise `mandate_scope_mismatch`)
  5. that checkout's `ap2.merchant_authorization` verifies against `businessKeys()`
     (`merchant_authorization_missing`, `merchant_authorization_invalid`)
  6. its `id`, `totals`, and `line_items` equal the stored session after JCS canonicalisation
     (`mandate_scope_mismatch`)

`SdJwtMandateVerifier::verify()` checks, in order:

- the issuer JWT signature against the supplied keys (matching `kid` when present, and the key's
  algorithm)
- `exp` and `nbf`, with 60 seconds of clock skew by default (`mandate_expired` for an expired
  mandate)
- `_sd_alg` is `sha-256`, `sha-384`, or `sha-512` (default `sha-256`)
- every disclosure is referenced by exactly one digest, and no disclosed claim collides with an
  existing one
- a key binding JWT is present, has `typ` `kb+jwt`, and verifies against the issuer's `cnf.jwk`
- the key binding `iat` is not in the future and is at most 300 seconds old by default
- `sd_hash` matches the presentation
- `aud` and `nonce`, only when the caller passes an expected value

Every other failure is reported as `mandate_invalid_signature`. The bundle constructs the verifier
with the clock only, so the skew and key binding age keep their defaults, and it constructs
`Ap2MandateModule` without an audience, so the key binding `aud` is not checked. To change either,
define `SdJwtMandateVerifier` or `Ap2MandateModule` yourself; the pass leaves an existing
`Ap2MandateModule` definition alone.

What the SDK does not do:

- It does not verify the AP2 `payment_mandate` at `payment.instruments[*].credential.token`. The
  spec leaves that to the payment handler or PSP. Register a
  `Provider\Extension\PaymentMandateVerifierInterface` service and the pass hands it to the
  module, which then calls it for every instrument that carries a token.
- It does not resolve trust anchors for mandate issuers. The issuer keys are whatever
  `platformKeys()` returns.
- AP2 is opt-in. The profile advertises `ap2_mandate`, and the module signs and verifies, only
  when `ucp_sdk.security.ap2_enabled` (`SecurityConfig::$ap2Enabled`) is true, a
  `CheckoutAp2KeysInterface` service exists and the platform negotiated the capability. The flag
  defaults to `false`.
