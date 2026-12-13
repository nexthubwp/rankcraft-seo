# Installing RankCraft SEO

## Requirements
- WordPress 6.4 or newer
- PHP 8.1 or newer
- Pretty permalinks are recommended. The sitemap also works with plain permalinks through `index.php?nxseo_sitemap=index`.

## Install
1. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose `rankcraft-seo-free.zip`, then click **Install Now** and **Activate**.
2. Open **RankCraft SEO → Dashboard**.

## First steps
1. **Coming from another SEO plugin?** Go to **Import & Export**, preview the import, then run it. Every import can be rolled back. Deactivate the old plugin afterwards. While it stays active, RankCraft SEO does not print frontend tags.
2. **Titles & Meta → Global Meta**: pick a separator, set the homepage title, and add your organization name and logo.
3. **Sitemap**: copy the index URL (`/sitemap_index.xml`) and submit it in Google Search Console and Bing Webmaster Tools.
4. **Settings → Webmaster Tools**: paste your verification codes.
5. **Content SEO**: select everything and run **Re-analyze** to score your existing content.

## Building from source
```bash
cd rankcraft-seo
npm install
npm run build
```

## Uninstalling
Deleting the plugin keeps all SEO data. To erase everything, first turn on **Settings → Other → Remove all data on uninstall**.
