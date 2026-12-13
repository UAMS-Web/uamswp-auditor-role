<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Expression\InlineIfToExplicitIfRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\If_\UnwrapFutureCompatibleIfPhpVersionRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/includes',
        __DIR__.'/tests',
        __DIR__.'/scripts',
        __DIR__.'/uamswp-auditor-role.php',
        __DIR__.'/uninstall.php',
    ])
    ->withSkip([
        __DIR__.'/tests/Integration/vendor',
        // The floor guard in the main file is deliberate: it protects a site
        // downgraded underneath an active plugin.
        UnwrapFutureCompatibleIfPhpVersionRector::class => [__DIR__.'/uamswp-auditor-role.php'],
        // The same guard runs on the PHP it refuses, so it keeps syntax older
        // than an arrow function (PHP 7.4) and the cast an older WP_User needs.
        ClosureToArrowFunctionRector::class => [__DIR__.'/uamswp-auditor-role.php'],
        RecastingRemovalRector::class => [__DIR__.'/uamswp-auditor-role.php'],
        // WordPress hooks take `[Class::class, 'method']` callables: remove_action()
        // finds a hook by the callable it was added with, and a first-class
        // callable is a new Closure on every call, so it could never be removed.
        ArrayToFirstClassCallableRector::class,
        // Plugin files open with WordPress's `defined('ABSPATH') || exit;` guard,
        // which Rector 2.9.3 would rewrite as an if block wherever it appears.
        InlineIfToExplicitIfRector::class,
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
    )
    // The supported floor, not the development PHP.
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withPhpSets(php82: true);
