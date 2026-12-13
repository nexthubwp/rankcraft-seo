# RankCraft SEO 1.3.0 / Pro 1.3.0 — Interface replacement

The WPMU DEV Shared UI frontend of RankCraft SEO Free and Pro was removed and replaced with a monochrome design system built on shadcn/ui conventions (React, TypeScript, Tailwind CSS, Radix UI, Lucide, Vite). This is a frontend change only: no PHP logic, REST route, database table, setting, Google/WooCommerce/AI integration, NextPress Hub membership check, activation or update mechanism changed. The only PHP edits are the app root markup (`Admin::APP_CLASS`, metabox wrapper), a WP-menu PRO tag style and version numbers.

## What was removed
| Removed | Was |
|---|---|
| `src/styles/sui.scss` | Shared UI SCSS build (themed), icon font |
| `src/styles/np.css` | Glue layer for Shared UI components (≈220 lines) |
| `@wpmudev/shared-ui`, `@wpmudev/react-button`, `-button-icon`, `-input`, `-notifications`, `-progress-bar`, `-radio-checkbox`, `sass` | Old component and build dependencies |
| `src/types/wpmudev.d.ts`, icon-font PostCSS plugin, `licenses/GPL-3.0.txt` and the GPL-3.0 note in the readme | Only needed for the Shared UI React packages |
| `sui-2-12-27` / `sui-wrap nxseo` scope classes (PHP and React), `Admin::SUI_CLASS` | Replaced by `nxseo-app`, `Admin::APP_CLASS` |
| `brand-*` palette, coloured status classes (~80 red/green/amber/blue utilities), ~30 hard-coded colours (chart series, score colours, Google-blue SERP preview), green-dot logo | Replaced by neutral tokens |
| Old header and mobile page-select navigation | Replaced by AppSidebar / AppHeader / navigation drawer |

Search for leftovers: no `sui-`, `wpmudev` or Shared UI reference remains in either plugin's source or build output.

## Design system
- **Colours:** black `#000000`, white `#FFFFFF`, main text `#111111`, secondary text `#737373`, borders `#E5E5E5`, muted background `#F5F5F5`, dark surfaces `#111111`, plus the neutral steps between. The Tailwind theme defines **no other palette**, so a coloured class produces no CSS. Success, warning and error are told apart by fill weight and icon (solid / outline / strong outline or filled icon), never colour. Charts use black and greys.
- **Controls:** small 32 px, default 36 px, large 40 px. Primary buttons black with white text; secondary buttons white with black text and a neutral border; ghost, destructive (strong outline) and link variants.
- **Cards:** white, 1 px `#E5E5E5` border, 10 px radius, 20 px padding, no shadow. Dialogs and menus use one soft shadow to separate them from the page.
- **Type:** Inter/system stack; page title 24 px, card title 15 px, body 14 px, supporting 13 px, labels 13–14 px.
- **Components** (shadcn/ui-style, `src/components/ui/`): Button, Card, Badge, Input, Textarea, NativeSelect, Label, Checkbox, Switch, RadioGroup, Dialog, Sheet, DropdownMenu, Popover, Tooltip, Tabs, Table, Progress, Skeleton, Separator, Kbd. Built on Radix for focus management and keyboard support.
- **Composed components** (`src/components/np/`, short names in `window.RankCraftSEO.ui`): AppSidebar, AppHeader, PageHeader, PageContainer, DashboardCard / SettingsCard, SectionHeader, StatCard, DataTable, FormField, SearchInput, StatusBadge, EmptyState, LoadingState, ConfirmationDialog, PrimaryButton, SecondaryButton, Notice, Pagination, ScoreRing, ScorePill, Toolbar, toasts.

Free and Pro use the same components and tokens. Pro has no tokens of its own (its Tailwind config imports Free's) and ships a ~3 KB stylesheet.

## App shell
- **Sidebar** (from 1280 px; a drawer below that): RankCraft SEO logo; groups Overview (Dashboard, Analytics, Rank Tracker, SEO Reports), Optimize (SEO Analyzer, Content SEO, Titles & Meta, Schema, Image SEO, Link Tools, AI SEO), Technical SEO (Sitemap, News/Video Sitemap, Podcast, Redirections, 404 Monitor), Business (Local SEO, WooCommerce SEO), System (Settings, Modules, Import & Export, Status & Tools, Pro Settings, NextPress Hub); black active state; a plan card at the bottom. Pages of switched-off modules stay hidden as before. On Free, Rank Tracker and Link Tools show a PRO tag and open a membership dialog instead of a dead link. The WordPress submenu is hidden on RankCraft screens because the sidebar replaces it.
- **Header:** breadcrumb with the current page (and tab, e.g. Redirections › 404 Monitor), search (`/`), notifications, help, Free/Pro indicator, account menu.

## Dashboard
SEO score · organic traffic · search impressions · average position (the three search figures come from Google Search Console when connected; otherwise "—" with a link to connect — nothing is estimated) · SEO health (score ring, distribution, checks linking to filtered Content SEO lists) · recommendations · content performance (Search Console clicks chart when available, focus-keyword scores) · recent SEO activity · sitemap · module status · quick actions.

## Tests (executed 2026-12-09)
| Check | Result |
|---|---|
| `tsc` Free and Pro | 0 errors (Pro type-checks its use of Free's kit) |
| `npm run build` Free (admin, editor, blocks) and Pro (pro, pro-editor) | Pass. Admin CSS 60 KB (gzip 8.6 KB); Pro CSS 2.7 KB |
| `php -l`, PHPCS with Plugin Check's `plugin-check` and `plugin-review` rulesets, both plugins | 0 errors, 0 warnings |
| Screenshot + measurement pass, every Free page (Free-only site) and every Free + Pro page (Pro site) at 1440 / 1024 / 768 / 390 px | 164 views: 0 overflow, 0 colour, 0 errors (details below) |
| Tab sweep: every top-level tab on every page of both sites (77 tabs) — panel renders content, no console/page errors, no horizontal overflow | 77/77 |
| Click-through (`scripts/ui_click.py`, Chrome) | 24/24 — sidebar navigation + breadcrumb, 404 Monitor item, row selection, dialog open/Escape, switch → unsaved → Discard, switch → Save → toast → persists after reload → restored, tabs, `/` search and result navigation, account menu, notifications, CSV download, Content SEO bulk selection, mobile drawer, no overflow at 390 px, Free: locked Pro item dialog and Free indicator, no page errors on either site |
| Block-editor SEO panel | Renders with the new components; analysis, preview and field counters work |
| PHP regression suites (unchanged backend) | 173/173 |

### RESULTS — screenshot and measurement pass (164 views)
Every page of RankCraft SEO on a Free-only site (16 pages) and every Free + Pro page on a Pro site (25 pages), at 1440, 1024, 768 and 390 px — 164 views. (Local SEO is hidden on both sites because its module is off; it was checked separately with the module switched on.)

| Measurement | 1.2.1 (Shared UI) | 1.3.0 (shadcn/ui) |
|---|---|---|
| Views with horizontal page overflow | 0 | 0 |
| Controls overflowing their card | 0 | 0 |
| Clipped titles / buttons / headers | 0 | 0 |
| Views containing any coloured pixel (chroma > 24 in text, background, border, fill or stroke) | not measured (green/amber/red statuses, blue SERP title, green logo dot) | 0 |
| Console or page errors | 0 | 0 |
| Button heights | 32, 36 | 32 (small), 36 (default), 40 (large); checkbox 16, switch 20 |
| Input / select height | 36 | 36 |
| Page title | 24 px | 24 px |


## Not covered
- WooCommerce, Elementor and Divi were not installed, so their screens were not exercised (the WooCommerce SEO page is hidden without WooCommerce).
- The Local SEO page was verified by switching its module on temporarily on the Free site (then off again).
- Real Google Search Console data: the search metrics and traffic chart were checked in their "not connected" state only on these sites.
