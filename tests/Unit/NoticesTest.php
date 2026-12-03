<?php

/**
 * UAMSWeb\AuditorRole\Notices, with WordPress mocked: every notice action is
 * emptied for an Auditor and left alone for another role.
 *
 * @see includes/Notices.php
 */

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use UAMSWeb\AuditorRole\Notices;

beforeEach(function (): void {
    uamswp_auditor_role_reset();
});

it('hooks last, just before WordPress prints the notices', function (): void {
    Actions\expectAdded('in_admin_header')->once()->with([Notices::class, 'remove'], PHP_INT_MAX);

    Notices::boot();
});

it('names every action that prints an admin notice', function (): void {
    expect(Notices::hooks())->toBe(['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices']);
});

it('empties every notice action for an Auditor', function (): void {
    uamswp_auditor_role_as(true);
    $removed = [];
    Functions\when('remove_all_actions')->alias(static function (string $hook) use (&$removed): bool {
        $removed[] = $hook;

        return true;
    });

    Notices::remove();

    expect($removed)->toBe(['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices']);
});

it('leaves the notices for another role', function (): void {
    uamswp_auditor_role_as(false);
    Functions\expect('remove_all_actions')->never();

    Notices::remove();
});
