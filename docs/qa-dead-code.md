# Dead Code And Coverage QA

This repo treats dead-code risk as a QA problem with three separate checks:

1. behavior that is not covered by tests
2. internal classes that are no longer referenced
3. Composer packages that are no longer needed

## Why The Checks Are Scoped

This is an SDK, not just an app.

Public DTOs, contracts, enums, repository interfaces, and selected service interfaces are intentionally exported for future consumers such as a Shopware plugin. They must not be treated as dead code just because this repo does not instantiate every public symbol itself.

That means the hard dead-code gates focus on:

- `packages/core/src/Internal`
- `packages/symfony-bundle/src/Bridge`
- `packages/symfony-bundle/src/Command`
- `packages/symfony-bundle/src/Controller`
- the realistic merchant example app

The 0.0.x `packages/symfony-bundle/src/EventListener` directory no longer exists: v1 moved that work
into kernel pipeline stages in `packages/core/src/Kernel/Pipeline`. The scanner in
`tools/InternalClassReferenceScanner.php` still lists the path and skips it because the directory
is missing.

## Main Commands

Run the normal QA gate:

```bash
docker compose run --rm php composer qa
```

Generate coverage reports:

```bash
docker compose run --rm php composer coverage
docker compose run --rm php composer coverage:internal
docker compose run --rm php composer coverage:gate
```

Run dead-code specific checks:

```bash
docker compose run --rm php composer dead-code
docker compose run --rm php composer unused-deps
docker compose run --rm php composer mutation
docker compose run --rm php composer mutation:gate
docker compose run --rm php composer mutation:full
```

## Reports

Reports are written to `var/reports/`:

- `coverage/clover.xml`
- `coverage/html/`
- `coverage/internal-summary.json`
- `dead-code/internal-class-references.json`
- `infection/summary.log`
- `infection/index.html`
- `infection-full/summary.log`
- `infection-full/index.html`

## Internal Reference Scan

`tools/check-internal-class-references.php` scans internal and runtime concrete classes and looks for references across `packages/`, `examples/`, and `tools/`.

It exists to catch classes that:

- still compile
- still pass PHPStan
- but are no longer wired through the bundle or called from tests

Intentional exceptions live in `tools/internal-class-allowlist.php`. Every allowlist entry must include:

- a short reason
- an owner

## Coverage Targets

The hard coverage gate (`tools/report-internal-coverage.php`) enforces these target bands:

- `packages/core/src/Internal`: `80%`
- `packages/core/src` outside `Internal`: `95%`
- `packages/symfony-bundle/src` runtime code, excluding `DependencyInjection` and `UcpSdkBundle.php`: `95%`

The example apps have no coverage target.

## Mutation Scope

The default mutation gate is intentionally narrower than the full runtime tree.

`composer mutation` and `composer mutation:gate` focus on the highest-risk protocol code first:

- signatures
- idempotency
- capability negotiation
- webhook dispatch and retry behavior
- remote platform-profile fetch safety
- managed key encryption and signing-key persistence

The default gate keeps runtime reasonable mainly by narrowing the source scope to protocol-critical classes instead of mutating the wider runtime tree on every QA run.

For local work on a branch, prefer:

```bash
docker compose run --rm php composer mutation:changed
```

That command uses Infection's git-diff filtering against `origin/main` by default, mutates only added and modified files, and narrows the initial test run to related tests.

For a deeper manual run across the broader historical scope, use:

```bash
docker compose run --rm php composer mutation:full
```

Local mutation commands default to `7` workers. Override that with `MUTATION_THREADS`, either as a host variable (`MUTATION_THREADS=4 docker compose run --rm php composer mutation`) or explicitly per container (`docker compose run --rm -e MUTATION_THREADS=4 php composer mutation`). CI and release workflows pin the broader sweep to `4` workers, matching the runner's 4 vCPUs — over-subscribing produces mutant timeouts, and Infection counts a timeout as detected, so it inflates the MSI the gate enforces.

`MUTATION_THREADS` and `MUTATION_BASE` reach the container only because `docker-compose.yml` declares them in its `environment:` map. Compose does not forward host variables it has not been told about, so a variable added to a workflow's `env:` without a matching line there is silently ignored.

`scripts/run-infection.sh` raises the Infection process to `512M`. The image ships no `php.ini`, so PHP's compiled-in `128M` default would otherwise apply, and Infection's teardown — which hands the entire mutant `tmpDir` to Symfony's `Filesystem::remove()` — peaks at 96MB on its own for 4000 mutant directories. That spike lands after the sweep has already produced its verdict, so with no headroom a passing sweep still exited non-zero.

Infection cleans its `tmpDir` itself after a successful run. After a run you interrupted or that crashed, clear the residue with `rm -rf var/infection*`, otherwise the next run hands a larger tree to that same teardown.

## Mutation Gate

Mutation testing is not part of `composer qa`. Pull requests run `composer mutation:changed` against their base branch in `ci.yml`; `.github/workflows/mutation.yml` runs the whole-tree gates below every Monday and opens (or comments on) a "Weekly mutation run failed" issue when one misses its floor.

- `composer mutation` writes the fast scoped Infection reports and fails if the configured threshold is missed
- `composer mutation:changed` is the preferred fast local developer command for branch work
- `composer mutation:gate` is the protocol gate the weekly run enforces; `composer mutation:protocol` is the same run under the name the v1 plan uses
- the gate mutates `packages/core/src/Kernel` and `packages/core/src/Internal`; `composer mutation:security` mutates `packages/core/src/Security` against an `85%` floor
- `composer mutation:full` is slower and meant for manual deeper inspection, not the default QA gate
- current enforced floor:
  - `MSI`: `80%`
  - `Covered Code MSI`: `80%`

This threshold matches the fast scoped baseline and should only move upward after real test improvements.

## Deferred QA Work

The following QA work is intentionally parked for later.

### Rector For Symfony Code Quality

Rector is a good fit for the Symfony-facing parts of this repo, but it is not in the current hard gate.

Recommended later scope:

- `packages/symfony-bundle/src`
- `packages/symfony-bundle/tests`
- `examples/bootstrap-symfony-app/src`
- `examples/merchant-symfony-app/src`

Recommended starting point:

- add `rector/rector` as a dev dependency
- start with Symfony code-quality rules only
- run it in dry-run mode first
- keep it out of `packages/core/src`
- keep it out of `composer qa` until the first rule set is quiet and predictable

Why it is deferred:

- this repo supports both Symfony `6.4` and `7.x`
- broad Symfony upgrade sets can create noisy diffs
- the framework-free core package should not be shaped by Symfony-specific automation
