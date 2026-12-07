<?php

/**
 * Structural rules over the plugin's own code.
 *
 * Each rule says what the shipped code is meant to stay free of. A rule that
 * passes proves nothing until it is shown able to fail, so every banned call
 * has a control below: the namespace of a fixture that makes the call must be
 * seen to use it. tests/bootstrap.php registers the plugin namespace with
 * Composer's PSR-4 map, which is what lets arch() find the plugin's files.
 */

declare(strict_types=1);

// `dd` and `dump` are not listed: arch() reads a function through reflection, and neither is defined
// in the Unit suite, so a rule naming them passed over the fixture below without seeing them.
// `die` is not listed: Pint's `no_alias_language_construct_call` rewrites it to `exit` everywhere.
// `exit` is not banned: a redirect ends the request with it, and the ABSPATH guard opens every file with it.
const ARCH_DEBUG_CALLS = ['eval', 'print_r', 'var_dump'];

const ARCH_SHELL_CALLS = ['exec', 'passthru', 'popen', 'proc_open', 'shell_exec', 'system'];

arch('shipped code leaves no debug output and no eval behind', function (): void {
    expect('UAMSWeb\AuditorRole')->not->toUse(ARCH_DEBUG_CALLS);
});

arch('shipped code never runs a shell command', function (): void {
    expect('UAMSWeb\AuditorRole')->not->toUse(ARCH_SHELL_CALLS);
});

foreach ([...ARCH_DEBUG_CALLS, ...ARCH_SHELL_CALLS] as $call) {
    arch("control: the rules see a call to {$call}", function () use ($call): void {
        expect('UAMSWeb\AuditorRole\Tests\Unit\Arch\Violations')->toUse([$call]);
    });
}
