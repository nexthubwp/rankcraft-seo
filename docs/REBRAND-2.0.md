# RankCraft SEO 2.0 — upgrading from NexPress SEO

RankCraft SEO is the new name of NexPress SEO (and RankCraft SEO Pro of NexPress SEO Pro). Version 2.0.0 changes
the name, the plugin folders, the code namespace and every visible label. It does **not** change or move any stored
data, so an existing website keeps all its settings, SEO data and its Google connection without reconfiguring.

NextPress Hub and NextPress Connector are separate products and are not renamed.

## For website owners

1. Upload and activate **RankCraft SEO** (`rankcraft-seo.zip`). If you use Pro, upload **RankCraft SEO Pro** too
   (`rankcraft-seo-pro.zip`) — before or after, the order does not matter.
2. On the next page load, RankCraft SEO switches off NexPress SEO (and swaps NexPress SEO Pro for RankCraft SEO Pro
   when that is installed). A one-time notice confirms it.
3. Optional: delete the old NexPress SEO plugins from the Plugins screen. This is safe even if "Remove all data on
   uninstall" was switched on — see *Uninstall guard* below.

Nothing else is needed: titles and descriptions, focus keywords, schema, sitemaps, redirects, 404 logs, analytics
history, the Google account and properties, encrypted tokens, Pro settings and membership are all kept.

If only NexPress SEO Pro is updated, RankCraft SEO Pro needs RankCraft SEO (Free) 2.0 and shows a notice until it is
installed; no Pro data is touched meanwhile.

## What changed

| | Before (NexPress SEO 1.x) | Now (RankCraft SEO 2.0) |
|---|---|---|
| Plugins | `nexpress-seo`, `nexpress-seo-pro` | `rankcraft-seo`, `rankcraft-seo-pro` |
| Main files | `nexpress-seo.php`, `nexpress-seo-pro.php` | `rankcraft-seo.php`, `rankcraft-seo-pro.php` |
| PHP namespace | `NexPressSEO\…`, `NexPressSEO\Pro\…` | `RankCraftSEO\…`, `RankCraftSEO\Pro\…` |
| Text domains | `nexpress-seo`, `nexpress-seo-pro` | `rankcraft-seo`, `rankcraft-seo-pro` |
| REST namespace | `nexpress-seo/v1` | `rankcraft-seo/v1` |
| Plugin constants | `NEXPRESS_SEO_VERSION`, `_DIR`, `_URL`, … | `RANKCRAFT_SEO_VERSION`, `_DIR`, `_URL`, … |
| Configuration constants / env vars | `NEXPRESS_SEO_KEY`, `NEXPRESS_SEO_GOOGLE_*`, `NEXPRESS_SEO_OAUTH_BROKER(_URL)`, … | `RANKCRAFT_SEO_KEY`, `RANKCRAFT_SEO_GOOGLE_*`, `RANKCRAFT_SEO_OAUTH_BROKER(_URL)`, … |
| Server config file | `nexpress-seo-config.php` | `rankcraft-seo-config.php` |
| Public hooks | `nexpress_seo_*` | `rankcraft_seo_*` |
| Template functions | `nexpress_seo_breadcrumbs()`, `nexpress_seo()` | `rankcraft_seo_breadcrumbs()`, `rankcraft_seo()` |
| Shortcodes | `[nexpress_breadcrumbs]`, `[nexpress_html_sitemap]`, `[nexpress_local]`, `[nexpress_location]`, `[nexpress_locations]`, `[nexpress_store_locator]`, `[nexpress_schema]` | `[rankcraft_…]` with the same names |
| Admin pages | `admin.php?page=nexpress-seo…` | `admin.php?page=rankcraft-seo…` |
| Script handles / browser globals | `nexpress-seo-admin`, `window.NexPressSEO`, `window.nexpressSeoData` | `rankcraft-seo-admin`, `window.RankCraftSEO`, `window.rankcraftSeoData` |
| Front-end classes | `nexpress-breadcrumbs`, `nexpress-local` | `rankcraft-breadcrumbs nexpress-breadcrumbs`, `rankcraft-local nexpress-local` (both printed) |
| Sitemap stylesheet | `/nexpress-sitemap.xsl` | `/rankcraft-sitemap.xsl` (old URL still served) |
| Hub catalogue slug (Pro) | `nexpress-seo-pro` | `rankcraft-seo-pro` (old slug still accepted) |

## What deliberately did not change (stored and protocol identifiers)

Renaming these would need a data migration or would disconnect websites, so they keep their names:

- Options `nexpress_seo_*` / `nexpress_seo_pro_*`, transients `nxseo_*`, post/term meta `_nxseo_*` / `_nxseo_pro_*`,
  user meta `nexpress_seo_*`.
- Tables `{prefix}nexpress_seo_*` (Free and Pro).
- Capabilities `nexpress_seo_manage`, `nexpress_seo_edit` (assigned to roles in the database).
- Cron events `nexpress_seo_daily`, `nexpress_seo_gsc_sync`, `nexpress_seo_404_cleanup`, `nexpress_seo_broker_cleanup`,
  `nexpress_seo_pro_*` (scheduled in the database).
- Encryption labels `nexpress-seo/secret-store/v1`, `nexpress-seo-pro/secret-store/v1`, `nexpress-seo/google-oauth/v1`
  (part of the key derivation — changing them would make stored secrets unreadable).
- The central Google service: callback `https://nexthubwp.com/wp-json/nextpress/v1/google/callback`, routes
  `nextpress/v1/seo-google/*`, signed-request headers `X-NexPress-*` and the `NXSEO1` signature format, state prefix
  `nxseo.`, cookie `nxseo_google_auth`, admin-post actions `nexpress_seo_google_return` / `nexpress_seo_gsc_callback`.
  Customer websites and Google's console already use these; the service domain stays `nexthubwp.com`.
- Block names `nexpress-seo/faq`, `nexpress-seo/howto`, `nexpress-seo/breadcrumbs` (stored in post content) and the
  `shortcode_atts_nexpress_*` filter names.
- Internal admin CSS prefixes (`nxseo-*`) and post type `nxseo_location`.

## Backward compatibility layer (`RankCraftSEO\Core\Legacy`, `RankCraftSEO\Pro\Core\Legacy`)

- **Classes**: `NexPressSEO\X` is an alias of `RankCraftSEO\X` (autoloaded on first use). NextPress Hub and Connector
  1.x use `\NexPressSEO\Google\Broker` and `\NexPressSEO\Google\HubLink` and keep working unchanged.
- **Configuration**: every `NEXPRESS_SEO_*` constant in wp-config.php and every `NEXPRESS_SEO_*` environment variable
  is still read when the `RANKCRAFT_SEO_*` one is not set; `nexpress-seo-config.php` is still found.
- **Hooks**: callbacks on `nexpress_seo_*` filters and actions still run (inside the `rankcraft_seo_*` hook, at
  priority 10) and WordPress reports them as deprecated.
- **Functions and shortcodes**: the old names stay registered.
- **REST**: every `rankcraft-seo/v1` route is also served under `nexpress-seo/v1`, with the same permission checks.
  The old namespace will be removed in a future major version.
- **Admin links**: `admin.php?page=nexpress-seo…` redirects (301) to the matching `rankcraft-seo…` page, query kept.
- **JavaScript**: `window.NexPressSEO` points to `window.RankCraftSEO` on RankCraft admin pages.

## Hand-over and uninstall guard

- When the old plugin is active, it loads before RankCraft SEO (folders load alphabetically). RankCraft SEO then stays
  idle for that request and removes `nexpress-seo` (and `nexpress-seo-pro`) from the active plugin lists — without
  running their deactivation routines, which would clear the shared cron events. If `rankcraft-seo-pro` is
  installed it takes `nexpress-seo-pro`'s place. Works for network-activated plugins too.
- The hand-over is recorded in the option `nexpress_seo_rankcraft_migration` (date, previous version, what happened to
  Pro) and in the activity log.
- The old Pro uninstall routine always deletes the Pro secrets (AI key, membership answer) and cron events, and both
  old routines delete everything when "Remove all data on uninstall" is on. Before WordPress runs the old
  `uninstall.php`, RankCraft SEO deletes that file (WordPress deletes the folder next anyway). If the file cannot be
  deleted, RankCraft SEO makes the routine read "keep data" and restores any option it deleted.

## Tests

`scripts/e2e/migration_test.py` (52 checks) installs NexPress SEO 1.7 / Pro 1.4 as real folders on three sites (central
Google service + Hub, Free + Pro + Connector, Free only), connects Google with the old plugin, switches on "Remove all
data on uninstall", then installs RankCraft SEO 2.0 and verifies: the hand-over, a byte-identical fingerprint of every
option, table row, post/term meta, capability and cron event, identical front-end SEO output, the Google connection
and API answers without reconnecting, the old REST namespace, admin redirects, class/hook/function/shortcode/constant
compatibility, deleting the old plugins (and the fallback guard), and Pro membership answers for both catalogue slugs.
