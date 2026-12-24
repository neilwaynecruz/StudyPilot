# StudyPilot — Design System (Phase 5)

## 1. Visual Direction
**Editorial Academic Workspace** — calm, warm, disciplined software inspired by the clarity of modern productivity tools without decorative AI-style noise.
- **Light Mode:** Warm linen canvas (`#F4F1EA`), crisp ivory rail (`#FCFBFA`), pure white working surfaces (`#FFFFFF`), deep warm ink (`#181B18`), deep study-green accent (`#176A58`).
- **Dark Mode:** Low-glare charcoal-graphite (`#141517` base, `#191B1E` rail, `#1E2024` surface, `#26292F` subtle), warm off-white text (`#EFEEE9`), muted sage-emerald accent (`#73B38D`). No pure black, no neon, no heavy glows.

## 2. Semantic CSS Tokens (`resources/css/app.css`)
Integrated with Tailwind CSS v4 via `@custom-variant dark (&:where(.dark, .dark *));` and `@theme inline`.

| Role | Light | Dark | Utility |
| --- | --- | --- | --- |
| Canvas | `#F4F1EA` | `#141517` | `bg-canvas` |
| Sidebar | `#FCFBFA` | `#191B1E` | `bg-sidebar` |
| Surface | `#FFFFFF` | `#1E2024` | `bg-surface` |
| Subtle / Hover | `#EFECE4` | `#26292F` | `bg-subtle` |
| Muted / Track | `#E3DED3` | `#32363D` | `bg-muted` |
| Border | `#E4DFD5` | `#2B2F36` | `border-line` |
| Border Strong | `#D0C9BC` | `#3B4049` | `border-line-strong` |
| Text Primary | `#181B18` | `#EFEEE9` | `text-fg` |
| Text Secondary | `#4D544E` | `#B7B8B1` | `text-fg-secondary` |
| Text Muted | `#686F68` | `#8E9089` | `text-fg-muted` |
| Brand Accent | `#176A58` | `#73B38D` | `bg-accent` / `text-accent` |

Semantic status classes: `.tone-danger`, `.tone-warn`, `.tone-orange`, `.tone-safe`, `.tone-info`, `.tone-review`, `.tone-neutral` (all verified with readable foreground/background contrast in both themes).

## 3. Typography
- **Display / Headings:** `Bricolage Grotesque` (selective use on page titles, hero, key metrics)
- **Body / UI:** `DM Sans`
- **Monospace:** `JetBrains Mono` (timers, subject codes, raw points, dates/counts)
- No ALL-CAPS tracked eyebrow clutter above headings. Active-voice, sentence-case UI copy throughout.

## 4. Theme Architecture (`useTheme.js` + `app.blade.php`)
- Preferences: `light` | `dark` | `system` persisted in `localStorage` (`studypilot_theme`).
- Inline pre-paint script in `resources/views/app.blade.php` sets `.dark`, `color-scheme`, and `<meta name="theme-color">` before Vue mounts (zero wrong-theme flash).
- `applyTheme(true)` applies `.theme-switching` for one frame and flushes styles synchronously so toggling Light ↔ Dark is crisp with zero staggered contrast flicker.
- `matchMedia('(prefers-color-scheme: dark)')` listener updates dynamically when `system` is active.
- Chart.js colors, gridlines, ticks, legends, and tooltips pull directly from `chartThemeColors()` reactive to `isDark`.

## Brand assets

The Guided Monogram pairs a continuous, directional S with an outlined StudyPilot wordmark. The horizontal logo in navigation, auth screens, and the sidebar uses the accent and foreground tokens. See the [brand guidelines](BRAND_IDENTITY.md) for the editable master, usage rules, and downloadable assets.

## 5. Core Components & Patterns
- `.panel` / `.panel-interactive`: restrained `12px` radius, hairline `1px` border, minimal elevation.
- `.btn-primary`, `.btn-secondary`, `.btn-ghost`, `.input-field`: unified `9px` radius and visible `:focus-visible` accent rings.
- Flat list architecture (`Dashboard` priority queue & `Tasks` page) favored over repetitive nested card grids.
- Accessibility: skip link (`Skip to content`), `role="dialog"` + `aria-modal="true"` + `Escape` handling, `aria-label` on icon buttons, `aria-current="page"` on active nav, password visibility toggles, and `@media (prefers-reduced-motion: reduce)`.

### Phase 7.5 product refinement

The dashboard uses a goal-first layout, semantic accents for study, learning and milestones, and the existing display, body and numeric typefaces. See [product experience](PRODUCT_EXPERIENCE.md), [motion design](MOTION_DESIGN.md) and [loading states](LOADING_STATES.md).
