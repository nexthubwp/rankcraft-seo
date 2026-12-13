> **1.2.0 (2026-12-08):** the executed 1.2 results for Free and Pro (static checks, Free regression suite 36/36 on both sites, auto-redirects, new hooks, Pro feature tests, entitlement, migration, multisite) are in RankCraft SEO Pro's `docs/TESTING.md` → "1.2.0 QA report". The 1.1.0 report below is unchanged.

# RankCraft SEO 1.1.0 / RankCraft SEO Pro 1.1.0 — Security & QA Report

Executed on 2026-12-08. Environment: WordPress 7.3-alpha (trunk) on SQLite (SQLite Database Integration 3.2.0), PHP 8.3.6, Chrome (Playwright). Four sites were used:

| Site | Purpose |
|---|---|
| A | Free only |
| B | Free + Pro + NextPress Connector, connected to a local NextPress Hub |
| C | Local NextPress Hub, used to switch the membership between active and expired |
| D | Fresh 1.0.0 install, then upgraded to 1.1.0, then converted to multisite |

Everything below marked **PASS** was executed. Anything not executed is listed under *Not executed* with the reason.

## 1. Static checks
| Check | Result |
|---|---|
| `php -l` on all 110 PHP files (Free + Pro) | PASS, 0 errors |
| TypeScript `tsc` (Free, Pro) | PASS, 0 errors |
| Production builds (Free admin + editor + blocks; Pro) | PASS |
| PHPCS with Plugin Check's `plugin-check.ruleset.xml` and `plugin-review.xml` (Free, Pro) | PASS, 0 errors, 0 warnings (the ruleset was confirmed live: a deliberate `echo $_GET` probe produced warnings) |
| Plugin Check *plugin* (runtime checks) | Not run. The Plugin Check plugin's Composer dependencies are not installed here; only its PHPCS rulesets were used |

## 2. REST API (Site A, `rest_do_request`, 35 assertions, all PASS)
- Anonymous requests to `/status`, `/modules`, `/setup`, `/migration`, `/indexnow`, `/import/redirects`, `/redirects` and `POST /tools/reset_settings` all return 401.
- A subscriber gets 403 on `/status` and `/links/suggest`.
- `GET /modules` returns 14 modules; `/status` lists all five Free tables as existing.
- A switched-off module returns 403 `nxseo_module_disabled`; switched back on, 200.
- All non-batched tools return 200. `recalculate_scores` and `reindex_links` run to `done = total`.
- `reset_settings` without `confirm` is refused (400); an unknown tool is refused (400).
- Wizard: the save sanitizes HTML out of the organization name, rejects an invalid GA4 ID and sets the completed flag.
- Settings reset followed by rollback restores the previous separator.
- `links/suggest` returns a list; Custom schema is refused in Free; Event schema is sanitized (`<script>` removed); `rss_after` is kses-filtered.

## 3. Front end (Site A)
| Test | Result |
|---|---|
| Title, description, canonical, OG, Twitter tags on a post | PASS |
| JSON-LD graph: Organization, WebSite, BreadcrumbList, WebPage + per-post Event; Article node removed when a rich result replaces it | PASS |
| Event `startDate` gets the site timezone (`2027-01-01T20:00:00+00:00`) | PASS |
| FAQ and How-to blocks add FAQPage/HowTo nodes (from the 1.1 development run, re-checked) | PASS |
| Local SEO: Bakery node only on the chosen contact page and only once street, city and country are set; absent on other posts | PASS |
| Sitemaps: index (well-formed XML), post, page, category | PASS (200) |
| `robots.txt` lists the sitemap | PASS |
| `llms.txt` lists indexable posts with descriptions | PASS |
| IndexNow key file served (200); wrong key gives 404 | PASS |
| `[rankcraft_html_sitemap]` renders the list | PASS |
| Strip category base: `/category/uncategorized/` → 301 → `/uncategorized/`, which returns 200 | PASS |
| `?replytocom=1` → 301 to the clean URL | PASS |
| RSS after-content with `%%postlink%%` | PASS |
| nofollow added to image file links | PASS |
| GA4 tag present when an ID is set; no admin scripts on the front end | PASS |

## 4. Redirects & 404
| Test | Result |
|---|---|
| Exact 301, starts-with 302, contains 302, 410 | PASS |
| Regex rule refused in Free | PASS |
| Rank Math redirect import: 5 source rows → preview 4 new, 1 unsupported (regex) → 4 created → re-preview 0 new, 4 duplicates → rollback removes them → re-import | PASS (after two fixes, below) |
| Serialized object in a Rank Math row is not instantiated (`allowed_classes => false`) | PASS (no error, row ignored) |
| Pro active: regex rule `/blog/2024/hello` → 302 | PASS |
| Hub membership expired: regex → 404, exact rules still 301, `/pro/tracked` → 403 `nxseo_pro_locked`, tracked keywords and regex rules kept; membership active again → regex 302 | PASS |

## 5. Migration
| Test | Result |
|---|---|
| 1.0.0 → 1.1.0 upgrade on Site D: DB version 1.1.0, custom separator kept, post title and keyword meta kept, five tables created | PASS |
| Pro 1.0 → Free move on Site B: settings sections copied, tables adopted in place (from the 1.1 development run) | PASS |
| Variable repair: damaged `%te%%`/`%tegory%%` in settings, post meta and term meta restored; `50%% off` and `100%25` untouched; rollback restores exactly; a setting edited after the repair is not reverted by the rollback | PASS |
| SEOPress import: title variables converted, noindex mapped, canonical and keyword imported, an existing RankCraft description **not** overwritten; rollback restores all four values | PASS |

## 6. Multisite (Site D converted)
Network activation; a new site gets its own five tables and DB version 1.1.0 (`wp_initialize_site`); per-site settings are isolated (different separators); the sub-site sitemap index is served. **PASS.**

## 7. Admin UI (Chrome)
Screens checked: Dashboard (wizard banner), Modules, Status & Tools, Setup Wizard, Settings (Instant Indexing, llms.txt, Links), Titles → Archives, Content SEO (link column), Import & Export (redirect import), Redirections, and the block editor (Schema tab rich result with save, link suggestions). Pro: Analytics → Keyword tracking slot. No JavaScript errors from the plugins. The only console errors were blocked external requests (avatars) in the sandbox. Debug log: no notices from either plugin.

## 8. Performance (Site A, uncached page, PHP built-in server)
- Plugin database queries on a single post: 2, about 1.2 ms in total (redirect map transient and term meta). Before this pass there were 6. The IndexNow key, Search Console token, DB version and rewrite-flush flag are no longer read per request, or are autoloaded.
- Response time with OPcache on: 88 ms with the plugin vs 100 ms without, in back-to-back runs of 20. The difference is within noise.
- With OPcache off: +28 ms, which is PHP parse time. Production servers normally run OPcache.
- No plugin CSS/JS on the front end except the opt-in GA4 tag.

## 9. Security review (1.1 code)
- Every new route has a `permission_callback`: manage capability plus a module check, or edit plus `edit_post`. No `__return_true`.
- Nonces: REST uses the `wp_rest` nonce. Classic and term forms use their own nonces (unchanged).
- SQL: all new queries use `$wpdb->prepare()`. Table names come from `Migrator::table()`.
- Output: React escapes by default. PHP output uses `esc_*`. `llms.txt` is plain text. RSS additions are kses-filtered.
- Open redirects: no redirect takes its target from the request. Redirect-manager targets are set by users with the manage capability and validated as http(s) or site paths. External targets are allowed on purpose, as in every redirect manager. IndexNow only submits URLs on the site's own host. `replytocom` and category-base redirects use `wp_safe_redirect` to local URLs.
- Credentials: Search Console secrets and tokens are encrypted with libsodium, with the key derived from WordPress salts or `RANKCRAFT_SEO_KEY`. They are never returned to the browser (only `secret_set`).
- Deserialization of other plugins' data: `unserialize( …, [ 'allowed_classes' => false ] )`.
- Pro entitlement is verified server-side on every Pro route and every Pro hook. The UI only mirrors it.

## Defects found and fixed during QA
1. **`%%variables%%` damaged on save** (1.0.x defect): `sanitize_text_field()` stripped `%da`, `%ca`, `%de`. Fixed with `Core\Text`, plus a one-time repair with rollback.
2. **Tab layout:** inactive tab panels took up space and pushed content down. Fixed.
3. **Redirect import duplicates:** non-exact rules were not detected as duplicates, so importing twice doubled them. Fixed: duplicates are now matched on source and match type.
4. **Rank Math "starts with" rules imported without a leading slash** never matched. Fixed.
5. **Redirection plugin `action_data`** would have been read as empty for plain URLs. Fixed while hardening deserialization.
6. **Hidden wizard page** caused a PHP 8 deprecation (`strip_tags(null)`) in the admin header. Fixed.
7. **Per-request option reads** (see Performance). Fixed.
8. **Pro uninstall would delete Free's redirects:** with "Remove data on uninstall" on, Pro's `uninstall.php` still dropped `nexpress_seo_redirects` and `nexpress_seo_404_logs`, which Free owns since 1.1. Fixed: Pro drops only its own tables. Verified on the multisite test site: the audit table was removed, and Free's redirects, 404 and links tables were kept on both sites.
9. **WordPress.org trialware risk:** Free contained the regex matcher, switched on only when Pro was active. Moved: regex validation and matching now live only in Pro, behind generic hooks in Free. Re-verified: Pro active gives a 302 with captures (`/blog/2024/hello` → `/archive/hello?id=2024`); expired gives 404; Free alone refuses regex rules.

## Not executed (and why)
| Test | Reason |
|---|---|
| WooCommerce live test | Installing WooCommerce into the test sites was blocked by this environment's safety controls; the WordPress.org download host is also unreachable. WooCommerce code paths are unchanged from Pro 1.0 apart from the namespace move, but they have **not** been run against WooCommerce in this release |
| Google Search Console / OAuth | Needs a real Google Cloud OAuth client and a verified property |
| IndexNow API submission | Outbound network is blocked; automatic submission is skipped on local hosts by design |
| Elementor, Divi, ACF, BuddyPress, bbPress, Web Stories, Redirection plugin | Not installed. Elementor content extraction was tested with stored `_elementor_data` only |
| Plugin Check plugin (runtime) | Dependencies not installed; PHPCS rulesets were run instead |
| Rich Results Test / Schema.org validator (online) | Offline sandbox; JSON-LD was validated for structure and required fields locally |
