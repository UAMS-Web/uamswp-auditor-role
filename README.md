# UAMS Auditor Role

A must-use WordPress plugin that registers a read-only `Auditor` role, so a person can review content, site structure, templates, plugins and settings on a UAMS install without Administrator or Super Admin rights.

Viewing is not the same as changing. The role holds enough capabilities to open settings screens, so a default-deny guard refuses every write the role could make, and an activity log records what each auditor opened. The design decisions are in [`docs/DECISIONS.md`](docs/DECISIONS.md); the work is tracked in this repository's issues.

Status: built and verified on a local multisite. Not yet rolled out (#23). Deploy with [Deploying the plugin](docs/wiki/Deploying-the-plugin.md).

## How it works

The role holds `manage_options` so settings screens open, which means capabilities alone cannot keep it read-only. Four default-deny guard layers do: requests, AJAX actions, capabilities and database statements. Screens whose viewing is the exposure are hidden, and an activity log, an optional end date per account and a **Read-only audit mode** badge are the compensating controls.

The [wiki](https://github.com/UAMS-Web/uamswp-auditor-role/wiki) holds the rest of the documentation:

- [How the guard works](https://github.com/UAMS-Web/uamswp-auditor-role/wiki/How-the-guard-works): the four layers and the hidden screens.
- [Filters](https://github.com/UAMS-Web/uamswp-auditor-role/wiki/Filters): every filter a deployment can use to change the role.
- [WP-CLI commands](https://github.com/UAMS-Web/uamswp-auditor-role/wiki/WP-CLI-commands): the `wp auditor` commands.
- [Deploying the plugin](https://github.com/UAMS-Web/uamswp-auditor-role/wiki/Deploying-the-plugin), the guides for administrators, and [Troubleshooting](https://github.com/UAMS-Web/uamswp-auditor-role/wiki/Troubleshooting).

## What is in it

| Path | Purpose |
| --- | --- |
| `uamswp-auditor-role.php` | The main file: full plugin header, direct-access guard, PHP floor guard (fails closed), GPL notice. |
| `loader/` | The must-use loader stub, copied to the top level of `mu-plugins/`. Fails closed when the plugin folder is missing. |
| `includes/` | Namespaced code (`UAMSWeb\AuditorRole`) and a small autoloader, so a deployed branch needs no `vendor/`. |
| `uninstall.php` | The one place data is removed. Multisite-aware. |
| `readme.txt` | WordPress.org-format readme. |
| `languages/` | The `.pot` file. |
| `tests/Unit/` | Pest 5 and Brain Monkey: no WordPress, no database. |
| `tests/Integration/` | PHPUnit 9.6 on `wp-phpunit`, with its own `composer.json`. |
| `tests/Walk/` | The screen walk: every admin screen and AJAX action visited as an Auditor, with writes read from MySQL's binary log. |
| `scripts/` | `build-zip.mjs` (upload ZIP), `checksums.mjs` (the release checksum list), `check-release-tag.mjs` (the release tag against the version and `main`), `check-download-archive.mjs` (keep-list check), `lint-floor.php` (floor lint), `discover-files.php` (the file-only discovery fallback). |
| `docs/DECISIONS.md` | The decision log. |
| `docs/wiki/` | The wiki pages: deploying, offboarding, log review, the screen walk, writes on load and the reference. |
| `docs/wiki/` | The wiki's pages, published by the **Publish wiki** workflow. |

## Develop

```bash
composer install
composer setup:integration            # the integration suite's own Composer setup
composer test:unit                    # Pest
composer test:coverage                # Pest with line coverage of includes/ (needs PCOV)
composer mutate                       # mutation-test includes/ (needs PCOV); fails on any mutant not killed
composer mutate -- --path=includes/Role.php   # one class
composer test:integration             # PHPUnit 9.6 against WordPress and a database
composer stan                         # PHPStan
composer test:pint                    # formatting (composer fix:pint to apply)
composer test:phpcs                   # WordPress security sniffs
composer test:refactor                # Rector, dry run
composer check:archive                # the download holds only what the plugin runs
LINT_PHP=/path/to/php8.2 composer lint:floor   # parse shipped files on the floor PHP
```

### The test bar

Code under `includes/` is held to **mutation-clean**, not to a line-coverage percentage. A class meets the bar when `composer mutate -- --path=<file>` leaves no unexplained mutant:

- **killed:** a unit test fails when the mutant is applied;
- **deleted:** the mutant showed dead code, and it was removed;
- **equivalent:** no input can tell the mutant apart, so the line carries `@pest-mutate-ignore` and the covering test's docblock says which mutant survives and why.

An uncovered mutant (no test reaches the line) and an untested one (a test reaches it but nothing fails) both fail the bar. Line coverage only shows what a test touched; `composer test:coverage` is for finding where to start.

Read a run before trusting it. `0 Mutations for 0 Files created` is a setup failure (a wrong `--path`, no PCOV, no covering test), never a pass, and `.claude/skills/pest-testing/scripts/check-mutation-run.php <log>` fails on it. A mutant whose child process crashes is scored as killed, so a run that kills everything deserves a second look: `tests/bootstrap.php` carries the fix for the one such crash found so far, between Pest's mutation stream wrapper and Patchwork. A mutant that times out also reads as killed to Pest but fails the checker, so a test that calls back into the class under test fails on re-entry instead of recursing, and test stand-ins for the database fail on a read nobody queued instead of looping.

The screen walk's classes in `tests/Walk/src/` are held to the same bar. CI's `Mutation score` job, part of the shared chain, mutates the PHP files under `includes/` and `tests/Walk/src/` that a pull request (or a push to `main`) adds or changes, and fails on any mutant not killed. A manual run of the workflow mutates everything, and so does the weekly scheduled run (Mondays, on `main`), which catches decay no pull request touches.

Both need a coverage driver. PCOV locally: `pecl install pcov`, or the extension Herd bundles.

### The integration suite

It boots WordPress through `wp-phpunit` and **drops and rebuilds every table in its test database**.

1. Create a database you can afford to lose: `mysql -u root -e 'CREATE DATABASE uamswp_auditor_role_tests'`.
2. Check the plugin out inside a WordPress install (`wp-content/plugins/<slug>`), or point `WP_TESTS_ABSPATH` at a core copy: `wp core download --path=/tmp/wordpress --version=7.0.8`.
3. Run `composer test:integration`. Set `WP_MULTISITE=1` to run it as a multisite. `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and `WP_TESTS_DB_HOST` override the defaults. The bootstrap refuses to run against the install's own database.

## Public by default, and the switch for a private plugin

A plugin made from the template is **public** and runs its checks in GitHub Actions (`.github/workflows/ci.yml`), which calls the shared chain in `UAMS-Web/uams-ci-workflows` and keeps `integration` and `walk` as plain jobs beside the call.

To make a plugin **private**: make the repository private, delete `.github/workflows/ci.yml`, and run the same checks with the shared local CI runner instead (the `local-ci` skill and its `local-ci.json` template, delivered by the sync). Private repositories pay for Actions minutes, so the local runner is the default there. Keep `release.yml`; it only runs when a release is published.

## Cut a release

1. Raise `Version` in the header of the main file, and `Stable tag` and the changelog in `readme.txt`.
2. Merge to `main`, then publish a GitHub release whose tag is the version (`v1.2.3`), on a commit on `main`.
3. `release.yml` first runs `node scripts/check-release-tag.mjs`, which fails the release unless the tag is `v` and a version, the header, the `Stable tag` and a changelog entry at the tag all name that version, and the tagged commit is on `main`. Then it builds `uamswp-auditor-role-1.2.3.zip` from the tag with the download keep-list, writes `uamswp-auditor-role-1.2.3.sha256` (`node scripts/checksums.mjs`), and attaches both to the release. Build one locally with `composer build` (it lands in `build/`, which is ignored).

Sites deploy a branch through WP Pusher, so nothing is built at deploy time and no `dist/` directory is committed. Runtime libraries a plugin needs are committed.

## The download keep-list

A branch download is what WP Pusher installs, and a server may serve the plugin folder for every file type but PHP. `.gitattributes` therefore excludes everything and names back only what the plugin runs. When a runtime folder is added, add a `-export-ignore` line for it; `composer check:archive` and CI fail a change that ships anything else.

## Credits

Developed and maintained by UAMS Web Services.

Developers:

- Josh Daugherty
- Todd McKee
- Brent Passmore

## License

GPL-3.0-or-later. Copyright (C) 2026 University of Arkansas for Medical Sciences.
