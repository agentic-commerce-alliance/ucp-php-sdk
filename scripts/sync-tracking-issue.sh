#!/bin/sh
# Keeps one open issue per title in step with a Markdown report, for the spec-drift workflow.
#
#   - report non-empty, no open issue:  open one
#   - report differs from the issue:    replace the body AND comment with what changed
#   - report unchanged:                 do nothing
#   - report empty or missing:          close the open issue, if any
#
# The comment is the point. Editing an issue body notifies nobody, and the drift issue sat
# open from October without a single notification after the first: a report that only edits
# itself is a report nobody reads. One comment per real change -- not per run -- keeps the
# notification rare enough to mean something.
#
# SPEC_DRIFT_NOTIFY, when set (the workflow reads it from the repository variable of the same
# name), is put in front of every comment, e.g. "@some-team" or "@a @b", so that a change
# reaches people who do not watch the repository.
#
# Usage: GH_TOKEN=… scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>
set -eu

title="${1:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
report="${2:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
close_comment="${3:?usage: scripts/sync-tracking-issue.sh <title> <report-file> <close-comment>}"
mention="${SPEC_DRIFT_NOTIFY:-}"

# Listed rather than searched: the search index lags, and a lagging lookup opens a duplicate.
existing="$(gh issue list --state open --limit 200 --json number,title \
  --jq ".[] | select(.title == \"${title}\") | .number" | head -1)"

summary() {
  if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    echo "$1" >> "${GITHUB_STEP_SUMMARY}"
  fi
  echo "$1"
}

if [ ! -s "${report}" ]; then
  if [ -n "${existing}" ]; then
    gh issue close "${existing}" --comment "${close_comment}"
    summary "Closed issue #${existing} (${title})."
  fi
  exit 0
fi

comment_file="$(mktemp)"
trap 'rm -f "${comment_file}"' EXIT

if [ -z "${existing}" ]; then
  url="$(gh issue create --title "${title}" --body-file "${report}")"
  summary "Opened ${url} (${title})."
  if [ -n "${mention}" ]; then
    gh issue comment "${url}" --body "${mention} this issue was just opened, see the description above."
  fi
  exit 0
fi

# Command substitution strips trailing newlines on both sides, which GitHub may also do.
current="$(gh issue view "${existing}" --json body --jq .body)"
if [ "${current}" = "$(cat "${report}")" ]; then
  summary "Issue #${existing} (${title}) is unchanged."
  exit 0
fi

# The comment says what changed, not the whole report again: two near-identical copies of a long
# report are hard to tell apart, and the description already holds the full text. Items are the
# summary lines (`1. ...`) and bullet entries (`- **...`), without numbering, so a renumbered list
# is not a change.
items() {
  sed -n -e 's/^[0-9][0-9]*\. //p' -e 's/^- \(\*\*.*\)$/\1/p' | sort -u
}
old_items="$(mktemp)"
new_items="$(mktemp)"
trap 'rm -f "${comment_file}" "${old_items}" "${new_items}"' EXIT
printf '%s\n' "${current}" | items > "${old_items}"
items < "${report}" > "${new_items}"
added="$(comm -13 "${old_items}" "${new_items}")"
removed="$(comm -23 "${old_items}" "${new_items}")"

gh issue edit "${existing}" --body-file "${report}"
{
  if [ -n "${mention}" ]; then
    printf '%s ' "${mention}"
  fi
  printf '**The report changed.** The description above has the full, current report.\n'
  if [ -n "${added}" ]; then
    printf '\n**New:**\n\n'
    printf '%s\n' "${added}" | sed 's/^/- /'
  fi
  if [ -n "${removed}" ]; then
    printf '\n**No longer reported:**\n\n'
    printf '%s\n' "${removed}" | sed 's/^/- /'
  fi
  if [ -z "${added}" ] && [ -z "${removed}" ]; then
    printf '\nThe items are the same; only their details changed (for example counts, dates or links).\n'
  fi
} > "${comment_file}"
gh issue comment "${existing}" --body-file "${comment_file}"
summary "Updated issue #${existing} (${title}) and commented."
