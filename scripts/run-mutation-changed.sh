#!/bin/sh

set -eu

BASE_REF="${MUTATION_BASE:-origin/main}"
CURRENT_DIR="$(pwd -P)"
git config --global --add safe.directory "${CURRENT_DIR}" >/dev/null 2>&1 || true

if [ "${CURRENT_DIR}" != "/workspace" ]; then
    git config --global --add safe.directory /workspace >/dev/null 2>&1 || true
fi

# No --map-source-class-to-test: it narrows the initial run to a test class named after each
# changed class, and many classes are covered only through other tests (codecs through the golden
# fixtures, for example). The narrowed run then executes none of the changed lines and Infection
# aborts with "No line of code was executed". --only-covering-test-cases still runs each mutant
# against the tests that cover it.
exec sh scripts/run-infection.sh \
  --configuration=infection.full.json.dist \
  --git-diff-filter=AM \
  --git-diff-base="${BASE_REF}" \
  --only-covering-test-cases
