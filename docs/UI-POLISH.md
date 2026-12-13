# UI polish — issue list and changes (RankCraft SEO 1.2.1 / Pro 1.2.1)

## Inspection method
Every Free page (17 views) on a Free-only site and every Free + Pro page (27 views) on a Pro site, at 1440, 1024, 768 and 390 px wide: 176 full-page screenshots plus measurements taken in the browser (`scripts/polish_shoot.py`): horizontal overflow, controls overflowing their card, rendered heights of every button and input, font sizes of titles, labels and descriptions, clipped text, console errors.

## Issues found (before)
| # | Issue | Evidence |
|---|---|---|
| 1 | Five different button heights (28, 30, 34, 38, 40 px); icons inside buttons drawn at 20 px next to 12 px text | metrics; Dashboard "Refresh", Schema "Copy" |
| 2 | Inputs and selects 40 px tall next to 34 px buttons, so inline rows (search + button, filters) don't line up | metrics: inputs always 40 |
| 3 | Field labels 12 px, descriptions mixed 13/14 px | metrics |
| 4 | Page title 26 px with -0.4 letter spacing; card titles 15 px | metrics |
| 5 | Tab bars wrap labels onto two lines and overflow the page (Settings, Redirections, Local, WooCommerce at ≤1024 px; most tabbed pages on mobile) | horizontal overflow 55–529 px |
| 6 | Grid and flex children default to `min-width: auto`, so a wide child (JSON preview, tables) pushes the page wider than the screen | Schema at 1024 px (+118), Content/Sitemap/Status at 390 px |
| 7 | Stat card labels that wrap ("Image ALT coverage") push their value lower than neighbouring cards | Dashboard |
| 8 | Page header actions sit between the title and the description on phones | Redirections at 390 px |
| 9 | Brand name wraps to two lines in the mobile header | all pages at 390 px |
| 10 | Image SEO (Pro): the Pro tools are squeezed into the narrow right column — titles cut off, selects show one letter, Find & Replace and Change case squashed side by side | `images` 1440/1024, 3 clipped titles |
| 11 | Table headers wrap, action links in Pro tables unstyled, rows of different heights | Rank Tracker, Link Tools |
| 12 | Pro screens used two props the kit doesn't have (functional bugs): `Checkbox onChange` (redirect selection did nothing) and `Badge variant="error"` (no red) — Pro's `ui` object was untyped, so TypeScript could not catch it | code review |
| 13 | Code blocks and long URLs inside cards can exceed the card width | Schema, redirects |
| 14 | No shared "settings card" or "section header", so card headers with actions are built differently on each page | code review |

## Brand colour
The brief mentions an "existing purple primary". The current RankCraft identity is the black accent on white (WPMU DEV Shared UI themed), which you chose to keep during the 1.2 work, so the polish keeps black. Every colour is now a token (`--nx-ink`, …) in `src/styles/np.css`, so a switch to another accent later is a few lines.

## What changed
All visual changes are in **Free's** shared stylesheet and components. Pro has no UI library of its own and renders with `window.RankCraftSEO.ui`, so both editions change together.

### Design tokens (`src/styles/np.css`)
CSS custom properties on the app root:
- spacing `--nx-space-1…8` (4, 8, 12, 16, 20, 24, 32 px)
- control heights `--nx-control-sm/--nx-control/--nx-control-lg` (32 / 36 / 40 px)
- type sizes (title 24, section 18, card 16, body 14, small 13, label 13 px)
- ink/muted/border colours, control radius 4 px, card radius 6 px.

### Components
| Area | Change |
|---|---|
| Buttons | One height per size: small 32, default 36, large 40 px; icon buttons square at the same heights. Icons inside buttons 16 px (14 px on small). Visible focus ring, `not-allowed` cursor when disabled. Loading state unchanged (spinner + disabled). |
| Inputs, selects | 36 px tall, the same as default buttons, so search + button and filter rows line up. Black focus ring. Error message style. Textareas keep auto height with consistent padding. |
| Labels, descriptions | Labels 13 px/500; card descriptions 13 px; page descriptions 14 px. |
| Cards | Header 16 px vertical / 20 px horizontal padding, title 16 px/600, body 20 px. Header actions wrap under the title instead of squeezing it. Cards with a footer keep the footer at the bottom, so actions line up across a row. Code blocks scroll inside the card. |
| Page header | Title 24 px (20 px on phones). Title + description on the left, actions on the right; on phones the actions move below the description. |
| Tabs | One line, horizontally scrollable when there are many tabs (Settings, Redirections, Titles) instead of wrapping and widening the page. |
| Tables | Headers don't wrap, links in cells are styled, row hover, right-aligned numeric columns honoured, and the scroll container now contains absolutely positioned children (this was the cause of the phone overflow on Content SEO and others). |
| Stat cards | Fill the row height; long labels stay on one line (full text on hover), so values line up. |
| Layout | Grid and page children may shrink below their content width, so wide content scrolls inside its card instead of widening the page. Page padding 16 px on phones. Mobile header keeps "RankCraft SEO" on one line. |
| Save bar | Wraps on narrow screens; matches the page padding on phones. |

### New shared components (exported to Pro through `window.RankCraftSEO.ui`)
| Component | Purpose |
|---|---|
| `SettingsCard` (`NpSettingsCard`) | Standard card: icon + title, optional description, optional header actions, body, optional footer actions |
| `SectionHeader` (`NpSectionHeader`) | 18 px heading + description + actions between groups of cards |
| `Toolbar` (`NpToolbar`) | Search/filter/action row; children stack on phones |
| `LoadingState` (`NpLoadingState`) | Spinner + label for a loading section |
| `StatusBadge` (`NpStatusBadge`) | One colour per meaning (active/pass → green, pending/partial → amber, error/fail/expired → red, inactive → grey) |

Existing components (`PageHeader`, `StatCard`, `EmptyState`, `Field`, `Table`, `Button`, `Badge`, …) keep their names and props; only their styling changed.

### Pro
- `src/ui-types.ts` types Pro's view of Free's kit. Pro had used `ui` as `any`, which is how issue 12 got in; `tsc` now checks props and variants. Fixed: redirect row checkboxes (`onCheckedChange`), red badges for broken links and failed checks, two loosely-typed props.
- Image SEO: Pro's automation and bulk tools moved from the narrow column into a full-width "Automation and bulk tools" section (new Free slot `images.tools`; Pro 1.2.1 requires Free 1.2.1).
- Redirections → Categories & Rules: controls grouped as labelled fields with their "Set" buttons inline, plus a selection count.
- Rank Tracker and Link Tools tables: action links styled as small buttons and kept on one line.

No feature, setting, REST route, database table or membership logic changed.

## Build and regression report (executed 2026-12-09)
| Check | Result |
|---|---|
| `tsc --noEmit` Free and Pro (Pro now type-checks its use of Free's UI kit) | 0 errors |
| `npm run build` Free (admin, editor, blocks) and Pro (pro, pro-editor) | Pass |
| `php -l`, PHPCS Plugin Check rulesets (`plugin-check`, `plugin-review`) on both plugins | 0 errors, 0 warnings (no PHP was changed except version numbers) |
| Layout measurements, 176 views (44 pages × 1440/1024/768/390 px) | see table below |
| Console / page errors on all 176 views | none (only blocked external avatar requests in the sandbox) |
| Click-through in Chrome (`scripts/ui_click.py`): redirect row selection, Set button enabling, settings toggle → unsaved state → Discard, last settings tab reachable, "/" search, Metadata CSV download, Image SEO Pro section, mobile page select | 11/11 pass |
| Block editor SEO panel (General tab) compared before/after | Unchanged layout; labels 13 px |
| PHP regression suites: Free `t11` on the Free and Pro sites, `t_autoredir`, Pro `t_sync`, `t_media`, `t_assets`, `t_tools`, `t_integrations`, `t_import` | 36+36+6+26+13+11+35+5+5 = 173/173 pass |

| Measurement (176 views) | Before | After |
|---|---|---|
| Views with horizontal page overflow | 34 | 0 |
| Views with controls overflowing a card | 0 detected* | 0 |
| Clipped card titles | 6 (Image SEO) | 0 |
| Distinct button heights | 28, 30, 34, 38, 40 px | 32 (small), 36 (default) |
| Distinct input/select heights | 40 px (beside 34 px buttons) | 36 px (= buttons) |
| Page title | 26 px | 24 px (20 px on phones) |
| Card titles | 15 px | 16 px |
| Field labels | 12 px | 13 px |

\*The site-audit header actions on phones overflowed during the work and were fixed; the "before" detector only looked at elements whose card was narrower than the page.

Before/after screenshots: `rankcraft-seo-ui-polish-screenshots.zip` (all 352 full-page captures plus 10 side-by-side sheets).

## Not done / notes
- Purple was not introduced (see "Brand colour").
- No visual regression testing on real WooCommerce, Elementor or Divi screens (not installed here); those integrations add no admin pages of their own.
- Long tab bars scroll horizontally on small screens; there is no fade or arrow hint at the edge.
