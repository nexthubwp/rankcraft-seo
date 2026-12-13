# RankCraft SEO

A complete SEO toolkit for WordPress, with title and meta controls, live content analysis, structured data, XML sitemaps, redirects, local SEO, and migration tools.

**Version:** 2.1.0<br>
**Requirements:** WordPress 6.4+, PHP 8.1+

## Features

- SEO titles, descriptions, canonical URLs, robots directives, Open Graph, and X/Twitter cards
- Live SEO and readability analysis in the editor, plus site content reports
- JSON-LD schema, FAQ and How-to blocks, XML and HTML sitemaps, and `llms.txt`
- Redirect management, 404 monitoring, CSV import/export, and migration from other SEO plugins
- Local SEO, WooCommerce SEO, breadcrumbs, internal link suggestions, and image SEO tools
- Optional Google Search Console, Google Analytics, and IndexNow integrations
- Modular WordPress admin interface with React and TypeScript

## Technology

- WordPress plugin written in PHP
- React 18 and TypeScript for admin, editor, and block interfaces
- Vite, Tailwind CSS, and PostCSS for frontend asset builds
- npm for JavaScript dependencies

## Installation

1. Download or package this directory as `rankcraft-seo.zip` and upload it from **Plugins → Add New → Upload Plugin**, or copy it into `wp-content/plugins/`.
2. Activate **RankCraft SEO** in WordPress.
3. Open **RankCraft SEO → Dashboard** to complete setup.

The checked-in `build/` files are the compiled assets loaded by the plugin. They are included so a packaged plugin works without a Node.js build step.

## Development

Requirements: Node.js and npm.

```sh
npm ci
npm run dev
```

`npm run dev` rebuilds the admin bundle when source files change. The output is written to `build/`.

## Build and type check

```sh
npm run typecheck
npm run build
```

The build runs TypeScript checks and builds the admin, editor, and block bundles into `build/`.

Other build commands:

```sh
npm run build:admin
npm run build:editor
```

## Configuration

Most sites need no configuration. Google account connections and IndexNow are optional and are configured from the plugin admin screens.

For installations that intentionally use a direct Google OAuth client or host the RankCraft connection broker, see [`config-sample/rankcraft-seo-config.sample.php`](config-sample/rankcraft-seo-config.sample.php) and [`docs/GOOGLE-OAUTH.md`](docs/GOOGLE-OAUTH.md). Copy and fill in the sample outside version control; never commit real credentials.

## Project layout

```text
assets/         Static plugin assets
build/          Compiled admin, editor, and block assets loaded by WordPress
config-sample/  Safe example configuration
docs/          Developer and feature documentation
includes/       WordPress plugin PHP modules
languages/      Translation template
src/            React, TypeScript, and CSS sources
```

## License

RankCraft SEO is licensed under **GPL-2.0-or-later**. See [`license.txt`](license.txt).
