<?php
/**
 * RankCraft SEO — server configuration (sample).
 *
 * MOST SITES NEED NO CONFIGURATION. Since 1.5.0 website owners connect Google with one click
 * through the central RankCraft Google connection service; they never create a Google Cloud
 * project, enter a Client ID/secret or register a redirect URI.
 *
 * This file is for two cases only:
 *   A. The RankCraft server that runs the central service ("broker"): environment variables are preferred there
 *      (GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI, GOOGLE_OAUTH_ENCRYPTION_KEY — see
 *      docs/GOOGLE-OAUTH.md). Or set 'broker' => true and
 *      the platform's single Google OAuth client below (or reuse the NextPress Hub's client).
 *      See docs/GOOGLE-OAUTH.md.
 *   B. A site that deliberately uses its own Google Cloud OAuth client instead of the RankCraft
 *      service ("direct" mode, the 1.4 behaviour).
 *
 * Copy this file to ONE of these places and fill in your values:
 *
 *   1. rankcraft-seo-config.php one folder ABOVE the WordPress folder (recommended: on most
 *      hosts this is outside the web root, so the file can never be downloaded), e.g.
 *      /home/example/rankcraft-seo-config.php for WordPress in /home/example/public_html/;
 *   2. any path you choose, set in wp-config.php:
 *      define( 'RANKCRAFT_SEO_CONFIG_FILE', '/home/example/private/rankcraft-seo-config.php' );
 *   3. wp-content/rankcraft-seo-config.php (inside the web root — the ABSPATH check below
 *      makes a direct request return nothing; prefer 1 or 2).
 *
 * Alternatives that need no file (checked first, in this order):
 *   - environment variables RANKCRAFT_SEO_GOOGLE_CLIENT_ID, RANKCRAFT_SEO_GOOGLE_CLIENT_SECRET
 *     (and optionally RANKCRAFT_SEO_GOOGLE_REDIRECT_URI);
 *   - constants with the same names in wp-config.php:
 *     define( 'RANKCRAFT_SEO_GOOGLE_CLIENT_ID', '…apps.googleusercontent.com' );
 *     define( 'RANKCRAFT_SEO_GOOGLE_CLIENT_SECRET', '…' );
 *
 * Google Cloud Console: enable the "Google Search Console API" (and, for RankCraft SEO Pro's
 * GA4 reports, the "Google Analytics Data API" and "Google Analytics Admin API"), create an
 * OAuth client of type "Web application" and add the redirect URI shown in
 * RankCraft SEO → Analytics → Google Search Console to "Authorized redirect URIs".
 *
 * Keep this file readable by the web server user only (e.g. chmod 600) and out of version control.
 * This sample contains no credentials and ships with the plugin; your copy must never be put
 * inside the plugin folder (it would be overwritten on update).
 *
 * @package RankCraftSEO
 */

defined( 'ABSPATH' ) || exit;

return array(
	'google' => array(
		// OAuth 2.0 Client ID, ends with .apps.googleusercontent.com.
		'client_id'     => '',
		// OAuth 2.0 Client Secret.
		'client_secret' => '',
		// Optional. Leave empty to use https://your-site/wp-admin/admin-post.php?action=nexpress_seo_gsc_callback.
		// Set only if WordPress is reached under a different admin URL; it must be https on this site's host
		// and keep action=nexpress_seo_gsc_callback.
		'redirect_uri'  => '',
	),
	// A. The central Google connection service. null = automatic (on where the NextPress Hub is active),
	// true/false = force on/off. Its redirect URI is https://your-server/wp-json/nextpress/v1/google/callback
	// (shared with the NextPress Hub).
	'broker'     => null,
	// Optional, for staging/testing: the central service this site connects through. Default:
	// https://nexthubwp.com/wp-json/nextpress/v1/seo-google
	'broker_url' => '',
);
