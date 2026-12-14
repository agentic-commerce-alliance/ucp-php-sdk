# Scripts

This folder holds small shell helpers.

Current scripts:

- `sync-ucp-schemas.sh <version> [<commit>]` clones upstream `release/<version>`, replaces
  `packages/core/resources/schema/pinned/<version>` with the `source/` subdirectories of its head
  (or of `<commit>`, which must be on the branch) and records branch and commit in
  `pinned-sources.json`. It follows the branch rather than the `v<version>` tag because upstream
  amends a published version in place, without a new tag. The pinned tree is the single schema
  source. Run `compile-ucp-schemas.sh` afterwards.
- `compile-ucp-schemas.sh` writes `packages/core/resources/schema/compiled/<version>/` and
  `ucp-lock.json` from the pinned tree with upstream's `ucp-schema generate-types`: one document per
  capability, composed with that capability's extensions except the ones `excluded_extensions`
  names because they tighten a base field (checked on every run with
  `tools/check-composed-schemas.php`), with a type per direction and operation (the `ucp_request` annotations applied), the
  run without `--capability` for the discovery profiles, and an `index.json` from schema reference
  to file and type. The runtime validates against this set. A capability missing from the
  manifest at the top of the script makes the validator throw, so add it there with its pack.
- `verify-compiled-schemas.sh` reruns `compile-ucp-schemas.sh` and fails on any modified, deleted or
  untracked file under `compiled/` or in `ucp-lock.json`. Runs on the host as `composer sync:verify`
  (needs `bash`, `curl`, `jq`, `git` and `php`; the php container lacks the first four) and as the
  `compiled-schemas` CI job.
- `resolve-ucp-schema.sh` prints the path of the `ucp-schema` binary pinned in
  `.ucp-schema-version`. It downloads the release asset into `var/ucp-schema/`, checks it against the
  release's `SHA256SUMS` and checks `--version`; set `UCP_SCHEMA_BIN` to use a binary you built
  yourself. The compile and golden-fixture scripts both go through it.
- `require-check.sh` reports dependencies a published package uses but does not declare, by
  installing each package on its own. The mirror of `composer unused-deps`, which only sees the
  opposite direction (#117).
- `sync-tracking-issue.sh <title> <report-file> <close-comment>` keeps one open issue per title in
  step with a report for the `spec-drift` workflow. The description holds the full report and what
  changed since the previous one; a new item also gets one short notification comment, replacing
  the previous one (a description edit notifies nobody). Closes the issue once the report is empty.
- `comment-bc-since-release.sh` posts, and on re-runs edits, the single pull-request comment
  listing what has broken since the last release. A notice: pre-1.0 breaks are permitted, so
  they belong in the changelog rather than in a failed check.
- `bc-check.sh <baseline-ref> [<current-ref>]` runs the backward-compatibility check per
  published package. It exists because the checker analyses the *root* package's sources and
  this root has no `autoload`, so calling the tool directly reports nothing on any change
  (#115). Compares refs, not the working tree.
- `run-infection.sh` is the single funnel every mutation entry point execs into (`composer mutation`,
  `mutation:changed`, `mutation:gate`, `mutation:full`, `mutation:security`). It exists to supply the
  two ini settings this container has no `php.ini` to carry — `pcov.enabled=1` for coverage and
  `memory_limit=512M` for Infection's teardown — to resolve `MUTATION_THREADS` without clobbering a
  `--threads` the caller passed, and to echo both so a log always records what actually took effect.
- `run-mutation-changed.sh` is `run-infection.sh` plus Infection's git-diff filtering against
  `MUTATION_BASE` (default `origin/main`), narrowing a run to changed files and their covering tests.
- `run-composer-in-ci.sh` marks `/workspace` a safe git directory, then execs `composer`. CI calls it
  instead of `composer` directly because the repo is bind-mounted and owned by a different user than
  the container's root, which makes git refuse to operate on it.
- `validate-golden-fixtures.sh` validates the golden checkout and profile fixtures with upstream's
  Rust `ucp-schema validate` CLI at the release pinned in `.ucp-schema-version`, against the pinned
  schema tree, through `resolve-ucp-schema.sh`. Runs on the host (needs `curl` and `jq`, not PHP)
  and as the `golden-fixtures` CI job.
- `run-conformance-agent.sh` grades a business with `shopware/ucp-conformance-agent` at the commit in
  `.conformance-agent-version`, applying `docs/upstream/conformance-agent/*.patch`, once per release
  in `UCP_AGENT_VERSIONS` (default `2026-08-25 2026-04-08`). It fails unless every release grades
  **A**; the agent itself exits `0` for grade B too. Built for the `conformance-agent` compose
  service against the HTTPS merchant stack, and the `conformance-agent` CI job. The agent repository
  is private: set `UCP_AGENT_TOKEN`, or clone it to `var/conformance-agent` with your own credentials
  first. Verdicts land in `var/reports/conformance-agent/`.

For technical notes about why the scripts are intentionally small, see [AGENTS.md](AGENTS.md).
