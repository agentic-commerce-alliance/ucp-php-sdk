# UCP PHP SDK Agent Guide

Read this file first before changing the repo.

For release workflow and where release notes belong, also read [docs/release-process.md](docs/release-process.md).

## Fast Path

If the goal touches the reusable SDK, Symfony bundle, transport parity, or
platform provider model, read files in this order:

1. [AGENTS.md](AGENTS.md)
2. [packages/AGENTS.md](packages/AGENTS.md)
3. [packages/core/AGENTS.md](packages/core/AGENTS.md)
4. [packages/symfony-bundle/AGENTS.md](packages/symfony-bundle/AGENTS.md)
5. [docs/concepts-and-flows.md](docs/concepts-and-flows.md)
6. [docs/mapping-flow.md](docs/mapping-flow.md)
7. [docs/platform-adapters.md](docs/platform-adapters.md)
8. [docs/storage-adapters.md](docs/storage-adapters.md)
9. [docs/security-model.md](docs/security-model.md)
10. [docs/transport-model.md](docs/transport-model.md)
11. [docs/repo-layout.md](docs/repo-layout.md)

Read [docs/shopware-plugin-blueprint.md](docs/shopware-plugin-blueprint.md)
only when documenting or checking how a downstream Shopware plugin should
consume the SDK.

## Core Decisions

- License for repo-owned Composer packages is `MIT`.
- Current release track is `0.0.10`.
- Composer package names are:
  - `ucp-php-sdk/monorepo`
  - `ucp-php-sdk/core`
  - `ucp-php-sdk/symfony-bundle`
- The shared SDK is shop-agnostic. Do not add Shopware classes or Shopware-only concepts to `packages/core` or `packages/symfony-bundle`.
- The example apps are plain Symfony apps. Do not add Shopware code there.
- Protocol target is UCP `2026-08-25` as the default primary version. `2026-04-08` is also
  servable side by side; see [docs/ucp-version-support-policy.md](docs/ucp-version-support-policy.md).
- Scope now targets full UCP parity at the shared SDK layer: REST, A2A runtime, embedded transport hooks/controllers, and MCP profile metadata are shared SDK concerns when they stay shop-agnostic.
- Doctrine DBAL is only the default Symfony storage adapter for SDK state. It is not the platform model for Shopware.
- Platform-specific work belongs in its own integration package. Shopware-specific work should be DAL-first there.
- The root workspace package is not the main install target for external projects. External consumers should require `ucp-php-sdk/core` or `ucp-php-sdk/symfony-bundle`.
- Top-level `ucp` is reserved for the protocol envelope in normal API responses. Do not put business payload data under that key.
- Discovery is a raw profile document and is not wrapped by the normal success envelope.
- Default OAuth state is security-sensitive SDK state. Codes are hashed, refresh tokens are encrypted, and cleanup is expected.
- Default webhook publishing requires an active signing key already present in storage. Do not reintroduce lazy key generation on the publish path.
- SDK-local canonical JSON (RFC 8785) is produced by `Ucp\Sdk\Security\JcsCanonicalizer`.
- `packages/core/resources/schema/pinned/<version>` is the single source of truth for UCP schemas:
  a byte-for-byte copy of the `source/` tree at a commit on the upstream `release/<version>` branch
  (upstream amends a published version in place, without a new tag), written only by
  `scripts/sync-ucp-schemas.sh <version>`, which records the commit in
  `packages/core/resources/schema/pinned-sources.json`, and checked weekly against that commit by
  `tools/check-spec-drift.php`. Do not hand-edit it, and do not commit derived or flattened copies
  of it next to it. The one sanctioned exception is `packages/core/resources/schema/compiled/<version>`
  with `ucp-lock.json`: generated only by `scripts/compile-ucp-schemas.sh` with upstream's
  `ucp-schema generate-types` at the version in `.ucp-schema-version`, never hand-edited, and checked
  for freshness in CI (`composer sync:verify` on the host). It is what the runtime validates
  against. Do not reimplement the `ucp_request` annotations in our own code.
- The upstream conformance suite (`Universal-Commerce-Protocol/conformance`) is no longer run here.
  Do not reintroduce it or a second merchant stack for it; the conformance agent is the oracle.
- Keep generic REST, A2A, embedded, and MCP profile support on the shared
  operation/capability layer. Platform-specific proxies, tools, authentication,
  and storage stay in downstream integrations.
- Do not duplicate controllers, transports, or operation executors per commerce
  platform. Use shared code plus explicit runtime configuration.

## Mapping Layers

Keep the three mapping layers separate:

1. Protocol mapping
   Lives in the protocol packs under `packages/core/src/Protocol/Version/`, one per UCP version.
   Their wire decoders and encoders convert wire JSON into `Ucp\Sdk\Domain` objects and back.
2. Platform mapping
   Lives behind the provider interfaces in `Ucp\Sdk\Provider`.
   Converts commerce-platform objects and services into `Ucp\Sdk\Domain` objects.
3. Storage mapping
   Lives behind repository interfaces.
   Persists SDK infrastructure state such as signing keys, OAuth state, idempotency, replay nonces, profile and key-directory caches, and discovery budgets.

Default cleanup entrypoint:

- `docker compose run --rm php php bin/console ucp:storage:cleanup`

Do not put platform mapping into a protocol pack, and do not put version-specific wire shapes
into a provider.

## Platform Boundary Rules

- Customer-facing provider and gateway flows should use the host platform's
  customer-facing API or service boundaries wherever they exist.
- This is a hard rule for catalog, cart, checkout, customer, identity, payment,
  and order flows in downstream integrations.
- Do not implement buyer-facing behavior with direct persistence access, manual
  customer creation, or hand-rolled context mutation when the platform already
  has a public runtime boundary for that behavior.
- Direct repositories are acceptable for SDK-owned infrastructure state,
  integration-owned configuration, admin/internal metadata, compatibility
  discovery, or a documented exception where no public runtime boundary exists.

## Runtime Transport Rules

- Extra transports must be opt-in through bundle configuration (`transport.enabled`) or
  `Ucp\Sdk\Service\RuntimeConfigResolverInterface`; REST remains the baseline.
- A2A and embedded routes should not expose runtime behavior unless their
  transport is enabled.
- Embedded responses must enforce configured allowed origins and frame ancestor
  policy. `EmbeddedController` answers a non-allowlisted `Origin` with `403
  origin_not_allowed`, always sends `Content-Security-Policy: frame-ancestors`
  built from `transport.embedded_frame_ancestors` (falling back to
  `transport.allowed_embedded_origins`, then `security.allowed_agent_domains`;
  the CORS check uses only the last two), and never sends
  `X-Frame-Options`. A request without `Origin` is served; framing is then
  limited by the CSP header alone. A refusal made before a runtime
  configuration exists (transport disabled, version not served) sends
  `frame-ancestors 'none'`. Every embedded response, preflight and
  refusals included, carries `Cache-Control: no-store, private`,
  `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow`, because
  the URL carries the resource id and `ec_auth` and the page shows buyer data.
  `EmbeddedPage::read()` fails closed with `403 access_denied` until a host
  `EmbeddedPageAuthenticatorInterface` accepts the load; the SDK ships none, because the
  `ec_auth` format is business-defined.
- MCP tool arguments follow the UCP MCP binding in the pinned
  `mcp.openrpc.json` files: `meta` on every tool, `id` where the tool addresses
  a resource, and the body as an object named after the resource (`checkout`,
  `cart`, `catalog`, `location`), set through `OperationDefinition::$toolArgument`.
  Do not model writes as JSON-string arguments.

## Stable And Internal Areas

Stable surface, recorded in the public API snapshot (`tools/public-api-snapshot.expected.txt`,
`composer public-api:check`):

- `Ucp\Sdk\Config`: `RuntimeConfig`, its builder, and the config groups
- `Ucp\Sdk\Domain`: version-neutral domain objects
- `Ucp\Sdk\Enum`
- `Ucp\Sdk\Error`
- `Ucp\Sdk\Event`
- `Ucp\Sdk\Provider`: provider interfaces and `Provider\Extension`
- `Ucp\Sdk\Repository`
- `Ucp\Sdk\Service`

Public but outside the snapshot: `Ucp\Sdk\Kernel` (including `Kernel\Operation` and
`Kernel\Pipeline`), `Ucp\Sdk\Module`, `Ucp\Sdk\Protocol`, `Ucp\Sdk\Security`, and the bundle
under `Ucp\Sdk\Symfony`, except for classes marked `@internal`. `Ucp\Sdk\Symfony\Bridge\PublishedSigningKeysResolver`
is public so a host can inject it (the service is public) instead of copying it.

Internal surface:

- `Ucp\Sdk\Internal`
- `Ucp\Sdk\Protocol\Version\AbstractProtocolPack`
- the `@internal` helpers in `Ucp\Sdk\Security` (signature base, structured fields, key codecs)
- in the bundle: `RegisterCapabilityModulesPass`, `RuntimeConfigFactory`,
  the `@internal` storage helpers in `Ucp\Sdk\Symfony\Storage`
  (schema definition, connection factory, cleanup service, tenant key and similar), and
  `A2aAgentCardBuilder`, `OAuthAuthorizationFlow` and `OriginMatcher` in
  `Ucp\Sdk\Symfony\Bridge`

## Copyable Examples

Catalog provider, from [examples/bootstrap-symfony-app](examples/bootstrap-symfony-app/src/MinimalCatalogProvider.php):

```php
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CatalogProviderInterface;

final class PlatformCatalogProvider implements CatalogProviderInterface
{
    public function __construct(
        private readonly PlatformProductGateway $products,
    ) {
    }

    public function search(CatalogSearchQuery $query, RequestContext $context): CatalogSearchResult
    {
        return new CatalogSearchResult($this->products->search($query));
    }

    public function lookup(CatalogLookupQuery $query, RequestContext $context): CatalogLookupResult
    {
        return new CatalogLookupResult($this->products->findByIds($query->ids));
    }

    public function product(ProductQuery $query, RequestContext $context): ProductDetail
    {
        $product = $this->products->find($query->id)
            ?? throw ResourceNotFoundException::forResource('product', $query->id);

        return new ProductDetail($product);
    }
}
```

`PlatformProductGateway` stands for the host platform's own service and returns
`Ucp\Sdk\Domain\Catalog\Product` objects.

Service wiring. Defining the provider is enough: `RegisterCapabilityModulesPass` registers
`CatalogModule` for any `CatalogProviderInterface` service, and the same holds for the cart,
discount, checkout, order, location, ask, loyalty, permalink, identity-linking and AP2 keys
providers. `TokenizationModule` is the exception and must be defined by hand.

```php
$services = $container->services()->defaults()->autowire()->autoconfigure();
$services->set(PlatformCatalogProvider::class);
```

Per-request runtime configuration:

```php
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;

final class HostRuntimeConfigResolver implements RuntimeConfigResolverInterface
{
    public function __construct(
        private readonly RuntimeConfig $configured,
    ) {
    }

    public function resolve(HttpRequest $request): RuntimeConfig
    {
        $host = parse_url($request->absoluteUri, PHP_URL_HOST) ?: 'localhost';
        $baseUri = 'https://' . $host;

        // toBuilder() keeps the bundle's ucp_sdk configuration for every group not replaced here,
        // and the group withers keep every field not replaced; RuntimeConfig::builder($baseUri)
        // and `new SecurityConfig(...)` would start from the SDK defaults instead.
        return $this->configured->toBuilder()
            ->withTenantId($host)
            ->withProtocol(new ProtocolConfig($baseUri))
            ->withSecurity($this->configured->security
                ->withSignaturePolicy(SignaturePolicy::Strict)
                ->withAllowedProfileHosts([$host]))
            ->withTransport($this->configured->transport
                ->withEnabled([Transport::Rest, Transport::A2a, Transport::Embedded], [])
                ->withAllowedEmbeddedOrigins(['https://' . $host]))
            ->build();
    }
}
```

```php
$services->set(RuntimeConfigResolverInterface::class, HostRuntimeConfigResolver::class);
```

Routes are mounted for every version the SDK ships a protocol pack for, whatever the bundle
configuration enables. Which of them a request may use is decided per request from the resolved
`RuntimeConfig`: a version it does not serve answers `404 endpoint_not_found`. A resolver can
therefore serve a different set of versions per tenant or sales channel.

Storage adapter replacement. Application service definitions win over the bundle's aliases:

```php
$services->set(ManagedSigningKeyRepositoryInterface::class, PlatformSigningKeyRepository::class);
$services->set(OAuthStateRepositoryInterface::class, PlatformOAuthStateRepository::class);
```

Projects may also register their own `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface`
service; it is tagged `ucp_sdk.capability_module` automatically. A service whose id is one of
the module classes the pass would register (for example `Ucp\Sdk\Module\CatalogModule`) stops
the pass from registering that module.

## Do Not Do This

- **Do not validate protocol behaviour against our own implementation.** This is the rule the
  repository has broken most expensively. A test that signs with our signer and verifies with our
  verifier agrees with itself about a base nobody else computes the same way, and stays green while
  no conformant peer can talk to us. It has happened three times: ECDSA signatures emitted as DER
  where RFC 9421 requires fixed-width `r||s`; the signature base rebuilt from a hardcoded component
  list instead of the peer's covered list; and `expires` required on every signature when the
  spec's default shape carries none. Each was found by an external oracle and none by us. For
  anything on the wire, verify against a published test vector or an independent implementation
  (see *External Validation*).
- Do not put Shopware entity classes into `packages/core`.
- Do not add Shopware-specific MCP runtime code to the shared SDK. Generic transport metadata and generic transport controllers are allowed when they remain shop-agnostic and explicitly configurable.
- Do not turn the default DBAL storage adapter into the required persistence model for all adopters.
- Do not subclass bundle controllers to customize commerce behavior when a provider, tagged service, or decorator can do it.

## External Validation

Layers 1 and 2 -- `composer qa` and the cross-slice invariants -- were fully green while this SDK
emitted signatures no conformant peer could verify. They cannot catch that class of defect, because
they ask our code about our code. One external oracle is run here, and it is the bar before
claiming a protocol change works; see [docs/conformance.md](docs/conformance.md).

**[`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent)** derives
its signer and its assertions from the published spec rather than from any server, and grades
MUST/SHOULD/MAY, including signatures and profiles. CI runs it
as the blocking `conformance-agent` job: grade **A** on every supported release against the HTTPS
merchant stack, at the commit in `.conformance-agent-version` plus the patches in
`docs/upstream/conformance-agent/`. The same run locally (the repository is private, so clone it
to `var/conformance-agent` with your own credentials or set `UCP_AGENT_TOKEN`):

```bash
docker compose up -d --wait merchant-https
docker compose run --rm conformance-agent
```

By hand, against any business:

```bash
python3 -m venv var/ucp-agent-venv
var/ucp-agent-venv/bin/pip install "git+https://github.com/shopware/ucp-conformance-agent"
var/ucp-agent-venv/bin/ucp-conformance selftest
var/ucp-agent-venv/bin/ucp-conformance emit-profile \
    --keystore var/ucp-agent/keystore --kid agent-1 --out var/ucp-agent/agent-profile.json
# Serve the agent profile somewhere the business can reach, boot the business, then:
var/ucp-agent-venv/bin/ucp-conformance run --shop-url <business> \
    --agent-profile-url <profile> --keystore var/ucp-agent/keystore --kid agent-1 \
    --out var/ucp-agent/verdicts.json
```

Read the report with `jq '.journeys[] | select(.severity == "fail")'`. A `BLOCKED` verdict usually
means an earlier step failed, so fix in report order -- one defect can account for most of the
non-passing verdicts.

Its findings are not automatically ours. Check every reported id and shape against
`packages/core/resources/schema/pinned/<version>/` before changing anything: it once reported an
empty catalogue because *it* declared `dev.ucp.shopping.catalog`, an umbrella id no release defines
([issue #5](https://github.com/shopware/ucp-conformance-agent/issues/5)). The pinned tree is the
primary source and this repository carries it for exactly that reason.

## How The SDK Actually Reaches A Merchant

Worth stating because it is easy to assume the opposite from the version constraint alone, and
that assumption has been repeated in planning documents in this repository.

`SwagAgenticCommerce` requires `ucp-php-sdk/symfony-bundle: >=0.0.5 <0.1.0`, but a merchant never
resolves that constraint. The plugin ships as an extension ZIP built by
`shopware-cli extension zip . --release`, which resolves and vendors dependencies at **build**
time, and both the packaging and store-release workflows are `workflow_dispatch` only. So the SDK
version in a merchant's installation is the one frozen into that ZIP by whoever deliberately cut
the release.

**A new SDK tag therefore cannot reach a merchant on its own.** There is no auto-update path: it
takes a tag, a ZIP build and a release. Anyone who instead requires the package directly from the
public repository is running an unsupported shape and is responsible for their own constraint.

What the constraint *does* decide is which SDK version gets vendored into the **next** ZIP. That is
still worth pinning deliberately, so a release build is reproducible and the SDK version inside it
is a decision rather than whatever resolved that afternoon -- but the risk is to the release build,
not to installed shops.

For local work the SDK is not resolved at all: `sw-dev agentic bootstrap <lane>` runs a
host-authoritative one-way Mutagen replica from the SDK checkout into
`/var/www/html/custom/ucp-php-sdk` and consumes it as a Composer path repository. Whatever branch is
checked out on the host is what the lane runs, and the SDK is never edited inside the container.

## Traps That Have Cost Real Time

- **`$_ENV` and `$_SERVER` are not the environment under `php -S`.** An exported variable reaches
  neither -- `variables_order` governs the first, CGI-style population the second -- so
  `$_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? 'dev'` silently resolves to `dev`. That is how the
  conformance lane came to run the merchant example with development-mode profile fetching enabled,
  which invalidated every number reported from it. Read environment variables through one resolver
  that also consults `getenv()`; `composer phpstan` enforces it.
- **A coverage or MSI gate calibrated on one branch measures that branch's subset.** The bundle gate
  was set to 95% against a lane containing only `main` plus its own work, and failed against the
  merged tree because the other lanes' code was not in the sample. Raise a gate against the widest
  tree available, and treat a gate that fails on merge as evidence the number was wrong rather than
  the code.
- **`git checkout <sha>` keeps working-tree modifications.** Hand-applied patches survive a
  checkout, so a "clean" re-run can silently reproduce the state you were trying to leave. Reset
  hard when a run must be reproducible.

## Folder Guides

- [packages/AGENTS.md](packages/AGENTS.md)
- [packages/core/AGENTS.md](packages/core/AGENTS.md)
- [packages/symfony-bundle/AGENTS.md](packages/symfony-bundle/AGENTS.md)
- [examples/README.md](examples/README.md), [examples/bootstrap-symfony-app/README.md](examples/bootstrap-symfony-app/README.md) and [examples/merchant-symfony-app/README.md](examples/merchant-symfony-app/README.md) (the examples have no agent guides)
- [docs/AGENTS.md](docs/AGENTS.md)

## QA

- Main QA entrypoint: `docker compose run --rm php composer qa`
- Tests: `docker compose run --rm php composer test`
- Static analysis: `docker compose run --rm php composer phpstan`
- Architecture rules: phpat rules in `tests/Architecture/` (registered as `phpat.test` services in
  `phpstan.neon.dist`) run inside `composer phpstan`; their exceptions are recorded as AR entries in
  [docs/v1-decisions-log.md](docs/v1-decisions-log.md).
- Untyped JSON bags: `composer phpstan` also fails on a property, parameter or return type in a
  stable namespace whose array values are `mixed` (`array<string, mixed>`, a native `array` without
  a value type), unless `tools/PHPStan/untyped-json-bag-allowlist.php` lists it. Each entry says
  why: `spec-open:` with the pinned schema file that leaves it open, `external-open:` with the RFC
  or PSR, `wire:` for a whole wire document, or `TODO: type before 1.0` for a closed schema that
  still lacks a domain type. An entry that no longer matches fails too, so delete it in the change
  that types the member. Rule and collector live in `tools/PHPStan/`, their test in `tests/PHPStan/`
  (`composer test:tools`); decisions AR12 to AR14 in [docs/v1-decisions-log.md](docs/v1-decisions-log.md).
- Environment reads: `composer phpstan` fails on `$_ENV` or `$_SERVER` outside the examples'
  resolvers (`Ucp\Example\Merchant\Env`, `Ucp\Example\Bootstrap\Kernel::env()`) and the package
  test suites, including in the examples' `public/index.php` and `bin/console` (see the `php -S`
  trap below and AR15).
- Style: `docker compose run --rm php composer cs:check`
- Metrics: `docker compose run --rm php composer metrics:pdepend`
- Public API snapshot: `docker compose run --rm php composer public-api:check`
- Backward compatibility: `docker compose run --rm php composer bc-check` (HEAD^..HEAD), or
  `sh scripts/bc-check.sh <baseline-ref>` for any baseline. **The baseline is the question.** CI
  asks both: against the pull request's target branch, which blocks, because a break introduced
  here is this change's own; and against the newest release tag, which only comments (see
  `scripts/comment-bc-since-release.sh`), because a pre-1.0 break is allowed and needs a
  CHANGELOG entry rather than a red check. Compares refs, not the working tree, so commit
  first. Do not call `vendor/bin/roave-backward-compatibility-check` at the repo root — Roave
  analyses the root package's sources, this root has no `autoload`, and the direct invocation
  therefore reports nothing on any change (#115).
- Coverage: `docker compose run --rm php composer coverage`
- Internal coverage summary: `docker compose run --rm php composer coverage:internal`
- Coverage hard gate: `docker compose run --rm php composer coverage:gate`
- Dead code gate: `docker compose run --rm php composer dead-code`
- Complexity report: `docker compose run --rm php composer complexity`, gate `composer complexity:gate`
  (part of `qa`), accept the current state with `composer complexity:baseline`. The gate is a
  ratchet against `tools/complexity-baseline.json`: existing hotspots pass, new or worse ones and
  more duplicated lines fail. Private and internal signatures can change freely; see
  [docs/qa-complexity.md](docs/qa-complexity.md).
- Unused dependencies: `docker compose run --rm php composer unused-deps` (declared but not used)
- **Undeclared** dependencies: `docker compose run --rm php composer require-check` (used but not
  declared — the other direction, and the one that let the bundle ship six commands extending
  `Symfony\Component\Console\Command\Command` without requiring symfony/console, #117). It
  installs each package on its own, because checking at the root would measure the monorepo's
  dev requirements instead of what a consumer gets.
- `ucp-php-sdk/core` declares no runtime dependency beyond PHP and the extensions it calls, which
  is what lets a consumer install it into any dependency graph without a resolver conflict.
  `CoreComposerDependencySurfaceTest` asserts it rather than trusting it: phpseclib was the last
  runtime package, and it turned a routine Dependabot constraint bump into a red pipeline the day
  its 4.0 renamed its root namespace (#130). Reach for `ext-openssl` before a package.
- Mutation report and gate: `docker compose run --rm php composer mutation`. Not part of `composer qa`:
  pull requests run `mutation:changed` against their base branch, and `.github/workflows/mutation.yml`
  runs `mutation:gate`, `mutation:security` and `mutation:full` weekly and opens an issue when one fails.
- Local diff-based mutation run: `docker compose run --rm php composer mutation:changed`
- Explicit mutation gate target: `docker compose run --rm php composer mutation:gate`
- Full broad mutation run: `docker compose run --rm php composer mutation:full`

Dead-code rules:

- Do not treat public SDK namespaces as dead just because the repo does not use them directly.
- Hard gates focus on `Ucp\Sdk\Internal`, bundle bridge code, runtime commands and controllers, and the realistic merchant example.
- The allowlist for internal reference scanning lives in [tools/internal-class-allowlist.php](tools/internal-class-allowlist.php).
- The default mutation gate (`composer mutation`, alias `mutation:protocol`) is intentionally fast. It targets the protocol-critical kernel (`packages/core/src/Kernel` and `packages/core/src/Internal`) instead of the wider runtime tree, with a hard floor of `80%` MSI and `80%` covered MSI. `composer mutation:security` covers `packages/core/src/Security` at `85%`.
- Local mutation runs default to `7` Infection workers through `MUTATION_THREADS`. CI and release workflows pin `MUTATION_THREADS=4`, matching the runner's 4 vCPUs. Over-subscribing is not merely slower: Infection counts a timed-out mutant as detected, so it inflates the MSI the gate enforces.
- `MUTATION_THREADS` and `MUTATION_BASE` reach the container only because `docker-compose.yml` declares them in its `environment:` map. Compose does not forward host variables it has not been told about, so a workflow `env:` entry without a matching line there is silently ignored — which is how the `4` pin read as true in four documents while CI ran `7`.
- `scripts/run-infection.sh` runs Infection with `-d memory_limit=512M`. The container ships no `php.ini`, so the compiled-in `128M` default would otherwise apply, and Infection's teardown hands the whole mutant `tmpDir` to Symfony's `Filesystem::remove()` — a 96MB spike for 4000 mutant directories, landing *after* the sweep has produced its verdict. The full sweep was peaking at exactly `128M`, so teardown turned a passing sweep into `exit 255` at random. The limit is finite rather than `-1` so that a real leak still fails as a PHP fatal naming a file and line.
- That limit reaches Infection's process only. The initial test run is a PHPUnit subprocess that gets no ini settings from its parent, so the script also passes `--initial-tests-php-options="-d memory_limit=512M"`. Collecting coverage over the whole suite peaks at about `132MB` with 1849 tests, and the `1.0.0-beta3` release run died at `128M` in that subprocess before any mutant ran.
- For local work, prefer `composer mutation:changed`. It uses Infection's git-diff filtering against `origin/main` by default and narrows execution to changed files plus related tests.
- Override the worker count per run with `MUTATION_THREADS=4 docker compose run --rm php composer mutation`, or per container with `docker compose run --rm -e MUTATION_THREADS=4 php composer mutation`.
- Use `composer mutation:full` for the slower broader manual sweep when changing wide parts of the runtime.

Test style:

- Write test methods as clear executable examples of the behavior under test.
- Prefer explicit scenario setup over hidden mutation in fixture factories.
- Move stable boilerplate into `setUp()` or `tearDown()` only when concrete
  tests become easier to read.
- When most tests share the same collaborators, configure default mocks in
  `setUp()` and vary only data such as runtime configuration, profiles,
  signature results, request contexts, returned records, or captured calls.
- Expose data knobs on the test class instead of exposing every collaborator
  mock as a property. Keep mock properties only when a test must set a PHPUnit
  expectation on that exact collaborator.
- Keep per-scenario mutations in the test body. The test should make the
  behavior-specific input obvious without chasing a helper.
- Keep test helpers smaller than the code they replace.
- Do not hide mock setup behind factory methods such as `capability()`,
  `validator()`, or `requestContextFactory()` when the mock behavior matters to
  the scenario. Inline it or make it a default in `setUp()`.
- Prefer PHPUnit `createMock()` for interface collaborators. Avoid
  `createStub()` so tests stay explicit about PHPUnit mock semantics.
- Avoid throwaway anonymous classes unless their concrete behavior is the
  subject of the test.
- Use a named fake only when it is smaller and clearer than equivalent mock
  callbacks. Keep it in the test file.
- Prefer one focused test method per distinct exception or behavior over broad
  data providers when each case has its own meaning.
- Use named `yield` cases in unit-test data providers.
- Do not add `#[CoversClass]`, `#[CoversFunction]`, or `#[CoversNothing]` to
  integration tests.

Pull requests:

- Keep PRs focused. Separate test-only refactors, runtime behavior, transport
  work, docs, and release changes unless the user asks otherwise.
- Preserve review history after feedback or CI failures: create a follow-up
  commit unless the user explicitly asks for an amend or force-push.
- PR descriptions should summarize what changed and why. Do not add validation
  sections; CI owns validation reporting.
