<?php

declare(strict_types=1);

/**
 * Notices that upstream moved, which nothing else in this repository does.
 *
 * The `2026-08-25` release sat unnoticed for weeks. Every gate here answers "is this repository
 * self-consistent", and the answer stayed yes the whole time -- the tests passed against the pinned
 * schemas, and the protocol had moved on without us. This is the check
 * whose question is about the outside world.
 *
 * Three independent things can drift, and they need different answers:
 *
 *   1. Upstream published something we have not pinned: a new version, or a revision tag of one
 *      we serve. Someone decides whether to adopt it.
 *   2. Our pinned copy is no longer what upstream holds at the commit we recorded for it in
 *      `pinned-sources.json`: the copy was edited by hand, or the commit is gone because the
 *      branch was rewritten. Nobody decided that, and the copy no longer is what it claims to be.
 *   3. Upstream amended a version we serve after we pinned it. Each version has a
 *      `release/<version>` branch, upstream backports onto it and amends the published version in
 *      place, without a new tag: the `ask` capability reached `release/2026-08-25` on 2026-11-02
 *      while `v2026-08-25` stayed where it was. Nothing here noticed while we pinned tags, which
 *      is why the pin is now a commit on that branch, and new commits on it are drift.
 *
 * The second and third are the quiet ones, which is why they are checked rather than assumed.
 *
 * With `--preview=<file>` it also writes what upstream `main` carries beyond the newest version
 * we serve, so the next release is visible while it is being written rather than once it is
 * tagged. That is never drift and never changes the exit code: `main` is ahead nearly always.
 *
 * Three upstreams are tracked: the specification itself, and the two tools this repository pins
 * to judge itself against it -- the schema validator and the conformance agent. A tool that moved
 * on is drift as much as a protocol release is, because a pinned oracle that upstream has since
 * corrected keeps grading us by the old answer.
 *
 * The report is written for whoever opens the issue, not for whoever wrote this script: every
 * item says what happened, why it matters and what to do, and links to the release notes or
 * commits behind it. Upstream pull requests are not linked, only commits: this repository is
 * public, and a link to a pull request would add a timeline entry to it on every report change.
 */
const REPO_UCP = 'Universal-Commerce-Protocol/ucp';
const REPO_SCHEMA = 'Universal-Commerce-Protocol/ucp-schema';
const REPO_AGENT = 'shopware/ucp-conformance-agent';

/**
 * Pin file => [repository, name, why it matters, what to do]. A pin is either a commit SHA (as
 * with the conformance agent) or a release tag.
 */
const PINS = [
    '.ucp-schema-version' => [
        REPO_SCHEMA,
        'the `ucp-schema` tool',
        'It compiles the UCP schemas that the SDK validates every request and response against. A newer release can fix validation bugs or understand spec features the pinned one does not.',
        'Bump `.ucp-schema-version`, recompile with `scripts/compile-ucp-schemas.sh`, and merge once `scripts/validate-golden-fixtures.sh` passes.',
    ],
    '.conformance-agent-version' => [
        REPO_AGENT,
        'the conformance agent',
        'It is the external test that grades this SDK against the published spec in CI. A fix there can change our grade, or catch a defect the pinned version lets through.',
        'Read *External Validation* in `AGENTS.md` and `docs/conformance.md`, bump `.conformance-agent-version`, and re-run the agent before merging.',
    ],
];

/**
 * The `source/` subdirectories `scripts/sync-ucp-schemas.sh` mirrors. Keep the two in step: a
 * directory upstream adds outside this list is reported, because sync would silently drop it.
 */
const MIRRORED_SOURCE_DIRECTORIES = ['schemas', 'services', 'handlers', 'discovery'];

$root = dirname(__DIR__);
$previewFile = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--preview=')) {
        $previewFile = substr($argument, strlen('--preview='));
    }
}

/** @var list<array{title: string, body: string}> $findings */
$findings = [];
// Facts worth printing that are not drift, such as an upstream nothing pins yet. They never
// change the exit code: a check that is red for a missing pin file is red for a decision, not
// for anything upstream did.
$notes = [];

$findings = array_merge($findings, checkProtocolReleases($root));
foreach (PINS as $pinFile => [$repository, $name, $why, $todo]) {
    $findings = array_merge($findings, checkPin($root, $pinFile, $repository, $name, $why, $todo, $notes));
}
$findings = array_merge($findings, checkPinnedTreesMatchTheirCommits($root));
$findings = array_merge($findings, checkReleaseBranches($root, $notes));

if ($previewFile !== null) {
    file_put_contents($previewFile, upcomingChanges($root));
}

if ($findings === []) {
    echo "No spec drift detected.\n";
    printNotes($notes);
    exit(0);
}

// Written to stdout as Markdown so the workflow can put it straight into an issue body. The
// exit code is what makes it visible; the text is what makes it actionable.
echo "## Upstream UCP changed and this SDK has not caught up yet\n\n";
echo sprintf(
    "**What is this issue?** Every Monday the `spec-drift` workflow compares what this SDK is built against with what upstream has published: the [UCP specification](https://github.com/%s), the [`ucp-schema` tool](https://github.com/%s) and the [conformance agent](https://github.com/%s). *Spec drift* means upstream has moved on and we have not followed yet. Each item says what changed, why it matters and what to do. The workflow comments here whenever the list changes and closes the issue once nothing differs.\n\n",
    REPO_UCP,
    REPO_SCHEMA,
    REPO_AGENT,
);
echo "**In short:**\n\n";
foreach ($findings as $index => $finding) {
    echo sprintf("%d. %s\n", $index + 1, $finding['title']);
}
foreach ($findings as $index => $finding) {
    echo sprintf("\n### %d. %s\n\n%s\n", $index + 1, $finding['title'], rtrim($finding['body']));
}
printNotes($notes);
echo "\n---\n\nGenerated by `tools/check-spec-drift.php` (`composer spec-drift` runs it locally). How each check works: *Noticing That Upstream Moved* in `docs/release-process.md`.\n";

exit(1);

/**
 * One report item. Every item answers the same three questions, so a reader never has to know
 * the script to know what to do.
 *
 * @param list<string> $links Markdown links
 *
 * @return array{title: string, body: string}
 */
function finding(string $title, string $what, string $why, string $todo, array $links = [], string $details = ''): array
{
    $body = sprintf("**What happened:** %s\n\n**Why it matters:** %s\n\n**What to do:** %s\n", $what, $why, $todo);
    if ($links !== []) {
        $body .= "\n**Links:** " . implode(' · ', $links) . "\n";
    }
    if ($details !== '') {
        $body .= "\n" . $details . "\n";
    }

    return ['title' => $title, 'body' => $body];
}

/**
 * For a lookup that failed: say so, because silence would read as "no drift".
 *
 * @return array{title: string, body: string}
 */
function unknown(string $title, string $what): array
{
    return finding(
        $title,
        $what,
        'This part of the check could not run, so drift there is unknown rather than absent.',
        'Re-run the workflow. If it keeps failing, check the GitHub API rate limit and whether the repository or branch was renamed.',
    );
}

/**
 * @return list<array{title: string, body: string}>
 */
function checkProtocolReleases(string $root): array
{
    $known = knownProtocolVersions($root);
    $releases = githubReleases(REPO_UCP);
    // Plain tags as well as releases: a backport can be tagged without a release page, and a
    // revision nobody wrote release notes for is still a revision.
    $tags = githubPlainTags(REPO_UCP);

    if ($releases === null || $tags === null) {
        return [unknown('Could not read UCP releases', sprintf('Reading the releases and tags of `%s` failed.', REPO_UCP))];
    }

    // Only versions *newer* than the newest we know are drift. A superseded release we never
    // pinned is not something anyone needs to act on, and reporting it would make this check
    // permanently red -- which is the state in which a check stops being read.
    $newest = max($known);
    $releasesByTag = [];
    foreach ($releases as $release) {
        $releasesByTag[$release['tag']] = $release;
    }

    $findings = [];
    $candidates = array_unique(array_merge(array_keys($releasesByTag), $tags));
    sort($candidates);

    foreach ($candidates as $tag) {
        // Release tags are `vYYYY-MM-DD`; anything else is not a protocol version. The format
        // sorts correctly as a string, which is why no date parsing is needed here. A suffix
        // (`v2026-08-25.1`, `v2026-08-25-patch1`) is a revision of that version: none exists
        // yet, and the day one does it must not be skipped as "not a version".
        if (preg_match('/^v(\d{4}-\d{2}-\d{2})([.+-][0-9A-Za-z.+-]+)?$/', $tag, $matches) !== 1) {
            continue;
        }

        $version = $matches[1];
        $isRevision = ($matches[2] ?? '') !== '';
        $release = $releasesByTag[$tag] ?? null;
        $links = [];
        if ($release !== null) {
            $links[] = sprintf('[Release notes](%s)', $release['url']);
        }

        if ($version > $newest) {
            $links[] = sprintf('[Everything that changed since %s](https://github.com/%s/compare/v%s...%s)', $newest, REPO_UCP, $newest, $tag);
            $findings[] = finding(
                sprintf('New UCP version **%s** released', $version),
                sprintf(
                    'Upstream released UCP `%s`%s. This SDK serves up to `%s`.%s',
                    $version,
                    $release !== null && $release['date'] !== '' ? ' on ' . $release['date'] : '',
                    $newest,
                    $release !== null ? releaseSummary($release['body']) : '',
                ),
                'Agents and platforms will start to speak the new version. Until the SDK has a protocol pack for it, businesses using the SDK can only offer the older versions, and new capabilities in it are unavailable to them.',
                sprintf(
                    'Plan the upgrade: read the release notes, mirror the schemas with `scripts/sync-ucp-schemas.sh %s`, and add a protocol pack. The last upgrade is written up in `docs/archive/ucp-2026-08-25-upgrade.md`; `docs/ucp-version-support-policy.md` says how versions are served side by side.',
                    $version,
                ),
                $links,
            );
        } elseif ($isRevision && in_array($version, $known, true)) {
            // Upstream's documented model amends a version in place without a tag, so a revision
            // tag would be a departure from it. Our pin is a commit on `release/<version>`, and
            // the comparison below shows whether the tag is still on that line.
            $pinnedCommit = pinnedSources($root)[$version]['commit'] ?? 'v' . $version;
            $links[] = sprintf('[What changed against our copy](https://github.com/%s/compare/%s...%s)', REPO_UCP, $pinnedCommit, $tag);
            $findings[] = finding(
                sprintf('UCP **%s** was revised as `%s`', $version, $tag),
                sprintf('Upstream tagged `%s`, a revision of version `%s`, which this SDK serves. Upstream usually amends a version in place on `release/%s` without a tag, so this is unusual.', $tag, $version, $version),
                'Our copy of the schemas for this version may be out of date: the revision can add fields, fix schema bugs or change what is required.',
                sprintf('Review the changes. If the tag is on `release/%1$s`, adopt it with `scripts/sync-ucp-schemas.sh %1$s` and recompile with `scripts/compile-ucp-schemas.sh`. If it is not, the sync script cannot follow it: decide with upstream which line is the published version first.', $version),
                $links,
            );
        }
    }

    return $findings;
}

/**
 * The first paragraph of upstream's release notes, quoted, so the report says what a release is
 * about without anyone opening it.
 */
function releaseSummary(string $body): string
{
    $paragraph = trim((string) preg_split('/\R\s*\R/', trim($body), 2)[0]);
    if ($paragraph === '' || str_starts_with($paragraph, '#')) {
        return '';
    }

    return "\n\n> " . str_replace("\n", "\n> ", $paragraph);
}

/**
 * @param list<string> $notes
 *
 * @return list<array{title: string, body: string}>
 */
function checkPin(string $root, string $pinFile, string $repository, string $name, string $why, string $todo, array &$notes): array
{
    if (! is_file($root . '/' . $pinFile)) {
        // Said out loud rather than skipped: silence here would read as "no drift" for an
        // upstream that is simply not being watched.
        $notes[] = sprintf('`%s` is not watched: there is no `%s` pin file yet.', $repository, $pinFile);

        return [];
    }

    $pinned = trim((string) file_get_contents($root . '/' . $pinFile));

    if (preg_match('/^[0-9a-f]{40}$/', $pinned) === 1) {
        return checkCommitPin($pinned, $pinFile, $repository, $name, $why, $todo);
    }

    return checkReleasePin($pinned, $pinFile, $repository, $name, $why, $todo);
}

/**
 * @return list<array{title: string, body: string}>
 */
function checkCommitPin(string $pinned, string $pinFile, string $repository, string $name, string $why, string $todo): array
{
    $head = githubDefaultBranchSha($repository);

    if ($head === null) {
        return [unknown(sprintf('Could not read %s', $name), sprintf('Reading the head commit of `%s` failed.', $repository))];
    }

    if ($head === $pinned) {
        return [];
    }

    // Not a failure in itself -- these move constantly and pinning is deliberate. It is
    // reported so the gap is a decision someone made rather than one that made itself.
    $comparison = githubApi(sprintf('https://api.github.com/repos/%s/compare/%s...%s', $repository, $pinned, $head));
    $count = is_array($comparison) && is_int($comparison['ahead_by'] ?? null) ? $comparison['ahead_by'] : null;
    $changes = is_array($comparison) ? changeList($comparison, static fn (string $title): bool => true) : '';

    return [finding(
        sprintf('Newer version of %s available', $name),
        sprintf(
            'We pin commit `%s` in `%s`; upstream is at `%s`%s.',
            substr($pinned, 0, 12),
            $pinFile,
            substr($head, 0, 12),
            $count !== null ? sprintf(', %d commit(s) ahead', $count) : '',
        ),
        $why,
        $todo,
        [sprintf('[Changes since our pin](https://github.com/%s/compare/%s...%s)', $repository, substr($pinned, 0, 12), substr($head, 0, 12))],
        $changes === '' ? '' : details('Commits since our pin', $changes),
    )];
}

/**
 * Two questions, as for the protocol: is there a newer release, and does the pinned one still
 * exist? A deleted release leaves every job that downloads it failing for a reason that looks
 * like a network error.
 *
 * @return list<array{title: string, body: string}>
 */
function checkReleasePin(string $pinned, string $pinFile, string $repository, string $name, string $why, string $todo): array
{
    $releases = githubReleases($repository);

    if ($releases === null) {
        return [unknown(sprintf('Could not read releases of %s', $name), sprintf('Reading the releases of `%s` failed.', $repository))];
    }

    $tags = array_column($releases, 'tag');
    if (! in_array($pinned, $tags, true)) {
        return [finding(
            sprintf('The pinned release of %s no longer exists', $name),
            sprintf('`%s` pins `%s`, but `%s` has no such release any more.', $pinFile, $pinned, $repository),
            'Every CI job that downloads the pinned release will fail, with an error that looks like a network problem.',
            $todo,
            [sprintf('[Releases](https://github.com/%s/releases)', $repository)],
        )];
    }

    $newer = array_values(array_filter(
        $releases,
        static fn (array $release): bool => preg_match('/^v?\d+(\.\d+)*$/', $release['tag']) === 1
            && version_compare(ltrim($release['tag'], 'v'), ltrim($pinned, 'v'), '>'),
    ));

    if ($newer === []) {
        return [];
    }

    usort($newer, static fn (array $a, array $b): int => version_compare(ltrim($a['tag'], 'v'), ltrim($b['tag'], 'v')));

    return [finding(
        sprintf('New release of %s: %s', $name, implode(', ', array_map(static fn (array $r): string => '`' . $r['tag'] . '`', $newer))),
        sprintf('We pin `%s` in `%s`. Upstream has released %s since.', $pinned, $pinFile, implode(', ', array_map(
            static fn (array $r): string => sprintf('`%s`%s', $r['tag'], $r['date'] !== '' ? ' (' . $r['date'] . ')' : ''),
            $newer,
        ))),
        $why,
        $todo,
        array_map(static fn (array $r): string => sprintf('[Release notes %s](%s)', $r['tag'], $r['url']), $newer),
    )];
}

/**
 * @param list<string> $notes
 */
function printNotes(array $notes): void
{
    if ($notes === []) {
        return;
    }

    echo "\n### Good to know (no action needed)\n\n";
    foreach ($notes as $note) {
        echo '- ' . $note . "\n";
    }
}

/**
 * The check nothing else performs: is the pinned copy still what upstream holds at its commit?
 *
 * `pinned/<version>` is the single source of truth for every schema the SDK reads, and
 * `scripts/sync-ucp-schemas.sh` writes it as a byte-for-byte copy of the `source/` tree at the
 * commit it records in `pinned-sources.json`. Nothing in CI looks upstream except this check, so a
 * hand edit, or a force-push that dropped the commit, would otherwise leave every gate green while
 * the pinned copy describes a specification that exists nowhere else.
 *
 * @return list<array{title: string, body: string}>
 */
function checkPinnedTreesMatchTheirCommits(string $root): array
{
    $findings = [];
    $sources = pinnedSources($root);

    foreach (pinnedVersions($root) as $version) {
        $directory = $root . '/packages/core/resources/schema/pinned/' . $version;
        $source = $sources[$version] ?? null;

        if ($source === null) {
            $findings[] = finding(
                sprintf('Our copy of UCP **%s** has no recorded source', $version),
                sprintf('`packages/core/resources/schema/pinned-sources.json` names no upstream commit for `pinned/%s`.', $version),
                'Without the commit, nobody can tell which upstream state the copy is, or whether it is still that state.',
                sprintf('Re-run `scripts/sync-ucp-schemas.sh %s` and recompile with `scripts/compile-ucp-schemas.sh`; the sync script records the commit.', $version),
            );

            continue;
        }

        $checkout = sys_get_temp_dir() . '/ucp-spec-drift-' . $version;
        run(sprintf('rm -rf %s', escapeshellarg($checkout)));
        // GitHub serves any reachable commit by SHA, so a shallow fetch of exactly the pinned
        // commit is enough; a clone of the branch would fetch its whole history for nothing.
        $fetched = run(sprintf(
            'git init --quiet %1$s && git -C %1$s fetch --quiet --depth 1 https://github.com/%2$s.git %3$s && git -c advice.detachedHead=false -C %1$s checkout --quiet FETCH_HEAD',
            escapeshellarg($checkout),
            REPO_UCP,
            escapeshellarg($source['commit']),
        ));
        $commitLink = sprintf('[Commit %s](https://github.com/%s/tree/%s/source)', substr($source['commit'], 0, 10), REPO_UCP, $source['commit']);

        if (! $fetched) {
            $findings[] = finding(
                sprintf('The upstream commit of our UCP **%s** copy cannot be fetched', $version),
                sprintf('Fetching commit `%s` of `%s` failed; `%s` may have been rewritten so that the commit is no longer reachable.', $source['commit'], REPO_UCP, $source['branch']),
                'The SDK serves this version from a copy of that commit. Without it, nobody can tell whether the copy still describes the published spec.',
                sprintf('Check `%1$s` upstream. If it was rewritten, re-run `scripts/sync-ucp-schemas.sh %2$s`, recompile with `scripts/compile-ucp-schemas.sh` and review the schema diff.', $source['branch'], $version),
                [sprintf('[%s](https://github.com/%s/commits/%s)', $source['branch'], REPO_UCP, $source['branch'])],
            );
            run(sprintf('rm -rf %s', escapeshellarg($checkout)));

            continue;
        }

        $upstream = $checkout . '/source';
        if (! is_dir($upstream)) {
            $findings[] = finding(
                sprintf('The upstream commit of our UCP **%s** copy has no `source/` folder', $version),
                sprintf('Commit `%s` has no `source/` folder.', $source['commit']),
                'The sync script reads the schemas from that folder, so the recorded commit cannot be what the copy was made from.',
                'Find where the schemas live and update `scripts/sync-ucp-schemas.sh`, `pinned-sources.json` and this check.',
                [$commitLink],
            );
            run(sprintf('rm -rf %s', escapeshellarg($checkout)));

            continue;
        }

        $differences = pinnedDifferences($directory, $upstream);
        if ($differences !== []) {
            $findings[] = finding(
                sprintf('Our copy of UCP **%s** differs from its upstream commit', $version),
                sprintf('%d file(s) in `packages/core/resources/schema/pinned/%s` differ from commit `%s` on `%s`: the copy was edited by hand, or synced without recording the commit.', count($differences), $version, $source['commit'], $source['branch']),
                'The copy is supposed to be identical to that commit. If it is not, the SDK validates against a spec that does not exist in that form anywhere else, and every other check still passes.',
                sprintf('Look at the differences. Re-run `scripts/sync-ucp-schemas.sh %s %s` to restore the copy, or without the commit to move to the head of the branch, and recompile with `scripts/compile-ucp-schemas.sh`.', $version, $source['commit']),
                [$commitLink],
                details('Files that differ', '- ' . implode("\n- ", $differences)),
            );
        }

        run(sprintf('rm -rf %s', escapeshellarg($checkout)));
    }

    return $findings;
}

/**
 * The quiet third kind of drift: a version we serve was amended upstream after we pinned it.
 *
 * Upstream keeps `release/<version>`, backports onto it and amends the published version in
 * place, without a new tag. Commits after our pinned one are reported as drift when they touch
 * `source/`, the part this SDK mirrors; commits that only touch documentation or tooling are a
 * note.
 *
 * @param list<string> $notes
 *
 * @return list<array{title: string, body: string}>
 */
function checkReleaseBranches(string $root, array &$notes): array
{
    $findings = [];
    $sources = pinnedSources($root);

    foreach (pinnedVersions($root) as $version) {
        $source = $sources[$version] ?? null;
        if ($source === null) {
            // checkPinnedTreesMatchTheirCommits() reports the missing record.
            continue;
        }

        $branch = $source['branch'];
        $comparison = githubApi(sprintf(
            'https://api.github.com/repos/%s/compare/%s...%s',
            REPO_UCP,
            rawurlencode($source['commit']),
            rawurlencode($branch),
        ));

        if (! is_array($comparison) || ! is_int($comparison['ahead_by'] ?? null)) {
            // A missing branch or commit answers 404 with a message; anything else is unknown, not
            // clean. An unknown commit is reported by checkPinnedTreesMatchTheirCommits().
            if (is_array($comparison) && ($comparison['message'] ?? null) === 'Not Found') {
                $branchPayload = githubApi(sprintf('https://api.github.com/repos/%s/branches/%s', REPO_UCP, rawurlencode($branch)));
                if (is_array($branchPayload) && ($branchPayload['message'] ?? null) === 'Not Found') {
                    $findings[] = finding(
                        sprintf('UCP **%s**: `%s` is gone upstream', $version, $branch),
                        sprintf('Our copy of UCP `%s` follows `%s`, and upstream no longer has that branch.', $version, $branch),
                        'Amendments to this version cannot be watched any more, and `scripts/sync-ucp-schemas.sh` cannot sync it.',
                        'Find out from upstream where this version is maintained now, and update `scripts/sync-ucp-schemas.sh` and this check.',
                        [sprintf('[Branches](https://github.com/%s/branches)', REPO_UCP)],
                    );
                }

                continue;
            }

            $findings[] = unknown(sprintf('Could not check UCP %s for amendments', $version), sprintf('Comparing commit `%s` with `%s` failed.', $source['commit'], $branch));

            continue;
        }

        $compare = sprintf('https://github.com/%s/compare/%s...%s', REPO_UCP, $source['commit'], $branch);

        // A pinned commit the branch no longer contains means upstream rewrote it. The sync
        // script only accepts commits on the branch, so that pin cannot be reproduced any more.
        if (is_int($comparison['behind_by'] ?? null) && $comparison['behind_by'] > 0) {
            $findings[] = finding(
                sprintf('UCP **%s**: our pinned commit is no longer on `%s`', $version, $branch),
                sprintf('Commit `%s`, which our copy was made from, is not an ancestor of `%s` any more: upstream rewrote the branch.', $source['commit'], $branch),
                'What upstream now publishes as this version may differ from our copy in ways no commit list shows.',
                sprintf('Re-run `scripts/sync-ucp-schemas.sh %s`, recompile with `scripts/compile-ucp-schemas.sh` and review the schema diff before merging.', $version),
                [sprintf('[Compare](%s)', $compare)],
            );

            continue;
        }

        if ($comparison['ahead_by'] === 0) {
            continue;
        }

        $files = sourceFileChanges($comparison);

        if ($files === []) {
            $notes[] = sprintf(
                'UCP `%s` has %d commit(s) on `%s` after our pinned one, none of them in the schemas ([compare](%s)).',
                $version,
                $comparison['ahead_by'],
                $branch,
                $compare,
            );

            continue;
        }

        $findings[] = finding(
            sprintf('UCP **%s** was amended upstream', $version),
            sprintf(
                "Upstream added %d commit(s) to `%s` after the commit our copy was made from, changing %d schema file(s). Upstream amends a published version in place, so these changes are now part of UCP `%s` as served on ucp.dev, without a new release or tag:\n\n%s",
                $comparison['ahead_by'],
                $branch,
                count($files),
                $version,
                changeList($comparison, static fn (string $title): bool => true),
            ),
            'The specification of a version this SDK serves has changed, and nothing announces it: there is no release, and our copy still matches its pinned commit, so every other check stays green.',
            sprintf('Review the changes, then sync them with `scripts/sync-ucp-schemas.sh %s`, recompile with `scripts/compile-ucp-schemas.sh`, and run the golden fixtures, the tests and the conformance agent. Note runtime-visible schema changes in `CHANGELOG.md`.', $version),
            [sprintf('[What changed on %s](%s)', $branch, $compare)],
            details('Schema files changed', '- ' . implode("\n- ", $files)),
        );
    }

    return $findings;
}

/**
 * What upstream `main` carries beyond the newest version this SDK serves, as Markdown, or an
 * empty string when `main` has nothing new under `source/`.
 */
function upcomingChanges(string $root): string
{
    $newest = max(knownProtocolVersions($root));
    $repository = githubApi(sprintf('https://api.github.com/repos/%s', REPO_UCP));
    $branch = is_array($repository) && is_string($repository['default_branch'] ?? null) ? $repository['default_branch'] : 'main';
    // Our copy of the newest version: the pinned commit, or the release tag while none is recorded.
    $base = pinnedSources($root)[$newest]['commit'] ?? 'v' . $newest;
    $compare = sprintf('https://github.com/%s/compare/%s...%s', REPO_UCP, $base, $branch);

    $comparison = githubApi(sprintf(
        'https://api.github.com/repos/%s/compare/%s...%s',
        REPO_UCP,
        rawurlencode($base),
        rawurlencode($branch),
    ));

    if (! is_array($comparison) || ! is_int($comparison['ahead_by'] ?? null)) {
        return sprintf("## What the next UCP release will bring\n\nComparing our copy of `%s` (`%s`) with upstream `%s` failed, so what is coming is unknown rather than nothing. Re-run the `spec-drift` workflow.\n", $newest, $base, $branch);
    }

    // The pinned commit sits on `release/<version>`, which diverged from `main` and took
    // backports. A GitHub comparison counts from the common ancestor, so it would list every
    // backport as upcoming although it already shipped: the media variants (#690, backported as
    // #941) did. The files are therefore compared by content against our pinned copy, and commits
    // whose pull request was backported up to the pinned commit are left out.
    $files = mainDifferences($root . '/packages/core/resources/schema/pinned/' . $newest, $branch);
    if ($files === null) {
        return sprintf("## What the next UCP release will bring\n\nCloning upstream `%s` failed, so what is coming is unknown rather than nothing. Re-run the `spec-drift` workflow.\n", $branch);
    }
    if ($files === []) {
        return '';
    }

    $backported = backportedPullRequests($branch, $base);
    $notBackported = static fn (string $title): bool => ! in_array(pullRequestNumber($title), $backported, true);
    $skipped = count(array_filter(
        is_array($comparison['commits'] ?? null) ? $comparison['commits'] : [],
        static fn (mixed $commit): bool => is_array($commit) && is_string($commit['commit']['message'] ?? null)
            && ! $notBackported((string) strtok($commit['commit']['message'], "\n")),
    ));

    $groups = [
        'Breaking changes' => static fn (string $title): bool => $notBackported($title) && commitKind($title) === 'breaking',
        'New features' => static fn (string $title): bool => $notBackported($title) && commitKind($title) === 'feat',
        'Fixes' => static fn (string $title): bool => $notBackported($title) && commitKind($title) === 'fix',
    ];

    $out = "## What the next UCP release will bring\n\n";
    $out .= sprintf(
        "**What is this issue?** A preview, refreshed every Monday by the `spec-drift` workflow. It lists what upstream has merged into the UCP specification since `%s`, the newest version this SDK serves. **None of it is released yet**, so nothing here needs a fix now. It is meant for planning: what the SDK will need once the next release is out. When it is, the *Upstream spec drift* issue reports it.\n\n",
        $newest,
    );

    $milestone = nextMilestone();
    $out .= sprintf(
        "**Status:** %d commit(s) merged upstream, %d schema file(s) differ from our copy of `%s`.%s%s\n\n",
        $comparison['ahead_by'],
        count($files),
        $newest,
        $skipped > 0 ? sprintf(' %d of the commits are left out below because they were backported into `%s` and are already released.', $skipped, $newest) : '',
        $milestone !== null ? ' ' . $milestone : '',
    );

    foreach ($groups as $heading => $keep) {
        $list = changeList($comparison, $keep);
        if ($list === '') {
            continue;
        }

        // Fixes are many and rarely change what the SDK has to do; open on demand.
        $out .= $heading === 'Fixes'
            ? sprintf("### %s\n\n%s\n\n", $heading, details(sprintf('%d fix(es)', substr_count($list, "\n") + 1), $list))
            : sprintf("### %s\n\n%s\n\n", $heading, $list);
    }

    $out .= sprintf("**Links:** [Everything that changed since %s](%s) · [Upstream releases](https://github.com/%s/releases)\n\n", $newest, $compare, REPO_UCP);
    $out .= details('Schema files changed', '- ' . implode("\n- ", $files)) . "\n";

    if (count($comparison['commits'] ?? []) < $comparison['ahead_by']) {
        $out .= "\nGitHub returns a limited number of commits per comparison, so these lists are incomplete; the comparison link has the rest.\n";
    }

    $out .= "\n---\n\nGenerated by `tools/check-spec-drift.php --preview`. Closes itself when upstream has nothing new in the schemas beyond the newest version this SDK serves.\n";

    return $out;
}

function nextMilestone(): ?string
{
    $milestones = githubApi(sprintf('https://api.github.com/repos/%s/milestones?state=open&sort=due_on&direction=asc', REPO_UCP));
    if (! is_array($milestones)) {
        return null;
    }

    foreach ($milestones as $milestone) {
        if (! is_array($milestone) || ! is_string($milestone['title'] ?? null) || ! is_string($milestone['html_url'] ?? null)) {
            continue;
        }

        $due = is_string($milestone['due_on'] ?? null) ? 'due ' . substr($milestone['due_on'], 0, 10) : 'no due date';
        $open = (int) ($milestone['open_issues'] ?? 0);
        $closed = (int) ($milestone['closed_issues'] ?? 0);

        return sprintf(
            'Next upstream milestone: [%s](%s), %s, %d of %d issue(s) done.',
            $milestone['title'],
            $milestone['html_url'],
            $due,
            $closed,
            $open + $closed,
        );
    }

    return null;
}

/**
 * How upstream `$branch` differs from our pinned copy, by content, or null when it cannot be
 * cloned.
 *
 * @return list<string>|null
 */
function mainDifferences(string $pinned, string $branch): ?array
{
    $checkout = sys_get_temp_dir() . '/ucp-spec-drift-' . preg_replace('/[^A-Za-z0-9.-]/', '-', $branch);
    run(sprintf('rm -rf %s', escapeshellarg($checkout)));

    if (! run(sprintf('git clone --quiet --depth 1 --branch %s https://github.com/%s.git %s', escapeshellarg($branch), REPO_UCP, escapeshellarg($checkout)))) {
        return null;
    }

    $differences = is_dir($checkout . '/source') ? pinnedDifferences($pinned, $checkout . '/source') : ['`source/`: gone upstream'];
    run(sprintf('rm -rf %s', escapeshellarg($checkout)));

    return $differences;
}

/**
 * Pull request numbers `$pinned`, our pinned commit on a release branch, carries as backports. Upstream names a cherry-pick after
 * the original with the backport's number appended (`... (#690) (#941)`), and a whole-PR
 * backport `backport #823 to release/...`. A partial one (`backport ... from #780`) is not
 * counted, because the rest of that pull request is still unreleased.
 *
 * @return list<int>
 */
function backportedPullRequests(string $branch, string $pinned): array
{
    $comparison = githubApi(sprintf('https://api.github.com/repos/%s/compare/%s...%s', REPO_UCP, rawurlencode($branch), rawurlencode($pinned)));
    $numbers = [];

    foreach (is_array($comparison) && is_array($comparison['commits'] ?? null) ? $comparison['commits'] : [] as $commit) {
        $title = is_array($commit) && is_string($commit['commit']['message'] ?? null) ? (string) strtok($commit['commit']['message'], "\n") : '';
        if (preg_match('/\(#(\d+)\)\s*\(#\d+\)\s*$/', $title, $matches) === 1 || preg_match('/backport #(\d+)\b/i', $title, $matches) === 1) {
            $numbers[] = (int) $matches[1];
        }
    }

    return $numbers;
}

/**
 * The pull request a `main` commit title names, `... (#1234)`, or null.
 */
function pullRequestNumber(string $title): ?int
{
    return preg_match('/\(#(\d+)\)/', $title, $matches) === 1 ? (int) $matches[1] : null;
}

/**
 * Changed files under `source/` in a GitHub compare payload, as Markdown list item text.
 *
 * @param array<mixed> $comparison
 *
 * @return list<string>
 */
function sourceFileChanges(array $comparison): array
{
    $files = [];

    foreach ($comparison['files'] ?? [] as $file) {
        if (! is_array($file) || ! is_string($file['filename'] ?? null) || ! str_starts_with($file['filename'], 'source/')) {
            continue;
        }

        $files[] = sprintf('%s `%s`', is_string($file['status'] ?? null) ? $file['status'] : 'changed', $file['filename']);
    }

    sort($files);

    // GitHub stops listing files at 300. Said, so a long list is not read as the whole of it.
    if (count($comparison['files'] ?? []) >= 300) {
        $files[] = '(GitHub lists at most 300 files per comparison; there may be more.)';
    }

    return $files;
}

/**
 * `breaking`, `feat`, `fix` or `other`, from a conventional-commit title.
 */
function commitKind(string $title): string
{
    if (preg_match('/^[a-z]+(\([^)]*\))?!:/i', $title) === 1 || str_contains($title, 'BREAKING')) {
        return 'breaking';
    }

    if (preg_match('/^(feat|fix)(\([^)]*\))?:/i', $title, $matches) === 1) {
        return strtolower($matches[1]);
    }

    return 'other';
}

/**
 * Commit titles in a GitHub compare payload as a readable Markdown list, each linking to its
 * commit, where GitHub shows the pull request and the full change.
 *
 * The conventional-commit prefix becomes a plain label and the trailing `(#1234)` references are
 * dropped: a bare `#1234` here would link to this repository's issue 1234.
 *
 * @param array<mixed> $comparison
 * @param callable(string): bool $keep
 */
function changeList(array $comparison, callable $keep): string
{
    $labels = ['breaking' => 'Breaking', 'feat' => 'Feature', 'fix' => 'Fix', 'other' => 'Change'];
    $lines = [];

    foreach ($comparison['commits'] ?? [] as $commit) {
        if (! is_array($commit) || ! is_string($commit['html_url'] ?? null) || ! is_string($commit['commit']['message'] ?? null)) {
            continue;
        }

        $title = strtok($commit['commit']['message'], "\n");
        if (! is_string($title) || ! $keep($title)) {
            continue;
        }

        $kind = commitKind($title);
        $area = preg_match('/^[a-z]+\(([^)]*)\)/i', $title, $matches) === 1 ? $matches[1] : '';
        $text = trim((string) preg_replace(['/^[a-z]+(\([^)]*\))?!?:\s*/i', '/\s*\(#\d+\)/'], '', $title));
        $date = is_string($commit['commit']['committer']['date'] ?? null) ? substr($commit['commit']['committer']['date'], 0, 10) : '';

        $lines[] = sprintf(
            '- **%s**%s: %s ([details](%s)%s)',
            $labels[$kind],
            $area !== '' ? ' (' . $area . ')' : '',
            ucfirst($text),
            $commit['html_url'],
            $date !== '' ? ', ' . $date : '',
        );
    }

    return implode("\n", $lines);
}

/**
 * A collapsed block, for lists most readers do not need open.
 */
function details(string $summary, string $content): string
{
    return sprintf("<details><summary>%s</summary>\n\n%s\n\n</details>", $summary, $content);
}

/**
 * Compares by content hash in both directions over the mirrored subdirectories of `source/`.
 * Both directions matter: comparing only the files we hold misses every schema upstream added,
 * which is the shape a new capability takes.
 *
 * @return list<string>
 */
function pinnedDifferences(string $pinned, string $upstream): array
{
    $ours = treeHashes($pinned, MIRRORED_SOURCE_DIRECTORIES);
    $theirs = treeHashes($upstream, MIRRORED_SOURCE_DIRECTORIES);
    $differences = [];

    foreach ($ours as $relative => $hash) {
        if (! isset($theirs[$relative])) {
            $differences[] = sprintf('`%s`: removed upstream', $relative);
        } elseif ($theirs[$relative] !== $hash) {
            $differences[] = sprintf('`%s`: content changed', $relative);
        }
    }

    foreach (array_keys(array_diff_key($theirs, $ours)) as $relative) {
        $differences[] = sprintf('`%s`: added upstream', $relative);
    }

    // A new top-level directory would be dropped by the sync script without a word.
    foreach (glob($upstream . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
        if (! in_array(basename($directory), MIRRORED_SOURCE_DIRECTORIES, true)) {
            $differences[] = sprintf('`%s/`: new upstream folder that `scripts/sync-ucp-schemas.sh` does not copy', basename($directory));
        }
    }

    sort($differences);

    return $differences;
}

/**
 * @param list<string> $directories
 *
 * @return array<string, string> path relative to $base => sha256
 */
function treeHashes(string $base, array $directories): array
{
    $hashes = [];

    foreach ($directories as $directory) {
        if (! is_dir($base . '/' . $directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/' . $directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $hashes[substr($file->getPathname(), strlen($base) + 1)] = (string) hash_file('sha256', $file->getPathname());
            }
        }
    }

    return $hashes;
}

/**
 * @return list<string>
 */
function pinnedVersions(string $root): array
{
    $versions = array_map('basename', glob($root . '/packages/core/resources/schema/pinned/*', GLOB_ONLYDIR) ?: []);
    sort($versions);

    return $versions;
}

/**
 * The upstream commit each pinned version was copied from, as recorded by
 * `scripts/sync-ucp-schemas.sh`. A version without a valid record is left out, which the
 * pinned-tree check reports.
 *
 * @return array<string, array{branch: string, commit: string}>
 */
function pinnedSources(string $root): array
{
    $file = $root . '/packages/core/resources/schema/pinned-sources.json';
    $payload = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $sources = [];

    foreach (is_array($payload) && is_array($payload['versions'] ?? null) ? $payload['versions'] : [] as $version => $source) {
        if (is_string($version) && is_array($source) && is_string($source['branch'] ?? null)
            && is_string($source['commit'] ?? null) && preg_match('/^[0-9a-f]{40}$/', $source['commit']) === 1) {
            $sources[$version] = ['branch' => $source['branch'], 'commit' => $source['commit']];
        }
    }

    return $sources;
}

/**
 * @return list<string>
 */
function knownProtocolVersions(string $root): array
{
    require_once $root . '/packages/core/src/Enum/UcpProtocolVersion.php';

    return Ucp\Sdk\Enum\UcpProtocolVersion::knownVersions();
}

/**
 * @return list<array{tag: string, url: string, date: string, body: string}>|null
 */
function githubReleases(string $repository): ?array
{
    $payload = githubApi(sprintf('https://api.github.com/repos/%s/releases?per_page=100', $repository));
    if (! is_array($payload) || ! array_is_list($payload)) {
        return null;
    }

    $releases = [];
    foreach ($payload as $release) {
        if (! is_array($release) || ! is_string($release['tag_name'] ?? null)) {
            continue;
        }

        $releases[] = [
            'tag' => $release['tag_name'],
            'url' => is_string($release['html_url'] ?? null) ? $release['html_url'] : sprintf('https://github.com/%s/releases/tag/%s', $repository, $release['tag_name']),
            'date' => is_string($release['published_at'] ?? null) ? substr($release['published_at'], 0, 10) : '',
            'body' => is_string($release['body'] ?? null) ? $release['body'] : '',
        ];
    }

    return $releases;
}

/**
 * @return list<string>|null
 */
function githubPlainTags(string $repository): ?array
{
    $payload = githubApi(sprintf('https://api.github.com/repos/%s/tags?per_page=100', $repository));
    if (! is_array($payload) || ! array_is_list($payload)) {
        return null;
    }

    $tags = [];
    foreach ($payload as $tag) {
        if (is_array($tag) && is_string($tag['name'] ?? null)) {
            $tags[] = $tag['name'];
        }
    }

    return $tags;
}

function githubDefaultBranchSha(string $repository): ?string
{
    $payload = githubApi(sprintf('https://api.github.com/repos/%s/commits?per_page=1', $repository));

    if (! is_array($payload) || ! isset($payload[0]) || ! is_array($payload[0])) {
        return null;
    }

    $sha = $payload[0]['sha'] ?? null;

    return is_string($sha) ? $sha : null;
}

/**
 * @return array<mixed>|null
 */
function githubApi(string $url): ?array
{
    $headers = ['User-Agent: ucp-php-sdk-spec-drift', 'Accept: application/vnd.github+json'];

    // Authenticated when a token is present, which in CI raises the rate limit from 60 requests
    // an hour to 5000. Unauthenticated still works, so this runs locally without setup. The
    // conformance agent's repository is private, and the workflow's own token cannot read it:
    // calls to it use UCP_AGENT_TOKEN, the secret the conformance job clones it with.
    $token = getenv('GITHUB_TOKEN');
    $agentToken = getenv('UCP_AGENT_TOKEN');
    if (str_contains($url, '/repos/' . REPO_AGENT . '/') && is_string($agentToken) && $agentToken !== '') {
        $token = $agentToken;
    }
    if (is_string($token) && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $context = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => implode("\r\n", $headers),
        'timeout' => 20,
        'ignore_errors' => true,
    ]]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return null;
    }

    $decoded = json_decode($body, true);

    return is_array($decoded) ? $decoded : null;
}

function run(string $command): bool
{
    exec($command . ' 2>/dev/null', $output, $status);

    return $status === 0;
}
