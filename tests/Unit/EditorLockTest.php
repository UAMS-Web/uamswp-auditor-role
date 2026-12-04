<?php

/**
 * UAMSWeb\AuditorRole\EditorLock, with WordPress mocked: for an Auditor with
 * the editor on, the block and classic editors are locked and bannered, the
 * load-time writes are skipped, custom field boxes go except on the kept
 * types, and the post password is masked.
 *
 * @see includes/EditorLock.php
 */

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use UAMSWeb\AuditorRole\Editor;
use UAMSWeb\AuditorRole\EditorLock;

/**
 * An Auditor, or another user, with the editor on or off.
 */
function uamswp_auditor_role_g9_setup(bool $auditor = true, mixed $enabled = true): void
{
    uamswp_auditor_role_as($auditor, 'post.php');
    Filters\expectApplied(Editor::FILTER)->andReturn($enabled);
    Functions\when('__')->returnArg();
    Functions\when('wp_json_encode')->alias(static fn (mixed $value): string|false => json_encode($value));
}

/**
 * A read of the edit screen, or a save to it.
 */
function uamswp_auditor_role_g9_request(string $method = 'GET', mixed $post = '12'): void
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET['action'] = 'edit';
    unset($_GET['post']);

    if ($post !== null) {
        $_GET['post'] = $post;
    }

    Functions\when('is_admin')->justReturn(true);
    Functions\when('wp_doing_ajax')->justReturn(false);
    Functions\when('wp_is_serving_rest_request')->justReturn(false);
    Functions\when('wp_unslash')->returnArg();
    Functions\when('sanitize_key')->alias('strtolower');
}

/**
 * The script printed for a screen that is, or is not, the block editor (null for no screen).
 */
function uamswp_auditor_role_g9_screen(?bool $block_editor): void
{
    $screen = null;

    if ($block_editor !== null) {
        $screen = Mockery::mock('WP_Screen');
        $screen->shouldReceive('is_block_editor')->andReturn($block_editor);
    }

    Functions\when('get_current_screen')->justReturn($screen);
}

beforeEach(function (): void {
    uamswp_auditor_role_reset();
    unset($_SERVER['REQUEST_METHOD'], $_GET['action'], $_GET['post'], $GLOBALS['wp_meta_boxes']);
});

afterEach(function (): void {
    unset($_SERVER['REQUEST_METHOD'], $_GET['action'], $_GET['post'], $GLOBALS['wp_meta_boxes']);
});

it('hooks each part of the lock', function (): void {
    Actions\expectAdded('admin_print_scripts-post.php')->once()->with([EditorLock::class, 'print_unload_script'], 0);
    Actions\expectAdded('enqueue_block_editor_assets')->once()->with([EditorLock::class, 'add_block_script']);
    Actions\expectAdded('admin_footer-post.php')->once()->with([EditorLock::class, 'print_classic_script']);
    Filters\expectAdded('block_editor_settings_all')->once()->with([EditorLock::class, 'lock_blocks'], PHP_INT_MAX);
    Filters\expectAdded('update_post_metadata')->once()->with([EditorLock::class, 'skip_edit_lock'], 0, 3);
    Filters\expectAdded('add_post_metadata')->once()->with([EditorLock::class, 'skip_edit_lock'], 0, 3);
    Filters\expectAdded('pre_delete_post')->once()->with([EditorLock::class, 'skip_delete'], 0, 2);
    Actions\expectAdded('add_meta_boxes')->once()->with([EditorLock::class, 'remove_field_boxes'], PHP_INT_MAX);
    Filters\expectAdded('edit_post_password')->once()->with([EditorLock::class, 'mask_password'], PHP_INT_MAX);
    Actions\expectAdded('rest_api_init')->once()->with([EditorLock::class, 'hook_rest_password']);

    EditorLock::boot();
});

it('applies to an Auditor with the editor on, and to nobody else', function (bool $auditor, mixed $enabled, bool $expected): void {
    uamswp_auditor_role_g9_setup($auditor, $enabled);

    expect(EditorLock::applies())->toBe($expected);
})->with([
    'an Auditor, editor on' => [true, true, true],
    'an Auditor, editor off' => [true, false, false],
    'another role, editor on' => [false, true, false],
]);

it('prints the unload stopper on the edit screen for an Auditor', function (): void {
    uamswp_auditor_role_g9_setup();
    Functions\expect('wp_print_inline_script_tag')->once()->with(EditorLock::UNLOAD_SCRIPT);

    EditorLock::print_unload_script();
});

it('prints no unload stopper where the lock does not apply', function (bool $auditor, mixed $enabled): void {
    uamswp_auditor_role_g9_setup($auditor, $enabled);
    Functions\expect('wp_print_inline_script_tag')->never();

    EditorLock::print_unload_script();
})->with([
    'another role' => [false, true],
    'the editor off' => [true, false],
]);

it('adds the save lock and the banner to the block editor', function (): void {
    uamswp_auditor_role_g9_setup();
    Functions\expect('wp_add_inline_script')->once()->with('wp-edit-post', sprintf(EditorLock::BLOCK_SCRIPT, '"Read-only audit mode. Nothing here can be saved."'));
    Functions\expect('wp_add_inline_style')->once()->with('wp-edit-post', '.editor-document-tools__inserter-toggle{display:none!important}');

    EditorLock::add_block_script();
});

it('adds nothing to the block editor where the lock does not apply', function (bool $auditor, mixed $enabled): void {
    uamswp_auditor_role_g9_setup($auditor, $enabled);
    Functions\expect('wp_add_inline_script')->never();
    Functions\expect('wp_add_inline_style')->never();

    EditorLock::add_block_script();
})->with([
    'another role' => [false, true],
    'the editor off' => [true, false],
]);

it('locks the saving and autosave in the block editor script', function (): void {
    expect(EditorLock::BLOCK_SCRIPT)->toContain('editor.lockPostSaving(lock);')
        ->toContain('editor.lockPostAutosaving(lock);')
        ->toContain("var lock = 'uamswp-auditor-role';")
        ->toContain('isDismissible: false')
        ->and(EditorLock::UNLOAD_SCRIPT)->toContain('event.stopImmediatePropagation();')
        ->toContain('}, true);')
        ->and(EditorLock::LOCK)->toBe('uamswp-auditor-role');
});

it('locks fields and visual editors in the classic editor script', function (): void {
    expect(EditorLock::CLASSIC_SCRIPT)->toContain('field.disabled = true;')
        ->toContain("editor.setMode('readonly');")
        ->toContain("event.editor.setMode('readonly');")
        ->toContain("window.tinymce.on('AddEditor'")
        ->toContain("document.getElementById('major-publishing-actions')")
        ->toContain("window.addEventListener('load'");
});

it('prints the field lock on the classic editor', function (): void {
    uamswp_auditor_role_g9_setup();
    uamswp_auditor_role_g9_screen(false);
    $links = json_encode(implode(', ', EditorLock::acting_links()));
    Functions\expect('wp_print_inline_script_tag')->once()->with(sprintf(EditorLock::CLASSIC_SCRIPT, $links, '"Read-only audit mode. Nothing here can be saved."'));

    EditorLock::print_classic_script();
});

it('prints nothing on the block editor, with no screen, or where the lock does not apply', function (bool $auditor, mixed $enabled, ?bool $block_editor): void {
    uamswp_auditor_role_g9_setup($auditor, $enabled);
    uamswp_auditor_role_g9_screen($block_editor);
    Functions\expect('wp_print_inline_script_tag')->never();

    EditorLock::print_classic_script();
})->with([
    'the block editor' => [true, true, true],
    'no screen' => [true, true, null],
    'another role' => [false, true, false],
    'the editor off' => [true, false, false],
]);

it('locks the block list for an Auditor and leaves other values alone', function (): void {
    uamswp_auditor_role_g9_setup();
    expect(EditorLock::lock_blocks(['titlePlaceholder' => 'x']))->toBe(['titlePlaceholder' => 'x', 'templateLock' => 'all'])
        ->and(EditorLock::lock_blocks('nope'))->toBe('nope');

    uamswp_auditor_role_reset();
    uamswp_auditor_role_g9_setup(false);
    expect(EditorLock::lock_blocks(['titlePlaceholder' => 'x']))->toBe(['titlePlaceholder' => 'x']);
});

it('skips the edit lock while an Auditor reads the editor', function (): void {
    uamswp_auditor_role_g9_setup();
    uamswp_auditor_role_g9_request();

    expect(EditorLock::skip_edit_lock(null, 12, '_edit_lock'))->toBeTrue();
});

it('skips deleting the autosave of the post an Auditor opens', function (): void {
    uamswp_auditor_role_g9_setup();
    uamswp_auditor_role_g9_request();
    Functions\when('wp_is_post_autosave')->justReturn(12);

    expect(EditorLock::skip_delete(null, new WP_Post((object) ['ID' => 40])))->toBeFalse();
});

it('leaves other meta, a save, and another role\'s edit lock alone', function (bool $auditor, string $method, string $key): void {
    uamswp_auditor_role_g9_setup($auditor);
    uamswp_auditor_role_g9_request($method);

    expect(EditorLock::skip_edit_lock(null, 12, $key))->toBeNull();
})->with([
    'other meta' => [true, 'GET', '_edit_last'],
    'a save' => [true, 'POST', '_edit_lock'],
    'another role' => [false, 'GET', '_edit_lock'],
]);

it('lets every other delete reach the guard', function (bool $auditor, string $method, mixed $opened, mixed $autosave_of, mixed $post, string $script): void {
    uamswp_auditor_role_g9_setup($auditor);
    uamswp_auditor_role_g9_request($method, $opened);
    $GLOBALS['pagenow'] = $script;
    Functions\when('wp_is_post_autosave')->justReturn($autosave_of);

    expect(EditorLock::skip_delete(null, $post))->toBeNull();
})->with([
    'another post\'s autosave' => [true, 'GET', '12', 13, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'a post that is not an autosave' => [true, 'GET', '12', false, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'no post opened' => [true, 'GET', null, 12, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'a post id that is not a number' => [true, 'GET', 'x', 0, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'a save' => [true, 'POST', '12', 12, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'another screen' => [true, 'GET', '12', 12, new WP_Post((object) ['ID' => 40]), 'edit.php'],
    'another role' => [false, 'GET', '12', 12, new WP_Post((object) ['ID' => 40]), 'post.php'],
    'no post object' => [true, 'GET', '12', 12, 40, 'post.php'],
]);

it('keeps the custom fields of providers and locations, and a deployment\'s list', function (): void {
    expect(EditorLock::field_types())->toBe(['provider', 'location']);

    Filters\expectApplied(EditorLock::FIELD_TYPES_FILTER)->andReturn(['provider', 7, 'event']);
    expect(EditorLock::field_types())->toBe(['provider', 'event']);
});

it('falls back to the default kept types when the filter returns no list', function (): void {
    Filters\expectApplied(EditorLock::FIELD_TYPES_FILTER)->andReturn('event');

    expect(EditorLock::field_types())->toBe(['provider', 'location']);
});

it('tells the custom field boxes from the others', function (string $id, bool $expected): void {
    expect(EditorLock::is_field_box($id))->toBe($expected);
})->with([
    'core\'s Custom Fields' => ['postcustom', true],
    'an ACF field group' => ['acf-group_uamswp_locations', true],
    'an SEO box' => ['seopress_cpt', false],
    'the Publish box' => ['submitdiv', false],
    'an ACF id that is not a field group' => ['acf-field', false],
]);

it('removes the custom field boxes for an Auditor on a page', function (): void {
    uamswp_auditor_role_g9_setup();
    $GLOBALS['wp_meta_boxes'] = ['page' => [
        'side' => 'x',
        'normal' => ['bad' => 'x', 'high' => [7 => [], 'acf-group_page' => [], 'submitdiv' => []], 'core' => ['postcustom' => []]],
        3 => ['high' => ['postcustom' => []]],
    ]];
    $removed = [];
    Functions\when('remove_meta_box')->alias(static function (string $id, string $screen, string $context) use (&$removed): void {
        $removed[] = "$id/$screen/$context";
    });

    EditorLock::remove_field_boxes('page');

    expect($removed)->toBe(['acf-group_page/page/normal', 'postcustom/page/normal']);
});

it('encodes a text for a script, and falls back to an empty string literal', function (): void {
    Functions\when('wp_json_encode')->alias(static fn (mixed $value): string|false => json_encode($value));
    expect(EditorLock::js_string('a "b"'))->toBe('"a \\"b\\""');

    Functions\when('wp_json_encode')->justReturn(false);
    expect(EditorLock::js_string('a'))->toBe('""');
});

it('hides the links that act, and keeps the ones that read', function (): void {
    expect(EditorLock::acting_links())->toBe([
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
    ])
        ->and(EditorLock::CLASSIC_SCRIPT)->toContain("link.style.display = 'none';");
});

it('removes no box where the fields stay or the lock does not apply', function (bool $auditor, mixed $enabled, mixed $type, mixed $boxes): void {
    uamswp_auditor_role_g9_setup($auditor, $enabled);
    $GLOBALS['wp_meta_boxes'] = $boxes;
    Functions\expect('remove_meta_box')->never();

    EditorLock::remove_field_boxes($type);
})->with([
    'a location' => [true, true, 'location', ['location' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'a provider' => [true, true, 'provider', ['provider' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'another role' => [false, true, 'page', ['page' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'the editor off' => [true, false, 'page', ['page' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'a type that is not a string' => [true, true, null, ['page' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'no boxes at all' => [true, true, 'page', null],
    'no boxes for the type' => [true, true, 'page', ['post' => ['normal' => ['high' => ['acf-group_x' => []]]]]],
    'boxes that are not a list' => [true, true, 'page', ['page' => 'x']],
]);

it('masks the classic editor\'s post password for an Auditor only', function (): void {
    uamswp_auditor_role_g9_setup();
    expect(EditorLock::mask_password('hunter2'))->toBe('[masked]')
        ->and(EditorLock::mask_password(''))->toBe('');

    uamswp_auditor_role_reset();
    uamswp_auditor_role_g9_setup(false);
    expect(EditorLock::mask_password('hunter2'))->toBe('hunter2');
});

it('hooks the REST password mask on every post type in the REST API', function (): void {
    Functions\expect('get_post_types')->once()->with(['show_in_rest' => true])->andReturn(['page' => 'page', 'location' => 'location']);
    Filters\expectAdded('rest_prepare_page')->once()->with([EditorLock::class, 'mask_rest_password'], PHP_INT_MAX);
    Filters\expectAdded('rest_prepare_location')->once()->with([EditorLock::class, 'mask_rest_password'], PHP_INT_MAX);

    EditorLock::hook_rest_password();
});

it('masks the password in a REST response for an Auditor', function (): void {
    uamswp_auditor_role_g9_setup();
    $response = Mockery::mock('WP_REST_Response');
    $response->shouldReceive('get_data')->andReturn(['id' => 12, 'password' => 'hunter2']);
    $response->shouldReceive('set_data')->once()->with(['id' => 12, 'password' => '[masked]']);

    expect(EditorLock::mask_rest_password($response))->toBe($response);
});

it('leaves a REST response alone where there is no password to mask or the lock does not apply', function (bool $auditor, mixed $data): void {
    uamswp_auditor_role_g9_setup($auditor);
    $response = Mockery::mock('WP_REST_Response');
    $response->shouldReceive('get_data')->andReturn($data);
    $response->shouldReceive('set_data')->never();

    expect(EditorLock::mask_rest_password($response))->toBe($response);
})->with([
    'another role' => [false, ['password' => 'hunter2']],
    'no password field' => [true, ['id' => 12]],
    'data that is not an array' => [true, 'x'],
]);

it('passes a value that is not a REST response through', function (): void {
    uamswp_auditor_role_g9_setup();

    expect(EditorLock::mask_rest_password('x'))->toBe('x');
});
