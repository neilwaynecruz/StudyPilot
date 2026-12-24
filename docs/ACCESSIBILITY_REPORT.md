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
