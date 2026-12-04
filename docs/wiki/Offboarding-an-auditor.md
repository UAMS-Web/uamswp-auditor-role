Written against v0.5.1.

An Auditor account has no end date unless one is set, so ending an auditor's access is a deliberate step.

Commands are WP-CLI, run from the WordPress root. On a multisite network, a command without `--url` acts on the main site; add `--url=<site URL>` to act on another. Replace `<login>` with the auditor's login. To remove the plugin itself rather than one auditor, see [Remove the plugin](Deploying-the-plugin.md#remove-the-plugin).

Run the steps in this order. The lock comes first so the account can do nothing while the rest happens. The export comes before the removal, because `--auditor` looks the account up and the account is gone after the removal. The viewer's **Auditor** filter still lists a removed auditor, from the rows the log holds.

## 1. Lock the account now

Set the account's end date to yesterday in the site's time zone. The plugin refuses a new sign-in after the end date and ends a live session on its next request.

```bash
wp user meta update <login> uamswp_auditor_role_end_date "$(wp eval 'echo wp_date("Y-m-d", time() - DAY_IN_SECONDS);')"
```

Compute the date with `wp_date()` as above, not with the shell's `date`: the end date is read in the site's time zone and the account works through the whole of that day, so a date taken from a server clock in UTC can be the site's today and leave the account open. Check it took:

```bash
wp eval '$u = get_user_by("login", "<login>"); var_dump(UAMSWeb\AuditorRole\Account::is_expired($u->ID));'   # bool(true)
```

The value must be a `Y-m-d` date that exists on the calendar. Any other value set by hand (`12/31/2026`, `2026-02-30`, a word) is read as an end date that has already passed, so the account is refused and its profile screen says the date cannot be read.

On a multisite network the end date is one value for the account on every site.

## 2. Stop the network adding the login back (multisite only)

Remove the login from `UAMSWP_AUDITOR_ROLE_LOGINS` in `wp-config.php`. While it is listed, the plugin adds the account to every site it visits and to every new site, with the Auditor role.

## 3. Revoke every session

```bash
wp user session destroy <login> --all
wp user session list <login> --format=count   # 0
```

Sessions belong to the account, not to a site, so one command covers a whole network.

## 4. Export the auditor's log rows

Export before the retention job prunes them (365 days by default; see [Retention](Reviewing-the-activity-log.md#retention)).

- **In the admin, per site:** open **Tools > Auditor log**, choose the auditor under **Auditor**, select **Filter**, then **Export these rows as CSV**. The file holds only that auditor's rows on that site. On a multisite network, repeat it on each site the auditor used.
- **In the admin, every site at once (multisite):** open **Network Admin > Settings > Auditor**, enter the login under **Auditor login**, then **Export as CSV**. The file holds only that auditor's rows, from every site with the log, under one header row. Super admins only.
- **With WP-CLI, every site at once:**

  ```bash
  wp auditor log export --auditor=<login> --all-sites --file=auditor-log-<login>.csv   # without --all-sites on a single site
  ```

  The file holds only that auditor's rows. Use `--auditor`, never `--user`: WP-CLI reads `--user` as its own global option, the user the command runs as, so it never reaches the command and the export would hold every auditor's rows. Before v0.2.1 the command named the option `--user`, so on an older version export without it and keep only the `<login>` rows by the `user_login` column.

Store the export with the audit's records, outside this repository.

## 5. Remove the account

- **Single site:** `wp user delete <login> --yes`. An auditor cannot create content, so there is nothing to reassign.
- **Multisite, every site and the account:** `wp user delete <login> --network --yes`.
- **Multisite, one site only:** `wp user delete <login> --url=<site URL> --yes` removes the account from that site and keeps it on the others.

To keep the account but end its audit access instead, skip this step and leave the Auditor role on it. Steps 1 and 3 stop it signing in only while it holds the role: the end date is read for an Auditor account alone.

Do not take the role off (`wp user remove-role <login> auditor`) to end access. Without the role, the plugin no longer reads the end date, so the account signs in again, with none of the plugin's limits on its own profile. To end access for good, delete the account as above.

## 6. Check

```bash
wp user get <login>                                    # Error: Invalid user ID, email or login (after a deletion)
wp auditor log list --format=csv | grep -c '<login>'   # the rows are still there, under the login they were written with
```

The log keeps the rows after the account is gone, under the login and user ID they were written with, until the retention job prunes them.

## Reference

- [WP-CLI commands](WP-CLI-commands.md): `wp auditor log export` and its options.
- [Troubleshooting](Troubleshooting.md#an-export-for-one-auditor-holds-every-auditors-rows): an export that holds every auditor's rows.
- [Reviewing the activity log](Reviewing-the-activity-log.md): the review to run over the auditor's whole engagement before step 5.
