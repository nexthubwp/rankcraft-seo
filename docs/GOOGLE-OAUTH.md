# Central Google OAuth for RankCraft SEO (1.7)

Website owners connect **their own Google account** from RankCraft SEO → Analytics → **Google Integrations** with one click. They never create a Google Cloud project, never see a Client ID or Client Secret, never register a redirect URI, and need **no NextPress Hub account, no NextPress Connector and no membership**. RankCraft runs one Google OAuth application centrally (the "broker", `Google\Broker`, on the RankCraft server).

```
WordPress website (RankCraft SEO)          RankCraft server (RankCraft SEO in broker mode)             Google
────────────────────────────────          ─────────────────────────────────────────────             ──────
first use: POST seo-google/sites ───────▶ site record + random site secret (HMAC credential)
admin clicks "Connect Google account"
  single-use state bound to the WP user
  POST seo-google/authorize (signed) ───▶ ticket (10 min)
browser ─────────────────────────────────▶ GET seo-google/connect: confirmation page naming the
                                           website; random value bound to this browser (cookie)
                                           POST "Continue" ── state nxseo.* + PKCE S256 ──────────▶ consent screen
                                           GET /oauth/google/callback ◀────────────── code + state
                                           checks state (single use, 10 min), browser binding, code;
                                           exchanges the code server-side (secret + PKCE) ─────────▶ token endpoint
                                           refresh token stored encrypted in THIS site's record
browser ◀── 302 to the site's registered admin-post URL with a single-use handoff (5 min)
admin-post: checks the site's own state for this user,
  POST seo-google/exchange (signed) ────▶ access token, expiry, scopes, account e-mail (never the refresh token)
later: POST seo-google/token (signed) ──▶ fresh access token (refreshed with Google when needed)
data: the website calls Google's APIs directly with its short-lived access token ─────────────────────▶ APIs
```

Mapping to the endpoint names of the brief (existing routing kept, nothing renamed):

| Brief | Implemented |
|---|---|
| `GET /oauth/google/authorize` | site `POST /rankcraft-seo/v1/google/connect` → broker `POST /nextpress/v1/seo-google/authorize` + `GET/POST …/seo-google/connect` |
| `GET /oauth/google/callback` | the configured `GOOGLE_REDIRECT_URI` (e.g. `/oauth/google/callback`), or `/wp-json/nextpress/v1/google/callback` by default |
| `GET /oauth/google/status` | `GET /rankcraft-seo/v1/google/status` |
| `POST /oauth/google/disconnect` | `POST /rankcraft-seo/v1/google/disconnect` → broker `seo-google/revoke` |
| `GET …/search-console/properties`, `POST …/search-console/property` | `GET /rankcraft-seo/v1/google/properties`, `POST /rankcraft-seo/v1/google/property` |
| `GET …/analytics/accounts`, `…/analytics/properties`, `POST …/analytics/property` | `GET /rankcraft-seo/v1/google/ga4/accounts` (accounts with properties), `GET …/google/ga4/streams`, `POST …/google/ga4/property` |
| `POST /oauth/google/refresh` | `POST /rankcraft-seo/v1/google/refresh` → broker `seo-google/token` (forced) |

## 1. Google Cloud configuration (RankCraft, once)

1. In the RankCraft Google Cloud project, enable **Google Search Console API**, **Google Analytics Admin API** and **Google Analytics Data API**.
2. **OAuth consent screen**: External, publishing status *In production*; app name, logo, support e-mail, homepage, privacy policy and terms on a domain you verified in Search Console. Scopes: `openid`, `.../auth/userinfo.email`, `.../auth/webmasters.readonly`, `.../auth/analytics.readonly`, and `.../auth/webmasters` (requested only from websites that switch on sitemap submission).
3. **Credentials → OAuth client ID → Web application.** Authorized redirect URI: exactly the value of `GOOGLE_REDIRECT_URI` (e.g. `https://nexthubwp.com/oauth/google/callback`). If you keep the default instead, register `https://nexthubwp.com/wp-json/nextpress/v1/google/callback` (shared with the NextPress Hub's own Google Analytics feature).
4. **Verification.** Search Console and Analytics scopes are *sensitive*: Google requires brand verification and a sensitive-scope review (scope justifications and a short video of the connect flow) before the app is open to everyone. Until approved, users see an "unverified app" screen and the number of users is capped. Verification is submitted by the project owner in the Google Cloud console; it is not part of the plugin.

## 2. Deploying the central service (RankCraft server)

1. Install RankCraft SEO 1.7 on the RankCraft server (the WordPress site at the redirect URI's domain).
2. Configure, as environment variables (recommended) or wp-config.php constants — never in the database or in source control:
   ```env
   RANKCRAFT_SEO_OAUTH_BROKER=1                      # automatic where the NextPress Hub is active
   GOOGLE_CLIENT_ID=….apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=GOCSPX-…
   GOOGLE_REDIRECT_URI=https://nexthubwp.com/oauth/google/callback
   GOOGLE_OAUTH_ENCRYPTION_KEY=<openssl rand -base64 48>
   ```
   `RANKCRAFT_SEO_GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI` and `config-sample/rankcraft-seo-config.sample.php` (stored outside the web root, chmod 600) work too. The generic `GOOGLE_*` names are read **only on the RankCraft server**, so another application's variables on a customer server can never change how that site connects. Without a client here, the NextPress Hub's Google client is used.
3. HTTPS only (http is accepted for `localhost` development only). The redirect path is answered by RankCraft SEO before WordPress routing; it only handles sign-ins whose state starts with `nxseo.`.
4. Check RankCraft SEO → Analytics → Google Integrations on the server: the "RankCraft Google OAuth service" panel shows **Running**, the client source, and registered/connected website counts (no values).
5. Behind a reverse proxy, pass the client IP for rate limits with the `rankcraft_seo_broker_client_ip` filter.

### Rotation

- **Client secret** (same Client ID): replace `GOOGLE_CLIENT_SECRET`. Existing connections keep working (refresh tokens belong to the client, not the secret).
- **New OAuth client** (new Client ID): Google does not move refresh tokens between clients, so each website is asked to reconnect once. Their Search Console / GA4 selections and all SEO settings stay.
- **Encryption key**: set the new key in `GOOGLE_OAUTH_ENCRYPTION_KEY` and the old one in `GOOGLE_OAUTH_ENCRYPTION_KEY_PREVIOUS` (comma-separated list allowed). Records are read with the key that wrote them and re-encrypted with the new key on the next save; the daily clean-up re-encrypts all of them (up to 2,000 per run). Remove the previous key after a day or two. A key lost without `…_PREVIOUS` makes stored tokens unreadable: websites are asked to reconnect; nothing else is lost.

## 3. Customer websites

Nothing to configure. RankCraft SEO uses `https://nexthubwp.com/wp-json/nextpress/v1/seo-google` (override for staging with `RANKCRAFT_SEO_OAUTH_BROKER_URL` or the `rankcraft_seo_oauth_broker_url` filter).

- Websites with the NextPress Connector, a Hub account or none of these behave the same: the Hub, its membership and its website ownership are never consulted. Pro membership only decides whether Pro features are active; it never blocks Free features or the Google connection.
- Optional, operator choice: on Hub-paired websites, `define( 'RANKCRAFT_SEO_GOOGLE_VIA_HUB', true )` (or the `rankcraft_seo_google_via_hub` filter) makes RankCraft SEO use the NextPress Hub's shared customer connection instead (1.6 behaviour). Off by default.
- A website whose own server configuration contains `RANKCRAFT_SEO_GOOGLE_CLIENT_ID/SECRET` uses that client directly ("direct" mode, 1.4 behaviour).

## 4. What is stored where

| Where | What | Protection |
|---|---|---|
| Website | site id + HMAC site secret for the RankCraft service | `Core\Crypto` AES-256-GCM, option not autoloaded |
| Website | access token (~1 h) and expiry | encrypted |
| Website | account e-mail, granted scopes, Search Console property, GA4 property/stream, last sync, last error | options (no secrets) |
| RankCraft server, per website | home and return URL, site secret, refresh token, access token, scopes, Google account id and e-mail, status | one option per website, `Google\Encryption` (AES-256-GCM with `GOOGLE_OAUTH_ENCRYPTION_KEY`), not autoloaded |
| Nowhere on websites | Client ID, Client Secret, refresh tokens, authorization codes, redirect URI | — |

No new database table; no migration is needed (records written by 1.5–1.6 are read and re-encrypted automatically).

## 5. Error states shown to the website owner

| Situation | Message / state |
|---|---|
| Authorization denied on Google | "Google access was not granted…" |
| Invalid or expired state, other browser, replay | "The Google sign-in expired, was opened in another browser…" |
| Authorization code expired or already used | "Google's authorization code had expired or was already used…" |
| Platform credentials rejected by Google | "The RankCraft Google connection is temporarily misconfigured… RankCraft has to fix this" (logged on the RankCraft server without values) |
| Google API disabled in the RankCraft project | "This Google API is not enabled for the RankCraft Google connection… contact RankCraft support" (no project number shown) |
| Missing scopes / partial consent | "… access is not granted yet." + Reconnect |
| No access to a Search Console property / no properties | "The connected Google account has no access to this property…" / guidance to add and verify the site |
| No GA4 property | "The connected Google account has no Google Analytics 4 property…" |
| Expired or revoked refresh token | state "Reconnect needed", account e-mail kept, settings kept |
| Quota exceeded | "Google API quota exceeded. Try again later." |
| Network timeout / Google 5xx / service unreachable | "temporarily unavailable … your connection is kept", retried automatically |
| Failed token refresh | same as above, recorded as "last error" and cleared by the next success |

## 6. Production security checklist

- [ ] `GOOGLE_CLIENT_SECRET` and `GOOGLE_OAUTH_ENCRYPTION_KEY` set as environment variables (or wp-config constants), not committed, not in the database; file permissions 600 if a config file is used.
- [ ] `GOOGLE_OAUTH_ENCRYPTION_KEY` is 32+ random bytes (`openssl rand -base64 48`) and backed up separately from the database.
- [ ] The RankCraft server is HTTPS-only (HSTS), and `GOOGLE_REDIRECT_URI` is the only redirect URI registered on the OAuth client (plus the Hub's own, if used).
- [ ] Consent screen verified by Google; only the five scopes above requested.
- [ ] `WP_DEBUG_DISPLAY` off on the RankCraft server; logs rotated. (RankCraft SEO never logs codes, tokens, secrets or e-mail addresses; verified by the tests.)
- [ ] Reverse proxy passes the real client IP (`rankcraft_seo_broker_client_ip`) so rate limits work: 20 registrations/IP/hour, 10 connect attempts per WordPress user per 10 minutes, 60 signed calls per site per hour (240 for tokens).
- [ ] WP-Cron (or a real cron) runs on the RankCraft server: the daily clean-up removes unused registrations (30 days) and re-encrypts after key rotation.
- [ ] Backups of the RankCraft server database are encrypted (they contain encrypted refresh tokens).
- [ ] Rotation procedure documented (section 2) and tested on staging.
- [ ] Privacy policy states that RankCraft stores an encrypted Google authorization for each connected website and what is requested.

## 7. Tests

All against real WordPress sites over HTTP (RankCraft server + two websites), Google simulated (`scripts/e2e/nxseo-e2e.php`, test-only, not shipped):

- `independent_test.py` (42): fresh site without Hub or Connector; Hub-paired site with **no Hub login and no membership** connects on its own (the Hub takes no part); `GOOGLE_*` configuration and `/oauth/google/callback`; generic names ignored on customer servers; Search Console by date, query, page, country and device, filters, sitemap submission; GA4 accounts, property + stream, report, scheduled sync; API disabled, quota, replay, used code, Refresh connection; client-secret rotation, wrong secret, new client (reconnect, settings kept); encryption-key rotation (previous key, re-encryption, key removed, key lost); cross-site token access refused; no secret, key, token or code in pages, JavaScript, REST or logs.
- `e2e_test.py` (117): the 1.5 suite (first connection, two websites and accounts, isolation, callback attacks, property selection, GA4, refresh, outages, revocation, disconnect/reconnect, exposure, rate limits, direct mode).
- `hub_test.py` (67): the optional shared Hub connection (`RANKCRAFT_SEO_GOOGLE_VIA_HUB`).

Not tested: a real Google project, Google's verification, production HTTPS.
