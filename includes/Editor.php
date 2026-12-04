<?php

/**
 * Opens the post editor to an Auditor for reading, where a deployment turns
 * it on: `edit_post` and `edit_page` answer `read` on a page view of the edit
 * screen and on a REST read, so the editor loads the post. Every save is
 * still refused by RequestGuard and DatabaseGuard.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

use WP_Post;

defined('ABSPATH') || exit;

final class Editor
{
    /** The filter that turns the read-only editor on. Off unless it returns true. */
    public const FILTER = 'uamswp_auditor_role_editor';

    public static function boot(): void
    {
        add_filter('map_meta_cap', [self::class, 'map'], PHP_INT_MAX - 1, 4);
        add_filter('post_row_actions', [self::class, 'row_actions'], PHP_INT_MAX, 2);
        add_filter('page_row_actions', [self::class, 'row_actions'], PHP_INT_MAX, 2);
    }

    /**
     * Whether a deployment has turned the read-only editor on. Only a literal
     * true counts, so a filter that returns a truthy string or 1 leaves it off.
     */
    public static function enabled(): bool
    {
        return apply_filters('uamswp_auditor_role_editor', false) === true;
    }

    /**
     * Answer `edit_post` and `edit_page` with `read` for an Auditor, on a read
     * of the editor, for a post that opens. Every post type's own edit
     * capability resolves through these two. Everywhere else the check is
     * left alone: on a save, a list screen, AJAX and the front end.
     *
     * @return list<string>
     */
    public static function map(mixed $caps, mixed $cap, mixed $user_id, mixed $args): array
    {
        $caps = is_array($caps) ? array_values(array_filter($caps, is_string(...))) : [];

        if (($cap !== 'edit_post' && $cap !== 'edit_page') || ! is_int($user_id)) {
            return $caps;
        }

        if (! is_array($args) || ! isset($args[0]) || ! is_numeric($args[0])) {
            return $caps;
        }

        if (! Role::user_is_auditor(get_userdata($user_id)) || ! self::enabled() || ! self::is_editor_read()) {
            return $caps;
        }

        return self::opens((int) $args[0]) ? ['read'] : $caps;
    }

    /**
     * Whether the request reads the editor: a GET or HEAD that is either a
     * REST request or the edit screen itself (`post.php` with the `edit`
     * action), never AJAX.
     */
    public static function is_editor_read(): bool
    {
        if (! isset($_SERVER['REQUEST_METHOD']) || ! is_string($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $method = strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])));

        if ($method !== 'GET' && $method !== 'HEAD') {
            return false;
        }

        if (wp_doing_ajax()) {
            return false;
        }

        if (wp_is_serving_rest_request()) {
            return true;
        }

        return is_admin() && self::is_edit_screen();
    }

    /**
     * Whether this is `post.php` asked for the `edit` action.
     */
    public static function is_edit_screen(): bool
    {
        global $pagenow;

        // Read only to tell the edit screen from the others; the request guard checks the action.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (! isset($_GET['action']) || ! is_string($_GET['action'])) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $pagenow === 'post.php' && sanitize_key(wp_unslash($_GET['action'])) === 'edit';
    }

    /**
     * The statuses whose posts never open: a post in the trash, and an unsaved
     * auto-draft. A method, not a constant, so each entry is a line a test is
     * seen to cover.
     *
     * @return list<string>
     */
    public static function closed_statuses(): array
    {
        return [
            'trash',
            'auto-draft',
        ];
    }

    /**
     * Whether a post opens in the editor: it exists, its type has an edit
     * screen, and it is not in the trash or an auto-draft.
     */
    public static function opens(int $post_id): bool
    {
        $type_name = get_post_type($post_id);
        $status = get_post_status($post_id);

        if (! is_string($type_name) || ! is_string($status) || in_array($status, self::closed_statuses(), true)) {
            return false;
        }

        $type = get_post_type_object($type_name);

        return $type !== null && $type->show_ui === true;
    }

    /**
     * Add an "Edit" row action for an Auditor on the list screens, where the
     * editor is on and the post opens. Core adds its own only for a user who
     * passes `edit_post` on the list screen, which the role does not.
     */
    public static function row_actions(mixed $actions, mixed $post): mixed
    {
        if (! is_array($actions) || ! $post instanceof WP_Post || isset($actions['edit']) || ! Session::is_auditor() || ! self::enabled()) {
            return $actions;
        }

        if (! self::opens($post->ID)) {
            return $actions;
        }

        $url = add_query_arg(['post' => $post->ID, 'action' => 'edit'], admin_url('post.php'));

        return ['edit' => sprintf(
            '<a href="%s" aria-label="%s">%s</a>',
            esc_url($url),
            /* translators: %s: Post title. */
            esc_attr(sprintf(__('Open &#8220;%s&#8221; read-only', 'uamswp-auditor-role'), get_the_title($post))),
            esc_html__('Edit', 'uamswp-auditor-role')
        )] + $actions;
    }
}
