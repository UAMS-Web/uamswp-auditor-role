Written against v0.8.0.

A deployment changes the role through these filters, from a small must-use file of the install's own rather than by editing the plugin. A list filter receives the plugin's default list and returns the list to use, so a callback adds to the list it receives rather than returning a new one: returning a shorter list removes defaults, which for the hidden screens and the allowlists changes what the guard lets through.

| Filter | Changes |
| --- | --- |
| `uamswp_auditor_role_capabilities` | Adds capabilities to the role. The plugin's own grants are always kept, and a never-granted one is dropped. |
| `uamswp_auditor_role_denied_caps` | Adds capabilities denied to the role. |
| `uamswp_auditor_role_hidden_screens` | The hidden screens: `page:<slug>`, `page:<prefix>*` (every page slug that starts with the prefix) or `<script>.php[?param=value]`. |
| `uamswp_auditor_role_hidden_dashboard_widgets` | Dashboard widgets removed for the role. |
| `uamswp_auditor_role_admin_bar_nodes` | The admin bar nodes the role keeps, by node ID. Every other node is removed, except those under the WordPress logo, My Sites and the account menu. |
| `uamswp_auditor_role_activation_flags` | Adds plugin activation-redirect flags that read as unset for the role: `option:<name>` or `transient:<name>`. |
| `uamswp_auditor_role_ajax_actions` | The allowlisted AJAX actions. Add one only after reading what it does. |
| `uamswp_auditor_role_rest_namespaces` | The REST namespaces the role may read, such as `wp/v2`. Add a plugin's namespace only after reading what each of its read routes returns. |
| `uamswp_auditor_role_get_actions` | The `action` values an admin GET may carry. |
| `uamswp_auditor_role_allow_query` | Lets one refused statement through; see [Allowing a refused write](#allowing-a-refused-write). |
| `uamswp_auditor_role_login_paths` | The request paths of a custom sign-in screen, relative to the host and without a trailing slash, such as `/uams-login`. WPS Hide Login's is found on its own; add another plugin's here. |
| `uamswp_auditor_role_exempt_login_actions` | The `wp-login.php` actions that are not an Auditor session. An Auditor's request for one runs signed out. |
| `uamswp_auditor_role_logins` | The multisite logins, after `UAMSWP_AUDITOR_ROLE_LOGINS`. |
| `uamswp_auditor_role_editor` | Turns off the read-only editor when it returns anything but `true`; see [The read-only editor](#the-read-only-editor). On by default. |
| `uamswp_auditor_role_editor_field_types` | The post types whose custom fields stay shown in the read-only editor. Default: `provider` and `location`. |

A changed capability list rewrites the stored role on each site at that site's next request. `wp auditor refresh-role` (`--network` on a multisite network) rewrites it at once.

## Example: let the role see a plugin's post type

A plugin's custom post types stay hidden from the role until their `edit_*` capability is added:

```php
add_filter('uamswp_auditor_role_capabilities', static function (array $caps): array {
    $caps[] = 'edit_<post type>s';

    return $caps;
});
```

The capability opens the list screen; the guard still refuses every save.

## The read-only editor

The role opens the post editor read-only unless a deployment turns it off:

```php
add_filter('uamswp_auditor_role_editor', '__return_false');
```

Add it in a must-use file, so it is in place before the request guard reads its AJAX allowlist on `plugins_loaded`; a theme loads too late. On a multisite network the filter applies to every site; to turn it off for one site, return `false` only when `get_current_blog_id()` is that site's ID. Only a literal `true` keeps it on, so a filter that returns `1` or a string turns it off too.

With it on, an Auditor gets an **Edit** link on the list screens and can open any post whose type has an edit screen and a list screen the role may see, in any status but the trash or an auto-draft:

- **Block editor:** every block and its settings, and an ACF block's fields when the block is selected. Saving, autosave, and adding, moving or removing blocks are locked, the "+" button that opens the block inserter is hidden, and a banner reads *Read-only audit mode. Nothing here can be saved.*
- **Classic editor:** every field, including each visual editor, is disabled, the links that act like buttons (Preview Changes, the Publish box's inline Edit links, ACF's add and remove buttons, a taxonomy's "+ Add New") are hidden, the publishing actions are removed, and the same banner shows.
- **Custom fields outside blocks** (core's Custom Fields box and ACF field groups) are hidden, except on the post types in `uamswp_auditor_role_editor_field_types`.
- **The post password** reads as `[masked]`.
- **Comments and notes** stay closed: the role can never edit a comment, so their edit view (with commenters' email and IP addresses) is refused.
- **Revisions and autosaves** of a post that opens can be read over REST, including other users' unsaved autosaves.
- **Leaving the editor** asks nothing, even after typing. Typed text stays in the browser and is gone when the page closes.

Opening a post writes nothing: the edit lock is not taken and an old autosave is not cleared. A save that gets past the screen is refused like every other write.

## Allowing a refused write

A deployment that decides a refused write is safe allows it with `uamswp_auditor_role_allow_query`, which receives `false` and the statement. Allow by the narrowest match that works, an option name for example, and record the decision in [Writes on load](Writes-on-load.md):

```php
add_filter('uamswp_auditor_role_allow_query', static function (bool $allow, string $query): bool {
    return $allow || str_contains($query, "'_transient_timeout_example'");
}, 10, 2);
```
