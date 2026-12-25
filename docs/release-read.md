# Release read: v0.1 against SPEC

Commit read: `8bd14c6` (main, 2026-12-25). Read: `src/`, the main file, `uninstall.php`, against SPEC §6, §7 (parity table) and §8 to §14.

## Result

- No defect found in what was read that changes a "Must never" line.
- One finding, filed: [#129](https://github.com/Performant-Web/performant-core-web-vitals-monitor/issues/129), the Pages and Templates tables lose their column labels at 390 px.
- Nothing was fixed in this PR; the one finding is larger than a one-line fix.

## Security look

| Entry point | Capability | Nonce | Input | Output | SQL |
| --- | --- | --- | --- | --- | --- |
| REST `/measuring`, `/measuring/test-result`, `/settings`, `/changes/note` (POST and DELETE), Google routes | `Rest::allowed()` checks `Screen::capability()`; 409 on a cleaned network | REST cookie nonce | JSON read with typed checks | JSON | prepared |
| `POST /collect` (public by design, SPEC §13) | none; signature from `Signature::check` | n/a | body capped, page parts match `PageIdentity::PATTERN`, values bucketed | 204 | one prepared write per sample |
| Admin-post forms (`Screen::guard`) | checked first | `check_admin_referer` | `sanitize_*`, `absint` | escaped | prepared |
| Screen `$_GET` (window, device, template, rating, orderby, paged, tab) | `Screen::render` checks | read-only | whitelisted or sanitised | escaped | prepared |
| WP-CLI `performant-vitals` | the shell is trusted | n/a | not exhaustively read | | |

Every `$wpdb` call in `src/` either goes through `prepare()` or builds the SQL from our own table names. The only superglobal outside the screen's own whitelist is `$_SERVER['SERVER_SOFTWARE']` in diagnostics.

Not checked: the WP-CLI command bodies line by line; a multisite run by hand (covered by the PHPUnit multisite group only).

## "Must never" (SPEC §6)

| # | Proof |
| --- | --- |
| 1 | `Front/TagTest`; org `frontend-zero.spec`. By hand: with measuring off the Overview says "Measuring is off." |
| 2 | `StringsTest::test_no_string_names_a_cause` |
| 3 | `SchemaTest`, `SourceScanTest`, `no-identifiers.spec` |
| 4 | `no-identifiers.spec`, org `no-outbound.spec` |
| 5 | `fresh-install.spec`, org `no-outbound.spec`, `Crux/ClientTest` |
| 6 | `Crux/SavedTest`, `google.spec` |
| 7 | `BucketsTest::test_under_twenty_samples_has_no_figure`, `test_exactly_twenty_samples_has_a_figure`. By hand: INP and CLS showed "Not enough visits yet (0 of 20)" with no number or colour. |
| 8 | `SamplingTest`, `StoreTest` |
| 9 | `measure.spec`, the build's size check |
| 10 | `measure.spec` |

These rows rely on the named tests passing in CI; this read did not re-run them one by one (see `bin/check --gate` in the PR).

## Parity table (SPEC §4)

Every row marked "v0.1" has a screen or command: site cards, templates, pages with filters and rating, 90-day timeline, device filter, notes and change days (Changes tab), Google tab (key, Save), WP-CLI (`--format=csv`), diagnostics, strings in the text domain (org `textdomain.spec`). Rows marked "not doing" or "later" were checked for absence: no dashboard widget, posts column or admin-bar item was seen.

Not checked by hand: Google refresh and "Ask Google about this page" (no network; covered by `google.spec` with recorded answers); CSV from WP-CLI.

## Used by hand

Real Chromium through the dev stack, admin user, scenario `order` loaded with `tests/fixtures/vitals/load.php`. Screenshots were taken and looked at; they are not committed.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate (already active), Overview, measuring off | Notice "Measuring is off."; LCP card 1.5 s Good from 630 visits, INP and CLS "Not enough visits yet (0 of 20)"; three charts, mostly empty with one day of data | not opened |
| Switch measuring on (form) | Green notice "Measuring 100% of visits. 630 measured in the last 28 days."; Test button; "The measurement address answers." | not opened |
| Templates tab, measuring off | Three templates, figures and ratings, no flag text | Page does not scroll sideways, but the header row stays above stacked cells and the cells lose their labels ([#129](https://github.com/Performant-Web/performant-core-web-vitals-monitor/issues/129)) |
| Templates tab with scenario `order` | as above (this is that scenario) | as above |
| Pages tab | not opened | same label problem |
| Changes tab: add a note | not opened | Note added, "Note added." shown, listed under today with Delete; "Too soon to compare" shown |
| Google tab | not opened | Steps, privacy line, key field and Save fit; nothing cut off |
| Deactivate, reactivate, deactivate, `wp plugin uninstall --skip-delete` | n/a | After uninstall, no `perfvitals` option and no table remained |

One navigation to the Changes tab hit the 10-second timeout of the browser tool once; a reload took 60 ms, so it is not reproduced. The admin-bar avatar `ERR_NAME_NOT_RESOLVED` appeared on each page and is the sandbox, not a finding. The "—" line under a figure on the Overview and Templates tabs has no label; it is empty when no flag applies.

Not done by hand: a real visit by a logged-out visitor and a stored sample (the browser was logged in as staff, who are never measured; `measure.spec` covers it); the Pages tab and Overview at 390 px beyond the table check; Google tab at 1280 px; the Changes tab with a change day to compare; multisite.
