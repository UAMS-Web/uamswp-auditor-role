Written against v0.6.0.

At the end of this walkthrough the plugin runs as a must-use plugin on the install, its files are checked against the release, and an Auditor account can sign in and see the **Read-only audit mode** badge in the admin bar. To remove it later, see [Remove the plugin](#remove-the-plugin).

You need WordPress 6.8 or newer, PHP 8.2 or newer, WP-CLI, and write access to `wp-content/mu-plugins/`.

**Note:** run the [screen walk](Running-the-screen-walk.md) on a copy of the install first. It is the evidence that the guard holds against that install's own plugins.

## Layout

The plugin runs as a must-use plugin, so a site administrator cannot deactivate it. WordPress loads only the top level of `mu-plugins/`, so a one-file loader stub sits there and loads the plugin's folder.

```text
wp-content/mu-plugins/
├── uamswp-auditor-role-loader.php      the stub, copied from loader/
└── uamswp-auditor-role/                the plugin folder, from the release ZIP
    ├── uamswp-auditor-role.php
    ├── includes/
    └── ...
```

The stub fails closed. When the folder is missing, or the server runs PHP older than 8.2, an Auditor account holds no capability at all and administrators see a notice. The role is stored in the database, and without the guard it would open settings screens with nothing behind them.

## Steps

1. **Download the release.** From [Releases](https://github.com/UAMS-Web/uamswp-auditor-role/releases), take `uamswp-auditor-role-<version>.zip` and `uamswp-auditor-role-<version>.sha256`.
2. **Unzip it into `wp-content/mu-plugins/`.** You now have `mu-plugins/uamswp-auditor-role/`.
3. **Copy the loader stub to the top level.** WordPress loads only the top level of `mu-plugins/`, so copy `mu-plugins/uamswp-auditor-role/loader/uamswp-auditor-role-loader.php` to `mu-plugins/uamswp-auditor-role-loader.php`.
4. **Check every file.** From `wp-content/mu-plugins/`, run `shasum -a 256 -c uamswp-auditor-role-<version>.sha256` on macOS or `sha256sum -c uamswp-auditor-role-<version>.sha256` on Linux. Every line reads `OK`; a changed or missing file prints `FAILED` and the command exits non-zero. On Windows, compare `Get-FileHash -Algorithm SHA256 <file>` for each line by hand or with a short PowerShell loop.
5. **Confirm it loaded.** `wp plugin list --status=must-use` lists `uamswp-auditor-role-loader`, and `wp role list` lists `auditor` after the first request on each site.
6. **Record what the install has.** Run `wp auditor discover > discovery.json` and keep the file out of the repository. It lists the plugins, the administrator capabilities plugins added, and option names that look secret-bearing (names only).
7. **Fit the role to this install.** In a small must-use file of the install's own, add the plugin capabilities the audit needs through [`uamswp_auditor_role_capabilities`](Filters.md), and hide any further screen that shows a secret through [`uamswp_auditor_role_hidden_screens`](Filters.md). A plugin's custom post types stay hidden from the role until their `edit_*` capability is added.
8. **Create the first account.** On a single site, `wp user create <login> <email> --role=auditor`. On a multisite network, create the user with the role on the main site first (`wp user create <login> <email> --role=auditor`), then list the login in `wp-config.php` and add it to every other existing site:

   ```php
   define('UAMSWP_AUDITOR_ROLE_LOGINS', ['<login>']);
   ```

   ```bash
   wp auditor sync-sites
   ```

   Or select **Sync logins to every site** on **Network Admin > Settings > Auditor**, which runs the same code. New sites get each login when they are created, and a site a login visits gets it on the visit. `sync-sites` skips a login that has no user, and a site where the account is already a member keeps the role it has there, so check the count it reports for each login.
9. **Optionally set an end date.** An administrator sets it on the account's **Edit User** screen. The account works through the whole of that day in the site's time zone; after it, the account cannot sign in and a live session ends on its next request.
10. **Sign in as the auditor.** The admin bar shows **Read-only audit mode**, and a save on any screen answers *This account is in read-only audit mode.*

**Warning:** the plugin fails closed. If its folder is missing, or the server runs PHP older than 8.2, Auditor accounts hold no capabilities and administrators see a notice. See [Troubleshooting](Troubleshooting.md#an-administrator-notice-says-auditor-accounts-hold-no-capabilities).

## Remove the plugin

A must-use plugin is never uninstalled from the Plugins screen. To end one auditor's access instead, follow [Offboarding an auditor](Offboarding-an-auditor.md). To remove the plugin:

1. Export the log: **Export as CSV** under **Network Admin > Settings > Auditor** or `wp auditor log export --all-sites --file=auditor-log.csv` on a network, or without `--all-sites` on a single site.
2. Delete the plugin folder, `mu-plugins/uamswp-auditor-role/`, and leave the stub. The stub now fails closed: Auditor accounts hold no capability, and administrators see a notice until step 4.
3. Delete the role on each site: `wp role delete auditor`, with `--url=` per site on a multisite network. Accounts that held only the role are left with none.
4. Delete the stub, `mu-plugins/uamswp-auditor-role-loader.php`.

The order matters, and the folder goes first. While the plugin loads, it creates the role again on the next request to any site that lacks it, so a role deleted with the plugin still in place comes back with the next visit, holding `manage_options`. With the folder gone, nothing creates it again, and the stub keeps Auditor accounts at no capability until the role is gone. Deleting the stub before the role leaves an Auditor account with `manage_options` and nothing behind it.

## Next

- [Reviewing the activity log](Reviewing-the-activity-log.md)
- [Offboarding an auditor](Offboarding-an-auditor.md)
- [How the guard works](How-the-guard-works.md)
