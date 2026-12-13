# RankCraft SEO 1.1.0 — Completed Feature Checklist (Rank Math Free 1.0.283 parity)

Final status of every row in `FEATURE-AUDIT.md`. "Verified" means an executed test, listed in `QA-REPORT.md`; "Built" means the code is in place but no live test was run in this environment.

Legend: ✅ Completed and verified · 🟡 Completed, requires testing in a real environment · ⛔ Not implemented (reason given) · 🔒 Pro (NextPress Hub membership)

## Setup & dashboard
| Feature | Status | Notes |
|---|---|---|
| Setup wizard (Easy / Advanced) | ✅ | Site type, knowledge graph, logo, social image, sitemap, indexing rules, GA4, modules. Dashboard banner until completed or dismissed |
| SEO dashboard | ✅ | Unchanged plus wizard banner |
| Module manager | ✅ | 14 modules; switched-off modules load no code and their REST routes answer 403 |
| Status page (system info, tables, cron, conflicts) | ✅ | Status & Tools |
| Database tools | ✅ | Recalculate scores and recount links (batched), clear caches, flush rewrites, reset hits, clear 404 log, reset settings with snapshot |
| Configuration import/export | ✅ | Unchanged |
| Version control (roll back plugin version) | ⛔ | Needs a WordPress.org release history; not before the first directory release |

## SEO metadata
| Feature | Status | Notes |
|---|---|---|
| Title, description, focus keyword, canonical, robots, OG, Twitter | ✅ | |
| Templates and variables | ✅ | **Bug fixed:** `%%date%%`, `%%category%%` etc. were damaged on save in 1.0.x; repaired on upgrade |
| Post type & taxonomy templates | ✅ | |
| Post type archive templates | 🟡 | Per-CPT archive title/description/noindex with `%%pt_plural%%`. Not exercised live: the test sites have no CPT with an archive |
| Author / date / search / 404 templates | ✅ | |
| Strip category base | ✅ | `/category/x/` → 301 → `/x/` |
| Remove `?replytocom` | ✅ | 301 to the clean URL |
| RSS before/after content | ✅ | kses-filtered |
| nofollow on image file links | ✅ | |
| Verification, robots.txt editor, role manager | ✅ | |
| `.htaccess` editor | ⛔ | By design: a bad edit can take a site offline, and the file is outside what an SEO plugin should write |

## Content analysis
| Check | Status | Notes |
|---|---|---|
| Existing 1.0 checks | ✅ | |
| Focus keyword used before | ✅ | |
| Number / power word / sentiment in title | ✅ | Word lists are English; the checks are skipped on other locales rather than giving wrong results |
| Table of contents for long content | ✅ | 1,500+ words |
| Page-builder content (Elementor, Divi, ACF) | 🟡 | Elementor data walk verified with stored `_elementor_data`; Elementor, Divi and ACF themselves are not installed here |
| Frontend SEO score badge | ⛔ | Not built in 1.1.0; low value and Rank Math marks it optional |

## Schema
| Feature | Status | Notes |
|---|---|---|
| Automatic graph | ✅ | |
| Default type per post type | ✅ | |
| Per-post rich result (Book, Course, Event, JobPosting, MusicAlbum, Person, Product, Recipe, Restaurant, Service, SoftwareApplication, VideoObject) | ✅ | Editor Schema tab; variables resolved; local dates get the site timezone |
| FAQ and How-to blocks | ✅ | Dynamic blocks; no duplicate node when Pro's builder provides one |
| Validation & preview | ✅ | |
| Schema templates, multiple and custom schema | 🔒 | Pro |

## Sitemap
| Feature | Status | Notes |
|---|---|---|
| XML index, CPT, taxonomies, authors, images, exclusions | ✅ | |
| HTML sitemap | ✅ | `[rankcraft_html_sitemap]` shortcode (no separate block; the Shortcode block covers it) |
| News / Video sitemap | 🔒 | Pro (Pro in Rank Math as well) |

## Redirects & 404
| Feature | Status | Notes |
|---|---|---|
| Redirect manager: 301/302/307/410/451, exact, contains, starts with, ends with, hits, loop and duplicate protection, CSV | ✅ | Moved from Pro to Free |
| Regex redirects | 🔒 | Pro; rules are kept but not applied while the entitlement is inactive |
| 404 monitor | ✅ | Moved from Pro to Free |
| Import from Rank Math | ✅ | Preview, duplicate skip, rollback |
| Import from Redirection plugin | 🟡 | Same code path; not run against a real Redirection install |

## Other
| Feature | Status | Notes |
|---|---|---|
| Breadcrumbs | ✅ | |
| Link counter | ✅ | Content SEO column (internal · external · incoming) |
| Internal link suggestions | ✅ | Editor sidebar |
| Image ALT/title automation | ✅ | Pro keeps bulk/AI ALT |
| WooCommerce basics (Product schema, remove WC markup, noindex cart/checkout/account and hidden products, brand from `product_brand`) | 🟡 | Moved to Free. **WooCommerce could not be installed in this test environment** (the install was blocked), so no live WooCommerce test ran |
| WooCommerce brand attribute, GTIN field, variation canonicals | 🔒 | Pro |
| Local SEO | ✅ | Moved to Free; LocalBusiness on home and chosen pages only once street, city and country are set |
| Instant Indexing (IndexNow) | ✅ | Key file, auto-submit (skipped on local/dev hosts), manual submit, log. Submission to the IndexNow API itself is not verifiable offline |
| llms.txt | ✅ | Excludes noindexed content |
| Gutenberg / Classic editor | ✅ | |
| bbPress | 🟡 | Handled through post type and taxonomy settings; bbPress not installed here |
| BuddyPress | 🟡 | Profile/group titles, descriptions, noindex; BuddyPress not installed here |
| Multisite | ✅ | Network activation, tables for new sites, per-site settings |
| Web Stories | 🟡 | Through post type settings; plugin not installed here |

## Integrations & migration
| Feature | Status | Notes |
|---|---|---|
| Search Console overview | 🟡 | Moved to Free (performance, queries, pages; 7/28/90 days). OAuth needs a real Google project, so it was not run here |
| Keyword tracking, 480-day range | 🔒 | Pro |
| Google Analytics 4 tag | ✅ | Opt-in Measurement ID; admins excludable |
| Import Yoast / Rank Math / AIOSEO | ✅ | |
| Import SEOPress | ✅ | |
| Rank Math per-post schema type mapping | ✅ | |
| Pro 1.0 → Free 1.1 data move | ✅ | Preview, run, rollback |

## Not in Free by design (Rank Math needs its own cloud service for these)
Content AI, AI Visibility, Rank Math Agent: no RankCraft equivalent in Free. RankCraft SEO Pro's AI features use the site owner's own AI provider key, and only with a NextPress Hub membership.
