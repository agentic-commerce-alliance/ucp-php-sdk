# Schema Layout

`pinned/<version>` is the single source of truth for every UCP schema the SDK reads. There is one
tree per servable version (`2026-08-25` and `2026-04-08`), and nothing else in the repository
holds a copy, a projection or a hand-edited variant of it. The one derived set is `compiled/`,
generated from it by upstream's own tool and checked in CI.

## `pinned/`

Each tree is a byte-for-byte copy of the `source/` subdirectories (`schemas`, `services`,
`handlers`, and `discovery` where the release still has it) at the upstream release tag
`v<version>` of [Universal-Commerce-Protocol/ucp](https://github.com/Universal-Commerce-Protocol/ucp).
The folder structure is upstream's, so a file here can be compared with the specification directly.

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

The script clones tag `v<version>`, replaces `pinned/<version>` as a whole and copies the
`source/` subdirectories in. Replacing the whole directory is deliberate: a directory upstream
dropped between releases cannot survive as a stale copy. Pass a second argument to use an existing
checkout at that tag instead of cloning.

Then recompile, below, and commit both. Never edit a file under `pinned/` by hand. A pinned file that differs from its tag is a defect,
and `tools/check-spec-drift.php` (the weekly `spec-drift` workflow) re-clones every pinned tag to
report it, together with upstream releases that are not pinned yet and untagged backports on each
`release/<version>` branch.

## `compiled/` and `ucp-lock.json`

`compiled/<version>/` is what `Ucp\Sdk\Symfony\Validation\OpisSchemaValidator` validates
against. `scripts/compile-ucp-schemas.sh` writes it with `ucp-schema generate-types` at the
version pinned in `.ucp-schema-version`:

- `<capability>.json`, one per capability (for example `dev.ucp.shopping.checkout.json`), composed
  without extensions. Its `$defs` hold a type per direction and operation: `Checkout` for
  responses, `CheckoutCreateRequest`, `CheckoutUpdateRequest` and `CheckoutCompleteRequest` with
  the `ucp_request` annotations applied, so a field an operation omits is not in that type at all.
  Every `$ref` is local and no document carries an `$id`.
- `full.json`, the run without `--capability`, from which only the discovery profile types are
  taken.
- `index.json`, mapping `"<direction> <op> <schema path>[#<def>]"` to a file and a type. A schema
  reference with no entry makes the validator throw rather than skip validation.

`ucp-lock.json` records the CLI repository and version, and per version the release tag with a
sha256 over the pinned and over the compiled tree. Never edit either by hand:

```bash
bash scripts/compile-ucp-schemas.sh   # regenerate
composer sync:verify                  # regenerate and fail on any difference (host only)
```

The `compiled-schemas` CI job runs the same check.
