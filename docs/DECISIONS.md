# Decision log

The canonical record of why the project is the way it is: the reasoning and the rejected alternatives behind decisions that have closed. It guards against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question or picking an approach, check here first. The path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record, or make the case to revisit it.

**When a decision closes, record the verdict in both places.** Capture the what, the why and the rejected alternatives here (the cross-ticket index) and in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two consistent. Put the full reasoning in the relevant `docs/` companion when the decision touches a documented area. The issue tracker stays the system of record for a single ticket's status.

## How to add an entry

Entries run oldest first, one per closed decision, so a new entry is appended to the end of the file. Keep it terse; the companion or the issue carries the depth.

Every entry heading is `## YYYY-MM-DD`, a space, and a short title. Leave exactly one blank line above each heading. The check (`decision-log` skill) fails on a heading dated earlier than the one before it, and on a heading that sits directly under the previous line.

```markdown
## YYYY-MM-DD <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the docs/ companion or the GitHub issue holding the full reasoning>
```

---

## 2026-11-05 Scope and shape of the Auditor role (area: design)

**Decision.**

- **One must-use plugin** registers a read-only `Auditor` role, so the role cannot be deactivated by a site administrator.
- **Default-deny read-only guard.** The role holds `manage_options` so settings pages can be viewed, which makes the guard the only control against a write. Anything not on an allowlist is refused.
- **Database write block.** A `query` filter refuses non-read statements during an Auditor session, except a short allowlist (the session token, the activity log, adding an auditor login to a site).
- **Sensitive screens are hidden by default.** The denylist is filterable, and an entry can be removed per screen.
- **No default expiry.** An optional end date per account; login is refused after it.
- **No `list_users`.** The role cannot list other users.
- **Password reset by email only.** The role cannot change its own password from the profile screen.
- **Custom activity-log table**, with an administrator-only viewer, a CSV export and a WP-CLI command. Retention is a setting on the log screen, one year by default, pruned by a scheduled job outside any Auditor session.
- **Network visibility** comes from a separate read-only WP-CLI export with secrets masked. Network admin screens stay unreachable.

**Why.** Capabilities alone cannot express "view but never change", the install count makes a per-site manual setup impractical, and an audit needs a record of what the account touched.

**Rejected.** Using an existing activity-log plugin (not on every install). A hard expiry by default (the audit has no fixed end). Showing every settings screen (viewing a secret is the exposure).

**Companion.** The plugin's issues on this repository's tracker.

## 2026-11-05 Choices made while building the guard (#3)

**Decision.**

- **Two more granted capabilities.** `upload_files` (the Media library) and `manage_categories` (the term screens) join the granted list. Their writes are refused like every other.
- **The guard reads the auth cookies on `plugins_loaded`**, before WordPress sets the current user, and checks again on `init`, so a POST is refused before any regular plugin's `init` or `admin_init` handler runs and any other way in is still covered.
- **Every non-read request is refused site-wide**, not only in the admin and the REST API, because the database guard would refuse a front-end form's write anyway and a clear refusal beats a silent failure.
- **Refused statements fail quietly.** The `query` filter returns an empty statement, so wpdb returns false and the page renders. The refusal is logged with its table and, for options, the option name. Transients are refused like any other write; see `docs/wiki/Writes-on-load.md`.
- **The plugin's own writes go through `DatabaseGuard::bypass()`**, and the session token through a subclass of core's session manager, not through a table or meta-key allowlist in the filter, which a third-party write to the same table could ride.
- **Fail closed.** The loader stub and the PHP floor guard strip every capability from an Auditor account when the plugin is not loaded, because the role persists in the database with `manage_options`.
- **Plugins screen on multisite follows core.** Where the network has not enabled the Plugins menu for site administrators, the role cannot open it either; `wp auditor discover` and `wp auditor network-export` carry the plugin list. *Superseded on 2026-11-10: see "The Plugins screen past the network setting".*
- **Dashboard widgets that write or summarize a hidden screen are removed** for the role (Quick Draft, WP Mail SMTP reports), through a filterable list.
- **`wp-login.php` sign-in, password reset and a User Switching switch-back are not an Auditor session**, so a reset by email works and an administrator testing the role can switch back. *Amended on 2026-12-03: see "An Auditor on a sign-in action runs signed out".*

**Why.** Each one either closes a gap the issue text left open or follows from testing the role against the uamshealth.com plugin set on a local multisite.

**Rejected.** Allowing transients by default (the issue asks for refusal and a per-case decision). Granting the Plugins screen past the network setting (wider than a site administrator; adopted on 2026-11-10, see below). An allowlist of usermeta keys for the session token (a window another write could pass through).

**Companion.** `docs/wiki/Writes-on-load.md`, `docs/wiki/Deploying-the-plugin.md`, and the pull request for #3.

## 2026-11-06 Mutation testing in the Unit suite and CI (#4)

**Decision.**

- **`composer mutate`** runs Pest's `--mutate --everything --parallel --min=100 --path=includes`, so it exits non-zero on any mutant not killed. `--everything` because the tests do not declare `covers()`. A later `--path` scopes it to one class.
- **A child-process fix in `tests/bootstrap.php`.** Pest swaps a mutant in through a `file://` stream wrapper, and Patchwork (Brain Monkey) wraps the same protocol. In a mutant's child the two collided on a directory call and the child fatal-errored before any test ran, and Pest scores a failed child as killed. Every mutant read as killed whatever the tests asserted. In a child, the bootstrap now turns Pest's wrapper off before Patchwork loads and loads the mutated copy through the plugin's class path. A planted mutant no test can see now survives, and a planted mutant a test asserts against is killed.
- **The CI job mutates changed files only, on a push to `main` as well as on a pull request.** The shared template mutates everything on a push. Until each class reaches the bar under its own issue, that would hold `main` red for code no pull request touched. A manual run still mutates everything, and a weekly schedule (Mondays) runs the same full pass on `main` to catch decay no pull request touches (#42).
- **The run is read by `scripts/check-mutation-run.php`**, not by Pest's exit status alone: it fails on zero mutants and on any untested or uncovered mutant. The `pest-testing` skill's checker it replaces was not synced to this repository then. Since 2026-12-27 the shared chain runs the pass and reads it with that checker, which is synced now, and the plugin's own copy is gone (#202).
- **Linux only.** Pest itself has run on Windows and macOS too since 2026-12-27 (#201).

**Why.** The later issues close against a mutation-clean bar, and a bar is only as good as the instrument that measures it. The collision was found because a mutant planted to be unkillable was reported killed.

**Rejected.** Mutating everything on a push to `main` (red on code no change touched). Trusting Pest's exit status (passes on zero mutants in some configurations). Replacing Brain Monkey to avoid Patchwork (a rewrite of every unit test for a bootstrap-sized problem).

**Companion.** The pull request for #4, which records the honest per-class baseline.

## 2026-11-06 Bringing every class to mutation-clean (#5 to #21)

**Decision.**

- **Lists are methods, not constants.** The capability, screen, request, AJAX, event and retention lists (`Role::granted()`, `MetaCaps::defaults()`, `Screens`, `RequestGuard::get_actions()` and the rest) return arrays from methods. A constant has no executable line, so a test can never be seen to cover an entry, and each entry's removal was an uncovered mutant. Each test pins its list against the names in the issue, written out in the test.
- **Entries the prefix rule already covers are removed** from the never-granted and denied lists (`install_`, `update_`, `delete_`): removing one changed nothing.
- **Equivalent mutants are designed out, not annotated.** No class carries `@pest-mutate-ignore`. Values only the keys of which are read, casts a value already has, and default numbers a mutant could shift were restructured instead.
- **The request guard's XML-RPC decision takes the request kind as an argument** (`RequestGuard::xmlrpc_refusal()`), because a constant cannot be undefined in a test process, and the guard reads the auth cookies only once `plugins_loaded` has fired.
- **One log row per request**: `refused` with any refused statements, else `db_refused`, else `view`. Two rows for one request double-counted.
- **The log command is read-only** (`list` and `export`, with `--all-sites`), per #13; pruning is the scheduled job's alone, registered once per network on the main site, and one run prunes every site by that site's retention.
- **Side effects the Unit suite cannot observe go through seams**: the CSV export's headers and each admin-post handler's `exit` are overridable closures, defaulting to `header()` and `exit`.
- **The end-date nonce has its own field name.** It shared the date field's name, so the date overwrote the nonce and every save from the profile screen failed its nonce check.
- **Reports read option lists that are not arrays as empty**, instead of casting `false` to `[false]`.
- **`uamswp_auditor_role_logins` filters the multisite logins** after the constant, so a deployment or a test can supply them.
- **`includes/autoload.php` has no direct-access guard.** It only registers an autoloader, so a direct request prints and loads nothing, and the guard ran where no test could cover it.
- **The database guard keeps every refused statement for the request** and logs the first ten; its bypass is a saved-and-restored flag rather than a depth counter.
- **Test stand-ins fail fast.** A WordPress class the Unit suite needs is a Mockery double or a `class_exists()`-guarded definition excluded from static analysis, and one shared WP-CLI double serves every command test (`tests/Support/wp-cli-double.php`): two guarded doubles of one class break whichever loads second. A database stand-in fails on an unqueued read, and a test that calls back into the class under test fails on re-entry, because a looping or recursing mutant times out on a CI runner while it reads as killed locally.

**Why.** The issues close against the mutation-clean bar from #4, and each choice here either made a mutant killable or removed one that no input could reach. Two real defects surfaced on the way: the end-date save and the report casts.

**Rejected.** Annotating equivalent mutants (each one was avoidable). Keeping lists as constants with a separate test of the constant (the mutant stays uncovered: Pest cannot attribute a constant to a test). A per-PR WP-CLI double (it broke the suite when two merged).

**Companion.** Pull requests #26, #27, #28, #30 and #31.

## 2026-11-06 The screen walk, and refusing writes while plugins load (#19)

**Decision.**

- **The walk reads writes from MySQL's binary log**, outside WordPress, rather than from the guard's own log or from table checksums. Every committed change by any connection is in it, so a write that passes the guard by any path shows, and it costs a position read per request where checksums of a 1.8 GB database would not finish. It requires the log on in row format, and the walk checks that and proves itself on a probe write before trusting an empty window.
- **Every menu slug on every site, and each AJAX action once.** A screen renders its own site's data, so it is visited on each site; an action is the same code on every site that registers it, so it is visited once. On the local network that is 3,994 requests rather than about 14,600.
- **WP-Cron is off on a walked install.** A cron run a visit sets off writes as an anonymous request, and the walk cannot tell it from the visit's own write.
- **While regular plugins load, a login cookie that names an Auditor refuses writes, unvalidated.** The functions that validate a cookie are pluggable and load after the plugins, so until then the guard could not tell an Auditor's request, and a plugin that wrote as it loaded passed. The first walk found Ajax Search Pro doing so on every request. The cookie's HMAC is not checked: a forged cookie that names an Auditor can only refuse its own request's writes. That answer is held apart from the validated one, which it never stands in for. Before, the "not an Auditor" answer the early write caused was held for the whole request, so the `plugins_loaded` request check also skipped and writes before `init` passed.
- **The walk's classes are held to the mutation-clean bar**, in `tests/Walk/src/`, which joins the coverage source, and the test bootstrap swaps a mutant in for any class Composer maps.
- **CI walks the public plugin set in `tests/Walk/plugins.txt`** on the WordPress version the integration suite runs, so a plugin that needs a newer core (Contact Form 7 needs 7.1) is left out, and walks again with a planted write that must fail the run.

**Why.** #19 asks for evidence that the guard holds against the real plugin set, and evidence needs an instrument the guard does not control.

**Rejected.** Checksumming every table around each request (minutes per request on the local database). Reading only the guard's refusals (it cannot see what it let through). Validating the cookie early by loading the pluggable functions ahead of plugins (a plugin may replace them). Visiting each AJAX action on every site (four times the requests for the same code).

**Companion.** `docs/wiki/Running-the-screen-walk.md`, `docs/wiki/Writes-on-load.md`, and the pull request for #19.

## 2026-11-09 CI calls the shared chain (#39)

**Decision.**

- **`ci.yml` calls `UAMS-Web/uams-ci-workflows` (pinned to `v0.9.0`) through one `checks` job** for the lint, static-analysis and Unit chain, with `floor-lint`, `download-archive` and `phpcs` switched on, `linux-only`, and `pest-command: composer test:unit`. Since 2026-12-27 the call no longer sets `linux-only`, and Pest runs on Windows and macOS too (#201). The job named `CI` stays and `needs:` the call and the plain jobs.
- **`integration`, `mutate` and `walk` stay as plain jobs beside the call.** Since 2026-12-27 only `integration` and `walk` do; `mutate` moved into the call (#202). The reasons as they stood: The chain has no MySQL service or WordPress download, this plugin's `mutate` selects changed files under `includes/` and `tests/Walk/src/` and reads its run with `scripts/check-mutation-run.php`, and the screen walk is this plugin's own. The call passes `mutate: false`, so the chain's mutation jobs do not run.
- **The setup action installs the Integration suite's Composer setup by default**, as the plugin template's does, because the chain's PHPStan job calls the action with no inputs and the analysis scans `tests/Integration/vendor`.
- **The three plain jobs no longer wait on `rector` and `phpstan`**, which now run inside the call; they run beside it.

**Why.** One CI definition for every repository, with nothing the old file checked left uncovered.

**Rejected.** Moving `mutate` into the chain (mutation testing is out of scope for #39, and the chain's job reads its run with a different script; both reasons ended, and it moved on 2026-12-27, #202). Passing `integration: 'true'` from the caller (the chain gives a caller no way to set the called action's inputs).

## 2026-11-10 ShortPixel's background processor in an Auditor session (area: third-party plugins)

**Decision.**

- **ShortPixel's processor script is turned off for an Auditor** through ShortPixel's own `shortpixel/processorjs/disable` filter, so an Auditor's browser no longer asks `admin-ajax.php` to optimize images from the site's shared queue. Media and editor screens still show each image's ShortPixel status.
- **ShortPixel's settings and Bulk screens are hidden.** The settings screen shows the API key, and the role holds `manage_options`; ShortPixel runs the processor on the Bulk screen even with the filter set, and that screen only starts a run.
- **`shortpixel_image_processing` stays off the AJAX allowlist.** It writes files and rows.

**Why.** The request guard refused the action correctly, and ShortPixel showed the refusal as a fatal error every few seconds on the Media screens.

**Rejected.** Not loading ShortPixel for an Auditor through `shortpixel/plugin/init` (simpler, but it hides the optimization status an audit can need). Allowlisting the action (a write).

**Companion.** `docs/wiki/Writes-on-load.md`.

## 2026-11-10 Find-a-Doc's provider and location list screens (area: role)

**Decision.**

- **Four more granted capabilities.** `edit_physicians` and `read_private_physicians` (UAMSWP Find-a-Doc's `provider` post type) and `edit_locations` and `read_private_locations` (its `location` post type) join the granted list. Each opens a list screen or shows private posts on it, as `edit_posts` and `read_private_posts` do for posts; the guard refuses every write they would allow.
- **None of the types' other capabilities are granted.** `edit_others_*`, `edit_published_*`, `publish_*` and `delete_*` stay off the list, so the post editor stays closed for both types.
- **`Role::VERSION` is raised to `2`**, so every site rewrites the role.

**Why.** Both post types map `edit_posts` to their own capability, so without it the Providers and Locations menus showed only their taxonomy screens.

**Rejected.** Granting the capabilities through `uamswp_auditor_role_capabilities` in a deployment (the plugin already names UAMS plugins in its hidden screens, and a filter would leave the default role unable to read two of the site's main content types).

## 2026-11-10 The Customizer (area: capabilities)

**Decision.**

- **`customize` is denied** for an Auditor in `MetaCaps::defaults()`. Core maps it to `edit_theme_options`, which the role holds so Appearance > Menus and Widgets open, so without the denial the Customizer, its menu item, the admin bar "Customize" link and the themes screen's "Customize" and "Live Preview" buttons were all available.
- **`customize.php` is a hidden screen** as well, so a direct visit gets the hidden-screen message.

**Why.** Every Customizer control saves a changeset, so the screen is a write surface with nothing to read that Appearance and the front end do not already show. `edit_css` was already denied.

**Rejected.** Dropping `edit_theme_options` from the granted list (it would close Menus and Widgets, which an audit reads).

## 2026-11-10 Viewing drafts on the front end (area: capabilities)

**Decision.**

- **`edit_post` and `edit_page` answer `read` for an Auditor on a front-end read** (not the admin, AJAX, REST or cron; a GET or HEAD), for a post of a viewable type in a protected status (draft, pending, scheduled, and any status a plugin registers as protected). WordPress shows such a post, by preview link or by `?p=<id>`, only to a user who passes `edit_post`, and every post type's own edit capability resolves through these two.
- **Everywhere else the check is unchanged**, so the post editor stays closed, and published and private posts keep their own capabilities.
- **The front-end admin bar "Edit" link and the theme's `edit_post_link()` output are removed** for the role, since the allowance makes them appear on a draft and they lead to the refused editor.

**Why.** Reading another user's draft is part of an audit, and the role held no capability that allowed it.

**Rejected.** Granting `edit_others_posts`, `edit_others_pages` and each custom post type's equivalents (it opens the post editor for every post, whose load writes the post lock and autosave, and needs every type's capabilities named per deployment). Checking the `WP_CLI` and `XMLRPC_REQUEST` constants as well (XML-RPC sign-in is already refused for the role, a WP-CLI run is server access with the database guard still in place, and a constant cannot be tested both ways in one process).

## 2026-11-10 The Plugins screen past the network setting (area: capabilities)

**Decision.**

- **An Auditor can open the Plugins screen on a network that has not enabled the Plugins menu for site administrators.** For an Auditor's `activate_plugins` check, `MetaCaps::map()` drops the `manage_network_plugins` that core's `map_meta_cap()` adds for that network setting, so the check resolves to `activate_plugins`, which the role holds. *Narrowed on 2026-11-12: the check passes only on the site's Plugins screen; see "The plugins check off the Plugins screen".*
- **The screen stays a list.** `activate_plugin`, `deactivate_plugin` and `deactivate_plugins` stay denied, and the `install_`, `update_` and `delete_` families stay never granted, so no row action shows. The bulk "Activate" and "Deactivate" options, which core adds without a capability check, are removed for the role through `bulk_actions-plugins`. Network-active plugins, and inactive network-only ones, are listed for the role through `show_network_active_plugins`; core labels each "Network Active" or "Network Only" in place of its actions and gives it no bulk checkbox.
- **Site administrators are unchanged**: the network setting still closes the screen to them.

**Why.** An audit reads the plugin list, and `wp auditor discover` and `wp auditor network-export` give it only to someone with server access.

**Rejected.** Keeping the earlier decision that the screen follows core (the list stays out of reach in the browser). Filtering the `menu_items` site option to add `plugins` in an Auditor session (it changes a network option's value for every reader in the request, not one capability check).

## 2026-11-12 The plugins check off the Plugins screen (area: capabilities)

**Decision.**

- **An Auditor passes the `activate_plugins` check only on a site's Plugins screen** (`plugins.php`, not the network admin's), where `manage_network_plugins` is still dropped from it. On every other request the check is denied, on a single site and on a network with the Plugins menu enabled for site administrators as well, where the role's own `activate_plugins` had passed it everywhere since the role was built.
- **Core's Plugins menu entry, and its Installed Plugins submenu entry, ask for `read` in an Auditor session**, so the entry shows on every screen and opens `plugins.php`, where the check passes.

**Why.** Plugins read `activate_plugins` as "may act on plugins". WP Mail SMTP redirects such a user to its setup wizard while its activation flag is set, and deletes the flag first; the Auditor's delete is refused, so every main-site admin request redirected, and the screen walk loaded none of 38 screens (#84). A flag kept in an option with no expiry would redirect the Auditor until an administrator loaded an admin screen.

**Rejected.** Keeping the check true everywhere and making known activation-redirect flags read as unset for an Auditor (each plugin with the pattern needs its own entry, and an unknown one is found only when it redirects). Leaving the role as it is and making the screen walk wait out the redirect (the defect stays for a flag with no expiry, and the walk stops showing it).

## 2026-11-12 Plugin activation redirects keyed on a capability the role holds (area: third-party plugins)

**Decision.**

- **Listed activation-redirect flags read as `false` in an Auditor session** (`ActivationFlags`), through the `option_<name>` and `transient_<name>` filters, hooked late on `init`. The default list is SEOPress's `seopress_activated` option and WP Mail SMTP's `wp_mail_smtp_activation_redirect` transient (its redirect is keyed on `activate_plugins`, which an Auditor passes on the Plugins screen), and `uamswp_auditor_role_activation_flags` adds `option:<name>` or `transient:<name>` entries but cannot drop a default. Nothing is written, so the next administrator is still redirected.
- **SEOPress's and WP Mail SMTP's setup wizards (`page:seopress-setup`, `page:wp-mail-smtp-setup-wizard`) are hidden screens.** Each saves its plugin's settings, and WP Mail SMTP's takes the mailer's credentials.

**Why.** SEOPress redirects a user who can `manage_options` to its wizard while the option is `yes`, and deletes the option first. The role holds `manage_options` so settings screens can be read, and its delete is refused, so the redirect repeated on every admin screen until an administrator loaded one (#87). On the CI walk it sent all 38 of the main site's ordinary screens to the wizard.

**Rejected.** Cancelling any redirect a plugin issues during `admin_init` on an Auditor's screen view (it reaches unknown plugins too, but cancels legitimate redirects with them). Taking SEOPress out of the CI walk (the defect stays on a real install).

## 2026-11-13 The network jobs in the admin (area: operations)

**Decision.**

- **A super-admin screen under Network Admin > Settings > Auditor** (`NetworkTools`) runs three jobs that only WP-CLI ran: the log of every site as one CSV (`log export --all-sites`), adding the configured logins to every site (`sync-sites`), and rewriting the role on every site (`refresh-role --network`).
- **Each tool calls the code its command calls** (`LogQuery::write_csv()`, `Network::sync_all()`, `Role::register()`), so the two routes cannot drift.
- **Every tool needs `manage_network_options`** and its own nonce, checked in that order. The role never holds the capability, and the request guard refuses `admin-post.php` to an Auditor before either check.
- **`discover` and `network-export` stay WP-CLI only** for now.

**Why.** WP-CLI on a host can fail before WordPress loads (a `wp-config.php` the SSH user cannot read), which left the network jobs with no route at all.

**Rejected.** A per-site screen for the sync and the refresh (both are network-wide). Batching the sync and refresh across requests (one request per run until a network's size shows it is needed).

**Companion.** `docs/wiki/Offboarding-an-auditor.md` and `docs/wiki/Reviewing-the-activity-log.md`, `docs/wiki/Deploying-the-plugin.md`.

## 2026-12-02 No admin notices in an Auditor session (area: design)

**Decision.**

- **Every callback on `admin_notices`, `all_admin_notices`, `network_admin_notices` and `user_admin_notices` is removed in an Auditor session** (`Notices`), on `in_admin_header` at `PHP_INT_MAX`, just before WordPress prints them. Core's update nags go with every plugin's and theme's notices.
- **Administrators keep every notice**, including this plugin's own fail-closed warnings, which print only when the plugin is not loaded and so never meet `Notices`.

**Why.** The role can act on none of them, and a notice's dismiss link or button is a write the guard refuses, so a dismissible notice came back on every screen.

**Rejected.** Removing notices for every user (a site-wide change outside this plugin's job, and it would hide the fail-closed warning). Keeping core's notices (the role can update nothing either). A filterable allowlist of notices to keep (no notice found that an Auditor needs).

**Companion.** The wiki page How the guard works.

## 2026-12-02 An Auditor's admin bar keeps core's items only (area: design)

**Decision.**

- **The admin bar keeps a fixed list of core node IDs and removes every other node** for an Auditor (`AdminBar::kept_nodes()`, `kept_trees()`), in place of the list of nodes to remove (`new-content`, `fwp-cache`, `comments`). Kept: the toggle, the WordPress logo, My Sites and the account menu with everything under them; the site menu's Dashboard, Visit Site and Plugins; the command palette; the view, edit, preview and archive links; search; the recovery-mode notice; and the badge.
- **The removal runs on `wp_before_admin_bar_render` at `PHP_INT_MAX`**, not `admin_bar_menu`, so a plugin that adds its node on the render action is removed too.
- **`uamswp_auditor_role_admin_bar_nodes`** lets a deployment keep another node by ID.

**Why.** Plugins put status and alert items in the bar (SEOPress's noindex warning, WP Mail SMTP's alert, a data-layer status item found only on the server), which the role cannot act on, and naming each one missed the next. A keep-list removes the item no one has seen yet.

**Rejected.** Adding each plugin's node ID to the removal list (it missed an item installed only on the server). Keeping every child of the site menu (a plugin's action can sit there).

**Companion.** The wiki pages How the guard works and Filters.

## 2026-12-03 REST reads outside core's namespaces are refused (area: security)

**Decision.**

- **An Auditor's REST read is refused unless its route is in an allowed namespace**: the API's index, `wp/v2`, `oembed/1.0`, `wp-block-editor/v1` and `wp-site-health/v1`. Every plugin's namespace is refused, as every plugin's AJAX action already is.
- **`/wp-site-health/v1/directory-sizes` is refused inside its allowed namespace**, because only the hidden Site Health Info tab reads it.
- **The check runs on `rest_dispatch_request` at `PHP_INT_MAX`** and reads the route WordPress matched, not the path as sent: core matches a path to a route without regard to case, so `/Ninja-Forms-Submissions/...` reaches the same route.
- **A refused read is logged as `rest-hidden:<path>` only when the API is serving the request.** The block editor preloads routes while a screen loads, and that page view is not a refusal.
- **`uamswp_auditor_role_rest_namespaces`** lets a deployment add a namespace.
- **Allowed REST reads are still not logged**, as before, so the block editor's many reads per screen do not fill the log.

**Why.** Before this, the request layer refused only REST writes. A plugin's read route gated on `manage_options`, which the role holds, returned what the plugin's hidden screen shows: Ninja Forms' `GET /wp-json/ninja-forms-submissions/submissions/get` returned form submissions, with no row in the log.

**Rejected.** A denylist of known plugin routes (it misses the next plugin, the reason the AJAX list is an allowlist). Checking the path as sent (bypassed by changing its case). `wp-abilities/v1` in the allowed list (its `run` route executes an ability on a GET, and `core/get-environment-info` reports what the hidden Info tab shows).

**Companion.** The wiki pages How the guard works and Filters.

## 2026-12-03 An Auditor on a sign-in action runs signed out (area: security)

**Decision.**

- **An Auditor's request for an exempt `wp-login.php` action runs signed out**: sign-in (the default action), the password-reset actions and a post password. `RequestGuard::sign_out_exempt_login()` on `determine_current_user` at `PHP_INT_MAX` answers no user for an Auditor there, so every plugin that loads on the request sees a visitor.
- **A User Switching switch back is no longer exempt.** It checks a nonce made for the auditor, so it must run signed in, and its only write is the session token, which passes the guard through `SessionTokens`. It now runs under the guard and the log.
- **The exemption still turns off the guard and the log** for those actions, so a reset by email writes the new password and the sign-in writes its session.

**Why.** An exempt action turned off the request guard, the database guard and the log for the whole request, while the auditor's cookie still made the auditor the current user before `init`. Every plugin's `init` and `wp_loaded` handler then ran as the auditor, with `manage_options` and no guard: a GET or POST to `wp-login.php`, with no action or `action=postpass`, could carry any plugin's own action and its nonce and leave no row in the log. Core's sign-in, reset and post-password code reads the cookie or the password itself, never the current user, so signing the request out changes none of them.

**Rejected.** Keeping the guard on for exempt actions (a reset by email from a browser still signed in would report success while the database refused the new password). Narrowing the list to the reset actions (any exempt action opened the same window).

## 2026-12-03 A custom sign-in path is wp-login.php from the start of the request (area: security)

**Decision.**

- **`Session::script()` names a request for a custom sign-in path `wp-login.php`**, before any plugin does, so the request guard, the exempt sign-in actions and the log treat it as the sign-in screen.
- **WPS Hide Login's path is found as that plugin finds it**: the site's `whl_page`, else the network's when the plugin is active across the network, else `login`, under the site's home path. None while the plugin is not loaded.
- **`uamswp_auditor_role_login_paths`** adds another plugin's path. The list is held once every plugin has loaded.

**Why.** WPS Hide Login sets `$pagenow` to `wp-login.php` on `plugins_loaded` at 9999, after the request guard checks the request on `plugins_loaded` at `PHP_INT_MIN`. The guard read `/uams-login/` as `index.php` and refused a POST from a browser still signed in as an Auditor (a password reset, a post password, a sign-in over a live session) as `method:POST`, and logged it under `index.php` (#144).

**Rejected.** Checking later than `plugins_loaded` (a regular plugin's own `plugins_loaded` handler would run first). Reading WPS Hide Login's query-string form for a site without pretty permalinks (UAMS sites have them; the filter covers it).

**Companion.** The wiki page Filters.

## 2026-12-03 No cron run from an Auditor session (area: security)

**Decision.**

- **An Auditor's request to `wp-cron.php` is refused** (`cron`), whatever its method. A real cron request, from WordPress's own loopback or a server's scheduler, carries no auth cookie and is unaffected.
- **An Auditor's request starts no cron run.** `RequestGuard::keep_cron_out()` removes core's `wp_cron` from `init` for the request, which also keeps `ALTERNATE_WP_CRON` from running the due jobs inside it. Another visitor's request starts the run instead.

**Why.** A cron run in an Auditor session runs each due job as the auditor, with `manage_options`. The guard refuses the job's lock, its reschedule and its unschedule, so the job stays due, and `wp-cron.php` runs it again on every request: a job's mail, webhooks and remote calls repeated on demand, and each run stopped partway.

**Rejected.** Letting cron run with the guard on (the refused writes are what make the job repeat).

**Companion.** The wiki page How the guard works.

## 2026-12-03 A log row is fitted to its columns, and a failed save is reported (area: security)

**Decision.**

- **Every text value in a log row goes through wpdb's `strip_invalid_text_for_column()` before the insert**, after the existing byte cuts. It drops what the column cannot store and trims to the column, which is the check the insert itself runs.
- **An insert that still fails writes one line to the PHP error log**, naming the event, the user ID and the database's error. No fallback row is written: by then the table itself is the problem.
- **A row's values are worked out before the database guard's bypass opens**, so no other plugin's filter runs while it is open.

**Why.** wpdb refuses a whole row, quietly, when one value holds a character its column cannot store. The page name, the URL and a refused action come from the auditor, so `?page=` with a long run of accented letters (cut mid-character at 191 bytes), `admin-ajax.php?action=%FF`, or a raw high byte in the URL kept a page view or a refused attempt out of the log, and nothing said so.

**Rejected.** Cutting by characters with `mb_substr()` alone (a byte that is not UTF-8 still fails the row). A fallback row on failure (it would meet the same table problem).

**Companion.** The wiki page Troubleshooting.

## 2026-12-03 An end date that cannot be read has passed (area: security)

**Decision.**

- **An account whose end date is set but is not a `Y-m-d` date on the calendar is expired** (`Account::has_unreadable_end_date()`): a sign-in is refused and a live session ended, as for a date that has passed. The log row names it `end date unreadable`.
- **The end date field on the account's profile says the stored date cannot be read**, so an administrator sees why the account is refused and can set a date or clear it.
- **An empty value is still no end date.**

**Why.** `wp user meta update` takes any text, and the offboarding guide sets the end date that way. A date in another format (`12/31/2026`) was read as no end date, so an account someone meant to close stayed open with nothing to show it, and the profile field showed it as empty.

**Rejected.** Reading other date formats (each one guessed is a format someone else reads differently).

**Companion.** The wiki page Offboarding an auditor.

## 2026-12-03 The end date applies only to an account that holds the Auditor role (area: role)

**Decision.**

- **The end date is read only while the account holds the Auditor role**, as before. An account whose audit has ended keeps the role with the passed end date, or is deleted.
- **The offboarding guide no longer offers taking the role off as a way to end access.** It said "Steps 1 and 3 already stop it signing in", which was true only while the role stayed.

**Why.** Without the role the plugin stops reading the end date, so an account offboarded that way signed in again. Refusing a passed end date whatever the role would instead lock out a person later given a role of their own (an Editor who was once an auditor) by a value nobody shows on their profile.

**Rejected.** Refusing a sign-in on a passed end date for every role. Deleting the end date when the role is taken off (the account would still sign in).

**Companion.** The wiki pages Offboarding an auditor and Troubleshooting.

## 2026-12-03 A release tag must match the plugin's version and sit on main (area: operations)

**Decision.**

- **`release.yml` runs `scripts/check-release-tag.mjs` before it builds anything.** The release fails unless the tag is `v` and a version (`v1.2.3`), the main file's `Version` header, readme.txt's `Stable tag` and a changelog entry at the tag all name that version, and the tagged commit is on `origin/main`.
- **The check is Node, like the other release scripts**, and the job checks out the whole history to read `main`. It adds no action and no cache to a job that holds a write token.

**Why.** The ZIP and the checksum list are named after the tag. A tag on a commit whose header still said the last version shipped that code under the new version's name, and a tag on a commit that was never merged shipped code no review or CI run had passed.

**Rejected.** A PHP check tested like `check-mutation-run.php` (the release job would need `setup-php`, a third-party action, in a job with `contents: write`). A tag ruleset as the only guard (a repository setting, outside the code; worth adding too).

**Companion.** `README.md`, Cut a release.

## 2026-12-03 A secret-bearing name is read word by word (area: security)

**Decision.**

- **`Secrets::is_secret_name()` matches its pattern against the name's words joined by underscores**, as well as the name as written. A word is a run of letters and digits, and a capital starts a new one, so `api-key`, `stripe.key`, `signingKey` and `APIKey` are secret-bearing as `api_key` is.
- **The name as written is still read**, so a part the pattern spells as one word matches when a capital splits it (`webHook`, `reCaptcha`). Every name the old check matched still matches.
- **A word inside another word is still not one.** `monkey`, `keyword` and `Keyboard` hold no word `key`, as before.
- **The redundant `apikey` alternative is gone**: `api_?key` already matched it.

**Why.** The pattern's whole-word parts (`key`, `sig`, `api_key`, `client_id`, `access_key`, `connection_info`) looked for an underscore. A name written with a hyphen, a dot or camel case (`api-key`, `stripe.key`, `signingKey`, or `api-key=` in a saved query string) did not match. A network option or a key inside one so named went into the network export unmasked, and a site option so named was left off `discover`'s list of secret-looking option names. On a copy of a 33-site network, 19,433 option names and setting keys read the same way except five that now match, among them ShortPixel's site option `wp-short-pixel-verifiedKey`, which holds its API key.

**Rejected.** Matching `key` anywhere in a name (it masks `monkey`, `hockey` and `keyword`, and the export stops being useful). Adding each spelling to the pattern (the next plugin uses another).

**Companion.** None: the wiki already says every secret-bearing value is masked.

## 2026-12-03 The post-by-email password reads masked for an Auditor (area: security)

**Decision.**

- **`mailserver_pass` reads as `[masked]` in an Auditor session** (`PostByEmail`, on `option_mailserver_pass` at `PHP_INT_MAX`). An empty or unsaved password stays as it is.
- **Settings > Writing stays visible.** Its other settings (the default category, the post format, the update services) are what an audit reads there.

**Why.** On a single site, Settings > Writing prints the stored mailbox password into a `data-pw` attribute for its show-password button, so an Auditor read it in the page source or by pressing the button. On multisite, core turns the post-by-email section off (`wp-includes/ms-default-filters.php`), so a network printed it only where a plugin turned the section back on; the mask covers that case too. Masked where the option is read, it is masked on that screen and wherever a plugin shows it. A save cannot write the mask back: the guard refuses an Auditor's writes.

**Rejected.** Hiding Settings > Writing (it hides the settings an audit reads to show one field). Turning the post-by-email section off with `enable_post_by_email_configuration` (an audit would no longer see whether post by email is set up).

**Companion.** The wiki page How the guard works.

## 2026-12-03 The shared CI chain is pinned to a commit (area: operations)

**Decision.**

- **`ci.yml` calls `UAMS-Web/uams-ci-workflows` at the commit `v0.20.0` points to** (`29865bd`), with the tag in a comment beside it. The release is the same one; only how it is named changed.
- **`pr-body-checks.yml` still names its tag.** It is a copy of a template in `UAMS-Web/uams-claude-skills`, and the copy check fails a copy that differs from its template, so the change belongs in that template.

**Why.** `UAMS-Web/uams-ci-workflows` has rulesets on `main` only, none on tags (read 2026-12-03). Anyone who can push there could move `v0.20.0` to other code, and this repository's next CI run would run it with this repository's token. A commit cannot be moved. The shared code-quality skill already allows a release tag or a full commit hash for this pin.

**Rejected.** Leaving the tag and relying on a tag ruleset in `UAMS-Web/uams-ci-workflows` alone (a setting in another repository, which an admin there can still bypass, and which does not exist yet). Moving to a later release in the same change (a version bump is its own change, with its own run to read).

**Companion.** The header of `.github/workflows/ci.yml`.

## 2026-12-03 The plugin folder is removed before the role (area: operations)

**Decision.**

- **Removing the plugin deletes the folder first, then the role on each site, then the loader stub.** The wiki's Deploying the plugin, Remove the plugin, says so, and says why.

**Why.** `Role::maybe_register()` runs on `init` and creates the role again on any site that lacks it, so the old order (the role first, while the guard is loaded, then the files) did not hold. On a copy of a 33-site network, a role deleted on every site was back on the main site at the next request, holding `manage_options`, and deleting the files then left it with no guard. With the folder gone, nothing creates the role again, and the stub fails closed (`user_has_cap` returns no capability for an Auditor) until it is deleted. The same copy, with every home page requested between steps, showed the role on 33 sites and `manage_options` on 0 after the folder went, the role on 0 sites after `wp role delete`, and the same after the stub went.

**Rejected.** Stopping `maybe_register()` from creating a missing role (a stale role's rewrite, a new site and the login sync all go through it). Keeping the old order and deleting the files right after the role (any request in between, a WP-CLI command included, runs `init` and creates the role again).

**Companion.** The wiki page Deploying the plugin.

## 2026-12-04 An optional read-only editor (#154)

**Decision.**

- **An Auditor can open the post editor read-only where a deployment turns it on** with `uamswp_auditor_role_editor`. Off by default. This amends "Viewing drafts on the front end" (2026-11-10), which kept the editor closed.
- **`edit_post` and `edit_page` answer `read`** for an Auditor only on a GET or HEAD of `post.php?action=edit`, on a REST read, and on ACF's `acf/ajax/fetch-block`, which is added to the AJAX allowlist while the editor is on. Every post type with an edit screen opens, in every status but the trash and an auto-draft, private and password-protected posts included, unless its list screen is hidden from the role (form submissions, ACF's own types, SEO logs), which keeps it closed here too.
- **`edit_comment` is denied to an Auditor outright.** Core resolves it through `edit_post` on the comment's post, so the allowance would otherwise open the REST API's edit view of comments and notes: commenters' email and IP addresses, and comments held for moderation.
- **ACF's fallback check is denied** (`acf/blocks/render_capability` answers `do_not_allow` for an Auditor), so its block fetch passes only through `edit_post` on a numeric post ID, which limits it to posts that open.
- **A post's revisions and autosaves are readable over REST** for a post that opens, as `edit_post` gates them: past versions, and other users' unsaved autosaves.
- **The screen is locked** (`EditorLock`): saving, autosave, and adding, moving or removing blocks in the block editor; every field and visual editor in the classic editor; a banner on both; no "Leave site?" prompt.
- **Opening a post writes nothing**: the edit lock is reported as taken without a write, and deleting the opened post's own autosave on the edit screen is skipped. Every other delete still reaches the database guard and is logged.
- **Custom fields outside blocks are hidden** (core's box and ACF field groups), except on `provider` and `location`, whose content is those fields (`uamswp_auditor_role_editor_field_types`).
- **The post password reads masked**, in the classic editor and in REST responses.

**Why.** Auditors asked to see a page's blocks and their settings, which the front end does not show. Every save was already refused twice, by `RequestGuard` and `DatabaseGuard`, so opening the editor is a matter of the screen, not of what can be written. On a local copy of the 33-site uamshealth.com network (WordPress 7.0.5, ACF Pro 6.8.10), the editor opened for a published page, a draft, a private page, a post and a password-protected location; a save was refused and the title stayed unchanged; ACF blocks showed their fields once the fetch was allowed; and opening a post tried the edit lock, an autosave delete, SEOPress post meta and an Elementor notice, all refused, the first two now not attempted.

**Rejected.** A separate "View blocks" screen showing the block markup (it shows neither the sidebar settings nor the rendered blocks the audit asked for). Granting `edit_others_*` and each post type's capabilities (it opens saving paths the guard would then be alone against, and needs every type named per deployment). Showing custom fields everywhere, or hiding them on providers and locations too (decided after the test: the location and provider screens are almost entirely ACF fields). Relying on WordPress for a read-only mode (it has none; typed text stays in the browser and is never saved).

An independent review of the branch found the comment exposure, the ACF fallback (a non-numeric `post_id` skipped ACF's `edit_post` check; on the local copy it returned a rendered block before the fix and `{"success":false}` after) and a delete skip wider than the autosave; all three are fixed. The comment exposure could not be reproduced on the local copy, where Disable Comments refuses the comments REST route (`rest_comment_disabled`); it rests on core's code.

**Companion.** #154; the wiki pages Filters, How the guard works and Writes on load.

## 2026-12-04 Controls that only end in a refusal are hidden (area: design)

**Decision.**

- **Each screen's "Add New" button and every menu entry for a script the request guard always refuses are hidden from an Auditor**: "Add Page", "Add New Location", "Add Media File" and the like (`RequestGuard::blocked_scripts()`).
- **In the read-only block editor, the "+" button that opens the block inserter is hidden.** The block list is locked, so it could add nothing.
- **In the read-only classic editor, the links that act like buttons are hidden**: Preview Changes, the Publish box's inline Edit links, the permalink Edit button, ACF's add and remove buttons for rows and layouts, and a taxonomy's "+ Add New". A link cannot be disabled the way a field is. ACF's tabs and the Browse revisions link stay, since they only read.

**Why.** Each one either opened a refused screen or changed only the page in the browser, which reads as a broken site rather than a read-only one. Seen on a local copy of uamshealth.com while testing the read-only editor (#154).

**Rejected.** Leaving them and relying on the refusal message (every click is a dead end). Hiding every link in the classic editor's form (it takes ACF's tabs, which are how its fields are read).

**Companion.** The wiki pages How the guard works and Filters.

## 2026-12-04 The read-only editor is on by default (#160) (area: design)

**Decision.**

- **The read-only editor is on unless a deployment turns it off** with `uamswp_auditor_role_editor`, returning `false`. This amends "An optional read-only editor" (2026-12-04), which made it off by default.
- **Only a literal `true` keeps it on**, so a filter that returns `1` or a string turns it off, as before.
- Nothing else about the editor changes: the same posts open, the same screen lock applies, and every save is still refused by `RequestGuard` and `DatabaseGuard`.

**Why.** Every site this plugin is deployed to is run by the same team, and each one was going to add the same one-line file to turn the editor on. Off by default only added that step.

**Rejected.** A checkbox on the Auditor settings screen (a new stored setting to build and maintain, for a choice every site makes the same way). Leaving it off by default (each site keeps needing the file).

**Companion.** #160; the wiki pages Filters, How the guard works and Writes on load.

## 2026-12-27 The Unit suite runs on Windows and macOS too (#188) (area: operations)

**Decision.**

- **Pest runs on Linux, Windows and macOS**, through `all-platform-jobs: 'pest'` in `ci.yml`. Every other job stays on Linux.
- **The annotation check (`mutate-ignore`) stays on Linux.** One run on all three platforms read the same 39 files and found the same annotation, because `.gitattributes` pins the files to LF.

**Why.** Some tests compare real paths, write class files and load them, or run the repository's own scripts, and the plugin is developed on Windows and macOS. The first run passed on macOS and found two faults in the tests on Windows. The repository is public, so the extra runs cost no Actions minutes.

**Rejected.** Windows only. Linux only: the reason given for the mutation job in 2026-11-06 did not cover the tests that depend on the platform.

**Companion.** #188 for the decision, #201 for the first run.
