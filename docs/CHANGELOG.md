# Changelog

Versions before 2.0.0 were released as **NexPress SEO**.

## 2.3.0 — 2026-12-18
**PixelCraft UI, one to one.** PixelCraft is the master reference; RankCraft differs only in branding, navigation and SEO content.
- Tokens: the PixelCraft HSL variables (`--background`, `--canvas`, `--primary`, `--muted-foreground`, `--sidebar*`, `--radius` …) defined on `.nxseo-app`; the shared preset maps Tailwind colours to `hsl(var(--x))`, so opacity modifiers (`bg-primary/85`, `bg-sidebar-accent/60`) work as in PixelCraft. Font stack `'Geist Variable', system-ui, sans-serif`.
- Components ported from PixelCraft `src/components/ui`: Button (no border except outline, `hover:bg-primary/85`, sizes incl. `inline`), Badge/ProBadge, Card (+ title without icons), Table (muted 12 px header with a rule, 10×12 px cells, 20 px at card edges), Switch, Input/Textarea (global focus ring), **Select (Radix, new `@radix-ui/react-select`; drop-in for `<option>` children and `onChange` events)**, Tabs, Tooltip, Dialog, Menu, Skeleton, **toasts on `sonner`** (same `toast` API). PixelCraft `bits`: Empty, ErrorState, SwitchRow, SaveBar, ProNote; Section rows applied to cards that hold setting rows.
- Layout = PixelCraft `AppLayout`: flat dark sidebar (w-60 / w-16, tooltips when collapsed, mobile drawer, PRO badges, membership + version, Collapse), header with the page title (`Section / Page` for a section's other pages), search, notifications with a dot, documentation, membership button; content `max-w-[1240px] p-4 sm:p-6`; no footer. Account menu and footer links removed (WordPress admin bar already has them; Support is the documentation button; Status is under Settings).
- Navigation: 16 sections (`SPECS` in `src/admin/layout.tsx`). Multi-page sections show the pages as tabs; Settings and Import & Export merge them into their own tab row (`<TabsList section>`), so each screen keeps one tab row. Pro pages without access and Local SEO switched off render in-app views (no broken admin URLs).
- `PageHeader` renders only page actions (the title is in the header).
- `ProLock` = PixelCraft CDN page (Empty + ProNote); `ProFeatureGate` = ProNote; `UpgradeTip`/`LockedItem` dashed PixelCraft style.
- PHP: `Admin::body_class()` adds `folded` on RankCraft screens. `Admin::align_submenu()` makes the WordPress RankCraft SEO menu list the same 16 sections (same names and order) as the app sidebar; pages shown as tabs inside a section stay registered but are hidden from that menu (no duplicate entries).
- Membership = PixelCraft Membership page: status card (shield, message, Verify membership), two-column facts, actions row, settings row for the grace period, Support card, and "Free and Pro compared" built from the feature registry. Free without Pro shows the PixelCraft Free membership screen (sidebar footer and header button open it). NextPress Hub is no longer a Settings tab; its header title is "Membership".
- One tab row per screen: a section's pages merge into the page's own tabs; a crowded row (Settings) puts them under "More"; tab rows scroll without a visible scrollbar.

## 2.2.0 — 2026-12-17
**Complete Free + Pro admin redesign**, using the PixelCraft plugin source as the UI/UX reference (layout, tokens, component patterns). RankCraft branding and all SEO functionality are kept; nothing from PixelCraft's branding or image-optimisation features was copied.
- Design tokens (`tailwind.preset.js`, shared byte-for-byte with Pro): zinc neutrals, `canvas` #F7F7F8, `primary` #111113, `border`/`input`, dark `sidebar` palette, soft emerald/amber/red, `shadow-card`, 10px radius. Geist Variable bundled as local woff2 (`src/styles/fonts/`, OFL licence included) — no external font requests.
- App shell (`src/admin/layout.tsx`): `AppLayout`, `AppSidebar` (collapsible 240/64px, remembered in localStorage, tooltips when collapsed, PRO badges on locked items, membership footer), `AppHeader` (breadcrumbs, search, notifications, help, membership button, account), `AppFooter`, mobile drawer. `SaveBar` is now a floating bar shown only while there are unsaved changes.
- Shared components restyled: Button, Input, Select, Checkbox/Switch/Radio, Card, Badge (pill), Table, Progress, Skeleton, Dialog, Dropdown, Tooltip, Tabs (underline), Notice, PageHeader, PageContainer, SettingsCard, StatCard, EmptyState, ErrorState, Toast, ProLock, UpgradeDialog.
- New shared components exposed to Pro via `window.RankCraftSEO.ui`: `DayChart` (daily bar chart with table toggle), `MetricStrip`, `ProFeatureGate`.
- Dashboard: metric strip, two DayCharts, workboard, health, sitemap, quick actions, activity, modules.
- WordPress admin notices rendered as cards inside the app; `<pre>` blocks scroll instead of overflowing on mobile.

## 2.1.1 — 2026-12-17
**Dashboard redesign (main content area only).** `src/admin/pages/Dashboard.tsx` is the only source file changed; the app header, sidebar, shared components and styles are untouched.
- KPI section cards (SEO score with rating badge, organic clicks, impressions with CTR, average position) with equal heights and a two-line footer.
- Search performance card: area chart with a Clicks / Impressions segmented control (both series already returned by `/dashboard`); empty states for "not connected" and "not enough data".
- SEO health card: score ring, stacked distribution bar and clickable distribution rows.
- Tabbed data card: Recommendations (issue, severity badge, Fix), Focus keywords (keyword, page, score) and Content checks (value, open) as tables; stacked on small screens.
- Recent activity with a link to the full activity log (managers), Sitemap and Modules cards, Quick actions.
- Fix: the Modules card no longer shows an endless loading skeleton to users who cannot manage modules (it is hidden for them, as the data is not loaded).

## 2.1.0 — 2026-12-14
**Block editor SEO toolbar and "Edit SEO Details" dialog.** See docs/EDITOR.md.
- Score indicator in the editor header, immediately before Publish / Update: the live analyzer score (0–100) in a compact coloured ring (green 80+, yellow 50–79, red under 50, the analyzer's own thresholds), tooltip "RankCraft SEO Score: 92 (Excellent)", click opens and focuses the RankCraft SEO sidebar. Re-analyses (debounced) whenever the content, title, excerpt, slug or SEO fields change, also while the sidebar is closed.
- "Edit SEO Details" dialog (Radix): SEO title and meta description (existing `_nxseo_title` / `_nxseo_description` meta, templates and variables kept), URL slug with the real permalink prefix, live counters with recommended ranges, guidance, Google search preview with pixel-width truncation and desktop/mobile views, discard confirmation, duplicate-slug check.
- Saving uses the core REST API. Published, scheduled and private posts: only the slug and the two meta fields are sent, so other unsaved editor changes never go live. Drafts and new posts: the values are applied to the editor and the post is saved as a draft. The stored score is recalculated and the toolbar and sidebar refresh.
- Sidebar: "General" tab renamed "SEO"; Analyze Again, View Details (all checks and content statistics) and Edit SEO Details actions; coloured check icons.
- REST: `GET rankcraft-seo/v1/editor/slug` (sanitize + availability as WordPress applies it on publish) and `POST rankcraft-seo/v1/editor/preview` (resolved title/description with unsaved values). Both require permission to edit the post.
- Design preset: three status colours (`status-good`, `status-ok`, `status-poor`) for score indicators only.

## 2.0.0 — 2026-12-09
**NexPress SEO is now RankCraft SEO.** Same plugin, new name; no data is changed. See docs/REBRAND-2.0.md.
- New plugin folder and file `rankcraft-seo/rankcraft-seo.php`, namespace `RankCraftSEO`, text domain `rankcraft-seo`, REST namespace `rankcraft-seo/v1`, admin pages `rankcraft-seo…`, constants `RANKCRAFT_SEO_*`, hooks `rankcraft_seo_*`, functions `rankcraft_seo_breadcrumbs()` / `rankcraft_seo()`, shortcodes `[rankcraft_*]`, new logo and menu icon.
- Upgrade from NexPress SEO: activating RankCraft SEO switches the old plugin off (and NexPress SEO Pro to RankCraft SEO Pro when installed) without running its deactivation routine; one-time notice; deleting the old plugins afterwards never deletes data, even with "Remove all data on uninstall" on.
- Kept for compatibility: `NexPressSEO\…` class aliases (used by NextPress Hub and Connector), `NEXPRESS_SEO_*` constants and environment variables, `nexpress-seo-config.php`, deprecated `nexpress_seo_*` hooks, old functions and shortcodes, the `nexpress-seo/v1` REST namespace, redirects from `admin.php?page=nexpress-seo…`, `window.NexPressSEO`, the `nexpress-sitemap.xsl` URL and the old front-end CSS classes.
- Unchanged on purpose: all stored names (options, meta, tables, transients, capabilities, cron events), encryption labels and the central Google service (domain `nexthubwp.com`, routes, callback, signed headers), so existing Google connections keep working without reconnecting.

## 1.7.0 — 2026-12-09
**Google works on its own: no NextPress Hub account, Connector or membership needed.**
- RankCraft SEO always connects Google through its own central sign-in service by default, also on websites paired with a NextPress Hub. The Hub, its website ownership check ("This website belongs to a different NextPress account…") and its membership are never part of the flow. Using the Hub's shared customer connection is now an operator option (`RANKCRAFT_SEO_GOOGLE_VIA_HUB`). Pro membership only gates Pro features.
- RankCraft server configuration: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` (any HTTPS path on the server, e.g. `/oauth/google/callback`, answered before WordPress routing) and `GOOGLE_OAUTH_ENCRYPTION_KEY` (records encrypted with it, `Google\Encryption`; rotation with `GOOGLE_OAUTH_ENCRYPTION_KEY_PREVIOUS`, automatic re-encryption). The generic names are read only on the RankCraft server. Client-secret rotation keeps connections; a new client asks websites to reconnect once, settings kept.
- Analytics → **Google Integrations** (was "Google Search Console"): Google account, Search Console property, GA4 property and stream, last synchronization of both, **Refresh connection** (`POST /google/refresh`), Disconnect, sitemaps.
- Search Console: device filter and device breakdown (`/analytics/report?device=`), country table.
- GA4 is synchronized by the daily task as well (last sync and last error shown).
- Clear errors for a disabled Google API, missing scopes, an expired/used authorization code and a misconfigured platform client (no internal details shown).
- Docs: deployment, Google Cloud configuration, rotation and a production security checklist (docs/GOOGLE-OAUTH.md).


## 1.6.0 — 2026-12-09
**One Google connection across NextPress: Hub, Connector and RankCraft SEO.**
- On a website paired with a NextPress Hub through the NextPress Connector (1.26+), RankCraft SEO uses the customer's shared Google connection owned by the Hub (`Google\HubLink`). Connect once — from RankCraft SEO, the Connector or the Hub — and every product detects it. No Google token, code or secret is stored on the website: status, connect, property assignment and disconnect go to the Hub through the Connector's signed channel, and Search Console / GA4 data is read through the Hub's read-only relay, which only answers for the properties assigned to this website.
- Property choices (Search Console and GA4) are stored on the Hub per website and mirrored into this site's settings, so reports and RankCraft SEO Pro keep working unchanged.
- A website that gets paired retires its own 1.5 connection automatically (no duplicate connections). Websites without a Hub keep the 1.5 RankCraft sign-in service.
- Analytics screens: "Shared NextPress connection" wording, "Disconnect this website" (other websites keep their connection), Hub link, Hub-specific messages (not linked to a customer account, Hub unreachable, Google sign-in not set up on the Hub). Sitemap submission is not offered on the read-only shared connection.
- The central service on the RankCraft server exposes `Broker::account_in_use()` so the Hub never revokes a Google grant that RankCraft SEO websites still use.


## 1.5.0 — 2026-12-09
**Centralized Google OAuth: one-click Google connection for every website.**
- New central RankCraft Google OAuth service (`Google\Broker`), switched on only on the RankCraft server (`RANKCRAFT_SEO_OAUTH_BROKER`). One Google OAuth client, one redirect URI (`https://nexthubwp.com/wp-json/nextpress/v1/google/callback`, shared with the NextPress Hub, whose Google client is reused). Per-website encrypted records, HMAC-signed site calls, browser-bound single-use state with PKCE, confirmation page naming the website, single-use handoff codes, rate limits, audit log without secrets.
- Customer sites (`Google\OAuth`, `BrokerClient`, `TokenManager`, `Api`): "Connect Google account" works without any Google Cloud setup. Sites keep only short-lived access tokens; refresh tokens stay encrypted on the RankCraft server. Revoked/expired access, missing permissions and temporary outages are distinguished; outages never disconnect.
- One connection for Search Console and Google Analytics: scopes `webmasters.readonly`, `analytics.readonly`, `openid`, e-mail; `webmasters` only when sitemap submission is switched on.
- New **Analytics → Google Analytics** tab (`Google\AnalyticsReports`): accounts (all pages), properties, web data streams, optional use of the stream's Measurement ID for the tag, report with totals vs previous period, daily series, seven breakdown dimensions, pagination, 1-hour cache.
- Search Console: country filter and country list, sitemap list and submission, sync errors recorded and shown, "Synchronize now".
- New routes: `/google/sitemaps`, `/google/ga4/accounts`, `/google/ga4/streams`, `/google/ga4/property`, `/analytics/ga4/report`; `/google/connect` accepts `tab`; `/analytics/report` accepts `country`. `/google/status` reworked (no redirect URI).
- New settings: `analytics.gsc_sitemap_submit`, `analytics.ga4_property`, `analytics.ga4_stream` (validated formats).
- The central service starts automatically where the NextPress Hub is active (override with `RANKCRAFT_SEO_OAUTH_BROKER`). Customer sites show the exact reason when the service cannot be used (not running, no Google client on the RankCraft server, blocked by a firewall) and can retry immediately.
- Sites with their own Google client in the server configuration keep using it ("direct" mode); connections made with 1.0–1.4 keep working.


## 1.4.0 — 2026-12-09
**Google OAuth credentials move to the server.**
- The Client ID and Client Secret for Google Search Console are read from environment variables, wp-config.php constants or a protected PHP configuration file (`Google\OAuthConfig`; template `config-sample/rankcraft-seo-config.sample.php`). The Analytics → Google Search Console screen no longer has credential fields; it shows whether the OAuth client is configured, its source, the redirect URI to register, and the notice “Google OAuth is not configured. Please configure the Google Client ID and Client Secret in the server configuration file.” when it isn't.
- Removed `POST /google/client`; `/google/status` no longer returns `client_id`/`secret_set` and adds `config_source`, `config_problem`, `client_changed`. `analytics.gsc_client_id` is no longer a setting.
- Callback handles `invalid_client`, `unauthorized_client` and `redirect_uri_mismatch`, rejects malformed codes, and stops when no configuration exists. Refresh errors caused by a rejected client keep the tokens. Tokens record a fingerprint of the issuing client; a changed client asks for reconnection.
- Upgrade: credentials saved by 1.0–1.3 keep working read-only until server configuration exists, then the database copy is removed automatically. Connect, property selection, sync, disconnect, reports and GA4 are unchanged.


## 1.3.0 — 2026-12-09
New interface. The WPMU DEV Shared UI frontend was removed and replaced with a monochrome shadcn/ui design system (React, TypeScript, Tailwind CSS, Radix UI, Lucide). No backend, REST, database, settings or membership change.

- **Design system:** black/white/neutral tokens only (no colour palettes exist in the build), 32/36/40 px controls, white cards with 1 px borders, Radix-based dialogs, sheets, menus, popovers, tooltips, tabs, checkboxes, switches and radio groups. Status is shown by fill weight and icons instead of colour.
- **App shell:** in-app sidebar with grouped navigation (including 404 Monitor, Link Tools and Rank Tracker entries), active states and PRO tags; header with breadcrumb, search (`/`), notifications, help, Free/Pro indicator and account menu; navigation drawer on tablets and phones. The WordPress submenu is hidden on RankCraft screens because the sidebar replaces it.
- **Dashboard:** SEO score, organic traffic, search impressions and average position (Search Console, when connected), SEO health with score distribution and checks, recommendations, content performance, recent activity, sitemap and module status. All figures come from existing data sources.
- **Components:** PageContainer, PageHeader, SettingsCard/DashboardCard, SectionHeader, StatCard, DataTable, SearchInput, StatusBadge, EmptyState, LoadingState, ConfirmationDialog, PrimaryButton/SecondaryButton, FormField — available to Pro through `window.RankCraftSEO.ui`.
- **Removed:** Shared UI SCSS and icon font, `np.css`, the six `@wpmudev/react-*` packages, `@wpmudev/shared-ui`, Sass, the GPL-3.0 licence note they required, and the old green-dot logo (now monochrome). Admin CSS is ~60 KB instead of the Shared UI build.
- Scope class `nxseo-app` replaces `sui-2-12-27 / sui-wrap nxseo` (constant `Admin::APP_CLASS` replaces `Admin::SUI_CLASS`).
- Build: design tokens moved to `tailwind.preset.js` (also shipped in Pro, so Pro builds on its own).

## 1.2.1 — 2026-12-09
- UI polish across every admin screen: design tokens, one button height per size (32/36/40 px), 36 px inputs, consistent card, tab, table and page-header layout, no horizontal overflow from 390 px up, and new shared components (SettingsCard, SectionHeader, Toolbar, LoadingState, StatusBadge). New UI slot `images.tools`. See docs/UI-POLISH.md. No feature, setting, REST or database change.

## 1.2.0 — 2026-12-08
Extension points for RankCraft SEO Pro 1.2, plus automatic redirects. DB version unchanged (1.1.0); new options get defaults.

**Added**
- Redirections → Settings: automatic 301 when a published post's or term's URL changes, and a 404 fallback (none / home page / custom URL).
- Search Console: `SearchConsole::request()` (googleapis.com only, 403/429 handling), `search_analytics()`, scope reporting and a "Reconnect" notice when an extension needs more Google scopes.
- Hooks: `nexpress_seo_google_scopes`, `nexpress_seo_content_filters`, `nexpress_seo_content_query_args`, `nexpress_seo_content_rows`, `nexpress_seo_schema_definitions`, `nexpress_seo_schema_build`, `nexpress_seo_schema_node`, `nexpress_seo_post_meta_sanitize`, `nexpress_seo_editor_enqueue` (action), `nexpress_seo_redirect_before`.
- Editor: `window.RankCraftSEOEditor.registerSection()` lets extensions add panels to the General, Advanced and Schema tabs; extra meta keys are saved with the post.
- Admin: UI slots `analytics.performance`, `analytics.index`, `local.locations`, `redirections.tools`; `window.RankCraftSEO.charts` (Recharts components) for extensions.

**Changed**
- Schema `mainEntityOfPage` is no longer added to FAQPage, ProfilePage, ItemList or QAPage nodes, and never overwrites an existing value.

## 1.1.0 — 2026-12-08
Rank Math Free 1.0.283 feature parity. See FEATURE-CHECKLIST.md for the per-feature status and MIGRATION.md for upgrade details.

**Added**
- Setup wizard (Easy/Advanced), Modules screen (14 modules), Status & Tools (system info, tables, scheduled tasks, conflicts, batched maintenance tools, migration log with rollback).
- Moved from Pro to Free: Redirections (301/302/307/410/451; exact, contains, starts with, ends with), 404 monitor, Local SEO, WooCommerce basics (Product schema, removal of WooCommerce's own markup, noindex for cart, checkout, account and hidden products), Search Console overview (7/28/90 days).
- Per-post rich results (Book, Course, Event, JobPosting, MusicAlbum, Person, Product, Recipe, Restaurant, Service, SoftwareApplication, VideoObject) in the editor's Schema tab. FAQ and How-to blocks with schema.
- HTML sitemap shortcode, llms.txt, IndexNow (Instant Indexing), GA4 tag.
- Link counter (Content SEO column) and internal link suggestions in the editor.
- Post type archive templates (`%%pt_plural%%`). SEO tweaks: strip category base (with 301s), remove `?replytocom`, nofollow image links, RSS before/after content.
- Analysis: keyword used before, number, power word and sentiment in the title, table of contents for long content. Content from Elementor, Divi and ACF is analyzed.
- BuddyPress profile and group SEO.
- SEOPress importer; Rank Math per-post schema mapping; redirect import from Rank Math and Redirection (preview, duplicate skip, rollback).
- Multisite: sites created after network activation are set up automatically.
- Hooks for extensions: `nexpress_seo_redirect_match_types`, `_redirect_validate_source`, `_redirect_match`, `_schema_types`, `_product_schema`, `_gsc_report`, `_gsc_max_days`, `_analysis_content`, `_module_enabled`, `_ga4_print`, `_indexnow_pre_submit`; UI slots `woocommerce.advanced` and `analytics.tracking`.

**Fixed**
- Title/description variables whose names start with two hex letters (`%%date%%`, `%%category%%`, `%%description%%` …) were damaged on save by WordPress' text sanitizer. Saving is fixed, and stored values are repaired once on upgrade. The repair is logged and can be rolled back.
- Inactive settings tabs left empty space above the active tab's content.
- The hidden wizard page caused a PHP 8 deprecation notice in the admin header.

**Performance**
- Ordinary front-end requests no longer read the IndexNow key, Search Console tokens or rewrite flags. The DB version is autoloaded.

**Data**
- Free adopts Pro 1.0's `nexpress_seo_redirects` and `nexpress_seo_404_logs` tables in place. Pro data is never modified, and Free data is never overwritten. New table `nexpress_seo_links`.

## 1.0.0 — 2026-12-08
- Initial release of RankCraft SEO (Free).
- SEO metadata for posts, pages, custom post types and terms, with title and description templates and variables.
- Live SEO Analyzer with a score out of 100, used in the editor, the Content SEO list and the URL analyzer.
- JSON-LD graph: WebSite, WebPage, Organization or Person, Article, BlogPosting or NewsArticle, and BreadcrumbList, with a validation preview.
- XML sitemap index with post type, taxonomy, author and image entries, plus an XSL stylesheet.
- Robots.txt editor, breadcrumbs (block, shortcode and template tag), Open Graph and Twitter / X Cards.
- Image SEO reports and an automatic ALT fallback.
- Import from Yoast SEO, Rank Math and All in One SEO, with backups and rollback. JSON export and restore.
- Role Manager, webmaster verification and conflict detection.
- React admin with 14 screens, and an editor panel for the block editor, Classic Editor and WooCommerce products.
- Admin interface built on the WPMU DEV Shared UI design system (official Shared UI stylesheet and Shared UI React components) with RankCraft branding: black accent, white surfaces, RankCraft logo. Shared with RankCraft SEO Pro through `window.RankCraftSEO.ui`.
- In-app settings search opens with "/" (Ctrl/Cmd+K stays with the WordPress command palette).
