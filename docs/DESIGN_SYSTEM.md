# StudyPilot — Design System (Phase 8: Botanical Academic)

## 1. Visual Direction
**Botanical Academic + Editorial Productivity** — calm, refreshing, layered academic software combining soft mint-sage atmospheric depth, warm ivory floating surfaces, deep forest accents, and restrained warm amber/violet/coral semantic highlights.
- **Light Mode:** Soft mint-sage-to-warm-ivory atmospheric canvas (`#EAF2EC` base with radial `#D7ECE0` / `#F5F0E5` mist), translucent warm ivory rail (`rgba(252, 250, 245, 0.88)` + `backdrop-blur-md`), elevated ivory surfaces (`#FCFBF8`), deep forest ink (`#162922`), deep forest accent (`#226853`).
- **Dark Mode:** First-class deep botanical forest-charcoal (`#0F1614` base, `rgba(19, 28, 25, 0.90)` rail, `#17221E` surface, `#1F2D28` subtle), warm off-white text (`#EEF3EF`), luminous sage accent (`#7CC49E`). No pure black, no neon glare.

## 2. Semantic CSS Tokens (`resources/css/app.css`)
Integrated with Tailwind CSS v4 via `@custom-variant dark (&:where(.dark, .dark *));` and `@theme inline`.

| Role | Light | Dark | Utility |
| --- | --- | --- | --- |
| Canvas | `#EAF2EC` (+ radial mint/ivory) | `#0F1614` (+ radial pine) | `bg-canvas` |
| Sidebar | `rgba(252, 250, 245, 0.88)` | `rgba(19, 28, 25, 0.90)` | `bg-sidebar` |
| Surface | `#FCFBF8` | `#17221E` | `bg-surface` |
| Subtle / Hover | `#EFF4F0` | `#1F2D28` | `bg-subtle` |
| Muted / Track | `#DDE7E0` | `#293A34` | `bg-muted` |
| Border | `#D7E3DC` | `#253630` | `border-line` |
| Border Strong | `#BDD1C6` | `#354C44` | `border-line-strong` |
| Text Primary | `#162922` | `#EEF3EF` | `text-fg` |
| Text Secondary | `#435A51` | `#B1C0B8` | `text-fg-secondary` |
| Text Muted | `#657C73` | `#82968C` | `text-fg-muted` |
| Brand Accent | `#226853` | `#7CC49E` | `bg-accent` / `text-accent` |
| Secondary Highlights | Apricot `#EAA16B` · Gold `#EBCB6C` · Violet `#8A82B8` · Coral `#D98985` | `#E8A66E` · `#E8C96D` · `#A39AD4` · `#E3948F` | `.tone-*` & charts |

## 3. Original Botanical Motifs (`BotanicalHorizon.vue`)
- Pure inline SVG (`0.99 kB` gzip) driven entirely by theme CSS custom properties (`--botanical-sky-*`, `--botanical-hill-*`, `--botanical-tree-*`, `--botanical-sun`):
  - `variant="hero"` — soft rising sun + layered hills + minimalist pines framing the Dashboard hero and Landing hero.
  - `variant="focus"` — calm deep-pine horizon framing the Focus Mode timer stage.

## 4. Typography & Motion
- **Display / Headings:** `Bricolage Grotesque` (subtle animated sage-forest-apricot `.dashboard-greeting-name` selectively on Dashboard greeting, disabled under `prefers-reduced-motion` and `.reduce-motion`)
- **Body / UI:** `DM Sans`
- **Monospace:** `JetBrains Mono` (timers, subject codes, raw points, counts)
- Elevated panels use `16px` radius (`.panel`, `.panel-glass`, `.panel-interactive`), `20px` hero containers (`.botanical-hero`), and `10px` inputs/buttons with `:focus-visible` accent rings.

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
