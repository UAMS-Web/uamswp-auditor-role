<?php

/**
 * The plugin's own autoloader, includes/autoload.php.
 *
 * tests/bootstrap.php registers the plugin namespace with Composer's loader as
 * well, so that arch() can read it, and Composer then loads every plugin class
 * before the plugin's autoloader is asked. These tests call the plugin's
 * autoloader directly instead: each one requires the file again, takes the
 * closure that registration added, and unregisters it afterwards.
 *
 * The classes it loads are probes written into the closure's own directory
 * under a name no other test uses, and removed after the test.
 */

declare(strict_types=1);

/**
 * The autoload.php a test requires: in a mutation child mutating that file, the mutated copy.
 */
function autoload_test_file(): string
{
    $original = (string) realpath(__DIR__.'/../../includes/autoload.php');
    $tested = getenv('PEST_MUTATION_TESTING');
    $mutant = getenv('PEST_MUTATION_FILE');

    if (is_string($tested) && is_string($mutant) && $mutant !== '' && realpath($tested) === $original) {
        return $mutant;
    }

    return $original;
}

/**
 * Requires autoload.php again and returns the autoloader it registered, unregistered again.
 *
 * Fails the test when requiring the file registers no autoloader.
 */
function autoload_test_loader(): Closure
{
    $before = spl_autoload_functions();

    require autoload_test_file();

    $added = array_values(array_filter(
        spl_autoload_functions(),
        static fn (callable $loader): bool => ! in_array($loader, $before, true),
    ));

    foreach ($added as $loader) {
        spl_autoload_unregister($loader);
    }

    expect($added)->toHaveCount(1, 'Requiring autoload.php registers exactly one autoloader.');
    expect($added[0])->toBeInstanceOf(Closure::class);

    /** @var Closure $loader */
    $loader = $added[0];

    return $loader;
}

/**
 * Writes a probe class into a fresh folder beside autoload.php and returns its names.
 *
 * The folder carries a random suffix, so parallel workers never share one.
 *
 * @return array{dir: string, namespace: string, class: string}
 */
function autoload_test_probe(Closure $loader): array
{
    $suffix = bin2hex(random_bytes(6));
    $folder = 'AutoloadProbe'.$suffix;
    $dir = dirname((string) (new ReflectionFunction($loader))->getFileName()).'/'.$folder;
    $namespace = 'UAMSWeb\\AuditorRole\\'.$folder;

    expect(mkdir($dir))->toBeTrue("The probe folder {$dir} is created.");

    file_put_contents($dir.'/Probe.php', "<?php\n\nnamespace {$namespace};\n\nfinal class Probe {}\n");

    return ['dir' => $dir, 'namespace' => $namespace, 'class' => $namespace.'\\Probe'];
}

/**
 * Removes a probe folder and the file in it.
 */
function autoload_test_remove_probe(string $dir): void
{
    @unlink($dir.'/Probe.php');
    @rmdir($dir);
}

it('loads a plugin class in a nested namespace from the matching path', function (): void {
    $loader = autoload_test_loader();
    $probe = autoload_test_probe($loader);

    try {
        expect(class_exists($probe['class'], false))->toBeFalse();

        $loader($probe['class']);

        expect(class_exists($probe['class'], false))->toBeTrue();
    } finally {
        autoload_test_remove_probe($probe['dir']);
    }
});

it('ignores a class outside the plugin namespace whose remainder names a plugin file', function (): void {
    $loader = autoload_test_loader();
    $probe = autoload_test_probe($loader);

    // As long as the plugin prefix, so a loader that skipped the prefix check would reach the probe's file.
    $foreign = 'Foreign\\AuditorRole\\'.substr($probe['class'], strlen('UAMSWeb\\AuditorRole\\'));

    try {
        expect(strlen('Foreign\\AuditorRole\\'))->toBe(strlen('UAMSWeb\\AuditorRole\\'));

        $loader($foreign);

        expect(class_exists($probe['class'], false))->toBeFalse();

        // Control: the plugin's own name for the same file does load it.
        $loader($probe['class']);

        expect(class_exists($probe['class'], false))->toBeTrue();
    } finally {
        autoload_test_remove_probe($probe['dir']);
    }
});

it('does nothing for a plugin class with no file', function (): void {
    $loader = autoload_test_loader();
    $class = 'UAMSWeb\\AuditorRole\\AutoloadMissing'.bin2hex(random_bytes(6));

    $loader($class);

    expect(class_exists($class, false))->toBeFalse();
});
