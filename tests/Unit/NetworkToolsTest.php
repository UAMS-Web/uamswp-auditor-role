<?php

/**
 * UAMSWeb\AuditorRole\NetworkTools, with WordPress and the database mocked.
 *
 * The CSV export's headers and the end of each handler go through
 * NetworkTools::$send_header and NetworkTools::$terminate, which these tests
 * set: PHP's CLI records no header, and exit would end the test run. The
 * configured logins come from the `uamswp_auditor_role_logins` filter, never
 * from the constant, which no test defines.
 *
 * @see includes/NetworkTools.php
 */

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use UAMSWeb\AuditorRole\Log;
use UAMSWeb\AuditorRole\NetworkTools;
use UAMSWeb\AuditorRole\Role;

use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;

require_once __DIR__.'/LogSupport.php';

beforeEach(function (): void {
    uamswp_auditor_role_reset();
    uamswp_auditor_role_g3_wpdb();
    UamswpAuditorRoleG5Record::reset();

    stubEscapeFunctions();
    stubTranslationFunctions();
    Functions\when('wp_unslash')->returnArg();
    Functions\when('sanitize_user')->alias('trim');
    Functions\when('get_admin_page_title')->justReturn('Auditor tools');
    Functions\when('admin_url')->alias(static fn (string $path = ''): string => 'https://example.test/wp-admin/'.$path);
    Functions\when('network_admin_url')->alias(static fn (string $path = ''): string => 'https://example.test/wp-admin/network/'.$path);
    Functions\when('add_query_arg')->alias(static fn (array $args, string $url): string => $url.'?'.http_build_query($args));
    Functions\when('number_format_i18n')->alias(static function (mixed $n): string {
        if (! is_int($n)) {
            throw new TypeError('number_format_i18n() was given '.get_debug_type($n));
        }

        return number_format($n);
    });
    Functions\when('submit_button')->alias(static function (string $text, string $type = 'primary', string $name = 'submit', bool $wrap = true): void {
        echo '<button class="'.$type.'" name="'.$name.'" data-wrap="'.($wrap ? 'p' : 'none').'">'.$text.'</button>';
    });
    Functions\when('wp_nonce_field')->alias(static function (string $action, string $name): void {
        echo '<input type="hidden" name="'.$name.'" value="nonce-for-'.$action.'">';
    });
    Functions\when('is_multisite')->justReturn(true);
    Functions\when('get_sites')->justReturn([(object) ['blog_id' => '1'], (object) ['blog_id' => '3']]);
    Functions\when('switch_to_blog')->alias(static function (int $id): void {
        UamswpAuditorRoleG5Record::$blogs[] = 'switch:'.$id;
    });
    Functions\when('restore_current_blog')->alias(static function (): void {
        UamswpAuditorRoleG5Record::$blogs[] = 'restore';
    });

    NetworkTools::$send_header = static function (string $header): void {
        UamswpAuditorRoleG5Record::$headers[] = $header;
    };
    NetworkTools::$terminate = static function (): never {
        UamswpAuditorRoleG5Record::$ended++;

        throw new RuntimeException('terminated');
    };
});

afterEach(function (): void {
    NetworkTools::$send_header = null;
    NetworkTools::$terminate = null;
    $_GET = [];
    $_POST = [];
});

/**
 * What the handlers did: the headers sent, the site switches and restores in
 * order, and how many times a handler ended the request.
 */
final class UamswpAuditorRoleG5Record
{
    /** @var list<string> */
    public static array $headers = [];

    /** @var list<string> */
    public static array $blogs = [];

    public static int $ended = 0;

    public static function reset(): void
    {
        self::$headers = [];
        self::$blogs = [];
        self::$ended = 0;
    }
}

/**
 * Configure the logins through the filter.
 *
 * @param  list<string>  $logins
 */
function uamswp_auditor_role_g5_logins(array $logins): void
{
    Filters\expectApplied('uamswp_auditor_role_logins')->andReturn($logins);
}

/**
 * The page's HTML, for a super admin.
 */
function uamswp_auditor_role_g5_render(): string
{
    Functions\when('current_user_can')->justReturn(true);

    ob_start();
    NetworkTools::render_page();

    return (string) ob_get_clean();
}

/**
 * The site switches and restores, in order.
 *
 * @return list<string>
 */
function uamswp_auditor_role_g5_blogs(): array
{
    return UamswpAuditorRoleG5Record::$blogs;
}

/**
 * Expect the redirect back to the screen with a result.
 */
function uamswp_auditor_role_g5_expect_redirect(string $done, int $count): void
{
    Functions\expect('wp_safe_redirect')->once()->with('https://example.test/wp-admin/network/settings.php?page=uamswp-auditor-network&done='.$done.'&count='.$count);
}

it('adds its network page and its three tools', function (): void {
    Actions\expectAdded('network_admin_menu')->once()->with([NetworkTools::class, 'register_page'], 10, 1);
    Actions\expectAdded('admin_post_uamswp_auditor_role_network_export')->once()->with([NetworkTools::class, 'handle_export'], 10, 1);
    Actions\expectAdded('admin_post_uamswp_auditor_role_network_sync')->once()->with([NetworkTools::class, 'handle_sync'], 10, 1);
    Actions\expectAdded('admin_post_uamswp_auditor_role_network_refresh')->once()->with([NetworkTools::class, 'handle_refresh'], 10, 1);

    NetworkTools::boot();
});

it('puts the page under Network Admin settings for super admins', function (): void {
    Functions\expect('add_submenu_page')->once()->with('settings.php', 'Auditor tools', 'Auditor', 'manage_network_options', 'uamswp-auditor-network', [NetworkTools::class, 'render_page']);

    NetworkTools::register_page();
});

it('names its page, capability, actions and nonce', function (): void {
    expect(NetworkTools::PAGE)->toBe('uamswp-auditor-network')
        ->and(NetworkTools::CAP)->toBe('manage_network_options')
        ->and(NetworkTools::EXPORT)->toBe('uamswp_auditor_role_network_export')
        ->and(NetworkTools::SYNC)->toBe('uamswp_auditor_role_network_sync')
        ->and(NetworkTools::REFRESH)->toBe('uamswp_auditor_role_network_refresh')
        ->and(NetworkTools::NONCE)->toBe('uamswp_auditor_role_nonce')
        ->and(Role::never_granted())->toContain(NetworkTools::CAP);
});

it('reads a finished tool\'s result from the query', function (array $query, string $notice): void {
    expect(NetworkTools::notice($query))->toBe($notice);
})->with([
    'one site synced' => [['done' => 'synced', 'count' => '1'], 'Logins synced: added to 1 site.'],
    'many sites synced' => [['done' => 'synced', 'count' => '1200'], 'Logins synced: added to 1,200 sites.'],
    'role rewritten' => [['done' => 'refreshed', 'count' => '4'], 'Rewrote the Auditor role on 4 sites.'],
    'role rewritten on one site' => [['done' => 'refreshed', 'count' => '1'], 'Rewrote the Auditor role on 1 site.'],
    'a negative count' => [['done' => 'synced', 'count' => '-5'], 'Logins synced: added to 0 sites.'],
    'no count' => [['done' => 'refreshed'], 'Rewrote the Auditor role on 0 sites.'],
    'a count that is not a number' => [['done' => 'refreshed', 'count' => ['9']], 'Rewrote the Auditor role on 0 sites.'],
    'no logins' => [['done' => 'no-logins'], 'UAMSWP_AUDITOR_ROLE_LOGINS names no logins, so there is nothing to sync.'],
    'unknown login' => [['done' => 'unknown-login'], 'No user has that login. Nothing was exported.'],
    'an unknown result' => [['done' => 'deleted'], ''],
    'a result that is not a string' => [['done' => ['synced']], ''],
    'nothing' => [[], ''],
]);

it('refuses the page to anyone without the capability, before reading anything', function (): void {
    Functions\expect('current_user_can')->once()->with('manage_network_options')->andReturn(false);
    Functions\expect('wp_die')->once()->with('You do not have permission to view this page.', 403)->andReturnUsing(static function (): never {
        throw new RuntimeException('wp_die');
    });
    Filters\expectApplied('uamswp_auditor_role_logins')->never();

    expect(fn () => NetworkTools::render_page())->toThrow(RuntimeException::class, 'wp_die');
});

it('shows the three tools, the configured logins and a result, escaped', function (): void {
    uamswp_auditor_role_g5_logins(['audit<b>', 'second']);
    $_GET = ['page' => 'uamswp-auditor-network', 'done' => 'synced', 'count' => '2'];

    $html = uamswp_auditor_role_g5_render();

    foreach ([
        '<h1>Auditor tools</h1>',
        '<h2>Export the log of every site</h2>',
        '<p>One CSV with the activity log rows of every site that has the log, under one header row. Times are UTC. Leave a field empty to include everything.</p>',
        '<label for="uamswp-auditor-network-login">Auditor login</label>',
        '<label for="uamswp-auditor-network-from">From</label>',
        '<label for="uamswp-auditor-network-to">To</label>',
        '<label for="uamswp-auditor-network-event">Event</label>',
        '<h2>Add the auditor logins to every site</h2>',
        '<p>New sites get the logins when they are created, and an existing site when the auditor signs in or visits it. This adds them to every existing site now.</p>',
        '<h2>Rewrite the Auditor role on every site</h2>',
        '<p>Each site rewrites the role on its next page load after a plugin update. This rewrites it on every site now.</p>',
        '<div class="notice notice-info is-dismissible"><p>Logins synced: added to 2 sites.</p></div>',
        '<form method="post" action="https://example.test/wp-admin/admin-post.php">',
        '<input type="hidden" name="action" value="uamswp_auditor_role_network_export">',
        '<input type="hidden" name="uamswp_auditor_role_nonce" value="nonce-for-uamswp_auditor_role_network_export">',
        '<input type="text" id="uamswp-auditor-network-login" name="login" value="">',
        '<input type="date" id="uamswp-auditor-network-from" name="from" value="">',
        '<input type="date" id="uamswp-auditor-network-to" name="to" value="">',
        '<option value="">All</option>',
        '<button class="secondary" name="" data-wrap="none">Export as CSV</button>',
        '<p>audit&lt;b&gt;, second</p>',
        '<input type="hidden" name="action" value="uamswp_auditor_role_network_sync">',
        '<input type="hidden" name="uamswp_auditor_role_nonce" value="nonce-for-uamswp_auditor_role_network_sync">',
        '<button class="secondary" name="" data-wrap="none">Sync logins to every site</button>',
        '<input type="hidden" name="action" value="uamswp_auditor_role_network_refresh">',
        '<input type="hidden" name="uamswp_auditor_role_nonce" value="nonce-for-uamswp_auditor_role_network_refresh">',
        '<button class="secondary" name="" data-wrap="none">Rewrite the role on every site</button>',
    ] as $fragment) {
        expect($html)->toContain($fragment);
    }

    foreach (Log::events() as $event) {
        expect($html)->toContain('<option value="'.$event.'">'.$event.'</option>');
    }

    expect($html)->not->toContain('names no logins');
});

it('shows no notice without a result, and no sync button without logins', function (): void {
    uamswp_auditor_role_g5_logins([]);

    $html = uamswp_auditor_role_g5_render();

    expect($html)->not->toContain('notice-info')
        ->and($html)->toContain('<p>UAMSWP_AUDITOR_ROLE_LOGINS names no logins.</p>')
        ->and($html)->not->toContain('uamswp_auditor_role_network_sync')
        ->and($html)->toContain('uamswp_auditor_role_network_refresh');
});

it('refuses each tool without the capability, before the nonce', function (string $handler): void {
    Functions\expect('current_user_can')->once()->with('manage_network_options')->andReturn(false);
    Functions\expect('wp_die')->once()->with('You do not have permission to do that.', 403)->andReturnUsing(static function (): never {
        throw new RuntimeException('wp_die');
    });
    Functions\expect('check_admin_referer')->never();

    expect(fn () => NetworkTools::{$handler}())->toThrow(RuntimeException::class, 'wp_die')
        ->and(uamswp_auditor_role_g5_blogs())->toBe([]);
})->with(['handle_export', 'handle_sync', 'handle_refresh']);

it('refuses each tool with a bad nonce, before it acts', function (string $handler, string $action): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\expect('check_admin_referer')->once()->with($action, 'uamswp_auditor_role_nonce')->andReturnUsing(static function (): never {
        throw new RuntimeException('bad nonce');
    });
    Functions\expect('wp_safe_redirect')->never();

    expect(fn () => NetworkTools::{$handler}())->toThrow(RuntimeException::class, 'bad nonce')
        ->and(uamswp_auditor_role_g5_blogs())->toBe([])
        ->and(uamswp_auditor_role_g3_db()->prepared)->toBe([]);
})->with([
    'export' => ['handle_export', 'uamswp_auditor_role_network_export'],
    'sync' => ['handle_sync', 'uamswp_auditor_role_network_sync'],
    'refresh' => ['handle_refresh', 'uamswp_auditor_role_network_refresh'],
]);

it('streams the rows of every site with the log as one CSV with one header, then ends', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\expect('nocache_headers')->once();
    // Site 1 has the log, site 3 does not, site 5 does.
    Functions\when('get_sites')->justReturn([(object) ['blog_id' => '1'], (object) ['blog_id' => '3'], (object) ['blog_id' => '5']]);
    Functions\when('get_option')->alias(static function (string $name): mixed {
        $blogs = uamswp_auditor_role_g5_blogs();
        $current = end($blogs);

        return $name === Log::OPTION && $current !== 'switch:3' ? Log::SCHEMA : false;
    });
    $user = uamswp_auditor_role_user_with(7, 'audit', ['auditor']);
    Functions\expect('get_user_by')->once()->with('login', 'audit')->andReturn($user);
    $_POST = ['login' => ' audit ', 'event' => 'view', 'from' => '2026-11-01', 'to' => '2026-11-12'];
    uamswp_auditor_role_g3_db()->results = [[uamswp_auditor_role_g3_row(4)], [uamswp_auditor_role_g3_row(9, '2026-11-06 10:00:00', 5)]];

    ob_start();

    try {
        NetworkTools::handle_export();
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('terminated');
    }

    $csv = (string) ob_get_clean();

    expect($csv)->toBe(
        "id,logged_at,user_id,user_login,blog_id,event,method,screen,url,detail\n"
        ."4,\"2026-11-05 10:00:00\",7,audit,1,view,GET,index.php,/wp-admin/,\n"
        ."9,\"2026-11-06 10:00:00\",7,audit,5,view,GET,index.php,/wp-admin/,\n"
    )
        ->and(UamswpAuditorRoleG5Record::$headers)->toBe(['Content-Type: text/csv; charset=utf-8', 'Content-Disposition: attachment; filename="auditor-log-all-sites-'.gmdate('Y-m-d').'.csv"'])
        ->and(UamswpAuditorRoleG5Record::$ended)->toBe(1)
        ->and(uamswp_auditor_role_g5_blogs())->toBe(['switch:1', 'restore', 'switch:3', 'restore', 'switch:5', 'restore'])
        ->and(uamswp_auditor_role_g3_db()->prepared[0])->toBe("SELECT * FROM `wp_uamswp_auditor_log` WHERE 1=1 AND user_id = 7 AND logged_at >= '2026-11-01 00:00:00' AND logged_at <= '2026-11-12 23:59:59' AND event = 'view' ORDER BY id DESC LIMIT 1000 OFFSET 0");
});

it('exports every auditor when no login is given', function (mixed $login): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\when('nocache_headers')->justReturn();
    Functions\when('get_sites')->justReturn([(object) ['blog_id' => '1']]);
    Functions\when('get_option')->justReturn(Log::SCHEMA);
    Functions\expect('get_user_by')->never();
    $_POST = $login === null ? [] : ['login' => $login];
    uamswp_auditor_role_g3_db()->results = [[]];

    ob_start();

    try {
        NetworkTools::handle_export();
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('terminated');
    }

    ob_end_clean();

    expect(uamswp_auditor_role_g3_db()->prepared[0])->not->toContain('user_id =');
})->with([
    'no field' => [null],
    'an empty field' => [''],
    'not a string' => [['audit']],
]);

it('exports nothing and says so for a login no user has', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\expect('get_user_by')->once()->with('login', 'nobody')->andReturn(false);
    Functions\expect('nocache_headers')->never();
    $_POST = ['login' => 'nobody'];
    uamswp_auditor_role_g5_expect_redirect('unknown-login', 0);

    expect(fn () => NetworkTools::handle_export())->toThrow(RuntimeException::class, 'terminated')
        ->and(UamswpAuditorRoleG5Record::$headers)->toBe([])
        ->and(uamswp_auditor_role_g5_blogs())->toBe([]);
});

it('adds the configured logins to every site and reports how many it added', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    // A second login no user has yet adds nothing, so the count is a sum, not a count of logins.
    uamswp_auditor_role_g5_logins(['audit', 'not-yet']);
    Functions\when('get_user_by')->alias(static fn (string $field, string $login): WP_User|false => $login === 'audit' ? uamswp_auditor_role_user_with(7, 'audit', ['auditor']) : false);
    // Already on site 1; added to site 3.
    Functions\when('is_user_member_of_blog')->alias(static fn (int $user_id, int $blog_id): bool => $blog_id === 1);
    Functions\when('get_option')->justReturn(Role::stamp());
    Functions\when('get_role')->justReturn(new stdClass);
    Functions\expect('add_user_to_blog')->once()->with(3, 7, 'auditor')->andReturn(true);
    uamswp_auditor_role_g5_expect_redirect('synced', 1);

    expect(fn () => NetworkTools::handle_sync())->toThrow(RuntimeException::class, 'terminated')
        ->and(UamswpAuditorRoleG5Record::$ended)->toBe(1);
});

it('says there is nothing to sync when no login is configured', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    uamswp_auditor_role_g5_logins([]);
    Functions\expect('get_user_by')->never();
    uamswp_auditor_role_g5_expect_redirect('no-logins', 0);

    expect(fn () => NetworkTools::handle_sync())->toThrow(RuntimeException::class, 'terminated')
        ->and(UamswpAuditorRoleG5Record::$ended)->toBe(1);
});

it('rewrites the role on every site and reports how many', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\expect('remove_role')->twice()->with('auditor');
    Functions\expect('add_role')->twice()->with('auditor', 'Auditor', array_fill_keys(Role::capabilities(), true));
    Functions\expect('update_option')->twice()->with(Role::OPTION, Role::stamp(), true);
    uamswp_auditor_role_g5_expect_redirect('refreshed', 2);

    expect(fn () => NetworkTools::handle_refresh())->toThrow(RuntimeException::class, 'terminated')
        ->and(uamswp_auditor_role_g5_blogs())->toBe(['switch:1', 'restore', 'switch:3', 'restore'])
        ->and(UamswpAuditorRoleG5Record::$ended)->toBe(1);
});

it('restores the site when the rewrite fails', function (): void {
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\when('remove_role')->alias(static function (): never {
        throw new RuntimeException('role failed');
    });

    expect(fn () => NetworkTools::handle_refresh())->toThrow(RuntimeException::class, 'role failed')
        ->and(uamswp_auditor_role_g5_blogs())->toBe(['switch:1', 'restore']);
});
