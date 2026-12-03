<?php

/**
 * The request and capability layers of the guard, against WordPress and a
 * database: each refused path of #6 and #7 and an allowed one, for an Auditor
 * and for an Administrator.
 *
 * Runs on a single site and, with WP_MULTISITE=1, on a multisite network.
 */

declare(strict_types=1);

namespace UAMSWeb\AuditorRole\Tests\Integration;

use UAMSWeb\AuditorRole\DatabaseGuard;
use UAMSWeb\AuditorRole\MetaCaps;
use UAMSWeb\AuditorRole\RequestGuard;
use UAMSWeb\AuditorRole\Role;
use UAMSWeb\AuditorRole\Session;
use UAMSWeb\AuditorRole\Tests\Support\IntegrationTestCase;
use WP_REST_Request;
use WPDieException;

final class RequestGuardTest extends IntegrationTestCase
{
    private const PASSWORD = 'auditor-role-integration-password';

    private int $auditor;

    private int $admin;

    private int $post;

    public function set_up(): void
    {
        parent::set_up();

        Role::maybe_register();

        $this->auditor = $this->id(self::factory()->user->create(['role' => Role::NAME, 'user_pass' => self::PASSWORD]));
        $this->admin = $this->id(self::factory()->user->create(['role' => 'administrator', 'user_pass' => self::PASSWORD]));
        $this->post = $this->id(self::factory()->post->create(['post_title' => 'Before', 'post_author' => $this->admin]));

        if (is_multisite()) {
            grant_super_admin($this->admin);
        }

        $this->forget();
    }

    public function tear_down(): void
    {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        unset($_SERVER['REQUEST_METHOD'], $GLOBALS['pagenow'], $GLOBALS['current_screen']);
        $this->forget();

        parent::tear_down();
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function refused_admin_requests(): array
    {
        return [
            'settings save' => ['options-general.php', 'POST', ['blogname' => 'Changed']],
            'options.php save' => ['options.php', 'POST', ['option_page' => 'general', 'action' => 'update', 'blogname' => 'Changed']],
            'options.php read' => ['options.php', 'GET', []],
            'post save' => ['post.php', 'POST', ['action' => 'editpost', 'post_title' => 'Changed']],
            'admin-post' => ['admin-post.php', 'GET', ['action' => 'anything']],
            'plugin activate' => ['plugins.php', 'GET', ['action' => 'activate', 'plugin' => 'hello.php', '_wpnonce' => 'n']],
            'plugin deactivate' => ['plugins.php', 'GET', ['action' => 'deactivate', 'plugin' => 'hello.php', '_wpnonce' => 'n']],
            'post trash' => ['post.php', 'GET', ['action' => 'trash', 'post' => '1', '_wpnonce' => 'n']],
            'post untrash' => ['post.php', 'GET', ['action' => 'untrash', 'post' => '1', '_wpnonce' => 'n']],
            'theme switch' => ['themes.php', 'GET', ['action' => 'activate', 'stylesheet' => 'twentytwentyfive', '_wpnonce' => 'n']],
            'nonce-bearing GET not on the list' => ['tools.php', 'GET', ['page' => 'crontrol_admin_manage_page', 'crontrol_action' => 'run-cron', '_wpnonce' => 'n']],
            'a cron run' => ['wp-cron.php', 'GET', []],
        ];
    }

    /**
     * @dataProvider refused_admin_requests
     *
     * @param  array<string, string>  $params
     */
    public function test_an_auditor_admin_request_is_refused_and_changes_nothing(string $script, string $method, array $params): void
    {
        wp_set_current_user($this->auditor);

        try {
            $this->request($script, $method, $params);
            $this->fail('The request was not refused.');
        } catch (WPDieException) {
            $this->assertNotNull(RequestGuard::refusal());
        }

        $this->assertSame('Before', get_the_title($this->post));
        $this->assertNotSame('Changed', get_option('blogname'));
    }

    /**
     * @dataProvider refused_admin_requests
     *
     * @param  array<string, string>  $params
     */
    public function test_the_same_request_from_an_administrator_is_unaffected(string $script, string $method, array $params): void
    {
        wp_set_current_user($this->admin);

        $this->request($script, $method, $params);

        $this->assertNull(RequestGuard::refusal());
    }

    public function test_an_auditor_read_of_an_admin_screen_is_allowed(): void
    {
        wp_set_current_user($this->auditor);

        $this->request('edit.php', 'GET', ['post_type' => 'page']);

        $this->assertNull(RequestGuard::refusal());
    }

    public function test_an_auditor_rest_post_save_and_autosave_are_refused(): void
    {
        wp_set_current_user($this->auditor);

        foreach (["/wp/v2/posts/{$this->post}", "/wp/v2/posts/{$this->post}/autosaves"] as $route) {
            $request = new WP_REST_Request('POST', $route);
            $request->set_body_params(['title' => 'Changed', 'content' => 'Changed']);
            $response = rest_do_request($request);

            $this->assertSame(403, $response->get_status(), $route);
            $this->assertSame('uamswp_auditor_role_read_only', self::value_at($response->get_data(), 'code'), $route);
        }

        $this->assertSame('Before', get_the_title($this->post));
        $this->assertFalse(wp_get_post_autosave($this->post, $this->auditor));
    }

    public function test_an_auditor_rest_put_patch_and_delete_are_refused(): void
    {
        wp_set_current_user($this->auditor);

        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $request = new WP_REST_Request($method, "/wp/v2/posts/{$this->post}");
            $request->set_body_params(['title' => 'Changed']);
            $response = rest_do_request($request);

            $this->assertSame(403, $response->get_status(), $method);
            $this->assertSame('uamswp_auditor_role_read_only', self::value_at($response->get_data(), 'code'), $method);
        }

        $this->assertSame('Before', get_the_title($this->post));
        $this->assertSame('publish', get_post_status($this->post));
    }

    public function test_an_administrator_rest_delete_is_unaffected(): void
    {
        wp_set_current_user($this->admin);

        $this->assertSame(200, rest_do_request(new WP_REST_Request('DELETE', "/wp/v2/posts/{$this->post}"))->get_status());
        $this->assertSame('trash', get_post_status($this->post));
    }

    public function test_an_administrator_rest_post_save_is_unaffected(): void
    {
        wp_set_current_user($this->admin);

        $request = new WP_REST_Request('POST', "/wp/v2/posts/{$this->post}");
        $request->set_body_params(['title' => 'Changed']);

        $this->assertSame(200, rest_do_request($request)->get_status());
        $this->assertSame('Changed', get_the_title($this->post));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function login_actions(): array
    {
        return [
            'the sign-in screen' => ['login', true],
            'a post password' => ['postpass', true],
            'a password reset' => ['rp', true],
            'signing out' => ['logout', false],
            'a User Switching switch back' => ['switch_to_olduser', false],
        ];
    }

    /**
     * WordPress works out the current user from a real auth cookie, as it does
     * before `init` on `wp-login.php`. Signed in there, every plugin's `init`
     * handler would run as the auditor, with `manage_options` and no guard.
     *
     * @dataProvider login_actions
     */
    public function test_an_auditor_cookie_on_wp_login_signs_in_only_where_the_guard_runs(string $action, bool $signed_out): void
    {
        $GLOBALS['pagenow'] = 'wp-login.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_REQUEST = ['action' => $action];

        $this->signed_in_by_cookie($this->auditor, function () use ($signed_out): void {
            $this->assertSame($signed_out ? 0 : $this->auditor, wp_get_current_user()->ID);
            $this->assertSame(! $signed_out, current_user_can('manage_options'));
            $this->assertSame(! $signed_out, Session::is_auditor());
        });
    }

    public function test_an_administrator_cookie_on_wp_login_stays_signed_in(): void
    {
        $GLOBALS['pagenow'] = 'wp-login.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_REQUEST = ['action' => 'login'];

        $this->signed_in_by_cookie($this->admin, function (): void {
            $this->assertSame($this->admin, wp_get_current_user()->ID);
        });
    }

    /**
     * Run a callback while WordPress works the current user out afresh from a
     * real logged-in cookie for the user given.
     */
    private function signed_in_by_cookie(int $user_id, callable $callback): void
    {
        $name = constant('LOGGED_IN_COOKIE');
        $this->assertIsString($name);
        $_COOKIE[$name] = wp_generate_auth_cookie($user_id, time() + HOUR_IN_SECONDS, 'logged_in');
        $GLOBALS['current_user'] = null;

        try {
            $callback();
        } finally {
            unset($_COOKIE[$name]);
            wp_set_current_user(0);
        }
    }

    public function test_an_auditor_request_starts_no_cron_run(): void
    {
        $this->assertSame(10, has_action('init', 'wp_cron'));

        // The hook is put back as it was, without re-adding core's callback.
        $saved = clone $this->init_hook();

        try {
            wp_set_current_user($this->admin);
            RequestGuard::keep_cron_out();
            $this->assertSame(10, has_action('init', 'wp_cron'), 'An administrator request starts cron as before.');

            $this->forget();
            wp_set_current_user($this->auditor);
            RequestGuard::keep_cron_out();
            $this->assertFalse(has_action('init', 'wp_cron'), 'An Auditor request starts no cron run.');
        } finally {
            $this->set_init_hook($saved);
        }
    }

    /**
     * WPS Hide Login names a request for its path `wp-login.php` only late on
     * `plugins_loaded`; the guard reads the path itself, so a password reset
     * from a browser still signed in as the auditor is not refused.
     */
    public function test_a_sign_in_post_to_a_custom_login_path_is_not_refused(): void
    {
        $paths = static fn (): array => ['/uams-login'];
        add_filter('uamswp_auditor_role_login_paths', $paths);
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        wp_set_current_user($this->auditor);
        $GLOBALS['pagenow'] = 'index.php';
        $_SERVER['REQUEST_URI'] = '/uams-login/?action=resetpass';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = ['action' => 'resetpass'];
        $_POST = ['pass1' => 'new-password', 'rp_key' => 'key'];
        $_REQUEST = $_GET + $_POST;

        try {
            RequestGuard::check();

            $this->assertNull(RequestGuard::refusal());
            $this->assertSame('wp-login.php', Session::script());
        } finally {
            remove_filter('uamswp_auditor_role_login_paths', $paths);
            $_SERVER['REQUEST_URI'] = $uri;
        }
    }

    public function test_a_post_to_another_front_end_path_is_still_refused(): void
    {
        $paths = static fn (): array => ['/uams-login'];
        add_filter('uamswp_auditor_role_login_paths', $paths);
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        wp_set_current_user($this->auditor);
        $GLOBALS['pagenow'] = 'index.php';
        $_SERVER['REQUEST_URI'] = '/uams-login-help/?action=resetpass';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST = $_GET = ['action' => 'resetpass'];

        try {
            RequestGuard::check();
            $this->fail('The POST was not refused.');
        } catch (WPDieException) {
            $this->assertSame('method:POST', RequestGuard::refusal());
        } finally {
            remove_filter('uamswp_auditor_role_login_paths', $paths);
            $_SERVER['REQUEST_URI'] = $uri;
        }
    }

    /**
     * The `init` hook, which every WordPress load has.
     */
    private function init_hook(): \WP_Hook
    {
        $filters = $GLOBALS['wp_filter'] ?? null;
        $hook = is_array($filters) ? ($filters['init'] ?? null) : null;

        return $hook instanceof \WP_Hook ? $hook : throw new \RuntimeException('No init hook.');
    }

    /**
     * Put the `init` hook back.
     */
    private function set_init_hook(\WP_Hook $hook): void
    {
        $filters = $GLOBALS['wp_filter'] ?? null;

        if (! is_array($filters)) {
            throw new \RuntimeException('No hooks.');
        }

        $filters['init'] = $hook;
        $GLOBALS['wp_filter'] = $filters;
    }

    public function test_an_auditor_rest_read_is_allowed(): void
    {
        wp_set_current_user($this->auditor);

        $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/wp/v2/posts'))->get_status());
    }

    /**
     * Core registers the index with no namespace option; it lists the routes
     * and returns no data, so it stays open.
     */
    public function test_an_auditor_reads_the_api_index(): void
    {
        wp_set_current_user($this->auditor);

        $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/'))->get_status());
    }

    /**
     * A plugin's read route gated on `manage_options`, as Ninja Forms gates its
     * submissions: the role holds the capability, so only the namespace check
     * stands between an Auditor and the entries.
     */
    public function test_an_auditor_rest_read_in_a_plugin_namespace_is_refused(): void
    {
        $this->with_plugin_route(function (): void {
            wp_set_current_user($this->auditor);

            // Core matches the path to the route without regard to case.
            foreach (['/uamswp-test/v1/entries', '/UAMSWP-Test/v1/Entries'] as $path) {
                $response = rest_do_request(new WP_REST_Request('GET', $path));
                $error = $response->as_error();

                $this->assertSame(403, $response->get_status(), $path);
                $this->assertSame('uamswp_auditor_role_hidden', $error instanceof \WP_Error ? $error->get_error_code() : null, $path);
            }

            add_filter('uamswp_auditor_role_rest_namespaces', $allow = static fn (array $namespaces): array => [...$namespaces, 'uamswp-test/v1']);
            $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/uamswp-test/v1/entries'))->get_status());
            remove_filter('uamswp_auditor_role_rest_namespaces', $allow);
        });
    }

    public function test_an_administrator_rest_read_in_a_plugin_namespace_is_unaffected(): void
    {
        $this->with_plugin_route(function (): void {
            wp_set_current_user($this->admin);

            // The mixed-case path reaches the route too, which is why the guard
            // reads the matched route rather than the path.
            $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/uamswp-test/v1/entries'))->get_status());
            $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/UAMSWP-Test/v1/Entries'))->get_status());
        });
    }

    /**
     * Run a callback with a plugin's read route registered on a fresh REST server.
     */
    private function with_plugin_route(callable $callback): void
    {
        $register = static function (): void {
            register_rest_route('uamswp-test/v1', '/entries', [
                'methods' => 'GET',
                'callback' => static fn (): array => ['entries' => ['someone@example.com']],
                'permission_callback' => static fn (): bool => current_user_can('manage_options'),
            ]);
        };

        add_action('rest_api_init', $register);
        $GLOBALS['wp_rest_server'] = null;

        try {
            $callback();
        } finally {
            remove_action('rest_api_init', $register);
            $GLOBALS['wp_rest_server'] = null;
        }
    }

    /**
     * XML-RPC is detected by the XMLRPC_REQUEST constant, and defining it here
     * would switch every later test's wp_die() to the XML-RPC handler: it
     * cannot be undefined, and a separate process deadlocks on the test
     * transaction's table locks. So core's XML-RPC login runs with the
     * plugin's decision bound to its XML-RPC answer, the plugin's own hook is
     * checked to be registered, and the constant's read is pinned in the Unit
     * suite (RequestGuardTest, refuse_xmlrpc()).
     */
    public function test_xmlrpc_authentication_fails_for_an_auditor_and_works_for_an_administrator(): void
    {
        $this->assertSame(PHP_INT_MAX, has_filter('authenticate', [RequestGuard::class, 'refuse_xmlrpc']));

        require_once ABSPATH.'wp-includes/class-IXR.php';
        require_once ABSPATH.'wp-includes/class-wp-xmlrpc-server.php';

        $as_xmlrpc = static fn (mixed $user): mixed => RequestGuard::xmlrpc_refusal($user, true);
        add_filter('authenticate', $as_xmlrpc, PHP_INT_MAX);

        $auditor = get_userdata($this->auditor);
        $admin = get_userdata($this->admin);
        $this->assertNotFalse($auditor);
        $this->assertNotFalse($admin);

        // One server per sign-in, as one per request: a server refuses every
        // sign-in after a failed one.
        $this->assertFalse((new \wp_xmlrpc_server)->login($auditor->user_login, self::PASSWORD));
        $this->assertInstanceOf(\WP_User::class, (new \wp_xmlrpc_server)->login($admin->user_login, self::PASSWORD));

        remove_filter('authenticate', $as_xmlrpc, PHP_INT_MAX);
    }

    public function test_each_listed_meta_capability_and_never_granted_capability_is_denied_to_an_auditor(): void
    {
        $args = [
            'activate_plugin' => ['hello.php'],
            'deactivate_plugin' => ['hello.php'],
            'resume_plugin' => ['hello.php'],
            'resume_theme' => ['twentytwentyfive'],
            'publish_post' => [$this->post],
            'remove_user' => [$this->admin],
            'promote_user' => [$this->admin],
            'create_app_password' => [$this->auditor],
            'edit_app_password' => [$this->auditor, 'uuid'],
        ];

        foreach ([...MetaCaps::defaults(), ...Role::never_granted(), 'delete_post', 'delete_user'] as $cap) {
            $cap_args = $args[$cap] ?? ($cap === 'delete_post' ? [$this->post] : ($cap === 'delete_user' ? [$this->admin] : []));

            $this->assertFalse(user_can($this->auditor, $cap, ...$cap_args), $cap);
        }

        $this->assertTrue(user_can($this->admin, 'publish_post', $this->post));
        $this->assertTrue(user_can($this->admin, 'promote_user', $this->auditor));
    }

    /**
     * Run the request guard as WordPress would for a request.
     *
     * @param  array<string, string>  $params
     */
    private function request(string $script, string $method, array $params): void
    {
        $GLOBALS['pagenow'] = $script;
        $_SERVER['REQUEST_METHOD'] = $method;

        if ($method === 'GET') {
            $_GET = $params;
        } else {
            $_POST = $params;
        }

        $_REQUEST = $params;
        set_current_screen('dashboard');

        RequestGuard::check();
    }

    private function forget(): void
    {
        Session::reset();
        RequestGuard::reset();
        DatabaseGuard::reset();
        MetaCaps::reset();
    }

    /**
     * The ID a factory returned, or a failed test.
     */
    private function id(mixed $id): int
    {
        if (! is_int($id)) {
            $this->fail('The factory did not create the object.');
        }

        return $id;
    }
}
