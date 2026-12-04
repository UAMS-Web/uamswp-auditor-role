=== UAMS Auditor Role ===
Contributors: uams
Tags: audit, roles, read-only
Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.2
Stable tag: 0.8.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Adds a read-only Auditor role so a person can review a WordPress install without Administrator rights.

== Description ==

A must-use plugin that registers a read-only `Auditor` role. A default-deny guard blocks every write the role could make: non-read requests, acting GET requests, AJAX actions not verified read-only, acting capabilities and, underneath, every database write. Screens that show secrets or personal data are hidden. An activity log records what each auditor opened and what was refused, with an administrator-only viewer, CSV export and a retention setting.

== Installation ==

1. Unzip the release into `/wp-content/mu-plugins/`, creating `mu-plugins/uamswp-auditor-role/`.
2. Copy `mu-plugins/uamswp-auditor-role/loader/uamswp-auditor-role-loader.php` to `mu-plugins/`.
3. Check the files against the release's `.sha256` list. See https://github.com/UAMS-Web/uamswp-auditor-role/wiki/Deploying-the-plugin

== Changelog ==

= 0.8.0 =
* Changed: the read-only editor is on by default, so a site no longer needs a must-use file to turn it on. On upgrade, every Auditor gets the Edit link and can open a post read-only; nothing can be saved. A site turns it off with `add_filter( 'uamswp_auditor_role_editor', '__return_false' );` in a must-use file. A site that already returns `true` is unchanged.

= 0.7.0 =
* New: an optional read-only editor, off unless a deployment adds `add_filter( 'uamswp_auditor_role_editor', '__return_true' );`. An Auditor then gets an Edit link on list screens and opens a post in the block or classic editor to read every block and its settings, ACF block fields included. Saving, autosave and every field are locked, a banner says nothing can be saved, and leaving asks nothing. Opening a post writes no edit lock and deletes no autosave. Custom field boxes are hidden except on providers and locations (`uamswp_auditor_role_editor_field_types`), and the post password reads as `[masked]`. Every save is still refused by the guard.
* Changed: the "Add New" button and menu entries such as Add Page and Add Media File are hidden from an Auditor, since each opens a screen the guard always refuses. In the read-only editor, the block editor's "+" button and the classic editor's add, remove, preview and inline Edit links are hidden too.
* Security: the removal guide deletes the plugin folder first, then the role on each site, then the loader stub. While the plugin loads it creates the role again, so a role deleted first came back on the next request and, once the files were gone, held `manage_options` with no guard.

= 0.6.0 =
* Security: an Auditor's REST read is refused unless its route is in one of core's namespaces (the API's index, `wp/v2`, `oembed/1.0`, `wp-block-editor/v1`, `wp-site-health/v1`), so a plugin's read route cannot return what its hidden screen shows. Site Health's directory sizes, read only by the hidden Info tab, are refused too. A refused read is logged as `rest-hidden:<path>`. The `uamswp_auditor_role_rest_namespaces` filter adds a namespace.
* Security: a hidden screen is refused when its `page` value carries extra slashes, as WordPress reads it.
* Security: an Auditor's request for a `wp-login.php` sign-in, password-reset or post-password action runs signed out, so no plugin sees the auditor while the guard is off for it. A User Switching switch back is no longer exempt.
* Security: an Auditor's request starts no cron run, and an Auditor's request to `wp-cron.php` is refused (`cron`).
* Security: names written with a hyphen, a dot or camel case (`api-key`, `stripe.key`, `signingKey`) are secret-bearing, so the network export masks their values and `wp auditor discover` lists them.
* Security: the post-by-email password reads as `[masked]` in an Auditor session. Settings > Writing printed it into the page on a single site; on multisite, core hides that section unless a plugin turns it back on.
* Fixed: a custom sign-in path such as WPS Hide Login's is read as `wp-login.php` from the start of the request, so its sign-in and password-reset forms are no longer refused for a browser holding an Auditor's session. The `uamswp_auditor_role_login_paths` filter adds another plugin's path.
* Fixed: an end date that is set but is not a `Y-m-d` date on the calendar counts as passed, and the account's profile says the stored date cannot be read.
* Fixed: an activity log row is fitted to its columns before it is saved, so input an Auditor sends cannot make the database drop it, and a row that still fails to save writes one line to the PHP error log.
* Changed: the offboarding guide ends access by keeping the role or deleting the account; taking the role off also stops the end date being read.
* A release fails before it builds unless its tag matches the plugin's version and sits on `main`.

= 0.5.1 =
* Changed: the Read-only audit mode badge has no hover text, and a refused change answers "This account is in read-only audit mode." for screens, AJAX and REST alike.

= 0.5.0 =
* Added: an Auditor sees no admin notices. WordPress core's update nags and every plugin's and theme's notices are removed, since the role can act on none of them and a notice's dismiss link is a refused write. Administrators see every notice as before.
* Changed: an Auditor's admin bar keeps WordPress core's items only: the WordPress logo, My Sites, the site menu, the command palette, the view and edit links, search, the account menu and the Read-only audit mode badge. Every plugin's and theme's item is removed, as are core's "+ New", comments, updates, Customizer and Site Editor items. The `uamswp_auditor_role_admin_bar_nodes` filter keeps another item by its node ID.

= 0.4.0 =
* Added: on a multisite network, Network Admin > Settings > Auditor lets a super admin export the activity log of every site as one CSV, add the configured auditor logins to every site, and rewrite the role on every site, without WP-CLI. Each tool runs the same code as `wp auditor log export --all-sites`, `sync-sites` and `refresh-role --network`.
* Changed: the plugin reads its version from the plugin header, and the header credits UAMS Web Services.
* The documentation for administrators is published to the GitHub wiki from `docs/wiki/`.

= 0.3.0 =
* Added: more screens are hidden from an Auditor: Settings > Connectors, the Customizer, the Site Editor and Fonts, Comments, ACF, Better Image Sizes, Regenerate Thumbnails, and the settings of Ajax Search Pro, Edit Flow, SEOPress, Genesis, UAMS Settings, WP Accessibility, Media Library Assistant, and the SEOPress and WP Mail SMTP setup wizards. A hidden-screen entry may end in `*` to match every page slug with that prefix.
* Added: an Auditor can open the Plugins screen as a read-only list, network-active plugins included, view drafts of every post type on the front end, open list-screen previews and post-title links, and read the Find-a-Doc provider and location lists.
* Added: the `uamswp_auditor_role_activation_flags` filter, for plugin activation-redirect flags that read as unset for the role.
* Changed: the admin bar drops the "+ New", FacetWP Cache and comment-count menus for an Auditor.
* Fixed: a plugin's post-activation redirect no longer repeats on every screen for an Auditor, who cannot clear its flag. The `activate_plugins` check passes for the role only on a site's Plugins screen, and SEOPress's and WP Mail SMTP's flags read as unset.
* Fixed: ShortPixel's background processor no longer runs in an Auditor session.
* The screen walk records every target with its status, outcome and redirect, walks the hidden screens that have no menu item, and uploads its report from CI.

= 0.2.2 =
* Security: while regular plugins load, before a login cookie can be validated, a cookie that names an Auditor of the site now refuses database writes. A plugin that wrote as it loaded passed before, and the request's later checks treated it as no Auditor session until WordPress set the current user.
* Added: the screen walk (`tests/Walk/`), which visits every admin screen and AJAX action as an Auditor and fails on any write, read from MySQL's binary log. See `docs/wiki/Running-the-screen-walk.md`.
* Fixed: the deploy and operations docs list must-use plugins with `wp plugin list --status=must-use`.

= 0.2.1 =
* Fixed: `wp auditor log list` and `export` filter by auditor with `--auditor=<login or ID>`. The option was named `--user`, which WP-CLI reads as its own global option, so it never reached the command and every auditor's rows were returned.

= 0.2.0 =
* Fixed: saving an Auditor's end date from the profile screen failed its nonce check, because the nonce and the date shared a field name.
* Fixed: the discovery report and the network export no longer list `[false]` when a plugin or theme option is not an array.
* Changed: the activity log writes one row per request: `refused`, `db_refused` or `view`.
* Changed: `wp auditor log` is read-only (`list` and `export`, with `--all-sites`); `wp auditor log prune` is removed, and the daily job prunes every site of a network from the main site.
* Added: the `uamswp_auditor_role_logins` filter over `UAMSWP_AUDITOR_ROLE_LOGINS`.
* Every class meets the mutation-clean bar, with mutation testing in CI.

= 0.1.0 =
* The read-only Auditor role, its guard, the activity log and the WP-CLI commands.
