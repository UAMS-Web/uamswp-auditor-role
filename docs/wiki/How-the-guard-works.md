Written against v0.6.0.

The role holds `manage_options` so that settings screens open, which means capabilities alone cannot keep it read-only. Four guard layers do, each default-deny: anything not known to be a read is refused. The reasoning behind each choice is in [`docs/DECISIONS.md`](https://github.com/UAMS-Web/uamswp-auditor-role/blob/main/docs/DECISIONS.md).

## The four layers

| Layer | Where | What it refuses |
| --- | --- | --- |
| Requests | `RequestGuard` | Every non-read request (POST, PUT, PATCH, DELETE), anywhere on the site, including the REST API after a `_method` override; `admin-post.php`; `options.php`; XML-RPC sign-in; `wp-cron.php`, and a cron run started from an Auditor's own request; admin GETs carrying an acting `action` or a nonce outside a list table's filter form; screens that write on load (`post-new.php`, `update.php`); the network admin. |
| AJAX and REST reads | `RequestGuard` | Every `admin-ajax.php` action not on a short list verified read-only in core. Every REST read outside core's namespaces (`wp/v2`, `oembed/1.0`, `wp-block-editor/v1`, `wp-site-health/v1` and the API's index), so a plugin's read route cannot return what its hidden screen shows, and Site Health's directory sizes, which only the hidden Info tab reads. The route WordPress matched decides, not the path as sent. |
| Capabilities | `MetaCaps` | Every never-granted capability and every acting meta capability (`activate_plugin`, `delete_post`, `create_app_password`, ...), mapped to `do_not_allow`. |
| Database | `DatabaseGuard` | Every statement that is not a read, through the `query` filter, during an Auditor session. The plugin's own writes (its log, the session token, adding a configured login) pass through `DatabaseGuard::bypass()`. |

A refused request answers `403`. A screen shows *This account is in read-only audit mode.*; an AJAX or REST request gets the same message with the error code `uamswp_auditor_role_read_only`. A refused REST read gets the hidden-screen message below with the error code `uamswp_auditor_role_hidden`.

## Hidden screens

Screens whose viewing is the exposure (raw options, exports, form entries, mail and deploy settings, license keys, the Site Health info tab) are removed from the menu and refused by URL (`Screens`), with the message *This screen is hidden from Auditor accounts because it can show secrets or personal data.* A deployment adds to the list with [`uamswp_auditor_role_hidden_screens`](Filters.md).

The "Add New" button beside a screen's title, and menu entries such as **Add Page** and **Add Media File**, are hidden too: each opens a screen the request guard always refuses (`post-new.php`, `media-new.php` and the like).

Settings > Writing stays visible, but its post-by-email password reads as `[masked]` in an Auditor session (`PostByEmail`): the screen prints the stored password into the page for its show-password button. An empty password stays empty, so the screen still shows whether one is set. On multisite, core hides the post-by-email section unless a plugin turns it back on.

## Compensating controls

- **An activity log per site** (`Log`), read on **Tools > Auditor log** by administrators only, with filters, CSV export and a retention setting (`LogViewer`, `Retention`). See [Reviewing the activity log](Reviewing-the-activity-log.md).
- **Network tools for super admins** (`NetworkTools`) under **Network Admin > Settings > Auditor**: the log of every site as one CSV, the login sync and the role rewrite, without WP-CLI.
- **An optional end date per account** (`Account`), after which the account cannot sign in.
- **A Read-only audit mode badge** in the admin bar (`AdminBar`). The rest of an Auditor's admin bar is WordPress core's own items only: the WordPress logo, My Sites, the site menu, the command palette, the view and edit links, search and the account menu. Every plugin's and theme's item goes (an SEO menu, a mail plugin's alert, a cache menu), as do core's "+ New", comments, updates, Customizer and Site Editor items. A deployment keeps another item through [`uamswp_auditor_role_admin_bar_nodes`](Filters.md).
- **An optional read-only editor** (`Editor`, `EditorLock`), off unless a deployment turns it on with [`uamswp_auditor_role_editor`](Filters.md#the-read-only-editor). It answers `edit_post` with `read` only on a GET of the edit screen, a REST read and ACF's block fetch, and locks the screen; every save is still refused by the layers above.
- **No admin notices** on an Auditor's screens (`Notices`): core's update nags and every plugin's and theme's notices are removed, since the role can act on none of them and a notice's dismiss link is a refused write. Administrators see every notice as before.

## What it does not cover

- A plugin that writes through its own database connection instead of `$wpdb` passes the `query` filter untouched. The [screen walk](Running-the-screen-walk.md) reads the binary log, so it still sees such a write.
- Side effects outside the database, such as an outbound request on load, are out of scope for the guard.

The writes found on ordinary page loads, and the decision for each, are in [Writes on load](Writes-on-load.md).
