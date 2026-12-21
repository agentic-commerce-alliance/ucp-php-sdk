# Schema Layout

`pinned/<version>` is the single source of truth for every UCP schema the SDK reads. There is one
tree per servable version (`2026-08-25` and `2026-04-08`), and nothing else in the repository
holds a copy, a projection or a hand-edited variant of it. The one derived set is `compiled/`,
generated from it by upstream's own tool and checked in CI.

## `pinned/`

Each tree is a byte-for-byte copy of the `source/` subdirectories (`schemas`, `services`,
`handlers`, and `discovery` where the release still has it) at a commit on the upstream
`release/<version>` branch of [Universal-Commerce-Protocol/ucp](https://github.com/Universal-Commerce-Protocol/ucp).
`pinned-sources.json` records the branch and commit per version. The folder structure is
upstream's, so a file here can be compared with the specification directly.

The source is the release branch, not the `v<version>` tag, because upstream amends a published
version in place: a backport lands on `release/<version>`, the `<version>` documents on ucp.dev
follow it, and no new tag is cut (*Component Versioning and Release Snapshots* in the
specification overview). The tag only marks where a version started. The commit SHA is recorded so
the copy stays reproducible after the branch moves on.

Each protocol pack names its own version's root, and its schema references are paths in this
tree. The runtime validates against the compiled form of those files, below.

Example:

- `pinned/2026-08-25/schemas/ucp.json`
- `pinned/2026-08-25/schemas/profile.json`
- `pinned/2026-08-25/services/shopping/mcp.openrpc.json`

## Pinning a release

```bash
bash scripts/sync-ucp-schemas.sh 2026-08-25
```

The script clones `release/<version>`, replaces `pinned/<version>` as a whole, copies the
`source/` subdirectories of the branch head in and records the commit in `pinned-sources.json`.
Replacing the whole directory is deliberate: a directory upstream dropped between releases cannot
survive as a stale copy. Pass a commit on the branch as a second argument to pin that commit
instead of the head.

Then recompile, below, and commit all three. Never edit a file under `pinned/` or
`pinned-sources.json` by hand. A pinned file that differs from its recorded commit is a defect,
and `tools/check-spec-drift.php` (the weekly `spec-drift` workflow) re-fetches every pinned commit
to report it, together with upstream releases that are not pinned yet and commits on each
`release/<version>` branch after the pinned one.

## `compiled/` and `ucp-lock.json`

`compiled/<version>/` is what `Ucp\Sdk\Symfony\Validation\OpisSchemaValidator` validates
against. `scripts/compile-ucp-schemas.sh` writes it with `ucp-schema generate-types` at the
version pinned in `.ucp-schema-version`:

- `<capability>.json`, one per capability (for example `dev.ucp.shopping.checkout.json`), composed
  with the extensions of that capability and no other capability. Its `$defs` hold a type per direction and operation: `Checkout` for
  responses, `CheckoutCreateRequest`, `CheckoutUpdateRequest` and `CheckoutCompleteRequest` with
  the `ucp_request` annotations applied, so a field an operation omits is not in that type at all.
  Every `$ref` is local and no document carries an `$id`.
- `full.json`, the run without `--capability`, from which only the discovery profile types are
  taken.
- Deviation from the spec: the set is validated as if every composed extension were negotiated,
  while the spec applies an extension only when it is. An extension that tightens a field of its
  base capability is therefore left out, so no request the base capability accepts is refused:
  today 2026-08-25 `dev.ucp.common.payment.split_payments`, which would make
  `payment.instruments` required on `complete_checkout`. `ucp-lock.json` lists the exclusions
  under `excluded_extensions`, and every compile fails through `tools/check-composed-schemas.php`
  when a composed extension tightens a base field. See CS2a in `docs/v1-decisions-log.md`.
- `index.json`, mapping `"<direction> <op> <schema path>[#<def>]"` to a file and a type. A schema
  reference with no entry makes the validator throw rather than skip validation.

`ucp-lock.json` records the CLI repository and version, and per version the upstream branch and
commit from `pinned-sources.json` with a sha256 over the pinned and over the compiled tree. Never edit either by hand:

```bash
bash scripts/compile-ucp-schemas.sh   # regenerate
composer sync:verify                  # regenerate and fail on any difference (host only)
```

The `compiled-schemas` CI job runs the same check.
