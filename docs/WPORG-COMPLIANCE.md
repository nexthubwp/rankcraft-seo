# WordPress.org Readiness Checklist — RankCraft SEO (Free) 1.1.0

Check these against the current Plugin Developer Guidelines (https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/) before submission. This list does not mean the plugin has been approved.

| Guideline | Status | Notes |
|---|---|---|
| GPLv2-or-later licensing | ✅ | Plugin header, readme and `license.txt` (full GPL-2.0 text) |
| GPL-compatible bundled code | ✅ | React, React DOM, Radix UI, Recharts, clsx and tailwind-merge (MIT), Lucide (ISC); component patterns from shadcn/ui (MIT). No GPL-3.0-only or Apache-2.0 code: the variant helper used by the shadcn-style components (`src/lib/variants.ts`) is written in-house. The plugin is GPLv2-or-later as a whole |
| Human-readable source for compiled assets | ✅ | `src/`, `package.json`, Vite, TS and Tailwind configs ship in the zip, and the FAQ explains how to rebuild |
| No trialware or locked code | ✅ | Free contains no Pro implementations. Regex redirects are a good example: Free stores rules of any match type and offers generic hooks (`rankcraft_seo_redirect_validate_source`, `rankcraft_seo_redirect_match`). Pattern validation and matching live only in Pro. Everything Free shows is fully functional, and Pro-only items appear only as a short description |
| Works without registration, license key or payment | ✅ | |
| No external services required | ✅ | Core features make no outbound calls. Three optional services, all off until configured, are documented in the readme's **External services** section with what is sent, when, and links to the terms and privacy policies: Google Search Console (the user's own OAuth client), Google Analytics 4 (gtag loaded only when a Measurement ID is entered) and IndexNow (module off by default; automatic submission skipped on dev sites) |
| No tracking or telemetry | ✅ | None. The activity log stays in the local database |
| No external assets | ✅ | All admin JS, CSS, images and the icon font are bundled. The only remote script is the opt-in GA4 gtag on the front end, which is the service itself. Shared UI's Google/Bunny font import is switched off (`$import-font: false`); system fonts are used |
| No frontend advertising or credits | ✅ | Only an HTML comment `<!-- RankCraft SEO -->` marks the head block |
| Assets only on own screens | ✅ | `admin.css`/`admin.js` load only on RankCraft SEO pages; `editor.*` only on post edit screens; `blocks.js` only in the block editor (FAQ/How-to blocks render in PHP, with no front-end script) (term screens use native WordPress fields, no assets). All Shared UI rules are scoped to `.sui-2-12-27 .sui-wrap`, so other admin screens are untouched |
| Admin notices are dismissible and non-obstructive | ✅ | The only notice (another SEO plugin detected) is dismissible per user. Pro hints can be dismissed and turned off |
| No forced redirects after activation | ✅ | |
| No changes to other plugins' state | ✅ | Conflicts are detected and reported. Other plugins are never deactivated |
| Valid headers and readme | ✅ | Requires at least 6.4, Requires PHP 8.1. Confirm "Tested up to" before submitting |
| Translation-ready | ✅ | Text domain `rankcraft-seo`, `languages/rankcraft-seo.pot`, JS uses `wp.i18n` with `wp_set_script_translations`. `load_plugin_textdomain` was removed (language packs load automatically) |
| Uses WordPress APIs (REST, Settings, Metadata, dbDelta) | ✅ | |
| Security: sanitize, escape, nonces, capabilities, `prepare` | ✅ | See SECURITY.md |
| Plugin Check | ⚠️ Partial | Plugin Check's PHPCS rulesets (`plugin-check`, `plugin-review`) ran clean on 1.1.0. Run the full Plugin Check plugin in WordPress before you submit |
| Readme: External services section | ✅ | Added in 1.1.0 |
| Readme: "Tested up to" | ⚠️ Owner to confirm | Currently 7.1; tested here on 7.3-alpha. Set it to the latest stable WordPress at submission time |
| Directory approval | ⏳ Not submitted | Nothing here implies approval. The plugin has not been reviewed by the WordPress.org team |
| Slug and trademark | ⚠️ Owner to confirm | Make sure "rankcraft-seo" is available and the name raises no trademark issue |
| Upgrade URL | ⚠️ Owner to configure | `rankcraft_seo_upgrade_url` filter or the `RANKCRAFT_SEO_UPGRADE_URL` constant. Empty by default, so no outbound link is shown |
