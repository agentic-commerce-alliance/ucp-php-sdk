# Upstream

Questions and defects this SDK needs answered or fixed **upstream**, with the patches to fix
them where a patch is possible.

These are committed rather than kept locally because they are blockers on work in this
repository, and they are how the next person avoids re-deriving the same findings.

| File | Target | State |
| --- | --- | --- |
| [spec-request-time-validation.md](spec-request-time-validation.md) | `Universal-Commerce-Protocol/ucp` | **filed** — [#805](https://github.com/Universal-Commerce-Protocol/ucp/issues/805) |
| [conformance-agent/0001-embedded-binding-without-endpoint.patch](conformance-agent/0001-embedded-binding-without-endpoint.patch) | `shopware/ucp-conformance-agent` | **proposed** — [#8](https://github.com/shopware/ucp-conformance-agent/pull/8), fixes [#7](https://github.com/shopware/ucp-conformance-agent/issues/7); awaiting review |

`conformance-agent/` holds patches for `shopware/ucp-conformance-agent`, applied by
`scripts/run-conformance-agent.sh` to the checkout pinned in `.conformance-agent-version`. Without
`0001` the agent crashes with `KeyError: 'endpoint'` on the merchant's `embedded` binding, which
carries no endpoint in either release. Decision P3 wants a released tag in that pin; until #8 is
merged and released, the pin is the commit the patch was written against. A patch that stops
applying fails the run, so the pin cannot move silently past it.

## Keeping this honest

Update the **State** column when something is filed, and delete the entry once it is resolved
upstream and the pin in `.conformance-agent-version` has moved past it. A stale entry here is
worse than none: it invites someone to re-file a question that already has an answer.
