<?php

/**
 * The super-admin screen under Network Admin > Settings: the log of every site
 * as one CSV, the login sync and the role refresh, so none of them needs WP-CLI.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

use WP_User;

defined('ABSPATH') || exit;

final class NetworkTools
{
    /** The menu and page slug. */
    public const PAGE = 'uamswp-auditor-network';

    /** The capability every tool needs. The role never holds it (Role::never_granted()). */
    public const CAP = 'manage_network_options';

    /** The admin-post action and nonce action for the all-sites CSV export. */
    public const EXPORT = 'uamswp_auditor_role_network_export';

    /** The admin-post action and nonce action for the login sync. */
    public const SYNC = 'uamswp_auditor_role_network_sync';

    /** The admin-post action and nonce action for the role refresh. */
    public const REFRESH = 'uamswp_auditor_role_network_refresh';

    /** The nonce field name. */
    public const NONCE = 'uamswp_auditor_role_nonce';

    /**
     * Sends one response header. Null in production, which calls header(); the
     * tests set a recorder, because PHP's CLI records no header.
     */
    public static ?\Closure $send_header = null;

    /**
     * Ends the request after the CSV stream or the redirect. Null in
     * production, which exits; the tests set a callable that throws.
     */
    public static ?\Closure $terminate = null;

    public static function boot(): void
    {
        add_action('network_admin_menu', [self::class, 'register_page']);
        add_action('admin_post_'.self::EXPORT, [self::class, 'handle_export']);
        add_action('admin_post_'.self::SYNC, [self::class, 'handle_sync']);
        add_action('admin_post_'.self::REFRESH, [self::class, 'handle_refresh']);
    }

    /**
     * Add the page under Network Admin > Settings.
     */
    public static function register_page(): void
    {
        add_submenu_page(
            'settings.php',
            __('Auditor tools', 'uamswp-auditor-role'),
            __('Auditor', 'uamswp-auditor-role'),
            self::CAP,
            self::PAGE,
            [self::class, 'render_page']
        );
    }

    /**
     * The result notice for a finished tool, read from the redirect's query, or
     * an empty string.
     *
     * @param  array<array-key, mixed>  $query
     */
    public static function notice(array $query): string
    {
        $done = isset($query['done']) && is_string($query['done']) ? $query['done'] : '';
        $count = isset($query['count']) && is_numeric($query['count']) ? max(0, (int) $query['count']) : 0;

        return match ($done) {
            /* translators: %s: number of site memberships added */
            'synced' => sprintf(_n('Logins synced: added to %s site.', 'Logins synced: added to %s sites.', $count, 'uamswp-auditor-role'), number_format_i18n($count)),
            /* translators: %s: number of sites */
            'refreshed' => sprintf(_n('Rewrote the Auditor role on %s site.', 'Rewrote the Auditor role on %s sites.', $count, 'uamswp-auditor-role'), number_format_i18n($count)),
            'no-logins' => __('UAMSWP_AUDITOR_ROLE_LOGINS names no logins, so there is nothing to sync.', 'uamswp-auditor-role'),
            'unknown-login' => __('No user has that login. Nothing was exported.', 'uamswp-auditor-role'),
            default => '',
        };
    }

    /**
     * Print the screen. Every dynamic value is escaped where it is printed.
     */
    public static function render_page(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'uamswp-auditor-role'), 403);
        }

        // A read of the redirect's result, matched against fixed values in notice().
        $notice = self::notice(wp_unslash($_GET)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $logins = Network::logins();
        $post = admin_url('admin-post.php');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php if ($notice !== '') { ?>
                <div class="notice notice-info is-dismissible"><p><?php echo esc_html($notice); ?></p></div>
            <?php } ?>

            <h2><?php esc_html_e('Export the log of every site', 'uamswp-auditor-role'); ?></h2>
            <p><?php esc_html_e('One CSV with the activity log rows of every site that has the log, under one header row. Times are UTC. Leave a field empty to include everything.', 'uamswp-auditor-role'); ?></p>
            <form method="post" action="<?php echo esc_url($post); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::EXPORT); ?>">
                <?php wp_nonce_field(self::EXPORT, self::NONCE); ?>
                <label for="uamswp-auditor-network-login"><?php esc_html_e('Auditor login', 'uamswp-auditor-role'); ?></label>
                <input type="text" id="uamswp-auditor-network-login" name="login" value="">
                <label for="uamswp-auditor-network-from"><?php esc_html_e('From', 'uamswp-auditor-role'); ?></label>
                <input type="date" id="uamswp-auditor-network-from" name="from" value="">
                <label for="uamswp-auditor-network-to"><?php esc_html_e('To', 'uamswp-auditor-role'); ?></label>
                <input type="date" id="uamswp-auditor-network-to" name="to" value="">
                <label for="uamswp-auditor-network-event"><?php esc_html_e('Event', 'uamswp-auditor-role'); ?></label>
                <select id="uamswp-auditor-network-event" name="event">
                    <option value=""><?php esc_html_e('All', 'uamswp-auditor-role'); ?></option>
                    <?php foreach (Log::events() as $event) { ?>
                        <option value="<?php echo esc_attr($event); ?>"><?php echo esc_html($event); ?></option>
                    <?php } ?>
                </select>
                <?php submit_button(__('Export as CSV', 'uamswp-auditor-role'), 'secondary', '', false); ?>
            </form>

            <h2><?php esc_html_e('Add the auditor logins to every site', 'uamswp-auditor-role'); ?></h2>
            <p><?php esc_html_e('New sites get the logins when they are created, and an existing site when the auditor signs in or visits it. This adds them to every existing site now.', 'uamswp-auditor-role'); ?></p>
            <?php if ($logins === []) { ?>
                <p><?php esc_html_e('UAMSWP_AUDITOR_ROLE_LOGINS names no logins.', 'uamswp-auditor-role'); ?></p>
            <?php } else { ?>
                <p><?php echo esc_html(implode(', ', $logins)); ?></p>
                <form method="post" action="<?php echo esc_url($post); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::SYNC); ?>">
                    <?php wp_nonce_field(self::SYNC, self::NONCE); ?>
                    <?php submit_button(__('Sync logins to every site', 'uamswp-auditor-role'), 'secondary', '', false); ?>
                </form>
            <?php } ?>

            <h2><?php esc_html_e('Rewrite the Auditor role on every site', 'uamswp-auditor-role'); ?></h2>
            <p><?php esc_html_e('Each site rewrites the role on its next page load after a plugin update. This rewrites it on every site now.', 'uamswp-auditor-role'); ?></p>
            <form method="post" action="<?php echo esc_url($post); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::REFRESH); ?>">
                <?php wp_nonce_field(self::REFRESH, self::NONCE); ?>
                <?php submit_button(__('Rewrite the role on every site', 'uamswp-auditor-role'), 'secondary', '', false); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Stream the filtered rows of every site as one CSV: capability first,
     * then the nonce, then the login.
     */
    public static function handle_export(): void
    {
        self::authorize(self::EXPORT);

        // The nonce was verified above; each value is validated before use.
        $raw = wp_unslash($_POST); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
        $login = isset($raw['login']) && is_string($raw['login']) ? sanitize_user($raw['login']) : '';
        $user_id = 0;

        if ($login !== '') {
            $user = get_user_by('login', $login);

            if (! $user instanceof WP_User) {
                self::finish('unknown-login', 0);
            }

            $user_id = $user->ID;
        }

        $filters = LogQuery::filters([
            'user_id' => $user_id,
            'from' => $raw['from'] ?? null,
            'to' => $raw['to'] ?? null,
            'event' => $raw['event'] ?? null,
        ]);

        nocache_headers();
        self::send_header('Content-Type: text/csv; charset=utf-8');
        self::send_header('Content-Disposition: attachment; filename="auditor-log-all-sites-'.gmdate('Y-m-d').'.csv"');

        $out = fopen('php://output', 'w');

        // Left open: the request ends right after the stream, which closes it.
        if (is_resource($out)) {
            $header = true;

            foreach (Report::site_ids() as $blog_id) {
                switch_to_blog($blog_id);

                try {
                    if (get_option(Log::OPTION) === Log::SCHEMA) {
                        LogQuery::write_csv($out, $filters, $header);
                        $header = false;
                    }
                } finally {
                    restore_current_blog();
                }
            }
        }

        self::terminate();
    }

    /**
     * Add every configured login to every site: capability first, then the nonce.
     */
    public static function handle_sync(): void
    {
        self::authorize(self::SYNC);

        if (Network::logins() === []) {
            self::finish('no-logins', 0);
        }

        self::finish('synced', array_sum(Network::sync_all()));
    }

    /**
     * Rewrite the role on every site: capability first, then the nonce.
     */
    public static function handle_refresh(): void
    {
        self::authorize(self::REFRESH);

        $ids = Report::site_ids();

        foreach ($ids as $blog_id) {
            switch_to_blog($blog_id);

            try {
                Role::register();
            } finally {
                restore_current_blog();
            }
        }

        self::finish('refreshed', count($ids));
    }

    /**
     * Refuse anyone without the capability, then verify the tool's nonce.
     */
    private static function authorize(string $action): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to do that.', 'uamswp-auditor-role'), 403);
        }

        check_admin_referer($action, self::NONCE);
    }

    /**
     * Go back to the screen with a tool's result.
     */
    private static function finish(string $done, int $count): never
    {
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'done' => $done, 'count' => $count], network_admin_url('settings.php')));
        self::terminate();
    }

    /**
     * Send one response header.
     */
    private static function send_header(string $header): void
    {
        (self::$send_header ?? header(...))($header);
    }

    /**
     * End the request.
     */
    private static function terminate(): never
    {
        (self::$terminate ?? static function (): never {
            exit;
        })();

        exit;
    }
}
