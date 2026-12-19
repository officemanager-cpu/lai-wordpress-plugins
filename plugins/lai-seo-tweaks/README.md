# LAI SEO Tweaks

Small search-engine fixes for [lancasterareaintergroup.org](https://lancasterareaintergroup.org). Changes nothing visitors see.

## What it does

- **Fresh sitemaps.** Turns off Rank Math's sitemap caching (`rank_math/sitemap/enable_caching`), so `/sitemap_index.xml` and `/page-sitemap.xml` always list the site's current pages. Added after the page sitemap got stuck on an old copy and stopped listing new pages.

## Requirements

Rank Math SEO. Without it, the plugin does nothing.

## Checking it works

Open `/page-sitemap.xml` and look for a recently published page. Its `lastmod` date should match the page's last edit.
