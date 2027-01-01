#!/bin/sh

set -eu

BASE_REF="${MUTATION_BASE:-origin/main}"
CURRENT_DIR="$(pwd -P)"
git config --global --add safe.directory "${CURRENT_DIR}" >/dev/null 2>&1 || true

if [ "${CURRENT_DIR}" != "/workspace" ]; then
    git config --global --add safe.directory /workspace >/dev/null 2>&1 || true
fi

# An interface has no executable line, and neither has an enum that only lists cases, so a diff
# whose only changed sources are such files (a docblock, a new method signature, a new case) leaves
# Infection nothing to cover, and it aborts with "No line of code was executed" instead of passing.
# Skip exactly that case: a changed class, trait or enum with methods that no test executes must
# still fail.
CHANGED_SOURCES="$(git diff --name-only --diff-filter=AM "${BASE_REF}" -- packages/core/src | grep '\.php$' || true)"
if [ -n "${CHANGED_SOURCES}" ]; then
    NON_INTERFACE_SOURCES=""
    for source in ${CHANGED_SOURCES}; do
        if grep -Eq '^interface [A-Za-z0-9_]+' "${source}"; then
            continue
        fi

        if grep -Eq '^enum [A-Za-z0-9_]+' "${source}" && ! grep -Eq '\bfunction\b' "${source}"; then
            continue
        fi

        NON_INTERFACE_SOURCES="${NON_INTERFACE_SOURCES} ${source}"
    done

    if [ -z "${NON_INTERFACE_SOURCES}" ]; then
        echo "mutation:changed: only interfaces and case-only enums changed under packages/core/src; nothing to mutate."
        exit 0
    fi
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
