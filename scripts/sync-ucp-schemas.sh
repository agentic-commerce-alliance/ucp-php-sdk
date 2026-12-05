#!/usr/bin/env bash

set -euo pipefail

# Mirrors one upstream UCP release into packages/core/resources/schema/pinned/<version>.
#
# The pinned tree is the single source of truth for every schema this repository reads. Nothing
# is generated from it and nothing is hand-edited in it: it is a byte-for-byte copy of the
# release tag's `source/` subdirectories, and `tools/check-spec-drift.php` re-clones each tag
# weekly to prove it still is.
#
# The whole version directory is replaced, so a directory upstream dropped between releases
# (2026-04-08 had `source/discovery`, 2026-08-25 does not) cannot survive as a stale copy.

usage() {
  cat >&2 <<'USAGE'
Usage:
  scripts/sync-ucp-schemas.sh <version> [<path-to-ucp-checkout>]

Without a checkout, clones tag v<version> of Universal-Commerce-Protocol/ucp into a temporary
directory. With one, the checkout must already be at that tag.

Example:
  bash scripts/sync-ucp-schemas.sh 2026-08-25
USAGE
  exit 1
}

[[ $# -ge 1 && $# -le 2 ]] || usage

version="$1"
[[ "${version}" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || { echo "Expected YYYY-MM-DD, got \"${version}\"." >&2; usage; }

repo_root="$(cd "$(dirname "$0")/.." && pwd)"
target="${repo_root}/packages/core/resources/schema/pinned/${version}"

if [[ $# -eq 2 ]]; then
  checkout="$2"
else
  checkout="$(mktemp -d)"
  trap 'rm -rf "${checkout}"' EXIT
  git -c advice.detachedHead=false clone --quiet --depth 1 --branch "v${version}" https://github.com/Universal-Commerce-Protocol/ucp.git "${checkout}"
fi

[[ -d "${checkout}/source/schemas" ]] || { echo "\"${checkout}/source/schemas\" does not exist." >&2; exit 1; }

rm -rf "${target}"
mkdir -p "${target}"
for directory in schemas services handlers discovery; do
  if [[ -d "${checkout}/source/${directory}" ]]; then
    cp -R "${checkout}/source/${directory}" "${target}/${directory}"
  fi
done

echo "Pinned ${version} from $(git -C "${checkout}" describe --tags --always 2>/dev/null || echo "${checkout}")."
