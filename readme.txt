=== Performant Core Web Vitals Monitor ===
Contributors: performantweb
Tags: core web vitals, performance, page speed, real user monitoring, inp
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See how fast your pages are for real visitors, by page and template, with every update marked on the timeline. Measurements stay on your site.

== Description ==

Performant Core Web Vitals Monitor measures the three Core Web Vitals (LCP, INP and CLS) in your visitors' own browsers and shows them on your site, under Tools → Core Web Vitals.

* Measuring is off until you switch it on. Then it measures every public page, and busy sites are sampled automatically.
* The Overview shows a 90-day timeline for each metric, with every plugin, theme and WordPress update, activation and deactivation marked on the day it happened.
* The Pages and Templates tabs show each page and each template against the good and poor limits, for all devices or phones or desktops, for the last 7 or 28 days.
* The Changes tab compares the figures before and after each day with a change, and lets you add your own dated notes.
* Optional: Google's Chrome UX Report figures for the site and for single pages, with your own free Google key: phones and desktop, 25 weekly periods of history, replaced at each refresh.
* Beside the Core Web Vitals, it also shows Time to First Byte (TTFB) and First Contentful Paint (FCP) for the site, each template and each page, on the timeline and in the before-and-after figures.
* Clear measurements: a button at the foot of the screen deletes every measurement after asking once, so you can start again from nothing. The change log, your notes, Google's figures and the settings stay.
* Optional: a weekly summary email to the site's administration address with the week's figures against the week before and the changes recorded. It is off until you switch it on.
* Optional: Google's figures for the site can refresh themselves once a week. This is off until you tick the box on the Google tab.
* Nothing is sent to us, and no account is needed.

== Third-party code ==

The script that measures visitors bundles Google's web-vitals library, version 6.2.3, licensed Apache-2.0 (https://github.com/GoogleChrome/web-vitals). Its readable source is in assets/src/vitals.js.

== External services ==

This plugin sends nothing to an outside service on its own: only when you save a Google key, press Refresh or "Ask Google about this page", or run `wp performant-vitals google refresh`, and once a week if you switch on "Refresh the site's figures once a week", does the site contact Google's Chrome UX Report API (chromeuxreport.googleapis.com). The weekly summary email is sent only once you switch it on, as described below. The Pages tab shows a "Test in PageSpeed Insights" link for each page. It is an ordinary link that opens in a new tab only when you click it, and the site sends nothing. When you click it, your browser opens Google's PageSpeed Insights (pagespeed.web.dev) and asks it to test that page's address.

* Service: Google PageSpeed Insights, https://pagespeed.web.dev
* Data: the page's address, sent by your browser when you click the link.
* [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy)

* Service: Google Chrome UX Report API, https://chromeuxreport.googleapis.com
* Data: your API key, this site's address (scheme, host and port) or one public page's address, the device class (`PHONE` or `DESKTOP`) and three metric names. Nothing about visitors. Sent from your server, only on the four actions above and, once you switch it on, the weekly refresh.
* If you switch on "Refresh the site's figures once a week" on the Google tab, the site makes the same request once a week: your key, this site's address, PHONE or DESKTOP, and three metric names. Single pages are only sent when you press "Ask Google about this page".
* [Google Terms of Service](https://policies.google.com/terms), [Google APIs Terms of Service](https://developers.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy), [Chrome UX Report API documentation](https://developer.chrome.com/docs/crux/api)

* Service: Weekly summary email (off until you switch it on)
* Data: this site's figures for the week, its address and the changes recorded. Nothing about visitors. Sent once a week, only after you tick "Email me a weekly summary" on the Overview, to the site's administration email address (Settings → General), with WordPress's own mail function through whatever mail service this site already uses; nothing is sent to us.

== Frequently Asked Questions ==

= How do I get help? =

Open Tools → Core Web Vitals, press "Copy diagnostics" at the foot of the screen, and paste the block into the support forum. It holds no key, password or visitor data.

= My network is too large to uninstall in one go. What do I do? =

On a large multisite network, run `wp performant-vitals cleanup --network` before deleting the plugin. It removes the plugin's data from every site, 100 sites at a time (sites with "Keep data when the plugin is deleted" keep their measurements and change log), and asks first unless you add `--yes`. The plugin then does nothing on any site until you delete it, or deactivate and activate it again to start over.

= What happens when I deactivate the plugin? =

Measuring stops, and the plugin's scheduled tasks are removed. Nothing is sent from your pages and the measuring address does not answer. Your measurements, change log, settings and Google key are kept, and activating the plugin again picks up where it left off.

= What does deleting the plugin remove? =

Deleting the plugin removes its settings, its scheduled tasks and its tasks in Action Scheduler, and the Google key and the secret used for the measuring address, whatever "Keep data when the plugin is deleted" says. Unless that box is ticked, it also removes every measurement and the change log. With the box ticked, the measurements and the change log are kept in the database.

= Visitors' browsers can't reach the measurement address (…) =

The header says visitors' browsers could not reach the address the plugin measures with, and shows the HTTP status or error in brackets. A security plugin or firewall may be blocking the REST API for logged-out visitors. Allow POST requests to the address the header shows, which ends in /wp-json/performant-vitals/v1/collect. Then press Test on the Core Web Vitals screen.

= No visit has been measured since … =

The header says no visit has been measured for a day or more. Open a public page while logged out and look for `perfvitals-config` in its source. If it isn't there, clear your page cache. Then press Test. Logged-in users who can edit posts are never measured, so your own visits will not count.

= Measuring is paused until midnight =

This site had more visits today than the plugin is set to measure in a day: twice its daily target of 5,000 visits by default, so it stops measuring until midnight. The share of visits measured lowers itself the next day. There is nothing to do. A site can change the target with the `perfvitals_daily_target` filter.

= Not enough visits yet (n of 20) =

A figure is shown only from 20 visits, so that one visit cannot stand for a whole page. Grouping by template on the Templates tab adds up small pages sooner than looking at each page on its own.

= My optimisation plugin delays JavaScript until the visitor interacts =

Visits without an interaction are not measured, because the measuring script has not run yet. Exclude the `vitals.js` script (its handle is `perfvitals`) from that delay. With page caching and JavaScript combining (LiteSpeed Cache, for example), the measuring script then works from cached pages. Clear the cache once after you switch measuring on.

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

Yes. The Pages and Templates tabs have a Download CSV button that sends the rows of the period and device you are viewing, up to 1,000, as a file. `wp performant-vitals list --format=csv` prints the same columns. After the Core Web Vitals come six columns for TTFB and FCP: each one's p75, rating and flag.

= How do I clear the measurements? =

Press "Clear measurements…" at the foot of Tools → Core Web Vitals and confirm, or run `wp performant-vitals clear --yes` (without `--yes`, it asks first). Every measurement is deleted, so you start again from nothing; the change log, your notes, Google's figures and the settings stay. It can't be undone.

= What are TTFB and FCP? =

Time to First Byte (TTFB) is how long the browser waits for the first byte of the page from the server. First Contentful Paint (FCP) is when the first text or image appears. They are shown beside the Core Web Vitals, with their own good and poor limits, and don't change a page's overall rating, which stays LCP, INP and CLS. They are measured from the upgrade that added them on, so older days show "Not enough visits yet".

= Can it email me when something gets worse? =

Yes. On the Overview, tick "Email me a weekly summary": once a week the site's administration email address gets this site's figures for the week against the week before, and the changes recorded. Tick "Only when a figure got worse" too to skip the weeks where nothing got worse.

= The last summary could not be sent (…) =

The Overview says this when WordPress could not send the last weekly summary, with the date in brackets. Check that this site can send email: many hosts need a mail or SMTP plugin for WordPress's mail to be delivered. The next summary is tried on the next week's first day, and the message goes once one is sent.

= Can I see a single page's figures over time? =

Yes. On the Pages tab, choose Chart under a page's name. It draws the last 90 days of LCP, INP and CLS for that page. A day's figure is drawn only once the page has 20 samples for it; below that the chart says "Not enough visits yet".

= The daily tidy-up hasn't run since … =

The daily tidy-up is a scheduled task. Check that scheduled tasks run on this site: Tools → Site Health. If the site sets `DISABLE_WP_CRON`, it needs a real cron job to run WordPress's scheduled tasks.

== Changelog ==

= Unreleased =
* `wp performant-vitals list` and the Download CSV file gain six columns after the Core Web Vitals: TTFB and FCP, each with its p75, rating and flag (19 columns in all).
* The 90-day timeline, the chart for each page and the before-and-after result on the Changes tab include TTFB and FCP.
* Clear measurements: a button at the foot of the screen (and `wp performant-vitals clear`) deletes every measurement after asking once. The change log, your notes, Google's figures and the settings stay.
* Weekly summary email, off until you tick "Email me a weekly summary" on the Overview: the site's own mailer sends its admin address one plain-text email a week, on the site's first day of the week, with the week's figures against the week before and the changes recorded. "Only when a figure got worse" sends it only in a week with a "got worse" flag. Copy diagnostics and `wp performant-vitals status` show "Weekly summary" and "Last summary sent".
* Refresh the site's figures once a week: a box on the Google tab, shown while a Google key is saved and off until you tick it. Once a week the site asks Google for the site's figures exactly as Refresh does (two calls, the key and the site's address); single pages are never asked on a schedule. It stops while Google refuses the key, and Disconnect switches it off. Copy diagnostics and `wp performant-vitals status` show "Weekly Google refresh".

= 0.1.0 =
* Release build: the zip leaves out the dev lock files, bunfig.toml and docs/; table names in queries go through $wpdb->prepare() placeholders.
* First release. Measures LCP, INP and CLS in visitors' browsers, for the site, each template and each page, for all devices or phones and desktops, over the last 7 or 28 days against the period before.
* Off until you switch it on: "Measure real visitors" on Tools → Core Web Vitals → Overview. Nothing is measured before that.
* Overview: a 90-day timeline for each metric, with the good and poor limits and a mark on each day with a change; Window and Device filters; one card per metric for the whole site.
* Pages tab: the 1,000 most visited pages, 50 a page, with template and rating filters, two orders, each page's name and link, View page, Test in PageSpeed Insights, and a Chart of the last 90 days for each page.
* Templates tab: the same figures grouped by template, which reach a figure sooner for small pages.
* Download CSV on the Pages and Templates tabs: the rows of the chosen period and device, as a file.
* Wait for consent: a checkbox under the switch; a page sends its figures only once the page sets `window.perfvitalsConsent = true`, as described in the FAQ.
* Changes tab: change days, newest first, each with its figures before and after and a comparison; add or delete your own dated notes, up to 90 days back.
* The change log records plugin, theme and WordPress updates, activations, deactivations and theme switches from activation on. Nothing is sent off the site for it; changes found by the daily check are marked as found on that date. The daily job keeps 400 days and 2,000 rows.
* Google tab: Google's Chrome UX Report figures for the site with your own free key, for phones and desktop, 25 weekly periods; Refresh, "Ask Google about this page" on the Pages tab, and `wp performant-vitals google refresh`.
* Status header: a message when something needs attention (the measuring address, no visits, the midnight pause, the daily tidy-up, a refused Google key), each explained in the FAQ.
* Copy diagnostics at the foot of the screen, and the plugin's section in Site Health → Info: settings, counts, jobs and the latest log lines, never the Google key.
* WP-CLI: `wp performant-vitals status`, `measuring <on|off>`, `list` (pages or templates, as a table, JSON or CSV), `changes` (the change log, 1 to 400 days) and `google refresh`.
* WP-CLI: `wp performant-vitals cleanup --network` removes the plugin's data from every site of a multisite network; the plugin then stays dormant until it is activated again.
* Privacy: Settings → Privacy → Policy Guide gets suggested policy text: that the site measures loading times without identifying visitors and, once a Google key is saved, what Google receives.
* "Keep data when the plugin is deleted" box: keeps the measurements and the change log when the plugin is deleted.
* Uninstall also removes the plugin's group from Action Scheduler, with its tasks and their history; other plugins' tasks are untouched.
