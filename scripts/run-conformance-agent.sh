#!/bin/sh
#
# Grades a business with shopware/ucp-conformance-agent, once per UCP release, and fails unless
# every release grades A.
#
# The second of the two external oracles (see *External Validation* in AGENTS.md). The upstream
# suite in run-conformance.sh cannot cover signatures: it sends `request-signature: test` and has
# no slot for a signing key. This agent signs every request with its own keys, publishes its own
# profile, and derives each assertion from the text of the negotiated release rather than from
# any server, so it is the oracle for anything signature- or profile-shaped.
#
# Built for the `conformance-agent` compose service, which runs it against the HTTPS merchant
# stack (`merchant-https`, Caddy with its internal CA). Every endpoint is an environment variable,
# so it can be pointed at another business as long as that business can fetch the agent profile
# from UCP_AGENT_PROFILE_BASE_URL. The compose stack serves var/ucp-agent there.
#
# The agent repository is private: set UCP_AGENT_TOKEN to a token that can read it, or clone it
# to var/conformance-agent beforehand with your own credentials.
#
# The agent's exit code is not the gate: it exits 0 for grade B as well. The grade in the
# verdicts file is.
#
set -eu

repo="$(cd "$(dirname "$0")/.." && pwd)"
cd "${repo}"

pinned="$(tr -d '[:space:]' < .conformance-agent-version)"
checkout="${UCP_AGENT_DIR:-${repo}/var/conformance-agent}"
venv="${UCP_AGENT_VENV:-${repo}/var/conformance-agent-venv}"
shop_url="${UCP_AGENT_SHOP_URL:-https://merchant.ucp.test}"
ca_bundle="${UCP_AGENT_CA_BUNDLE:-/caddy/caddy/pki/authorities/local/root.crt}"
# Served by the business's own reverse proxy at this base URL; see the compose file. Kept apart
# from the keystores below on purpose: that directory is published by a file server.
profile_dir="${UCP_AGENT_PROFILE_DIR:-${repo}/var/ucp-agent/conformance}"
profile_base_url="${UCP_AGENT_PROFILE_BASE_URL:-https://localhost/conformance}"
keystore_root="${UCP_AGENT_KEYSTORE_DIR:-${repo}/var/conformance-agent-keys}"
report_dir="${UCP_AGENT_REPORT_DIR:-${repo}/var/reports/conformance-agent}"
# Must match a product title in the business's catalogue; the default is the merchant example's.
search_query="${UCP_AGENT_SEARCH_QUERY:-jacket}"
versions="${UCP_AGENT_VERSIONS:-2026-08-25 2026-04-08}"
kid=agent-1
python_bin="${PYTHON:-python3}"

mkdir -p "${report_dir}" "${profile_dir}" "${keystore_root}"

# The agent repository is private. Without UCP_AGENT_TOKEN the clone uses whatever credentials git
# already has (fine on a developer host, not in a container); with it, the token travels as a
# header for this one command and is never written into the checkout's config.
agent_git() {
    if [ -n "${UCP_AGENT_TOKEN:-}" ]; then
        auth="$(printf 'x-access-token:%s' "${UCP_AGENT_TOKEN}" | base64 | tr -d '\n')"
        git -c credential.helper= -c "http.https://github.com/.extraheader=AUTHORIZATION: basic ${auth}" "$@"
    else
        git "$@"
    fi
}

if [ ! -d "${checkout}/.git" ]; then
    rm -rf "${checkout}"
    agent_git clone --quiet https://github.com/shopware/ucp-conformance-agent.git "${checkout}"
fi
# Skippable so a local change to the agent -- reproducing a defect, or testing a fix before
# proposing it upstream -- is not silently reverted on the next run.
if [ -z "${UCP_AGENT_NO_CHECKOUT:-}" ]; then
    # Fetch only when the pin is missing, so a checkout cloned on the host runs offline here.
    if ! git -C "${checkout}" cat-file -e "${pinned}^{commit}" 2>/dev/null; then
        agent_git -C "${checkout}" fetch --quiet origin
    fi
    # Hard reset and clean, not just a checkout: `git checkout <sha>` keeps working-tree
    # modifications, so a debugging edit would persist into a run reported as pinned.
    git -C "${checkout}" checkout --quiet --force "${pinned}"
    git -C "${checkout}" reset --quiet --hard "${pinned}"
    git -C "${checkout}" clean --quiet -fd

    # Fixes proposed upstream and not yet released. One that stops applying means upstream changed
    # that code, possibly by merging it: a finding, so it fails instead of running an unknown agent.
    for patch in "${repo}"/docs/upstream/conformance-agent/*.patch; do
        [ -e "${patch}" ] || continue
        if ! git -C "${checkout}" apply "${patch}"; then
            echo "conformance-agent: ${patch##*/} no longer applies. Upstream moved -- re-check docs/upstream/conformance-agent/ before deleting it." >&2
            exit 1
        fi
    done
fi
echo "conformance agent pinned at ${pinned}"

# A venv built on another platform (the host's, when var/ is shared with a container) has a
# python that cannot run here; rebuild instead of failing on it.
if ! "${venv}/bin/python" -c '' 2>/dev/null; then
    rm -rf "${venv}"
    "${python_bin}" -m venv "${venv}"
fi
"${venv}/bin/pip" install --quiet --disable-pip-version-check "${checkout}"
agent="${venv}/bin/ucp-conformance"
"${agent}" selftest > "${report_dir}/selftest.log" 2>&1 || {
    cat "${report_dir}/selftest.log" >&2
    echo "conformance-agent: selftest failed; the agent cannot be trusted to grade anything." >&2
    exit 1
}

failed=''
for version in ${versions}; do
    keystore="${keystore_root}/${version}"
    profile="${profile_dir}/${version}.json"
    # 2026-04-08 defines no EdDSA (Ed25519); the agent refuses to publish an algorithm the release lacks.
    case "${version}" in
        2026-04-08) algorithms=ES256,ES384 ;;
        *) algorithms=ES256,ES384,EdDSA ;;
    esac

    # emit-profile generates fresh keys every time. Reusing an existing pair keeps a business that
    # has cached the profile able to verify the next run.
    if [ ! -s "${profile}" ] || [ ! -d "${keystore}" ]; then
        rm -rf "${keystore}"
        "${agent}" emit-profile --spec-version "${version}" --algorithms "${algorithms}" \
            --keystore "${keystore}" --kid "${kid}" --out "${profile}" > /dev/null
    fi

    verdicts="${report_dir}/verdicts-${version}.json"
    rm -f "${verdicts}"
    set +e
    "${agent}" run --shop-url "${shop_url}" \
        --agent-profile-url "${profile_base_url}/${version}.json" \
        --keystore "${keystore}" --kid "${kid}" \
        --ca-bundle "${ca_bundle}" \
        --spec-version "${version}" \
        --search-query "${search_query}" \
        --out "${verdicts}" > "${report_dir}/run-${version}.log" 2>&1
    status=$?
    set -e

    if ! "${venv}/bin/python" - "${verdicts}" "${version}" <<'PY'
import json, sys
path, version = sys.argv[1], sys.argv[2]
try:
    with open(path, encoding="utf-8") as handle:
        report = json.load(handle)
except (OSError, ValueError) as error:
    sys.exit(f"{version}: no verdicts ({error})")
summary = report["summary"]
print(f"{version}: grade {summary['grade']} -- passed={summary['passed']} "
      f"required_failures={summary['required_failures']} "
      f"recommended_not_met={summary['recommended_not_met']} "
      f"blocked={summary['blocked']} n/a={summary['not_applicable']}")
for journey in report["journeys"]:
    if journey["verdict"] not in ("CONFORMS", "N-A"):
        observed = str(journey.get("observed"))[:200]
        print(f"  {journey['verdict']} {journey['step']}: {observed}")
sys.exit(0 if summary["grade"] == "A" else 1)
PY
    then
        echo "  (agent exit ${status}; log: ${report_dir}/run-${version}.log)"
        failed="${failed} ${version}"
    fi
done

if [ -n "${failed}" ]; then
    echo "conformance-agent: not grade A on${failed}" >&2
    exit 1
fi
