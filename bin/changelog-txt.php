<?php

declare(strict_types=1);

/**
 * Print readme.txt's changelog as the changelog.txt WooCommerce.com wants.
 *
 * Usage: php bin/changelog-txt.php <readme.txt> > changelog.txt
 *
 * readme.txt stays the one changelog anybody edits: WordPress shows it in
 * the update modal, and the update feed on vcr.am serves it. The Marketplace
 * reads a changelog.txt in its own format instead
 * (https://developer.woocommerce.com/docs/extensions/core-concepts/changelog-txt/),
 * so the build writes one from it rather than keeping a second copy by hand.
 *
 *     *** Plugin Name Changelog ***
 *
 *     2026-11-28 - version 0.1.16
 *     * Fixed - ...
 *
 * Every release heading must carry its date (`= 0.1.16 - 2026-11-28 =`)
 * and every line under it must be an entry; anything else stops the build
 * rather than ship a changelog with a release or a line silently missing.
 */

/**
 * The entry types readme.txt uses that are also among the types the
 * Marketplace page lists. Their `Type:` becomes `Type -`; any other entry
 * is copied as it is, which the format allows ("* Fixed a bug").
 */
const ENTRY_TYPES = ['New', 'Fixed', 'Changed'];

function fail(string $message): never
{
    fwrite(STDERR, 'error: ' . $message . "\n");
    exit(1);
}

$readmePath = $argv[1] ?? '';
if ($readmePath === '' || ! is_file($readmePath)) {
    fail('usage: php bin/changelog-txt.php <readme.txt>');
}

$readme = file_get_contents($readmePath);
if ($readme === false) {
    fail("cannot read {$readmePath}");
}

$lines = preg_split('/\R/', $readme);
if ($lines === false) {
    fail("cannot split {$readmePath} into lines");
}

if (preg_match('/^=== (.+) ===$/', $lines[0], $nameMatch) !== 1) {
    fail('readme.txt does not open with "=== Plugin Name ==="');
}

$changelogStart = array_search('== Changelog ==', $lines, true);
if ($changelogStart === false) {
    fail('readme.txt has no "== Changelog ==" section');
}

$output = ["*** {$nameMatch[1]} Changelog ***", ''];
$releases = 0;
$entriesInRelease = null;

foreach (array_slice($lines, $changelogStart + 1) as $index => $line) {
    $lineNumber = $changelogStart + 2 + $index;

    if (str_starts_with($line, '== ')) {
        break;
    }

    if ($line === '') {
        continue;
    }

    if (str_starts_with($line, '= ')) {
        if ($entriesInRelease === 0) {
            fail("the release before line {$lineNumber} has no entries");
        }

        if (preg_match('/^= (\d+\.\d+\.\d+) - (\d{4}-\d{2}-\d{2}) =$/', $line, $release) !== 1) {
            fail("line {$lineNumber} is not a dated release heading (= 1.2.3 - YYYY-MM-DD =): {$line}");
        }

        if ($releases > 0) {
            $output[] = '';
        }

        $output[] = "{$release[2]} - version {$release[1]}";
        $releases++;
        $entriesInRelease = 0;

        continue;
    }

    if ($entriesInRelease === null) {
        fail("line {$lineNumber} comes before the first release heading: {$line}");
    }

    if (! str_starts_with($line, '* ')) {
        fail("line {$lineNumber} is neither a release heading nor an entry: {$line}");
    }

    $entry = str_replace('**', '', substr($line, 2));

    foreach (ENTRY_TYPES as $type) {
        if (str_starts_with($entry, $type . ': ')) {
            $entry = $type . ' - ' . substr($entry, strlen($type) + 2);

            break;
        }
    }

    $output[] = '* ' . $entry;
    $entriesInRelease++;
}

if ($releases === 0 || $entriesInRelease === 0) {
    fail('the changelog has no release with entries');
}

fwrite(STDOUT, implode("\n", $output) . "\n");
