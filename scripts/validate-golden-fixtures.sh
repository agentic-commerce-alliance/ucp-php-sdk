#!/usr/bin/env bash
#
# Validates the golden wire fixtures with upstream's own validator, the Rust `ucp-schema` CLI
# from Universal-Commerce-Protocol/ucp-schema, at the release pinned in .ucp-schema-version.
#
# The PHPUnit suite already checks the same fixtures against the pinned schemas, but through
# Opis and through an envelope that declares only `dev.ucp.shopping.checkout`. That asks our
# validator setup about our fixtures. This asks upstream's composer/resolver/validator, with
# every extension a fixture exercises declared, so an extension field is checked against its
# extension schema instead of passing as an unknown property of the base checkout.
#
# Schemas come from packages/core/resources/schema/pinned/<version>/ only; nothing is fetched
# from ucp.dev. Non-strict mode, because UCP payloads are open by default.
#
# Usage: bash scripts/validate-golden-fixtures.sh
#   UCP_SCHEMA_BIN=/path/to/ucp-schema   use an existing binary (e.g. from `cargo install`)
#                                        instead of downloading the pinned release asset.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "${root}"

version="$(tr -d '[:space:]' < .ucp-schema-version)"
pinned="packages/core/resources/schema/pinned"
work="$(mktemp -d)"
trap 'rm -rf "${work}"' EXIT

# Fixtures that upstream's validator rejects today. Each is a defect in our wire output, not in
# the tool, checked against the pinned schema. Listed so the job records them instead of either
# hiding them or blocking every pull request; an entry that starts passing fails the job, so the
# list cannot outlive the fix. Remove an entry together with the fix, never to make CI green.
#
# - standard.2026-08-25: `buyer.consent` uses the 2026-04-08 shape. The 2026-08-25
#   buyer_consent.json keys purposes by reverse-domain name and requires `granted`, `source`
#   (business|platform) and `description` on each.
# - payment_terms.2026-08-25: `description` on terms and schedules is a string; the pinned
#   common/types/description.json is an object of plain/html/markdown.
known_mismatches=(
  "packages/core/tests/Fixtures/Checkout/golden/standard.2026-08-25.json"
  "packages/core/tests/Fixtures/Checkout/golden/payment_terms.2026-08-25.json"
)

sha256() {
  if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi
}

resolve_binary() {
  if [ -n "${UCP_SCHEMA_BIN:-}" ]; then
    echo "${UCP_SCHEMA_BIN}"
    return
  fi

  local asset
  case "$(uname -s)-$(uname -m)" in
    Linux-x86_64) asset="ucp-schema-linux-x86_64" ;;
    Darwin-arm64) asset="ucp-schema-macos-aarch64" ;;
    Darwin-x86_64) asset="ucp-schema-macos-x86_64" ;;
    *) echo "No ucp-schema ${version} release asset for $(uname -s)-$(uname -m); set UCP_SCHEMA_BIN." >&2; exit 2 ;;
  esac

  # Its own directory per version and platform, so a download never lands next to anything else.
  local dir="var/ucp-schema/${version}/${asset}"
  local bin="${dir}/ucp-schema"
  if [ ! -x "${bin}" ]; then
    mkdir -p "${dir}"
    local base="https://github.com/Universal-Commerce-Protocol/ucp-schema/releases/download/${version}"
    curl -fsSL -o "${dir}/${asset}" "${base}/${asset}"
    curl -fsSL -o "${dir}/SHA256SUMS" "${base}/SHA256SUMS"
    local expected
    expected="$(awk -v a="${asset}" '$2 == a { print $1 }' "${dir}/SHA256SUMS")"
    if [ -z "${expected}" ] || [ "$(sha256 "${dir}/${asset}")" != "${expected}" ]; then
      echo "Checksum mismatch for ${asset} ${version}; refusing to run it." >&2
      rm -f "${dir}/${asset}"
      exit 2
    fi
    chmod +x "${dir}/${asset}"
    mv "${dir}/${asset}" "${bin}"
  fi

  echo "${root}/${bin}"
}

bin="$(resolve_binary)"
reported="$("${bin}" --version)"
if [ "${reported}" != "ucp-schema ${version#v}" ]; then
  echo "Expected ucp-schema ${version#v}, got '${reported}'." >&2
  exit 2
fi
echo "Using ${reported} (pinned in .ucp-schema-version)"

# Extensions a checkout golden exercises, as "<capability name> <schema path under schemas/>".
# A golden without an entry fails the run rather than being validated against the bare base.
checkout_extensions() {
  case "$1@$2" in
    standard@*) echo "dev.ucp.shopping.buyer_consent shopping/buyer_consent.json" ;;
    discount_fulfillment@*) printf '%s\n' "dev.ucp.shopping.discount shopping/discount.json" "dev.ucp.shopping.fulfillment shopping/fulfillment.json" ;;
    ap2@2026-04-08) echo "dev.ucp.shopping.ap2_mandate shopping/ap2_mandate.json" ;;
    ap2@2026-08-25) echo "dev.ucp.common.payment.ap2_mandate common/payment_ap2_mandate.json" ;;
    payment_terms@2026-08-25) echo "dev.ucp.common.payment.terms common/payment_terms.json" ;;
    split_payments@2026-08-25) echo "dev.ucp.common.payment.split_payments common/payment_split_payments.json" ;;
    three_ds_action@2026-08-25) echo "dev.ucp.common.payment.authentication common/payment_authentication.json" ;;
    *) return 1 ;;
  esac
}

# The goldens are business payloads without the `ucp` envelope. This wraps them in a
# self-describing one so the CLI composes checkout plus the declared extensions from the
# pinned tree (schema URLs map onto --schema-local-base).
checkout_envelope() {
  local fixture="$1" version="$2" scenario="$3" capabilities name path
  capabilities="$(jq -n --arg v "${version}" \
    '{"dev.ucp.shopping.checkout": [{version: $v, schema: "https://ucp.dev/schemas/shopping/checkout.json"}]}')"
  while read -r name path; do
    [ -n "${name}" ] || continue
    capabilities="$(jq --arg n "${name}" --arg s "${path}" --arg v "${version}" \
      '. + {($n): [{version: $v, schema: ("https://ucp.dev/schemas/" + $s), extends: "dev.ucp.shopping.checkout"}]}' <<<"${capabilities}")"
  done < <(checkout_extensions "${scenario}" "${version}")
  jq --arg v "${version}" --argjson c "${capabilities}" \
    '{ucp: {version: $v, capabilities: $c, payment_handlers: {}}} + .' "${fixture}"
}

failures=0
known=0

is_known() {
  local candidate
  for candidate in "${known_mismatches[@]}"; do [ "${candidate}" = "$1" ] && return 0; done
  return 1
}

# Runs the CLI and grades the result. Exit 1 is "payload invalid"; anything else is a tool or
# input error and always fails, even for a known mismatch.
check() {
  local fixture="$1"; shift
  local output status=0
  output="$("${bin}" validate "$@" --json 2>&1)" || status=$?
  local errors
  errors="$(jq -r '.errors[]? | "      \(.path): \(.message)"' <<<"${output}" 2>/dev/null || echo "      ${output}")"

  if [ "${status}" -eq 0 ]; then
    if is_known "${fixture}"; then
      echo "FAIL ${fixture}: listed as a known mismatch but now valid; remove it from known_mismatches"
      failures=$((failures + 1))
    else
      echo "ok   ${fixture}"
    fi
  elif [ "${status}" -eq 1 ] && is_known "${fixture}"; then
    echo "known ${fixture}"
    echo "${errors}"
    known=$((known + 1))
  else
    echo "FAIL ${fixture} (exit ${status})"
    echo "${errors}"
    failures=$((failures + 1))
  fi
}

# Negative control: proves the run can fail. A CLI that accepted everything would otherwise
# report every fixture as ok.
control="packages/core/tests/Fixtures/Checkout/golden/standard.2026-04-08.json"
checkout_envelope "${control}" 2026-04-08 standard | jq '.currency = 5' > "${work}/control.json"
if "${bin}" validate "${work}/control.json" --schema-local-base "${pinned}/2026-04-08" --op read --json >/dev/null 2>&1; then
  echo "FAIL negative control: a checkout with a numeric currency validated; the run proves nothing" >&2
  exit 1
fi
echo "ok   negative control rejected"

for fixture in packages/*/tests/Fixtures/*/golden/*.json; do
  case "${fixture}" in
    packages/core/tests/Fixtures/Checkout/golden/*) ;;
    *) echo "FAIL ${fixture}: no validation rule for this golden fixture kind"; failures=$((failures + 1)); continue ;;
  esac

  name="$(basename "${fixture}" .json)"
  scenario="${name%.*}"
  fixture_version="${name##*.}"
  if ! checkout_extensions "${scenario}" "${fixture_version}" >/dev/null; then
    echo "FAIL ${fixture}: no capability mapping in checkout_extensions"
    failures=$((failures + 1))
    continue
  fi

  payload="${work}/${name}.json"
  checkout_envelope "${fixture}" "${fixture_version}" "${scenario}" > "${payload}"
  check "${fixture}" "${payload}" --schema-local-base "${pinned}/${fixture_version}" --op read
done

# Profiles: business-<version>.json / platform-<version>.json. 2026-08-25 ships profile.json
# with *_schema defs; 2026-04-08 ships discovery/profile_schema.json with *_profile defs.
for fixture in packages/core/tests/Fixtures/profile/*.json; do
  name="$(basename "${fixture}" .json)"
  kind="${name%%-*}"
  fixture_version="${name#*-}"
  if [ -f "${pinned}/${fixture_version}/schemas/profile.json" ]; then
    schema="${pinned}/${fixture_version}/schemas/profile.json"
    def="${kind}_schema"
  else
    schema="${pinned}/${fixture_version}/discovery/profile_schema.json"
    def="${kind}_profile"
  fi
  check "${fixture}" "${fixture}" --schema "${schema}" --schema-local-base "${pinned}/${fixture_version}" \
    --def "${def}" --response --op read
done

echo
echo "${failures} failure(s), ${known} known mismatch(es)."
[ "${failures}" -eq 0 ]
