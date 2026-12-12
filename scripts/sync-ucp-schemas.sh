#!/usr/bin/env bash

set -euo pipefail

# Mirrors one upstream UCP release into packages/core/resources/schema/pinned/<version> and records
# the exact commit it came from in packages/core/resources/schema/pinned-sources.json.
#
# The pinned tree is the single source of truth for every schema this repository reads. Nothing
# is generated from it except the compiled set, and nothing is hand-edited in it: it is a
# byte-for-byte copy of the `source/` subdirectories at the recorded commit, and
# `tools/check-spec-drift.php` re-fetches that commit weekly to prove it still is.
#
# The source is the `release/<version>` branch, not the `v<version>` tag. Upstream amends a
# release in place: a backport lands on `release/<version>`, the published `<version>` artifacts on
# ucp.dev follow it, and no new tag is cut ("Component Versioning and Release Snapshots" in the
# specification overview). The tag is only where a release started. A commit SHA, not the branch
# name, is recorded, so the copy stays reproducible after the branch moves on.
#
# The whole version directory is replaced, so a directory upstream dropped between releases
# (2026-04-08 had `source/discovery`, 2026-08-25 does not) cannot survive as a stale copy.

usage() {
  cat >&2 <<'USAGE'
Usage:
  scripts/sync-ucp-schemas.sh <version> [<commit>]

Clones release/<version> of Universal-Commerce-Protocol/ucp and mirrors its head, or <commit>
when given. <commit> must be on release/<version>.

Example:
  bash scripts/sync-ucp-schemas.sh 2026-08-25
USAGE
  exit 1
}

[[ $# -ge 1 && $# -le 2 ]] || usage

version="$1"
[[ "${version}" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || { echo "Expected YYYY-MM-DD, got \"${version}\"." >&2; usage; }
branch="release/${version}"

repo_root="$(cd "$(dirname "$0")/.." && pwd)"
target="${repo_root}/packages/core/resources/schema/pinned/${version}"
sources="${repo_root}/packages/core/resources/schema/pinned-sources.json"

checkout="$(mktemp -d)"
trap 'rm -rf "${checkout}"' EXIT
git clone --quiet --filter=blob:none --single-branch --branch "${branch}" https://github.com/Universal-Commerce-Protocol/ucp.git "${checkout}"

if [[ $# -eq 2 ]]; then
  git -C "${checkout}" merge-base --is-ancestor "$2" HEAD 2>/dev/null || { echo "\"$2\" is not a commit on ${branch}." >&2; exit 1; }
  git -c advice.detachedHead=false -C "${checkout}" checkout --quiet "$2"
fi
commit="$(git -C "${checkout}" rev-parse HEAD)"

[[ -d "${checkout}/source/schemas" ]] || { echo "\"${branch}\" at ${commit} has no source/schemas." >&2; exit 1; }

rm -rf "${target}"
mkdir -p "${target}"
for directory in schemas services handlers discovery; do
  if [[ -d "${checkout}/source/${directory}" ]]; then
    cp -R "${checkout}/source/${directory}" "${target}/${directory}"
  fi
done

[[ -f "${sources}" ]] || echo '{"repository": "https://github.com/Universal-Commerce-Protocol/ucp", "versions": {}}' > "${sources}"
updated="$(jq -S --arg version "${version}" --arg branch "${branch}" --arg commit "${commit}" \
  '.versions[$version] = {branch: $branch, commit: $commit}' "${sources}")"
printf '%s\n' "${updated}" > "${sources}"

echo "Pinned ${version} from ${branch} at ${commit}."
echo "Recompile with: bash scripts/compile-ucp-schemas.sh"
