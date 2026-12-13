# RankCraft SEO — Testing Report

> **1.1.0:** the executed test results for the parity release are in **QA-REPORT.md**. This file keeps the 1.0.0 results.

## 1.0.0

Run on 2026-12-08 against WordPress trunk (7.3-alpha-65964) using the SQLite Database Integration drop-in, PHP 8.3.6 and Chrome (headless).

## Build checks
| Check | Result |
|---|---|
| `npm install` | Pass |
| `tsc -b` (strict) | Pass, 0 errors |
| `npm run build` (admin and editor bundles) | Pass |
| `php -l` on every PHP file | Pass |
| PHPCS with Plugin Check's own rulesets (`plugin-check.ruleset.xml`, `plugin-review.xml`, from WordPress/plugin-check) | 0 errors, 0 warnings, after fixes (heredoc removed, `load_plugin_textdomain` removed, dynamic `prepare()` annotated) |
| WPCS security sniffs (EscapeOutput, NonceVerification, ValidatedSanitizedInput, PreparedSQL) | 0 errors |
| `wp i18n make-pot` | 777 strings (PHP and JS) |

**Not run:** the full Plugin Check plugin (it needs Composer packages, and packagist.org was not reachable from the build environment). Its PHPCS rulesets above are the code-level part of Plugin Check. The readme and header checks were done by hand. Run Plugin Check inside WordPress before you submit.

## Interface update: WPMU DEV Shared UI design system (executed 2026-12-08)
| Check | Result |
|---|---|
| `tsc -b` strict, `npm run build` (admin + editor) | Pass, 0 errors |
| PHPCS Plugin Check rulesets on Free (`plugin-check.ruleset.xml`, `plugin-review.xml`) | 0 errors, 0 warnings |
| `php -l` on every PHP file | Pass |
| Fresh install from the new `rankcraft-seo-free.zip` on a new site, activate, deactivate, uninstall (default keeps data; "Remove all data" removes tables, options, meta, caps) | Pass |
| All 14 Free screens render in Shared UI styling (desktop 1440 px screenshots) | Pass |
| Mobile (390 px): header, page picker, cards stack; tables scroll horizontally | Pass |
| Command search ("/"), notifications popover, account menu, row action menu, toasts | Pass |
| Tabs: Arrow keys move focus and selection (Radix), active tab styled | Pass |
| Toggle → Save → toast "Settings saved." → setting persisted, then reverted | Pass |
| Block editor sidebar: save title/description through `savePost()`, values stored | Pass |
| Classic editor metabox and term fields: save and front-end output | Pass |
| Browser console on all screens | No errors other than blocked external requests (Gravatar) in the sandbox |
| `debug.log` | No PHP notices/warnings from either plugin (only core "cannot reach WordPress.org" warnings from the offline sandbox) |
| RankCraft CSS/JS on unrelated admin pages (Posts, Settings → General) | Not loaded; no Shared UI body class |
| Free alone: Pro routes show upgrade screens, Pro REST routes do not exist | Pass |

## Free plugin tests (all executed)
| Test | Result |
|---|---|
| Fresh install from `rankcraft-seo-free.zip` (`wp plugin install … --activate`) | Pass |
| Activation creates the 2 tables and grants capabilities to Administrator and Editor | Pass |
| Deactivation keeps data | Pass |
| Uninstall (default) keeps post meta and settings | Pass |
| Uninstall with "Remove all data" deletes meta, options and tables, and removes capabilities | Pass |
| Frontend: title, meta description, canonical, robots (wp_robots), OG, Twitter, article tags on a post | Pass |
| Frontend: category archive, homepage, search (noindex), 404 (noindex) | Pass |
| JSON-LD is valid JSON. Graph: Organization, WebSite, BreadcrumbList, ImageObject, WebPage, BlogPosting | Pass |
| Sitemap index, post, page and category sitemaps are well-formed XML. `/sitemap.xml` returns a 301 to the index. The XSL is well-formed | Pass |
| robots.txt includes the sitemap line | Pass |
| Breadcrumb trail on a category archive (schema) | Pass |
| XSS: `"><script>` in the meta description is stripped and escaped. A `javascript:` canonical is rejected | Pass |
| REST: every Free endpoint returns 200 for an admin | Pass |
| REST: anonymous → 401, subscriber → 403 | Pass |
| REST: `/analyze/url` with an external host → 400 | Pass |
| Settings sanitization (HTML stripped from the organization name; administrator forced into manage roles) | Pass |
| Import from Yoast (title, description, noindex) and Rank Math (title, robots array → nofollow and noarchive), with variable conversion | Pass |
| Import rollback restores the previous state | Pass |
| JSON export and restore (matched by ID and slug) | Pass |
| Block editor: sidebar renders, live score, SERP preview resolves variables, meta saves through `savePost()` | Pass |
| Classic Editor meta box: fields save through hidden inputs | Pass |
| Term edit screen: custom SEO title renders on the archive | Pass |
| Admin screens (Dashboard, Analyzer, Content SEO, Titles & Meta, Schema, Sitemap, Image SEO, Redirections lock, Settings, Import & Export) render with no JS errors | Pass |

## Not yet tested
- MySQL or MariaDB. Only SQLite was used. The SQL is standard and uses `dbDelta` and `prepare()`, but test on MySQL before release.
- Multisite network activation.
- WooCommerce product screens. WooCommerce could not be installed in the build environment.
- All in One SEO import with real AIOSEO tables. The code path exists but no fixture was available.
- Released WordPress versions 6.4–7.1. Testing ran on trunk only.
- Every item in the Pro, Integration and Hub test lists. RankCraft SEO Pro has not been built yet (see below).

## RankCraft SEO Pro
Not delivered in this build. Membership verification, Pro downloads and update authorization have to use the existing NextPress Hub APIs, and the specification forbids inventing endpoints, tables or authentication. The Hub and Connector source code is needed to implement and test them.
