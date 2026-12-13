# Block editor: SEO score indicator and "Edit SEO Details"

RankCraft SEO 2.1 adds two things to the WordPress block editor (Gutenberg). Both use the post's real data and the
same analyzer as the rest of the plugin.

## Score indicator beside Publish

- Sits in the editor header immediately before the Publish / Update button. It is placed in the header through a
  small DOM slot that is re-positioned when the header re-renders (Publish ↔ Update, viewport changes). If the header
  cannot be found, the sidebar's pinned icon shows the score instead.
- Shows the live score (0–100) from `POST rankcraft-seo/v1/analyze`: the post's content, title, excerpt, slug, focus
  keyword, SEO title and meta description, including unsaved changes. It re-analyses 0.9 s after a relevant change
  (stale requests are cancelled), also while the sidebar is closed.
- Colour = the analyzer's rating: green 80+, yellow 50–79, red under 50. The tooltip reads
  "RankCraft SEO Score: 92 (Excellent)" (90+ Excellent, 80+ Good, 50+ Needs improvement, else Poor).
- Click: opens (or focuses) the RankCraft SEO sidebar.

## Sidebar

Unchanged fields and behaviour, plus: the first tab is now called **SEO**; the score card has **Analyze Again**,
**View Details** (every check and the content statistics, with a link to the SEO Analyzer page for users who can open
it) and **Edit SEO Details**.

## Edit SEO Details dialog

- **SEO title** and **Meta description** edit the existing `_nxseo_title` and `_nxseo_description` meta. Empty means
  the post-type template is used, exactly as before; `%%variables%%` can be inserted. The post title and excerpt are
  never changed.
- Live counters count the text as it will appear in search results (templates resolved). Recommended ranges come from
  the analyzer settings: the top of the allowed range (50–60 and 140–160 with the default settings). Guidance covers
  length, likely truncation and the focus keyword.
- **URL slug** shows the site's real permalink prefix (domain and structure from the editor), cleans the input while
  typing and checks it with `GET rankcraft-seo/v1/editor/slug`, which applies `sanitize_title()` and
  `wp_unique_post_slug()` as if the post were published, so duplicates are caught before WordPress would silently add
  "-2". The conflicting post is named only to users who may edit it. Empty slugs are refused.
- **Google search preview** updates while typing, with the real site name, the URL with the new slug, and pixel-width
  truncation (≈600 px title / 920 px description on desktop, 680 px on mobile). `%%variables%%` resolve instantly for the
  simple ones and exactly through `POST rankcraft-seo/v1/editor/preview` (same code as the analyzer).
- **Cancel / Esc / ×** close immediately when nothing changed and ask before discarding otherwise.
- **Save Changes** validates, shows a loading state, ignores repeated clicks, then saves through the core REST API:
  - published, scheduled or private posts: `POST /wp/v2/{type}/{id}` with only `slug` and the two meta fields, so other
    unsaved editor changes are not published; the editor state is then synced so these fields are not shown as unsaved;
  - drafts, pending and new posts: the values are applied to the editor and the post is saved as a draft the normal way
    (autosave, revisions and post locks unchanged).
  WordPress' own capability checks, meta `auth_callback` and sanitisation apply. After saving, the stored score is
  recalculated by WordPress (`wp_after_insert_post`) and the toolbar and sidebar re-analyse. Errors from the REST API are
  shown in the dialog.

## Extension API

`window.RankCraftSEOEditor` gains `seo` (`get()`, `subscribe(cb)`, `refresh()` — the shared live analysis),
`openEditDetails()` and `openSidebar()`. RankCraft SEO Pro's sections are unaffected.

## Tests

`scripts/e2e/editor_test.py` (46 checks, real Chrome against WordPress 7.3 with RankCraft SEO alone and with Pro):
placement, score = analyzer score, colour, tooltip, sidebar opening and focus, tabs and actions, dialog loading,
counters, live preview and truncation, slug sanitising / duplicate / empty, discard confirmation, saving (title,
description, slug, nothing else; unsaved content not published; single request on double click), draft saving,
score refresh, persistence after reload, mobile layout, no JavaScript errors.
