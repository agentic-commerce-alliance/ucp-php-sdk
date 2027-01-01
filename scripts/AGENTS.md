# Scripts Agent Guide

This folder holds small helper shell scripts.

## Current Scripts

- `sync-ucp-schemas.sh` mirrors a commit on upstream `release/<version>` into `pinned/<version>` and records it in `pinned-sources.json`
- `compile-ucp-schemas.sh` generates `compiled/<version>/` and `ucp-lock.json` from the pinned tree
- `verify-compiled-schemas.sh` fails when the committed compiled set is stale (`composer sync:verify`)
- `resolve-ucp-schema.sh` downloads and checks the `ucp-schema` binary pinned in `.ucp-schema-version`
- `validate-golden-fixtures.sh` validates the golden fixtures with that binary
- `run-conformance-agent.sh` grades a business with the conformance agent, the one external oracle
- `bc-check.sh` and `comment-bc-since-release.sh` run and report the backward-compatibility check
- `sync-tracking-issue.sh` keeps the `spec-drift` workflow's tracking issues in step with its reports
- `require-check.sh` finds dependencies a published package uses but does not declare
- `run-infection.sh` is the single funnel every mutation entry point execs into
- `run-mutation-changed.sh` layers git-diff filtering onto `run-infection.sh`
- `run-composer-in-ci.sh` marks `/workspace` git-safe, then execs `composer`

See [README.md](README.md) for what each one does and why it exists.

## Important Decisions

- `packages/core/resources/schema/pinned/<version>` is the single schema source. The only thing
  generated from it is `compiled/<version>/` plus `ucp-lock.json`, by upstream's
  `ucp-schema generate-types` at the version pinned in `.ucp-schema-version`, never by our own
  projection of the `ucp_request` annotations. CI regenerates it and fails on any difference.
- Runtime code reads the committed compiled set and never runs upstream schema tools; only these
  scripts and CI do
- The container ships no `php.ini`, so per-tool ini settings belong on the `php -d` invocation in the
  script that runs that tool, not in a `conf.d/*.ini` in the image. A repo-wide ceiling would raise
  it for phpunit, cs-fixer and pdepend too, which all pass at the `128M` default today — masking the
  next memory regression anywhere in the toolchain instead of localising the exception to the one
  tool with a known spike.
- `run-infection.sh` therefore sets `memory_limit=512M`: Infection's teardown hands the whole mutant
  `tmpDir` to Symfony's `Filesystem::remove()`, a 96MB spike for 4000 mutant directories that lands
  *after* the sweep has produced its verdict. At the `128M` default a passing sweep still exited 255.
  Keep it finite — `-1` trades a PHP fatal naming a file and line for an opaque container OOM kill.
- Variables these scripts read (`MUTATION_THREADS`, `MUTATION_BASE`) must also be declared in
  `docker-compose.yml`'s `environment:` map. Compose does not forward host variables it has not been
  told about, so a new one works locally in the container and silently does nothing from a workflow
  `env:` block until it is declared there.
- Prefer echoing effective settings over trusting them. The `MUTATION_THREADS=4` pin read as true in
  four documents while CI ran `7` for months, because nothing ever printed the real value.

## Editing Rules

- keep shell scripts small and explicit
- prefer documenting the expected workflow over hiding important steps in opaque shell logic
