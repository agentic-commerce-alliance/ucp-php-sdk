#!/usr/bin/env bash
#
# Compiles the request and response schemas the runtime validates against, with upstream's own
# generator: `ucp-schema generate-types` at the release pinned in .ucp-schema-version.
#
# Input:  packages/core/resources/schema/pinned/<version>/   (never edited, see sync-ucp-schemas.sh)
# Output: packages/core/resources/schema/compiled/<version>/<capability>.json
#         packages/core/resources/schema/compiled/<version>/full.json
#         packages/core/resources/schema/compiled/<version>/index.json
#         packages/core/resources/schema/ucp-lock.json
# The lock records, per version, the upstream branch and commit from pinned-sources.json.
#
# `generate-types --capability <name> --extension <ext>...` composes one capability with every
# extension that extends it, and emits a self-contained Draft 2020-12 document whose `$defs` hold
# one type per direction and operation:
# `Checkout` for responses, `CheckoutCreateRequest`, `CheckoutUpdateRequest` and
# `CheckoutCompleteRequest` with the `ucp_request` annotations applied (an `omit` field is gone
# from `properties` and `required`), every `$ref` local, and no embedded `$id`. `full.json` is the
# run without `--capability`; only the profile documents are taken from it, because the
# 2026-04-08 discovery profiles appear in no single-capability run.
#
# An extension is a schema with a top-level `name` whose `$defs` carry an entry keyed by the name
# of the capability it extends (`discount.json` has `$defs["dev.ucp.shopping.checkout"]`). The
# extensions are read from the pinned tree rather than listed here, so a re-sync that adds one
# composes it without a manifest change. Each capability gets only its own extensions: running
# several capabilities together composes them into each other (checkout gains cart's `cart_id`).
# An extension that tightens a field of its base capability is not composed (excluded_extensions
# below); every run checks that against a base-only compile with tools/check-composed-schemas.php,
# and the lock lists the exclusions per version.
#
# `index.json` maps "<direction> <op> <schema path>[#<def>]" to the file and type the runtime
# validates against. The whole compiled tree is replaced on every run and the output is
# deterministic, so CI reruns this script and fails when the tree changes. Never edit it by hand.
#
# Usage: bash scripts/compile-ucp-schemas.sh
#   UCP_SCHEMA_BIN=/path/to/ucp-schema   use an existing binary instead of the pinned release asset.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "${root}"

schema_root="packages/core/resources/schema"
pinned="${schema_root}/pinned"
compiled="${schema_root}/compiled"
lock="${schema_root}/ucp-lock.json"
sources="${schema_root}/pinned-sources.json"
cli_version="$(tr -d '[:space:]' < .ucp-schema-version)"
bin="$(bash scripts/resolve-ucp-schema.sh)"

# The schemas a protocol pack validates against, one line per schema reference:
#   <direction> <op> <path>[#<def>] <source> <type>
# <path> is the SchemaReference path the runtime passes. <op> is the upstream operation: create,
# read, update, complete, or a container shape (search, lookup, get_product); the runtime maps
# every other SDK operation (reads, cancels, profiles) to `read`. <source> is the capability whose
# `generate-types` run holds <type>, or `full` for the run without `--capability`. Keep this list
# in step with the packs' REQUEST_SCHEMAS / RESPONSE_SCHEMAS; OpisSchemaValidatorTest fails on a
# reference the index does not hold.
manifest() {
  cat <<'COMMON'
request create shopping/checkout.json dev.ucp.shopping.checkout CheckoutCreateRequest
request update shopping/checkout.json dev.ucp.shopping.checkout CheckoutUpdateRequest
request complete shopping/checkout.json dev.ucp.shopping.checkout CheckoutCompleteRequest
response create shopping/checkout.json dev.ucp.shopping.checkout Checkout
response read shopping/checkout.json dev.ucp.shopping.checkout Checkout
response update shopping/checkout.json dev.ucp.shopping.checkout Checkout
response complete shopping/checkout.json dev.ucp.shopping.checkout Checkout
request create shopping/cart.json dev.ucp.shopping.cart CartCreateRequest
request update shopping/cart.json dev.ucp.shopping.cart CartUpdateRequest
response create shopping/cart.json dev.ucp.shopping.cart Cart
response read shopping/cart.json dev.ucp.shopping.cart Cart
response update shopping/cart.json dev.ucp.shopping.cart Cart
response read shopping/order.json dev.ucp.shopping.order Order
request search shopping/catalog_search.json#search_request dev.ucp.shopping.catalog.search CatalogSearchRequest
response search shopping/catalog_search.json#search_response dev.ucp.shopping.catalog.search CatalogSearchResponse
request lookup shopping/catalog_lookup.json#lookup_request dev.ucp.shopping.catalog.lookup CatalogLookupRequest
response lookup shopping/catalog_lookup.json#lookup_response dev.ucp.shopping.catalog.lookup CatalogLookupResponse
request get_product shopping/catalog_lookup.json#get_product_request dev.ucp.shopping.catalog.lookup CatalogGetProductRequest
response get_product shopping/catalog_lookup.json#get_product_response dev.ucp.shopping.catalog.lookup CatalogGetProductResponse
COMMON

  case "$1" in
    2026-04-08)
      cat <<'V20260408'
response read discovery/profile.json#business_profile full BusinessProfile
response read discovery/profile.json#platform_profile full PlatformProfile
V20260408
      ;;
    2026-08-25)
      cat <<'V20260825'
request search common/location_search.json#search_request dev.ucp.common.location.search LocationSearchRequest
response search common/location_search.json#search_response dev.ucp.common.location.search LocationSearchResponse
request lookup common/location_lookup.json#lookup_request dev.ucp.common.location.lookup LocationLookupRequest
response lookup common/location_lookup.json#lookup_response dev.ucp.common.location.lookup LocationLookupResponse
request read common/ask.json#ask_request dev.ucp.common.ask AskRequest
response read common/ask.json#ask_response dev.ucp.common.ask AskResponse
response read profile.json#business_schema full ProfileBusinessSchema
response read profile.json#platform_schema full ProfilePlatformSchema
V20260825
      ;;
    *)
      echo "No compile manifest for pinned version $1; add one to $0." >&2
      exit 1
      ;;
  esac
}

# Extensions of capability $2 in pinned version $1 that are deliberately not composed, one per
# line. The compiled set is validated as if every composed extension were negotiated, so an
# extension that tightens a field of the base capability would reject requests the spec accepts
# from a platform that never negotiated it. tools/check-composed-schemas.php fails the run when a
# composed extension does that; the fix is an entry here plus the deviation in CS2a of
# docs/v1-decisions-log.md, never a hand-edited compiled file.
#
# - dev.ucp.common.payment.split_payments makes `payment.instruments` required on
#   complete_checkout; base checkout leaves it optional. Instrument amounts stay checked in code
#   (CheckoutPaymentReader, CheckoutSplitPaymentsExtension), except their `minimum: 0`.
excluded_extensions() {
  case "$1 $2" in
    "2026-08-25 dev.ucp.shopping.checkout") echo dev.ucp.common.payment.split_payments ;;
  esac
}

# The extensions of capability $2 in pinned version $1, comma-separated, or empty.
extensions_of() {
  find "${pinned}/$1/schemas" -name '*.json' -print0 \
    | xargs -0 jq -r --arg capability "$2" \
      'select(type == "object" and (.name | type) == "string" and .name != $capability
        and ((.["$defs"] // {}) | has($capability))) | .name' \
    | LC_ALL=C sort -u \
    | { grep -vxF -f <(excluded_extensions "$1" "$2"; echo '') || true; } \
    | paste -sd, -
}

scratch="$(mktemp -d)"
trap 'rm -rf "${scratch}"' EXIT

sha256_stdin() {
  if command -v sha256sum >/dev/null 2>&1; then sha256sum | cut -d' ' -f1; else shasum -a 256 | cut -d' ' -f1; fi
}

# sha256 over "<file sha256>  <relative path>" lines, sorted bytewise by path.
tree_sha256() {
  (
    cd "$1"
    find . -type f | sed 's|^\./||' | LC_ALL=C sort | while IFS= read -r file; do
      printf '%s  %s\n' "$(sha256_stdin < "${file}")" "${file}"
    done
  ) | sha256_stdin
}

rm -rf "${compiled}"
lock_versions='{}'

for version_dir in "${pinned}"/*/; do
  version="$(basename "${version_dir}")"
  out="${compiled}/${version}"
  mkdir -p "${out}"
  index='{}'
  excluded_by_version='{}'

  while read -r direction op reference source type; do
    file="${source}.json"

    if [ ! -f "${out}/${file}" ]; then
      if [ "${source}" = full ]; then
        "${bin}" generate-types --schema-dir "${pinned}/${version}" --pretty=false --output "${out}/${file}"
      else
        extensions="$(extensions_of "${version}" "${source}")"
        "${bin}" generate-types --schema-dir "${pinned}/${version}" --capability "${source}" \
          ${extensions:+--extension "${extensions}"} --pretty=false --output "${out}/${file}"

        if [ -n "${extensions}" ]; then
          "${bin}" generate-types --schema-dir "${pinned}/${version}" --capability "${source}" \
            --pretty=false --output "${scratch}/${version}-${file}"
          # shellcheck disable=SC2046
          if ! php tools/check-composed-schemas.php "${scratch}/${version}-${file}" "${out}/${file}" \
            $(manifest "${version}" | awk -v source="${source}" '$4 == source { print $5 }' | LC_ALL=C sort -u); then
            echo "Composing ${source} ${version} with ${extensions} tightens the base capability (above); see excluded_extensions in $0." >&2
            exit 1
          fi
        fi

        excluded="$(excluded_extensions "${version}" "${source}")"
        if [ -n "${excluded}" ]; then
          excluded_by_version="$(jq -S --arg source "${source}" --arg excluded "${excluded}" \
            '. + {($source): ($excluded | split("\n"))}' <<<"${excluded_by_version}")"
        fi
      fi
    fi

    if ! jq -e --arg type "${type}" '.["$defs"] | has($type)' "${out}/${file}" >/dev/null; then
      echo "ucp-schema generate-types emitted no type ${type} in ${version}/${file}." >&2
      exit 1
    fi

    index="$(jq -S --arg key "${direction} ${op} ${reference}" --arg file "${file}" --arg type "${type}" \
      '. + {($key): {file: $file, type: $type}}' <<<"${index}")"
  done < <(manifest "${version}")

  jq -S . <<<"${index}" > "${out}/index.json"

  # The upstream commit the pinned tree was copied from, as scripts/sync-ucp-schemas.sh recorded it.
  if ! source_pin="$(jq -ce --arg version "${version}" '.versions[$version] | {branch, commit} | select(.commit != null)' "${sources}")"; then
    echo "No upstream commit recorded for pinned/${version} in ${sources}; re-run scripts/sync-ucp-schemas.sh ${version}." >&2
    exit 1
  fi

  lock_versions="$(jq -S \
    --arg version "${version}" \
    --argjson source "${source_pin}" \
    --arg pinned "$(tree_sha256 "${pinned}/${version}")" \
    --arg compiled "$(tree_sha256 "${out}")" \
    --argjson excluded "${excluded_by_version}" \
    '. + {($version): ($source + {pinned_sha256: $pinned, compiled_sha256: $compiled, excluded_extensions: $excluded})}' \
    <<<"${lock_versions}")"
done

jq -n -S \
  --arg cli "${cli_version}" \
  --argjson versions "${lock_versions}" \
  '{
    generated_by: "scripts/compile-ucp-schemas.sh",
    ucp_schema: {repository: "https://github.com/Universal-Commerce-Protocol/ucp-schema", version: $cli},
    versions: $versions
  }' > "${lock}"

echo "Compiled $(find "${compiled}" -type f -name '*.json' ! -name index.json | wc -l | tr -d ' ') schema documents with ucp-schema ${cli_version} into ${compiled}."
