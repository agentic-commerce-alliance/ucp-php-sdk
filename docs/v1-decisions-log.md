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
