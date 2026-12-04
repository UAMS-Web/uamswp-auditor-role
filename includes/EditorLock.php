<?php

/**
 * Makes the editor that Editor opens read as read-only to an Auditor: saving
 * and autosave locked in the block editor, every field disabled in the
 * classic editor, a banner on both, no "Leave site?" prompt, no edit lock or
 * autosave clean-up written on load, custom fields hidden outside the post
 * types whose content they are, and the post password masked.
 *
 * None of this is the guard. A save that gets past the screen is still
 * refused by RequestGuard and DatabaseGuard.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

use WP_Post;
use WP_REST_Response;

defined('ABSPATH') || exit;

final class EditorLock
{
    /** The name the block editor's save and autosave locks are held under, and the banner's id. */
    public const LOCK = 'uamswp-auditor-role';

    /** The filter that lists the post types whose custom fields stay shown. */
    public const FIELD_TYPES_FILTER = 'uamswp_auditor_role_editor_field_types';

    /**
     * Stops every other `beforeunload` listener, so leaving the editor after
     * typing asks nothing. Printed in the head before any script loads:
     * listeners on the window run in the order they were added, and jQuery
     * adds its own as soon as a script binds one.
     */
    public const UNLOAD_SCRIPT = <<<'JS'
window.addEventListener('beforeunload', function (event) {
    event.stopImmediatePropagation();
}, true);
JS;

    /**
     * Locks saving and autosave in the block editor and shows the banner.
     * `%s` is the banner text, JSON-encoded.
     */
    public const BLOCK_SCRIPT = <<<'JS'
wp.domReady(function () {
    var lock = 'uamswp-auditor-role';
    var editor = wp.data.dispatch('core/editor');
    editor.lockPostSaving(lock);
    editor.lockPostAutosaving(lock);
    wp.data.dispatch('core/notices').createNotice('warning', %s, { id: lock, isDismissible: false });
});
JS;

    /**
     * Hides the block editor's "+" button, which opens the block inserter.
     * The block list is locked, so it could add nothing, and an open inserter
     * reads as an editor that can. `!important`, since the button's own
     * component styles set its display with a more specific selector.
     */
    public const BLOCK_STYLE = '.editor-document-tools__inserter-toggle{display:none!important}';

    /**
     * Disables every field of the classic editor's form, hides the links
     * that act like buttons, makes each visual editor read-only, takes out
     * the publishing actions, and shows the banner. Fields and editors that
     * scripts add later (ACF builds many once the page loads) are caught on
     * load, and editors added after that as they start. The first `%s` is the
     * selector of the links to hide and the second the banner text, both
     * JSON-encoded.
     */
    public const CLASSIC_SCRIPT = <<<'JS'
(function () {
    var form = document.getElementById('post');
    if (!form) {
        return;
    }
    var lock = function () {
        form.querySelectorAll('input, textarea, select, button').forEach(function (field) {
            if (field.type !== 'hidden') {
                field.disabled = true;
            }
        });
        form.querySelectorAll(%s).forEach(function (link) {
            link.style.display = 'none';
        });
        if (window.tinymce) {
            window.tinymce.editors.forEach(function (editor) {
                if (editor.initialized) {
                    editor.setMode('readonly');
                }
            });
        }
    };
    if (window.tinymce) {
        window.tinymce.on('AddEditor', function (event) {
            event.editor.on('init', function () {
                event.editor.setMode('readonly');
            });
        });
    }
    var actions = document.getElementById('major-publishing-actions');
    if (actions) {
        actions.remove();
    }
    var banner = document.createElement('div');
    banner.className = 'notice notice-warning';
    banner.id = 'uamswp-auditor-role-banner';
    var text = document.createElement('p');
    text.textContent = %s;
    banner.appendChild(text);
    form.parentNode.insertBefore(banner, form);
    lock();
    window.addEventListener('load', function () {
        lock();
        window.setTimeout(lock, 1000);
    });
})();
JS;

    /**
     * The links in the classic editor's form that act like buttons: they add,
     * edit or preview rather than read, and a link cannot be disabled, so
     * they are hidden. Preview Changes, the Publish box's inline Edit links,
     * the permalink Edit button, ACF's add and remove buttons for rows and
     * layouts, and a taxonomy's "+ Add New" link. ACF's tabs and the Browse
     * revisions link stay, since they only read.
     *
     * @return list<string>
     */
    public static function acting_links(): array
    {
        return [
            '#post-preview',
            '.edit-post-status',
            '.edit-visibility',
            '.edit-timestamp',
            '#edit-slug-buttons',
            '.acf-button',
            '[data-event="add-row"]',
            '[data-event="remove-row"]',
            '[data-name="add-layout"]',
            '[data-name="remove-layout"]',
            '[data-name="duplicate-layout"]',
            '.taxonomy-add-new',
            '.wp-hidden-children',
        ];
    }

    public static function boot(): void
    {
        add_action('admin_print_scripts-post.php', [self::class, 'print_unload_script'], 0);
        add_action('enqueue_block_editor_assets', [self::class, 'add_block_script']);
        add_action('admin_footer-post.php', [self::class, 'print_classic_script']);
        add_filter('block_editor_settings_all', [self::class, 'lock_blocks'], PHP_INT_MAX);
        add_filter('update_post_metadata', [self::class, 'skip_edit_lock'], 0, 3);
        add_filter('add_post_metadata', [self::class, 'skip_edit_lock'], 0, 3);
        add_filter('pre_delete_post', [self::class, 'skip_delete'], 0, 2);
        add_action('add_meta_boxes', [self::class, 'remove_field_boxes'], PHP_INT_MAX);
        add_filter('edit_post_password', [self::class, 'mask_password'], PHP_INT_MAX);
        add_action('rest_api_init', [self::class, 'hook_rest_password']);
    }

    /**
     * Whether the screen lock applies: an Auditor, with the editor on.
     */
    public static function applies(): bool
    {
        return Session::is_auditor() && Editor::enabled();
    }

    /**
     * The banner's text.
     */
    public static function banner(): string
    {
        return __('Read-only audit mode. Nothing here can be saved.', 'uamswp-auditor-role');
    }

    /**
     * A text as a JavaScript string literal, or an empty string literal if it
     * cannot be encoded.
     */
    public static function js_string(string $text): string
    {
        $json = wp_json_encode($text);

        return is_string($json) ? $json : '""';
    }

    /**
     * Print the unload stopper in the head of the edit screen, block or
     * classic, before any script.
     */
    public static function print_unload_script(): void
    {
        if (! self::applies()) {
            return;
        }

        wp_print_inline_script_tag(self::UNLOAD_SCRIPT);
    }

    /**
     * Add the save lock and the banner to the block editor, and hide its "+"
     * button.
     */
    public static function add_block_script(): void
    {
        if (! self::applies()) {
            return;
        }

        wp_add_inline_script('wp-edit-post', sprintf(self::BLOCK_SCRIPT, self::js_string(self::banner())));
        wp_add_inline_style('wp-edit-post', self::BLOCK_STYLE);
    }

    /**
     * Print the field lock on the classic editor. The block editor's screen
     * is the same `post.php`, so it is skipped there.
     */
    public static function print_classic_script(): void
    {
        if (! self::applies()) {
            return;
        }

        $screen = get_current_screen();

        if ($screen === null || $screen->is_block_editor()) {
            return;
        }

        wp_print_inline_script_tag(sprintf(self::CLASSIC_SCRIPT, self::js_string(implode(', ', self::acting_links())), self::js_string(self::banner())));
    }

    /**
     * Lock the block list for an Auditor: no block can be added, moved or
     * removed. Other values pass through.
     */
    public static function lock_blocks(mixed $settings): mixed
    {
        if (! is_array($settings) || ! self::applies()) {
            return $settings;
        }

        $settings['templateLock'] = 'all';

        return $settings;
    }

    /**
     * Report the edit lock as written, without writing it, while an Auditor
     * reads the editor. Opening a post takes the lock, and the database
     * guard would refuse the write and log it on every open.
     */
    public static function skip_edit_lock(mixed $check, mixed $object_id, mixed $meta_key): mixed
    {
        if ($meta_key !== '_edit_lock' || ! self::applies() || ! Editor::is_editor_read()) {
            return $check;
        }

        return true;
    }

    /**
     * Skip one delete while an Auditor opens a post: opening a draft deletes
     * its autosave when the autosave is older than the post, which the
     * database guard would refuse and log. Only that autosave, of the post
     * being opened, on the edit screen; every other delete still reaches the
     * guard and is refused and logged.
     */
    public static function skip_delete(mixed $delete, mixed $post): mixed
    {
        if (! $post instanceof WP_Post || ! self::applies() || ! Editor::is_editor_read() || ! Editor::is_edit_screen()) {
            return $delete;
        }

        // Only checked as a number and cast to an int below.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $opened = $_GET['post'] ?? null;

        if (! is_numeric($opened)) {
            return $delete;
        }

        // wp_is_post_autosave() answers the autosave's post ID, never 0, or false.
        return wp_is_post_autosave($post) === (int) $opened ? false : $delete;
    }

    /**
     * The post types whose custom fields stay shown: UAMSWP Find-a-Doc's
     * providers and locations, whose content is those fields. A deployment
     * adds or removes types through the filter.
     *
     * @return list<string>
     */
    public static function field_types(): array
    {
        $defaults = [
            'provider',
            'location',
        ];

        $types = apply_filters('uamswp_auditor_role_editor_field_types', $defaults);

        return is_array($types) ? array_values(array_filter($types, is_string(...))) : $defaults;
    }

    /**
     * Take the custom field boxes off the editor for an Auditor: core's
     * Custom Fields box and every ACF field group box, except on the post
     * types field_types() keeps.
     */
    public static function remove_field_boxes(mixed $post_type): void
    {
        global $wp_meta_boxes;

        if (! is_string($post_type) || ! self::applies() || in_array($post_type, self::field_types(), true)) {
            return;
        }

        if (! is_array($wp_meta_boxes) || ! isset($wp_meta_boxes[$post_type]) || ! is_array($wp_meta_boxes[$post_type])) {
            return;
        }

        // Core's contexts are named (`normal`, `side`, `advanced`), so a numbered one is skipped.
        foreach ($wp_meta_boxes[$post_type] as $context => $priorities) {
            if (! is_string($context) || ! is_array($priorities)) {
                continue;
            }

            foreach ($priorities as $boxes) {
                if (! is_array($boxes)) {
                    continue;
                }

                foreach (array_keys($boxes) as $key) {
                    $id = (string) $key;

                    if (self::is_field_box($id)) {
                        remove_meta_box($id, $post_type, $context);
                    }
                }
            }
        }
    }

    /**
     * Whether a meta box shows custom fields: core's Custom Fields box, or an
     * ACF field group, whose box ids start `acf-group_`.
     */
    public static function is_field_box(string $id): bool
    {
        return $id === 'postcustom' || str_starts_with($id, 'acf-group_');
    }

    /**
     * Mask the post password the classic editor shows an Auditor.
     */
    public static function mask_password(mixed $password): mixed
    {
        if (! self::applies()) {
            return $password;
        }

        return Secrets::mask('post_password', $password);
    }

    /**
     * Mask the post password in each post type's REST response, which the
     * block editor reads.
     */
    public static function hook_rest_password(): void
    {
        foreach (get_post_types(['show_in_rest' => true]) as $type) {
            add_filter('rest_prepare_'.$type, [self::class, 'mask_rest_password'], PHP_INT_MAX);
        }
    }

    /**
     * Mask the `password` field of a REST response for an Auditor.
     */
    public static function mask_rest_password(mixed $response): mixed
    {
        if (! $response instanceof WP_REST_Response || ! self::applies()) {
            return $response;
        }

        $data = $response->get_data();

        if (! is_array($data) || ! isset($data['password'])) {
            return $response;
        }

        $data['password'] = Secrets::mask('post_password', $data['password']);
        $response->set_data($data);

        return $response;
    }
}
