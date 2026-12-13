# Feature Audit — RankCraft SEO 1.0.0 vs Rank Math SEO Free 1.0.283

**Phase 1 (before the parity upgrade).** Produced on 2026-12-08 by reading the RankCraft SEO Free 1.0.0 and Pro 1.0.0 source and the Rank Math Free 1.0.283 zip (`includes/module/class-manager.php` module list, `includes/modules/*`, `includes/admin/importers`, `includes/3rdparty`, settings and metabox code). Rank Math is used only as a *feature reference*; nothing is copied.

Statuses: **Completed** · **Partially implemented** · **Missing** · **Broken** · **Requires testing**.
"Pro" means the feature existed only in RankCraft SEO Pro at the time of the audit.

Decision (owner, 2026-12-08): features that Rank Math ships in its *Free* edition move to RankCraft SEO Free at the same level; RankCraft SEO Pro keeps the advanced layer. Pro-only Rank Math modules (News/Video sitemap, Link Genius, Podcast, bbPress module) stay out of Free.

## Setup & dashboard
| Feature (RM Free) | RankCraft before | Status | Planned action |
|---|---|---|---|
| Setup wizard (Easy / Advanced) | none | Missing | Build wizard: site type, knowledge graph, sitemap, SEO tweaks, modules, optional Search Console |
| SEO dashboard | Dashboard screen (score, issues, sitemap, activity) | Completed | Keep; add module cards |
| Module manager (enable/disable modules) | features are always on | Missing | Add `modules` settings + Modules screen; disabled modules load no code |
| SEO health / status page (system info) | dashboard issues only | Partially implemented | Add Status & Tools: system info, DB tables, conflict list |
| Database tools (recalculate scores, clear logs, …) | export/import + rollback | Partially implemented | Add Tools tab |
| Configuration import/export | JSON export/restore | Completed | — |
| Version control / rollback to older plugin version | none | Missing | Not implemented: needs WordPress.org release history (plugin not yet listed); documented |

## SEO metadata
| Feature | Before | Status | Action |
|---|---|---|---|
| SEO title, meta description, focus keyword | post + term fields, editor panel, templates | Completed | — |
| Canonical URL, robots meta (index/follow/noarchive/nosnippet/noimageindex, max-*) | yes | Completed | — |
| Open Graph, Twitter Cards | yes | Completed | — |
| Global title/description templates & variables | yes | Completed | — |
| Post type & taxonomy templates | yes | Completed | — |
| Post type **archive** titles/descriptions | hard-coded `Archive title %%sep%% Site` | Partially implemented | Add per-CPT archive templates |
| Author/date/search/404 templates | yes | Completed | — |
| Strip category base | none | Missing | Add (rewrite + redirect old URLs) |
| Remove `?replytocom` | none | Missing | Add |
| RSS feed before/after content | none | Missing | Add |
| nofollow image file links | none | Missing | Add |
| Webmaster verification, robots.txt editor, role manager | yes | Completed | — |
| `.htaccess` editor | none | Missing | **Not implemented by design** (can take a site down; outside WordPress.org best practice) |

## Content analysis
| Check | Before | Status | Action |
|---|---|---|---|
| SEO score, focus keyword in title/description/URL/intro/subheadings/ALT, density, content length, title/description length, URL structure, internal/external links, images, subheadings, Flesch, sentence/paragraph length | 21 checks | Completed | — |
| Focus keyword used before (unique) | none | Missing | Add |
| Number / power word / sentiment word in title | none | Missing | Add (English word lists) |
| Table of contents present (long content) | none | Missing | Add |
| Analysis of page-builder content (Elementor, Divi) | raw `post_content` only | Broken for builder pages | Analyze rendered builder content |
| Frontend SEO score badge | none | Missing | Optional shortcode/badge |

## Schema
| Feature | Before | Status | Action |
|---|---|---|---|
| Automatic graph: WebSite, WebPage, Organization/Person, Article/BlogPosting/NewsArticle, BreadcrumbList, ImageObject | yes | Completed | — |
| Default schema type per post type | yes | Completed | — |
| Per-post schema type with fields (Article, Book, Course, Event, JobPosting, Music, Person, Product, Recipe, Restaurant, Service, SoftwareApplication, VideoObject) | Pro (Schema Builder) | Pro | Move single-schema-per-post to Free; Pro keeps multiple schemas, conditional templates, custom JSON-LD, extra types |
| FAQ & HowTo blocks with schema | Pro (builder only) | Missing in Free | Add Gutenberg FAQ + HowTo blocks |
| Validation & preview | yes | Completed | — |

## Sitemap
| Feature | Before | Status | Action |
|---|---|---|---|
| Index, posts/pages/CPT, taxonomies, authors, images, exclusions, caching, XSL | yes | Completed | — |
| HTML sitemap (shortcode/page) | none | Missing | Add `[rankcraft_html_sitemap]` + block |
| News / Video sitemap | Pro | Pro in RM too | Stay Pro |

## Redirects & 404
| Feature | Before | Status | Action |
|---|---|---|---|
| Redirection manager (301/302/307/410/451), hit counter, loop/duplicate protection, CSV import/export | Pro | Pro | Move to Free (exact, contains, starts/ends with). Pro keeps regex rules |
| 404 monitor | Pro | Pro | Move to Free |
| Import from Rank Math / Redirection plugin | none | Missing | Add |

## Other SEO features
| Feature | Before | Status | Action |
|---|---|---|---|
| Breadcrumbs (block, shortcode, template tag, schema) | yes | Completed | — |
| Link counter (internal/external/incoming) | none | Missing | Add links table + Content SEO columns |
| Internal link suggestions | none | Missing | Add editor suggestions (keyword/title match) |
| Image ALT/title automation | ALT fallback + title from filename | Completed | — (Pro keeps bulk/AI ALT) |
| WooCommerce SEO (Product schema, cart noindex, duplicate markup removal) | Pro | Pro | Move basics to Free; Pro keeps brand/GTIN mapping, variation canonicals |
| Local SEO (LocalBusiness, hours, geo, shortcode) | Pro | Pro | Move to Free |
| Instant Indexing (IndexNow) | none | Missing | Add (no account needed) |
| llms.txt | none | Missing | Add |
| Elementor / Divi compatibility | not handled | Missing | Builder content in analysis; avoid duplicate meta |
| Gutenberg / Classic editor | sidebar + metabox | Completed | — |
| bbPress | CPTs work through post type settings | Requires testing | Verify CPT settings apply (RM's dedicated bbPress module is Pro) |
| BuddyPress | none | Missing | Title/description/noindex for profiles and groups |
| Multisite | per-site activation only | Partially implemented | Network activation + new-site install + per-site uninstall |
| ACF / Web Stories (RM Free modules) | none | Missing | ACF field content in analysis; Web Stories via CPT settings |

## Integrations & migration
| Feature | Before | Status | Action |
|---|---|---|---|
| Google Search Console | Pro | Pro | Move overview (performance, top queries/pages) to Free; Pro keeps keyword tracking |
| Google Analytics (GA4 tag) | none | Missing | Add Measurement ID → gtag output |
| Import Yoast / Rank Math / AIOSEO (meta, settings) | yes, with rollback | Completed | — |
| Import SEOPress | none | Missing | Add (meta + titles) |
| Schema / redirect migration from Rank Math | none | Missing | Add redirects import; RM per-post schema type mapping |

## Architecture & data notes
- Versions: Free 1.0.0 (DB 1.0.0), Pro 1.0.0. No release on WordPress.org yet.
- Free tables: `nexpress_seo_activity_logs`, `nexpress_seo_migration_backup`. Pro tables: `nexpress_seo_redirects`, `nexpress_seo_404_logs`, `nexpress_seo_audit`, `nexpress_seo_analytics_cache`.
- **Correction (made during implementation):** a first reading of Pro's migrator suggested the Pro tables were prefixed `nexpress_seo_pro_`. The installed tables actually use the names above, the same names Free 1.1 needs for redirects and the 404 log. Free 1.1 therefore *adopts those tables in place* (no copy, no duplicate rows), and Pro 1.1 no longer lists them for removal on uninstall. A copy step remains only for the unreleased `nexpress_seo_pro_*` names.
- No duplicated or broken REST endpoints found. Functional defects found: the builder-content analysis gap above, and one found later (see below).

## Defect found during the upgrade (Broken → fixed in 1.1.0)
| Item | Status before | Fix |
|---|---|---|
| Title/description templates containing variables whose names start with two hex letters (`%%date%%`, `%%category%%`, `%%description%%` …) | **Broken.** 1.0.x saved templates through `sanitize_text_field()`/`sanitize_textarea_field()`, which strip `%XX` sequences, so `%%date%%` was stored as `%te%%` and `%%category%%` as `%tegory%%`. Affected settings, post meta and term meta. | New `Core\Text` sanitizers protect `%` while sanitizing; a one-time, logged and reversible repair (`Database\TemplateRepair`) restores damaged values on upgrade. |
| Settings/tool tabs | **Broken (layout).** Inactive tab panels rendered as empty 20 px blocks, pushing later tabs' content down. | Inactive panels are hidden. |

The final status of every row above is in `FEATURE-CHECKLIST.md`.
