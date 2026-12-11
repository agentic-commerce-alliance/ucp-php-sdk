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
 *   2. What upstream serves at a tag we already pinned has changed. Nobody decided that; a tag
 *      moved under us, and the pinned copy is no longer the thing it claims to be.
 *   3. Upstream changed a version we serve without tagging it. Each version has a
 *      `release/<version>` branch, and backports land there: the `ask` capability reached
 *      `release/2026-08-25` on 2026-11-02 while `v2026-08-25` stayed where it was, and nothing
 *      here noticed, because the tag still matched the pinned copy.
 *
 * The second and third are the quiet ones, which is why they are checked rather than assumed.
 *
 * With `--preview=<file>` it also writes what upstream `main` carries beyond the newest version
 * we serve, so the next release is visible while it is being written rather than once it is
 * tagged. That is never drift and never changes the exit code: `main` is ahead nearly always.
 *
 * Three upstreams are tracked: the specification itself, and the two tools this repository pins
 * to judge itself against it -- the schema validator and the conformance agent. A tool that moved on is drift as much as a protocol release is, because a pinned oracle
 * that upstream has since corrected keeps grading us by the old answer.
 */
const REPO_UCP = 'Universal-Commerce-Protocol/ucp';
const REPO_SCHEMA = 'Universal-Commerce-Protocol/ucp-schema';
const REPO_AGENT = 'shopware/ucp-conformance-agent';

/**
 * Pin file => [repository, what it is, where to read before bumping]. A pin is either a commit
 * SHA (as with the conformance agent) or a release tag.
 */
const PINS = [
    '.ucp-schema-version' => [REPO_SCHEMA, 'The `ucp-schema` CLI', 'Bump it once `scripts/validate-golden-fixtures.sh` passes against the new release.'],
    '.conformance-agent-version' => [REPO_AGENT, 'The conformance agent', 'See *External Validation* in `AGENTS.md` before bumping.'],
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

$findings = [];
// Facts worth printing that are not drift, such as an upstream nothing pins yet. They never
// change the exit code: a check that is red for a missing pin file is red for a decision, not
// for anything upstream did.
$notes = [];

$findings = array_merge($findings, checkProtocolReleases($root));
foreach (PINS as $pinFile => [$repository, $label, $hint]) {
    $findings = array_merge($findings, checkPin($root, $pinFile, $repository, $label, $hint, $notes));
}
$findings = array_merge($findings, checkPinnedTreesMatchTheirTags($root));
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
echo "## Spec drift detected\n\n";
foreach ($findings as $finding) {
    echo '- ' . $finding . "\n";
}
printNotes($notes);
echo "\nRaised by `tools/check-spec-drift.php`. Close this once the pins are updated or the\n";
echo "difference is deliberate and recorded.\n";

exit(1);

/**
 * @return list<string>
 */
function checkProtocolReleases(string $root): array
{
    $known = knownProtocolVersions($root);
    $releases = githubTags(REPO_UCP);
    // Plain tags as well as releases: a backport can be tagged without a release page, and a
    // revision nobody wrote release notes for is still a revision.
    $tags = githubPlainTags(REPO_UCP);

    if ($releases === null || $tags === null) {
        return ['Could not read releases and tags for `' . REPO_UCP . '`; drift is unknown rather than absent.'];
    }

    // Only versions *newer* than the newest we know are drift. A superseded release we never
    // pinned is not something anyone needs to act on, and reporting it would make this check
    // permanently red -- which is the state in which a check stops being read.
    $newest = max($known);
    $ahead = [];
    $revisions = [];

    foreach (array_unique(array_merge($releases, $tags)) as $tag) {
        // Release tags are `vYYYY-MM-DD`; anything else is not a protocol version. The format
        // sorts correctly as a string, which is why no date parsing is needed here. A suffix
        // (`v2026-08-25.1`, `v2026-08-25-patch1`) is a revision of that version: none exists
        // yet, and the day one does it must not be skipped as "not a version".
        if (preg_match('/^v(\d{4}-\d{2}-\d{2})([.+-][0-9A-Za-z.+-]+)?$/', $tag, $matches) !== 1) {
            continue;
        }

        $version = $matches[1];
        $isRevision = ($matches[2] ?? '') !== '';

        if ($version > $newest) {
            $ahead[] = $tag;
        } elseif ($isRevision && in_array($version, $known, true)) {
            $revisions[] = $tag;
        }
    }

    $findings = [];

    if ($ahead !== []) {
        sort($ahead);
        $findings[] = sprintf(
            'UCP **%s** %s published upstream; this SDK serves %s. Adopting one is a decision, not a bump: see `docs/archive/ucp-2026-08-25-upgrade.md` for what the last one involved.',
            implode('**, **', $ahead),
            count($ahead) === 1 ? 'is' : 'are',
            $newest,
        );
    }

    if ($revisions !== []) {
        sort($revisions);
        $findings[] = sprintf(
            'Upstream tagged %s, a revision of a version this SDK serves. Compare it with the pinned tree and decide whether to re-sync: `scripts/sync-ucp-schemas.sh` takes the plain version tag only, so adopting a revision needs a deliberate decision first.',
            '`' . implode('`, `', $revisions) . '`',
        );
    }

    return $findings;
}

/**
 * The quiet third kind of drift: a version we serve changed upstream without a new tag.
 *
 * Upstream keeps `release/<version>` and backports onto it. Those changes reach nobody who
 * follows tags, and so they never reached us. Reported as drift when they touch `source/`, the
 * part this SDK mirrors; commits that only touch documentation or tooling are a note.
 *
 * Adopting branch-only changes is a decision, not a sync: the pinned tree is defined as a copy of
 * the tag, so the usual answer is to ask upstream for a tag and track that.
 *
 * @param list<string> $notes
 *
 * @return list<string>
 */
function checkReleaseBranches(string $root, array &$notes): array
{
    $findings = [];

    foreach (pinnedVersions($root) as $version) {
        $branch = 'release/' . $version;
        $comparison = githubApi(sprintf(
            'https://api.github.com/repos/%s/compare/%s...%s',
            REPO_UCP,
            rawurlencode('v' . $version),
            rawurlencode($branch),
        ));

        if (! is_array($comparison) || ! is_int($comparison['ahead_by'] ?? null)) {
            // A missing branch answers 404 with a message; anything else is unknown, not clean.
            if (is_array($comparison) && ($comparison['message'] ?? null) === 'Not Found') {
                $notes[] = sprintf('`%s` has no `%s` branch, so untagged backports to it cannot be watched.', REPO_UCP, $branch);

                continue;
            }

            $findings[] = sprintf('Could not compare `v%s` with `%s`; backports to it are unknown rather than absent.', $version, $branch);

            continue;
        }

        if ($comparison['ahead_by'] === 0) {
            continue;
        }

        $files = sourceFileChanges($comparison);
        $commits = commitLines($comparison, static fn (string $title): bool => true);

        if ($files === []) {
            $notes[] = sprintf(
                '`%s` is %d commit(s) past `v%s`, none of them under `source/`.',
                $branch,
                $comparison['ahead_by'],
                $version,
            );

            continue;
        }

        $findings[] = sprintf(
            "`%s` changed after `v%s` without a new tag: %d commit(s), %d file(s) under `source/`. The pinned tree still matches the tag, so every other gate stays green. [Compare](https://github.com/%s/compare/%s...%s)\n  - %s\n\n  Commits:\n  - %s",
            $branch,
            $version,
            $comparison['ahead_by'],
            count($files),
            REPO_UCP,
            'v' . $version,
            $branch,
            implode("\n  - ", $files),
            implode("\n  - ", $commits),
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

    $comparison = githubApi(sprintf(
        'https://api.github.com/repos/%s/compare/%s...%s',
        REPO_UCP,
        rawurlencode('v' . $newest),
        rawurlencode($branch),
    ));

    if (! is_array($comparison) || ! is_int($comparison['ahead_by'] ?? null)) {
        return sprintf("## Upcoming UCP changes\n\nCould not compare `v%s` with `%s`; what is coming is unknown rather than nothing.\n", $newest, $branch);
    }

    $files = sourceFileChanges($comparison);
    if ($files === []) {
        return '';
    }

    $notable = commitLines(
        $comparison,
        // Conventional-commit types that change what a business or a platform sees.
        static fn (string $title): bool => preg_match('/^(feat|fix)(\([^)]*\))?!?:|^[a-z]+(\([^)]*\))?!:|BREAKING/i', $title) === 1,
    );

    $out = "## Upcoming UCP changes\n\n";
    $out .= sprintf(
        "Upstream `%s` is %d commit(s) ahead of `v%s`, the newest version this SDK serves. None of it is released; it is what the next release will likely carry. [Compare](https://github.com/%s/compare/v%s...%s)\n\n",
        $branch,
        $comparison['ahead_by'],
        $newest,
        REPO_UCP,
        $newest,
        $branch,
    );

    $milestone = nextMilestone();
    if ($milestone !== null) {
        $out .= $milestone . "\n\n";
    }

    $out .= sprintf("### Files under `source/` (%d)\n\n- %s\n\n", count($files), implode("\n- ", $files));
    $out .= sprintf("### Feature, fix and breaking commits (%d)\n\n", count($notable));
    $out .= $notable === [] ? "None.\n" : '- ' . implode("\n- ", $notable) . "\n";

    if (count($comparison['commits'] ?? []) < $comparison['ahead_by']) {
        $out .= "\nThe comparison is truncated by the GitHub API; follow the compare link for the rest.\n";
    }

    $out .= "\nRaised by `tools/check-spec-drift.php --preview`. Updated weekly; closed when `main` has nothing\nunder `source/` beyond the newest version this SDK serves.\n";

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

        $due = is_string($milestone['due_on'] ?? null) ? substr($milestone['due_on'], 0, 10) : 'no date';

        return sprintf(
            'Next upstream milestone: [%s](%s), due %s, %d open and %d closed issue(s).',
            $milestone['title'],
            $milestone['html_url'],
            $due,
            (int) ($milestone['open_issues'] ?? 0),
            (int) ($milestone['closed_issues'] ?? 0),
        );
    }

    return null;
}

/**
 * Changed files under `source/` in a GitHub compare payload, as Markdown list items.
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
 * Commit titles in a GitHub compare payload as Markdown list items linking to the commit.
 *
 * Upstream titles end in `(#1234)`. Those are put in backticks: a bare `#1234` here would link to
 * this repository's issue 1234, and a link to the upstream pull request would add a timeline
 * entry to it every week.
 *
 * @param array<mixed> $comparison
 * @param callable(string): bool $keep
 *
 * @return list<string>
 */
function commitLines(array $comparison, callable $keep): array
{
    $lines = [];

    foreach ($comparison['commits'] ?? [] as $commit) {
        if (! is_array($commit) || ! is_string($commit['html_url'] ?? null) || ! is_string($commit['commit']['message'] ?? null)) {
            continue;
        }

        $title = strtok($commit['commit']['message'], "\n");
        if (! is_string($title) || ! $keep($title)) {
            continue;
        }

        $lines[] = sprintf(
            '%s ([commit](%s))',
            preg_replace('/(?<!`)#(\d+)/', '`#$1`', $title),
            $commit['html_url'],
        );
    }

    return $lines;
}

/**
 * @param list<string> $notes
 *
 * @return list<string>
 */
function checkPin(string $root, string $pinFile, string $repository, string $label, string $hint, array &$notes): array
{
    if (! is_file($root . '/' . $pinFile)) {
        // Said out loud rather than skipped: silence here would read as "no drift" for an
        // upstream that is simply not being watched.
        $notes[] = sprintf('`%s` is not tracked: there is no `%s` pin file yet.', $repository, $pinFile);

        return [];
    }

    $pinned = trim((string) file_get_contents($root . '/' . $pinFile));

    if (preg_match('/^[0-9a-f]{40}$/', $pinned) === 1) {
        return checkCommitPin($pinned, $repository, $label, $hint);
    }

    return checkReleasePin($pinned, $pinFile, $repository, $label, $hint);
}

/**
 * @return list<string>
 */
function checkCommitPin(string $pinned, string $repository, string $label, string $hint): array
{
    $head = githubDefaultBranchSha($repository);

    if ($head === null) {
        return ['Could not read the head commit of `' . $repository . '`.'];
    }

    if ($head === $pinned) {
        return [];
    }

    // Not a failure in itself -- these move constantly and pinning is deliberate. It is
    // reported so the gap is a decision someone made rather than one that made itself.
    return [sprintf(
        '%s has moved: pinned `%s`, upstream head `%s`. %s',
        $label,
        substr($pinned, 0, 12),
        substr($head, 0, 12),
        $hint,
    )];
}

/**
 * Two questions, as for the protocol: is there a newer release, and does the pinned one still
 * exist? A deleted release leaves every job that downloads it failing for a reason that looks
 * like a network error.
 *
 * @return list<string>
 */
function checkReleasePin(string $pinned, string $pinFile, string $repository, string $label, string $hint): array
{
    $tags = githubTags($repository);

    if ($tags === null) {
        return ['Could not read releases for `' . $repository . '`; drift is unknown rather than absent.'];
    }

    if (! in_array($pinned, $tags, true)) {
        return [sprintf('%s is pinned to `%s` in `%s`, but `%s` has no such release any more.', $label, $pinned, $pinFile, $repository)];
    }

    $newer = array_values(array_filter(
        $tags,
        static fn (string $tag): bool => preg_match('/^v?\d+(\.\d+)*$/', $tag) === 1
            && version_compare(ltrim($tag, 'v'), ltrim($pinned, 'v'), '>'),
    ));

    if ($newer === []) {
        return [];
    }

    usort($newer, static fn (string $a, string $b): int => version_compare(ltrim($a, 'v'), ltrim($b, 'v')));

    return [sprintf(
        '%s has newer releases than the pinned `%s`: `%s`. %s',
        $label,
        $pinned,
        implode('`, `', $newer),
        $hint,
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

    echo "\nNot drift, but worth knowing:\n\n";
    foreach ($notes as $note) {
        echo '- ' . $note . "\n";
    }
}

/**
 * The check nothing else performs: is the pinned copy still what the tag serves?
 *
 * `pinned/<version>` is the single source of truth for every schema the SDK reads, and
 * `scripts/sync-ucp-schemas.sh` writes it as a byte-for-byte copy of the tag's `source/` tree.
 * Nothing in CI looks upstream except this check, so a retag would otherwise leave every gate
 * green while the pinned copy describes a specification that no longer exists.
 *
 * @return list<string>
 */
function checkPinnedTreesMatchTheirTags(string $root): array
{
    $findings = [];

    foreach (pinnedVersions($root) as $version) {
        $directory = $root . '/packages/core/resources/schema/pinned/' . $version;
        $checkout = sys_get_temp_dir() . '/ucp-spec-drift-' . $version;

        run(sprintf('rm -rf %s', escapeshellarg($checkout)));
        $cloned = run(sprintf(
            'git clone --quiet --depth 1 --branch %s https://github.com/%s.git %s',
            escapeshellarg('v' . $version),
            REPO_UCP,
            escapeshellarg($checkout),
        ));

        if (! $cloned) {
            $findings[] = sprintf('Could not clone `v%s`; the tag may have been deleted or renamed.', $version);

            continue;
        }

        $upstream = $checkout . '/source';
        if (! is_dir($upstream)) {
            $findings[] = sprintf('`v%s` no longer has a `source/` tree; the upstream layout changed.', $version);
            run(sprintf('rm -rf %s', escapeshellarg($checkout)));

            continue;
        }

        $differences = pinnedDifferences($directory, $upstream);
        if ($differences !== []) {
            $findings[] = sprintf(
                "`v%s` no longer matches what is pinned: the tag moved, or the pinned copy was edited by hand. %d file(s) differ, first few:\n  - %s",
                $version,
                count($differences),
                implode("\n  - ", array_slice($differences, 0, 5)),
            );
        }

        run(sprintf('rm -rf %s', escapeshellarg($checkout)));
    }

    return $findings;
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
            $differences[] = $relative . ' (gone upstream)';
        } elseif ($theirs[$relative] !== $hash) {
            $differences[] = $relative . ' (content changed)';
        }
    }

    foreach (array_keys(array_diff_key($theirs, $ours)) as $relative) {
        $differences[] = $relative . ' (added upstream)';
    }

    // A new top-level directory would be dropped by the sync script without a word.
    foreach (glob($upstream . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
        if (! in_array(basename($directory), MIRRORED_SOURCE_DIRECTORIES, true)) {
            $differences[] = basename($directory) . '/ (upstream directory `scripts/sync-ucp-schemas.sh` does not mirror)';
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
 * @return list<string>
 */
function knownProtocolVersions(string $root): array
{
    require_once $root . '/packages/core/src/Enum/UcpProtocolVersion.php';

    return Ucp\Sdk\Enum\UcpProtocolVersion::knownVersions();
}

/**
 * @return list<string>|null
 */
function githubTags(string $repository): ?array
{
    $payload = githubApi(sprintf('https://api.github.com/repos/%s/releases?per_page=100', $repository));
    if (! is_array($payload) || ! array_is_list($payload)) {
        return null;
    }

    $tags = [];
    foreach ($payload as $release) {
        if (is_array($release) && is_string($release['tag_name'] ?? null)) {
            $tags[] = $release['tag_name'];
        }
    }

    return $tags;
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
    // an hour to 5000. Unauthenticated still works, so this runs locally without setup.
    $token = getenv('GITHUB_TOKEN');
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
