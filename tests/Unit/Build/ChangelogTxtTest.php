<?php

declare(strict_types=1);

/**
 * bin/changelog-txt.php writes the changelog.txt the build puts in the ZIP.
 * It runs here as the build runs it, as a separate PHP process.
 *
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function runChangelogTxt(string $readmePath): array
{
    $script = dirname(__DIR__, 3) . '/bin/changelog-txt.php';
    $command = [PHP_BINARY, $script, $readmePath];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if (! is_resource($process)) {
        throw new RuntimeException('could not start bin/changelog-txt.php');
    }

    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['exitCode' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
}

function changelogFixture(string $changelog): string
{
    $path = tempnam(sys_get_temp_dir(), 'readme');
    file_put_contents($path, "=== Test Plugin ===\nStable tag: 1.0.1\n\n== Changelog ==\n\n" . $changelog);
    $GLOBALS['changelogFixtures'][] = $path;

    return $path;
}

afterEach(function (): void {
    foreach ($GLOBALS['changelogFixtures'] ?? [] as $path) {
        unlink($path);
    }
    $GLOBALS['changelogFixtures'] = [];
});

it('writes every release of the real readme, newest first, starting at the stable tag', function (): void {
    $readmePath = dirname(__DIR__, 3) . '/readme.txt';
    $readme = (string) file_get_contents($readmePath);
    preg_match('/^Stable tag: (\S+)$/m', $readme, $stableTag);
    $headings = preg_match_all('/^= \d+\.\d+\.\d+ - \d{4}-\d{2}-\d{2} =$/m', $readme);

    $result = runChangelogTxt($readmePath);

    expect($result['exitCode'])->toBe(0, $result['stderr']);
    expect($result['stdout'])->toStartWith("*** VCR — Fiscal Receipts for Armenia (eHDM) Changelog ***\n\n");
    expect(preg_match_all('/^\d{4}-\d{2}-\d{2} - version \d+\.\d+\.\d+$/m', $result['stdout']))->toBe($headings);
    expect($result['stdout'])->toMatch('/\A[^\n]*\n\n\d{4}-\d{2}-\d{2} - version ' . preg_quote($stableTag[1], '/') . '\n/');
});

it('turns the readme entry types into the Marketplace format and drops the bold markers', function (): void {
    $result = runChangelogTxt(changelogFixture(
        "= 1.0.1 - 2026-02-03 =\n* Fixed: the **Update** button.\n* New: a thing.\n* Changed: a word.\n* Security: kept as written.\n\n"
        . "= 1.0.0 - 2026-01-02 =\n* First release.\n",
    ));

    expect($result['exitCode'])->toBe(0, $result['stderr']);
    expect($result['stdout'])->toBe(
        "*** Test Plugin Changelog ***\n\n"
        . "2026-02-03 - version 1.0.1\n* Fixed - the Update button.\n* New - a thing.\n* Changed - a word.\n* Security: kept as written.\n\n"
        . "2026-01-02 - version 1.0.0\n* First release.\n",
    );
});

it('stops at the next readme section', function (): void {
    $result = runChangelogTxt(changelogFixture("= 1.0.0 - 2026-01-02 =\n* First release.\n\n== Upgrade Notice ==\n\nnot a changelog line\n"));

    expect($result['exitCode'])->toBe(0, $result['stderr']);
    expect($result['stdout'])->not->toContain('Upgrade Notice');
});

it('refuses a changelog it cannot carry over whole', function (string $changelog, string $error): void {
    $result = runChangelogTxt(changelogFixture($changelog));

    expect($result['exitCode'])->toBe(1);
    expect($result['stdout'])->toBe('');
    expect($result['stderr'])->toContain($error);
})->with([
    'a release without a date' => ["= 1.0.1 =\n* Fixed: a bug.\n", 'not a dated release heading'],
    'a line that is not an entry' => ["= 1.0.1 - 2026-02-03 =\n* Fixed: a bug.\ncontinued on a second line\n", 'neither a release heading nor an entry'],
    'an entry before any release' => ["* Fixed: a bug.\n", 'before the first release heading'],
    'a release with no entries' => ["= 1.0.1 - 2026-02-03 =\n\n= 1.0.0 - 2026-01-02 =\n* First release.\n", 'has no entries'],
    'no releases at all' => ['', 'no release with entries'],
]);
