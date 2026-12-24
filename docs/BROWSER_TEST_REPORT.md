# StudyPilot — Browser Test Report (Phases 5–12)

## Phase 12 Live Chromium QA (Smart Recovery & Adaptive Study Planning)
- **URL:** `http://127.0.0.1:8000` (Laravel `artisan serve` + Vite production build, MySQL 8.4 `studypilot`)
- **Viewports Verified:** Desktop `1440×900`, Laptop `1280×800`, Mobile `390×844`
- **Themes Verified:** Light Mode and Dark Mode
- **Console / Network:** `0` console errors; `0` uncaught page errors; `0` post-login HTTP `>= 400` responses (1 expected pre-login `GET /api/me` `401` before Guest Demo sign-in).
- **Verified Workflows (Isolated Guest Demo Workspace — Maya Santos DB untouched):**
  - `/dashboard` (Light `1440×900`): Calm **Schedule recovery** strip (`Deadline at Risk · 1 missed block · 1h`) linking to `/recovery` — **PASS**
  - `/recovery` (`Plan recovery` tab, Light `1440×900` + Dark `1280×800` + Mobile Dark `390×844`): Status hero (`Remaining work: 4h 2m`, `Open capacity: 6h 55m`, `58.3%`), missed activity resolution list (`VLSM Subnetting Lab` with `Already done` & `Dismiss`), switching across all 4 strategies (`Balanced`, `Deadline-First`, `Light`, `Focused`), before-vs-after daily workload bars, preserved locked block (`SQL Normalization Exam · Dec 26 · 1h`), inline `Adjust` time/duration edit (`35m -> 30m`), `RecoveryApprovalDialog`, and `POST /api/recovery/accept` (`HTTP 200`) — **PASS**
  - `/recovery` (`History & outcomes (1)` tab): 6-metric outcomes strip (`Plans applied: 1`, `Blocks pending: 8`, `Rescheduled time: 3h 17m`) and live history entry — **PASS**
  - Integrated Modules: `/study-plan` (`Recovery` button + calm `Recovery` `tone-safe` badges + untouched locked block), `/timeline` (`Month` view showing recovery & locked blocks), `/weekly-review` (`Recovery plans / blocks completed: 1 · 0/3` + link), `/tasks/{id}` (`Remaining effort: 1h 24m`), and `/analytics` (**Schedule recovery outcomes** panel after post-QA fix below) — **PASS**
  - Responsive overflow checks (`1440×900`, `1280×800`, `390×844`): `0` overflowing controls and clean mobile drawer toggle — **PASS**
- **Defect Caught & Re-verified Live:**
  - `AnalyticsPage.vue` initially read `recRes.data` instead of `recRes.data?.data` and mismatched `outcomes` field names (`plans_accepted`, `recovery_blocks_pending`, `workload_rescheduled_minutes`). Fixed, rebuilt (`npm run build`), and re-verified on `http://127.0.0.1:8000/analytics` (`Plans applied: 1`, `Recovery blocks completed / pending: 0 / 8`, `Workload rescheduled: 3h 17m`, `0` errors) — **PASS**
- **Not Tested Live in Chromium (Covered by MySQL PHPUnit Suite):**
  - Triggering a `409 Conflict` stale fingerprint race and `idempotency_key` replay in the browser UI (verified in `RecoveryApprovalPhase12DTest`).
  - Completing a recovery block end-to-end inside Focus Mode (verified in `PlanningPhase6ATest` & `RecoveryApprovalPhase12DTest`).

---

## Phase 11 Live Chromium QA (Learning Intelligence & Topic Mastery)
- **URL:** `http://127.0.0.1:8000` (Laravel `artisan serve` + Vite production build, MySQL 8.4 `studypilot`)
- **Viewports Verified:** Desktop `1280×800`, Mobile `390×844`, Mobile `320×568`
- **Themes Verified:** Light Mode and Dark Mode
- **Console / Network:** `0` console errors; `0` post-authentication HTTP `>= 400` responses (1 expected pre-login `GET /api/me` `401` on `/login` before demo launch).
- **Verified Workflows:**
  - Isolated demo launch (`POST /api/demo/start`) → `/dashboard` compact **Learning Intelligence** strip (`2/4 topics on track`, `VLSM & Subnetting` priority link): **PASS**
  - `/learning-intelligence` in Light & Dark modes: Priority Insight hero, semi-circular `MasteryArcGauge` (`50%`, `2 of 4 measured`), 4-stat summary strip, **Hierarchy ↔ At a glance** chip toggle, `TopicDetailDrawer` (dimension bars, 4-segment attempt strip, confidence mismatch alert *"Your confidence is higher than your recent results."*), 30-day Mastery Trend chart, Recent learning evidence feed: **PASS**
  - `/subjects` & `/subjects/:id`: Connected `TopicTree` with `MasteryBadge` + live creation of `"Routing Protocols"` topic (`HTTP 201`) persisting cleanly into `/learning-intelligence`: **PASS**
  - `/exam-prep` (`3NF & BCNF Strong 98%` badge), `/analytics` (actionable topic recommendations + gap summary), `/study-plan` (`Topic review priorities` strip): **PASS**
  - Responsive overflow checks at `1280×800`, `390×844`, and `320×568`: `0` overflowing elements after layout settle: **PASS**
- **Visual Polish Fixes Applied Post-Audit:**
  - Added `lg:sticky lg:top-20` + `lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto` to `TopicDetailDrawer` column on `/learning-intelligence` so the drawer heading & close button clear the `h-14` sticky top bar when scrolled.
  - Refactored `/exam-prep` add-coverage-topic controls into a clean 2-row responsive layout so `<select>` labels and topic inputs never wrap or truncate at `1280×800`.
  - Added `w-full overflow-hidden` on the Chart.js container wrapper in `LearningIntelligencePage.vue` to prevent transient horizontal scroll during viewport resize.

---

## 1. Test Environment (Phase 5 Baseline)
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

## 7. Phase 6B Live Browser QA (`http://127.0.0.1:8000`)
- **Viewports:** `1280×800` desktop & `390×844` mobile (`/flashcards/practice`)
- **Themes:** Light & Dark modes
- **Console / Network:** `0` console errors; `1` transient `401` on `/api/me` during initial tab navigation to `/flashcards/practice?mode=free` before re-sign-in (`0` failed requests on all pages after login).

### Verified Phase 6B Flows
- `/dashboard` (Light): Compact learning strip (`8 flashcards in daily queue`, `3 overdue`, `1 upcoming exam`, `Exam prep`, `Start recall`) below 7-day forecast — **PASS**
- `/flashcards`: 3 seeded decks + top daily queue summary (`Due today 8`, `Overdue 3`, `New quota left 20 / 20`, `Est. duration 8m`), `Cards` tab (9 cards with state badges & actions), `Retention` tab (`66.7%` self-rated recall, states, rating distribution, formula, weak topics), `New card` modal w/ `Preview` toggle — **PASS**
- `/reviewers`: `+ Card` action present on all 7 reviewer cards — **PASS**
- `/flashcards/practice?mode=free`: Hint toggle, `Show answer`, 4 rating buttons, `Good` logged `"Recorded as practice — scheduled review date unchanged."`, Dark mode (`1280×800`), mobile (`390×844`, 2×2 buttons, zero overflow), `End session & save` summary — **PASS**
- `/exam-prep` (Dark): `Cryptography Midterm Exam` with 3 coverage topics, 5 transparent indicators (`33%`, `67%`, `—`, `3 / 0`, `9h 37m`), preparation notes — **PASS**
- `/analytics` (Light): `Recall & retention (30d)` section directly below `Planning execution` — **PASS**
- `/settings#availability`: `New cards / day` (`20`), `Review target / day` (`60`), `Est. min / card` (`1`) — **PASS**

### Minor Observation & Cleanup
- `Cards` tab rows open card preview via the `Edit` modal's `Preview` toggle rather than a separate per-row preview button.
- Temporary free-practice QA session removed after testing (`free_sessions_removed: 1`; `decks: 3`, `cards: 9`, `scheduled_reviews: 6`, `exams: 1`).

### Not Tested in Phase 6B Browser Pass
- Completing a scheduled review session end-to-end and verifying `interval-v1` DB updates via UI (covered by `SpacedRepetitionServiceTest` & `LearningPhase6BTest`).
- Triggering `409 Conflict` on stale `expected_version` and reload-recovery mid-session in browser (covered by `LearningPhase6BTest`).

## 8. Phase 6C Live Browser QA (`http://127.0.0.1:8000`)
- **Viewports:** `1280×800` desktop & `390×844` mobile (`/scenarios`)
- **Themes:** Light & Dark modes
- **Console / Network:** `0` console errors; `1` pre-login `401` on `/api/me` before sign-in (`0` failed requests afterward).

### Verified Phase 6C Flows
- `/scenarios` (Light & Dark `1280×800`, mobile `390×844`): Non-mutation banner, added `"QA Hypothetical Lab"` (`4h`, due `2026-12-28`) → required time `13h 48m → 17h 48m` (`+4h`), shortfall `+4h`, deadline shortfalls `6 → 7` (`+1`); `Reset` returned deltas to `0m`; Dark mode contrast crisp; zero horizontal overflow on `390×844` — **PASS**
- `/analytics` (Dark `1280×800`): `Study behavior & consistency` (`14/30/90` selector), 28-day study activity heatmap, historical effort-estimation insights, `Actionable recommendations`; switching `30d → 14d` updated consistency (`40% → 50%`) and unlinked time (`18h 25m → 11h 15m`) — **PASS**
- `/weekly-review` (Light `1280×800`): Academic, Study, Planning, Learning (`Scheduled reviews: 9`, `Free practice (separate): 0`), Upcoming week outlook, Private reflection; `Previous week` / `This week` navigation worked; saved/reloaded/cleared reflection (`reflections=0` after cleanup) — **PASS**
- `/dashboard` & `/study-plan`: `Simulator` and `Weekly review` links visible on Dashboard; `Simulate` button aligned cleanly on single desktop row on `/study-plan` — **PASS**

### Phase 6C QA Fixes Applied
- `WeeklyReviewPage.vue`: added space between `"ahead."` and `"flashcard(s)"`.
- `BehaviorAnalyticsService.php`: fetched dedicated 28-day slice for heatmap so switching to `Last 14 days` never truncates the 28-cell grid count.

## 9. Phase 7 Security, Isolated Demo & Privacy Smoke QA (`http://127.0.0.1:8000`)
- **`/login`:** Demo button reads `"Try isolated interactive demo"` (`"Private temporary workspace · expires in 24h"`); hardcoded `demo@studypilot.test` credentials removed from UI — **PASS**
- **Ephemeral Demo Workspace (`/dashboard`):** Signed in as `"Guest Demo"` (`demo-<uuid>@studypilot.local`) with isolated sample subjects/tasks/flashcards — **PASS**
- **`/settings` Privacy & data:** `Export JSON` (`GET /api/account/export`) returned `200`; `Delete my account` (`DELETE /api/account`) deleted the ephemeral workspace (`200`) and redirected to `/` — **PASS**
- **Console / Network:** `0` console errors, `0` HTTP `>= 400` responses across all steps.

## 10. Phase 8 Botanical Academic Visual & Responsive QA (`http://127.0.0.1:8000`)
- **Viewports:** `1280×800` desktop, `390×844` mobile, and `320×568` compact mobile
- **Themes:** Light & Dark modes
- **Console / Network:** `0` console errors, `0` HTTP `>= 400` responses across all tested views.

### Verified Phase 8 Views
- Landing (`/` Light): Botanical hero, frosted workspace preview, isolated demo CTA — **PASS**
- Dashboard (`/dashboard` Light & Dark, `1280×800`, `390×844`, `320×568`): Botanical hero banner + `"Good evening, Maya."` subtle gradient greeting + floating translucent `"Up next"` panel + Weekly study goal circular ring (`37%`) + 7-day study rhythm bars + 3-tile ivory botanical glance strip + Today's next steps + Subject progress + Workload outlook — **PASS** (`0` horizontal overflow even at `320×568`)
- Focus Mode (`/focus` Light & Dark): Serene botanical pine horizon stage, translucent mode tabs, tabular monospace timer — **PASS**
- Milestones (`/milestones` Dark), Study Plan (`/study-plan`), Flashcards (`/flashcards`), Simulator (`/scenarios`), Settings (`/settings`): Consistent Botanical Academic tokens, readable contrast, zero horizontal overflow — **PASS**

### Post-Critique Visual Polish Applied
- Lowered & softened center-left pine silhouettes in `BotanicalHorizon.vue` (`opacity="0.46"`, shifted down below hero copy line) to keep subtitle legibility crisp across desktop widths.

## Phase 7.5 Chromium verification

Chromium used the Vite production bundle and a dedicated local MySQL 8.4.3 database. Sixteen authenticated modules loaded in Light Mode at 1440 px and Dark Mode at 390 px. The dashboard and milestone pages were also checked at 320, 360, 390, 768, 1024, 1280, 1440, and 1920 px. No horizontal overflow was observed in those checks.

| Journey | Evidence |
| --- | --- |
| Registration and checklist | Registered a new student with a Unicode name, hid the optional checklist, refreshed, and restored it from Settings. |
| Task and milestone | Created and completed a real task through Vue, saw the award, reloaded without replay, and opened a filtered milestone detail. |
| Slow navigation | Delayed the actual lazy-route chunk. The indicator appeared and cleared after switching to a different destination. |
| Focus | The empty timer was rejected. A running timer was recovered after reload using a controlled clock advance. It saved one minute of study. |
| Learning | Opened a scheduled deck, showed the answer, rated the card and reached the session summary. |
| Planning | Generated a proposal, changed the underlying task, saw the expected 409 and recovery copy, then accepted the fresh plan. |
| Decision support | Submitted a what-if scenario from the browser, checked that its hypothetical task was absent afterward, and opened Weekly Review. |
| Interrupted network | Forced a calendar request to fail and recovered with the page’s retry button. |
| Appearance and accessibility | Checked the Milestones heading, system Dark Mode, Light Mode, reduced motion, the saved motion switch, and Escape dismissal of the mobile drawer. |
| Account isolation | Signed out across two tabs, started an isolated demo, and confirmed the original student’s subject was absent. |

The run reported no uncaught browser exceptions. The stale-plan test intentionally returned HTTP 409, and the calendar retry used an intentional network failure.

[Baseline dashboard](phase75/baseline-dashboard-light.png) · [Updated dashboard, light](phase75/dashboard-light.png) · [Dashboard, dark mobile](phase75/dashboard-dark.png) · [Milestones, light](phase75/milestones-light.png) · [Milestones, dark mobile](phase75/milestones-dark.png) · [Celebration](phase75/milestone-celebration.png)
