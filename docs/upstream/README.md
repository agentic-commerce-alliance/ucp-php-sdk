# Upstream

Questions and defects this SDK needs answered or fixed **upstream**, with the patches to fix
them where a patch is possible.

These are committed rather than kept locally because they are blockers on work in this
repository, and they are how the next person avoids re-deriving the same findings.

| File | Target | State |
| --- | --- | --- |
| [spec-request-time-validation.md](spec-request-time-validation.md) | `Universal-Commerce-Protocol/ucp` | **filed** — [#805](https://github.com/Universal-Commerce-Protocol/ucp/issues/805) |

Patches for `shopware/ucp-conformance-agent` go in `conformance-agent/`, and
`scripts/run-conformance-agent.sh` applies them to the checkout pinned in `.conformance-agent-version`.
There are none right now: the only one was fixed upstream by
[#9](https://github.com/shopware/ucp-conformance-agent/pull/9), and the pin is now its merge commit.
Decision P3 wants a released tag in that pin; move it to the first release that contains `58daea2`.
A patch that stops applying fails the run, so the pin cannot move silently past one.

## Keeping this honest

Update the **State** column when something is filed, and delete the entry once it is resolved
upstream and the pin in `.conformance-agent-version` has moved past it. A stale entry here is
worse than none: it invites someone to re-file a question that already has an answer.
