# RankCraft SEO 1.1.0 — Migration Guide

This release moves Rank Math *Free*-level features from RankCraft SEO Pro into RankCraft SEO Free. It changes no existing data without a log entry, and every automatic step can be rolled back from **RankCraft SEO → Status & Tools → Migrations**.

## Upgrade order

1. Update **RankCraft SEO** (Free) to 1.1.0 first. Pro 1.1.0 needs Free ≥ 1.1.0 and shows a notice instead of loading if Free is older.
2. Update **RankCraft SEO Pro** to 1.1.0 (delivered through NextPress Hub).

No manual step is needed. The upgrade runs once, on the first request after the update (`Database\Migrator::maybe_upgrade()`, guarded by the `nexpress_seo_db_version` option).

## Database migration files

| File | What it does |
|---|---|
| `includes/Database/Migrator.php` | `dbDelta` for all Free tables (idempotent); runs the two steps below; `drop()` is used only by the opt-in "delete all data" uninstall. |
| `includes/Database/ProDataMigration.php` | Pro 1.0 → Free 1.1 data move, with preview, log and rollback. |
| `includes/Database/TemplateRepair.php` | One-time repair of `%%variables%%` damaged by 1.0.x, with log and rollback. |
| `includes/Redirects/Importer.php` | Redirect import from Rank Math and the Redirection plugin, with preview, log and rollback. |
| `includes/Integrations/Importer.php` | Meta/settings import from Yoast SEO, Rank Math, All in One SEO and (new) SEOPress, with per-value backup and rollback. |
| Pro `includes/Database/Migrator.php` | Pro now owns only `nexpress_seo_audit` (and the legacy `nexpress_seo_analytics_cache`). It never drops the redirects or 404 tables. |

### Tables (prefix `{wp_prefix}`)

| Table | Owner in 1.1 | Change |
|---|---|---|
| `nexpress_seo_activity_logs` | Free | unchanged |
| `nexpress_seo_migration_backup` | Free | unchanged |
| `nexpress_seo_redirects` | **Free** (was Pro) | Same schema and same name, so existing Pro rows are adopted **in place**: nothing is copied or duplicated. |
| `nexpress_seo_404_logs` | **Free** (was Pro) | Adopted in place, as above. |
| `nexpress_seo_links` | Free (new) | Link counter. Filled on save and by *Status & Tools → Recount links*. |
| `nexpress_seo_audit` | Pro | unchanged |
| `nexpress_seo_analytics_cache` | Pro (legacy) | No longer written; Search Console responses are cached in transients. |

### Options

| Option | Purpose |
|---|---|
| `nexpress_seo_settings` | New sections: `modules`, `redirections`, `local`, `woocommerce`, `analytics`, `links`, `indexnow`, `llms`, `buddypress`, `archives.pt_archives`, and new keys in `advanced`. Missing keys fall back to defaults; existing keys are never reset. |
| `nexpress_seo_migration_log` | Log of the automatic steps and redirect imports (last 20 entries). |
| `nexpress_seo_pro_data_migrated` | Pro → Free move done. |
| `nexpress_seo_template_repair_done` | Variable repair done. |
| `nexpress_seo_gsc_secret`, `_gsc_tokens`, `_gsc_account` | Search Console credentials, encrypted (libsodium, key derived from WordPress salts or `RANKCRAFT_SEO_KEY`). |
| `nexpress_seo_wizard` | Setup wizard state. |
| `nexpress_seo_indexnow_key`, `nexpress_seo_indexnow_log` | IndexNow key and the last 50 submissions. |

## Step 1 — Pro 1.0 → Free 1.1 data move

Rules, all enforced in `ProDataMigration::run()`:

- **Pro data is only read.** Pro's settings option and tables are not modified or deleted.
- **Free data is never overwritten.** A settings section is filled from Pro only if that section was never saved in Free. Secrets are copied only if Free has none.
- **Tables:** with the shipped table names, redirects and the 404 log are already in place (preview status *Already in place*). Copying happens only from unreleased `nexpress_seo_pro_*` tables, and only into an empty Free table.
- Mapped settings: Pro redirects options → `redirections`; Pro Local SEO → `local`; Pro WooCommerce basics → `woocommerce`; Pro Search Console client/property → `analytics`. Pro keeps brand attribute, GTIN field, variation canonicals and tracked keywords in its own settings.
- Google credentials are decrypted with Pro's key derivation and re-encrypted with Free's.

Preview: `GET /rankcraft-seo/v1/migration` or the Migrations card. Run again (fills only empty data): `POST /migration/run`. Roll back: `POST /migration/rollback {id}`. This removes copied rows, restores the settings snapshot taken before the move and deletes the copied secrets.

## Step 2 — Variable repair (bug fix)

RankCraft SEO 1.0.x sanitized titles and descriptions with WordPress' `sanitize_text_field()`, which removes anything that looks like `%XX`. Variables whose names begin with two hex letters were damaged on save, for example `%%date%%` → `%te%%` and `%%category%%` → `%tegory%%`.

1.1.0 fixes the cause (`Core\Text` protects `%` while sanitizing) and repairs stored values once:

- Scope: `nexpress_seo_settings` plus post and term meta whose key starts with `_nxseo_`.
- Only the exact damaged form of a known variable is replaced, and only when it is not preceded by another `%`. Text such as `50%% off` or `100%25` is not touched.
- Every change is logged as *Variable repair (1.0.x)*. Rolling it back restores each changed value, but a setting is restored only if it was not edited after the repair.

## Imports with preview and rollback

| Source | What | Where |
|---|---|---|
| Yoast SEO, Rank Math, All in One SEO, **SEOPress** | Titles, descriptions, focus keyword, canonical, robots, social fields, term meta, title templates (opt-in), Rank Math per-post schema type | Import & Export |
| **Rank Math redirections**, **Redirection plugin** | Rules (exact, contains, starts with, ends with; regex with Pro) | Import & Export → Import redirects |

- Existing RankCraft values are skipped unless *Overwrite* is chosen. Overwritten values are backed up first.
- Redirect imports skip duplicates (same source and match type) and invalid rules, and list unsupported ones (regex in Free, non-URL actions) without importing them.
- Data from other plugins' tables is unserialized with `allowed_classes => false`.

## Data on Pro expiry or Hub outage

Unchanged from 1.0: when the NextPress Hub entitlement ends or cannot be verified after the grace period, Pro features stop working. Pro settings, tracked keywords, audit results and regex redirect rules are **kept**: regex rules stay in the table but are not applied until the entitlement returns. Free features, including all redirects that are not regex, keep working.

## Downgrade

Free 1.1 tables are a superset of 1.0. Reinstalling Free 1.0.x leaves the new tables and options unused. Before downgrading, roll back the variable repair if you need byte-identical 1.0 data (1.0.x would damage those values again on the next save).

## 1.3 → 1.4: Google OAuth credentials move to the server
Nothing breaks on update. If a Client ID and secret were saved in the admin before 1.4:
1. On the first admin request the Client ID is moved from the settings array to a separate option (it is no longer returned by the settings API or included in exports) and existing tokens are stamped with a fingerprint of that client.
2. The connection keeps working with those database credentials (source shown as “Saved by an earlier version”, with a notice).
3. Add the same Client ID and secret to the server configuration (environment variables, wp-config.php constants, or `rankcraft-seo-config.php` from `config-sample/`). On the next admin request the database copy is deleted; no reconnection is needed. Using a different OAuth client instead asks the admin to reconnect.

Sites with no saved credentials see “Google OAuth is not configured …” on Analytics → Google Search Console until the server configuration exists.
