<?php

/**
 * scripts/check-mutation-run.php, run as the `mutate` job runs it: a PHP
 * process over a log file. Its exit status decides the job.
 *
 * The fixture is the end of a real `composer mutate` log. The other logs are
 * written here in the same shape, one per verdict the script documents.
 *
 * @see scripts/check-mutation-run.php
 */

declare(strict_types=1);

/**
 * Run the script and return its exit status, stdout and stderr.
 *
 * @param  list<string>  $arguments
 * @return array{0: int, 1: string, 2: string}
 */
function uamswp_auditor_role_check_mutation_run(array $arguments): array
{
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__, 2).'/scripts/check-mutation-run.php', ...$arguments],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (! is_resource($process)) {
        throw new RuntimeException('The script did not start.');
    }

    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out, $err];
}

/**
 * Run the script over a log holding the given text.
 *
 * @param  list<string>  $flags
 * @return array{0: int, 1: string, 2: string}
 */
function uamswp_auditor_role_check_log(string $log, array $flags = []): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'mutate');
    file_put_contents($file, $log);

    try {
        return uamswp_auditor_role_check_mutation_run([$file, ...$flags]);
    } finally {
        unlink($file);
    }
}

/**
 * A summary in Pest's shape.
 */
function uamswp_auditor_role_summary(string $result, int $mutants = 12): string
{
    return "  {$mutants} Mutations for 3 Files created\n\n  Mutations: {$result}\n  Score:     50.00%\n";
}

it('passes the summary captured from a real run', function (): void {
    $log = (string) file_get_contents(__DIR__.'/fixtures/mutation-run.log');

    if (preg_match('/(\d+) Mutations for (\d+) Files created/', $log, $created) !== 1) {
        throw new RuntimeException('The fixture holds no mutation summary.');
    }

    [$status, $out, $err] = uamswp_auditor_role_check_log($log);

    expect($status)->toBe(0, $err)
        ->and($out)->toBe("PASS: {$created[1]} mutants created in {$created[2]} file(s), every one killed.\n");
});

it('reads a colored summary as a plain one', function (): void {
    $log = "  \e[32m4\e[39m Mutations for 1 Files created\n  \e[90mMutations:\e[39m \e[31;1m1 untested\e[39;22m, \e[32;1m3 tested\e[39;22m\n";

    [$status, , $err] = uamswp_auditor_role_check_log($log);

    expect($status)->toBe(1)->and($err)->toContain('4 mutants, 1 untested.');
});

it('fails a run with a mutant that was not killed', function (string $result, string $named): void {
    [$status, , $err] = uamswp_auditor_role_check_log(uamswp_auditor_role_summary($result), ['--allow-zero']);

    expect($status)->toBe(1)->and($err)->toContain("FAIL: 12 mutants, {$named}.");
})->with([
    'untested' => ['2 untested, 10 tested', '2 untested'],
    'uncovered' => ['3 uncovered, 9 tested', '3 uncovered'],
    'pending' => ['1 pending, 11 tested', '1 pending'],
    'timeout' => ['4 timeout, 8 tested', '4 timeout'],
    'timed out' => ['5 timed out, 7 tested', '5 timed out'],
    'none killed' => ['12 skipped', 'none killed'],
    'zero tested' => ['0 tested', 'none killed'],
]);

it('fails a log with no mutation summary, with or without --allow-zero', function (bool $allow): void {
    [$status, , $err] = uamswp_auditor_role_check_log("Tests: 12 passed\nMutations: 12 tested\n", $allow ? ['--allow-zero'] : []);

    expect($status)->toBe(1)->and($err)->toContain('did not reach mutation testing');
})->with([
    'plain' => [false],
    'allowing zero' => [true],
]);

it('fails mutants with no result line', function (): void {
    [$status, , $err] = uamswp_auditor_role_check_log("12 Mutations for 3 Files created\n");

    expect($status)->toBe(1)->and($err)->toContain('no result line');
});

it('fails zero mutants unless they are allowed', function (): void {
    $log = "0 Mutations for 0 Files created\n";

    [$status, , $err] = uamswp_auditor_role_check_log($log);
    [$allowed, $out] = uamswp_auditor_role_check_log($log, ['--allow-zero']);

    expect($status)->toBe(1)->and($err)->toContain('0 mutants created')
        ->and($allowed)->toBe(0)->and($out)->toContain('--allow-zero accepts');
});

it('exits 2 when there is no log to read', function (?string $log): void {
    [$status, , $err] = uamswp_auditor_role_check_mutation_run($log === null ? [] : [$log]);

    expect($status)->toBe(2)->and($err)->toContain('Usage:');
})->with([
    'no argument' => [null],
    'a missing file' => [__DIR__.'/fixtures/no-such.log'],
]);
