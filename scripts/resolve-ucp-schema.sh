#!/usr/bin/env bash
#
# Prints the path of the upstream Rust `ucp-schema` CLI at the release pinned in
# .ucp-schema-version, downloading the release asset into var/ucp-schema/ first if needed and
# checking it against the release's SHA256SUMS. Refuses a binary that reports another version.
#
# Usage: bash scripts/resolve-ucp-schema.sh
#   UCP_SCHEMA_BIN=/path/to/ucp-schema   use an existing binary (e.g. from `cargo install`)
#                                        instead of downloading the pinned release asset.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "${root}"

version="$(tr -d '[:space:]' < .ucp-schema-version)"

sha256() {
  if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi
}

if [ -n "${UCP_SCHEMA_BIN:-}" ]; then
  bin="${UCP_SCHEMA_BIN}"
else
  case "$(uname -s)-$(uname -m)" in
    Linux-x86_64) asset="ucp-schema-linux-x86_64" ;;
    Darwin-arm64) asset="ucp-schema-macos-aarch64" ;;
    Darwin-x86_64) asset="ucp-schema-macos-x86_64" ;;
    *) echo "No ucp-schema ${version} release asset for $(uname -s)-$(uname -m); set UCP_SCHEMA_BIN." >&2; exit 2 ;;
  esac

  # Its own directory per version and platform, so a download never lands next to anything else.
  dir="var/ucp-schema/${version}/${asset}"
  bin="${root}/${dir}/ucp-schema"
  if [ ! -x "${bin}" ]; then
    mkdir -p "${dir}"
    base="https://github.com/Universal-Commerce-Protocol/ucp-schema/releases/download/${version}"
    curl -fsSL -o "${dir}/${asset}" "${base}/${asset}"
    curl -fsSL -o "${dir}/SHA256SUMS" "${base}/SHA256SUMS"
    expected="$(awk -v a="${asset}" '$2 == a { print $1 }' "${dir}/SHA256SUMS")"
    if [ -z "${expected}" ] || [ "$(sha256 "${dir}/${asset}")" != "${expected}" ]; then
      echo "Checksum mismatch for ${asset} ${version}; refusing to run it." >&2
      rm -f "${dir}/${asset}"
      exit 2
    fi
    chmod +x "${dir}/${asset}"
    mv "${dir}/${asset}" "${bin}"
  fi
fi

reported="$("${bin}" --version)"
if [ "${reported}" != "ucp-schema ${version#v}" ]; then
  echo "Expected ucp-schema ${version#v}, got '${reported}'." >&2
  exit 2
fi

echo "${bin}"
