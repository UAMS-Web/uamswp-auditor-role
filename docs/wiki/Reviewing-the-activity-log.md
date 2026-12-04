Written against v0.7.0.

The activity log is a control only if someone reads it. Who reviews it is each deployment's decision; this page says where to read it and what to look for. Commands are WP-CLI, run from the WordPress root; on a multisite network, a command without `--url` acts on the main site.

## Where to read it

- **The viewer:** **Tools > Auditor log** on each site, for administrators only (an Auditor never sees it). Filter by **Auditor**, a **From** and **To** date and an **Event**; times are UTC. **Export these rows as CSV** downloads what the filters select.
- **Every site at once:** **Network Admin > Settings > Auditor** exports the rows of every site as one CSV, with the same filters, for super admins.
- **WP-CLI:** `wp auditor log list` prints the newest rows on a site, and `--all-sites` covers a network.

  ```bash
  wp auditor log list --event=refused --from=2026-11-01 --all-sites --format=table
  wp auditor log list --auditor=<login> --all-sites --format=table
  wp auditor log list --limit=500 --format=csv > recent.csv
  ```

  `--auditor=<login or ID>`, `--from`, `--to` and `--event` filter as the viewer does.
- **The export:** the viewer's CSV button, or `wp auditor log export [--all-sites] [--file=<path>]` for every row the filters select. A cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return is prefixed with `'`, so a spreadsheet shows it as text.

## What each event means

| Event | Written when |
| --- | --- |
| `view` | An Auditor opened a page, and nothing was refused. |
| `refused` | The guard refused the request: a save, an acting link, an AJAX action not on the list, a REST write, a REST read outside core's namespaces (`rest-hidden:<path>`), a request to `wp-cron.php` (`cron`), a hidden screen. `detail` names the reason, and any database writes refused with it. |
| `db_refused` | The page loaded, but it tried to write to the database and the guard refused the write. `detail` names each statement's verb and table, and the option for an option write. |
| `login` | An Auditor signed in. |
| `logout` | An Auditor signed out. |
| `login_refused` | A sign-in, or a live session, refused because the account's end date had passed. |

## What to look for

- **`refused` rows.** Each is an attempt to change something. A few around a save button are an auditor finding out the mode is read-only; repeated attempts on the same screen, or attempts on screens the audit does not need, are worth asking about. A `hidden:` reason means a direct visit to a screen kept from auditors.
- **New `db_refused` statements.** A plugin that writes when a page loads shows up here. Compare each new option or table with [Writes on load](Writes-on-load.md), and record a decision for any new one there.
- **`login_refused` rows.** An expired account still trying to sign in.
- **`login` rows from unexpected accounts or at unexpected times**, such as an account whose audit has ended but whose end date was never set.
- **Activity on a site the audit does not cover**, on a multisite network.
- **Gaps.** Audit work that leaves no `view` rows means the work happened somewhere else, or the plugin was not loaded. `wp plugin list --status=must-use` should list `uamswp-auditor-role-loader`.

## Cadence

- **During an active audit:** weekly.
- **Between audits, while Auditor accounts exist:** monthly.
- **At offboarding:** once more, over the auditor's whole engagement, before step 5.

Each review should run well inside the retention period, so no row is pruned before someone has read it.

## Retention

The log keeps rows for 365 days by default. An administrator changes it on **Tools > Auditor log**, under **Retention** (1 to 3,650 days). A daily scheduled job deletes older rows: on a multisite network it runs from the main site and prunes each site by that site's own setting. To run it now:

```bash
wp cron event run uamswp_auditor_role_prune
```

The screen shows when the job last ran and how many rows it deleted.

## Reference

- [WP-CLI commands](WP-CLI-commands.md): `wp auditor log list` and `export`.
- [Offboarding an auditor](Offboarding-an-auditor.md)
