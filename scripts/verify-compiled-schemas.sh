#!/usr/bin/env bash
#
# Fails when the committed compiled schemas or ucp-lock.json are not what
# scripts/compile-ucp-schemas.sh produces from the pinned tree. Recompiles in place, so a failure
# leaves the fresh output in the working tree for inspection: commit it if the change is intended.
#
# Usage: bash scripts/verify-compiled-schemas.sh   (also `composer sync:verify`; needs bash, curl,
# jq and git, so run it on the host or in CI, not in the php container)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "${root}"

schema_root="packages/core/resources/schema"

bash scripts/compile-ucp-schemas.sh

status=0
if ! git diff --exit-code --stat -- "${schema_root}/compiled" "${schema_root}/ucp-lock.json"; then
  status=1
fi

untracked="$(git ls-files --others --exclude-standard -- "${schema_root}/compiled" "${schema_root}/ucp-lock.json")"
if [ -n "${untracked}" ]; then
  printf 'Untracked after compiling:\n%s\n' "${untracked}"
  status=1
fi

if [ "${status}" -ne 0 ]; then
  echo "The compiled schemas are stale. Run bash scripts/compile-ucp-schemas.sh and commit the result." >&2
fi

exit "${status}"
