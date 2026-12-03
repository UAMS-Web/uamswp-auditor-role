<?php

/**
 * UAMSWeb\AuditorRole\AdminBar, with WordPress mocked: the badge for an Auditor
 * and for another role (#17), and every admin bar node but core's kept ones
 * removed for an Auditor only (the "+ New" (#50), FacetWP Cache (#76) and
 * comments (#61) menus among them).
 *
 * Mutation-clean under `composer mutate -- --path=includes/AdminBar.php`, with
 * no equivalent mutants.
 *
 * @see includes/AdminBar.php
 */

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery\MockInterface;
use UAMSWeb\AuditorRole\AdminBar;

/**
 * A double of core's admin bar. Mockery declares the class when WordPress is
 * not loaded, so the badge's instanceof check sees a real WP_Admin_Bar.
 */
function uamswp_auditor_role_g1_bar(): MockInterface
{
    return Mockery::mock(WP_Admin_Bar::class);
}

beforeEach(function (): void {
    uamswp_auditor_role_reset();
    Functions\when('__')->returnArg();
    Functions\when('esc_html__')->alias(static fn (string $text): string => 'escaped:'.$text);
});

it('hooks the badge first, the removal last before the bar prints, and the style on both admin and front end', function (): void {
    Actions\expectAdded('admin_bar_menu')->once()->with([AdminBar::class, 'add_badge'], 0);
    Actions\expectAdded('wp_before_admin_bar_render')->once()->with([AdminBar::class, 'remove_late'], PHP_INT_MAX);
    Actions\expectAdded('admin_enqueue_scripts')->once()->with([AdminBar::class, 'add_style']);
    Actions\expectAdded('wp_enqueue_scripts')->once()->with([AdminBar::class, 'add_style']);

    AdminBar::boot();
});

it('adds the escaped badge for an Auditor', function (): void {
    uamswp_auditor_role_as(true);
    $bar = uamswp_auditor_role_g1_bar();
    $bar->shouldReceive('add_node')->once()->with([
        'id' => 'uamswp-auditor-role-badge',
        'title' => 'escaped:Read-only audit mode',
        'meta' => [
            'title' => 'This account can view but not change anything. Changes are refused and recorded.',
        ],
    ]);

    AdminBar::add_badge($bar);
});

it('adds no badge for another role', function (): void {
    uamswp_auditor_role_as(false);
    $bar = uamswp_auditor_role_g1_bar();
    $bar->shouldReceive('add_node')->never();

    AdminBar::add_badge($bar);
});

it('adds nothing when it is not given an admin bar', function (): void {
    uamswp_auditor_role_as(true);
    Functions\expect('esc_html__')->never();

    AdminBar::add_badge(new stdClass);
});

it('colors the badge for an Auditor when the admin bar shows', function (): void {
    uamswp_auditor_role_as(true);
    Functions\when('is_admin_bar_showing')->justReturn(true);
    Functions\expect('wp_add_inline_style')->once()->with(
        'admin-bar',
        '#wpadminbar #wp-admin-bar-uamswp-auditor-role-badge > .ab-item{background:#9a3412;color:#fff;font-weight:600}'
    );

    AdminBar::add_style();
});

it('adds no style when the admin bar is hidden or the user is another role', function (bool $auditor, bool $showing): void {
    uamswp_auditor_role_as($auditor);
    Functions\when('is_admin_bar_showing')->justReturn($showing);
    Functions\expect('wp_add_inline_style')->never();

    AdminBar::add_style();
})->with([
    'auditor, bar hidden' => [true, false],
    'another role, bar showing' => [false, true],
]);

/**
 * A node as WP_Admin_Bar::get_nodes() returns it.
 */
function uamswp_auditor_role_g1_node(string $id, string|false $parent = false): stdClass
{
    return (object) ['id' => $id, 'parent' => $parent];
}

/**
 * The bar of a multisite admin screen: core's nodes, the badge, and the
 * plugins' menus seen on uamshealth.dev.
 *
 * @return array<array-key, mixed>
 */
function uamswp_auditor_role_g1_nodes(): array
{
    $nodes = [];

    foreach ([
        ['menu-toggle', false], ['wp-logo', false], ['about', 'wp-logo'], ['wp-logo-external', 'wp-logo'], ['wporg', 'wp-logo-external'],
        ['my-sites', false], ['my-sites-list', 'my-sites'], ['blog-1', 'my-sites-list'], ['blog-1-d', 'blog-1'],
        ['site-name', false], ['dashboard', 'site-name'], ['view-site', 'site-name'], ['plugins', 'site-name'], ['edit-site', 'site-name'],
        ['customize', false], ['updates', false], ['comments', false], ['command-palette', false],
        ['new-content', false], ['new-post', 'new-content'],
        ['edit', false], ['view', false], ['preview', false], ['archive', false],
        ['seopress', false], ['seopress_custom_sub_menu_titles', 'seopress'], ['wp-mail-smtp-menu', false], ['fwp-cache', false],
        ['top-secondary', false], ['my-account', 'top-secondary'], ['user-actions', 'my-account'], ['logout', 'user-actions'],
        ['search', 'top-secondary'], ['recovery-mode', 'top-secondary'], ['plugin-secondary', 'top-secondary'],
        ['uamswp-auditor-role-badge', false],
    ] as [$id, $parent]) {
        $nodes[$id] = uamswp_auditor_role_g1_node($id, $parent);
    }

    return $nodes;
}

/**
 * A bar that answers get_nodes() and records each node removed.
 *
 * @param  list<string>  $removed
 */
function uamswp_auditor_role_g1_recording_bar(mixed $nodes, array &$removed): MockInterface
{
    $bar = uamswp_auditor_role_g1_bar();
    $bar->shouldReceive('get_nodes')->andReturn($nodes);
    $bar->shouldReceive('remove_node')->andReturnUsing(static function (string $id) use (&$removed): void {
        $removed[] = $id;
    });

    return $bar;
}

it('keeps core\'s nodes and the badge for an Auditor and removes every other node', function (): void {
    uamswp_auditor_role_as(true);
    $removed = [];

    AdminBar::remove_nodes(uamswp_auditor_role_g1_recording_bar(uamswp_auditor_role_g1_nodes(), $removed));

    expect($removed)->toBe([
        'edit-site', 'customize', 'updates', 'comments', 'new-content', 'new-post',
        'seopress', 'seopress_custom_sub_menu_titles', 'wp-mail-smtp-menu', 'fwp-cache', 'plugin-secondary',
    ]);
});

it('removes nothing for another role', function (): void {
    uamswp_auditor_role_as(false);
    $bar = uamswp_auditor_role_g1_bar();
    $bar->shouldReceive('get_nodes')->never();
    $bar->shouldReceive('remove_node')->never();

    AdminBar::remove_nodes($bar);
});

it('removes nothing when it is not given an admin bar', function (): void {
    uamswp_auditor_role_as(true);
    $bar = Mockery::mock();
    $bar->shouldReceive('remove_node')->never();

    AdminBar::remove_nodes($bar);
});

it('removes nothing when the bar has no nodes', function (): void {
    uamswp_auditor_role_as(true);
    $removed = [];

    AdminBar::remove_nodes(uamswp_auditor_role_g1_recording_bar(null, $removed));

    expect($removed)->toBe([]);
});

it('removes a numeric ID, a node that is not an object, one with no parent, and a parent loop', function (): void {
    uamswp_auditor_role_as(true);
    $removed = [];
    $nodes = [
        '42' => uamswp_auditor_role_g1_node('42'),
        'odd' => 'not a node',
        'bare' => (object) ['id' => 'bare'],
        'loop-a' => uamswp_auditor_role_g1_node('loop-a', 'loop-b'),
        'loop-b' => uamswp_auditor_role_g1_node('loop-b', 'loop-a'),
        'my-account' => uamswp_auditor_role_g1_node('my-account'),
        'under-account' => uamswp_auditor_role_g1_node('under-account', 'my-account'),
    ];

    AdminBar::remove_nodes(uamswp_auditor_role_g1_recording_bar($nodes, $removed));

    expect($removed)->toBe(['42', 'odd', 'bare', 'loop-a', 'loop-b']);
});

it('keeps the nodes a deployment adds through the filter, and the defaults when the filter answers nonsense', function (mixed $answer, array $removed): void {
    uamswp_auditor_role_as(true);
    Brain\Monkey\Filters\expectApplied('uamswp_auditor_role_admin_bar_nodes')->once()->with(AdminBar::kept_nodes())->andReturn($answer);
    $got = [];
    $nodes = ['seopress' => uamswp_auditor_role_g1_node('seopress'), 'search' => uamswp_auditor_role_g1_node('search', 'top-secondary'), '42' => uamswp_auditor_role_g1_node('42')];

    AdminBar::remove_nodes(uamswp_auditor_role_g1_recording_bar($nodes, $got));

    expect($got)->toBe($removed);
})->with([
    'SEOPress added' => [array_merge(AdminBar::kept_nodes(), ['seopress']), ['42']],
    'not a list' => ['seopress', ['seopress', '42']],
    'entries that are not strings' => [array_merge(AdminBar::kept_nodes(), [42, ['seopress']]), ['seopress', '42']],
]);

it('removes the nodes from the global admin bar just before it prints', function (): void {
    uamswp_auditor_role_as(true);
    $removed = [];
    $GLOBALS['wp_admin_bar'] = uamswp_auditor_role_g1_recording_bar(['seopress' => uamswp_auditor_role_g1_node('seopress')], $removed);

    AdminBar::remove_late();

    expect($removed)->toBe(['seopress']);
    unset($GLOBALS['wp_admin_bar']);
});

it('lists the nodes and menus an Auditor keeps', function (): void {
    expect(AdminBar::kept_nodes())->toBe([
        'menu-toggle', 'top-secondary', 'site-name', 'dashboard', 'view-site', 'plugins', 'command-palette',
        'edit', 'view', 'preview', 'archive', 'search', 'recovery-mode', 'uamswp-auditor-role-badge',
    ])
        ->and(AdminBar::kept_trees())->toBe(['wp-logo', 'my-sites', 'my-account'])
        ->and(AdminBar::FILTER)->toBe('uamswp_auditor_role_admin_bar_nodes');
});
