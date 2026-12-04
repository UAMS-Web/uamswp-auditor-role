<?php

/**
 * The post-by-email password, read as Settings > Writing reads it, for an
 * Auditor and for an Administrator.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole\Tests\Integration;

use UAMSWeb\AuditorRole\Role;
use UAMSWeb\AuditorRole\Secrets;
use UAMSWeb\AuditorRole\Session;
use UAMSWeb\AuditorRole\Tests\Support\IntegrationTestCase;

final class PostByEmailTest extends IntegrationTestCase
{
    private const PLANTED = 'planted-mailbox-password-3b7e';

    public function set_up(): void
    {
        parent::set_up();

        Role::maybe_register();
        Session::reset();
    }

    private function sign_in(string $role): void
    {
        $user = self::factory()->user->create(['role' => $role]);
        wp_set_current_user(is_int($user) ? $user : 0);
        Session::reset();
    }

    public function test_an_auditor_reads_the_password_masked(): void
    {
        update_option('mailserver_pass', self::PLANTED);
        $this->sign_in(Role::NAME);

        // Settings > Writing prints the option through esc_attr(get_option()).
        $this->assertSame(Secrets::MASK, get_option('mailserver_pass'));
        $this->assertStringNotContainsString(self::PLANTED, esc_attr(get_option('mailserver_pass')));
    }

    public function test_an_auditor_reads_an_empty_password_as_empty(): void
    {
        update_option('mailserver_pass', '');
        $this->sign_in(Role::NAME);

        $this->assertSame('', get_option('mailserver_pass'));
    }

    public function test_an_administrator_reads_the_password_as_stored(): void
    {
        update_option('mailserver_pass', self::PLANTED);
        $this->sign_in('administrator');

        $this->assertSame(self::PLANTED, get_option('mailserver_pass'));
    }
}
