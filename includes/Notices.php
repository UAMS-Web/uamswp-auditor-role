<?php

/**
 * Takes every admin notice off an Auditor's screens: core's update nags and
 * every plugin's and theme's notices, none of which the role can act on.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

defined('ABSPATH') || exit;

final class Notices
{
    /**
     * The actions that print admin notices. A method, not a constant, so each
     * entry is a line a test is seen to cover.
     *
     * @return list<string>
     */
    public static function hooks(): array
    {
        return ['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices'];
    }

    /**
     * Run last on `in_admin_header`, which fires just before WordPress prints
     * the notices, so a notice hooked at any time before then is removed.
     */
    public static function boot(): void
    {
        add_action('in_admin_header', [self::class, 'remove'], PHP_INT_MAX);
    }

    /**
     * Remove every callback from the notice actions for an Auditor.
     *
     * A notice's "dismiss" link or button writes, so the guard refuses it and
     * the notice would come back on every screen.
     */
    public static function remove(): void
    {
        if (! Session::is_auditor()) {
            return;
        }

        foreach (self::hooks() as $hook) {
            remove_all_actions($hook);
        }
    }
}
