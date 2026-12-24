# StudyPilot — Accessibility & Performance Summary (Phase 7)

## 1. Accessibility Highlights (WCAG 2.2 AA Practical Target)
- Skip link (`Skip to content`), semantic `<main>`/`<nav>`/`<aside>`/`<h1>` hierarchy across pages.
- Visible `:focus-visible` accent rings, `aria-label` on icon-only controls, `aria-current="page"` on active navigation.
- `ModalDialog` exposes `role="dialog"`, `aria-modal="true"`, and `Escape` close; password visibility toggles on Auth forms.
- Flashcard Practice supports keyboard shortcuts (`Space` reveal, `H` hint, `1–4` rating) disabled inside form inputs.
- 28-day heatmap provides `role="img"` + descriptive `aria-label` summary.
- Dual-theme contrast & `@media (prefers-reduced-motion: reduce)` respected globally.

## 2. Limitations / Remaining Manual Checks
- Full screen-reader walkthrough (NVDA/VoiceOver) and extreme viewport audits (`320px`, `1920px`) were **not** exhaustively executed manually.
- Full WCAG 2.2 AA legal compliance is not claimed without third-party/assistive-technology testing.

## Phase 7.5 checks

Chromium confirmed the Milestones heading in the accessibility tree, keyboard Escape dismissal of mobile navigation, and a static dashboard when the system requested reduced motion. The new preference persisted across reload. Screen-reader status text accompanies route progress and skeletons, and milestone statuses use words with color. Dashboard and Milestones fit the eight target viewport widths during their checks. Native assistive technology and cross-browser verification are still open. [WCAG status-message reference](https://www.w3.org/WAI/WCAG22/Understanding/status-messages.html)

The tested semantic tone pairs had minimum text contrast of **5.70:1** in Light Mode and **7.10:1** in Dark Mode on canvas and content surfaces.
