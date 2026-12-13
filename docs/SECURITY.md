# RankCraft SEO — Security Notes

## Access control
- There are two capabilities: `nexpress_seo_manage` (settings and tools) and `nexpress_seo_edit` (content SEO fields). Users with `manage_options` always hold both, through `user_has_cap`.
- Post-level writes also need `edit_post` for that object: in the REST routes, the post meta `auth_callback`, the classic meta box save and bulk actions, which check each item.
- Term fields need `edit_term`.
- Every REST route declares a `permission_callback`. Tests confirmed that anonymous users get 401 and subscribers get 403.

## CSRF
- REST calls need the `wp_rest` nonce, sent as the `X-WP-Nonce` header.
- The classic meta box uses a per-post nonce (`nexpress_seo_classic_{ID}`).
- Term fields use `nexpress_seo_term_{ID}`.
- Dismissing a notice uses the `nexpress_seo_dismiss` AJAX nonce.

## Input handling
- Settings are sanitized recursively against the typed defaults schema in `Options::sanitize()`. Booleans are cast, URLs go through `esc_url_raw`, textareas through `sanitize_textarea_field` and other strings through `sanitize_text_field`. Unknown sections are sanitized generically.
- Meta values are sanitized per field in `PostMeta::sanitize()`. `noindex` accepts only `''`, `'0'` or `'1'`, and `schema_type` accepts letters only.
- REST args declare a type, an enum or a sanitize callback. Content sent for analysis passes through `wp_kses_post`.
- Imported JSON is checked for its format and version, then each value goes through the same setters.

## Output
- Every `<head>` tag is escaped with `esc_attr` or `esc_url`.
- JSON-LD is encoded with `JSON_HEX_TAG | JSON_HEX_AMP` and printed with `wp_print_inline_script_tag` (type `application/ld+json`).
- Sitemap XML is built with `esc_xml`.
- Breadcrumbs use `esc_html` and `esc_url`.

## SQL
- All dynamic SQL uses `$wpdb->prepare()`. Table names come from `$wpdb->prefix` plus constants.

## Network and SSRF
- The URL analyzer only accepts URLs on the site's own host and fetches them with `wp_safe_remote_get`.
- Free makes no other outbound requests: no telemetry and no remote assets.

## Redirects
- Attachment and author redirects use `wp_safe_redirect` to local URLs.

## File handling
- JSON restore is read in the browser and sent as data. Nothing is written to disk.
- The autoloader accepts only `[A-Za-z0-9_\\]` class paths, so it cannot be used for path traversal.

## Data retention
- Deactivating the plugin never deletes data. Uninstalling also keeps data, unless the owner turned on "Remove all data on uninstall".

## Added in 1.1.0
- **Module gate:** REST routes of a switched-off module return 403 `nxseo_module_disabled`, in addition to the capability check.
- **Template-safe sanitizing:** `Core\Text::line()` and `::area()` wrap `sanitize_text_field()`/`sanitize_textarea_field()` and keep `%` intact. The HTML-stripping behavior is unchanged.
- **Imports from other plugins' tables:** serialized values are read with `unserialize( …, [ 'allowed_classes' => false ] )`, so no object can be instantiated.
- **Redirect manager:** targets are set only by users with the manage capability; sources that would match the whole site or `/wp-admin`, `/wp-login.php` or `/wp-json` are refused; loops and duplicates are refused. Category-base and `replytocom` redirects use `wp_safe_redirect` to local URLs.
- **IndexNow:** the key is 32 random hex characters (`random_bytes`). Only URLs on the site's own host are submitted. The key file is served only for an exact match.
- **Search Console:** OAuth `state` is a single-use random value stored server-side for 10 minutes and bound to the user who started the connection. Tokens are encrypted with libsodium (`Core\Crypto`). Disconnecting revokes the token at Google.

### Central Google connection (since 1.5.0)
Website owners connect their own Google account without any Google Cloud setup; the RankCraft server holds the platform's single OAuth client and the refresh tokens. Full design and threat model: GOOGLE-OAUTH.md. In short:

- **Secrets:** Client ID/secret only on the RankCraft server (environment, wp-config.php, configuration file or the NextPress Hub's client); never in the plugin, its ZIP, the WordPress admin, JavaScript, REST answers or logs. Customer sites store an encrypted site secret and short-lived access tokens; refresh tokens stay on the RankCraft server, encrypted per site.
- **Callback:** one HTTPS redirect URI; single-use 10-minute state with PKCE (S256); the state is bound to the browser that saw the RankCraft confirmation page (HttpOnly, SameSite=Lax cookie); the return address is the site's registered admin-post URL, never one from the browser; a single-use 5-minute handoff code is redeemed server-to-server with the site's signature and the site's own single-use state (bound to the WordPress user).
- **Isolation:** every signed call acts on the site its HMAC signature proves; replayed nonces and stale timestamps are rejected; a handoff belongs to one site.
- **Confirmation page:** names the website that will receive access (protects against forwarded sign-in links), cannot be framed (X-Frame-Options, CSP frame-ancestors).
- **Least privilege:** `webmasters.readonly`, `analytics.readonly`, `openid` + e-mail; `webmasters` (write) only after the admin switches on sitemap submission.
- **Failures:** `invalid_grant` → "reconnect" state; outages and 5xx never disconnect; rate limits on registration, connect attempts and token calls; activity log entries carry site id and host only.
- **Revocation:** Google's revoke endpoint withdraws the whole grant of a Google account, which would also cut off other websites (and the NextPress Hub) connected with the same account. The service therefore deletes the disconnected site's tokens and revokes at Google only when that site is the account's last connection and the Hub is not installed (filter `rankcraft_seo_broker_revoke_at_google`). Users can always remove access at myaccount.google.com/permissions.

Since 1.7.0 the service needs no NextPress Hub account, Connector or membership on any website (the Hub's shared connection is an operator option, `RANKCRAFT_SEO_GOOGLE_VIA_HUB`). The RankCraft server reads `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` and `GOOGLE_OAUTH_ENCRYPTION_KEY`; its per-website records are encrypted with that key (`Google\Encryption`, AES-256-GCM, key id in each record, rotation through `GOOGLE_OAUTH_ENCRYPTION_KEY_PREVIOUS`). Deployment, rotation and the production checklist: GOOGLE-OAUTH.md.

### Google OAuth configuration (since 1.4.0; optional since 1.5.0)
Used by the RankCraft server (broker mode) and by sites that choose their own Google client ("direct" mode). The OAuth Client ID, Client Secret and optional Redirect URI are **server configuration**, never admin settings (`Google\OAuthConfig`):

1. Environment variables `RANKCRAFT_SEO_GOOGLE_CLIENT_ID`, `RANKCRAFT_SEO_GOOGLE_CLIENT_SECRET`, `RANKCRAFT_SEO_GOOGLE_REDIRECT_URI` (optional);
2. constants with the same names (wp-config.php);
3. a PHP file returning `array( 'google' => array( 'client_id' => …, 'client_secret' => …, 'redirect_uri' => … ) )`: the path in `RANKCRAFT_SEO_CONFIG_FILE`, otherwise `rankcraft-seo-config.php` one directory above the WordPress root (outside the web root on most hosts), otherwise `wp-content/rankcraft-seo-config.php`. Template: `config-sample/rankcraft-seo-config.sample.php` (no credentials). The file starts with an `ABSPATH` check, so a direct web request returns an empty page; any output it produces when included is discarded.

Each source must supply both ID and secret; sources are not mixed. Formats are validated (`….apps.googleusercontent.com`; secret `[A-Za-z0-9_-]{10,200}`; a custom redirect URI must be https on this site's host and keep `action=nexpress_seo_gsc_callback`, http only for localhost). The admin and REST API see only `configured`, the source **name** and a problem **code** — never values, paths or partial secrets. There is no route or form that accepts credentials (`POST /google/client` was removed; `SearchConsole::save_client()` is a no-op with `_doing_it_wrong()`), and `analytics.gsc_client_id` is no longer a setting, so it cannot arrive through the settings API, import or export.

The code exchange and every token refresh happen server-side with `wp_remote_post` to `oauth2.googleapis.com`; the authorization code is format-checked before use. Google's `invalid_client`/`unauthorized_client` and `redirect_uri_mismatch` errors are shown as clear messages (tokens are kept on refresh errors so fixing the configuration restores access). Tokens store a 16-character SHA-256 fingerprint of the Client ID that issued them, so a different client in the configuration is detected and the admin is asked to reconnect.

**Upgrade from 1.0–1.3:** a Client ID/secret saved in the database keeps working read-only (source `legacy`, with a notice). On the first admin request the ID is moved out of the settings array (so it is no longer returned by `/settings` or exported) and existing tokens are stamped with its fingerprint. When a server configuration is found, the database copy is deleted (logged without values). Moving the same client to the server needs no reconnection.

Tested (`scripts/t_oauth.php`, 49 checks, Google endpoints stubbed) plus an HTTP scan of 7 admin pages and both JS bundles (2.1 MB) for the configured ID, secret and file path: no occurrence.
- **GA4:** the Measurement ID must match `G-[A-Z0-9]{4,16}` and is printed escaped.
- **Destructive tools** (`reset_settings`, `clear_404_log`) need confirmation. Settings reset keeps a snapshot that can be restored.
- See QA-REPORT.md for the executed security tests.
