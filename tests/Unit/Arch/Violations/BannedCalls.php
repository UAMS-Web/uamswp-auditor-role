<?php

/**
 * A class that makes every call the architecture rules ban.
 *
 * It is the control for tests/Unit/ArchTest.php: the rules there pass because
 * the plugin's code holds none of these calls, and a pass can come from a rule
 * that sees nothing. ArchTest asserts that this namespace does use each one, so
 * a rule that could not see a call fails there instead of passing. No test
 * loads or calls this class, and it is not part of the plugin.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole\Tests\Unit\Arch\Violations;

final class BannedCalls
{
    public function evaluate(): void
    {
        eval('return 1;');
    }

    public function printReadable(): void
    {
        print_r(1);
    }

    public function printType(): void
    {
        var_dump(1);
    }

    public function runExec(): void
    {
        exec('true');
    }

    public function runPassthru(): void
    {
        passthru('true');
    }

    public function runPopen(): void
    {
        popen('true', 'r');
    }

    public function runProcOpen(): void
    {
        proc_open('true', [], $pipes);
    }

    public function runShellExec(): void
    {
        shell_exec('true');
    }

    public function runSystem(): void
    {
        system('true');
    }
}
