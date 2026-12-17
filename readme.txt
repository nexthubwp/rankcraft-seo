=== RankCraft SEO ===
Contributors: rankcraft
Tags: seo, xml sitemap, schema, redirects, local seo
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 2.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Complete SEO: titles and meta, content analysis, schema, sitemaps, redirects, 404 monitor, local SEO, WooCommerce SEO and migration tools.

== Description ==

RankCraft SEO gives every WordPress site a complete SEO toolkit with a modern interface. Everything in this plugin works on its own and needs no account and no license key. Google Search Console, Google Analytics and IndexNow are optional connections that you switch on yourself (see "External services").

A setup wizard configures the essentials in a couple of minutes, and the Modules screen switches off anything you don't need. A switched-off module loads no code.

= SEO metadata =
* SEO title, meta description and focus keyword for posts, pages, products, custom post types and taxonomy terms
* Title and description templates with variables such as `%%title%%`, `%%sitename%%`, `%%sep%%`, `%%excerpt%%`, `%%category%%` and `%%custom_field:name%%`
* Templates for post type archives, author, date, search and 404 pages
* Canonical URLs, plus noindex, nofollow, noarchive, nosnippet and noimageindex controls
* Open Graph and Twitter / X Card tags with live social previews
* Google-style search result preview for desktop and mobile

= SEO Analyzer =
* An SEO score out of 100, updated live while you write
* Checks for the title, meta description, keyword placement and density, headings, content length, image ALT text, internal and external links, URL structure, readability (Flesch reading ease, sentence and paragraph length), keyword already used elsewhere, numbers, power and sentiment words in the title, and a table of contents for long content
* Analyzes content built with Elementor, Divi and ACF text fields
* Analyze any page on your site from the SEO Analyzer screen, and export the report as a CSV file

= Schema (JSON-LD) =
* One connected graph per page with WebSite, WebPage, Organization or Person, Article, BlogPosting or NewsArticle, and BreadcrumbList
* Rich results per post: Book, Course, Event, Job Posting, Music Album, Person, Product, Recipe, Restaurant, Service, Software Application and Video
* FAQ and How-to blocks with FAQPage and HowTo schema
* A JSON-LD preview with structural validation in the admin

= XML sitemaps =
* Sitemap index with sitemaps for posts, pages, custom post types, categories, tags and authors
* Image entries, exclusions by ID or per post, automatic cache invalidation and manual regeneration
* A readable XSL stylesheet
* Replaces the WordPress core sitemap while it is active
* HTML sitemap shortcode: `[rankcraft_html_sitemap]`
* llms.txt for AI tools (optional)

= Redirects and 404 monitor =
* 301, 302, 307, 410 and 451 redirects with exact, contains, starts-with and ends-with matching, hit counters, loop and duplicate protection, and CSV import and export
* 404 monitor with one-click redirects
* Import redirects from Rank Math and the Redirection plugin

= Local SEO and WooCommerce =
* LocalBusiness schema with address, geo, opening hours and a `[rankcraft_local]` shortcode
* WooCommerce Product schema (price, availability, SKU, GTIN, reviews), no duplicate WooCommerce markup, and noindex for cart, checkout, account and hidden products

= More =
* Link counter and internal link suggestions in the editor
* Instant Indexing with IndexNow (optional)
* Google Search Console overview and Google Analytics 4 tag (optional)
* SEO tweaks: strip the category base, remove ?replytocom, nofollow image links, RSS before/after content
* BuddyPress profile and group SEO
* A robots.txt editor with a live preview
* Breadcrumbs as a block, a shortcode (`[rankcraft_breadcrumbs]`) or a template tag (`rankcraft_seo_breadcrumbs()`)
* Image SEO reports for missing ALT text and titles, with an optional automatic ALT fallback
* Webmaster verification for Google, Bing, Yandex, Baidu and Pinterest
* A Role Manager that controls who can manage settings and who can edit SEO fields
* Import from Yoast SEO, Rank Math, All in One SEO and SEOPress, with a preview, duplicate detection, logs and one-click rollback
* JSON export and restore of all RankCraft SEO data
* Works in the block editor, the Classic Editor and on WooCommerce product screens
* Status & Tools: system information, maintenance tools and a migration log with rollback

= RankCraft SEO Pro =
RankCraft SEO Pro is a separate extension that is available exclusively to NextPress Hub members. It adds an advanced schema builder with templates, regex redirects, keyword rank tracking, AI tools, a site audit, a bulk editor, news and video sitemaps, and advanced WooCommerce data. Every feature described above is included in this free plugin and keeps working without Pro.

== Privacy ==

RankCraft SEO does not collect personal data, does not phone home and does not track usage. SEO analysis runs on your own server, and the activity log stays in your own database.

== External services ==

The plugin contacts no external service unless you switch on one of the features below. Each is off until you configure it.

= Google Search Console and Google Analytics (Analytics module) =
Used to show clicks, impressions, CTR, positions, sitemaps (Search Console) and users, sessions, views and engagement (Google Analytics 4). Nothing is sent until an administrator clicks "Connect Google account".

Connecting goes through the RankCraft Google connection service at nexthubwp.com, operated by RankCraft, which holds the Google OAuth client so that you do not need a Google Cloud project. When you connect, your site sends nexthubwp.com its address, its admin-post address and its name to register, then your browser opens a RankCraft confirmation page and Google's sign-in page. RankCraft receives the Google authorization for your site, keeps the refresh token encrypted for your site only, and gives your site short-lived access tokens on request, together with the Google account e-mail address. Your Search Console and Analytics data is requested by your own site directly from Google (www.googleapis.com, analyticsadmin.googleapis.com, analyticsdata.googleapis.com) and is not sent to RankCraft. Data is requested when you open the Analytics screens and once a day by a scheduled task. Disconnecting deletes the tokens on your site and on nexthubwp.com. A site whose server configuration contains its own Google OAuth client talks to Google directly instead. No NextPress Hub account, NextPress Connector or membership is needed for this. [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

= Google Analytics 4 =
Used to add the GA4 measurement tag. If you enter a Measurement ID, your visitors' browsers load the gtag script from www.googletagmanager.com and send page views to Google Analytics, under your own Google Analytics account. Nothing is loaded while the field is empty. [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

= IndexNow (Instant Indexing module, off by default) =
Used to tell participating search engines (such as Bing, Yandex, Seznam and Naver) that a URL changed. When the module is on, the plugin sends your host name, your IndexNow key, the key file URL and the changed URLs of your own site to api.indexnow.org whenever content is published, updated or unpublished, or when you submit URLs manually. Automatic submission is skipped on local and development sites. [IndexNow terms](https://www.indexnow.org/terms), [Microsoft Privacy Statement](https://privacy.microsoft.com/privacystatement).

Links that only open in your browser and send nothing by themselves: the "Open Schema.org validator" button (validator.schema.org) and the OpenStreetMap link in the Local SEO shortcode.

== Installation ==

1. In your WordPress admin, go to Plugins → Add New, search for "RankCraft SEO", then install and activate it. You can also upload `rankcraft-seo.zip` from Plugins → Add New → Upload Plugin.
2. Open **RankCraft SEO → Dashboard** to see your site's SEO health.
3. If you used another SEO plugin, go to **RankCraft SEO → Import & Export** to migrate your data, then deactivate the other plugin.
4. Submit `https://your-site.com/sitemap_index.xml` in Google Search Console and Bing Webmaster Tools.

== Frequently Asked Questions ==

= Does RankCraft SEO conflict with Yoast SEO, Rank Math or All in One SEO? =
RankCraft SEO detects these plugins. While one of them is active, it does not print frontend SEO tags, so you never get duplicate titles or schema. Import your data first, then deactivate the other plugin.

= Will I lose my SEO data if I deactivate or delete the plugin? =
No. Deactivating never deletes anything. Deleting the plugin also keeps your data, unless you turn on Settings → Other → "Remove all data on uninstall".

= Do I need an account or an API key? =
No. Only the optional Google connection needs your Google account; you sign in with one click and need no Google Cloud project.

= How do I move from Rank Math? =
Go to Import & Export. Import the SEO data, title settings and redirects, check the preview, then deactivate Rank Math. Every import can be rolled back.

= How do I show breadcrumbs? =
Add the "RankCraft Breadcrumbs" block, use the `[rankcraft_breadcrumbs]` shortcode, or call `rankcraft_seo_breadcrumbs()` in your theme.

= Where is the source code for the admin interface? =
The uncompiled React and TypeScript source is in the `src/` folder. Run `npm install && npm run build` to rebuild the files in `build/`.

= Is it compatible with multisite? =
Yes. Settings are stored per site. Network activation sets up every site, and new sites are set up automatically.

== Screenshots ==

1. SEO dashboard
2. Live SEO analysis in the block editor
3. Titles & Meta templates with search preview
4. Content SEO overview with bulk actions
5. XML sitemap settings
6. Import from Yoast SEO, Rank Math, All in One SEO and SEOPress
7. Redirections and the 404 monitor
8. Setup wizard
9. Modules

== Changelog ==

= 2.3.0 =
* The admin now uses the PixelCraft interface one to one: same sidebar, header, tokens, typography, cards, tables, buttons, form fields, selects, switches, tabs, dialogs, menus, tooltips, toasts, empty, loading and error states.
* New sidebar with 16 sections: SEO Overview, SEO Plugins, Analytics, SEO Analysis, Titles & Meta, Search Appearance, XML Sitemap, Schema, Redirects, 404 Monitor, Keyword Rank Tracker, SEO Audit, AI SEO, Internal Linking, Local SEO and Settings. Related pages appear as tabs inside their section; no page was removed.
* The page title now sits in the header; the WordPress menu is folded on RankCraft screens (your own menu setting is not changed).
* Pro features without access show PixelCraft's locked presentation (what the feature does + membership note), verified through your NextPress Hub membership.
* No changes to settings, SEO data, REST API, sitemaps, redirects, schema or front-end output.

= 2.2.0 =
* Complete admin redesign shared by RankCraft SEO and RankCraft SEO Pro: dark collapsible sidebar with navigation groups, Pro indicators and membership status; sticky header with breadcrumbs, search, notifications, help and account menus; footer; responsive mobile navigation drawer.
* New design system: Geist typography (bundled locally), light grey canvas, white cards, black primary accent, subtle borders, soft status colours.
* Dashboard rebuilt as an overview: metric strip, daily Clicks and Impressions bar charts with a table view, workboard, health, sitemap, quick actions, activity and modules.
* Restyled buttons, inputs, selects, switches, tabs, badges, dialogs, menus, tooltips, toasts, empty and loading states; WordPress admin notices shown as cards; the Save bar now appears only when there are unsaved changes.
* Consistent locked states for Pro features (verified through your NextPress Hub membership).
* No changes to settings, SEO data, REST API, sitemaps, redirects, schema or front-end output.

= 2.1.1 =
* Redesigned Dashboard content in the shadcn/ui dashboard style: KPI cards, search performance chart with a Clicks / Impressions switch, tabbed recommendations / focus keywords / content checks tables, activity, sitemap and module cards. Same data and actions; header and sidebar unchanged.

= 2.1.0 =
* Block editor: SEO score indicator beside the Publish button (live score from the analyzer, green / yellow / red, tooltip, opens the RankCraft SEO sidebar).
* Block editor: "Edit SEO Details" dialog for the SEO title, meta description and URL slug, with live character counters, guidance and a Google search preview. Saves through the WordPress REST API and refreshes the score.
* Sidebar: SEO tab, Analyze Again, View Details (full analysis) and Edit SEO Details actions.

= 2.0.0 =
* NexPress SEO is now RankCraft SEO: new name, folder, namespace, text domain and REST namespace (rankcraft-seo/v1).
* Upgrading keeps every setting, SEO field, redirect, schema, sitemap and the Google connection; the old plugin is switched off automatically and can be deleted safely.
* Old hooks, functions, shortcodes, constants, admin links and the nexpress-seo/v1 REST namespace keep working (deprecated).

= 1.7.0 =
* Google connects on its own: no NextPress Hub account, Connector or membership needed, also on Hub-paired websites.
* Analytics → Google Integrations with both property selectors, Refresh connection, and device data for Search Console.

= 1.6.0 =
* Websites linked to a NextPress Hub use the one shared Google connection of the NextPress account (Hub, Connector and RankCraft SEO): connect once, no Google token on the website.

= 1.5.0 =
* Google: connect your own Google account with one click — no Google Cloud project, Client ID, Client Secret or redirect URI needed. The connection runs through the RankCraft Google connection service.
* New Google Analytics tab: choose your GA4 account, property and web data stream, and see users, sessions, views and engagement with date ranges, breakdowns and pagination.
* Search Console: country filter, sitemap list and (optional) sitemap submission, clearer messages for revoked access, missing permissions and Google outages.

= 1.4.0 =
* Google Search Console: the OAuth Client ID and Client Secret are now set in the server configuration (environment, wp-config.php or a configuration file) instead of the admin screen. Existing connections keep working.

= 1.3.0 =
* New interface: a monochrome, shadcn/ui-based admin with an in-app sidebar, breadcrumb header and a redesigned dashboard. All features, settings and data are unchanged.

= 1.2.1 =
* Polished admin interface: consistent spacing, buttons, cards, tabs, tables and phone layouts. No functional changes.

= 1.2.0 =
* New: automatic 301 redirects when a post or term URL changes, and an optional 404 fallback.
* New: extension points used by RankCraft SEO Pro 1.2 (editor sections, content filters, schema definitions, Google scopes).
* Fix: mainEntityOfPage is no longer added to FAQ, profile, list and Q&A schema nodes.

= 1.1.0 =
* New: setup wizard, Modules screen, Status & Tools with a migration log.
* New: Redirections (exact, contains, starts with, ends with), 404 monitor, Local SEO, WooCommerce SEO basics and the Search Console overview are now part of the free plugin.
* New: per-post rich results, FAQ and How-to blocks, HTML sitemap, llms.txt, IndexNow, Google Analytics 4 tag, link counter and internal link suggestions.
* New: SEOPress import, redirect import from Rank Math and Redirection, post type archive templates and SEO tweaks.
* New: BuddyPress SEO; analysis of Elementor, Divi and ACF content; five extra analysis checks.
* Fix: variables such as %%date%% and %%category%% were damaged when saved. Damaged values are repaired automatically on upgrade, and the repair can be rolled back.
* Fix: settings tabs no longer leave empty space above their content.
* Multisite: new sites are set up automatically.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.0.0 =
NexPress SEO is now RankCraft SEO. Install and activate RankCraft SEO: it takes over from NexPress SEO with all your data and your Google connection. Afterwards you can delete NexPress SEO.

= 1.7.0 =
Google connects without any NextPress Hub account. Existing connections keep working.

= 1.6.0 =
Websites linked to a NextPress Hub now share one Google connection with the Hub and the Connector.

= 1.5.0 =
One-click Google connection through the RankCraft service. Existing connections keep working.

= 1.4.0 =
Google OAuth credentials are now configured on the server. Existing Search Console connections keep working; move the credentials to the server configuration when convenient (see config-sample/).

= 1.3.0 =
New admin interface. Update RankCraft SEO before RankCraft SEO Pro.

= 1.2.0 =
Adds automatic redirects for changed URLs and the extension points RankCraft SEO Pro 1.2 needs. Update RankCraft SEO before RankCraft SEO Pro.

= 1.1.0 =
Adds redirects, a 404 monitor, Local SEO, WooCommerce SEO and more to the free plugin, and repairs title variables damaged by 1.0. Update RankCraft SEO before RankCraft SEO Pro.

= 1.0.0 =
Initial release.

== Third-party libraries ==

The admin interface bundles these open-source libraries, all under GPL-compatible licenses:

* React and React DOM (MIT)
* Radix UI primitives (MIT)
* Component patterns from shadcn/ui (MIT) — https://ui.shadcn.com
* clsx (MIT) and tailwind-merge (MIT)
* Recharts (MIT)
* Lucide icons (ISC)
* Tailwind CSS (MIT) and Autoprefixer (MIT), used at build time

RankCraft SEO's own code is GPLv2 or later.
