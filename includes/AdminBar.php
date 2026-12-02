<?php

/**
 * The "Read-only audit mode" badge in the admin bar, so a refused save is never a surprise.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole;

use WP_Admin_Bar;

defined('ABSPATH') || exit;

final class AdminBar
{
    /** The node ID. */
    public const NODE = 'uamswp-auditor-role-badge';

    /** The filter that adds admin bar nodes an Auditor keeps. */
    public const FILTER = 'uamswp_auditor_role_admin_bar_nodes';

    /**
     * The admin bar nodes an Auditor keeps, each by its own ID: WordPress
     * core's toggle, site menu, command palette, view and edit links, search,
     * recovery-mode notice and the badge. Every other node is removed: a
     * plugin's menu, a theme's, and core's "+ New", comments, updates,
     * Customizer and Site Editor items, none of which the role can act on.
     *
     * A method, not a constant, so each entry is a line a test is seen to cover.
     *
     * @return list<string>
     */
    public static function kept_nodes(): array
    {
        return [
            'menu-toggle',
            'top-secondary',
            'site-name',
            'dashboard',
            'view-site',
            'plugins',
            'command-palette',
            'edit',
            'view',
            'preview',
            'archive',
            'search',
            'recovery-mode',
            self::NODE,
        ];
    }

    /**
     * The core menus an Auditor keeps with everything under them: the
     * WordPress logo's links, My Sites with one entry per site, and the
     * account menu with its profile and sign-out links.
     *
     * @return list<string>
     */
    public static function kept_trees(): array
    {
        return ['wp-logo', 'my-sites', 'my-account'];
    }

    public static function boot(): void
    {
        add_action('admin_bar_menu', [self::class, 'add_badge'], 0);
        add_action('wp_before_admin_bar_render', [self::class, 'remove_late'], PHP_INT_MAX);
        add_action('admin_enqueue_scripts', [self::class, 'add_style']);
        add_action('wp_enqueue_scripts', [self::class, 'add_style']);
    }

    /**
     * Add the badge for an Auditor.
     */
    public static function add_badge(mixed $bar): void
    {
        if (! $bar instanceof WP_Admin_Bar || ! Session::is_auditor()) {
            return;
        }

        $bar->add_node([
            'id' => self::NODE,
            'title' => esc_html__('Read-only audit mode', 'uamswp-auditor-role'),
            'meta' => [
                'title' => __('This account can view but not change anything. Changes are refused and recorded.', 'uamswp-auditor-role'),
            ],
        ]);
    }

    /**
     * Take the nodes out of the global admin bar just before it is printed,
     * after every plugin has added its own, including those that add theirs
     * on this same action.
     */
    public static function remove_late(): void
    {
        global $wp_admin_bar;

        self::remove_nodes($wp_admin_bar);
    }

    /**
     * Remove every node an Auditor does not keep: one not listed in
     * kept_nodes() and not under a menu in kept_trees().
     */
    public static function remove_nodes(mixed $bar): void
    {
        if (! $bar instanceof WP_Admin_Bar || ! Session::is_auditor()) {
            return;
        }

        $nodes = $bar->get_nodes();

        if (! is_array($nodes)) {
            return;
        }

        // A numeric ID becomes an integer array key, so the IDs are kept apart as strings.
        $ids = [];
        $parents = [];

        foreach ($nodes as $id => $node) {
            $parent = is_object($node) ? ($node->parent ?? false) : false;
            $ids[] = (string) $id;
            $parents[$id] = is_string($parent) ? $parent : '';
        }

        $defaults = self::kept_nodes();
        $kept = apply_filters(self::FILTER, $defaults);
        $kept = is_array($kept) ? $kept : $defaults;

        foreach ($ids as $id) {
            if (! in_array($id, $kept, true) && ! self::in_kept_tree($id, $parents)) {
                $bar->remove_node($id);
            }
        }
    }

    /**
     * Whether a node is, or sits under, a menu in kept_trees(). The walk takes
     * at most one step per node, so a parent loop a plugin made cannot hang it.
     *
     * @param  array<array-key, string>  $parents  Each node's parent, '' for a top-level node.
     */
    public static function in_kept_tree(string $id, array $parents): bool
    {
        $current = $id;

        foreach ($parents as $ignored) {
            if (in_array($current, self::kept_trees(), true)) {
                return true;
            }

            $current = $parents[$current] ?? '';
        }

        return false;
    }

    /**
     * Color the badge so it stands out from the menu items around it.
     */
    public static function add_style(): void
    {
        if (! Session::is_auditor() || ! is_admin_bar_showing()) {
            return;
        }

        wp_add_inline_style(
            'admin-bar',
            '#wpadminbar #wp-admin-bar-'.self::NODE.' > .ab-item{background:#9a3412;color:#fff;font-weight:600}'
        );
    }
}
