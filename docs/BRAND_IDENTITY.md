# StudyPilot Brand Identity

[Open the visual presentation](brand/index.html) to compare the three studies, see the finished lockups, and inspect real-size favicon proofs and browser screenshots.

## Guided Monogram

StudyPilot helps students turn competing academic responsibilities into a next step. The symbol makes that idea visible with a continuous S. Two open turns carry the eye across it, and the diagonal terminals give the outline direction. The released mark refines the first study by opening the inner turns, enlarging the lower curve, and spacing the cuts within a roughly square silhouette.

| Study | Relevance and originality | Balance and recall | Small sizes and themes | Standalone potential |
| --- | --- | --- | --- | --- |
| [Guided Monogram](brand/concepts/guided-monogram.svg) | The initial links directly to the name. The slanted cuts turn the letter into a route. | One shape with two distinct turns and an even visual center. | The continuous silhouette reads at 16 px and works in one color in either theme. | Strongest fit for navigation and the app icon. Simple geometry gives it room to last. |
| [Academic Navigator](brand/concepts/academic-navigator.svg) | The orbit and offset waypoint show direction. The open ring also resembles a refresh control. | Clear movement, with more visual weight at the opening and less connection to the name. | Works on both background families. The break and detached point lose separation at tab size. | Recognizable at display size, with weaker recall as a compact product mark. |
| [Learning Path](brand/concepts/learning-path.svg) | The two advancing folds suggest pages and progress. It has the clearest direct reference to study. | The stepped silhouette favors the right side, and the folds read as several pieces. | Effective in one color at medium sizes. The narrow gaps get delicate at 16 px in either theme. | Suited to editorial illustration. Its familiar page silhouette is less distinctive as a product icon. |

The visual comparison also included Asana’s three-dot mark, Notion’s boxed N, and Slack’s octothorpe. The StudyPilot silhouette uses one continuous letter path. The review covered these reference marks and the concept studies. Trademark clearance remains outside this review. [Asana brand guidelines](https://asana.com/brand) · [Notion brand guidelines](https://notion.notion.site/Notion-Brand-Guidelines-db8fda2d1f0048bba1f4e547dfc48830) · [Slack brand guidelines](https://a.slack-edge.com/40f36/marketing/img/media-kit/slack_brand_guidelines_external.pdf#page=19)

## Logo versions

| Format | Light surfaces | Dark surfaces | Recommended minimum box |
| --- | --- | --- | --- |
| Horizontal | [Light SVG](../public/brand/studypilot-logo-light.svg) | [Dark SVG](../public/brand/studypilot-logo-dark.svg) | 117 × 24 px |
| Stacked | [Light SVG](../public/brand/studypilot-logo-stacked-light.svg) | [Dark SVG](../public/brand/studypilot-logo-stacked-dark.svg) | 128 × 68 px |
| Symbol | [Light SVG](../public/brand/studypilot-symbol-light.svg) | [Dark SVG](../public/brand/studypilot-symbol-dark.svg) | 24 × 24 px |
| Wordmark | [Light SVG](../public/brand/studypilot-wordmark-light.svg) | [Dark SVG](../public/brand/studypilot-wordmark-dark.svg) | 90 × 24 px |
| Monochrome horizontal | [Warm Ink SVG](../public/brand/studypilot-monochrome-dark.svg) | [Soft Off-white SVG](../public/brand/studypilot-monochrome-light.svg) | 117 × 24 px |

The 64-unit symbol box contains a 50 × 50 unit silhouette. Reserve at least **10 units beyond the visible artwork** on every side of a mark or lockup. At a 32 px symbol box, that equals 5 px of clear space from the visible edge. Leave the internal gap fixed when resizing the lockup. Use the favicon tile for the 16 px exception.

Use the horizontal lockup for navigation and headers, the stacked lockup for centered promotional artwork, the symbol for compact placements, and the wordmark for editorial contexts with an established StudyPilot identity. Use the supplied dark or light monochrome artwork where reproduction is limited to one ink. Keep the original proportions, spacing, orientation, and capitalization. Stretching, rotating, adding effects, rearranging the lettering, or placing the artwork on a busy or low-contrast background reduces legibility.

The [editable SVG master](brand/studypilot-master.svg) has a separate path for the symbol and for each character. Update the matching inline paths in [BrandLogo.vue](../resources/js/components/BrandLogo.vue) and regenerate the exported lockups, favicon, and app icons if the artwork changes.

## Palette and typography

| Role | Light Mode | Dark Mode |
| --- | --- | --- |
| Symbol | Study Green · #176A58 | Sage Emerald · #73B38D |
| Wordmark | Warm Ink · #181B18 | Soft Off-white · #EFEEE9 |
| Canvas | Warm Linen · #F4F1EA | Graphite Base · #141517 |
| Navigation | Soft Ivory · #FCFBFA | Navigation Surface · #191B1E |
| Content | White · #FFFFFF | Content Surface · #1E2024 |

The colors come from the app’s existing semantic tokens. Wordmark lettering is outlined from Bricolage Grotesque at weight 690 and optical size 18, with optical spacing set for the StudyPilot letter sequence. The outlines are self-contained. Bricolage Grotesque remains the app’s display face, DM Sans remains the body face, and JetBrains Mono remains the face for codes, timers, and data. [Bricolage Grotesque source and SIL Open Font License](https://github.com/google/fonts/tree/main/ofl/bricolagegrotesque)

## Favicons and application icons

The [SVG favicon](../public/brand/favicon.svg) uses the same silhouette in a compact tile and adapts to the browser’s color-scheme preference. [The ICO fallback](../public/favicon.ico) contains light 16, 32, and 48 px frames. Browser tab appearance can follow the operating system when the app has an explicit theme override. The [real-size proofs](brand/index.html#construction) include 16, 24, 32, 48, and 64 px in both themes.

The [application icon source](../public/brand/app-icon.svg) is a square Study Green field with a white mark. The field extends to the edges for platform masking. Use the supplied exports at the intended size.

- [180 px Apple touch icon](../public/brand/apple-touch-icon.png)
- [192 px application icon](../public/brand/app-icon-192.png)
- [512 px application icon](../public/brand/app-icon-512.png)
- [1024 px application icon](../public/brand/app-icon-1024.png)

## Vue usage

Use the shared component for all app placements. Size sets the logo box height in CSS pixels. The component exposes one accessible name, and its child SVGs are decorative. Use the decorative prop when adjacent text or a parent control provides the name.

```vue
<BrandLogo />
<BrandLogo variant="symbol" :size="24" />
<BrandLogo variant="wordmark" :size="28" />
<BrandLogo compact :size="26" />
<BrandLogo decorative />
```

The horizontal logo appears in the landing header and footer, login and registration headers, and shared dashboard sidebar and mobile drawer. The landing header shows only the symbol at 380 px and below. Inline vectors follow the existing accent and foreground tokens. The pre-paint theme script sets the document class, and the existing theme composable updates it on preference and system changes. The same outlines and dimensions apply in either mode.

Laravel’s [app shell](../resources/views/app.blade.php) declares the browser favicon, fallback, Apple touch icon, application name, and page description.

## Verification

- Chromium loaded the Vite production bundle and exercised landing, login, registration, and an authenticated dashboard backed by a temporary SQLite database. The visual check covered landing navigation and footer, the desktop sidebar, and the mobile drawer.
- Checked explicit Light and Dark Mode, persistence after reload and a persisted Dark Mode class before Vue mounted, System Mode reacting to a live preference change, 320 px compact navigation, a 768 px tablet viewport, and 200% simulated reflow and page scale.
- Checked logo naming in Chromium’s accessibility tree, keyboard focus progression, Escape to close the drawer, SVG/ICO/touch-icon responses, and console and asset errors. No relevant errors or failed requests were observed.
- Across the approved surfaces, the symbol and wordmark had minimum contrast ratios of 5.75:1 and 15.40:1 in Light Mode, and 6.65:1 and 14.04:1 in Dark Mode.
- The Vite production build and all 27 Laravel tests passed with 203 assertions.
- The SVG favicon renders were inspected at actual size in both themes. Chromium cached the ICO fallback at 16 and 32 px. Native browser-tab appearance and cross-browser behavior were outside the headless check.

[Landing light](brand/screenshots/landing-light.png) · [Landing dark](brand/screenshots/landing-dark.png) · [Login light](brand/screenshots/login-light.png) · [Registration dark](brand/screenshots/registration-dark.png) · [Dashboard dark](brand/screenshots/dashboard-dark.png) · [Mobile drawer dark](brand/screenshots/mobile-drawer-dark.png)

