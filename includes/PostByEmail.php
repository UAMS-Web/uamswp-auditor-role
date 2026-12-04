<?php

/**
 * Masks the post-by-email mailbox password in an Auditor session.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

defined('ABSPATH') || exit;

final class PostByEmail
{
    /** The core option holding the post-by-email mailbox password. */
    public const OPTION = 'mailserver_pass';

    public static function boot(): void
    {
        add_filter('option_'.self::OPTION, [self::class, 'mask'], PHP_INT_MAX);
    }

    /**
     * The password masked for an Auditor, and left alone for anyone else.
     *
     * Settings > Writing prints the stored password into the page for its
     * show-password button, so an Auditor who opens the screen could read it
     * in the page source. Masked where the option is read, it is masked on
     * that screen and wherever else a plugin shows it. An empty password stays
     * empty, so the screen still shows whether one is set.
     */
    public static function mask(mixed $value): mixed
    {
        return Session::is_auditor() ? Secrets::mask(self::OPTION, $value) : $value;
    }
}
