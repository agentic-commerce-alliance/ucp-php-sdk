#!/bin/sh
# Keeps one open issue per title in step with a Markdown report, for the spec-drift workflow.
#
# The description is the one place to read: the full current report, headed by what changed
# since the previous one and a link to the latest notification. Comments exist only to notify,
# because editing a description notifies nobody -- the drift issue sat open from October that way.
#
#   - report non-empty, no open issue:   open one (opening notifies watchers)
#   - new items in the report:           post one short notification comment, delete the older
#                                        ones, update the description
#   - items gone or details changed:     update the description only; nothing to act on
#   - report unchanged:                  do nothing
#   - report empty or missing:           close the open issue, if any
#
# Items are the summary lines (`1. ...`) and bullet entries (`- **...`), without numbering, so a
# renumbered list is not a change.
#
# SPEC_DRIFT_NOTIFY, when set (the workflow reads it from the repository variable of the same
# name), is put in front of every notification, e.g. "@some-team" or "@a @b", so that it reaches
# people who do not watch the repository.
#
# Usage: GH_TOKEN=… scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>
set -eu

title="${1:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
report="${2:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
close_comment="${3:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
mention="${SPEC_DRIFT_NOTIFY:-}"
repo="${GITHUB_REPOSITORY:-$(gh repo view --json nameWithOwner --jq .nameWithOwner)}"

# Marks the notification comments this script owns, so it deletes only its own, and separates
# the change header from the report in the description.
notification_marker='<!-- spec-drift-notification -->'
report_marker='<!-- spec-drift-report -->'

summary() {
  if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    echo "$1" >> "${GITHUB_STEP_SUMMARY}"
  fi
  echo "$1"
}

items() {
  sed -n -e 's/^[0-9][0-9]*\. //p' -e 's/^- \(\*\*.*\)$/\1/p' | sort -u
}

# Listed rather than searched: the search index lags, and a lagging lookup opens a duplicate.
existing="$(gh issue list -R "${repo}" --state open --limit 200 --json number,title \
  --jq ".[] | select(.title == \"${title}\") | .number" | head -1)"

if [ ! -s "${report}" ]; then
  if [ -n "${existing}" ]; then
    gh issue close "${existing}" -R "${repo}" --comment "${close_comment}"
    summary "Closed issue #${existing} (${title})."
  fi
  exit 0
fi

work="$(mktemp -d)"
trap 'rm -rf "${work}"' EXIT

if [ -z "${existing}" ]; then
  { printf '%s\n\n' "${report_marker}"; cat "${report}"; } > "${work}/body"
  url="$(gh issue create -R "${repo}" --title "${title}" --body-file "${work}/body")"
  summary "Opened ${url} (${title})."
  if [ -n "${mention}" ]; then
    gh issue comment "${url}" --body "${notification_marker}
${mention} this issue was just opened; the description has the report."
  fi
  exit 0
fi

# The previous report is what follows the marker; a description written before the marker
# existed is a report in full.
gh issue view "${existing}" -R "${repo}" --json body --jq .body > "${work}/current"
if grep -qF "${report_marker}" "${work}/current"; then
  sed "1,/${report_marker}/d" "${work}/current" > "${work}/previous"
else
  cp "${work}/current" "${work}/previous"
fi

# Leading blank lines dropped on both sides, and command substitution drops trailing ones.
if [ "$(sed '/./,$!d' "${work}/previous")" = "$(sed '/./,$!d' "${report}")" ]; then
  summary "Issue #${existing} (${title}) is unchanged."
  exit 0
fi

items < "${work}/previous" > "${work}/old-items"
items < "${report}" > "${work}/new-items"
added="$(comm -13 "${work}/old-items" "${work}/new-items")"
removed="$(comm -23 "${work}/old-items" "${work}/new-items")"

notifications() {
  gh api --paginate "repos/${repo}/issues/${existing}/comments" \
    --jq ".[] | select(.body | contains(\"${notification_marker}\")) | $1"
}

# Only something new is worth a notification. Older notifications are deleted first, so the
# thread holds one: the latest, which the description links to.
if [ -n "${added}" ]; then
  for id in $(notifications .id); do
    gh api -X DELETE "repos/${repo}/issues/comments/${id}" > /dev/null
  done
  {
    printf '%s\n' "${notification_marker}"
    if [ -n "${mention}" ]; then
      printf '%s ' "${mention}"
    fi
    printf '**New in this report** (%s); the description has the details:\n\n' "$(date -u +%Y-%m-%d)"
    printf '%s\n' "${added}" | sed 's/^/- /'
  } > "${work}/comment"
  gh issue comment "${existing}" -R "${repo}" --body-file "${work}/comment" > /dev/null
fi

latest="$(notifications .html_url | tail -1)"

{
  printf '> **Changed since the previous report** (%s)' "$(date -u +%Y-%m-%d)"
  if [ -n "${latest}" ]; then
    printf ' · [latest notification](%s)' "${latest}"
  fi
  printf '\n'
  if [ -n "${added}" ]; then
    printf '%s\n' "${added}" | sed 's/^/> - New: /'
  fi
  if [ -n "${removed}" ]; then
    printf '%s\n' "${removed}" | sed 's/^/> - No longer reported: /'
  fi
  if [ -z "${added}" ] && [ -z "${removed}" ]; then
    printf '> - Same items; only details changed (counts, dates or links).\n'
  fi
  printf '\n%s\n\n' "${report_marker}"
  cat "${report}"
} > "${work}/body"
gh issue edit "${existing}" -R "${repo}" --body-file "${work}/body" > /dev/null

if [ -n "${added}" ]; then
  summary "Updated issue #${existing} (${title}) and notified about new items."
else
  summary "Updated issue #${existing} (${title})."
fi
