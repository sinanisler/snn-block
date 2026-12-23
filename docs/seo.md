# SNN SEO

Titles, descriptions, share tags, structured data, sitemap, crawlers. Code: `includes/features/seo/`.
Screen: **SNN Settings → SEO** (nine tabs). Panel: the magnifier in the block editor. Test: `tests/seo-test.php`.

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
- Redirects are not part of SEO: [redirects.md](redirects.md).
- With Yoast SEO, Rank Math, SEOPress or All in One SEO active, ours prints nothing.

## Files
`page.php` decides, `text.php` reads blocks, `head.php` and `schema.php` print, `checks.php` finds problems, `sitemap.php`,
`crawlers.php` (robots.txt, AI, llms.txt, IndexNow), `share.php` (drawn share pictures), `connect.php` (keys), `google.php`,
`bing.php`, `results.php` (numbers, kept in `snn_seo_results`), `editor.php`, `rest.php`, `import.php`, `ai.php`.
`assets/editor.js` is one panel for the block editor, the classic editor (products), categories and tags.

## Rules
- Hidden from search: noindex pages, hidden types (their list page too: the shop, the posts page), empty terms, authors
  without posts, search, 404, date archives (switch), cart, checkout and account. Never in the sitemap.
- `/sitemap.xml` replaces `wp-sitemap.xml` (which redirects to it). The files are built on request and kept until
  something changes; no permalink rules. The index reads only IDs and dates.
- Structured data: Organization, LocalBusiness (map position, holidays, more locations) or Person; WebSite; WebPage;
  BreadcrumbList; Article with author; Service; own JSON-LD of a page (field `data`, with tags). WooCommerce adds Product and
  the return policy, which point to our business; its website and breadcrumb data are left out.
- Share picture: chosen, featured, first large library picture (components too), drawn (switch), default.
- Checks read the rendered page. A result is due again when the page, a page it links to, a component on it or a template
  changes, and after a week (`snn_seo_daily`, `snn_seo_check`). No score and no keyword density, on purpose.
- AI: `bots_train` off writes the shared group `__usage_ai-training`, one group per company, and Bing's
  `ai-training:disallow`. `bing_answers` writes `ai-grounding`. A block can be left unquoted (`noSnippet`, data-nosnippet).
- Breadcrumbs: `{breadcrumbs}` in a text block or `[snn_breadcrumbs]`. A block can use `SNN_SEO_Breadcrumbs::trail()`.
- The first picture of at least 300 px in the first section loads at once (`fetchpriority="high"`).
- Editors see Overview, Results and Pages; settings and keys are for administrators.

## Google and Bing
- Google: the documented Search Console API with a service account, read only (more only to hand in the sitemap). Not
  Google's MCP address: it is not announced. One key per website, never shared between clients.
- Keys are encrypted like the mail passwords (`SNN_Mail_Crypt`), or `SNN_GOOGLE_KEY` / `SNN_BING_KEY` in wp-config.php. They never
  reach the browser.

## For AI assistants
`snn/get-seo`, `snn/update-seo`, `snn/analyze-post-seo`, `snn/check-seo-quality-title-and-content` (whole site),
`snn/get-search-results`, `snn/get-seo-chances`, `snn/inspect-page-in-google`.

## Filters
`snn_seo_page`, `snn_seo_title`, `snn_seo_description`, `snn_seo_schema`, `snn_seo_breadcrumbs`,
`snn_seo_breadcrumb_taxonomy`, `snn_seo_post_types`, `snn_seo_taxonomies`.

## Later
- Share pictures for writings the font lacks (Japanese, Arabic, Thai).
- Bing's AI report: there is no API for it yet.
- WebMCP: still a trial in Chrome and Edge.
