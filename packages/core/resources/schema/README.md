# Schema Layout

`pinned/<version>` is the single source of truth for every UCP schema the SDK reads. There is one
tree per servable version (`2026-08-25` and `2026-04-08`), and nothing else in the repository
holds a copy, a projection or a hand-edited variant of it.

## `pinned/`

Each tree is a byte-for-byte copy of the `source/` subdirectories (`schemas`, `services`,
`handlers`, and `discovery` where the release still has it) at the upstream release tag
`v<version>` of [Universal-Commerce-Protocol/ucp](https://github.com/Universal-Commerce-Protocol/ucp).
The folder structure is upstream's, so a file here can be compared with the specification directly.

The runtime validates against this tree: `Ucp\Sdk\Symfony\Validation\OpisSchemaValidator` loads it,
and each protocol pack names its own version's root.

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

Never edit a file under `pinned/` by hand. A pinned file that differs from its tag is a defect,
and `tools/check-spec-drift.php` (the weekly `spec-drift` workflow) re-clones every pinned tag to
report it, together with upstream releases that are not pinned yet.
