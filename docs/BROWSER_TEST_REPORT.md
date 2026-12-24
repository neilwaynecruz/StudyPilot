# StudyPilot — Browser Test Report (Phase 5)

## 1. Test Environment
- **URL:** `http://127.0.0.1:8000` (Laravel `artisan serve` + Vite production build, MySQL 8.4 `studypilot`)
- **Tool:** Built-in Chromium browser QA subagent
- **Viewports:** `1280×800` (desktop) and `390×844` (mobile)
- **Themes:** Light Mode and Dark Mode
- **Console / Network:** `0` console errors, `0` failed HTTP requests (`>= 400`) across all tested views.

## 2. Initial QA Pass & Fixes
| Defect Found | Root Cause | Fix & Re-verification |
| --- | --- | --- |
| `/focus` reset to `25:00` on reload | `restoreTimer()` ran after async API `await` | Moved `restoreTimer()` synchronously to top of `onMounted()`; **PASS** (resumed running `24:56`→`24:55` and paused `24:54` across reload; Reset returned `25:00`). |
| Mobile sidebar `X` & resize to `1280px` left empty rail | Tailwind v4 `translate` + `fixed lg:sticky` transition glitch | Replaced with explicit `hidden lg:flex` / `flex`; **PASS** (`X` closed immediately on `390px`, desktop rail restored at `238×800` on resize without reload). |
| Staggered Light ↔ Dark contrast flicker | CSS transitions animated surfaces/text at different speeds | Added `.theme-switching` atomic reflow flush in `useTheme.js`; **PASS** (crisp switch in both directions). |
| `/tasks` filter select wrapped at `1280px` | Tight 6-col grid forced `"Sort: Study load"` onto 2 lines | Updated to 12-col `h-10` row with `"Sort: Load"`; **PASS** (all 5 controls aligned at `height: 40px`, search icon centered). |
| `/focus` missing `<h1>`, `/reviewers` bottom line clipped | Missing heading; `line-clamp-4` cut monospace descender | Added `<h1>Focus mode</h1>` and clean `max-h-[104px] overflow-y-auto`; **PASS**. |

## 3. Verified Pages & Workflows
- Landing Page (`/`) — Light & Dark rendering, header theme toggle: **PASS**
- Auth (`/login`) — demo sign-in & redirect to `/dashboard`: **PASS**
- Dashboard (`/dashboard`) — KPIs, 7-day study bar chart, completion bar, risk row, flat priority queue, subject health, doughnut chart, deadlines, alerts (Light & Dark): **PASS**
- Tasks (`/tasks`) — 12 flat rows, search, aligned filter/sort toolbar, no overflow: **PASS**
- Subjects (`/subjects`), Reviewers (`/reviewers` weak topics banner), Study Sessions (`/study-sessions`), Study Plan (`/study-plan`), Calendar (`/timeline` Timeline + Month toggle), Analytics (`/analytics` 4 charts + milestones in Light & Dark): **PASS**
- Settings (`/settings`) — Light / Dark / System radio buttons toggle `html.dark` and persist on reload: **PASS**
- Mobile (`390×844` on `/dashboard`) — zero horizontal overflow, drawer open/close, resize recovery: **PASS**

## 4. Not Tested in Browser Pass
- Account registration + password change UI end-to-end (covered by PHPUnit feature tests on MySQL).
- Creating/editing/deleting a task, subject, reviewer, or session through modal forms in browser (covered by PHPUnit feature tests on MySQL).
- `320px` and `1920px` extreme viewports, and OS-level `prefers-color-scheme` live toggle.
- Manual screen reader / full tab-order keyboard walkthrough.

## 5. Automated Checks Alongside Browser QA (Phase 5)
- `npm run build` — `1.44s`, zero warnings (`app-*.js` `189.24 kB` / `70.56 kB` gzip).
- MySQL `studypilot_test` PHPUnit suite — **`15 passed, 88 assertions (3.49s)`**.
- `php vendor/bin/pint --test` — **`passed`**.

## 6. Phase 6A Live Browser QA (`http://127.0.0.1:8000`)
- **Viewports:** `1280×800` desktop & `390×844` mobile (`/study-plan`)
- **Themes:** Light & Dark modes
- **Console / Network:** `0` console errors, `0` failed HTTP requests (`>= 400`)

### Verified Phase 6A Flows
- `/settings#availability`: Mon–Fri `19:00–21:30` & Sat `10:00–13:00` (`Weekly: 15h 30m`) rendered; added/reloaded/deleted temporary date exception (`2027-01-07`, `19:00–21:00`, `Unavailable`); study preferences inputs rendered cleanly — **PASS**
- `/study-plan`: 7d (`Overloaded`, `139.3%`, 6 shortfalls) & 14d (`Manageable`, `79.1%`) forecasts toggled cleanly; **Generate plan** preview modal (`Allocated 11h 11m`, `Unallocated 5h 2m`, `Preserved locked 0`, 16 blocks); **Accept & save schedule**; Lock/Unlock toggle; **Reschedule** diff modal (cancelled cleanly); Dark mode contrast/borders verified; `390×844` mobile had zero horizontal overflow — **PASS**
- `/focus?study_block_id=1&minutes=45&task_id=1`: Linked study block note shown, `IT 304 · VLSM Subnetting Lab Worksheet` pre-selected, timer set to `45:00` — **PASS**
- `/timeline` Month view (Dark): Dashed green study block pills rendered alongside solid deadline pills; `Show study blocks` checkbox toggled cleanly — **PASS**
- `/dashboard` (Light): Concise 7-day forecast strip (`Overloaded · 140.2% · 6 deadline shortfalls`) & `2 blocks today` indicator rendered cleanly — **PASS**
- `/analytics` (Light): `Planning execution` rendered cleanly (`Planned blocks: 11h 11m`, `Actual logged: 21h`, `Completed / missed: 0 / 0`, `Block completion rate: Insufficient data`) — **PASS**
- `/subjects`: Archive confirmation modal warned that archiving `Computer Networking` cancels `4` future scheduled study blocks (in-progress block `20:10` kept because `scheduled_start < now()`); moved to Archived view and restored cleanly — **PASS**

### Phase 6A QA Defects Fixed & Re-verified
| Defect Found | Fix & Re-verification |
| --- | --- |
| `/study-plan` header controls wrapped onto 2 rows at `1280×800` | Switched header to `lg:flex-row lg:items-end`, `min-w-0` heading, and `lg:flex-nowrap whitespace-nowrap shrink-0` actions; rebuilt & re-verified single horizontal row at `1280×800` — **PASS** |
| `/subjects` `View archived` empty state showed `"No subjects yet"` + Add button | Added archived-specific copy (`"No archived subjects"`) and hid Add CTA when `showArchived` is active; rebuilt & re-verified — **PASS** |

### Not Tested in Phase 6A Browser Pass
- Completing a study block directly inside Focus Mode end-to-end (covered by PHPUnit `PlanningPhase6ATest`).
- Submitting a stale plan acceptance (`409 Conflict`) in browser UI (covered by PHPUnit `PlanningPhase6ATest`).
- Editing a study block's time/duration manually via API/UI after creation.
- Demo DB restored after QA (`VLSM Subnetting Lab Worksheet` → `In Progress` 35%, 5 active subjects, 6 availability windows, 0 temporary QA plans/blocks).
