<?php

/**
 * scripts/check-release-tag.mjs, run as the release workflow runs it: a Node
 * process in a git checkout. Its exit status decides whether a release builds.
 *
 * Each test builds a throwaway repository with a main branch and a tag, in the
 * shape a release of this plugin has: the main file's Version header and
 * readme.txt's Stable tag and changelog.
 *
 * @see scripts/check-release-tag.mjs
 */

declare(strict_types=1);

/**
 * Run a command in a directory and return its exit status, stdout and stderr.
 *
 * @param  list<string>  $command
 * @return array{0: int, 1: string, 2: string}
 */
function uamswp_auditor_role_g8_run(array $command, string $cwd): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);

    if (! is_resource($process)) {
        throw new RuntimeException('The command did not start: '.implode(' ', $command));
    }

    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out, $err];
}

/**
 * Run git in a repository, stopping the test when it fails.
 *
 * @param  list<string>  $arguments
 */
function uamswp_auditor_role_g8_git(string $repo, array $arguments): void
{
    [$status, , $err] = uamswp_auditor_role_g8_run(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.test', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', ...$arguments], $repo);

    if ($status !== 0) {
        throw new RuntimeException('git '.implode(' ', $arguments).' failed: '.$err);
    }
}

/**
 * Write the two files a release reads, then commit them.
 */
function uamswp_auditor_role_g8_commit(string $repo, string $header, ?string $stable, string $changelog): void
{
    file_put_contents($repo.'/uamswp-auditor-role.php', "<?php\n\n/**\n * Plugin Name: UAMS Auditor Role\n * Version:           {$header}\n */\n");
    file_put_contents($repo.'/readme.txt', "=== UAMS Auditor Role ===\n".($stable === null ? '' : "Stable tag: {$stable}\n")."\n== Changelog ==\n\n= {$changelog} =\n* A change.\n");
    uamswp_auditor_role_g8_git($repo, ['add', '-A']);
    uamswp_auditor_role_g8_git($repo, ['commit', '-q', '-m', 'release '.$header]);
}

/**
 * The throwaway repositories made in this test, or with `$forget` the list
 * emptied and returned for removal.
 *
 * @return list<string>
 */
function uamswp_auditor_role_g8_made(?string $repo = null, bool $forget = false): array
{
    static $made = [];

    if ($repo !== null) {
        $made[] = $repo;
    }

    $list = $made;

    if ($forget) {
        $made = [];
    }

    return $list;
}

/**
 * A repository whose main branch holds a release commit for 1.2.3.
 */
function uamswp_auditor_role_g8_repo(): string
{
    $repo = sys_get_temp_dir().'/uamswp-auditor-role-release-'.bin2hex(random_bytes(6));
    uamswp_auditor_role_g8_made($repo);
    mkdir($repo);
    uamswp_auditor_role_g8_git($repo, ['init', '-q', '-b', 'main']);
    uamswp_auditor_role_g8_commit($repo, '1.2.3', '1.2.3', '1.2.3');

    return $repo;
}

/**
 * Run the script in a repository.
 *
 * @param  list<string>  $arguments
 * @return array{0: int, 1: string, 2: string}
 */
function uamswp_auditor_role_g8_check(string $repo, array $arguments): array
{
    return uamswp_auditor_role_g8_run(['node', dirname(__DIR__, 2).'/scripts/check-release-tag.mjs', ...$arguments], $repo);
}

/**
 * Remove a throwaway repository.
 */
function uamswp_auditor_role_g8_remove(string $path): void
{
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($items as $item) {
        if ($item instanceof SplFileInfo) {
            // Git makes its object files read-only, and Windows does not delete a read-only file.
            if ($item->isFile() && ! $item->isLink()) {
                chmod($item->getPathname(), 0644);
            }

            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
    }

    rmdir($path);
}

afterEach(function (): void {
    foreach (uamswp_auditor_role_g8_made(forget: true) as $repo) {
        uamswp_auditor_role_g8_remove($repo);
    }
});

it('passes a tag that matches the version and sits on main', function (): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.3']);

    [$status, $out, $err] = uamswp_auditor_role_g8_check($repo, ['v1.2.3', '--main', 'main']);

    expect($status)->toBe(0)
        ->and($out)->toBe("v1.2.3 matches version 1.2.3 and is on main.\n")
        ->and($err)->toBe('');
});

it('reads main as origin/main when no ref is given', function (): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.3']);
    uamswp_auditor_role_g8_git($repo, ['update-ref', 'refs/remotes/origin/main', 'main']);

    [$status, $out] = uamswp_auditor_role_g8_check($repo, ['v1.2.3']);

    expect($status)->toBe(0)
        ->and($out)->toContain('is on origin/main.');
});

it('refuses a tag whose files name another version, naming each', function (string $header, ?string $stable, string $changelog, string $problem): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_commit($repo, $header, $stable, $changelog);
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.4']);

    [$status, $out, $err] = uamswp_auditor_role_g8_check($repo, ['v1.2.4', '--main', 'main']);

    expect($status)->toBe(1)
        ->and($out)->toBe('')
        ->and($err)->toBe($problem."\n");
})->with([
    'the header' => ['1.2.3', '1.2.4', '1.2.4', 'The Version header in uamswp-auditor-role.php is 1.2.3, not 1.2.4.'],
    'the stable tag' => ['1.2.4', '1.2.3', '1.2.4', 'The Stable tag in readme.txt is 1.2.3, not 1.2.4.'],
    'no stable tag' => ['1.2.4', null, '1.2.4', 'The Stable tag in readme.txt is missing, not 1.2.4.'],
    'the changelog' => ['1.2.4', '1.2.4', '1.2.3', 'readme.txt has no changelog entry "= 1.2.4 =".'],
    'a changelog entry for a longer version' => ['1.2.4', '1.2.4', '1.2.40', 'readme.txt has no changelog entry "= 1.2.4 =".'],
]);

it('refuses a tag on a commit that is not on main', function (): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['switch', '-q', '-c', 'side']);
    uamswp_auditor_role_g8_commit($repo, '1.2.4', '1.2.4', '1.2.4');
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.4']);

    [$status, , $err] = uamswp_auditor_role_g8_check($repo, ['v1.2.4', '--main', 'main']);

    expect($status)->toBe(1)
        ->and($err)->toBe("The commit v1.2.4 points at is not on main.\n");
});

it('refuses a tag that is not v and a version, and still checks main', function (string $tag): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['tag', $tag]);

    [$status, , $err] = uamswp_auditor_role_g8_check($repo, [$tag, '--main', 'main']);

    expect($status)->toBe(1)
        ->and($err)->toBe("The tag {$tag} is not v and a version, such as v1.2.3.\n");
})->with(['no v' => ['1.2.3'], 'a pre-release' => ['v1.2.3-beta'], 'two parts' => ['v1.2'], 'a word' => ['release']]);

it('stops with a usage error when it cannot read what it checks', function (array $arguments, string $message): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.3']);

    [$status, , $err] = uamswp_auditor_role_g8_check($repo, array_values(array_map(uamswp_auditor_role_string(...), $arguments)));

    expect($status)->toBe(2)
        ->and($err)->toContain($message);
})->with([
    'no tag' => [[], 'Usage: node scripts/check-release-tag.mjs <tag> [--main <ref>]'],
    'no main ref after the flag' => [['v1.2.3', '--main'], 'Usage:'],
    'a tag that does not exist' => [['v9.9.9', '--main', 'main'], 'No commit for v9.9.9.'],
    'a main ref that does not exist' => [['v1.2.3', '--main', 'origin/main'], 'No commit for origin/main; fetch it first.'],
]);

it('stops with a usage error when a release file is missing at the tag', function (): void {
    $repo = uamswp_auditor_role_g8_repo();
    uamswp_auditor_role_g8_git($repo, ['rm', '-q', 'readme.txt']);
    uamswp_auditor_role_g8_git($repo, ['commit', '-q', '-m', 'drop readme']);
    uamswp_auditor_role_g8_git($repo, ['tag', 'v1.2.3']);

    [$status, , $err] = uamswp_auditor_role_g8_check($repo, ['v1.2.3', '--main', 'main']);

    expect($status)->toBe(2)
        ->and($err)->toBe("Cannot read readme.txt at v1.2.3.\n");
});
