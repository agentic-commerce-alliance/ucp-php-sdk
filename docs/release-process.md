# Release Process

This repo should use GitHub's built-in release features for version-specific release notes.

Do not keep a separate root `RELEASE_INFO.md` file for per-version notes. That creates two sources of truth.

## Source Of Truth

- Git tag:
  - the version identifier
- GitHub Release:
  - the canonical release notes for that tag
- Release Drafter:
  - the helper that keeps the next draft release current between tags
- `CHANGELOG.md`:
  - a short repo-local summary of released versions
- docs in `docs/`:
  - evergreen release policy and process only

## Why

- release notes are inherently version-specific
- GitHub Releases already model tags, titles, notes, and attached artifacts
- consumers expect to read release notes in the GitHub UI
- a release drafter workflow reduces manual note assembly before tagging
- the repo docs should explain process and support boundaries, not duplicate every release note

## Versioning Shape

Current package line:

- `ucp-php-sdk/core`
- `ucp-php-sdk/symfony-bundle`

Current maturity:

- pre-`1.0`
- alpha or beta tags are acceptable

Recommended tag examples:

- `0.0.1-alpha1`
- `0.0.1-alpha2`
- `0.0.1-beta1`
- `0.0.1`

## Packagist Distribution

The two publishable packages live in this monorepo under `packages/`, but
Packagist serves one package per repository (it reads each repository's root
`composer.json`). They are mirrored into standalone read-only repositories by
the `split-packages` workflow:

| Monorepo path | Package | Mirror repository |
| --- | --- | --- |
| `packages/core` | `ucp-php-sdk/core` | `agentic-commerce-alliance/ucp-php-sdk-core` |
| `packages/symfony-bundle` | `ucp-php-sdk/symfony-bundle` | `agentic-commerce-alliance/ucp-php-sdk-symfony-bundle` |

One-time setup:

1. Create the two mirror repositories in the `agentic-commerce-alliance` org.
2. Add a `SPLIT_TOKEN` repository/org secret with write access to both mirrors.
3. Register both mirrors on Packagist and enable the GitHub service hook so new
   tags publish automatically.

Ongoing:

- A push to `main` keeps the mirrors in sync.
- A pushed release tag (below) is propagated to both mirrors; Packagist
  publishes the matching version.
- A prerelease tag (one with a `-`, such as `1.0.0-beta1`) is committed to the
  mirrors' `v1` branch instead of `main`, so `dev-main` on Packagist keeps
  serving the `0.0.x` line while `1.0.0` is prepared on the `v1` branch. A
  consumer requires the prerelease by its exact version, which lifts Composer's
  stability filter for that package.

## Before Tagging

1. Run the full QA gate:

```bash
docker compose run --rm php composer qa
```

2. Confirm package metadata is correct:

```bash
docker compose run --rm php composer validate --strict
docker compose run --rm php composer validate --strict -d packages/core
docker compose run --rm php composer validate --strict -d packages/symfony-bundle
```

3. Make sure the public API snapshot is current:

```bash
docker compose run --rm php composer public-api:check
```

4. Confirm the constraints between the two packages admit the version being tagged. Core and the
   bundle are tagged together with the same version, and three places must agree with it:
   - the bundle's `require` on `ucp-php-sdk/core` in `packages/symfony-bundle/composer.json`. Its
     floor is the oldest core release that has every core symbol the bundle uses, and its range
     must admit the core being tagged: a caret range below 1.0 stops at the next minor
     (`^0.1` excludes `0.2.0`), so a minor bump before 1.0, and every major bump, needs it raised;
   - the `versions` labels on the two path repositories in the root `composer.json`, which stand
     in for the tag until it exists;
   - the root `require` on both packages.

   Then refresh the lock and install the bundle on its own against the working tree's core,
   which fails when its constraint does not admit the label:

```bash
composer update ucp-php-sdk/core ucp-php-sdk/symfony-bundle --no-install --no-scripts
docker compose run --rm php composer require-check
```

   `scripts/bc-check.sh` reads the label from each ref it compares, so a baseline keeps its own.

5. Confirm the conformance agent grades **A** on every supported release. CI's
   `conformance-agent` job does this on every pull request; to run it locally see
   [conformance.md](conformance.md). The release note should not claim conformance the agent
   does not show.

6. Update `CHANGELOG.md` with a short summary entry for the version being tagged.

7. Confirm the release posture is accurate in the main docs:
   - install commands in [README.md](../README.md), [docs/getting-started.md](getting-started.md) and both package READMEs
   - current scope and boundaries in [docs/extension-contract.md](extension-contract.md), [docs/security-model.md](security-model.md), and [docs/platform-adapters.md](platform-adapters.md)
   - production readiness items in [docs/production-operator-checklist.md](production-operator-checklist.md)
   - contributor workflow in [CONTRIBUTING.md](../CONTRIBUTING.md)

8. In the commit you tag, delete the `.bc-allowed-breaks.txt` entries this release carries. Once
   the tag exists it is the baseline, and an entry for a break it already contains only waits to
   hide the next one with the same text.

## Tag And Release Flow

1. Create the tag locally:

```bash
git tag 0.0.1
```

2. Push the tag:

```bash
git push origin 0.0.1
```

3. The `release` workflow runs the QA suite against the tag and creates or updates a **draft**
   GitHub Release for it. It sets the title to `<tag> — UCP <date>`, for example
   `0.0.6 — UCP 2026-08-25`, reading the date from the tagged source
   (`tools/print-ucp-version.php`). Leave the title as the workflow wrote it: the SDK serves
   one UCP version per release, and the release list is where adopters find out which one.
   The `release-title-guard` workflow fails on a published or edited release whose title does
   not carry the served version.

4. Start from that draft (or the Release Drafter draft it updated), then edit the notes into a
   short curated set and publish.

## What A GitHub Release Note Should Contain

Each GitHub Release should include:

- release maturity:
  - alpha, beta, or stable
- package install targets:
  - `ucp-php-sdk/core`
  - `ucp-php-sdk/symfony-bundle`
- protocol target:
  - in the title, as `<tag> — UCP <date>`, set by the `release` workflow; repeat it in the
    notes if the release changes it
- main included scope:
  - discovery
  - catalog
  - cart
  - checkout
  - tokenization
  - identity linking
  - order read
  - outbound order webhooks
  - MCP
  - A2A
  - embedded transport hooks
- explicit out-of-scope list:
  - Shopware-specific MCP tools and Store API wiring
  - Shopware admin UI and DAL definitions
  - full AP2 credential stack
- operational defaults or caveats relevant to that release
- breaking changes or removed pre-release APIs
- upgrade notes if the previous tag needs manual changes

## Alpha And Pre-1.0 Notes

For pre-`1.0` releases, the GitHub Release should call out the important caveats directly instead of storing them in a permanent repo file.

Examples of caveats that belong in release notes when relevant:

- deterministic JSON versus certified full RFC 8785 JCS
- schema-validator coverage boundaries
- intentionally removed pre-release compatibility shims
- known limitations in current transport or storage support

## What Stays In The Repo

Keep these release-related concerns in the repo:

- `CHANGELOG.md` for compact historical summaries
- this release-process document
- install commands in [README.md](../README.md)
- evergreen scope, security, adapter, and extension docs

Do not create new files like `RELEASE_INFO.md`, `ALPHA_NOTES.md`, or `CURRENT_RELEASE.md` unless there is a strong reason the information cannot live in GitHub Releases or the existing docs.

## Suggested GitHub Release Template

```md
## Summary

- short description of the release

## Packages

- `ucp-php-sdk/core`
- `ucp-php-sdk/symfony-bundle`

## Included Scope

- discovery
- catalog
- cart
- checkout
- tokenization
- identity linking
- order read
- outbound order webhooks

## Noticing That Upstream Moved

Nothing in this repository used to ask that question. Every gate checks whether the SDK is
self-consistent, and all of them stayed green through the weeks that UCP `2026-08-25` sat
published and unadopted: the pinned schemas matched the generated ones, the tests passed, and the
protocol had moved on without us.

`composer spec-drift` asks it. The `spec-drift` workflow runs it weekly and keeps a single
tracking issue, *Upstream spec drift*, in step with the answer -- opened when there is drift,
updated when the drift changes, closed when it is gone. One issue rather than one a week, because
a weekly duplicate is how a real finding ends up buried under notifications about itself. The
description is the one place to read: the full report, headed by what changed since the previous
one. Editing a description notifies nobody, though -- the drift issue once sat open for six weeks
that way -- so when a report gains a *new* item, the workflow also posts one short notification
comment, deletes the previous one and links the new one from the description. Items that only
disappear, or details that change, update the description alone. Set the repository variable
`SPEC_DRIFT_NOTIFY` (for example `@org/team`) to mention people in the notification. The report is written for people who have
never read this script: it explains what spec drift is, and every item says what happened, why it
matters and what to do, with links to the release notes, comparisons and upstream commits.

It checks these things, and they fail for different reasons:

| Check | Means |
| --- | --- |
| A UCP release newer than `UcpProtocolVersion::current()` | Someone decides whether to adopt it. Not urgent, and not automatic -- the last adoption was a wave of work |
| A tool pin (`.ucp-schema-version`, `.conformance-agent-version`) behind upstream | Informational. Pinning is deliberate; see `docs/conformance.md` before bumping the agent |
| A revision tag (`v2026-08-25.1` and similar) of a version this SDK serves | Unusual, because upstream amends in place without tags. If the tag is on `release/<version>`, re-sync; if not, settle with upstream which line is the published version |
| A pinned tree no longer matching the upstream commit recorded in `pinned-sources.json`, in either direction (changed, gone or added files, or a new `source/` directory the sync script does not mirror), or that commit no longer fetchable or no longer on its branch | **The quiet one.** The copy was edited by hand or upstream rewrote the branch; nobody decided that, and the pinned copy is no longer the thing it claims to be |
| `release/<version>` ahead of the pinned commit under `source/` | **The other quiet one.** Upstream amends a published version in place: a backport lands on `release/<version>`, ucp.dev serves it as that version, and no tag moves -- the `ask` capability arrived that way on 2026-11-02. It is part of the version we claim to serve, so re-sync with `scripts/sync-ucp-schemas.sh <version>`, recompile, and run the golden fixtures, tests and conformance agent |

Alongside, `--preview` writes what upstream `main` carries beyond the newest version we serve --
changed files under `source/`, feature, fix and breaking commits, and the next upstream
milestone -- into a second issue, *Preview: what the next UCP release will bring*. It never counts as drift, because `main`
is ahead nearly always; it is there so the next release is planned while it is being written,
not discovered once it is tagged.

The pinned-commit comparison is the one no other check can make. `pinned/<version>` is the single
schema source, and nothing else in CI looks upstream, so a hand edit or a rewritten branch would
leave every gate green while the pinned copy describes a specification that exists nowhere else.

The pin was a release tag until December 2026. That stopped the `ask` backport from reaching us:
the tag never moved while ucp.dev already served `ask` as part of `2026-08-25`. Decision SP1 in
`docs/v1-decisions-log.md` records the switch.

It is **not** part of `composer qa`, and not a failing job. It makes network calls, which the
gate should not; and drift is a fact about upstream rather than a defect in a commit, so a red
cross on a scheduled run would only teach people to ignore red crosses.

## Operational Notes

- any new defaults, commands, or constraints

## Caveats

- pre-1.0 limitations or explicit non-goals

## Upgrade Notes

- anything users must change from the previous tag
```

## Agent Note

If an AI agent is preparing a release:

- update `CHANGELOG.md`
- verify `composer qa`
- do not invent a new release-info file
- put version-specific notes into the GitHub Release draft
