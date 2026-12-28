# Rollback

How to go back to an earlier version of Performant Core Web Vitals Monitor, and what each step leaves in the database. Written against `Lifecycle` (deactivate, uninstall_site) and `uninstall.php` as of 0.1.0.

## Before you roll back

1. **Keep the figures if you need them.** Tick "Keep data when the plugin is deleted" on Tools → Core Web Vitals (it is on every tab, at the foot). Without it, deleting the plugin removes every measurement. Optionally save a copy first: `wp performant-vitals list --format=csv` for pages and `wp performant-vitals changes --format=csv` for the change log.
2. **Keep the previous zip.** Each release's zip is the rollback target. Version 0.1.0 is the first release, so there is no earlier zip: going back from 0.1.0 means deactivating and deleting the plugin.

## Going back to an earlier zip

1. Deactivate the plugin. Measuring stops at once, and the scheduled tasks are removed (see below).
2. Install the earlier zip over the current plugin (Plugins → Add New → Upload Plugin, choosing "Replace current with uploaded"), or with WP-CLI: `wp plugin install /path/to/earlier.zip --force`.
3. Activate it. Activation makes no request and shows no notice. Measuring stays off if it was off, and keeps its setting if it was on.

Activating also sets up any table or option that is missing, and runs the schema upgrade only when the stored version is lower than the one the code expects (`perfvitals_db_version`). There are no downgrade steps: an older version that finds a higher stored version does not change the tables. Any later release that changes the schema must say in its own notes whether the release before it still works with the new tables.

## What deactivating does and does not do

Deactivating removes every scheduled task of the plugin (the daily job, the pause check and a waiting change-record job, plus any other scheduled hook starting with `perfvitals_`). Measuring stops: the measuring script is not printed and the measuring address (`/wp-json/performant-vitals/v1/collect`) does not exist while the plugin is off.

It keeps everything else:

- both tables: `{prefix}perfvitals_daily` (measurements) and `{prefix}perfvitals_changes` (the change log and the owner's notes);
- every option listed below, including the measuring switch, the rate, the Google key and the "Keep data" setting;
- the event log option `perfvitals_events`.

## What deleting the plugin removes

Deleting runs `uninstall.php`, which calls `Lifecycle::uninstall()`. On a single site it does the following; on multisite it does the same on each site, 100 sites at a time, unless the network was already cleaned with `wp performant-vitals cleanup --network`.

**Always removed, whatever "Keep data" says:**

- the scheduled tasks of the plugin;
- the plugin's group in Action Scheduler, with its tasks, their history and their log lines (other plugins' tasks are untouched);
- every option the plugin wrote: `perfvitals_measuring`, `perfvitals_rate`, `perfvitals_paused_day`, `perfvitals_secret`, `perfvitals_db_version`, `perfvitals_state`, `perfvitals_versions`, `perfvitals_crux_key` (the Google key), `perfvitals_crux_connected`, `perfvitals_crux_origin`, `perfvitals_crux_pages`, `perfvitals_keep_data`, `perfvitals_wait_consent` and `perfvitals_jobs`;
- the job lock options, whose names start with `perfvitals_joblock_`.

**Removed unless "Keep data" is ticked:**

- both tables, `{prefix}perfvitals_daily` and `{prefix}perfvitals_changes`;
- the event log option `perfvitals_events`.

On multisite, uninstall also deletes the network option `perfvitals_cleaned`. A site deleted from the network loses its tables and options whatever "Keep data" said, because the site itself is gone.

## After a cleanup with `--network`

`wp performant-vitals cleanup --network` does for each site what uninstall does, honouring that site's "Keep data", and then sets the network option `perfvitals_cleaned`. While that option is set the plugin is dormant on every site: it creates no table, records nothing and runs no job, and every WP-CLI command except `cleanup` exits with code 1. Deleting the plugin, or deactivating and activating it again, starts over.

## Checking the result

- After deactivating: `wp option get perfvitals_db_version` still returns a version, and `wp cron event list` shows no `perfvitals_` events.
- After deleting with "Keep data" ticked: `wp db query "SHOW TABLES LIKE '%perfvitals%'"` lists the two tables.
- After deleting without it: that query returns nothing, and `wp option list --search=perfvitals*` returns nothing.
