<?php

/**
 * UAMSWeb\AuditorRole\PostByEmail, with WordPress mocked: the post-by-email
 * password reads masked for an Auditor and as stored for another role.
 *
 * @see includes/PostByEmail.php
 */

declare(strict_types=1);

use Brain\Monkey\Filters;
use UAMSWeb\AuditorRole\PostByEmail;

beforeEach(function (): void {
    uamswp_auditor_role_reset();
});

it('hooks the password option last', function (): void {
    Filters\expectAdded('option_mailserver_pass')->once()->with([PostByEmail::class, 'mask'], PHP_INT_MAX);

    PostByEmail::boot();
});

// The dataset spells the mask out: a class constant here would load the class while
// Pest collects the tests, before any test runs, and leave its guard line uncovered.
it('masks a set password for an Auditor and keeps an empty one empty', function (mixed $stored, mixed $read): void {
    uamswp_auditor_role_as(true);

    expect(PostByEmail::mask($stored))->toBe($read);
})->with([
    'a password' => ['hunter2', '[masked]'],
    'empty' => ['', ''],
    'not saved' => [false, false],
]);

it('leaves the password alone for another role', function (mixed $stored): void {
    uamswp_auditor_role_as(false);

    expect(PostByEmail::mask($stored))->toBe($stored);
})->with([
    'a password' => ['hunter2'],
    'empty' => [''],
]);
