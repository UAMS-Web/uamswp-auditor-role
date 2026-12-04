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
    /** The filter that turns the read-only editor off. On unless it returns something other than true. */
    public const FILTER = 'uamswp_auditor_role_editor';

    /**
     * ACF's AJAX action that draws an ACF block's fields when the block is
     * selected. The handler only reads (ACF Pro 6.8.10, `pro/blocks.php`,
     * acf_ajax_fetch_block()). It checks `edit_post` when it is sent a
     * numeric post ID, and otherwise `acf/blocks/render_capability`, which
     * block_render_capability() denies to an Auditor, so the post must be one
     * that opens.
     */
    public const BLOCK_FETCH = 'acf/ajax/fetch-block';

    public static function boot(): void
    {
        add_filter('map_meta_cap', [self::class, 'map'], PHP_INT_MAX - 1, 4);
        add_filter('post_row_actions', [self::class, 'row_actions'], PHP_INT_MAX, 2);
        add_filter('page_row_actions', [self::class, 'row_actions'], PHP_INT_MAX, 2);
        add_filter('uamswp_auditor_role_ajax_actions', [self::class, 'ajax_actions']);
        add_filter('acf/blocks/render_capability', [self::class, 'block_render_capability'], PHP_INT_MAX);
    }

    /**
     * Deny ACF's block fetch an Auditor when it is not sent a numeric post
     * ID. ACF then checks this capability instead of `edit_post`, and its
     * default, `edit_theme_options`, is one the role holds. The post editor
     * always sends a numeric ID.
     */
    public static function block_render_capability(mixed $capability): mixed
    {
        return Session::is_auditor() ? 'do_not_allow' : $capability;
    }

    /**
     * Allow ACF's block fetch for an Auditor while the editor is on, so a
     * selected ACF block shows its fields. Other values pass through.
     */
    public static function ajax_actions(mixed $actions): mixed
    {
        if (! is_array($actions) || ! self::enabled() || in_array(self::BLOCK_FETCH, $actions, true)) {
            return $actions;
        }

        $actions[] = self::BLOCK_FETCH;

        return $actions;
    }

    /**
     * Whether the read-only editor is on. It is on unless a deployment turns
     * it off. Only a literal true counts, so a filter that returns false, a
     * truthy string or 1 turns it off.
     */
    public static function enabled(): bool
    {
        return apply_filters('uamswp_auditor_role_editor', true) === true;
    }

    /**
     * Answer `edit_post` and `edit_page` with `read` for an Auditor, on a read
     * of the editor, for a post that opens. Every post type's own edit
     * capability resolves through these two. Everywhere else the check is
     * left alone: on a save, a list screen, any other AJAX action and the
     * front end. `edit_comment` is denied to an Auditor outright.
     *
     * @return list<string>
     */
    public static function map(mixed $caps, mixed $cap, mixed $user_id, mixed $args): array
    {
        $caps = is_array($caps) ? array_values(array_filter($caps, is_string(...))) : [];

        if (! is_int($user_id)) {
            return $caps;
        }

        // Core resolves `edit_comment` through `edit_post` on the comment's
        // post, so the allowance below would let it pass, and with it the REST
        // API's edit view of comments: commenters' email and IP addresses, and
        // comments held for moderation. An Auditor never edits a comment.
        if ($cap === 'edit_comment') {
            return Role::user_is_auditor(get_userdata($user_id)) ? ['do_not_allow'] : $caps;
        }

        if ($cap !== 'edit_post' && $cap !== 'edit_page') {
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
     * Whether the request reads the editor: ACF's block fetch over AJAX, or a
     * GET or HEAD that is either a REST request or the edit screen itself
     * (`post.php` with the `edit` action). ACF sends its fetch as a POST; it
     * is the one AJAX action that counts.
     */
    public static function is_editor_read(): bool
    {
        if (wp_doing_ajax()) {
            return self::is_block_fetch();
        }

        if (! isset($_SERVER['REQUEST_METHOD']) || ! is_string($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $method = strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])));

        if ($method !== 'GET' && $method !== 'HEAD') {
            return false;
        }

        if (wp_is_serving_rest_request()) {
            return true;
        }

        return is_admin() && self::is_edit_screen();
    }

    /**
     * Whether the AJAX request is ACF's block fetch.
     */
    public static function is_block_fetch(): bool
    {
        // Compared, never used: the request guard has already checked the action against its list.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        return ($_REQUEST['action'] ?? null) === self::BLOCK_FETCH;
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
     * screen whose list screen is not hidden from the role, and it is not in
     * the trash or an auto-draft.
     */
    public static function opens(int $post_id): bool
    {
        $type_name = get_post_type($post_id);
        $status = get_post_status($post_id);

        if (! is_string($type_name) || ! is_string($status) || in_array($status, self::closed_statuses(), true)) {
            return false;
        }

        $type = get_post_type_object($type_name);

        if ($type === null || $type->show_ui !== true) {
            return false;
        }

        // A type whose list screen is hidden (form submissions, ACF's own
        // types, SEO logs) stays closed here too.
        return ! Screens::is_hidden('edit.php', ['post_type' => $type_name]);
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
