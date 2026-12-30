# Roadmap

**Now: v0.1, then v0.2, then v0.3.** v0.3 is SPEC §7's "Scope of v0.3", decided on #188 (2026-12-30). v0.1 is the free scope in SPEC §7 and every **v0.1** row of the parity table in SPEC §4. v0.2 is the second version, written from SPEC's *later* lines (SPEC §7, "Scope of v0.2", and flows F9 to F11). **v0.2 issues do not wait for a v0.1 release** (Mike, 2026-12-25). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order, v0.1:** Milestone 1: `Lifecycle`, the two tables, the vitals lab (§12), F1 and F2. Milestone 2: F3, F4, and from F8 the screen with its switch, Test, status header and the Overview, Pages and Templates tabs. Milestone 3: F5, F6, the Changes tab, WP-CLI, Copy diagnostics and the multisite suite. Milestone 4, last: F7, which adds the Google tab, the "Ask Google about this page" row action and `wp performant-vitals google refresh`.

**Build order, v0.2** (after the v0.1 milestones they use; none needs a release):
- **Milestone 5: F10, Download CSV.** Needs the Pages and Templates tabs (milestone 2) and the `list` rows of F8 (milestone 3). It adds `Admin\Export` and its tests.
- **Milestone 6: F9, a chart per page.** Needs `Admin\Timeline` and the change log (milestone 3). It adds `Admin\PageChart`, the `Store` read, the Chart row action and the `page-chart` scenario.
- **Milestone 7: F11, Wait for consent.** Needs F1 (milestone 1) and the screen's `POST /settings` (milestone 2). It changes `Front\Tag` and `vitals.js`, so its size check against the 4,096-byte budget comes first (SPEC §15.8).

**Build order, v0.3** (after v0.2; `priority:3` banked work; none needs a release). The planner files one build issue per item when the flows are written, as for F9 to F11:
- **Milestone 8: TTFB and FCP** (the migration in SPEC §14, after the size check in SPEC §15.11).
- **Milestone 9: the clear button** (`wp performant-vitals clear --yes` too).
- **Milestone 10: the weekly summary email,** off until switched on, and the weekly Google refresh of the site's figures, off until switched on.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (webhooks; in the Pro repo, once v0.1 ships).
