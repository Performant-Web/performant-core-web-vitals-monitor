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

* Optional: Google's Chrome UX Report figures with your own free key, kept 25 weeks, for phones and desktop.

== Third-party code ==

The script that measures visitors bundles Google's web-vitals library, version 6.2.3, licensed Apache-2.0 (https://github.com/GoogleChrome/web-vitals). Its readable source is in assets/src/vitals.js.

== External services ==

This plugin sends nothing to an outside service on its own: only when you save a Google key, press Refresh or "Ask Google about this page", or run `wp performant-vitals google refresh` does the site contact Google's Chrome UX Report API (chromeuxreport.googleapis.com). The Pages tab shows a "Test in PageSpeed Insights" link for each page. It is an ordinary link that opens in a new tab only when you click it, and the site sends nothing. When you click it, your browser opens Google's PageSpeed Insights (pagespeed.web.dev) and asks it to test that page's address.

* Service: Google PageSpeed Insights, https://pagespeed.web.dev
* Data: the page's address, sent by your browser when you click the link.
* [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy)

* Service: Google Chrome UX Report API, https://chromeuxreport.googleapis.com
* Data: your API key, this site's address (scheme, host and port) or one public page's address, the device class (`PHONE` or `DESKTOP`) and three metric names. Nothing about visitors. Sent from your server, only on the four actions above.
* [Google Terms of Service](https://policies.google.com/terms), [Google APIs Terms of Service](https://developers.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy), [Chrome UX Report API documentation](https://developer.chrome.com/docs/crux/api)

== Frequently Asked Questions ==

= How do I get help? =

Open Tools → Core Web Vitals, press "Copy diagnostics" at the foot of the screen, and paste the block into the support forum. It holds no key, password or visitor data.

= My network is too large to uninstall in one go. What do I do? =

On a large multisite network, run `wp performant-vitals cleanup --network` before deleting the plugin. It removes the plugin's data from every site, 100 sites at a time (sites with "Keep data when the plugin is deleted" keep their measurements and change log), and asks first unless you add `--yes`. The plugin then does nothing on any site until you delete it, or deactivate and activate it again to start over.

= Visitors' browsers can't reach the measurement address (…) =

The header says visitors' browsers could not reach the address the plugin measures with, and shows the HTTP status or error in brackets. A security plugin or firewall may be blocking the REST API for logged-out visitors. Allow POST requests to the address the header shows, which ends in /wp-json/performant-vitals/v1/collect. Then press Test on the Core Web Vitals screen.

= No visit has been measured since … =

The header says no visit has been measured for a day or more. Open a public page while logged out and look for `perfvitals-config` in its source. If it isn't there, clear your page cache. Then press Test. Logged-in staff are never measured, so your own visits will not count.

= Measuring is paused until midnight =

This site had more visits today than the plugin measures in a day, so it stops measuring until midnight. The share of visits measured lowers itself the next day. There is nothing to do.

= Not enough visits yet (n of 20) =

A figure is shown only from 20 visits, so that one visit cannot stand for a whole page. Grouping by template on the Templates tab adds up small pages sooner than looking at each page on its own.

= My optimisation plugin delays JavaScript until the visitor interacts =

Visits without an interaction are not measured, because the measuring script has not run yet. Exclude the `vitals.js` script (its handle is `perfvitals-js`) from that delay. With page caching and JavaScript combining (LiteSpeed Cache, for example), the measuring script then works from cached pages. Clear the cache once after you switch measuring on.

= Does it set cookies or store anything about visitors? =

No. It sets no cookie, uses no browser storage and creates no identifier for a visitor. It keeps daily counts per page, per template and per phone or desktop. It sends nothing about visitors anywhere but the site itself.

= Why does Google show different figures from the plugin? =

Google counts Chrome users over 28 days. This site counts every browser that can report a figure. Google needs enough Chrome users, so a small site may have no Google figures at all. Google's figures cover everything on the site's address (its scheme and host, and port), not only this WordPress site when it lives in a subdirectory.

= Google no longer accepts the key. =

The header shows this in red when Google refused the saved key on its last call. Copy the whole key; switch on the Chrome UX Report API in that Google Cloud project; if the key is restricted, allow this server.

= Does it work with my cookie consent tool? =
The plugin reads no consent tool. Tick "Wait for the visitor's consent before sending" on the Overview, then run this on pages whose visitor agreed:

`window.perfvitalsConsent = true;`

Until it runs, nothing is sent from that page.

= Can I export the figures? =

Yes. The Pages and Templates tabs have a Download CSV button that sends the rows of the period and device you are viewing, up to 1,000, as a file. `wp performant-vitals list --format=csv` prints the same columns.

= Can I see a single page's figures over time? =

Yes. On the Pages tab, choose Chart under a page's name. It draws the last 90 days of LCP, INP and CLS for that page. A day's figure is drawn only once the page has 20 samples for it; below that the chart says "Not enough visits yet".

= The daily tidy-up hasn't run since … =

The daily tidy-up is a scheduled task. Check that scheduled tasks run on this site: Tools → Site Health. If the site sets `DISABLE_WP_CRON`, it needs a real cron job to run WordPress's scheduled tasks.

== Changelog ==

= 0.1.0 =
* The Pages tab: a Chart row action opens one page's 90-day charts.
* Wait for consent: a checkbox under the switch; measuring on a page starts only once `window.perfvitalsConsent = true` is set. The privacy text says so.
* In development.
* Download CSV on the Pages and Templates tabs: the rows of the chosen period and device, with the columns of `wp performant-vitals list`.
* Uninstall also removes the plugin's group from Action Scheduler's tables, with its finished and canceled runs and their log lines; other plugins' runs are untouched.
* Privacy: Settings → Privacy → Policy Guide gets suggested policy text for the plugin: that it measures loading times anonymously, and, once a Google key is saved, what Google receives.
* WP-CLI: `wp performant-vitals status`, `wp performant-vitals measuring <on|off>`, `wp performant-vitals list` (pages or templates, table, JSON or CSV) and `wp performant-vitals changes [--days=<n>] [--format=<table|json|csv>]` (the change log, newest day first, with each day's result; `happened` is UTC; 90 days by default, 1 to 400), with exit codes 0, 1 (a table is missing) and 2 (a wrong argument).
* WP-CLI: `wp performant-vitals cleanup --network` removes the plugin's data from every site of a multisite network; the plugin then stays dormant (every other command exits 1) until it is activated again.
* Copy diagnostics at the foot of the screen, and the plugin's section in Site Health → Info: settings, counts, jobs and the latest log lines, never the Google key.
* Tools → Core Web Vitals → Changes: change days, newest first, each with its rows, a before-and-after comparison, and a form to add or delete your own dated notes.
* Tools → Core Web Vitals → Overview: a 90-day timeline, one small chart each for LCP, INP and CLS, with the good and poor lines and a mark on each day with a change.
* Tools → Core Web Vitals: the "Measure real visitors" switch with a Test of the measurement address, and a "Keep data when the plugin is deleted" box.
* The change log: notes you add with a date (up to 90 days back) are kept in their own table, and the daily job trims it to 2,000 rows and 400 days.
* The change log records plugin, theme and WordPress updates, activations, deactivations and theme switches, from activation on, with no request to anything outside the site; changes found by the daily check are marked as found on that date.
* The Pages tab: the 1,000 most visited pages, 50 a page, with template and rating filters, two orders, each page's name and link, and View page and Test in PageSpeed Insights.
* The readme's FAQ quotes each status-header message verbatim, with its fix: the measurement address, no visits, the midnight pause, the daily tidy-up; and explains delayed JavaScript and what is stored about visitors.
* The Google tab: Google's Chrome UX Report figures for the site with your own free key, phones and desktop, 25 weekly periods; Refresh, "Ask Google about this page" on the Pages tab, and `wp performant-vitals google refresh`.
* The Overview tab: Window and Device filters and one card per metric for the whole site, with the rating, the share of good, average and poor visits and the previous figure.
