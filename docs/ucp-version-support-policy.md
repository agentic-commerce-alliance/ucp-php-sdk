# UCP version support policy

Decision of record for 1.0.0: **one installation serves every UCP version it enables, side by
side, from one code base.** This release can serve `2026-08-25` and `2026-04-08`
(`UcpProtocolVersion::servableVersions()`). Each version has its own protocol pack, its own
profile, and its own routes. Business code is written once, against the version-neutral domain
objects in `Ucp\Sdk\Domain`.

This replaces the 0.0.x policy of exactly one version per release line. That policy and the
measurements behind it are in the git history of this file; the facts it rested on are kept below
because they still explain the design.

## Why this document exists

`0.0.6` switched from `2026-04-08` to `2026-08-25` outright and broke adopters: `keys[]`
replaced `signing_keys[]`, the payment extensions moved namespace, fulfillment was
restructured. Platforms that had not moved yet could no longer talk to an upgraded business. v1
answers that by making the wire format a per-version plug-in rather than a property of the
release.

## What the specification guarantees

UCP does **not** promise additive versioning across releases. It promises additive changes
*within* a dated snapshot and an **exact match across** snapshots. From
`ucp.dev/latest/specification/overview/`:

> the match is exact: an older date is available only when the Business advertises it in
> `supported_versions`.

The specification enumerates a breaking-change class for exactly this case. `2026-08-25`
renamed fields, moved a namespace and restructured an object; that is the class behaving as
designed, not the specification breaking its own rules. Reading UCP as "additive, so an older
platform will still work against a newer business" is the assumption this document corrects.

## How negotiation works

Version selection happens at discovery time, not per request:

1. The platform fetches the business profile at `/.well-known/ucp`. The profile names one
   `ucp.version` and, optionally, a `supported_versions` map.
2. Each `supported_versions` entry maps an **older date to a self-contained profile URI**, with
   its own capabilities, endpoints and signing keys. Serving an older version means serving a
   whole second profile at a second location, not flipping a flag on the first one.
3. The platform picks the profile whose version it speaks and sends every request to the
   endpoints that profile lists, identifying itself with `UCP-Agent: profile="…"`.

There is no protocol version header, and a `version="…"` parameter on `UCP-Agent` is **not** in
the specification. v1 does not read one: the version a platform speaks is the
`ucp.version` of the profile its `UCP-Agent` header points at.

The consequence: a platform on `2026-04-08` that reaches the `2026-08-25` endpoints has already
made a mistake the protocol says it should not make. The right answer is
`422 version_unsupported`, not a best-effort reply in shapes it will misread.

## What upstream does

- **Official Python SDK.** `0.5.x` serves `2026-08-25`; `0.4.x` serves `2026-04-08`. One
  version per release line.
- **Official JS SDK.** Code-generated from one dated schema set per release. One version per
  release line.
- **Upstream conformance suite.** Takes a single `ucp_version` and pins a single SDK ref. It
  cannot run a version matrix, so a multi-version implementation would have no upstream way to
  prove it conforms on more than one of them.

The other SDKs are single-version by construction. v1 departs from that, so the testing cost
falls on this repository: each served version needs its own conformance run.

## Adoption, and the Shopify contrast

Per `ucpchecker.com/specs`, over 17,197 verified stores as of September 2026:

| Version | Share of stores |
|---|---|
| `2026-08-25` | 61 % |
| `2026-04-08` | 38 % |
| January 2026 versions | about 26 stores |

Shopify, which accounts for roughly 99 % of those stores, advertises `2026-01-23` and
`2026-04-08` in `supported_versions` alongside the newest. So the market leader serves three
versions. That is the strongest argument for multi-version support.

Store-side distribution says nothing about which version the
**agents** pin, and the agents are the traffic. A business that serves only the newest version
loses nothing if every agent it cares about speaks it, and loses a great deal if a major agent
does not. That number is unmeasured: UCP platforms advertise their version only indirectly,
through the profile their `UCP-Agent` header points at, and there is no public registry of it.
v1 reports that signal through `VersionNegotiationObservedEvent` (see below).

## How v1 serves several versions

### Protocol packs

Everything that differs between spec versions lives in a protocol pack, one per version, under
`packages/core/src/Protocol/Version/`:

- `V20260825\ProtocolPack`
- `V20260408\ProtocolPack`

Both implement `Ucp\Sdk\Protocol\ProtocolPackInterface`: the version, the spec metadata, the
profile codec, the wire decoder and encoder, the pinned schema root, the capability name mapping,
and the schema reference for each operation. The bundle registers both packs in
`Ucp\Sdk\Protocol\ProtocolPackRegistry`. The kernel, the operation bus, the capability modules
and the providers are version-neutral; they ask the pack bound to the request.

Request and response schemas are the pinned upstream trees in
`packages/core/resources/schema/pinned/<version>/`, compiled per operation by upstream's
`ucp-schema generate-types` into `packages/core/resources/schema/compiled/<version>/` and loaded
per version from there by `Ucp\Sdk\Symfony\Validation\OpisSchemaValidator`. Adding a version
means pinning it, adding its manifest to `scripts/compile-ucp-schemas.sh` and recompiling.

### Configuration

| Key | Default | Meaning |
|---|---|---|
| `ucp_sdk.protocol.primary_version` | `UcpProtocolVersion::current()` (`2026-08-25`) | The version served at the unversioned routes. Must be servable by this release |
| `ucp_sdk.protocol.enabled_versions` | `[]`, which means the primary version only | Every version mounted. Must contain the primary version, and every entry must be servable |
| `ucp_sdk.protocol.external_supported_versions` | `[]` | Older versions served by **another** deployment, keyed by `YYYY-MM-DD`, valued with that deployment's profile URI. Advertised only |
| `ucp_sdk.protocol.fulfillment_on_catalog` | `false` | Lists `catalog.search` and `catalog.lookup` in fulfillment's `extends` (2026-08-25 and later). Off, fulfillment extends checkout only. Turn it on only when catalog responses carry `fulfillment` on each variant, which the SDK's catalog codec does not write yet |

`Ucp\Sdk\Config\ProtocolConfig` enforces the constraints. The same fields are available on
`RuntimeConfig::$protocol` for code that builds its configuration through
`RuntimeConfigResolverInterface`.

### Routes

`Ucp\Sdk\Symfony\Routing\DynamicVersionRouteLoader` mounts the primary version at the
unversioned routes (`/.well-known/ucp`, `/ucp/v1/{path}`, `/ucp/a2a`,
`/.well-known/agent-card.json`, `/ucp/embedded/{type}/{id}`), and every other enabled version at:

- `/.well-known/ucp/{version}`
- `/ucp/{version}/v1/{path}`
- `/ucp/{version}/a2a`
- `/ucp/{version}/agent-card.json`
- `/ucp/{version}/embedded/{type}/{id}`

A version that is not enabled has no routes. The loader reads the container's `RuntimeConfig`, so
the mounted set is fixed when the container is built. A `RuntimeConfigResolverInterface` that
returns fewer enabled versions for a given request still narrows what that request may use (see
below), but it cannot mount a version the container configuration does not enable.

### Profiles

`DefaultProfileBuilder` builds one leaf profile per version. Only the primary version's profile
carries `supported_versions`: one entry per other enabled version, pointing at
`<base_uri>/.well-known/ucp/<version>`, plus the `external_supported_versions` entries. A leaf
profile describes exactly one version.

### Per-request selection

1. The route names the version: versioned routes carry `_ucp_version`, unversioned ones carry
   none.
2. `ProtocolVersionStage` takes that version, or the primary version when the route names none.
   If the request's `RuntimeConfig` does not serve it, the request fails with
   `endpoint_not_found` (`404`). Otherwise it binds the version's pack to the `RequestContext`.
3. `AgentProfileStage` fetches the platform profile from `UCP-Agent: profile="…"`, decoded with
   the bound pack's profile codec, and `PlatformVersionGuard` compares the profile's version with
   the bound version. A mismatch is `version_unsupported` (`422`).
4. `UcpOperationBus` decodes the request and encodes the result with the bound pack's wire
   decoder and encoder, and `ResponseEnvelopeAssembler` stamps the pack's version into
   `ucp.version`.

### Observation

`Ucp\Sdk\Event\VersionNegotiationObservedEvent` carries the requested version, the served
version, the outcome, and the request id. `PlatformVersionGuard` dispatches it for every platform
profile it checks, accepted or rejected, and `ProtocolVersionStage` dispatches a rejected one for
a route version the request's configuration does not serve. A listener that counts these shows
which versions the platforms that reach a business actually speak, which is the input for
deciding when to stop enabling an older version.

## Decision

Serve every enabled version from one installation, with the newest as the default primary.

Reasons:

1. **The spec's multi-version mechanism is a second profile, endpoint set and key set.** v1
   builds exactly that from configuration instead of asking the operator to run a second
   deployment.
2. **Version differences stay in one place.** The packs own the wire; business code and the
   platform integration are written once against `Ucp\Sdk\Domain`. A downstream plugin needs no
   version branches.
3. **Adoption is split.** See the table above: a business that serves only the newest version
   turns away every platform still on `2026-04-08`.
4. **Enabling a version is the operator's decision.** The default serves the newest version only,
   so a deployment that does not opt in behaves as the 0.0.x policy did.

What remains true from the 0.0.x analysis: the upstream conformance suite takes a single
`ucp_version` per run, so each served version needs its own run.

## Testing strategy

- **Business logic is tested once**, against the domain objects, because the providers and
  modules do not know which version is on the wire.
- **Wire shapes are tested per pack**, against the pinned schemas of that version.
- **Conformance runs once per served version.** See [conformance.md](conformance.md).

## Adding or dropping a version

- **Adding** a version means a new `UcpProtocolVersion` case, a new pack under
  `Protocol/Version/`, its pinned schema tree, and its registration in `ProtocolPackRegistry`.
  Making it servable also means adding it to `UcpProtocolVersion::servableVersions()`.
- **Dropping** a version from a deployment is a configuration change: remove it from
  `protocol.enabled_versions`, or from what a `RuntimeConfigResolverInterface` returns. Its
  routes stay mounted but answer `404 endpoint_not_found`, and the primary profile stops
  advertising it.
  Use the `VersionNegotiationObservedEvent` counts to decide when.
- **Dropping** a version from the SDK removes its pack and is a breaking change that needs a
  `CHANGELOG.md` entry.

## Related

- [archive/ucp-2026-08-25-upgrade.md](archive/ucp-2026-08-25-upgrade.md) — the bump this policy grew out of
- [conformance.md](conformance.md) — the conformance agent, run once per served version
- [release-process.md](release-process.md) — how a version bump is released
- `SwagAgenticCommerce/docs/ucp-version-support.md` — the plugin-side note for integrators
