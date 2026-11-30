# Conformance

The SDK has one external conformance oracle:
[`shopware/ucp-conformance-agent`](https://github.com/shopware/ucp-conformance-agent). It derives
its signer and its assertions from the published specification rather than from any server, signs
every request with its own keys, publishes its own agent profile, and grades MUST/SHOULD/MAY.

`composer qa` asks our code about our code. It stayed green while the SDK emitted signatures no
conformant peer could verify, so a protocol change is not done until the agent agrees.

## Running it

The repository is private: clone it to `var/conformance-agent` with your own credentials, or set
`UCP_AGENT_TOKEN`.

```bash
docker compose up -d --wait merchant-https
docker compose run --rm conformance-agent
```

`scripts/run-conformance-agent.sh` checks out the commit in `.conformance-agent-version`, applies
`docs/upstream/conformance-agent/*.patch`, runs the agent's selftest, and grades the HTTPS merchant
stack once per release in `UCP_AGENT_VERSIONS` (default `2026-08-25 2026-04-08`). It fails unless
every release grades **A**; the agent itself exits `0` for grade B too. Verdicts land in
`var/reports/conformance-agent/`.

After changing the merchant example, rebuild it before grading:

```bash
docker compose rm -sf merchant-https merchant-https-app
docker compose up -d --wait merchant-https
```

Read a report with `jq '.journeys[] | select(.severity == "fail")'`. A `BLOCKED` verdict usually
means an earlier step failed, so fix in report order.

## In CI

The `conformance-agent` job in `.github/workflows/conformance.yml` runs the same command on every
pull request, on pushes to `main`, and weekly. Grade A on both releases is the v1 acceptance bar.

## Its findings are not automatically ours

Check every reported id and shape against `packages/core/resources/schema/pinned/<version>/`
before changing anything. The agent once reported an empty catalogue because *it* declared
`dev.ucp.shopping.catalog`, an umbrella id no release defines
([issue #5](https://github.com/shopware/ucp-conformance-agent/issues/5)). The pinned tree is the
primary source.

## Bumping the pin

`tools/check-spec-drift.php` reports when the agent's default branch moved past
`.conformance-agent-version`. Bump the pin, drop any patch under `docs/upstream/conformance-agent/`
that upstream merged, and re-run the agent before merging.

## Why not the upstream conformance suite

`Universal-Commerce-Protocol/conformance` was run here until v1 and is removed. It sends
`request-signature: test` and its fixture has no slot for a signing key
([conformance#105](https://github.com/Universal-Commerce-Protocol/conformance/issues/105)), so it
cannot cover signature enforcement. It also takes a single `ucp_version`, needed seven local
patches to measure this SDK rather than its own defects, and booted a separate plain-HTTP merchant
with development-mode profile fetching. The agent grades the HTTPS merchant stack, without those
relaxations, on both releases.
