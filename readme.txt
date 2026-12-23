=== Performant Core Web Vitals Monitor ===
Tags: core web vitals, performance, page speed, real user monitoring, inp
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See how fast your pages are for real visitors, by page and template, with every update marked on the timeline. Data stays on your site.

== Description ==

Performant Core Web Vitals Monitor is in development and not yet released.

== External services ==

This plugin sends nothing to any outside service by itself. The Pages tab shows a "Test in PageSpeed Insights" link for each page. It is an ordinary link that opens in a new tab only when you click it, and the site sends nothing. When you click it, your browser opens Google's PageSpeed Insights (pagespeed.web.dev) and asks it to test that page's address.

* Service: Google PageSpeed Insights, https://pagespeed.web.dev
* Data: the page's address, sent by your browser when you click the link.
* [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy)

== Frequently Asked Questions ==

= How do I get help? =

Open Tools → Core Web Vitals, press "Copy diagnostics" at the foot of the screen, and paste the block into the support forum. It holds no key, password or visitor data.

= My network is too large to uninstall in one go. What do I do? =

On a large multisite network, run `wp performant-vitals cleanup --network` before deleting the plugin. It removes the plugin's data from every site, 100 sites at a time (sites with "Keep data when the plugin is deleted" keep their measurements and change log), and asks first unless you add `--yes`. The plugin then does nothing on any site until you delete it, or deactivate and activate it again to start over.

== Changelog ==

= 0.1.0 =
* In development.
* Uninstall also removes the plugin's group from Action Scheduler's tables, with its finished and canceled runs and their log lines; other plugins' runs are untouched.
* WP-CLI: `wp performant-vitals status`, `wp performant-vitals measuring <on|off>`, `wp performant-vitals list` (pages or templates, table, JSON or CSV) and `wp performant-vitals changes [--days=<n>] [--format=<table|json|csv>]` (the change log, newest day first, with each day's result; `happened` is UTC; 90 days by default, 1 to 400), with exit codes 0, 1 (a table is missing) and 2 (a wrong argument).
* WP-CLI: `wp performant-vitals cleanup --network` removes the plugin's data from every site of a multisite network; the plugin then stays dormant (every other command exits 1) until it is activated again.
* Copy diagnostics at the foot of the screen, and the plugin's section in Site Health → Info: settings, counts, jobs and the latest log lines, never the Google key.
* Tools → Core Web Vitals → Changes: change days, newest first, each with its rows, a before-and-after comparison, and a form to add or delete your own dated notes.
* Tools → Core Web Vitals → Overview: a 90-day timeline, one small chart each for LCP, INP and CLS, with the good and poor lines and a mark on each day with a change.
* Tools → Core Web Vitals: the "Measure real visitors" switch with a Test of the measurement address, and a "Keep data when the plugin is deleted" box.
* The change log: notes you add with a date (up to 90 days back) are kept in their own table, and the daily job trims it to 2,000 rows and 400 days.
* The change log records plugin, theme and WordPress updates, activations, deactivations and theme switches, from activation on, with no request to anything outside the site; changes found by the daily check are marked as found on that date.
* The Pages tab: the 1,000 most visited pages, 50 a page, with template and rating filters, two orders, each page's name and link, and View page and Test in PageSpeed Insights.
* The Overview tab: Window and Device filters and one card per metric for the whole site, with the rating, the share of good, average and poor visits and the previous figure.
