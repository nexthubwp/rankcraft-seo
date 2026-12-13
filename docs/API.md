# RankCraft SEO — REST API (Free 1.2.0)

Base: `/wp-json/rankcraft-seo/v1/`

Authentication uses standard WordPress REST authentication: a logged-in cookie plus an `X-WP-Nonce` header (`wp_rest`), or Application Passwords. Every route has a `permission_callback`, and the React UI is never used for authorization.

- **manage** means the `nexpress_seo_manage` capability. Administrators always have it, and the Role Manager can grant it to other roles.
- **edit** means the `nexpress_seo_edit` capability. Requests about a specific post also need `edit_post` on that post.

| Method | Route | Capability | Purpose |
|---|---|---|---|
| GET | `/dashboard` | manage | Content metrics, issues, keywords, sitemap and image summary, activity, Pro search data (null in Free) |
| GET | `/features` | edit | Feature registry, Pro status, upgrade URL |
| POST | `/analyze` | edit (+ edit_post if `post_id`) | Live analysis of unsaved content. Body: `post_id, title, description, keyword, content, slug, post_title, excerpt`. Returns `score, checks, summary, stats, resolved{title,description,url}` |
| POST | `/analyze/url` | manage | Analyze a saved post (`post_id`) or a same-site `url`. External hosts are rejected with 400 |
| GET | `/editor/slug` | edit post | `post_id`, `slug` → `{slug, available, suggested, reason, conflict}`. Sanitized with `sanitize_title()`, checked with `wp_unique_post_slug()` as if published (since 2.1.0) |
| POST | `/editor/preview` | edit post | `post_id`, `title`, `description`, `keyword`, `post_title`, `excerpt`, `content` → resolved `{title, description}` (since 2.1.0) |
| GET | `/analyze/recent` | manage | Last 10 analyses |
| GET | `/content` | edit | Paginated content list. Query: `page, per_page (≤100), search, post_type, status (good, ok, poor, unscored, no_keyword, no_description, noindex), orderby, order` |
| POST | `/content/{id}` | edit_post | Quick edit. Body: `meta{title, description, focus_keyword, noindex, nofollow, canonical, sitemap_exclude}` |
| POST | `/content/bulk` | edit (+ edit_post per item) | Body: `ids[] (≤100), action (noindex, index, default_index, nofollow, follow, sitemap_exclude, sitemap_include, analyze)` |
| GET / POST | `/settings` | manage | Read, or save a partial `settings` object (sanitized against the defaults schema) |
| GET | `/settings/meta` | manage | Post types, taxonomies, roles, variables, separators, schema types |
| GET | `/robots` | manage | robots.txt preview and physical-file flag |
| GET | `/schema/preview` | manage (or edit_post if `post_id`) | JSON-LD document, list of types, validation |
| GET | `/sitemap` | manage | Sitemap status and providers |
| POST | `/sitemap/regenerate` | manage | Clear the cache and flush rewrites |
| GET | `/images/stats` | manage | Library ALT/title statistics |
| GET | `/images` | manage | Query: `filter (all, missing_alt, missing_title), page, per_page, search` |
| POST | `/images/{id}` | edit_post | Body: `alt, title` |
| GET | `/import/sources` | manage | Preview for yoast, rankmath, aioseo and seopress |
| POST | `/import/run` | manage | Body: `source, batch, offset, overwrite, settings`. Processes 200 posts per call. Repeat with the returned `batch` and `offset` until `done` |
| POST | `/import/rollback` | manage | Body: `batch` |
| GET | `/import/history` | manage | Batches and import logs |
| GET | `/export` | manage | Query: `settings, meta`. Returns the JSON backup document |
| POST | `/import/file` | manage | Body: `data` (a decoded export document) |
| GET | `/activity` | manage | Query: `type, limit` |


### Added in 1.1.0

"manage (module X)" means the manage capability **and** module X switched on; a switched-off module answers **403 `nxseo_module_disabled`**.

| Method | Route | Capability | Purpose |
|---|---|---|---|
| GET / POST | `/modules` | manage | List modules (id, label, description, enabled, available, requires) / save `modules{id: bool}` |
| GET / POST | `/setup` | manage | Wizard status (mode, completed, skipped, conflicts, importers, permalinks) / save `mode, settings{…}, complete` or `skip` |
| GET | `/status` | manage | Environment, tables (rows), scheduled tasks, conflicts, modules |
| POST | `/tools/{action}` | manage | `recalculate_scores`, `reindex_links` (batched: send `offset`, repeat until `next` is -1), `flush_sitemap_cache`, `clear_analysis_cache`, `flush_rewrite_rules`, `reset_redirect_hits`, `clear_404_log`, `reset_settings` (needs `confirm: true`; snapshot logged) |
| GET | `/migration` | manage | Pro→Free preview and the migration log |
| POST | `/migration/run` | manage | Fill only empty Free data from Pro 1.0 data |
| POST | `/migration/rollback` | manage | Body `id`: roll back a Pro→Free move, settings reset, redirect import or variable repair |
| GET / POST | `/redirects` | manage (redirections) | List (query `page, per_page, search, status, match_type`) / create `source, match_type, target, code, status, notes` |
| POST | `/redirects/{id}` | manage (redirections) | Update |
| POST | `/redirects/bulk` | manage (redirections) | `ids[]`, `action` (activate, deactivate, delete) |
| GET | `/redirects/stats` | manage (redirections) | Counts and the match types available on this site |
| GET | `/redirects/export` · POST `/redirects/import` | manage (redirections) | CSV export / import |
| POST | `/redirects/test` | manage (redirections) | Which rule a URL would hit |
| GET | `/404` · POST `/404/delete` | manage (monitor_404) | 404 log / delete entries |
| GET | `/import/redirects` | manage (redirections) | Redirect sources found (rankmath, redirection) |
| POST | `/import/redirects/preview` · `/import/redirects/run` | manage (redirections) | Body `source`. Preview returns new, duplicates, invalid and unsupported rules; run creates only new valid rules and logs them for rollback |
| GET | `/local/status` · `/woo/status` | manage | Local SEO schema preview and missing fields / WooCommerce status, attributes, product preview |
| GET | `/google/status` | manage (analytics) | One Google connection for Search Console and GA4: `mode` (`central`\|`direct`), `via`, `configured`, `config_problem` (own server config ignored, code only), `connected`, `state` (`connected`\|`revoked`\|`disconnected`), `account` {email, connected_by, connected_at}, `error` {code, message, at}, `client_changed`, `property`, `last_sync`, `sync_error`, `scopes`, `granted`, `missing`, `sitemap_submit` {enabled, granted}, `ga4` {granted, property, stream, property_name, account_name, stream_name, measurement_id}, `broker` (RankCraft server only: configured, source, sites, connected). Never a Client ID, secret, code, token, path or redirect URI |
| POST | `/google/connect` | manage (analytics) | Arg `tab` (`console`\|`ga`). Returns `{url}`: the RankCraft confirmation page (central) or Google's consent page (direct). 503 `nxseo_google_not_configured`/`nxseo_google_unavailable`, 429 after 10 attempts in 10 minutes |
| POST | `/google/refresh` | manage (analytics) | Refresh connection: fresh access token now, cached reports dropped; returns status (409 when reauthorization is needed) |
| POST | `/google/property` · `/google/disconnect` | manage (analytics) | Choose the Search Console property (must be in the account); disconnect (revokes through the RankCraft service, forgets tokens and selections). `POST /google/client` was removed in 1.4.0 |
| GET/POST | `/google/sitemaps` | manage (analytics) | List the property's sitemaps (`fresh`); POST `{url}` submits one of this site's sitemaps (needs `analytics.gsc_sitemap_submit` and the `webmasters` scope) |
| GET | `/google/ga4/accounts` · `/google/ga4/streams?property=` | manage (analytics) | GA4 accounts with properties (all pages); web data streams of a property |
| POST | `/google/ga4/property` | manage (analytics) | `{property, stream, use_tag}`: both validated against the account; `use_tag` copies the stream's Measurement ID to the GA4 tag |
| GET | `/analytics/ga4/report` | manage (analytics) | `days` (7–365), `dimension` (pagePath, pageTitle, landingPage, sessionDefaultChannelGroup, sessionSource, country, deviceCategory), `page`, `per_page` (≤100): totals and previous period, daily series, paginated rows; cached 1 h |
| GET | `/google/properties` | manage (analytics) | Properties of the connected account |
| GET | `/analytics/report` · POST `/analytics/refresh` | manage (analytics) | Query `days` (7, 28, 90 in Free; filter `rankcraft_seo_gsc_max_days`) `country` (ISO 3166-1 alpha-3, lowercase) and `device` (`desktop`, `mobile`, `tablet`); report includes `countries` and `devices` |
| POST | `/links/suggest` | edit + edit_post | Body `post_id, content, keyword`. Internal link suggestions |
| GET | `/indexnow` · POST `/indexnow/submit` · POST `/indexnow/key` | manage (instant_indexing) | Key, key-file URL and log / submit `urls[]` (same host only) / new key |

Public URLs added in 1.1.0: `/llms.txt` (module llms_txt), `/{indexnow-key}.txt` (module instant_indexing). Shortcode `[rankcraft_html_sitemap post_types="" taxonomies="" limit=""]`. Blocks `nexpress-seo/faq`, `nexpress-seo/howto`.

### Hooks added in 1.1.0 (used by RankCraft SEO Pro)

| Filter | Purpose |
|---|---|
| `rankcraft_seo_redirect_match_types` | Redirect match types available (Free: exact, contains, starts, ends; Pro adds regex) |
| `rankcraft_seo_schema_types` | Per-post rich-result types offered in the editor |
| `rankcraft_seo_product_schema` | Product node (args: node, WC_Product) |
| `rankcraft_seo_gsc_report` · `rankcraft_seo_gsc_max_days` | Search Console report / longest range |
| `rankcraft_seo_analysis_content` | Content analysed (page builders, ACF) |
| `rankcraft_seo_module_enabled` | Module switch (args: enabled, id) |
| `rankcraft_seo_ga4_print` | Whether the GA4 tag prints on this request |
| `rankcraft_seo_indexnow_pre_submit` | Short-circuit or change an IndexNow submission |

UI slots (via `window.RankCraftSEO.registerPage`): `woocommerce.advanced`, `analytics.tracking`.

### RankCraft SEO Pro 1.1.0 routes (same namespace, registered only with Pro)

`/hub/status|verify|disconnect|settings`, `/pro/settings`, `/pro/tracked` (GET/POST keyword list, ≤ 100), `/pro/schema/types|templates|posts|post/{id}`, `/ai/status|key|run`, `/audit`, `/audit/start|step|export`, `/bulk/meta`, `/pro/images/bulk|template`. Every Pro route except `/hub/*` answers **403 `nxseo_pro_locked`** unless the site holds a verified NextPress Hub entitlement. Pro 1.1 no longer registers redirect, Search Console, Local SEO or WooCommerce-status routes; those are Free's.

Errors use the standard WordPress `{code, message, data:{status}}` shape with codes prefixed `nexpress_seo_`. Status codes: 400 for validation errors, 401 when not logged in, 403 when a capability is missing, 404 when an object is not found, 502 when a same-site fetch fails.

Pro endpoints are registered by RankCraft SEO Pro in this same namespace through `rankcraft_seo_rest_controllers`.


## Changes in 1.2.0
- `GET /content`: `status` also accepts keys registered with `rankcraft_seo_content_filters` (validated; unknown keys → 400). Rows may carry extra fields added by `rankcraft_seo_content_rows` (Pro adds `perf`).
- `GET/POST /settings`: `redirections.auto_post_redirect` (bool, default on), `redirections.fallback` (`none|home|custom`), `redirections.fallback_url`.
- `GET /analytics/status`: `scopes` (requested) and `granted`.

### PHP hooks added in 1.2.0
| Hook | Type | Arguments |
|---|---|---|
| `rankcraft_seo_google_scopes` | filter | `string[] $scopes` |
| `rankcraft_seo_oauth_broker_url` | filter | `string $url` (central service address) |
| `rankcraft_seo_google_via_hub` | filter | `bool $on` (default false: use the NextPress Hub's shared connection on Hub-paired sites) |
| `rankcraft_seo_broker_client_ip` | filter | `string $ip` (broker rate limits behind a proxy) |
| `rankcraft_seo_broker_revoke_at_google` | filter | `bool $revoke, string $site` |
| `rankcraft_seo_content_filters` | filter | `array $key => $label` |
| `rankcraft_seo_content_query_args` | filter | `array $args, string $status` |
| `rankcraft_seo_content_rows` | filter | `array $rows, WP_Query $q` |
| `rankcraft_seo_schema_definitions` | filter | `array $definitions` (validated: label, fields with known types) |
| `rankcraft_seo_schema_build` | filter | `array|null $node, string $type, array $data, array $ctx` |
| `rankcraft_seo_schema_node` | filter | `array $node, string $type, array $ctx` |
| `rankcraft_seo_post_meta_sanitize` | filter | `mixed $value, string $key, mixed $raw` |
| `rankcraft_seo_editor_enqueue` | action | `WP_Post $post, string $mode` (`block|classic`) |
| `rankcraft_seo_redirect_before` | filter | `bool $continue, int $id, string $target, int $code` — return false to stop the redirect |

JS: `window.RankCraftSEOEditor = { registerSection(id, tab, Component, order), ui, api, React }`; `window.RankCraftSEO.charts`.


## Central Google OAuth service (RankCraft server only, since 1.5.0)
Namespace `nextpress/v1`, registered only when `RANKCRAFT_SEO_OAUTH_BROKER` is on. Not used by browsers except `connect` and the callback. Details: GOOGLE-OAUTH.md.

| Method | Route | Auth | Purpose |
|---|---|---|---|
| POST | `/seo-google/sites` | none, 20/h per IP | Register `{home, return_url, name}` → `{site, secret}` |
| POST | `/seo-google/authorize` | site signature | `{site_state, scopes, user}` → `{url}` of the confirmation page (ticket, 10 min) |
| GET/POST | `/seo-google/connect` | ticket + browser cookie | Confirmation page; POST continues to Google (state + PKCE) |
| GET | `/google/callback` | state + browser cookie | The one Google redirect URI (shared with the NextPress Hub; only states starting with `nxseo.` are handled) |
| POST | `/seo-google/exchange` | site signature | `{handoff, site_state}` → access token, expiry, scopes, account e-mail |
| POST | `/seo-google/token` | site signature, 240/h | Fresh access token (`force` to skip the cache) |
| POST | `/seo-google/revoke` | site signature | Forget (and, when safe, revoke) the site's tokens |

Signature headers: `X-NexPress-Site`, `X-NexPress-Time`, `X-NexPress-Nonce`, `X-NexPress-Signature` = HMAC-SHA256(site secret, `NXSEO1\n{time}\n{nonce}\nPOST\n{operation}\n{site}\n{sha256(body)}`); 5-minute window, nonces single-use.
