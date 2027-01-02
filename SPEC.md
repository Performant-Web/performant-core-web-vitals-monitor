# SPEC: Performant Core Web Vitals Monitor

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-core-web-vitals-monitor` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-core-web-vitals-monitor.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfvitals_` (options, hooks, tables); REST `performant-vitals/v1`; namespace `Performant\CoreWebVitalsMonitor`; CLI `wp performant-vitals` |

## 1. One-liner

See how fast your pages are for real visitors, by page and template, with every update marked on the timeline. Data stays on your site.

(135 characters.)

## 2. The problem and who has it

A site owner learns that a page "fails Core Web Vitals" weeks after whatever made it slow. Lab tests time one page load on a test machine, not real visitors. Google's own real-visitor figures exist only for sites with enough Chrome visitors, are an average over 28 days, and say nothing about what changed on the site. So two questions stay open: which pages are slow for the people who actually visit, and what changed on the site just before they got slow.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site or store owner | "Which pages are slow for my visitors, and since when?" | Numbers within days, on a small site too; a plain rating per page and per kind of page |
| Developer or agency looking after a site | "Did last week's updates make anything worse?" | Every update on a timeline, with the figures before and after it, also from the command line |
| Owner who won't add an analytics service | Measure speed without handing visitor data to anyone | No cookie, nothing that identifies a visitor, nothing sent off the site |

## 3. Evidence: the pains we fix

The category's most installed plugin has one low-star review, and it gives no detail ([review](https://wordpress.org/support/topic/useless-175/), 2018). The evidence below is therefore that plugin's support forum, two threads elsewhere, and the plugin pages read on the dates in §16.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Small sites get no real-visitor figures: Google publishes them only for pages with enough visitors, and "An exact number is not disclosed." | [CrUX methodology](https://developer.chrome.com/docs/crux/methodology); the FAQ of [Insights from Google PageSpeed](https://wordpress.org/plugins/google-pagespeed-insights/) says the same of its own real-user figures | The site measures its own visitors (F1, F2), and groups pages by template so a few visits per page still add up (F4) |
| P2 | A score drops and the owner can't tell what changed: one thread got no answer; in another the owner rolled back plugins and moved host before finding that an update had reset a setting; in a third, field figures worsened after a round of updates and the owner pieced the dates together by hand | [thread, 2021](https://wordpress.org/support/topic/score-keeps-getting-worse/), [thread, 2021](https://generatepress.com/forums/topic/sudden-drop-in-speed-on-web-core-vitals/), [thread, 2026](https://groups.google.com/a/chromium.org/g/chrome-ux-report/c/lBnCtyvYYEc) | Every update, activation, deactivation and theme switch is recorded with its time (F5) and shown with the figures before and after it (F6), never as the cause (Must never 2) |
| P3 | Setting up a Google Cloud key is a hurdle before anything shows | [3★ review, 2017](https://wordpress.org/support/topic/ambiguous-complicated-setup-but-the-rest-is-fine/), [thread, 2021](https://wordpress.org/support/topic/cant-create-api-key/) | Measuring needs no key and no account. Google's figures are an optional extra, with step-by-step instructions and Google's own error text shown (F7) |
| P4 | Scans that don't start or show nothing, and scans that load the server: 3,000 pages checked one at a time, with the visits showing up in the site's analytics | [thread, 2022](https://wordpress.org/support/topic/not-starting/), [thread, 2024, unresolved](https://wordpress.org/support/topic/plugin-doesnt-load-any-data/), [thread, 2021](https://wordpress.org/support/topic/giving-server-load-high-cpu-issue-and-google-analytics-tracking/) | Nothing is scanned or crawled: visitors' browsers report as they browse. The load is capped (F3), and the screen says when nothing arrives and why (F8) |
| P5 | Wanting to follow a page's figures week by week | [thread, 2020](https://wordpress.org/support/topic/comparison-of-pagespeed-scores-over-time/) | 90 days of daily figures are kept; any 7 or 28 days are compared with the period before (F4) |

## 4. Competitors and our angle

The three most installed plugins that show speed figures in the admin:

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Insights from Google PageSpeed](https://wordpress.org/plugins/google-pagespeed-insights/) | 10,000+ | version 5.0.1, "1 week ago" on the page copy of 2026-12-18; 2026-10-14 in the API on 2026-12-06 | 4.8/5 (28: 24 five-star, 2 four, 1 three, 1 two, 0 one; 4% are 1–2★) | Lab reports for every page with audits; since version 5.0.0 also Google's real-user figures where Google has them, score history, scheduled rechecks and snapshots, all free | Shows nothing until a Google Cloud API key is entered; real-user figures only where Google has enough data; pages are checked one at a time through Google; its description lists nothing that records what changed on the site. Requires WordPress 6.6 and PHP 7.2 |
| [Site Kit by Google](https://wordpress.org/plugins/google-site-kit/) | 5+ million | version 1.194.0, "4 days ago" on 2026-12-19 | 4.2/5 (1,021: 741, 51, 37, 42, 150; 19% are 1–2★) | PageSpeed Insights beside Google's other products in one dashboard | Each administrator connects a Google account; its description names neither Core Web Vitals nor real-user figures |
| [Helper Lite for PageSpeed](https://wordpress.org/plugins/helper-lite-for-pagespeed/) | 3,000+ on the page copy of 2026-09-22; 2,000+ in the API on 2026-12-06 | version 3.2.3, 2026-08-24 | 5/5 (9, all five-star) | Adds lazy-loading and async-decoding attributes to images and iframes | Not a monitor: its description lists no measurement or report |

Plugins that measure real visitors on the site itself, as this one does (all small; read on the dates in §16):

| Plugin | Active installs | What its page says |
| --- | --- | --- |
| [Total CrUX](https://wordpress.org/plugins/total-crux/) | 20+ | Stores LCP, INP, CLS and others in the site's database, with diagnostics per visit; no setup after activation. 5/5 (1 rating) |
| [Core Web Vitals – Real User Monitoring (RUM)](https://wordpress.org/plugins/core-web-vitals-real-user-monitoring-rum/) | 10+ | Stored locally; collection off until enabled; sample rate 1% to 100%; keeps a random session identifier and a shortened IP address; email alerts; optional Google Analytics export. No ratings |
| [Rayetun Site Monitor](https://wordpress.org/plugins/rayetun-site-monitor/) | fewer than 10 | Measures every page from activation; a script its page gives as under 4 KB gzipped; 75th-percentile cards, slowest pages with the LCP element, email and webhook alerts, CSV export, a dashboard widget and a posts-list column; keeps 30 days; no multisite. No ratings |
| [Mudrava RUM](https://wordpress.org/plugins/mudrava-rum/) | fewer than 10 | TTFB and LCP with server timings; a session identifier in `sessionStorage`; sampling 100%, 50% or 10%; email summaries; CSV export. No ratings |

**Our angle in one sentence:** real visitors' Core Web Vitals for any site, small ones included, kept on the site with nothing that identifies a visitor, and every update marked on the timeline so the owner sees what changed before the figures did.

**Parity with the closest competitor's free version.** Read from the wordpress.org pages on the dates in §16 (descriptions only; no plugin was installed). The closest by installs is Insights from Google PageSpeed; rows from the on-site measuring plugins follow.

| Their free version | Ours | Where |
| --- | --- | --- |
| Real-user Core Web Vitals (LCP, INP, CLS) from Google's Chrome UX Report, for a page or the site, when Google has enough data | v0.1: for the site with its weekly history, and for a single page on request; plus our own measurement, which needs no Google data | F7, F1–F4 |
| Share of good, average and poor visits | v0.1, for every figure | F4 |
| Page reports sorted by score, with filters | v0.1: pages sorted worst first, filtered by template and rating (real-visitor figures, not a lab score) | F4 |
| Report summaries: averages, best and worst pages, charts over time | v0.1: site-wide cards, templates, pages, and a 90-day timeline | F4, F6 |
| Desktop, mobile or both | v0.1: all devices, phones, desktop | F4 |
| Score history per page and a daily site trend | v0.1: 90 days of daily figures; the timeline is site-wide. A chart per page: later | F4, F6 |
| Snapshots with comments, and comparing two snapshots | v0.1 in another form: every change day gets a before-and-after automatically, and the owner can add a dated note | F5, F6 |
| Scheduled rechecks (daily, weekly, twice a month, monthly) | v0.1 for our own measurement, which is continuous. Google's figures refresh when the owner presses Refresh. A weekly refresh of the site's figures, off until the owner switches it on: **v0.3** (§7). Every page on a schedule: not doing (Google's quota and a key call per page) | F3, F7 |
| "Check key" button; daily quota handling; API error log | v0.1: the key is checked when saved; Google's answers are shown and logged | F7 |
| Lab reports: Lighthouse scores in five categories, audits with estimated savings, lab metrics, screenshots and filmstrips | not doing: a lab test is a different job. Each page row links to Google's PageSpeed Insights for that page | §7 |
| Custom URLs by hand, CSV or sitemap, other sites included | not doing: this plugin measures the site it is installed on | §7 |
| Delete reports, or delete everything | **v0.3:** a button to clear measurements; the change log, notes, Google figures and settings stay (§7). v0.1 removes data on uninstall (§14) | §7, §14 |
| Translations | v0.1: every string translatable | §11 |
| *Rayetun Site Monitor:* a measuring script under 4 KB with no cookies | v0.1: 4,096 bytes gzipped at most, no cookie, no browser storage | F1, §10 |
| *Rayetun:* FCP and TTFB | **v0.3** (§7), with a migration (§14) | §7, §14 |
| *Rayetun:* the LCP element; *Total CrUX:* diagnostics per visit | not doing: each needs a record per visit, which Must never 3 rules out; v0.1 keeps counts only | §6, §7 |
| *Rayetun, Mudrava, Core Web Vitals RUM:* email summaries and alerts; webhooks | **v0.3:** a weekly summary email to the site's admin address, off until the owner switches it on; alerts are an option of that email. Webhooks: Pro candidate | §6, §7 |
| *Rayetun, Mudrava, Core Web Vitals RUM:* CSV export | v0.1 from WP-CLI (`--format=csv`); a button on the screen: later | F8 |
| *Rayetun:* dashboard widget and posts-list column | not doing: nothing is added outside the plugin's own screen | §9 |
| *Rayetun:* bot filtering and URL skip rules; *Mudrava:* excluding roles | v0.1: known bots and automated browsers are skipped, staff are never measured, and a filter skips pages | F1 |
| *Mudrava, Core Web Vitals RUM:* a sample-rate setting | v0.1: the rate sets itself from the site's traffic; no setting | F3 |
| *Core Web Vitals RUM:* retention setting | v0.1: 90 days, changeable with a filter | F3 |
| *Core Web Vitals RUM:* Google Analytics export | not doing (Must never 4) | §6 |
| *Rayetun:* PageSpeed Insights lab test from the admin | not doing: the link above | §7 |
| Score history per page (the "later" part of the history row above) | **v0.2:** a chart per page, 90 days, from the daily figures the plugin already keeps | F9 |
| CSV export (the "later" part of the CSV row above) | **v0.2:** a "Download CSV" button on the Pages and Templates tabs, with the same columns as `wp performant-vitals list` | F10 |
| A tie-in with consent tools (§7) | **v0.2:** an owner's setting that makes the script wait until the page says the visitor agreed; no consent tool is named or read | F11 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Core Web Vitals Monitor |
| Tags (up to 5) | core web vitals, performance, page speed, real user monitoring, inp |
| Other phrases for the readme | core web vitals wordpress; inp wordpress fix; which plugin is slowing my site; core web vitals dropped after update; lcp inp cls |

How these were chosen: "Core Web Vitals" is Google's name for the three figures, and the on-site measuring plugins in §4 use it in their names. The other phrases are the seed searches of the factory research. Volumes were not measured.

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 1 differs from one small competitor that measures from activation, and matches another that waits for the owner; one switch is the whole cost. None leaves the product worse than the category's free norm.

1. **Measure anyone before the owner switches measuring on.** After activation and until that switch, front-end pages carry no script, tag or markup of ours and cost no query of ours (front-end test with default settings).
2. **Call a change the cause.** Every comparison says what was measured before and after a change, and names the other changes in the same two weeks. No string in the plugin or readme contains "caused", "because of", "culprit", "blame", "responsible" or "slowed by" (strings test).
3. **Store or send anything that identifies a visitor.** No cookie, no `localStorage`, `sessionStorage` or IndexedDB entry, no identifier of any kind. The plugin's PHP never reads the visitor's IP address, user agent, referrer or cookies, and the message a browser sends holds no URL, no query string and no time. A visit adds 1 to a few counters and leaves no row of its own (schema test, source scan, browser-storage test).
4. **Send measurements anywhere but the site itself.** The script posts only to the site's own address. No visitor's browser contacts another host because of this plugin, and there is no export to an analytics service (request-log test). One exception, from v0.3: the owner's own weekly summary email goes to the site's admin address, and only once the owner switches it on. It holds the site's figures and address, never visitor data.
5. **Contact anything before the owner asks.** Activation makes no request. The only outside hosts the site ever contacts are `chromeuxreport.googleapis.com` and, from v0.3, the site's own mail server for the summary email. Google is contacted only when the owner saves a key, presses Refresh or "Ask Google about this page", runs the matching WP-CLI command, or switches on the v0.3 weekly refresh of the site's figures, which then runs on the owner's schedule. The mail goes only once the owner switches the summary on (outbound-request test, STANDARDS N4). What is sent is the key, the site's address or one public URL, a device class and metric names: nothing about visitors.
6. **Show the Google key, or send it anywhere but Google.** The host is a constant. The key is never printed, logged, exported or put in Copy diagnostics.
7. **Show a figure from too few visits.** A 75th percentile is shown only from 20 or more samples of that metric. Below that the screen says "Not enough visits yet (n of 20)": no number, no colour, no "got worse".
8. **Do unbounded work** (STANDARDS N8). One database write per stored sample; the share of visits measured lowers itself on busy sites and measuring pauses for the day at a ceiling (F3); both tables have row caps (§9).
9. **Slow the pages it measures.** The script is one deferred file of 4,096 bytes gzipped at most, loaded in the footer. It adds no stylesheet. Apart from the fetch of that one file, it causes no request while the page loads, and it sends at most one message per page view, after the page is hidden (§10).
10. **Change pages, settings or other plugins to raise a figure.** The plugin measures and records; it optimises nothing (STANDARDS N9).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Measuring LCP, INP and CLS in real visitors' browsers, stored on the site | every public page, once the owner switches it on; busy sites are sampled automatically |
| Figures for the site, each template and each page; all devices, phones or desktop; the last 7 or 28 days against the period before | yes; 90 days kept |
| Change log: plugin, theme and WordPress updates, activations, deactivations, theme switches, and the owner's own notes | yes, from activation, whether measuring is on or not |
| Before and after for each day with a change, for the site and by template; a 90-day timeline with the changes marked | yes |
| Google's own figures (Chrome UX Report) for the site, with about six months of weekly history, and for a single page on request | yes, with the owner's own free Google key |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job for one site: which pages are slow for real visitors, since when, and what changed just before. All of it is free: no account, no card, nothing sent to us.

**Not doing (v1), and why:**
- **Lab tests** (Lighthouse scores, audits, screenshots): a different job, done by the plugin in §4 and by Google's own tool. Each page row links to PageSpeed Insights.
- **Fixing pages** (lazy loading, deferring scripts, caching): Must never 10.
- **Other metrics (TTFB, FCP):** v0.3 (below). **The element behind a slow LCP:** not doing; it needs a record per visit, which Must never 3 rules out. **The element behind a slow INP:** not doing, as for the LCP element (#222, Mike, 2027-01-02); it needs a record per visit, which Must never 3 rules out.
- **Breakdowns by country, browser or connection:** they need detail per visit (Must never 3).
- **Emails and alerts:** v0.3 (below), off until the owner switches them on. **Webhooks:** Pro candidate; not in the free plugin. The screen shows the same information.
- **Refreshing Google's figures on a schedule:** the site's figures weekly is v0.3 (below), off until the owner switches it on. **For every page on a schedule:** not doing; the per-page key calls and Google's quota of 150 requests a minute make it impractical. v0.1 asks Google when the owner presses a button.
- **A button to clear measurements:** v0.3 (below). The filter `perfvitals_measure_page` lets a site skip pages in v0.1. (The chart per page, the CSV button and the consent setting are in the v0.2 scope below, and ship in the 0.1.0 build.)
- **Dashboard widget, posts-list column, admin-bar item:** nothing is added outside the plugin's own screen.
- **Other sites and custom URL lists:** the plugin measures the site it runs on.
- **Soft navigations in single-page themes, and AMP pages:** not measured.

**Scope of v0.2** (the second version, written from the lines above that say *later*; Mike, 2026-12-25: v0.2 issues do not wait for the first release). Nothing in v0.1's text changes; each line here is marked **v0.2**.

| Capability | In v0.2 |
| --- | --- |
| **v0.2** A chart per page: 90 days of the page's p75 for each metric, with the change days marked | yes (F9) |
| **v0.2** A "Download CSV" button on the Pages and Templates tabs | yes (F10) |
| **v0.2** A "Wait for consent" setting, so that the script sends only after the page says the visitor agreed | yes (F11) |

**Scope of v0.3** (decided on issue #188, 2026-12-30: the recommended answer to each of the four items stands; built after v0.2 as `priority:3` banked work). Each line is marked **v0.3**. Its flow is written when the planner files the build issue, as F9 to F11 were.

| Capability | In v0.3 |
| --- | --- |
| **v0.3** Time to first byte and First Contentful Paint, for the site, each template and each page, shown as the three Core Web Vitals are | yes; needs the migration in §14, and the script is checked against the 4,096-byte budget first (§15, question 11) |
| **v0.3** A button to clear measurements: it shows the row count, asks to confirm, and deletes the measurements only | yes, and `wp performant-vitals clear --yes`; the change log, notes, Google figures and settings stay |
| **v0.3** A weekly summary email to the site's admin address, off until the owner switches it on; "got worse" alerts as an option of the same email | yes; the mail holds the site's figures and no visitor data (§6.4) |
| **v0.3** A weekly refresh of Google's figures for the site (not for every page), off until the owner switches it on | yes; the call is the one §6.5 names, made on the owner's schedule |

Not in v0.3, with the reasons in §7: the element behind a slow LCP, the element behind a slow INP, the LCP element of *Total CrUX*, and every page on a schedule. Webhooks are a Pro candidate.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\CoreWebVitalsMonitor`, under `src/`), its empty and error states, and what it leaves out. Capability for the screen, every route but one and every action: `manage_options` (filter `perfvitals_capability`). The one public route is F2. v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the two tables, the vitals lab (§12), F1 and F2. Milestone 2: F3, F4, and from F8 the screen with its switch, Test, status header and the Overview, Pages and Templates tabs. Milestone 3: F5, F6, the Changes tab, WP-CLI, Copy diagnostics and the multisite suite. Milestone 4, last: F7, which adds the Google tab, the "Ask Google about this page" row action and `wp performant-vitals google refresh`.

**Milestones 1 to 3 are a complete plugin that can be released without milestone 4.** Nothing in them reads or needs anything of F7: until F7 is built the screen has four tabs, the two Google lines of the status header never match, and no outside request exists at all. Open questions 1 to 3 touch milestone 1; 6 touches one row action of milestone 2; 7 the guide links; 4 and 5 touch milestone 4 only.

Each shared part lands with the first flow that needs it. Of the vitals lab (§12), milestone 1 builds the fixture loader and the helper that signs and posts samples; the F4 and F6 scenarios come with those flows, and the Google stand-in with milestone 4. Of activation (§14), the tables and the secret come in milestone 1, the `Jobs\Daily` schedule in milestone 2, and the snapshot in milestone 3. The "Keep data" box and `POST /settings` come with the screen in milestone 2.

**Words used below.**
- *Measuring* is on when the option `perfvitals_measuring` is `1`. It is off after activation.
- A *sample* is the one message a visitor's browser sends for one page view. It holds up to three values: LCP in milliseconds, INP in milliseconds, CLS as a number.
- A *page key* names what was viewed (`home`, `post:123`, …) and a *template* names its kind (`single:post`, …); both are defined in F1.
- *Device* is `phone` or `desktop` (F1).
- A *day* is a calendar day in the site's time zone (`wp_timezone()`). *Today* is the current day.
- A *window* is today and the 6 or 27 days before it ("7 days", "28 days"). The *previous window* is the same number of days just before it.
- *p75* is the 75th percentile of a metric, worked out from stored counts as F2 says. A *rating* is Google's Good, Needs improvement or Poor for a p75.
- A *change* is one row of the change log (F5). A *change day* is a day with at least one change.
- *Staff* are logged-in users who can `edit_posts`.
- *The status header* is the coloured line above the tabs (F8).

**F1 The tag on a page.** Code: `Front\PageIdentity`, `Front\Tag`, `Signature`, `assets/src/vitals.js` (built to `assets/vitals.js`). On `wp_enqueue_scripts`, `Front\Tag` does nothing unless all of these hold: measuring is on; measuring is not paused today (F3); the request is not a preview, a Customizer preview, a feed, an embed or a 404; the viewer is not staff; `Front\PageIdentity` gives a page key; and the filter `perfvitals_measure_page( true, $page_key, $template )` returns true. Then it prints one config tag and enqueues one script, both in the footer:

```html
<script type="application/json" id="perfvitals-config">{"u":"https://example.com/wp-json/performant-vitals/v1/collect","k":"post:123","t":"single:post","s":"0123456789abcdef","r":100}</script>
<script src=".../assets/vitals.js?ver=0.1.0" id="perfvitals-js" defer></script>
```

`u` is `rest_url( 'performant-vitals/v1/collect' )`, `r` is the rate (F3), and `s` is the first 16 hexadecimal characters of `hash_hmac( 'sha256', "<k>|<t>", <secret> )`, where the secret is the option `perfvitals_secret` (32 hexadecimal characters from `random_bytes`, made on activation, autoloaded). The tag is written with `wp_json_encode` and the flags that escape `<`, `>` and `&`. Everything here reads values WordPress has already loaded: 0 queries of ours.

`Front\PageIdentity`: the first matching line gives the page key and the template. Paginated views (`/page/2/`) share the key of the first page.

| # | When | Page key | Template | Shown as |
| --- | --- | --- | --- | --- |
| 1 | `is_front_page()` | `home` | `home` | Home page |
| 2 | `is_home()` (the posts page, when it is not the front page) | `post:<ID of the posts page>` | `blog` | Posts page |
| 3 | `is_singular()` | `post:<post ID>` | `single:<post type>` | the post type's singular label |
| 4 | `is_category()`, `is_tag()` or `is_tax()` | `term:<term ID>` | `tax:<taxonomy>` | the taxonomy's singular label + " archive" |
| 5 | `is_post_type_archive()` | `archive:<post type>` | `archive:<post type>` | the post type's plural label + " archive" |
| 6 | `is_author()` | `author:<user ID>` | `author` | Author archive |
| 7 | `is_date()` | `date` | `date` | Date archive |
| 8 | `is_search()` | `search` | `search` | Search results |
| 9 | anything else | none: not measured | | |

A page key or template that does not match F2's pattern `^[a-z0-9_:-]{1,40}$` (a taxonomy registered with capital letters, say) counts as line 9: the page is not measured, and no tag is printed. A template whose post type or taxonomy is no longer registered is shown by its slug. The key `other` is made only by F3.

`vitals.js` bundles Google's `web-vitals` library (standard build; only `onLCP`, `onINP` and `onCLS` are imported; default options). In order:
1. It reads the config tag and stops if the tag is missing or isn't valid JSON.
2. It stops if `navigator.webdriver` is true, if `navigator.sendBeacon` is missing, or if `navigator.userAgent` matches `/bot|crawl|spider|headless|lighthouse|pagespeed|gtmetrix|pingdom/i`.
3. It draws once: the page view is measured when `Math.random() * 100 < r`. Otherwise it stops.
4. It registers the three callbacks and keeps the latest value of each.
5. The first time the page becomes hidden (`visibilitychange` with `visibilityState` `hidden`), once the library has reported its values for that moment, it sends one message with `navigator.sendBeacon( u, <JSON string> )` and sends nothing more for that page view. With no value at all, nothing is sent. A page restored from the back/forward cache is a new page view: the values the library reports after the restore are sent once at the next hide, without a new draw.

The message has `k`, `t` and `s` copied from the tag; the device, under the key `d`; and whichever of `l` (LCP, whole milliseconds), `i` (INP, whole milliseconds) and `c` (CLS, three decimals) the browser reported. The device is the letter `p` (phone) when `navigator.userAgentData.mobile` is true, or, where `userAgentData` doesn't exist, when `navigator.userAgent` contains `Mobi`; otherwise it is the letter `d` (desktop). The user agent is read in the browser, for step 2 and for the device only, and is not part of the message. The script writes nothing to the browser: no cookie and no storage. Out of scope: a value that changes after the first hide (a tab the visitor comes back to); attribution; soft navigations.

- [ ] Given measuring is off (the default), when any front-end page is requested logged out, then the HTML contains no `perfvitals` and the request adds 0 queries of ours.
- [ ] Given measuring is on and a published post 123 of type `post`, when it is requested logged out, then the HTML has exactly one config tag with `k` `post:123`, `t` `single:post`, `r` 100 and a 16-character hexadecimal `s`, exactly one `vitals.js` script tag with `defer`, both after the page's content, and the request adds 0 queries of ours.
- [ ] Given measuring is on, when a page for each line 1 to 8 of the table is requested, then the tag carries that line's page key and template; a 404 page and a post preview carry no tag.
- [ ] Given a logged-in editor, then no tag; given a logged-in subscriber, then the tag.
- [ ] Given `perfvitals_measure_page` returns false for the template `single:page`, then pages carry no tag and posts do.
- [ ] Given `r` is 25 and `Math.random` is stubbed to return 0.24, when the page is loaded and hidden, then exactly one POST goes to `u`; with the stub at 0.25, none.
- [ ] Given `navigator.webdriver` is true, then no POST is made.
- [ ] Given a measured page view that is hidden, shown and hidden again, then exactly one POST is made, and its body is at most 512 bytes and holds only the keys `k`, `t`, `s`, `d`, `l`, `i`, `c`.
- [ ] Given a measured page view, then `document.cookie`, `localStorage` and `sessionStorage` are the same before and after, and the browser made no request to any other host.

**F2 Collecting a sample.** Code: `Collect\Route`, `Buckets`, `Store`, `Signature`. `POST /performant-vitals/v1/collect` is public: what it accepts is decided by the signature, not by a login. `Collect\Route` registers it directly with `register_rest_route`, not through CORE C4 (which requires a capability and a nonce); its permission callback always passes, and every check below runs in the handler, so that a refused message gets the same 204 as a stored one. A browser's beacon arrives as `text/plain`, so the route reads the raw body and decodes it itself. It answers **204 with an empty body whatever happens** (a browser never reads the answer, and an error code would only help someone probing), with one exception: a body that is exactly `{"test":1}` answers 200 with `{"ok":true}` and stores nothing (the screen's Test, F8). In order, and the first failure ends the request with nothing stored:
1. Measuring is off, or paused today.
2. The body is longer than 512 bytes, or is not a JSON object.
3. `k` or `t` is not a string matching `^[a-z0-9_:-]{1,40}$`, or `s` does not equal the signature of `k` and `t` (`hash_equals`).
4. The device (key `d`) is neither `p` nor `d`. `p` is stored as `phone`, `d` as `desktop`.
5. Each of `l`, `i`, `c` that is present must be a number of 0 or more (`l` more than 0); a value that isn't is ignored. Unknown keys are ignored. No valid value left: nothing stored.
6. `Store` runs one statement: an `INSERT … ON DUPLICATE KEY UPDATE` on the row (today, `k`, `t`, device) that adds 1 to `views` and 1 to the bucket of each valid value.

`Buckets`: each metric has 12 counters. A value belongs to the first bucket whose upper edge is greater than or equal to it; the last bucket is open.

| Metric | Columns | Upper edges of buckets 0 to 10 (bucket 11 is everything above) | Good up to | Poor above |
| --- | --- | --- | --- | --- |
| LCP, ms | `l0`…`l11` | 500, 1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 8000 | 2500 | 4000 |
| INP, ms | `i0`…`i11` | 50, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 2000 | 200 | 500 |
| CLS | `c0`…`c11` | 0.01, 0.025, 0.05, 0.075, 0.1, 0.15, 0.2, 0.25, 0.35, 0.5, 1 | 0.1 | 0.25 |

The thresholds are Google's (§16). **p75 from counts** (`Buckets::p75`), for the 12 counters of one metric summed over whatever rows are asked for: `n` is their total. With `n` under 20 there is no p75 (Must never 7). Otherwise `t = 0.75 × n`; walk the buckets from 0, adding counts, and stop at the first bucket where the running total reaches `t`. With `B` the total before that bucket, `c` its count, and `L` and `U` its lower and upper edges (`L` is 0 for bucket 0): `p75 = L + (U − L) × (t − B) / c`. In the open bucket, p75 is `L` and is shown as "more than". The rating is Good when p75 is at or under the first threshold, Poor when it is above the second or in the open bucket, and Needs improvement otherwise. Shown as: LCP in seconds with one decimal ("2.4 s"), INP to the nearest 10 ms ("180 ms"), CLS with two decimals ("0.04"). The *shares* of a figure are the counts at or under the first threshold, between the two, and above the second, as percentages of `n`.

Out of scope: limiting by IP address (the plugin never reads one; F3 caps the total instead); telling a real browser from a script that copies a page's tag (§13).

- [ ] Given measuring is on, when `{"k":"post:123","t":"single:post","s":"<valid>","d":"p","l":2412,"i":180,"c":0.04}` is posted logged out, then the answer is 204 with no body, the table has exactly one row (today, `post:123`, `single:post`, `phone`) with `views` 1, `l4` 1, `i3` 1, `c2` 1 and every other counter 0, and the request made exactly 1 query of ours.
- [ ] Given that row, when the same message is posted twice more, then there is still one row, with `views` 3, `l4` 3, `i3` 3, `c2` 3.
- [ ] Given a message with a wrong `s`, or a device of `x`, or a 600-byte body, or measuring off, or measuring paused, then the answer is 204, no row changes and no write query is made.
- [ ] Given a valid message with only `l`, then `views` and one `l` counter go up by 1 and no `i` or `c` counter changes.
- [ ] Given `"l":-5,"c":0.2`, then `l` is ignored and `c6` goes up by 1; given `"c":0`, then `c0` goes up; given `"l":2500`, then `l4`; given `"l":2501`, then `l5`; given `"l":90000`, then `l11`.
- [ ] Given a valid message sent with an administrator's cookies, then the answer and the stored row are the same as without them.
- [ ] Given `{"test":1}`, then the answer is 200 `{"ok":true}` and nothing is stored, with measuring on or off.
- [ ] Given 20 LCP samples (10 in `l3`, 6 in `l4`, 4 in `l5`), then p75 is 2000 + 500 × (15 − 10) / 6 = 2,416.7, shown as "2.4 s", Good, with shares 80% good, 20% needs improvement, 0% poor.
- [ ] Given 40 INP samples (10 in `i1`, 15 in `i3`, 5 in `i4`, 10 in `i7`), then p75 is 200 + 50 × (30 − 25) / 5 = 250, shown as "250 ms", Needs improvement.
- [ ] Given 19 samples, then no p75, and the text "Not enough visits yet (19 of 20)".
- [ ] No file under `src/` outside `src/Core/` contains `REMOTE_ADDR`, `HTTP_X_FORWARDED_FOR`, `HTTP_USER_AGENT`, `HTTP_REFERER`, `$_COOKIE` or `setcookie`.

**F3 Keeping the load small.** Code: `Sampling` (the two rules), `Jobs\PauseCheck`, `Jobs\Daily`, `Store`. Every sample is one uncached request to the site, so the plugin limits how many it asks for. The *target* is 5,000 samples a day (filter `perfvitals_daily_target`, 100 at least). The *rate* is the option `perfvitals_rate`, a whole number from 1 to 100, 100 at first: the percentage of page views measured (F1 step 3).

- **Pause rule.** `Jobs\PauseCheck` runs every 15 minutes while measuring is on. It sums `views` over today's rows (one query). When the sum is at least twice the target and measuring isn't already paused today, it sets the option `perfvitals_paused_day` to today. While that option equals today, measuring is *paused*: no tag is printed (F1) and nothing is stored (F2). The pause ends by itself at midnight, because the dates no longer match.
- **Rate rule.** `Jobs\Daily` runs once a day, at the first job-runner pass after 00:15 site time, from activation, whether measuring is on or not. With `y` the sum of `views` over yesterday's rows: if `y` is more than 0, the rate becomes `min( 100, max( 1, floor( rate × target ÷ y ) ) )`; otherwise it stays.

`Jobs\Daily` then tidies, in this order. A run that reaches a limit below starts itself again at once (CORE C5's batches) and picks up where it stopped, until all four steps are done; "when `Daily` finishes" below means that moment. The rate rule runs once a day, however many runs the tidying takes.
1. **Fold.** For each day before today with more than 1,000 page keys (filter `perfvitals_max_pages_per_day`): rank the day's keys by `views` summed over devices, highest first, ties by page key in ascending order. The key `other` is neither counted nor ranked, so a second run on a folded day changes nothing. Every row of a key ranked after 1,000 is added, counter by counter, to the row (that day, `other`, the row's own template, the row's device) and then deleted; 500 rows or 20 seconds a run. The totals for the day, the template and the site do not change.
2. **Retention.** Rows more than 90 days older than today are deleted (filter `perfvitals_keep_days`, 56 at least), 1,000 a run.
3. **Row cap.** While the table holds more than 200,000 rows (filter `perfvitals_max_rows`), the rows of its oldest day are deleted, 1,000 a run, and the status header says so (F8).
4. **The change log's own sweep and trim** (F5).

Switching measuring off removes `PauseCheck`'s schedule and leaves the rate and the data as they are. `PauseCheck` writes to the event log only when it pauses measuring or fails, so its 96 runs a day don't fill the log; `Daily` writes one entry when it finishes (the new rate, rows folded and deleted, changes found). No job overlaps itself (CORE C5's lock per job); `PauseCheck` may run at the same moment as the others, since it only reads a sum and writes one option. No job is started from the screen, so there is nothing to cancel. Out of scope: a rate setting on the screen; adjusting within the day other than the pause.

- [ ] Given a rate of 100, a target of 5,000 and today's rows summing to 10,400 views, when `PauseCheck` runs, then `perfvitals_paused_day` is today, a front-end page carries no tag, a valid message stores nothing, and the status header is amber with the F8 text.
- [ ] Given that state, when the date changes and `Daily` runs, then the rate is floor(100 × 5,000 ÷ 10,400) = 48, and a front-end page's tag has `"r":48`.
- [ ] Given a rate of 48 and 1,200 views yesterday, then the rate becomes min(100, floor(48 × 5,000 ÷ 1,200)) = 100. Given 0 views yesterday, then the rate does not change. Given a rate of 1 and 900,000 views yesterday, then the rate stays 1.
- [ ] Given yesterday has 1,003 page keys, each with one `phone` row, every key has 5 views or more except three: two of template `single:post` (4 and 3 views) and one of `single:page` (2 views), when `Daily` finishes, then those three rows are gone, the row (yesterday, `other`, `single:post`, `phone`) has `views` 7, the row (yesterday, `other`, `single:page`, `phone`) has `views` 2, and yesterday's total is unchanged.
- [ ] Given exactly 1,000 page keys on a day, then nothing is folded.
- [ ] Given rows dated 91 days and 90 days before today, when `Daily` finishes, then the first is gone and the second remains.
- [ ] Given `perfvitals_max_rows` filtered to 100 and 150 rows spread over three days of 50, when `Daily` finishes, then the oldest day's 50 rows are gone, 100 remain, and the status header is amber with the F8 text.
- [ ] Given measuring is on and nothing to do, then a `PauseCheck` run makes 2 queries of ours or fewer, and a `Daily` run 10 or fewer.

**F4 The figures: site, templates, pages.** Code: `Stats` (reads through `Store`, uses `Buckets`), and the Overview, Templates and Pages tabs of `Admin\Screen`. Two filters sit above all three tabs: **Window** (7 days, 28 days; 28 at first) and **Device** (All devices, Phones, Desktop; All at first, which sums both). The Device filter also sits above the Changes tab and applies to its comparisons, and it applies to the Overview's timeline; the Window filter applies to neither (F6 has its own ranges).

For a *scope* (the site, a template or a page key), a window and a device, `Stats` gives, per metric: the sample count `n`, the p75, the rating and the shares (F2), and the same for the previous window. The *flag* for a metric is the first matching line:

| Flag | Shown | When |
| --- | --- | --- |
| `unknown` | "—" | either window has fewer than 20 samples of the metric |
| `worse` | "Got worse" | the rating is worse than in the previous window (Good → Needs improvement or Poor; Needs improvement → Poor) |
| `better` | "Improved" | the rating is better than in the previous window |
| `none` | no label | the rating is the same |

Whatever the flag, both figures are shown ("2.1 s → 3.2 s") when both exist. The *overall rating* of a scope is the worst rating among its metrics that have a p75; with none, it is `none`, shown as "Not enough visits yet".

- **Overview tab.** The switch (F8). Then one card per metric for the site: p75 with its rating in words and colour, "from n measured visits", a bar of the three shares, the previous figure and the flag. A metric without 20 samples shows the Must never 7 text. Below: "Measuring r% of visits" and the timeline (F6).
- **Templates tab.** One row per template that has a sample in the window: template (as F1 shows it), measured visits (the sum of `views`), LCP, INP, CLS (each as on a card, in short form), and the flags. Order: overall rating, Poor first, then Needs improvement, Good, none; then visits, highest first; then the template's slug, ascending. Each row links to the Pages tab filtered to that template.
- **Pages tab.** A row is a page key with its template. The tab holds the 1,000 rows with the most `views` in the window (ties by page key, then template, ascending), 50 a page; `other` rows are ordinary rows, one per template, ranked by their views like any page. The template filter applies before the 1,000 are picked; the rating filter and the order apply to those 1,000. Columns as the Templates tab, with a first column that names the page and links to it: the title and permalink for `post:`, the name and link for `term:`, the archive link for `archive:`, the home URL for `home`, the author's display name and link for `author:`; "Date archives" and "Search results" without a link; "Other pages (<template>)" for `other`; "(deleted) <page key>" when the post, term or user no longer exists; and "(unpublished) <title>" when the post exists but is no longer publicly viewable (a draft, private or in the trash). Deleted and unpublished rows have no link and no row actions, so their address is never sent to Google. Filters: template; overall rating (Poor, Needs improvement, Good, Not enough visits). Order: as the Templates tab (the default), or most visited first; ties in either by page key, then template, ascending. Row actions: View page; Test in PageSpeed Insights (a link to Google's tool for that URL, opened in a new tab; the site itself sends nothing); Ask Google about this page (F7, when connected). The last two are offered only for rows that have a link.

Empty states, on the Overview, Templates and Pages tabs. Measuring off and the measurements table empty: "Nothing is measured yet. Switch on measuring and this screen fills in from your visitors' own browsers. It adds one small script (under 4 KB) to your public pages. It sets no cookie and keeps nothing that identifies a visitor, and the measurements stay in this site's database." with the switch on the Overview, and with a link to the Overview on the other two tabs. Measuring on and the table empty: "Waiting for the first visits. Visits by logged-in staff aren't measured. If you use a page cache, clear it once so your pages carry the tag." Measuring off and the table not empty: the figures stay, under the line "Measuring is off." The table not empty, but no row matches the chosen window, device and filters: the Templates and Pages lists show one row, "Nothing was measured for this period, device and filter.", and the Overview's cards show the Must never 7 text.

Out of scope: searching pages by title; a custom date range; a chart per page.

- [ ] Given scenario `site-20` (the only rows, all in the 28-day window: LCP 10 in `l3`, 6 in `l4`, 4 in `l5`; no INP; 25 CLS all in `c0`), then the Overview shows LCP "2.4 s" Good "from 20 measured visits", INP "Not enough visits yet (0 of 20)", and CLS "0.01" Good. (CLS: `t` = 18.75, bucket 0, 0 + 0.01 × 18.75 ÷ 25 = 0.0075, shown as "0.01".)
- [ ] Given scenario `flag-worse` (one template: 70 LCP samples in `l3` in the previous window, p75 1,875, Good; 70 in `l6` in this one, p75 3,375, Needs improvement), then its row shows "1.9 s → 3.4 s" and "Got worse". Given scenario `flag-thin` (the same with 19 samples in this window), then it shows "—".
- [ ] Given scenario `flag-same` (one template: 20 LCP samples in `l7` and 20 in `l8` in the previous window, p75 4,000 + 1,000 × 10 ÷ 20 = 4,500, Poor; 20 in `l9` and 20 in `l10` in this one, p75 6,000 + 2,000 × 10 ÷ 20 = 7,000, Poor), then the row shows "4.5 s → 7.0 s" and no label.
- [ ] Given scenario `order` (three templates rated Poor with 40 visits, Poor with 90 and Good with 500), then the order is Poor 90, Poor 40, Good 500.
- [ ] Given scenario `pages-1200` (1,200 page keys with samples in the window, 200 of them of template `single:page`), then the Pages tab has 20 pages of 50, holding the 1,000 rows with the most views; filtered to `single:page`, it has those 200 rows on 4 pages.
- [ ] Given a page key `post:77` whose post was deleted, then its row reads "(deleted) post:77" and has no row actions.
- [ ] Given Device is Phones, then only `phone` rows are counted on all three tabs.
- [ ] Each of the four empty states shows its text: for the fourth, given rows that are all 10 days old and a Window of 7 days, then the Pages list shows the one "Nothing was measured…" row.
- [ ] Given a measured post moved to draft, then its row reads "(unpublished) <title>" and has no link and no row actions.
- [ ] Given two rows with equal views at the 1,000th place, then the one whose page key sorts first is in the list, here and in `wp performant-vitals list`.

**F5 The change log.** Code: `Changes\Recorder` (the hooks and the versions snapshot), `Changes\Log` (the table: read, add and delete notes, trim). Recorded from activation, whether measuring is on or not, without any HTTP request. The *snapshot* is the option `perfvitals_versions`: WordPress's version, each active plugin's file, display name and version (network-active plugins included), and the active theme's and its parent's stylesheet, display name and version. The names are kept so that a row for a plugin or theme that has since been deleted can still name it; without a name the file or stylesheet is shown. It is taken on activation when none is stored; a snapshot kept through a deactivation is left as it is, so the next comparison sees what changed meanwhile.

| `kind` | Recorded when | Hook | `subject`, `slug`, `name` | `from_text` → `to_text` |
| --- | --- | --- | --- | --- |
| `updated` | the version of WordPress, an active plugin or the active theme (or its parent) differs from the snapshot | `upgrader_process_complete` | `core` / `plugin` / `theme`; `wordpress`, the plugin file (`akismet/akismet.php`) or the stylesheet; the display name | old version → new version |
| `activated` | a plugin is activated | `activated_plugin` | `plugin`, its file, its name | empty → its version |
| `deactivated` | a plugin is deactivated | `deactivated_plugin` | `plugin`, its file, its name | its version → empty |
| `switched` | the theme is switched | `switch_theme` | `theme`, the new stylesheet, the new theme's name | the old theme's name → the new theme's version |
| `note` | the owner adds a note | the form on the Changes tab | `note`, empty, the note's text | empty |

**The comparison.** `Changes\Recorder` builds the current versions (clearing WordPress's plugin and theme caches first) and sets them against the snapshot: a version that differs is `updated`; a plugin in the current list and not in the snapshot is `activated`; a plugin in the snapshot and not in the current list is `deactivated`; a different active stylesheet is `switched`. It writes one row per difference and saves the current versions as the new snapshot, so the same change is never written twice. An update to an inactive plugin or theme writes nothing, since it is in neither list. This plugin's own activation and deactivation write no row (its own file is ignored when it appears in or leaves the list); its own update is recorded like any other.

**The hooks only take notes.** None of the four hooks runs the comparison itself, because the plugin must not depend on whether WordPress has already saved the change at the moment it fires the hook (and a request that updates WordPress is still running the old version). Each hook appends a *note* to `perfvitals_state`: the subject (`core`, `plugin` or `theme`), its slug as in the table, and the time; one note per plugin or theme named in the hook's arguments; 200 notes at most, the oldest dropped. It then starts the one-off job `Jobs\Record`, unless one is already waiting. `Jobs\Record` runs in a later request, through the job runner, and runs the comparison there. A difference with a matching note (the same subject and slug) gets `found` 0 and the note's time. Any other difference gets `found` 1. The notes are then cleared. A comparison that finds no snapshot stores the current versions as the snapshot and writes no row. **The daily sweep**: step 4 of `Jobs\Daily` starts `Jobs\Record` just as a hook does, without adding a note. So the comparison is only ever run by that one job, under CORE C5's lock, and never twice at once. The sweep catches what no hook saw: files replaced by hand or by a deploy, a network-wide update made from another site, an update of this plugin itself (WordPress runs the old code during it), and anything changed while the plugin was deactivated. A `found` 1 row carries the time of the comparison and reads "found on <date>; the exact time isn't known". `day` is the site-time day of `happened`.

A note has a date (today by default; not in the future; not more than 90 days back) and 1 to 200 characters of text. Notes can be deleted from the tab; other rows cannot be edited or deleted. The table keeps 2,000 rows at most and nothing older than 400 days; `Jobs\Daily` deletes the oldest beyond either limit. No user is stored with a row.

The Changes tab lists change days, newest first, 20 a page; under each day its rows ("WooCommerce updated 9.1.0 → 9.2.0", "Elementor activated (3.2.1)", "Theme switched: Twenty Twenty-Four → Astra (4.6.0)", "WordPress updated 6.8.1 → 6.8.2", "Note: moved to the new host") and its comparison (F6). Empty state: "No changes recorded yet. Updates, activations, deactivations and theme switches are listed here from <date> on.", where the date is the day the plugin was set up on this site (kept in `perfvitals_state`). Out of scope: must-use plugins and drop-ins; settings changes inside other plugins; who made the change.

- [ ] Given the active plugin `akismet/akismet.php` at 5.3 in the snapshot, when it is updated to 5.4 through WordPress's updater and `Jobs\Record` has run, then exactly one row exists: `updated`, `plugin`, `akismet/akismet.php`, its name, 5.3 → 5.4, `found` 0; and the snapshot says 5.4.
- [ ] Given an inactive plugin is updated, then no row is written.
- [ ] Given three active plugins updated in one bulk request, when `Jobs\Record` has run, then three rows exist with `found` 0 and one `day`, and exactly one `Jobs\Record` run was started.
- [ ] Given an active plugin's version header changes from 2.0 to 2.1 with no hook fired, when `Jobs\Daily` and the `Jobs\Record` it starts have run, then one `updated` row exists with `found` 1; when they run again, no second row.
- [ ] Given a plugin is activated, later deactivated, and the theme switched, with `Jobs\Record` run after each, then one row of each kind exists with the fields of the table and `found` 0.
- [ ] Given two plugins deactivated in one bulk request, when `Jobs\Record` has run, then exactly two `deactivated` rows exist and no `activated` row.
- [ ] Given a plugin activated and deactivated again before `Jobs\Record` runs, then no row is written and the notes are cleared.
- [ ] Given a deactivated plugin is then deleted, and only the daily sweep sees it, then the `deactivated` row carries the plugin's name from the snapshot and `found` 1.
- [ ] Given a note of 201 characters, or dated tomorrow, or dated 91 days ago, then it is refused (400) and nothing is stored; given "moved host" dated yesterday, then a `note` row exists on yesterday's `day`.
- [ ] Given 2,001 rows, when `Jobs\Daily` finishes, then 2,000 remain and the oldest is gone.
- [ ] None of the above makes an HTTP request.

**F6 Before and after.** Code: `Compare` (uses `Stats`), `Admin\Timeline`. For a change day `D`, *before* is the 7 days `D−7` to `D−1` and *after* is `D+1` to `D+7`, or to today if that comes first; `D` itself is left out. For the site and the Device filter in force, `Compare` gets each metric's p75 for both ranges and its flag by the F4 table (before in place of the previous window). The day's *result* is the first matching line:

| Result | Shown | When |
| --- | --- | --- |
| `too-soon` | "Too soon to compare" | `D` is today |
| `no-data` | "Not enough visits to compare (before: b, after: a; 20 are needed)", where b is the largest sample count of any metric in the before range and a is the largest of any metric in the after range (not necessarily the same metric) | no metric has 20 samples in both ranges |
| `worse` | "Worse after", then each flagged metric: "LCP 1.9 s → 3.4 s" | at least one metric's flag is `worse` |
| `better` | "Better after", with the figures | at least one is `better` and none is `worse` |
| `steady` | "No change in rating", with the figures | otherwise |

Under every result but `too-soon`, which shows nothing more: "Measured in the 7 days before and the k days after." (k is 1 to 7), and "This shows what happened after the change, not what was behind it." When another change day lies between `D−7` and `D+7`: "Other changes in these two weeks: <dates>." A "By template" disclosure lists each template that has a `worse` or `better` flag for the same two ranges, with its figures; templates with only `unknown` or `none` are left out, and with none to list it reads "No template changed rating."

`Admin\Timeline` draws the Overview's timeline on the server as inline SVG, one small chart per metric, no library: across, the last 90 days; the line joins, for each day, the site's p75 over the 7 days ending that day, drawn only where that range has 20 samples; two horizontal lines mark the thresholds; a vertical mark stands on each change day, with the day's changes as its `<title>`. Each chart has `role="img"` and a label that says the latest figure and the number of change days, and a link to the Changes tab, which holds the same information as a list.

Out of scope: comparing two dates of the owner's choice; statistical tests.

- [ ] Given scenario `change-worse` (one change day 10 days ago, with 10 LCP samples a day in `l3` on each of the 7 days before and 10 a day in `l6` on each of the 7 days after, all on template `single:post`), then the result is `worse`: "Worse after: LCP 1.9 s → 3.4 s" (1,500 + 500 × 52.5 ÷ 70 = 1,875; 3,000 + 500 × 52.5 ÷ 70 = 3,375), with "Measured in the 7 days before and the 7 days after."
- [ ] Given scenario `change-recent` (the same samples, the change day 3 days ago), then after is the 3 days since, and the text says "the 3 days after".
- [ ] Given scenario `change-thin` (LCP: 70 samples before and 5 after; CLS: 10 before and 19 after), then the result is `no-data`: "Not enough visits to compare (before: 70, after: 19; 20 are needed)".
- [ ] Given a change today, then `too-soon`.
- [ ] Given scenario `change-pair` (change days 10 and 8 days ago), then each names the other's date.
- [ ] Given scenario `change-worse`, then "By template" lists "Post: LCP 1.9 s → 3.4 s, got worse" and no other template.
- [ ] Given scenario `change-worse`, then the Overview has three SVG charts, each with exactly one change-day mark, and the page loads no script or stylesheet for them.
- [ ] No string in the plugin's PHP, JavaScript or readme matches `/caused|because of|culprit|blame|responsible|slowed by/i`.

**F7 Google's figures.** Code: `Crux\Client` (the two calls), `Crux\Saved` (the key and the two saved results), the Google tab (`Admin\GoogleTab`, shown by `Admin\Screen`). Optional, and off until the owner saves a key. The tab explains, in numbered steps with the exact names of Google's screens (§15.5), how to create a free API key in the owner's own Google Cloud project with the Chrome UX Report API switched on, and says what will be sent: the key, and this site's address or one page's URL. It also says two things that keep the figures honest: Google counts Chrome users only and needs enough of them, so a small site may have no data; and Google's figures cover everything on `<origin>`, which is the scheme and host (and port) of the home URL, not only this WordPress site when it lives in a subdirectory.

There are two states: *no key* and *connected*. All calls are `POST` to `https://chromeuxreport.googleapis.com/v1/records:<method>?key=<key>` with a JSON body, through CORE C7 (8-second timeout, C7's retries set to 0; C7 logs the host, the status and the time, never the address with the key). They are made inside the owner's request, three at most.

**Save key.** The key field is shown only in the state *no key*; to replace a key the owner presses Disconnect first, and `POST /google/key` answers 409 while *connected*. No part of a saved key is ever shown: the tab says only that a key is saved. The key must be 20 to 200 characters of letters, digits, `-` and `_`; otherwise it is refused without a call. Then one `queryRecord` call with `{"origin":"<origin>","metrics":["largest_contentful_paint","interaction_to_next_paint","cumulative_layout_shift"]}`:

| Google's answer | What happens |
| --- | --- |
| 200 | the key is stored (option `perfvitals_crux_key`, autoload off); state *connected*; Refresh runs at once. The key stays stored whatever Refresh's two calls answer |
| 404 with status `NOT_FOUND` | the key is stored and the state is *connected*: Google answered, so the key works. Message: "Google has no figures for <origin>: not enough Chrome visitors. Your own measurements don't need Google." No Refresh call is made; both form factors are saved as empty, as a 404 on Refresh would |
| 400, 401 or 403 | nothing stored. "Google refused this key: <Google's message>", and the fix: copy the whole key; switch on the Chrome UX Report API in that project; if the key is restricted, allow this server |
| 429 | nothing stored. "Google's limit for this key is used up for the moment. Try again in a minute." |
| 5xx, a timeout, a connection error, anything else | nothing stored. "Could not reach Google: <error or code>" |

**Refresh** ("Refresh Google's figures"; *connected* only). Two `queryHistoryRecord` calls for the origin and the same three metrics, with `formFactor` `PHONE` and then `DESKTOP`. Google returns 25 weekly periods by default, each covering 28 days. For each form factor `Crux\Saved` keeps, in the option `perfvitals_crux_origin`: every period's last date, the three p75 series (a period Google has no data for is `null`), the latest period's three shares, and the time fetched.

| Google's answer | That form factor | Then |
| --- | --- | --- |
| 200 | saved and shown | next call |
| 404 `NOT_FOUND` | saved as empty: "Google has no figures for this site on phones" (or "on desktop") | next call |
| 400, 401 or 403 | unchanged | stop; status header red (F8) |
| 429 | unchanged, and so is the one not yet asked; the route reports both as `failed` | stop; status header amber (F8) |
| 5xx, a timeout, a connection error, anything else | unchanged; "Could not reach Google: <error or code>" | next call |

**Ask Google about this page** (a Pages row action; *connected* only). Two `queryRecord` calls with `{"url":"<the row's link>","formFactor":…,"metrics":[…]}`, `PHONE` then `DESKTOP`, answered as in the Refresh table. The result is kept in the option `perfvitals_crux_pages` under the page key: the three p75s per form factor, the period's last date and the time fetched; 50 page keys at most, and the one fetched longest ago is dropped for a 51st. The row then shows, under our own figures: "Google, 28 days to <date>: phones LCP 2.6 s, INP 210 ms, CLS 0.05; desktop no figures". Google's p75s get the same ratings and formats as ours (F2).

The Google tab shows, per form factor: the latest period's three p75s with ratings and shares, the period's dates, and a table of the saved periods, newest first (period end, LCP, INP, CLS, and the change days that fall in that period's last 7 days). A form factor that has never been saved (its calls have only failed so far) shows "No figures saved yet." on the tab, and "phones not fetched" or "desktop not fetched" in a page row's Google line. A form factor saved as empty shows its "no figures" line of the Refresh table; when both are empty the tab shows the save message's "Google has no figures for <origin>…" line instead. While *connected* with nothing saved yet (a first Refresh whose two calls both failed), the tab reads "Connected. No figures saved yet." with the text for Google's last answer and the Refresh button. A line says why the two sources differ: "Google counts Chrome users over 28 days. This site counts every browser that can report a figure." **Disconnect** deletes the key and both saved results. Out of scope: refreshing on a schedule; every page; PageSpeed Insights' API.

- [ ] Given the lab answers 200 to everything, when a key is saved, then the tab shows "Connected", exactly 3 calls were made (one `queryRecord`, two `queryHistoryRecord`), all to `chromeuxreport.googleapis.com`, and the key appears in no HTML, REST answer, log entry or diagnostics block.
- [ ] Given the lab answers 404 `NOT_FOUND` on save, then the key is stored, exactly 1 call was made, and the tab shows the "no figures" message then and after a reload.
- [ ] Given a Refresh whose two calls both answer 500 on a site with nothing saved, then the tab reads "Connected. No figures saved yet." with "Could not reach Google: 500" and the Refresh button.
- [ ] Given the lab answers 403 on save, then nothing is stored and the message carries Google's own message.
- [ ] Given a key of 10 characters, then it is refused and no call is made.
- [ ] Given a saved history of 25 periods whose first 5 p75s are `null`, then the table has 25 rows and those 5 read "no figures".
- [ ] Given Refresh and a 429 on the first call, then exactly 1 call is made, the saved figures are unchanged and the status header is amber.
- [ ] Given "Ask Google about this page" on `post:123`, then exactly 2 calls are made whose bodies carry the post's permalink as `url`, and the row shows Google's line; given 50 saved pages and a 51st, then 50 remain and the one fetched longest ago is gone.
- [ ] Every request body holds only `origin` or `url`, `formFactor` and `metrics`; the key is only in the query string.
- [ ] Given a first Refresh where phones answer 500 and desktop 200, then the tab shows "No figures saved yet." for phones and figures for desktop.
- [ ] Given *connected*, then the tab has no key field and shows no part of the key, and `POST /google/key` answers 409.
- [ ] Given the lab answers 200 to the check and 429 to the first history call, then the key is stored, the route answers 200 with both form factors `failed`, and the status header is amber.
- [ ] Given Disconnect, then the three options are gone and Refresh answers 409.

**F8 Screen, switch, status, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Rest`, `Status`, `Cli`. Tools → Core Web Vitals, one screen with five tabs (Overview, Pages, Templates, Changes, Google), rendered by the server.

- **The switch** "Measure real visitors", at the top of the Overview, with F4's "Nothing is measured yet…" text beside it while it is off and the measurements table is empty (with data, the line "Measuring is off." stands there instead). Switching it on sets `perfvitals_measuring`, records the time, and schedules `Jobs\PauseCheck`. The screen's own script then runs **Test**: it posts `{"test":1}` to the collect address from the owner's browser, without cookies (`credentials: 'omit'`), and reports the outcome to `POST /measuring/test-result`. A 200 shows "The measurement address answers." Anything else shows "Visitors' browsers can't reach the measurement address (<code or error>)" and the fix below, and measuring stays on. A Test button repeats it at any time.
- **Status header** (`Status`): the first matching line, top to bottom.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | a table could not be created | "The plugin's tables could not be created: <database error>" | creation succeeds (tried again on each visit to the screen) |
| red | *connected*, and Google's last answer was 400, 401 or 403 | "Google no longer accepts the key." Fix: the three checks of F7 | a Google call succeeds, or Disconnect |
| amber | measuring is on and the last Test failed | "Visitors' browsers can't reach the measurement address (<code or error>)." Fix: "A security plugin or firewall may be blocking the REST API for logged-out visitors. Allow POST requests to <address>." | a Test succeeds, or measuring is switched off |
| amber | measuring is paused today | "Measuring is paused until midnight: this site had more visits today than the plugin measures in a day. The share of visits measured lowers itself tomorrow." | midnight |
| amber | measuring has been on for 24 hours or more and today's and yesterday's rows hold no sample | "No visit has been measured since <date>." (the latest `day` in the measurements table, or the day measuring was switched on when the table is empty). Fix: "Open a public page logged out and look for `perfvitals-config` in its source. If it isn't there, clear your page cache. Then press Test." | a sample is stored |
| amber | the last `Jobs\Daily` run deleted rows under the row cap | "Older measurements were removed early to stay under <cap> rows." Fix: raise the cap with the `perfvitals_max_rows` filter | a run deletes none |
| amber | *connected*, and Google's last answer was 429, a 5xx or no answer | F7's text | a Google call succeeds, 24 hours pass, or Disconnect |
| amber | the last run of `PauseCheck`, `Daily` or `Record` failed | "A background task failed (<job>): <error>." Fix: "It is tried again by itself. If this line stays, press Copy diagnostics and ask for support." | that job's next run succeeds |
| amber | `Daily` last finished more than 48 hours ago, or has never finished 48 hours after set-up | "The daily tidy-up hasn't run since <date>." Fix: "Check that scheduled tasks run on this site: Tools → Site Health." | `Daily` finishes |
| green | measuring is on | "Measuring r% of visits. n measured in the last 28 days." | — |
| grey | otherwise | "Measuring is off." | — |

- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: measuring on or off, the rate, paused or not, the number of rows and of samples in the last 28 days, the last Test's result, the number of changes, Google connected or not and its last status code (never the key). The log lines C8 includes carry the time, kind, code and result only.

WP-CLI:
- `wp performant-vitals status`: the diagnostics values above, as a table.
- `wp performant-vitals measuring <on|off>`: the switch, without the browser Test.
- `wp performant-vitals list [--by=<page|template>] [--days=<7|28>] [--device=<all|phone|desktop>] [--format=<table|json|csv>]` (defaults: `page`, 28, `all`, `table`); columns: `key`, `template`, `url`, `visits`, `lcp_p75`, `lcp_rating`, `lcp_flag`, `inp_p75`, `inp_rating`, `inp_flag`, `cls_p75`, `cls_rating`, `cls_flag`. With `--by=template`, `key` is the template and `url` is empty. In every format the figures are plain numbers: `lcp_p75` and `inp_p75` in whole milliseconds, `cls_p75` to three decimals; a p75 in the open bucket is that bucket's lower edge (8000, 2000 or 1). Ratings are `good`, `needs-improvement`, `poor` or `none`; flags are the F4 slugs. A figure without 20 samples is empty, its rating `none` and its flag `unknown`. For pages, the same 1,000 rows as the Pages tab with no filter, in its default order.
- `wp performant-vitals changes [--days=<n>] [--format=<table|json|csv>]` (default 90); columns: `happened`, `day`, `kind`, `subject`, `slug`, `name`, `from`, `to`, `found`, `result` (the F6 result of that change day, for all devices).
- `wp performant-vitals google refresh`: F7's Refresh (a person at the shell counts as the owner for Must never 5).
- `wp performant-vitals cleanup --network`: removes the plugin's data from every site of a network, 100 sites at a time (§14).
- Exit codes: 0 when the command finished; 1 when a table is missing, when the network's data was removed with `cleanup` (§14; every command but `cleanup`), when `google refresh` has no key, or when any Google call it made did not answer 200 or 404; 2 for a wrong argument.

- [ ] Given a subscriber or a logged-out request, then the screen and every route except `POST /collect` answer 403 or 401.
- [ ] Given the owner switches measuring on and the lab's collect address answers 200, then `perfvitals_measuring` is `1`, `PauseCheck` is scheduled, and "The measurement address answers." shows; given it answers 403, then measuring is still on and the status header is amber with the code.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given scenario `large` (§10), then each tab renders within §10's budget.
- [ ] Given `wp performant-vitals list --by=template --format=csv`, then the output is valid CSV with the 19 columns and one line per template that has a sample in the window.
- [ ] Given `wp performant-vitals google refresh` with no key, then the exit code is 1; given `--days=5` on `list`, then 2.

### Version 0.2

The three flows below are **v0.2** (SPEC §7). Nothing in F1 to F8 changes. v0.2 is done when every v0.2 box below is ticked and every v0.1 box still is. No v0.2 flow adds a table or a column, makes an outside request, or stores anything about a visitor, so §14's upgrade needs no migration. The new capability checks use the same `manage_options` (filter `perfvitals_capability`). Words are those of §8.

**F9 A chart per page (v0.2).** Code: `Admin\PageChart` (new), `Store` (one new read: a page key's rows for the last 90 days), `Admin\Timeline` (draws the chart, as F6 does), and a row action of `Admin\Report`. Each row of the Pages tab gets a row action **Chart**, shown for every row, deleted and unpublished ones included, since nothing about the page is sent anywhere. It opens the Pages tab with `chart=<page key>&template=<template>` (the template tells `other` rows apart): a page with the page's name as F4 gives it, a link back to the list, the Device filter of F4 (the Window filter does not apply), and one small SVG chart per metric, drawn exactly as F6's Overview timeline is: across, the last 90 days; the line joins, for each day, the page's p75 over the 7 days ending that day, only where that range holds 20 samples of the metric (Must never 7); two lines mark the thresholds; a vertical mark stands on each change day of the site, with the day's changes as its `<title>`. Above the charts: "Changes marked here are the site's, not only this page's." Each chart has `role="img"` and a label with the latest figure (or "no figure") and the number of change days. It loads no script and no stylesheet of its own, and makes no request.

Empty and error states. A page key that does not match F2's pattern, or has no row in the last 90 days: "Nothing was measured for this page in the last 90 days." with the link back, and no chart. A page with rows but where no 7-day range reaches 20 samples of a metric: that metric's chart reads "Not enough visits yet (n of 20)", n being the largest 7-day count in the 90 days, and has no line. A missing table: the status header's red line (F8) and no chart. A subscriber or logged-out visitor: 403, as every screen. The page is read-only: no route, no action, nothing stored.

Out of scope: a custom date range; comparing two pages; a chart per template.

- [ ] Given scenario `page-chart` (page key `post:5`, template `single:post`, device `desktop`, 90 days with 10 LCP samples a day, all in `l3`, and no INP or CLS), then the chart for LCP has 89 points (the first day's 7-day range holds 10 samples, so it has no point) and its label says "1.9 s"; the INP and CLS charts read "Not enough visits yet (0 of 20)".
- [ ] Given scenario `page-chart` and one change day 30 days ago, then each chart has exactly one change-day mark, and the page loads no script or stylesheet for them.
- [ ] Given Device is Phones and the scenario's rows are all `desktop`, then every chart reads "Not enough visits yet (0 of 20)" and the empty-state line does not show (the page has rows in the last 90 days).
- [ ] Given `chart=post:999` with no rows, or `chart=Bad Key`, then the page reads "Nothing was measured for this page in the last 90 days." and has no chart.
- [ ] Given a page key whose post was deleted, then the chart page opens and its name reads "(deleted) post:5".
- [ ] Given scenario `page-chart`, then showing the chart page costs 10 queries of ours or fewer (§10).
- [ ] Given a subscriber, then the chart address answers 403.

**F10 Download CSV (v0.2).** Code: `Admin\Export` (new), reached from the Pages and Templates tabs of `Admin\Report`. A button **Download CSV** sits above each of the two tables. It is a link to `admin-post.php?action=perfvitals_export` with the arguments `by` (`page` or `template`), `days` (7 or 28), `device` (`all`, `phone` or `desktop`) and a nonce; they are the tab's own, taken from the Window and Device filters in force. The handler checks the capability and the nonce, builds the rows through `Stats`, and sends a file at once: `Content-Type: text/csv; charset=utf-8`, `Content-Disposition: attachment; filename="core-web-vitals-<by>-<days>d-<site date>.csv"`, and `Cache-Control: no-store`. The file has the header line and the 19 columns of `wp performant-vitals list` (the 13 of v0.2, then TTFB and FCP: `ttfb_p75`, `ttfb_rating`, `ttfb_flag`, `fcp_p75`, `fcp_rating`, `fcp_flag`), with the same rules for the figures (plain numbers, ratings and flags as slugs, an empty figure under 20 samples); for pages, the same 1,000 rows in the default order, whatever the tab's template filter, rating filter and order. The rows are never more than 1,000 and are built in the one request: no job, no stored file, nothing written. A text cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return gets a leading apostrophe, so that a spreadsheet does not read it as a formula.

Empty and error states. The button is shown only when the tab lists at least one row; a hand-made request for a period with none answers with the header line only. A bad argument (`by`, `days` or `device` outside its list): 400 with "That export isn't available." and no file. A missing or wrong nonce: 403, as every action. A subscriber or logged-out visitor: 403. A missing table: the status header's red line (F8), and the request answers 500 with "The plugin's tables could not be created." No part of the Google key, the secret or the change log is in the file.

Out of scope: exporting the change log; a file of every row of the table; scheduled or emailed exports; Google's figures.

- [ ] Given scenario `flag-worse`, when the Templates tab's button is used, then the file has the header and one line; its `lcp_p75` is 3375, `lcp_rating` `needs-improvement`, `lcp_flag` `worse`, and `inp_flag` and `cls_flag` `unknown`.
- [ ] Given scenario `pages-1200`, then the Pages file has 1,000 lines besides the header, even when the tab is filtered to `single:page`, and its lines equal the output of `wp performant-vitals list --format=csv` for the same days and device.
- [ ] Given Device is Phones and Window is 7 days, then the file's name carries `7d` and only `phone` rows are counted.
- [ ] Given a page key `-x` in a `key` cell, then the cell reads `'-x`.
- [ ] Given `by=widgets`, then the answer is 400 and no file; given no nonce, 403; given a subscriber, 403.
- [ ] Given scenario `site-20` with measuring off and the tables empty (§4's empty state), then the tabs show no button.
- [ ] Given a download, then the request makes no outbound request and the file holds no key or secret.

**F11 Wait for consent (v0.2).** Code: `Front\Tag`, `assets/src/vitals.js`, `Admin\Overview`, `Rest` (`POST /settings`). The plugin does not read any consent tool, cookie or setting of another plugin (Must never 3), and names none. Instead the owner chooses, on the Overview under the switch, **Wait for the visitor's consent before sending** (the option `perfvitals_wait_consent`, `0` or `1`, off at first; shown with a short text: "Turn this on if your site asks visitors before measuring them. Your consent tool, or a line of code in your theme, must then set `window.perfvitalsConsent = true` on each page whose visitor agreed. Pages where it is not set send nothing, so the figures here count only visitors who agreed."). The option changes nothing while measuring is off.

When on, `Front\Tag` adds `"w":1` to the config tag (F1 changes only by that key; every other condition is as F1's). In `vitals.js`, step 5 of F1 gains one condition: at the moment of sending, the message is sent only if `window.perfvitalsConsent === true`; otherwise nothing is sent and the script stops for that page view. It is read at that moment, so a consent tool may set it at any time before the page is hidden, and may set it to anything else (or delete it) to withdraw consent. The script adds no listener and no stored state: it reads one property of `window`, writes nothing to the browser, and forgets consent when the page closes, so the consent tool sets it again on every page. With `w` absent the script behaves as in F1. The tag can carry `w` for a while after the option is switched off, on pages kept by a page cache; those pages still wait. The Test of F8 is unaffected: it posts `{"test":1}` from the owner's browser and needs no consent.

Empty and error states. While the option is on and today's and yesterday's rows hold no sample and measuring has been on for 24 hours: a line under the checkbox, "Nothing has been measured since you switched on Wait for consent. Check that your consent tool sets `window.perfvitalsConsent = true`." (the status header of F8 is unchanged, and its own "No visit has been measured" line still applies). `POST /settings` with `wait_consent` outside `0` or `1`: 400 `perfvitals_bad_request`; a subscriber or logged-out visitor: 403.

Out of scope: naming, detecting or reading any consent tool; storing a visitor's choice; measuring part of the data before consent.

- [ ] Given the option is off (the default), then the config tag has no `w`, and a page view sends one message as in F1.
- [ ] Given the option is on, then the config tag has `"w":1`, is 300 bytes or fewer on the test site, and the page's HTML differs from the option-off page by those six bytes only.
- [ ] Given `w` is 1 and `window.perfvitalsConsent` is never set, when the page is hidden, then no POST is made; given it is set to `true` before the hide, exactly one POST is made.
- [ ] Given `window.perfvitalsConsent` is `true` and then set to `false` before the hide, then no POST is made.
- [ ] Given `w` is 1 and consent is given, then `document.cookie`, `localStorage` and `sessionStorage` are the same before and after, and the message holds only the keys `k`, `t`, `s`, `d`, `l`, `i`, `c`.
- [ ] Given measuring has been on for 24 hours with the option on and no sample, then the line under the checkbox shows; given a sample stored, then it does not.
- [ ] Given `POST /settings` with `wait_consent` `2`, then 400; given a subscriber, 403.
- [ ] Given the option is on and the F8 Test is run, then it still reports "The measurement address answers."

### Version 0.3

The four flows below are **v0.3** (SPEC §7, decided on issue #188). F1 to F11 do not change except where a flow below says so. v0.3 is done when every v0.3 box below is ticked and every v0.1 and v0.2 box still is. F12 adds columns to the measurements table (the migration of §14); F13 to F15 add no table or column. F14 and F15 are the two outside connections that §13 names for v0.3, each off until the owner switches it on. Capability for every screen, route and action: `manage_options` (filter `perfvitals_capability`). Words are those of §8.

**F12 TTFB and FCP (v0.3).** Code: `assets/src/vitals.js`, `Collect\Route`, `Buckets`, `Store`, `Lifecycle` (migration), `Stats`, `Admin\Overview`, `Admin\Report`, `Admin\Timeline`, `Admin\PageChart`, `Compare`, `Admin\Export`, `Cli`.

- **The script.** It also imports `onTTFB` and `onFCP` from the pinned `web-vitals` (6.2.3) and sends `b` (TTFB, whole ms) and `f` (FCP, whole ms) in the same one message. Nothing else in F1 changes. The message keys become `k`, `t`, `s`, `d`, `l`, `i`, `c`, `b`, `f`; the message is still 512 bytes or fewer.
- **Collect.** F2 step 5: `b` and `f` must be numbers above 0, as `l` is (a page restored from the back/forward cache reports a TTFB of 0, which is then ignored).
- **Buckets,** 12 counters each (columns `b0`…`b11` and `f0`…`f11`, MEDIUMINT UNSIGNED default 0, after `c11`):

| Metric | Upper edges of buckets 0 to 10 | Good up to | Poor above |
| --- | --- | --- | --- |
| TTFB, ms | 100, 200, 300, 400, 600, 800, 1000, 1200, 1500, 1800, 2500 | 800 | 1800 |
| FCP, ms | 500, 1000, 1500, 1800, 2000, 2500, 3000, 3500, 4000, 5000, 6000 | 1800 | 3000 |

  The thresholds are Google's, as the bundled `web-vitals` 6.2.3 exports them (`TTFBThresholds`, `FCPThresholds`); the build issue checks them against `node_modules/web-vitals`.
- **Shown as:** TTFB to the nearest 10 ms ("620 ms"), FCP in seconds with one decimal ("1.6 s"). Names: "Time to First Byte (TTFB)", "First Contentful Paint (FCP)". The p75, rating, shares, flags and Must never 7 are exactly as F2 and F4 say.
- **Where they show:** everywhere LCP, INP and CLS show on our own figures: the Overview cards (five), the Templates and Pages columns, the Overview timeline and the F9 page chart (five charts each), F6's comparison and "By template", `wp performant-vitals list` and the F10 CSV (six columns appended after `cls_flag`: `ttfb_p75`, `ttfb_rating`, `ttfb_flag`, `fcp_p75`, `fcp_rating`, `fcp_flag`; 19 in all; the open-bucket values are 2500 and 6000), and the F14 email.
- **The overall rating stays the three Core Web Vitals** (LCP, INP, CLS). It orders the Templates and Pages tabs and is what the rating filter reads. TTFB and FCP have their own ratings and flags but do not make a page "Poor" (SPEC §1 and §2: Google's assessment is those three).
- **Not added:** Google's figures for TTFB and FCP. F7 keeps the three metrics it sends today, so what goes to Google does not change.
- **Migration (§14):** `perfvitals_db_version` 1 → 2. `Lifecycle::maybe_upgrade()` runs `dbDelta` with the new CREATE TABLE, which adds the 24 columns with default 0. Existing rows keep their counts. It is idempotent. Before the migration is written, the script's gzipped size is recorded (§15, question 11).

Empty and error states: as F2 and F4. A row with no TTFB or FCP counts (made before the migration) holds no sample of them, so their figures read "Not enough visits yet (n of 20)" as any metric does. Out of scope: Google's TTFB and FCP; a change to the overall rating.

- [ ] Given a page view that reports both, then the one message holds the keys `k`, `t`, `s`, `d`, `l`, `i`, `c`, `b`, `f` at most, is 512 bytes or fewer, and `vitals.js` is still 4,096 bytes or fewer gzipped.
- [ ] Given `b` of 0 or `f` of 0 (or not a number), then that value is ignored and the others are stored.
- [ ] Given a TTFB of 800 ms, then it counts in `b5` and rates Good; 801 ms in `b6`, Needs improvement; 1801 ms in `b10`, Poor; 2501 ms in `b11`. Given an FCP of 1800 ms, then `f3`, Good; 3001 ms, Poor.
- [ ] Given 20 samples of TTFB in `b5`, then its p75 is shown as "800 ms"; given 19, then no p75, rating or flag.
- [ ] Given a site at `perfvitals_db_version` 1 with rows, when the plugin loads, then the version is 2, the 24 columns exist with default 0, every old count is unchanged, and a second run changes nothing.
- [ ] Given scenario `site-20`, then the Overview has five cards, the timeline and the page chart have five charts each, and the overall rating is that of LCP, INP and CLS alone.
- [ ] Given `wp performant-vitals list --format=csv` and the F10 file, then each has 19 columns and the two agree line for line.
- [ ] Given a download or the Google tab, then F7's calls still carry only the three metric names.

**F13 Clear measurements (v0.3).** Code: `Store` (`clear()`), `Admin\Clear` (the button, the confirm step, the `admin_post_perfvitals_clear` handler), `Status`, `Cli`.

- **The button.** At the foot of the screen, every tab, beside "Keep data when the plugin is deleted": **Clear measurements…**, shown only when the measurements table has rows. It opens a confirm step on the same screen (`confirm_clear=1`, rendered by the server, no script): "Delete all <n> measurement rows? The change log, your notes, Google's figures and the settings stay. This can't be undone." with **Yes, clear measurements** (a POST to `admin-post.php?action=perfvitals_clear` with a nonce and `confirm=1`) and **Cancel**.
- **The handler** checks the capability, the nonce and `confirm=1`, then `Store::clear()` empties the measurements table: two queries of ours on the table, whatever the row count, a `COUNT(*)` for the log's n, then one `TRUNCATE TABLE` (Must never 8: neither deletes row by row). It writes one event-log entry ("Measurements cleared: n rows"), records `cleared_at` in `perfvitals_state`, removes the row-cap flag (`rowcap_deleted`), and returns to the Overview with "Measurements cleared." Measuring, the rate, the paused day, the secret, the change log, notes, Google's key and figures and every option stay.
- **Status.** The "No visit has been measured since <date>" line of F8 counts from the later of `measuring_since` and `cleared_at`, and names that date when the table is empty.
- **WP-CLI:** `wp performant-vitals clear [--yes]` asks "Delete all <n> measurement rows?" unless `--yes`, prints "Deleted <n> measurement rows.", and exits 0; it exits 1 when the table is missing or the network is cleaned (§14), and exits 0 with "Nothing to clear." when the table is empty.
- **Errors.** No rows: the button is not shown, and a hand-made POST returns with "Nothing to clear." A missing table: the red status line, and the handler answers 500 "The plugin's tables could not be created." No or wrong nonce, or `confirm` missing: 403 or 400, with nothing deleted. A subscriber or logged-out visitor: 403. Multisite: this site only.

Out of scope: deleting part of the data (a day, a page, a template); clearing the change log, notes or Google's figures; an undo.

- [ ] Given scenario `site-20`, when the button is pressed and confirmed, then the measurements table is empty, the change log, notes, Google options, secret and settings are as before, one event-log entry reads "Measurements cleared: n rows", and the Overview shows "Measurements cleared."
- [ ] Given the confirm step, then it names the row count and the text above, and "Cancel" deletes nothing.
- [ ] Given scenario `large`, then clearing runs two queries of ours on the table (a `COUNT(*)`, then one `TRUNCATE TABLE`), whatever the row count.
- [ ] Given an empty table, then the button is not shown, a hand-made POST returns "Nothing to clear.", and `wp performant-vitals clear` prints it and exits 0.
- [ ] Given no nonce, a wrong nonce or no `confirm`, then nothing is deleted and the answer is 403 or 400; given a subscriber or a logged-out visitor, 403.
- [ ] Given the table is missing, then the handler answers 500 and the CLI exits 1.
- [ ] Given measuring on for 24 hours and a clear, then the "No visit has been measured since <date>" line counts from the clear.
- [ ] Given `wp performant-vitals clear --yes` on 50 rows, then it prints "Deleted 50 measurement rows." and exits 0.

**F14 Weekly summary email (v0.3).** Code: `Summary` (new component: builds the email's subject and text from `Stats`, `Compare` and `Changes\Log`; prints no HTML), `Jobs\Summary` (new job in `Jobs`), `Admin\Overview` (two checkboxes), `Rest` (`POST /settings`), `Status` (diagnostics).

- **Options.** Two, both read with a default (no migration), autoload off, removed on uninstall: `perfvitals_summary` (`0` or `1`, off) and `perfvitals_summary_worse_only` (`0` or `1`, off). On the Overview under "Wait for consent": **Email me a weekly summary** ("Once a week, to <admin email>: this site's figures for the week, what got worse or better, and the changes recorded. It holds no visitor data.") and, under it, **Only when a figure got worse** (the "got worse" alert of §7: the same email, sent only in a week with a `worse` flag). Both save through the admin-post settings form and `POST /settings` (`summary`, `summary_worse_only`, `0` or `1`; anything else 400 `perfvitals_bad_request`).
- **The job.** `Jobs\Summary` is scheduled with `Jobs::daily_at` 08:00 site time while `perfvitals_summary` is `1`: switching on schedules it, switching off unschedules it, deactivation removes it with the others, and activation restores it when the option is on. A run sends only when today (site time) is the site's first day of the week (Settings → General "Week starts on", `start_of_week`) and `summary_sent_day` in `perfvitals_state` is not today, so one email a week at most.
- **The figures.** The week is the 7 days before today (D−7 to D−1); the previous week is the 7 before that. Figures are the site's, all devices, through `Stats::range_figures`. The recipient is `get_option( 'admin_email' )`, sent with `wp_mail`, as plain text.
- **Subject:** "[<site name>] Core Web Vitals: week to <date>"; in a week with a `worse` flag: "[<site name>] Core Web Vitals got worse: week to <date>".
- **Body, in order:** one line per metric ("LCP 2.4 s, Good (previous week 2.1 s, Good)"; "Got worse" or "Improved" after it when flagged; the Must never 7 text when under 20 samples); "<n> measured visits"; the changes recorded in the week, one line each as the Changes tab words them, or "No changes recorded."; the line "These figures show what was measured, not what lay behind a change."; a link to the screen; and "You get this email because the weekly summary is switched on at <link>. Switch it off there." It holds no visitor data, no key and no secret (§6.3, §6.4, §6.6), and no word of the Must never 2 pattern.
- **Not sent:** a week with no sample (event log "Summary skipped: nothing measured"); with "Only when a figure got worse" on, a week with no `worse` flag (event log "Summary skipped: nothing got worse"); measuring off **and** the week has no sample.
- **Errors.** `wp_mail` returns false: an event-log entry and, on the Overview under the checkbox, "The last summary could not be sent (<date>). Check that this site can send email." until a later one is sent. A job error: F8's "A background task failed (Summary)" line, whose job list now names `PauseCheck`, `Daily`, `Record`, `Summary` and `CruxWeekly`. A subscriber or logged-out visitor on `POST /settings`: 403.
- **Diagnostics** (C8) and `wp performant-vitals status` gain "Weekly summary: on/off" and the last sent date.

Out of scope: HTML email; other recipients; a day or hour of the owner's choosing; webhooks (a Pro candidate); a per-page alert.

- [ ] Given the option off (the default), then no `Jobs\Summary` is scheduled and no mail is sent; given it is switched on, then the job is scheduled at 08:00 site time, and given off, it is unscheduled.
- [ ] Given the option on, today is the site's first day of the week and the week holds samples, then exactly one `wp_mail` call is made, to the admin address, as plain text, with the subject above; a second run the same day sends nothing.
- [ ] Given a day that is not the first day of the week, then nothing is sent.
- [ ] Given a week where LCP has a `worse` flag, then the subject reads "got worse" and the LCP line ends "Got worse"; given a metric with 19 samples, then its line carries the Must never 7 text.
- [ ] Given the changes recorded in the week, then the body lists one line each; given none, then "No changes recorded."
- [ ] Given "Only when a figure got worse" on and no `worse` flag, then nothing is sent and the event log reads "Summary skipped: nothing got worse"; given no sample in the week, "Summary skipped: nothing measured".
- [ ] Given `wp_mail` returns false, then the Overview shows "The last summary could not be sent (<date>)…" until a later send succeeds.
- [ ] Given the body, then it holds no visitor data, key or secret and no word of the Must never 2 pattern (`StringsTest`).
- [ ] Given a run, then it makes 10 queries of ours or fewer, one `wp_mail` call and no HTTP request of ours.
- [ ] Given `POST /settings` with `summary` `2`, then 400 `perfvitals_bad_request`; given a subscriber, 403.
- [ ] Given Copy diagnostics, then it names "Weekly summary: on/off" and the last sent date, and no other address than the site's own.

**F15 Weekly refresh of Google's figures (v0.3).** Code: `Jobs\CruxWeekly` (new job in `Jobs`), `Admin\GoogleTab` (the checkbox), `Rest` or `Crux\Routes` (the setting), `Crux\Saved` (Disconnect clears it), `Status` (diagnostics).

- **Option** `perfvitals_crux_weekly` (`0` or `1`, off, autoload off, read with a default, removed on uninstall and on Disconnect). On the Google tab, only while *connected*, under the Refresh button: **Refresh the site's figures once a week** ("Once a week this site sends Google the key and this site's address, as Refresh does. Single pages are asked only when you press Ask Google about this page.").
- **Saving.** Through `POST /settings` (`crux_weekly`, `0` or `1`; 409 `perfvitals_no_key` while not connected; 400 `perfvitals_bad_request` for another value) and the admin-post settings form.
- **Schedule.** Switching it on schedules `Jobs\CruxWeekly` with `Jobs::every( 'crux_weekly', WEEK_IN_SECONDS )` (first run 7 days later). Off, Disconnect or deactivation unschedules it; activation restores it while connected and on.
- **A run** makes exactly F7's Refresh (`Crux\Client::refresh()`: two `queryHistoryRecord` calls, the answers handled by F7's Refresh table and the status header lines). It makes no call while not connected, while the option is off, or while Google's last answer was 400, 401 or 403 (the red line stands; event log "Weekly refresh skipped: Google refused the key"). Every page on a schedule stays out (§7).
- **Diagnostics** and `wp performant-vitals status` gain "Weekly Google refresh: on/off".
- **Budget:** 2 calls a week at most, 8-second timeout each (§10's Google line).

Errors: a job error shows as F8's "A background task failed (CruxWeekly)" line; Google's answers show as F7 says. A subscriber or logged-out visitor: 403. Out of scope: refreshing pages on a schedule; a choice of day.

- [ ] Given not connected, then the checkbox is not shown, `POST /settings` with `crux_weekly` `1` answers 409 `perfvitals_no_key`, and no job is scheduled.
- [ ] Given connected and the box ticked, then `Jobs\CruxWeekly` is scheduled to run in 7 days, and unticked, unscheduled.
- [ ] Given the job runs while connected and on, then exactly 2 `queryHistoryRecord` calls are made, to `chromeuxreport.googleapis.com`, and the figures are saved as Refresh saves them.
- [ ] Given the job runs while off, not connected, or after a 403, then no call is made, and after a 403 the event log reads "Weekly refresh skipped: Google refused the key".
- [ ] Given Disconnect, then `perfvitals_crux_weekly` is gone and the job is unscheduled; given deactivation then activation while connected and on, then it is scheduled again.
- [ ] Given a page not asked by the owner, then no weekly run asks Google about it.
- [ ] Given `POST /settings` with `crux_weekly` `2`, then 400 `perfvitals_bad_request`; given a subscriber, 403.
- [ ] Given Copy diagnostics, then it reads "Weekly Google refresh: on/off" and never the key.

## 9. Design

- **Components** (27, one job each; CORE excluded): `Front\PageIdentity` (a request to a page key and template), `Front\Tag` (decide, print the config tag, enqueue the script), `Signature` (sign and check a key and template), `Collect\Route` (the public endpoint: read, check, answer), `Buckets` (edges, value to bucket, counts to p75, rating and shares), `Store` (the only class that touches the measurements table: the write, the sums, fold, delete), `Sampling` (the pause rule and the rate rule), `Jobs` (the three job definitions on CORE C5: `PauseCheck`, `Daily`, `Record`), `Stats` (a scope, window and device to figures, flags and the overall rating), `Changes\Recorder` (the hooks' notes, the snapshot, the comparison), `Changes\Log` (the changes table: read, notes, trim), `Compare` (a change day to its result), `Admin\Timeline` (the SVG charts), `Crux\Client` (the two Google calls and their answers), `Crux\Saved` (the key and the two saved results: store, never show, drop the oldest, delete), `Crux\Routes` (the four Google admin routes, registered from `Rest`), `Admin\Screen` (the menu, tab routing, the switch, Keep data and the admin-post handlers), `Admin\Clear` (the clear button, its confirm step and handler, F13), `Admin\Report` (the Templates and Pages tables, F4), `Admin\Names` (a page key or template slug to its name and link), `Admin\ChangesTab` (the Changes tab and its note handlers, F5, F6), `Admin\GoogleTab` (the Google tab, and a Pages row's Google line and action, F7), `Admin\Overview` (the Window and Device filters and the Overview's cards), `Rest` (the admin routes), `Status` (the status header, Site Health info, the diagnostics block's content), `Cli`, `Lifecycle` (activation, migrations, per-site tables, uninstall, the privacy-policy text).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12, C13. CORE is built in this repo under `src/Core/` (namespace `Performant\CoreWebVitalsMonitor\Core`) until the shared core is extracted (CORE.md, Packaging). It is our own code under this plugin's namespace.
- **The one bundled library:** Google's `web-vitals` (Apache-2.0), compiled into `assets/vitals.js` with `@wordpress/scripts` and served from the site itself. Its version is pinned, and named with its licence in the readme (§15.2). Nothing else is bundled; the admin screen uses WordPress's own components, and the charts are SVG written by PHP.
- **Table** `{prefix}perfvitals_daily`, the measurements: one row per day, page key, template and device. Cap 200,000 rows, 90 days, 1,000 page keys a day (F3).

| Column | Type | Values |
| --- | --- | --- |
| `day` | DATE | the site-time day the sample arrived |
| `page_key` | VARCHAR(40) | F1's keys, or `other` |
| `template` | VARCHAR(40) | F1's templates |
| `device` | VARCHAR(7) | `phone`, `desktop` |
| `views` | INT UNSIGNED | samples counted in this row |
| `l0`…`l11`, `i0`…`i11`, `c0`…`c11` | MEDIUMINT UNSIGNED, default 0 | F2's counters |

Primary key (`day`, `page_key`, `template`, `device`). Indexes: (`day`, `template`), (`page_key`, `day`). The bucket edges are part of the schema: changing them is a migration.

- **Table** `{prefix}perfvitals_changes`, the change log. Cap 2,000 rows, 400 days (F5).

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, primary key | |
| `happened` | DATETIME (UTC) | when it was recorded; for a note, noon site time on the note's date |
| `day` | DATE | the site-time day |
| `kind` | VARCHAR(12) | `updated`, `activated`, `deactivated`, `switched`, `note` |
| `subject` | VARCHAR(8) | `core`, `plugin`, `theme`, `note` |
| `slug` | VARCHAR(191) | F5 |
| `name` | VARCHAR(200) | the display name, or the note's text |
| `from_text`, `to_text` | VARCHAR(191), null | F5 |
| `found` | TINYINT(1) | 1 when the daily sweep found it |

Indexes: (`day`), (`happened`).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Measuring on or off | option `perfvitals_measuring` (autoload on) | off | yes |
| Rate | option `perfvitals_rate` (autoload on) | 100 | yes |
| Paused day | option `perfvitals_paused_day` (autoload on) | empty | yes |
| Signing secret | option `perfvitals_secret` (autoload on: an exception to STANDARDS §3.6, so that printing the tag costs no query; it signs page keys and protects no data). Never shown in the screen, REST answers, diagnostics or CLI output | made on activation when none is stored | yes, always |
| Schema version | option `perfvitals_db_version` (autoload on; CORE C12) | set on activation | yes |
| Run state: when the plugin was set up on this site (activation, or the first use of §11), when measuring was switched on, the last Test's result, the day the rate rule last ran, whether the last `Daily` run deleted rows under the cap, when `Daily` last finished, the last failed job with its error and time, the F5 notes waiting for `Jobs\Record` (200 at most), Google's last status code or error and its time | option `perfvitals_state` (autoload off, one JSON object) | empty | yes |
| Versions snapshot | option `perfvitals_versions` (autoload off) | made on activation | yes |
| Google key (secret) | option `perfvitals_crux_key` (autoload off) | none | yes, always, even with "Keep data" |
| Whether a key is saved, so that admin screens other than ours read it with no query (the privacy-policy text) | option `perfvitals_crux_connected` (autoload on, `1` or `0`) | made on first read | yes |
| Google's figures for the site | option `perfvitals_crux_origin` (autoload off) | none | yes |
| Google's figures for pages, 50 at most | option `perfvitals_crux_pages` (autoload off) | none | yes |
| Keep data on uninstall | option `perfvitals_keep_data` (autoload off) | off | yes |
| Job schedules and progress (how far a fold or delete got) | CORE C5: WP-Cron or Action Scheduler (its `perfvitals` group, with that group's finished and canceled runs and their log lines); option `perfvitals_jobs`, and `perfvitals_joblock_<name>` while a run holds it (autoload off) | none | yes |
| Measurements | table `{prefix}perfvitals_daily` | empty | yes unless "Keep data" |
| Change log | table `{prefix}perfvitals_changes` | empty | yes unless "Keep data" |
| Event log (Google calls, job results, failures) | CORE C6: option `perfvitals_events` (autoload off), 30 days, cap 1,000 | empty | yes unless "Keep data" |
| Network cleaned (multisite only) | network option `perfvitals_cleaned` | not set | yes |

The plugin's own code uses no transient.

- **REST**, under `performant-vitals/v1`. `POST /collect` is public (F2). Every other route needs `manage_options` and the REST nonce. The tabs are rendered by the server (CORE C3's list table, with query arguments for the tab, window, device, filters, order and page) and reloaded after an action. Errors use CORE C4's shape.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /collect` | F2 | never: 204, or 200 for the test body |
| `POST /measuring` (`on`) | the switch | — |
| `POST /measuring/test-result` (`ok`, `code`) | saves the browser Test's outcome | 400 `perfvitals_bad_request` |
| `POST /changes/note` (`date`, `text`) | adds a note | 400 `perfvitals_bad_date`, 400 `perfvitals_note_length` |
| `DELETE /changes/note/<id>` | deletes a note | 404 `perfvitals_not_a_note` |
| `POST /google/key` (`key`) | F7 Save key. Once the key is stored it answers 200 with each form factor's outcome, as Refresh does (both `none` after a 404 on the check) | 409 `perfvitals_already_connected`; and, each meaning the key was not stored: 400 `perfvitals_key_format`; 400 `perfvitals_key_refused` with Google's message; 429 `perfvitals_google_busy`; 502 `perfvitals_google_unreachable` |
| `POST /google/refresh` | F7 Refresh. Answers 200 with each form factor's outcome (`saved`, `none` for a 404, `failed` for a 5xx or no answer) | 409 `perfvitals_no_key`; 400 `perfvitals_key_refused` and 429 `perfvitals_google_busy` when a call stops the run |
| `POST /google/page` (`page_key`) | F7 Ask Google about this page. Answers as Refresh | 409 `perfvitals_no_key`; 400 `perfvitals_no_url` for a key without a link; 400 and 429 as Refresh |
| `DELETE /google/key` | Disconnect | — |
| `POST /settings` (`keep_data`) | the Keep data box | — |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfvitals_measure_page( bool $measure, string $page_key, string $template )`; `perfvitals_daily_target`; `perfvitals_max_pages_per_day`; `perfvitals_keep_days`; `perfvitals_max_rows`; `perfvitals_capability`. Action: `perfvitals_change_recorded( array $row )`, fired after each change-log row is written.
- **Admin UI.** One submenu, Tools → Core Web Vitals (STANDARDS N2). Empty, loading and error states are in each flow of §8. No settings page (design-guidance 13). No dashboard widget, no admin-bar item, no notice outside the screen, no column on the posts list.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Front/PageIdentity.php`, `src/Front/Tag.php`, `assets/src/vitals.js` | F1 | logged-out visitor, subscriber, editor (no tag) |
| `src/Signature.php` | F1, F2 | logged-out visitor |
| `src/Collect/Route.php` | F2, F8 (Test) | logged-out visitor, administrator |
| `src/Buckets.php` | F2, F4, F6, F7 | administrator |
| `src/Store.php` | F2, F3, F4 | logged-out visitor, administrator |
| `src/Sampling.php`, `src/Jobs/*` | F3, F5 (`Record` and the sweep) | administrator |
| `src/Stats.php` | F4, F6, F8 (WP-CLI) | administrator |
| `src/Changes/Recorder.php` | F5 | administrator (updating, activating, switching) |
| `src/Changes/Log.php` | F5, F6 | administrator |
| `src/Compare.php`, `src/Admin/Timeline.php` | F6 | administrator |
| `src/Crux/*` | F7 (`Crux\Routes`: the four Google routes, refused to subscribers and logged-out) | administrator, subscriber and logged-out (refused) |
| `src/Admin/Screen.php` | F8, and the Google tab of F7 | administrator, subscriber (refused) |
| `src/Admin/Report.php`, `src/Admin/Names.php` | F4 (the Templates and Pages tables) | administrator |
| `src/Admin/ChangesTab.php` | F5, F6 (the Changes tab) | administrator, subscriber (refused) |
| `src/Admin/GoogleTab.php` | F7 (the Google tab, a Pages row's Google line and action) | administrator, subscriber (refused) |
| `src/Rest.php` | F8 and every action of F5 and F7 | administrator, subscriber and logged-out (refused) |
| `src/Status.php` | F8, F3, F7 (the header conditions) | administrator |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 additions to this section** (v0.1's text above is unchanged).

- **New components (2), one job each:** `Admin\PageChart` (a page key and device to the three per-page charts and their empty states, F9), `Admin\Export` (the Download CSV handler: arguments, rows, the file, F10). v0.2 also adds to existing components, without changing what they do for v0.1: `Store` gains one read (a page key's daily rows for 90 days); `Admin\Timeline` draws a series it is given, as well as the site's; `Admin\Report` gains the Chart row action and the two buttons; `Front\Tag`, `assets/src/vitals.js`, `Admin\Overview` and `Rest` gain the consent setting (F11). With these, the plugin has 28 components.
- **Setting:** option `perfvitals_wait_consent` (autoload on, `0` or `1`, off at first; read with a default, so no migration), removed on uninstall.
- **Routes:** none new. `POST /settings` also takes `wait_consent` (400 `perfvitals_bad_request` for any other value). The CSV and the chart are reached by `admin-post.php` and by a query argument of our screen, not by REST. No new table, column or hook for developers.

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Admin/PageChart.php` | F9 | administrator, subscriber (refused) |
| `src/Admin/Export.php` | F10 | administrator, subscriber and logged-out (refused) |
| `src/Front/Tag.php`, `assets/src/vitals.js`, `src/Admin/Overview.php`, `src/Rest.php` | F11 (with F1 and F8) | logged-out visitor (the tag), administrator (the setting), subscriber (refused) |

**v0.3 additions to this section** (v0.1's and v0.2's text above is unchanged).

- **New component (1), one job:** `Summary` (the weekly email's subject and text, from `Stats`, `Compare` and `Changes\Log`, F14). v0.3 also adds two jobs to `Jobs`, `Jobs\Summary` and `Jobs\CruxWeekly`, which are job definitions on CORE C5 and not components. v0.3 adds to existing components without changing what they do for v0.1 and v0.2: `assets/src/vitals.js`, `Collect\Route`, `Buckets`, `Store` (the 24 columns, and `clear()`), `Lifecycle` (the migration), `Stats`, `Admin\Overview`, `Admin\Report`, `Admin\Timeline`, `Admin\PageChart`, `Compare`, `Admin\Export` and `Cli` carry TTFB and FCP (F12); `Admin\Clear`, `Status` and `Cli` carry Clear measurements (F13); `Admin\Overview`, `Rest` and `Status` carry the summary settings (F14); `Admin\GoogleTab`, `Crux\Saved`, `Rest` and `Status` carry the weekly refresh (F15). With these, the plugin has 30 components.
- **Table** `{prefix}perfvitals_daily` gains `b0`…`b11` (TTFB) and `f0`…`f11` (FCP), MEDIUMINT UNSIGNED, default 0, after `c11` (F12). Changing their edges is a migration, as for the others.
- **Settings (three new options, each read with a default, so no migration of their own, and removed on uninstall):** `perfvitals_summary` (autoload off, `0` or `1`, off), `perfvitals_summary_worse_only` (autoload off, `0` or `1`, off), `perfvitals_crux_weekly` (autoload off, `0` or `1`, off; also removed on Disconnect). `perfvitals_state` gains `cleared_at` and `summary_sent_day`, and the summary's last failed send. The schema version `perfvitals_db_version` becomes 2.
- **Jobs:** `Jobs\Summary` (daily at 08:00 site time while `perfvitals_summary` is `1`) and `Jobs\CruxWeekly` (every `WEEK_IN_SECONDS` while connected and `perfvitals_crux_weekly` is `1`).
- **Routes:** none new. `POST /settings` also takes `summary`, `summary_worse_only` and `crux_weekly` (each `0` or `1`; 400 `perfvitals_bad_request` for any other value; `crux_weekly` 409 `perfvitals_no_key` while not connected). The clear action is `admin-post.php?action=perfvitals_clear`, not REST. No new hook for developers.

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Summary.php`, `src/Jobs/Summary.php` | F14 | administrator (the setting), no visitor |
| `src/Jobs/CruxWeekly.php`, `src/Crux/Saved.php` | F15 | administrator (the setting), subscriber and logged-out (refused) |
| `assets/src/vitals.js`, `src/Collect/Route.php`, `src/Buckets.php`, `src/Store.php`, `src/Lifecycle.php` | F12 (with F1, F2, §14) | logged-out visitor (the message), administrator |
| `src/Admin/Clear.php`, `src/Store.php`, `src/Cli.php` | F13 | administrator, subscriber and logged-out (refused), shell user |

## 10. Performance budget

"Queries of ours" are database queries started by a call from this plugin's code outside `src/Core/`, whether through `$wpdb` or through a WordPress function such as `get_option` or `update_option`; the perf mu-plugin counts them by caller. Not counted: CORE's own queries (the job runner's lock and bookkeeping, the event log), and WordPress's lookups of posts, terms and users when the Pages tab shows up to 50 names.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, measuring off (the default; active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time recorded, judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| Front-end page, measuring on | +0 queries of ours; one config tag of 300 bytes or less on the test site; one deferred script, `vitals.js`, of 4,096 bytes or less gzipped; no stylesheet; no request of ours while the page loads other than that file; at most one POST per page view, 512 bytes or less, after the page is hidden | the perf job on 5 URLs with measuring on; the build's size check; Playwright's request log |
| The collect request | exactly 1 query of ours when a sample is stored, 0 when it is dropped; no HTTP request (PR gate); server time recorded nightly | a test on that request |
| A request in which an F5 hook fires | 2 queries of ours for the first hook and 1 for each further hook (the notes); no HTTP request | a test on that request |
| `Record` run | 3 queries of ours, plus 1 per change recorded | job runner test |
| `PauseCheck` run | 2 queries of ours or fewer | job runner test |
| `Daily` run | fold 500 rows or 20 seconds; delete 1,000 rows; the sweep only starts `Record`; 10 queries of ours or fewer when there is nothing to do | job runner test |
| Google calls | 3 per owner action at most, 8-second timeout each | a test with the lab |
| Our screen, any tab, scenario `large` (180,000 measurement rows over 90 days, 2,000 changes; §12) | 10 queries of ours or fewer; under 500 ms server time (nightly) | product fixture `tests/fixtures/vitals`, which seeds both tables directly |
| Autoloaded options | the five autoloaded values together under 100 bytes, counted as value lengths | autoload test (STANDARDS §4.3) |

**v0.2 budget lines** (v0.1's table above is unchanged; the "five autoloaded values" line becomes six, the new one being one character):

| Context | Budget | How measured |
| --- | --- | --- |
| The tag with `w` (F11) | one config tag of 300 bytes or less; `vitals.js` still 4,096 bytes or less gzipped, with the consent check in it; the collect request and the page load are otherwise as above | the build's size check; the perf job with the option on |
| The chart for one page (F9) | 10 queries of ours or fewer; under 500 ms server time (nightly); the rows read are at most 90 days of one page key, both devices | scenario `large`, one of its page keys |
| Download CSV (F10) | 10 queries of ours or fewer; at most 1,000 rows, built and sent in the one request; under 500 ms server time (nightly); nothing written | scenario `large` |
| Autoloaded options with v0.2 | the six autoloaded values together under 100 bytes | the autoload test |

**v0.3 budget lines** (the tables above are unchanged; the "six autoloaded values" of v0.2 stay six, since the three new options are autoload off):

| Context | Budget | How measured |
| --- | --- | --- |
| The script with TTFB and FCP (F12) | `vitals.js` 4,096 bytes or less gzipped (§15, question 11); the message 512 bytes or less; the config tag, the collect request and the page load as above | the build's size check; the perf job |
| The collect request with `b` and `f` | still exactly 1 query of ours when a sample is stored, 0 when dropped | a test on that request |
| Our screen, any tab, and the chart for one page, with the 24 new columns | 10 queries of ours or fewer; under 500 ms server time (nightly); Download CSV as in v0.2 | scenario `large` |
| Clear measurements (F13) | 2 queries of ours on the table (`COUNT(*)`, then `TRUNCATE`), whatever the row count; no HTTP request | a test on that request |
| `Summary` run (F14) | 10 queries of ours or fewer, one `wp_mail` call, no HTTP request of ours | job runner test |
| `CruxWeekly` run (F15) | 2 Google calls at most, 8-second timeout each, none when off, not connected or refused | a test with the lab |
| Autoloaded options with v0.3 | the six autoloaded values together under 100 bytes | the autoload test |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix (WordPress oldest-supported, most-common, newest).
- Runs alongside the factory conflict set, plus LiteSpeed Cache with page caching and its JavaScript combining and deferring on (the tag is in cached pages; a cached page made before measuring was switched off still posts, and the message is dropped). Where a plugin delays all JavaScript until the visitor first interacts, visits without an interaction are not measured; the readme's FAQ says to exclude `vitals.js` from that delay.
- Permalinks: with plain permalinks the collect address is `?rest_route=…`, and it works the same.
- Browsers: a browser reports the metrics it supports. Google's library lists LCP and INP for Chromium, Firefox and Safari and CLS for Chromium only (§16), so CLS has fewer samples than the other two. Our figures count every such browser; Google's count Chrome only (F7).
- Themes and builders: any. Nothing of ours is drawn on a page.
- Multisite: supported. Each site has its own tables, switch, secret, rate and Google key. The tables, secret and snapshot for a new site are created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates them, records the set-up time and schedules `Jobs\Daily` for that site the first time our screen is opened, one of our WP-CLI commands runs, or one of the F5 hooks fires on that site with no `perfvitals_db_version` (never on a front-end page load). Changes are recorded on a site from that moment: when an F5 hook is what triggered the creation, no snapshot is taken in that request; `Jobs\Record` then finds none, stores the current versions and writes no row, so that one change is not recorded. No network screen in v0.1.
- Editors: block and classic; nothing is added to either.
- WooCommerce: products are `single:product`, the shop is `archive:product`, product categories are `tax:product_cat`; cart and checkout are pages. Logged-in customers are measured, since they are not staff. Nothing WooCommerce-specific.

## 12. Tests that prove it

**The vitals lab.** The sandbox has no network and no real visitors, so three things stand in for them. (1) The product fixture `tests/fixtures/vitals` seeds both tables directly with fixed counts. It is a set of named scenarios, each loaded alone into empty tables: `site-20`, `flag-worse`, `flag-thin`, `flag-same`, `order` and `pages-1200` (F4); `change-worse`, `change-recent`, `change-thin` and `change-pair` (F6); and `large` (§10): 90 days, each with 1,000 page keys on both devices (2,000 rows a day, 180,000 in all, which is what F3's fold leaves at most), spread evenly over 20 templates, 5 samples of each metric in every row; and 2,000 changes, 5 on each of the last 400 days. The F4 and F6 criteria name their scenario; other criteria state their rows in full, and their tests seed those rows themselves. The p75 examples of F2 are unit tests on `Buckets` with the counts passed in, and need no fixture. (2) A test helper signs and posts samples exactly as a tagged page would. (3) A dev-only mu-plugin answers `chromeuxreport.googleapis.com` through `pre_http_request` with recorded answers: `queryRecord` for an origin and for a URL (200), 404 `NOT_FOUND`, a refused key, a disabled API, 429, 500 and a timeout; `queryHistoryRecord` with 25 periods including `null`s, and 404. The Playwright project sets `navigator.webdriver` to false with an init script (Playwright sets it to true, which F1 step 2 would treat as a bot); one test leaves it true. Browser tests assert that one message is sent and that its values are in range, never exact timings. Live APIs are never called from CI (QUALITY.md §4).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F2, F4 | Playwright `measure.spec`; PHPUnit `StatsTest` | a tagged page viewed in Chromium stores one sample (Firefox and WebKit are added once §15.3 has confirmed what each reports); figures appear by page and by template with no Google key |
| P2, F5, F6 | PHPUnit `Changes/RecorderTest`, `CompareTest`; Playwright `changes.spec` | each kind of change is recorded once; each line of the F6 result table; the "other changes" line |
| P3, Must never 5 | outbound-request logger; Playwright `fresh-install.spec` | activation, switching measuring on, a stored sample and a visit to every tab make no outbound request; only `chromeuxreport.googleapis.com` appears in any suite |
| P4, Must never 8, F3 | PHPUnit `SamplingTest`, `StoreTest`; large fixture nightly | the pause and rate arithmetic of F3; fold keeps totals; retention and the row cap; one write per sample |
| P4, F8 | PHPUnit `StatusTest`; Playwright `status.spec` | each line of the status-header table, including a blocked collect address and "no visit measured" |
| P5, F4 | PHPUnit `StatsTest` | windows and previous windows; flags; the overall rating order |
| Must never 1 | org `frontend-zero.spec` with default settings; PHPUnit `Front/TagTest` | no markup and +0 queries with measuring off |
| Must never 2 | PHPUnit `StringsTest` | the F6 pattern matches no string or readme line |
| Must never 3 | PHPUnit `SchemaTest`, `SourceScanTest`; Playwright `no-identifiers.spec` | the tables have only the columns of §9; the source scan of F2; cookies and storage unchanged after a measured page view; the message has only the seven keys |
| Must never 4 | Playwright `no-identifiers.spec` | a measured page view requests no other host |
| Must never 6 | PHPUnit `Crux/SavedTest`; Playwright `google.spec` | the key never appears in HTML, REST answers, logs, diagnostics or CLI output |
| Must never 7 | PHPUnit `BucketsTest` | 19 samples give no p75, rating or flag; 20 do |
| Must never 9 | the build's size check; Playwright `measure.spec` | `vitals.js` is 4,096 bytes or less gzipped; `defer`; no request of ours before the page is hidden other than that file; one POST |
| Must never 10 | Playwright `measure.spec` | the HTML of a page with measuring on is the HTML with the plugin inactive plus our two tags, and nothing else differs |
| F1 | PHPUnit `Front/PageIdentityTest`, `SignatureTest` | every line of the identity table; staff, previews, 404s, the filter |
| F2 | PHPUnit `Collect/RouteTest`, `BucketsTest` | every criterion of F2, including the edges 0, 2500, 2501 and the open bucket |
| F7 | PHPUnit `Crux/ClientTest`; Playwright `google.spec` | every line of the two answer tables; call counts; the 50-page limit |
| F8 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `RestTest`, `CliTest` | tabs, filters, the switch and Test; 401, 403, 404 and 409 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14); PHPUnit multisite group | the leftover scan is empty after uninstall; the key and the secret are gone even with "Keep data"; two sites keep separate data, and one site's signature is refused on the other |

Edge cases to test, each with its expected result: a site in a subdirectory (the collect address includes the path; the Google origin does not); an `http` home URL (measured and sent to Google as `http`); plain permalinks (a sample is stored); a tag cached before measuring was switched off (204, nothing stored); a tag cached before the plugin was deactivated (WordPress's own 404 for the route, nothing stored); a sample arriving one second before and one second after site-time midnight (two rows, two days); a post deleted after it was measured ("(deleted) post:77"); a post type no longer registered (the template shows as its slug); CLS of exactly 0 (`c0`); a message with an extra key (stored, the key ignored); a body that is valid JSON but an array (dropped); a persistent object cache (the same results); the job runner on Action Scheduler and on plain WP-Cron (the same results); `DISABLE_WP_CRON` (the pause and the rate take effect at the next cron run, and nothing else changes).

**v0.2 tests** (additions to the table above; fixture scenarios added to the vitals lab: `page-chart`, one page key on one device with 90 days of 10 LCP samples a day in `l3`, as F9 says).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit `Admin/PageChartTest`, `StoreTest`; Playwright `page-chart.spec` | every box of F9: 89 points, the two empty states, the change-day mark, the deleted name, 403 for a subscriber; no script or stylesheet loaded for the charts; the query count of §10 |
| F10 | PHPUnit `Admin/ExportTest`; Playwright `export.spec` | every box of F10: the 19 columns and the values, the 1,000-row cap, the equality with `list --format=csv`, the apostrophe rule, 400 and 403, no button on the empty tabs; the download makes no outbound request |
| F11, Must never 3 | PHPUnit `Front/TagTest`, `RestTest`; Playwright `consent.spec`, `no-identifiers.spec` | the tag with and without `w`; no POST without the property, one with it, none after it is withdrawn; storage and cookies unchanged; the message has only the seven keys; the Test still answers |
| Must never 2 | PHPUnit `StringsTest` | the F6 pattern matches none of the v0.2 strings |
| Must never 5 | outbound-request logger | none of F9, F10 or F11 makes an outbound request |

**v0.3 tests** (additions to the tables above; the vitals lab's `tests/fixtures/vitals` scenarios gain TTFB and FCP counts where a box says so).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F12 | PHPUnit `BucketsTest`, `Collect/RouteTest`, `LifecycleTest` (migration), `SchemaTest`, `StatsTest`, `Admin/ScreenTest`, `CliTest`, `Admin/ExportTest`, `TimelineTest`, `Admin/PageChartTest`, `CompareTest`, `VitalsAssetTest`; Playwright `measure.spec`, `no-identifiers.spec` | every box of F12: the edges and ratings, the 20-sample rule, `b` and `f` above 0, the migration and its second run, five cards and five charts, the 19 columns, the overall rating from three metrics, the size of the script, the message with nine keys and no storage or cookie change |
| F13, Must never 8 | PHPUnit `StoreTest`, `Admin/ClearTest`, `StatusTest`, `CliTest`; Playwright `clear.spec` | every box of F13: the confirm step, two queries, the data that stays, the empty and error answers, the status line from the clear |
| F14, Must never 4 | PHPUnit `SummaryTest`, `Jobs/SummaryTest`, `RestTest`, `StringsTest` | every box of F14: the schedule, one mail a week, the subject and body, the skipped cases, the failure line, 400 and 403; the strings match no word of the Must never 2 pattern |
| F15, Must never 5 | PHPUnit `Jobs/CruxWeeklyTest`, `Admin/GoogleTabTest`, `RestTest`; the outbound-request logger | every box of F15: 409 while not connected, the schedule, exactly 2 calls, none when off or refused, Disconnect clears it; only `chromeuxreport.googleapis.com` appears |
| Must never 6 | PHPUnit `Crux/SavedTest` | the key appears in no email, diagnostics or log of v0.3 |
| Must never 5 | outbound-request logger | with F14 and F15 off (the default), activation, a stored sample and every tab make no outbound request |

## 13. Privacy, security and outside connections

- **Requests made by visitors' browsers,** only while measuring is on: one POST per measured page view to the site's own collect address. It holds the page key, the template, the signature, `p` or `d`, and up to three numbers. As with any request to the site, the web server sees the browser's IP address and user agent; the plugin does not read or store them (Must never 3). No browser contacts any other host.
- **Requests made by the site itself,** each started by the owner (STANDARDS N4) and listed in the readme's "External services" section with what is sent and links to Google's terms and privacy policy: `chromeuxreport.googleapis.com`, when the owner saves a key, presses Refresh or "Ask Google about this page", or runs `wp performant-vitals google refresh`. Sent: the owner's key, the site's origin or one public URL, `PHONE` or `DESKTOP`, and three metric names. From v0.3, and only once the owner switches them on: the weekly refresh of the site's figures (the same call, on a schedule), and the summary email to the site's admin address through the site's own mail. The email holds the site's figures and address, no visitor data. Both are listed in the readme's "External services" section too.
- **A link, not a request:** "Test in PageSpeed Insights" opens Google's tool in the owner's browser when pressed.
- Nothing is ever sent to us. There is no account with us, no card and no email address anywhere in the plugin.
- **Personal data:** none stored. The measurements are counts per day, page, template and device class; there is no row per visit, and nothing links a count to a person, a browser or a time of day. On a page with a single visit in a day, the row shows that the page was viewed once that day on a phone or a desktop, and how fast: what any page-view counter shows. The change log stores no user. No exporter or eraser is needed. `Lifecycle` registers privacy-policy text (CORE C13) that says the site may record anonymous loading times of its pages, and names Google if a key is saved.
- **Security beyond STANDARDS §3:**
  - `POST /collect` is the one route that writes without a login, by design. What limits it: a message must carry a signature the site itself printed for that page key and template, so it cannot create keys of its own; the only effect of a message is adding 1 to counters of an existing kind of row; values are bucketed, never stored as sent; the body is capped at 512 bytes; and the day's total is capped (F3). The signature is in the page's public HTML, so someone can copy a page's tag and post made-up timings for that page, as with any measurement taken in browsers. That can skew a page's figures until the day's ceiling pauses measuring; it cannot write anything else, read anything, or reach another page key. The org `security.spec` lists this route as the plugin's declared public write.
  - The Google key is a secret (STANDARDS §3.6): autoload off, write-only in the UI and REST, no part of it shown anywhere, deleted on Disconnect and always on uninstall. Google's host is a constant, so nothing can point the plugin at another server.
  - The config tag is JSON escaped for HTML; page keys and templates come from WordPress's own identifiers and are checked against `^[a-z0-9_:-]{1,40}$` before they are stored or shown.

**v0.2 (F9 to F11):** no new outside connection, no new personal data, no new route that writes without a login. The CSV holds only what the screen shows and is sent only to a signed-in administrator with a nonce; the consent setting makes the plugin send less, never more, and the plugin reads no cookie or consent record (the consent tool sets one property in the visitor's own browser). The privacy-policy text of `Lifecycle` gains one sentence when the option is on: that measuring waits for the visitor's agreement.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies both tables and sets `perfvitals_db_version` (failure shows on our screen, never a fatal); makes the secret and takes the versions snapshot, each only when none is stored, and records the set-up time the same way; schedules `Jobs\Daily`. Measuring stays off on a first activation and keeps its setting on a later one. Makes no request and shows no notice.
- **Upgrade:** versioned, idempotent migrations keyed on `perfvitals_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** removes every job's schedule, a waiting `Jobs\Record` included; its notes stay and are used by the next comparison. Keeps the tables, the options, the switch and the key. No tag is printed, and the collect route does not exist while the plugin is off. On reactivation `Jobs\Daily` is scheduled again, `PauseCheck` too if measuring was on, and the first sweep records what changed meanwhile as `found`.
- **Uninstall:** drops both tables, the event log, every option, the scheduled jobs and the plugin's group in Action Scheduler (its tasks and their history; other plugins' tasks are untouched). With "Keep data" ticked, the two tables and the event log stay; the Google key and the secret are deleted regardless.
- **Multisite:** as §11. Uninstall walks the network's sites 100 at a time in the request WordPress gives it. For a network too large to finish that way, the readme says to run `wp performant-vitals cleanup --network` first: it does for each site what uninstall does (honouring that site's "Keep data"), then sets the network option `perfvitals_cleaned`. While that option is set the plugin is dormant on every site: no table is created, the F5 hooks record nothing, no job runs, every WP-CLI command but `cleanup` stops with exit code 1 and the line below, and the screen shows only "The plugin's data was removed from this network. Delete the plugin, or deactivate and activate it again to start over." Front-end pages need no check of the option: `cleanup` removed each site's switch, so measuring is off and no tag is printed. Uninstall skips the walk and deletes the option; activating the plugin again clears it.

**v0.2:** no schema change, so `perfvitals_db_version` stays as it is and no migration runs. The new option is read with a default and removed on uninstall (§9). Deactivation and uninstall are unchanged.

**v0.3:** one migration adds the TTFB and FCP columns to the samples table. It is versioned and idempotent (CORE C12), and `perfvitals_db_version` goes up by one. The clear button and the summary email add no table or column. Their options are read with a default and removed on uninstall, as in v0.2. The clear button deletes measurements only, so it leaves the change log, notes, Google figures and settings as they are. Deactivation removes the email's and the weekly refresh's schedules with the others.

## 15. Open questions

1. **The built size of `vitals.js`.** The budget is 4,096 bytes gzipped. The library's own pages give the standard build as about 2K or about 3K compressed with Brotli, depending on the version (§16), and only three of its five functions are imported. *The developer of the first F1 issue records the gzipped size in the build's size check. If it is over, they report the sizes on that issue before cutting anything.*
2. **Which `web-vitals` version to pin.** The pages read on 2026-12-19 show 4.2.4, 5 and 6.2.x (§16). *The developer pins the latest stable release when F1 is built, and names the version and licence in the readme and in a comment in `assets/src/vitals.js`.*
3. **The order of events at the first hide.** The library reports CLS and INP when the page is hidden, and our listener sends at the same moment; its README's batching example is the model. *The developer confirms in Chromium, Firefox and WebKit that the values reported at the first hide are in the one message, before the F1 Playwright spec is written.*
4. **Google's exact answers for a wrong key, a disabled API, a restricted key and a used-up quota** (status codes and `status` strings), and whether the CLS p75 arrives as a string. The documentation read gives only the 404 body. *Recorded from real calls with a test key into the lab, as the first task of milestone 4. Until then F7's tables group them by status code, which is all the code needs.*
5. **The exact names of Google Cloud's screens** for the key instructions. *Checked against the console when the F7 instructions are written.*
6. **The address format of a PageSpeed Insights report for a URL.** *Checked by hand when the Pages row action is built; without a working format the action is left out.*
7. **The guide addresses for "Learn more" links.** Until a guide exists, no link is shown.
8. **v0.2: does the consent check fit in `vitals.js`?** F11 adds one property read to the script, a few dozen bytes. *The developer of F11 records the gzipped size against the 4,096-byte budget, as open question 1 asks of F1, and reports on the issue if it is over.*
9. **v0.2: what a consent tool needs from the owner.** F11 gives one property, `window.perfvitalsConsent`, and names no consent tool; the readme's FAQ is to show the one-line snippet. Which tools can set a property on each page, and how, is not known from anything in this document. *Answered by the readme author from the tools' own documentation; until then the screen shows only the property.*
10. **v0.2: which pages the Chart row action suits.** A page needs 20 samples of a metric in 7 days to draw a point, which small sites' pages may rarely reach. *Looked at with the first users' sites; until then the chart says "Not enough visits yet (n of 20)".*
11. **v0.3: does TTFB and FCP fit in `vitals.js`?** Two more metrics add a few hundred bytes to the script. *The developer of the first v0.3 metric issue records the gzipped size against the 4,096-byte budget before the migration is written, and reports on that issue if it is over.*

## 16. Sources

- Insights from Google PageSpeed: https://wordpress.org/plugins/google-pagespeed-insights/ (version 5.0.1, installs, ratings by star, requirements, features, FAQ, changelog; page copy of 2026-12-18). Last-updated date 2026-10-14 from factory `research/performant-core-web-vitals-monitor.md` (API, 2026-12-06). Its support forum, first page: https://wordpress.org/support/plugin/google-pagespeed-insights/ (page copy of 2026-10-08), and the threads and reviews linked in §3 (read 2026-12-19).
- Site Kit by Google: https://wordpress.org/plugins/google-site-kit/ (version 1.194.0, installs, ratings by star, description; page copy of 2026-12-19).
- Helper Lite for PageSpeed: https://wordpress.org/plugins/helper-lite-for-pagespeed/ (version 3.2.3, installs of 3,000+, ratings, features, changelog date 2026-08-24; page copy of 2026-09-22). Installs of 2,000+ from the factory research (API, 2026-12-06).
- Total CrUX: https://wordpress.org/plugins/total-crux/ (page copy of 2026-12-14). Core Web Vitals – Real User Monitoring (RUM): https://wordpress.org/plugins/core-web-vitals-real-user-monitoring-rum/ (page copy of 2026-12-01). Rayetun Site Monitor: https://wordpress.org/plugins/rayetun-site-monitor/ (page copy of 2026-10-13). Mudrava RUM: https://wordpress.org/plugins/mudrava-rum/ (page copy of 2026-11-11).
- The two forum threads outside wordpress.org in §3: https://generatepress.com/forums/topic/sudden-drop-in-speed-on-web-core-vitals/ and https://groups.google.com/a/chromium.org/g/chrome-ux-report/c/lBnCtyvYYEc (read 2026-12-19).
- Core Web Vitals, their "good" targets and the 75th percentile: https://web.dev/articles/vitals (read 2026-12-19; the page is dated 2024-10-31).
- `web-vitals` library: https://github.com/GoogleChrome/web-vitals (Apache-2.0; `onLCP`, `onINP`, `onCLS`; thresholds 2500/4000 ms, 200/500 ms, 0.1/0.25; browser support per metric; when values are reported; the batching example; "~3K, brotli'd" and version 5 in its examples; page copy of 2026-11-20). https://npmjs.com/package/web-vitals (version 4.2.4 and "~2K, brotli'd" on a stored copy of unknown date). Versions 6.2.1 to 6.2.3 appear in unpkg.com's listing (search result, 2026-12-19).
- Chrome UX Report API: https://developer.chrome.com/docs/crux/api (`queryRecord`, the key as a query parameter, form factors, metric names, 28-day window, daily update, 150 queries a minute per Google Cloud project at no charge; read 2026-12-19). The 404 `NOT_FOUND` body for no data: https://developer.chrome.com/docs/crux/guides/crux-api (page copy of 2026-12-18).
- Chrome UX Report History API: https://developer.chrome.com/docs/crux/history-api (`queryHistoryRecord`, 25 periods by default and 40 at most, weekly periods of 28 days, `null` for periods without data, the quota shared with the daily API; read 2026-12-19).
- Who and what Google's data covers (enough visitors, the number not disclosed; Chrome on desktop and Android only; query strings removed): https://developer.chrome.com/docs/crux/methodology (read 2026-12-19).
- PageSpeed Insights API, whose page says its real-world data is planned to be discontinued in favour of the Chrome UX Report API (why F7 calls the latter): https://developers.google.com/speed/docs/insights/v5/get-started (read 2026-12-19).
- `navigator.sendBeacon` (an asynchronous POST; `visibilitychange` recommended over `unload`): https://developer.mozilla.org/en-US/docs/Web/API/Navigator/sendBeacon (read 2026-12-19).
- `upgrader_process_complete` (its `type`, `plugins` and `themes` data; the old code runs when the plugin being updated is the one listening): https://developer.wordpress.org/reference/hooks/upgrader_process_complete/ (read 2026-12-19).
