<?php

/**
 * UAMSWeb\AuditorRole\Editor, with WordPress mocked: where a deployment turns
 * it on, `edit_post` and `edit_page` answer `read` for an Auditor on a read of
 * the edit screen or a REST read, for a post that opens, and the list screens
 * offer an "Edit" row action.
 *
 * @see includes/Editor.php
 */

declare(strict_types=1);

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use UAMSWeb\AuditorRole\Editor;

/**
 * Turn the read-only editor on, or leave the filter returning something else.
 */
function uamswp_auditor_role_g8_enabled(mixed $value = true): void
{
    Filters\expectApplied(Editor::FILTER)->andReturn($value);
}

/**
 * The request: the edit screen read with GET unless a part is changed.
 */
function uamswp_auditor_role_g8_request(string $method = 'GET', bool $admin = true, bool $ajax = false, bool $rest = false, string $script = 'post.php', mixed $action = 'edit'): void
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $GLOBALS['pagenow'] = $script;
    unset($_GET['action'], $_REQUEST['action']);

    if ($action !== null) {
        $_GET['action'] = $action;
        $_REQUEST['action'] = $action;
    }

    Functions\when('is_admin')->justReturn($admin);
    Functions\when('wp_doing_ajax')->justReturn($ajax);
    Functions\when('wp_is_serving_rest_request')->justReturn($rest);
    Functions\when('wp_unslash')->returnArg();
    Functions\when('sanitize_key')->alias('strtolower');
}

/**
 * A post: its type, its status, and its type's object (null for none).
 */
function uamswp_auditor_role_g8_post(mixed $type = 'page', mixed $status = 'publish', ?bool $show_ui = true): void
{
    Functions\when('get_post_type')->justReturn($type);
    Functions\when('get_post_status')->justReturn($status);
    Functions\when('get_post_type_object')->justReturn($show_ui === null ? null : (object) ['show_ui' => $show_ui]);
}

/**
 * The lookups row_actions() reaches to build its link.
 */
function uamswp_auditor_role_g8_link(): void
{
    Functions\when('admin_url')->alias(static fn (string $path): string => 'https://example.test/wp-admin/'.$path);
    Functions\when('add_query_arg')->alias(static fn (array $args, string $url): string => $url.'?'.http_build_query($args));
    Functions\when('get_the_title')->justReturn('A <b>page</b>');
    Functions\when('__')->returnArg();
    Functions\when('esc_url')->alias(static fn (string $url): string => 'url:'.$url);
    Functions\when('esc_attr')->alias(static fn (string $text): string => 'attr:'.$text);
    Functions\when('esc_html__')->alias(static fn (string $text): string => 'html:'.$text);
}

beforeEach(function (): void {
    uamswp_auditor_role_reset();
    unset($_SERVER['REQUEST_METHOD'], $_GET['action'], $_REQUEST['action']);
});

afterEach(function (): void {
    unset($_SERVER['REQUEST_METHOD'], $_GET['action'], $_REQUEST['action']);
});

it('hooks the capability map before MetaCaps and the row actions last', function (): void {
    Filters\expectAdded('map_meta_cap')->once()->with([Editor::class, 'map'], PHP_INT_MAX - 1, 4);
    Filters\expectAdded('post_row_actions')->once()->with([Editor::class, 'row_actions'], PHP_INT_MAX, 2);
    Filters\expectAdded('page_row_actions')->once()->with([Editor::class, 'row_actions'], PHP_INT_MAX, 2);
    Filters\expectAdded('uamswp_auditor_role_ajax_actions')->once()->with([Editor::class, 'ajax_actions']);
    Filters\expectAdded('acf/blocks/render_capability')->once()->with([Editor::class, 'block_render_capability'], PHP_INT_MAX);

    Editor::boot();
});

it('is off unless the filter returns true itself', function (mixed $value, bool $expected): void {
    uamswp_auditor_role_g8_enabled($value);

    expect(Editor::enabled())->toBe($expected);
})->with([
    'true' => [true, true],
    'false' => [false, false],
    'one' => [1, false],
    'a string' => ['yes', false],
]);

it('is off when nothing filters it', function (): void {
    expect(Editor::enabled())->toBeFalse();
});

it('answers read for an Auditor reading the editor', function (string $cap, string $method, bool $admin, bool $rest, string $script): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request($method, $admin, false, $rest, $script);
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], $cap, 7, [12]))->toBe(['read'])
        ->and(Editor::map(['edit_others_pages'], $cap, 7, ['12']))->toBe(['read']);
})->with([
    'the edit screen' => ['edit_page', 'GET', true, false, 'post.php'],
    'a post on the edit screen' => ['edit_post', 'GET', true, false, 'post.php'],
    'a HEAD request' => ['edit_post', 'HEAD', true, false, 'post.php'],
    'a lower-case method' => ['edit_post', 'get', true, false, 'post.php'],
    'a REST read' => ['edit_post', 'GET', false, true, 'index.php'],
]);

it('answers read for ACF\'s block fetch, whatever its method', function (string $method): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request($method, true, true, false, 'admin-ajax.php', Editor::BLOCK_FETCH);
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], 'edit_post', 7, [12]))->toBe(['read'])
        ->and(Editor::is_block_fetch())->toBeTrue();
})->with(['POST', 'GET']);

it('reads no action as no block fetch', function (): void {
    uamswp_auditor_role_g8_request('POST', true, true, false, 'admin-ajax.php', null);

    expect(Editor::is_block_fetch())->toBeFalse()
        ->and(Editor::is_editor_read())->toBeFalse();
});

it('allows ACF\'s block fetch while the editor is on', function (): void {
    uamswp_auditor_role_g8_enabled();

    expect(Editor::ajax_actions(['heartbeat']))->toBe(['heartbeat', Editor::BLOCK_FETCH])
        ->and(Editor::ajax_actions(['heartbeat', Editor::BLOCK_FETCH]))->toBe(['heartbeat', Editor::BLOCK_FETCH]);
});

it('leaves the AJAX actions alone while the editor is off, and other values unchanged', function (mixed $enabled, mixed $actions): void {
    uamswp_auditor_role_g8_enabled($enabled);

    expect(Editor::ajax_actions($actions))->toBe($actions);
})->with([
    'off' => [false, ['heartbeat']],
    'a truthy value' => [1, ['heartbeat']],
    'not a list' => [true, 'heartbeat'],
]);

it('leaves the check alone outside a read of the editor', function (string $method, bool $admin, bool $ajax, bool $rest, string $script, mixed $action): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request($method, $admin, $ajax, $rest, $script, $action);
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], 'edit_post', 7, [12]))->toBe(['edit_others_pages'])
        ->and(Editor::is_editor_read())->toBeFalse();
})->with([
    'a save to the edit screen' => ['POST', true, false, false, 'post.php', 'editpost'],
    'a REST write' => ['POST', false, false, true, 'index.php', null],
    'a REST update' => ['PUT', false, false, true, 'index.php', null],
    'another AJAX action' => ['POST', true, true, false, 'admin-ajax.php', 'heartbeat'],
    'an AJAX action like the edit screen' => ['GET', true, true, false, 'admin-ajax.php', 'edit'],
    'AJAX that says it is REST' => ['GET', true, true, true, 'admin-ajax.php', null],
    'ACF\'s action off AJAX' => ['POST', true, false, false, 'post.php', Editor::BLOCK_FETCH],
    'a list screen' => ['GET', true, false, false, 'edit.php', null],
    'the edit screen with another action' => ['GET', true, false, false, 'post.php', 'trash'],
    'the edit screen with no action' => ['GET', true, false, false, 'post.php', null],
    'the edit screen with an action that is not a string' => ['GET', true, false, false, 'post.php', ['edit']],
    'post.php outside the admin' => ['GET', false, false, false, 'post.php', 'edit'],
    'the front end' => ['GET', false, false, false, 'index.php', null],
]);

it('reads no method as no read of the editor', function (): void {
    uamswp_auditor_role_g8_request();
    unset($_SERVER['REQUEST_METHOD']);

    expect(Editor::is_editor_read())->toBeFalse();
});

it('leaves the check alone while the editor is off', function (mixed $value): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled($value);
    uamswp_auditor_role_g8_request();
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], 'edit_post', 7, [12]))->toBe(['edit_others_pages']);
})->with([
    'off' => [false],
    'a truthy value' => [1],
]);

it('leaves the check alone for another role', function (): void {
    uamswp_auditor_role_as(false);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request();
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], 'edit_post', 7, [12]))->toBe(['edit_others_pages']);
});

it('leaves the check alone for a post that does not open', function (mixed $type, mixed $status, ?bool $show_ui): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request();
    uamswp_auditor_role_g8_post($type, $status, $show_ui);

    expect(Editor::map(['edit_others_pages'], 'edit_post', 7, [12]))->toBe(['edit_others_pages'])
        ->and(Editor::opens(12))->toBeFalse();
})->with([
    'a post in the trash' => ['page', 'trash', true],
    'an auto-draft' => ['page', 'auto-draft', true],
    'no post type' => [false, 'publish', true],
    'no status' => ['page', false, true],
    'a type with no edit screen' => ['page', 'publish', false],
    'an unregistered type' => ['page', 'publish', null],
    'a type whose list screen is hidden' => ['nf_sub', 'publish', true],
    'ACF\'s field groups' => ['acf-field-group', 'publish', true],
]);

it('opens a post in any other status', function (string $status): void {
    uamswp_auditor_role_g8_post('page', $status);

    expect(Editor::opens(12))->toBeTrue();
})->with(['publish', 'draft', 'pending', 'future', 'private']);

it('leaves other capabilities and malformed checks alone', function (mixed $cap, mixed $user_id, mixed $args): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_request();
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_pages'], $cap, $user_id, $args))->toBe(['edit_others_pages']);
})->with([
    'another capability' => ['delete_post', 7, [12]],
    'a primitive capability' => ['edit_posts', 7, []],
    'a user id that is not an int' => ['edit_post', '7', [12]],
    'no arguments' => ['edit_post', 7, null],
    'no post id' => ['edit_post', 7, []],
    'a post id that is not a number' => ['edit_post', 7, ['x']],
]);

it('returns only the string capabilities it was given, as a list', function (): void {
    expect(Editor::map(['a' => 'edit_posts', 'b' => 7, 'c' => null, 'd' => 'read'], 'edit_posts', 7, []))->toBe(['edit_posts', 'read'])
        ->and(Editor::map('not a list', 'edit_posts', 7, []))->toBe([]);
});

it('adds an escaped Edit action first for an Auditor', function (): void {
    uamswp_auditor_role_as(true, 'edit.php');
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_post();
    uamswp_auditor_role_g8_link();

    $actions = Editor::row_actions(['view' => 'v'], new WP_Post((object) ['ID' => 12]));

    expect($actions)->toBe([
        'edit' => '<a href="url:https://example.test/wp-admin/post.php?post=12&action=edit" aria-label="attr:Open &#8220;A <b>page</b>&#8221; read-only">html:Edit</a>',
        'view' => 'v',
    ]);
});

it('leaves the actions alone where the Edit action does not belong', function (bool $auditor, mixed $enabled, string $status, array $actions): void {
    uamswp_auditor_role_as($auditor, 'edit.php');
    uamswp_auditor_role_g8_enabled($enabled);
    uamswp_auditor_role_g8_post('page', $status);
    uamswp_auditor_role_g8_link();

    expect(Editor::row_actions($actions, new WP_Post((object) ['ID' => 12])))->toBe($actions);
})->with([
    'another role' => [false, true, 'publish', ['view' => 'v']],
    'the editor off' => [true, false, 'publish', ['view' => 'v']],
    'a post in the trash' => [true, true, 'trash', ['view' => 'v']],
    'an existing Edit action' => [true, true, 'publish', ['edit' => 'core']],
]);

it('passes values that are not actions or a post through unchanged', function (mixed $actions, mixed $post): void {
    uamswp_auditor_role_as(true, 'edit.php');
    uamswp_auditor_role_g8_enabled();
    uamswp_auditor_role_g8_post();

    expect(Editor::row_actions($actions, $post))->toBe($actions);
})->with([
    'actions that are not an array' => ['nope', new WP_Post((object) ['ID' => 12])],
    'a post that is not a WP_Post' => [[], 12],
]);

it('denies an Auditor every comment edit, whether the editor is on or off', function (mixed $enabled): void {
    uamswp_auditor_role_as(true);
    uamswp_auditor_role_g8_enabled($enabled);
    uamswp_auditor_role_g8_request();
    uamswp_auditor_role_g8_post();

    expect(Editor::map(['edit_others_posts'], 'edit_comment', 7, [5]))->toBe(['do_not_allow']);
})->with([
    'on' => [true],
    'off' => [false],
]);

it('leaves comment edits alone for another role and for a malformed check', function (bool $auditor, mixed $user_id): void {
    uamswp_auditor_role_as($auditor);

    expect(Editor::map(['edit_others_posts'], 'edit_comment', $user_id, [5]))->toBe(['edit_others_posts']);
})->with([
    'another role' => [false, 7],
    'a user id that is not an int' => [true, '7'],
]);

it('denies ACF\'s fallback render check to an Auditor only', function (): void {
    uamswp_auditor_role_as(true);
    expect(Editor::block_render_capability('edit_theme_options'))->toBe('do_not_allow');

    uamswp_auditor_role_reset();
    uamswp_auditor_role_as(false);
    expect(Editor::block_render_capability('edit_theme_options'))->toBe('edit_theme_options');
});
