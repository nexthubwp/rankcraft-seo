# RankCraft SEO — Developer Guide

## Architecture

```
rankcraft-seo.php          Bootstrap: constants, PSR-4 autoloader, activation hooks
includes/
  Core/        Plugin (service container), Options (settings + sanitization),
               Features (Free/Pro registry), Activator, ActivityLog
  Database/    Migrator (versioned dbDelta migrations)
  Security/    Capabilities (nexpress_seo_manage / nexpress_seo_edit, Role Manager)
  Metadata/    PostMeta, TermMeta (_nxseo_* keys), TemplateVars (%%var%%)
  SEO/         Context (resolves title/description/canonical/robots/OG per request),
               Head (wp_head output), Robots (robots.txt), ImageSEO, Advanced
  Analyzer/    Analyzer (weighted checks → score), Document, Text, Readability
  Schema/      SchemaGenerator (@graph builder + validation), SchemaOutput
  Sitemap/     Sitemap (routing, caching), ProviderInterface, PostType/Taxonomy/Author providers, Stylesheet
  Breadcrumbs/ Breadcrumbs (trail, shortcode, block, template tag)
  Integrations/Conflicts (other SEO plugins), Importer (Yoast/Rank Math/AIOSEO), Exporter (JSON)
  Admin/       Admin (menu + React app), Editor (Gutenberg sidebar + classic meta box), TermFields, Assets
  REST/        Routes + controllers (namespace rankcraft-seo/v1)
src/           React + TypeScript source (admin app and editor panel)
build/         Compiled assets (vite build)
```

Only one engine exists for each concern. The editor, the Content SEO list and the URL analyzer all call `Analyzer::analyze()`. The frontend, the schema preview and the analyzer all resolve values through `SEO\Context`.

## Data storage

| Data | Where |
|---|---|
| Settings | Option `nexpress_seo_settings` (single array, autoloaded) |
| Post SEO | Post meta `_nxseo_{title,description,focus_keyword,canonical,noindex,nofollow,noarchive,nosnippet,noimageindex,og_title,og_description,og_image,twitter_title,twitter_description,twitter_image,schema_type,breadcrumb_title,sitemap_exclude,score}` |
| Term SEO | Term meta with the same `_nxseo_` prefix |
| Activity log | Table `{prefix}nexpress_seo_activity_logs` |
| Import backups (rollback) | Table `{prefix}nexpress_seo_migration_backup` |
| Import history | Option `nexpress_seo_import_history` |
| Sitemap cache | Transients `nxseo_sm_*`, invalidated by bumping `nexpress_seo_sitemap_version` |
| Analysis cache | Transients `nxseo_an_*` |

`_nxseo_noindex` is a string: `''` means the post type default, `'1'` forces noindex and `'0'` forces index.

## Extending RankCraft SEO (the contract Pro uses)

RankCraft SEO Pro must not duplicate any of these engines. It extends Free only through the hooks below.

### Lifecycle
- `do_action( 'rankcraft_seo_loaded', Plugin $plugin )` runs after every Free service is registered. Use `$plugin->get( 'sitemap' )` and `$plugin->set( 'id', $service )` to work with services.
- `do_action( 'rankcraft_seo_admin_enqueue' )` runs after the admin app is enqueued. Pro enqueues its bundle here.

### Features and entitlement
- `apply_filters( 'rankcraft_seo_features', array $features )` adds or changes feature descriptors.
- `apply_filters( 'rankcraft_seo_feature_available', false, string $feature_id )`. **Only Pro answers this**, from its server-verified NextPress Hub entitlement. Feature IDs: `advanced_analyzer, advanced_schema, redirects, monitor_404, local_seo, woocommerce_seo, ai, search_console, analytics, advanced_images, advanced_sitemap, bulk_edit`.
- `apply_filters( 'rankcraft_seo_pro_status', null )` returns the Pro status for the UI: `{active, connected, plan, status, message}`.
- `apply_filters( 'rankcraft_seo_upgrade_url', '' )` sets where the upgrade buttons point (the NextPress Hub membership page).

### Output
- `rankcraft_seo_context` filters the resolved SEO values for the current request.
- `rankcraft_seo_head_tags` filters the escaped `<head>` tags before they print.
- `rankcraft_seo_schema_graph` adds pieces to the JSON-LD `@graph`.
- `rankcraft_seo_schema_enabled` turns schema output off.
- `rankcraft_seo_breadcrumbs` filters the trail items.
- `rankcraft_seo_template_var` supplies values for custom `%%variables%%`.
- `rankcraft_seo_conflicts` filters the list of detected SEO plugins.

### Sitemaps
- `rankcraft_seo_sitemap_providers` adds an object that implements `RankCraftSEO\Sitemap\ProviderInterface`. Its `name()` becomes `/{name}-sitemap.xml`. Use `namespaces()` for extra XML namespaces, and the per-entry `raw` key for pre-escaped extension XML such as `<video:video>`.

### Analysis
- `rankcraft_seo_analysis_checks` adds or changes checks. Each check has the shape `{id, group, status: pass|warning|fail, weight, label, message}`.

### Data
- `rankcraft_seo_post_meta_fields` registers extra post meta fields as `key => [type, default]`.
- `rankcraft_seo_default_settings` adds a settings section. Unknown top-level sections are preserved and sanitized generically.
- `rankcraft_seo_settings_updated` runs after settings are saved.

### REST
- `rankcraft_seo_rest_controllers` adds controllers to the `rankcraft-seo/v1` namespace. Each controller needs a `register_routes()` method.

### Admin
- `rankcraft_seo_admin_pages` adds or changes admin pages (`route => [slug, label, capability]`).
- The JavaScript API is `window.RankCraftSEO` (dispatches `rankcraft-seo:ready`):
  - `React`, `ReactDOM`. Pro's bundle must externalize `react` to `RankCraftSEO.React` so both bundles share one React instance.
  - `registerPage(route, Component)` replaces the Free upgrade screen for a route. Free routes: `redirections, local, woocommerce, ai, analytics, hub`. Sub-slots: `analyzer.advanced, content.bulk-edit, schema.builder, sitemap.advanced, images.advanced`.
  - `registerSlot('dashboard.after-stats', Component)`
  - `api`, `toast`, `ui` (all shared components), `hooks` (`useFetch`, `useSettings`, `useApp`, …)

## Design system (shared by Free and Pro)

Since 1.3.0 both plugins use one **monochrome shadcn/ui design system** (React, TypeScript, Tailwind CSS, Radix UI, Lucide). The former WPMU DEV Shared UI stylesheet, its SCSS build and the `@wpmudev/*` packages were removed.

### Tokens (`tailwind.preset.js`)
Only black `#000000`, white `#FFFFFF` and one neutral scale exist — main text `#111111` (`neutral-900`), secondary text `#737373` (`neutral-500`), borders `#E5E5E5` (`neutral-200`), muted background `#F5F5F5` (`neutral-100`), dark surface `#111111`. There is deliberately **no** red, green, amber or blue palette: a colour class that isn't defined produces no CSS. `gray-*` is an alias of `neutral-*`. Status is shown with fill weight and icons, not colour (solid = positive, outline = attention, strong outline / filled icon = problem, muted = neutral).

Controls: small 32 px (`h-8`), default 36 px (`h-9`), large 40 px (`h-10`). Cards: white, 1 px `neutral-200` border, 10 px radius, 20 px padding, no shadow.

### Scope
Every surface renders inside an element with the class **`nxseo-app`**: the admin app root (`Admin::APP_CLASS`, printed by PHP), the classic metabox (`Editor.php`), the block-editor sidebar (`Panel.tsx`) and the portal host for dialogs, menus, tooltips and toasts (`portalContainer()`). Tailwind's `important: ':is(.nxseo-app, #nxseo-specificity)'` gives utilities id-level specificity inside that scope, so they beat wp-admin's element styles without `!important` and never leak out. `src/styles/base.css` resets bare elements inside the scope and styles raw `<th>/<td>` in tables.

### Layers
| Layer | Location | Notes |
|---|---|---|
| shadcn/ui primitives | `src/components/ui/{button,card,badge,input,controls,overlay,data}.tsx` | Button, Card, Badge, Input/Textarea/NativeSelect/Label, Checkbox/Switch/RadioGroup (Radix), Dialog/Sheet/DropdownMenu/Popover/Tooltip/Tabs (Radix), Table, Progress, Skeleton, Separator, Kbd. Variants via `src/lib/variants.ts` (in-house `cva`, no Apache-2.0 code). |
| RankCraft components | `src/components/np/{core,overlay,feedback}.tsx` | `Np*` names with the props screens and Pro have always used, rendered with the primitives: `NpButton`, `NpField`, `NpToggleRow`, `NpCheckbox`, `NpModal*`, `NpTabs*`, `NpNotice`, `NpPageHeader`, `NpStatCard`, `NpEmptyState`, `NpPagination`, `NpScoreRing`, … plus `NpPageContainer`, `NpSettingsCard`/`NpDashboardCard`, `NpSectionHeader`, `NpToolbar`, `NpSearchInput`, `NpStatusBadge`, `NpLoadingState`, `NpConfirmationDialog`, `NpDataTable`, `NpPrimaryButton`, `NpSecondaryButton`. |
| Short names | `src/components/ui/primitives.tsx`, `radix.tsx`, `src/components/common.tsx` | `Button`, `Card`, `Field`/`FormField`, `Switch`/`SwitchRow`, `Dialog*`, `Tabs*`, `PageHeader`, `StatCard`, `SettingsCard`, `StatusBadge`, … — exported to Pro as `window.RankCraftSEO.ui`. |
| App shell | `src/admin/layout.tsx` | `AppSidebar` (grouped navigation, active state, Pro-only items with a PRO tag that open a membership dialog), `AppHeader` (breadcrumb, search `/`, notifications, help, plan indicator, account menu), mobile navigation in a `Sheet`, `SaveBar`. The WordPress submenu of RankCraft SEO is hidden on RankCraft screens because the app sidebar replaces it. |

### Pro
Pro ships no components of its own. The design tokens live in `tailwind.preset.js`, which ships byte-identical in both plugins so each builds on its own (edit it in Free and copy it to Pro; Pro's `npm run check:preset` compares the two when they are checked out side by side). Pro's `postcss.config.js` drops every CSS rule Free's build already has — read from `../rankcraft-seo/build/admin.css` (or `FREE_CSS`) when available, otherwise from `build-tools/free-admin-selectors.json`, a snapshot of the required RankCraft SEO release (refresh with `npm run snapshot:free-css`). Pro's CSS is ~3 KB either way. `src/ui-types.ts` types Pro's use of `window.RankCraftSEO.ui`, so a wrong prop or variant fails `tsc`.

## Building

```bash
npm install
npm run build     # tsc -b, then vite build for admin.js/admin.css and editor.js/editor.css
```

- The admin app bundles its own React 18 (shared with Pro) and the Shared UI React components.
- `sass` compiles the Shared UI SCSS at build time; nothing needs Node.js on the site.
- The editor bundle uses WordPress' React (`window.React`) because it renders inside the block editor's tree.
- Translations: `wp i18n make-pot . languages/rankcraft-seo.pot --exclude=node_modules,src`
- Since 2.0 (formerly NexPress SEO): the old `nexpress_seo_*` hook names still run as deprecated aliases; see docs/REBRAND-2.0.md.
