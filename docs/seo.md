# SNN SEO

Titles, descriptions, share tags, structured data, sitemap, crawlers, redirects. Code: `includes/features/seo/`.
Screen: **SNN Settings → SEO**. Panel: the magnifier in the block editor. Test: `tests/seo-test.php`.

## How it works
- One request has one answer: `SNN_SEO_Page::current()` decides title, description, canonical, robots and image. The
  head, the structured data and the breadcrumbs only print it. Never decide any of these a second time elsewhere.
- `SNN_SEO_Text` reads the text of SNN blocks from their attributes (components included, query loops left out, in the
  language shown). Anything that needs "the text of a page" uses it.
- All settings are one option, `snn_seo`. The 34 options of the older module are read until the first save.
- Values of a page or term are meta `_snn_seo_<field>` (`SNN_SEO_Page::FIELDS`). In the editor they are post meta in
  REST: saved, undone and restored with the page.
- Titles use the tags of the blocks (`{the_title}`, `{site_title}`); the older names (`{post_title}`) work on. An empty
  tag takes its separator along.
- Three switches under SNN Settings → Customizations: SEO, Redirects, Pages not found. One screen shows what is on.
- With Yoast SEO, Rank Math, SEOPress or All in One SEO active, ours prints nothing.

## Rules
- Hidden from search: noindex pages, hidden types, empty terms, search, 404, date archives (switch), cart, checkout and
  account. Hidden pages are never in the sitemap.
- `/sitemap.xml` replaces `wp-sitemap.xml` (which redirects to it). The files are built on request and kept until
  something changes; no permalink rules.
- Structured data: Organization, LocalBusiness or Person; WebSite; WebPage; BreadcrumbList; Article with author.
  WooCommerce adds Product; its own website and breadcrumb data are left out.
- Breadcrumbs: `{breadcrumbs}` in a text block or `[snn_breadcrumbs]`. A block can use `SNN_SEO_Breadcrumbs::trail()`.
- The first picture of at least 300 px in the first section loads at once (`fetchpriority="high"`).
- Redirects: `/old/*` takes everything below, `~pattern` is a regular expression; 301, 302, 307, 410. A page that gets
  a new address redirects the old one. Only counts are stored: no IP address, no browser.
- Checks (`checks.php`) read the rendered page and list problems. No score and no keyword density, on purpose.

## For AI assistants
`snn/get-seo`, `snn/update-seo`, `snn/analyze-post-seo`, `snn/check-seo-quality-title-and-content` (whole site).

## Filters
`snn_seo_page`, `snn_seo_title`, `snn_seo_description`, `snn_seo_schema`, `snn_seo_breadcrumbs`,
`snn_seo_breadcrumb_taxonomy`, `snn_seo_post_types`, `snn_seo_taxonomies`.

## Later
- Share pictures made from title and brand colours (needs a bundled font file).
- Clicks and search words from Search Console (needs a Google login and a privacy note).
- Alt texts written by AI (needs a model that sees pictures).
- Import of the title templates of other plugins (values of single pages are imported).
