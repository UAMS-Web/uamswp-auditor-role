<?php

/**
 * The read-only editor of #154, against WordPress and a database: with the
 * editor on, an Auditor opens every kind of post on the edit screen and the
 * block editor's own preload reads it, nothing else opens, nothing is
 * written on open, every save is still refused, comments stay closed, custom
 * field boxes go except on the kept types, and the post password is masked.
 *
 * Runs on a single site and, with WP_MULTISITE=1, on a multisite network.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole\Tests\Integration;

use UAMSWeb\AuditorRole\DatabaseGuard;
use UAMSWeb\AuditorRole\Editor;
use UAMSWeb\AuditorRole\EditorLock;
use UAMSWeb\AuditorRole\Log;
use UAMSWeb\AuditorRole\RequestGuard;
use UAMSWeb\AuditorRole\Role;
use UAMSWeb\AuditorRole\Session;
use UAMSWeb\AuditorRole\Tests\Support\IntegrationTestCase;
use WP_REST_Request;
use WP_REST_Response;

final class EditorTest extends IntegrationTestCase
{
    private const PASSWORD = 'planted-page-password-9c1d';

    private int $auditor;

    private int $admin;

    /** @var array<string, int> Each kind of post the editor opens, by name. */
    private array $posts = [];

    public function set_up(): void
    {
        parent::set_up();

        Role::maybe_register();
        Log::maybe_install();

        $this->admin = $this->id(self::factory()->user->create(['role' => 'administrator']));
        $this->auditor = $this->id(self::factory()->user->create(['role' => Role::NAME]));

        $page = ['post_type' => 'page', 'post_author' => $this->admin];
        $this->posts = [
            'a published page' => $this->id(self::factory()->post->create($page + ['post_title' => 'Published'])),
            'a published post' => $this->id(self::factory()->post->create(['post_author' => $this->admin, 'post_title' => 'Post'])),
            'a draft' => $this->id(self::factory()->post->create($page + ['post_status' => 'draft', 'post_title' => 'Draft'])),
            'a private page' => $this->id(self::factory()->post->create($page + ['post_status' => 'private', 'post_title' => 'Private'])),
            'a password-protected page' => $this->id(self::factory()->post->create($page + ['post_password' => self::PASSWORD, 'post_title' => 'Protected'])),
        ];

        $this->sign_in($this->auditor);
    }

    public function tear_down(): void
    {
        unset($GLOBALS['pagenow'], $_SERVER['REQUEST_METHOD'], $_GET['action'], $_GET['post']);
        set_current_screen('front');
        Session::reset();
        RequestGuard::reset();
        DatabaseGuard::reset();

        parent::tear_down();
    }

    private function id(mixed $id): int
    {
        $this->assertIsInt($id);

        return $id;
    }

    private function sign_in(int $user): void
    {
        wp_set_current_user($user);
        Session::reset();
        RequestGuard::reset();
        DatabaseGuard::reset();
    }

    private function turn_on(): void
    {
        add_filter('uamswp_auditor_role_editor', '__return_true');
    }

    private function turn_off(): void
    {
        add_filter('uamswp_auditor_role_editor', '__return_false');
    }

    /**
     * Start a fresh REST server, as each real request does, so `rest_api_init`
     * fires again and the plugin's REST hooks are in place. The suite shares
     * one server per process, and each test's hooks are reset after it.
     */
    private function fresh_rest_server(): void
    {
        $GLOBALS['wp_rest_server'] = null;
    }

    /**
     * Stand in the edit screen's own request: a GET of `post.php?action=edit`
     * for the post, in the admin.
     */
    private function on_edit_screen(int $post, string $method = 'GET', string $script = 'post.php', string $action = 'edit'): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_GET['action'] = $action;
        $_GET['post'] = (string) $post;
        $GLOBALS['pagenow'] = $script;
        set_current_screen('page');
    }

    public function test_with_the_editor_off_no_post_opens(): void
    {
        $this->turn_off();

        foreach ($this->posts as $name => $post) {
            $this->on_edit_screen($post);

            $this->assertFalse(current_user_can('edit_post', $post), $name);
        }
    }

    public function test_with_the_editor_on_every_kind_of_post_opens_on_the_edit_screen(): void
    {
        $this->turn_on();

        foreach ($this->posts as $name => $post) {
            $this->on_edit_screen($post);

            $this->assertTrue(current_user_can('edit_post', $post), $name);
        }
    }

    public function test_nothing_opens_off_a_read_of_the_edit_screen(): void
    {
        $this->turn_on();
        $post = $this->posts['a published page'];

        $this->on_edit_screen($post, 'POST');
        $this->assertFalse(current_user_can('edit_post', $post), 'a save to the edit screen');

        $this->on_edit_screen($post, 'GET', 'edit.php', '');
        $this->assertFalse(current_user_can('edit_post', $post), 'the list screen');

        $this->on_edit_screen($post, 'GET', 'post.php', 'trash');
        $this->assertFalse(current_user_can('edit_post', $post), 'the edit screen asked to trash');

        $this->on_edit_screen($post);
        $this->assertFalse(current_user_can('delete_post', $post), 'deleting, on a read of the edit screen');
        $this->assertFalse(current_user_can('publish_post', $post), 'publishing, on a read of the edit screen');
    }

    public function test_a_hidden_type_and_the_trash_stay_closed(): void
    {
        $this->turn_on();
        register_post_type('nf_sub', ['show_ui' => true, 'public' => false]);

        wp_set_current_user($this->admin);
        $submission = $this->id(self::factory()->post->create(['post_type' => 'nf_sub', 'post_author' => $this->admin]));
        $trashed = $this->id(self::factory()->post->create(['post_type' => 'page', 'post_author' => $this->admin]));
        wp_trash_post($trashed);
        $this->sign_in($this->auditor);

        $this->on_edit_screen($submission);
        $this->assertFalse(current_user_can('edit_post', $submission), 'a form submission, whose list screen is hidden');

        $this->on_edit_screen($trashed);
        $this->assertFalse(current_user_can('edit_post', $trashed), 'a page in the trash');

        unregister_post_type('nf_sub');
    }

    public function test_comments_stay_closed_with_the_editor_on(): void
    {
        $this->turn_on();
        $post = $this->posts['a published page'];
        wp_set_current_user($this->admin);
        $comment = $this->id(self::factory()->comment->create(['comment_post_ID' => $post, 'comment_author_email' => 'staff@example.test']));
        $this->sign_in($this->auditor);

        $this->on_edit_screen($post);

        $this->assertTrue(current_user_can('edit_post', $post), 'the control: the post itself opens');
        $this->assertFalse(current_user_can('edit_comment', $comment));
    }

    public function test_the_block_editor_preload_reads_the_post_with_its_password_masked(): void
    {
        $this->turn_on();
        $post = $this->posts['a password-protected page'];
        $this->on_edit_screen($post);

        $this->fresh_rest_server();
        $request = new WP_REST_Request('GET', '/wp/v2/pages/'.$post);
        $request->set_param('context', 'edit');
        $response = rest_do_request($request);
        $data = self::as_array($response->get_data());

        $this->assertSame(200, $response->get_status());
        $this->assertSame('[masked]', $data['password'] ?? null);
        $this->assertSame('Protected', self::value_at($data, 'title', 'raw'));
    }

    public function test_with_nothing_filtering_it_a_post_opens(): void
    {
        $post = $this->posts['a published page'];
        $this->on_edit_screen($post);

        $this->assertTrue(current_user_can('edit_post', $post));
    }

    public function test_the_preload_is_refused_with_the_editor_off(): void
    {
        $this->turn_off();
        $post = $this->posts['a password-protected page'];
        $this->on_edit_screen($post);

        $this->fresh_rest_server();
        $request = new WP_REST_Request('GET', '/wp/v2/pages/'.$post);
        $request->set_param('context', 'edit');

        $this->assertSame(403, rest_do_request($request)->get_status());
    }

    public function test_an_administrator_reads_the_password_unmasked(): void
    {
        $this->turn_on();
        $this->sign_in($this->admin);
        $post = $this->posts['a password-protected page'];

        $this->assertSame(self::PASSWORD, get_post($post, OBJECT, 'edit')?->post_password);

        $response = EditorLock::mask_rest_password(new WP_REST_Response(['password' => self::PASSWORD]));
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertSame(['password' => self::PASSWORD], $response->get_data());
    }

    public function test_the_classic_editor_reads_the_password_masked(): void
    {
        $this->turn_on();
        $post = $this->posts['a password-protected page'];
        $this->on_edit_screen($post);

        $this->assertSame('[masked]', get_post($post, OBJECT, 'edit')?->post_password);
    }

    public function test_opening_a_post_writes_nothing(): void
    {
        $this->turn_on();
        $draft = $this->posts['a draft'];

        // The draft's autosave, older than the draft, which opening it deletes.
        wp_set_current_user($this->admin);
        $autosave = $this->id(wp_insert_post([
            'post_type' => 'revision',
            'post_status' => 'inherit',
            'post_parent' => $draft,
            'post_name' => $draft.'-autosave-v1',
            'post_author' => $this->admin,
            'post_title' => 'Autosave',
        ]));
        $this->sign_in($this->auditor);
        $this->on_edit_screen($draft);

        wp_set_post_lock($draft);
        $this->assertFalse(wp_delete_post($autosave, true));

        $this->assertSame([], DatabaseGuard::refused());
        $this->assertSame('', get_post_meta($draft, '_edit_lock', true), 'no edit lock was written');
        $this->assertNotNull(get_post($autosave), 'the autosave is still there');
    }

    public function test_every_other_delete_still_reaches_the_guard(): void
    {
        $this->turn_on();
        $page = $this->posts['a published page'];
        $this->on_edit_screen($this->posts['a draft']);

        wp_delete_post($page, true);

        $this->assertNotSame([], DatabaseGuard::refused());
        $this->assertNotNull(get_post($page), 'the page is still there');
    }

    public function test_a_save_sent_anyway_is_refused(): void
    {
        $this->turn_on();
        $post = $this->posts['a published page'];
        $this->on_edit_screen($post);

        $this->assertNotNull(RequestGuard::reason('post.php', 'POST', ['action' => 'editpost', 'post' => $post], true), 'the classic save');
        $this->assertNotNull(RequestGuard::reason('index.php', 'PUT', [], false), 'a REST update');
        $this->assertNotNull(RequestGuard::reason('index.php', 'POST', ['_method' => 'PUT'], false), 'a REST update by method override');

        self::database()->suppress_errors(true);
        wp_update_post(['ID' => $post, 'post_title' => 'Changed']);
        self::database()->suppress_errors(false);

        $this->assertNotSame([], DatabaseGuard::refused());
        clean_post_cache($post);
        $this->assertSame('Published', get_post($post)?->post_title);
    }

    public function test_the_actions_that_change_a_post_stay_refused(): void
    {
        $this->turn_on();
        $post = $this->posts['a published page'];
        $this->on_edit_screen($post);

        foreach (['trash', 'untrash', 'delete'] as $action) {
            $this->assertSame('action:'.$action, RequestGuard::reason('post.php', 'GET', ['action' => $action, 'post' => $post, '_wpnonce' => 'x'], true), $action);
        }

        $this->assertSame('nonce:post.php', RequestGuard::reason('post.php', 'GET', ['action' => 'edit', 'post' => $post, 'get-post-lock' => '1', '_wpnonce' => 'x'], true), 'taking over the lock');
    }

    public function test_acf_block_fetch_is_allowed_only_while_the_editor_is_on(): void
    {
        $this->turn_off();

        $this->assertNotContains(Editor::BLOCK_FETCH, RequestGuard::ajax_actions());

        remove_filter('uamswp_auditor_role_editor', '__return_false');

        $this->assertContains(Editor::BLOCK_FETCH, RequestGuard::ajax_actions());
        $this->assertSame('do_not_allow', apply_filters('acf/blocks/render_capability', 'edit_theme_options', 0));
    }

    public function test_custom_field_boxes_go_except_on_the_kept_types(): void
    {
        global $wp_meta_boxes;

        $this->turn_on();
        register_post_type('location', ['show_ui' => true]);

        foreach (['page', 'location'] as $type) {
            add_meta_box('postcustom', 'Custom Fields', '__return_null', $type, 'normal', 'core');
            add_meta_box('acf-group_test', 'Fields', '__return_null', $type, 'normal', 'high');
            add_meta_box('submitdiv', 'Publish', '__return_null', $type, 'side', 'core');
            do_action('add_meta_boxes', $type, get_post($this->posts['a published page']));
        }

        $this->assertFalse(self::value_at($wp_meta_boxes, 'page', 'normal', 'core', 'postcustom'));
        $this->assertFalse(self::value_at($wp_meta_boxes, 'page', 'normal', 'high', 'acf-group_test'));
        $this->assertIsArray(self::value_at($wp_meta_boxes, 'page', 'side', 'core', 'submitdiv'));
        $this->assertIsArray(self::value_at($wp_meta_boxes, 'location', 'normal', 'core', 'postcustom'));
        $this->assertIsArray(self::value_at($wp_meta_boxes, 'location', 'normal', 'high', 'acf-group_test'));

        unregister_post_type('location');
    }

    public function test_the_block_list_is_locked_for_an_auditor_only(): void
    {
        $this->turn_on();
        $this->assertSame('all', self::value_at(apply_filters('block_editor_settings_all', []), 'templateLock'));

        $this->sign_in($this->admin);
        $this->assertNull(self::value_at(apply_filters('block_editor_settings_all', []), 'templateLock'));
    }

    public function test_the_screens_get_their_lock_scripts(): void
    {
        $this->turn_on();

        ob_start();
        EditorLock::print_unload_script();
        $this->assertStringContainsString('stopImmediatePropagation', (string) ob_get_clean());

        EditorLock::add_block_script();
        $after = wp_scripts()->get_data('wp-edit-post', 'after');
        $this->assertStringContainsString('lockPostSaving', implode("\n", array_filter(is_array($after) ? $after : [], is_string(...))));
        $style = wp_styles()->get_data('wp-edit-post', 'after');
        $this->assertStringContainsString('inserter-toggle{display:none!important}', implode("\n", array_filter(is_array($style) ? $style : [], is_string(...))), 'the + button is hidden');

        set_current_screen('location');
        ob_start();
        EditorLock::print_classic_script();
        $printed = (string) ob_get_clean();
        $this->assertStringContainsString('field.disabled = true', $printed);
        $this->assertStringContainsString('Read-only audit mode. Nothing here can be saved.', $printed);
        $this->assertStringContainsString('#post-preview', $printed, 'the acting links are hidden');

        ob_start();
        do_action('admin_head');
        $this->assertStringContainsString('.page-title-action{display:none}', (string) ob_get_clean(), 'the Add New button is hidden');
    }
}
