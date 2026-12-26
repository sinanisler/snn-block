# SNN Block: roadmap and future notes

The one list of what is open. Updated 26 Dec 2026. Details of finished work are in the research files and reports.
Background for this list, with screenshots next to Bricks: https://prototype.sinan.im/snn-block/next-phase-report-2026-12-17/index.html
Full codebase audit & dependency order report (20 Dec 2026): https://prototype.sinan.im/snn-block/development-order-report-2026-12-20/index.html

**Status & Order (20 Dec 2026):** Part A (the 8 existing blocks and all controls) is **100% complete in code** (35/35 PHP suites and render check, 1,340 checks, 21 Dec 2026; 2,000/2,000 style parity, 300/300 global classes parity, 12/12 migrations). Only manual real-device QA remains in Part A. Remaining work is ordered below by dependency (**Phase 0 → Phase 6**): foundation & components first, then blocks, Query Loop v2, WooCommerce, Site Editor templates/starter sites, and finally release/onboarding.

## Decisions (owner)

- 26 Dec 2026: **blocks first, then patterns, then onboarding.** Without our blocks many sections and whole pages cannot exist. (1) the blocks of Phase 2 to 4, (2) the default set and the pattern library, (3) onboarding. This keeps the decision of 20 Dec. **Changed the same evening:** a small first version is built now, before the blocks, so the owner can test the experience (30 patterns and the onboarding, [design-library.md](design-library.md)). The large library still waits for the blocks.
- 26 Dec 2026: the theme is **100% premium**: no free version. WordPress.org is a very late idea, ignore it.
- 26 Dec 2026 (changed the same day): people **choose from presets**, not one fixed default set. They select a colour palette, create their design with it, and can fine-tune everything. Every preset fills the same names (colours, text sizes, spaces, corners, shadows, fonts), so patterns fit all of them. Neutral is one of the presets, and the one used when onboarding is skipped (our reading, not confirmed). Blocks still get no default padding or gap (17 Dec).
- 26 Dec 2026: onboarding = **select a colour palette preset, pick a ready design shown in it, then fine-tune** colours, fonts and sizes step by step, with a live preview beside the steps.
- 26 Dec 2026: pictures in patterns and starter sites are **free photos with a checked licence**, source noted for each.

- 26 Dec 2026: **trust WordPress in the dynamic tags.** What a WordPress function prints, its tag prints as it is; no second filter ([dynamic-tags.md](dynamic-tags.md), `dynamic-tags-report-2026-12-26/`). Tags and their labels are named after the function ("The content").
- 25 Dec 2026: cookie banner: the legal check of the service texts and the test with real trackers are the job of the client or agency using the theme. Not our open topics; do not list them again.
- 24 Dec 2026: **the MCP builds natively** with our blocks, classes and settings, close to the block code, with the freedom of any HTML page. There is no HTML conversion any more.
- 24 Dec 2026: **the old HTML-to-blocks system is removed** (owner, html-removal-report-2026-12-24/). Do not build one again. Still old: the AI chat in the editor and wp-admin writes block HTML with its own instructions. **Late phase (owner, 24 Dec 2026): it gets a full rework, UI included, after the new blocks. Not before; remind him then.**

- 24 Dec 2026: **no blocks yet** (the MCP comes first). Marked first, in this order: (1) cookie banner leaks, Redirects, new post types [done]; (2) the full cookie banner: better scanner, ready services with details, new banner and video covers, settings page with live preview; (3) settings pages Security, then Search Logs and Activity Logs; (4) translation review and memory. [All four done the same day.] Not marked for now: a post list for the empty blog and category pages, start page with the shared look, Post Types page, German texts, settings export, tests on GitHub.
- 24 Dec 2026: no IP addresses in any log. Product reviews stay when comments are off (own switch). The 404 and search templates come before the other templates, as the one exception.
- 23 Dec 2026: a translation can be published only when it is 100% done. Plugins and themes are the exception (single texts).
- 23 Dec 2026: components, patterns, headers, footers and templates never block publishing the page they are on. Their texts are in the page editor as marked groups and can be published with the page (built 23 Dec 2026, `translation-shared-report-2026-12-23/`).
- 23 Dec 2026: page addresses are not translated separately. The first Publish of a translation makes them from its title, as WordPress does.

- 22 Dec 2026: SEO go (all steps): dynamic tags of the blocks in SEO too, no IP addresses in logs. Redirects (with 404) are a feature and page of their own, never part of SEO. Keep it minimal.
- 22 Dec 2026: translation is a new scope (SNN Translate, built 22 Dec), built before the large block build-out, with a polished translation editor for editors, project managers and clients. It will start very soon.
- 22 Dec 2026: page cache and translation tests run on W3 Total Cache (free) and Polylang (free, widely used). Report: cache-translation-report-2026-12-22/. Open: whether to fix the OS and cookie visitor conditions under the page cache, and whether Polylang stays active on the dev site.
- 20 Dec 2026: Site Editor templates, starter sites, and pattern libraries depend on having the full block set ready — build the block contract, components, new blocks, Query Loop v2, and WooCommerce blocks *before* building Site Editor templates and starter sites.
- 21 Dec 2026: components, all five recommendations taken: masters edited in their own editor with Edit master / Back to the page; variants in v1; named slots with allowed blocks in v1; non-Admins see instances only (no Edit master, no Detach); ⛓ on every row, shown on hover, bound rows purple.
- 20 Dec 2026: skip WordPress role-based content-only mode for safe client editing; instead build our own component system with limited inputs for custom-designed components (similar to Bricks).
- 17 Dec 2026: the theme sets no default spacing. People set all padding and gaps themselves; the side gutter belongs on the Section, not the Container. Built-in defaults (shown in the panel without a dot, not saved): Section flex, column, align center; Container flex, column, align start. No upgrade step for older pages while there is no live site. Do not suggest spacing defaults again.
- 17 Dec 2026: cart, checkout and account keep WooCommerce's own blocks, styled by us.
- 17 Dec 2026: product blocks (add to cart, gallery, variations, mini cart) may be built, as an exception to "templates use dynamic tags only".
- 17 Dec 2026: blog posts need list, quote and table. Read as: we build our own, which is the standing rule (never core blocks). The owner answered "yes" to an either/or question, so confirm before building.
- 17 Dec 2026: WooCommerce support from day one. The unified variables idea is dropped.
- 7 Dec 2026: templates are made in the WordPress Site Editor, no own theme builder. Dynamic tags do the template data.

## A. Complete in Code: the 8 blocks and controls we have

Global styles audit:
- [x] Links: hover, focus, underline. Button states. (3) Done 17 Dec.
- [x] Import and export as JSON. (4) Done 19 Dec (controls-report-2026-12-19): Export and Import in the window's footer; import picks parts, cleans like a save, Undo goes back, lists fonts not installed.
- [x] Font upload (WOFF2, WOFF, TTF, OTF, variable) and italics in the window. (5) Done 17 Dec.
- [x] Colour shades and dark mode. (6) Done 18 Dec (design-controls-report-2026-12-18). Shades are opt-in per colour (--name-50 to -900); dark value per colour; off, auto or button (class snn-dark-toggle).
- [x] Heading letter-spacing and weight, body scale. (8) Done 19 Dec: Letter spacing (site, all headings, each level) and Letter case; Typography > Each heading level (H1–H6: weight, line height, letter spacing, case, font, color); Heading scale (mobile and desktop base + ratio, fluid H1–H6).

Controls:
- [x] Style panel live preview: all 132 fields tested on the canvas while typing; numbers drag at their unit; palette colours and variables draw at the next frame. Done 18 Dec.
- [x] Container defaults against Bricks: no align in a grid, width and centring as built-in defaults, no gap. Done 17 Dec (container-defaults-report-2026-12-17).
- [x] Background layers and background video (files only, no YouTube or Vimeo). Done 18 Dec.
- [x] Shape dividers (the block's ::after) and masonry (front/masonry.js). Done 18 Dec.
- [x] Outline, clip-path, text columns, writing mode. Done 18 Dec.
- [x] More than two breakpoints: up to six added in Global styles, Site, Responsive. Done 18 Dec. GSAP animations use the same screens since 18 Dec (animation-screens-report-2026-12-18): values fall from wider screens to narrower, the editor preview plays the view shown, and timing, start/end, scrub, play once and pin can differ per screen. The timeline bars, group headers, bar drag/resize, and off-screen dimming now follow the active screen too (Done 20 Dec 2026, gsap-timeline-screens-report-2026-12-20/).
- [x] Interaction triggers: focus, blur, double click, leaves viewport, page scrolled to (px, %, vh; down/up; once/every time), mouse leaves window, form sent/changed/typing. Actions: show/hide toggle, set/remove/toggle attribute (no on… or style), browser storage save/remove/count up, move focus. "Only if" a storage check. Done 19 Dec.
- [x] Condition types: 50 in 6 groups (post, page and archive, user, date and time, visitor and browser, other), WordPress's own functions and the dynamic tags' data. Done 19 Dec (tests/conditions-test.php). Visitor conditions need a page cache that varies, or none. Tested 22 Dec 2026 with W3 Total Cache: device conditions pass with its phone and tablet groups on; OS and cookie conditions still leak with the page cache on. The page cache is off on the dev site until this is decided.
- Skipped by the owner on 8 Dec: "only set values" filter, grid editing on the canvas.

Blocks:
- [x] Icon-only buttons warn without a label; toggles say open/closed or on/off; clickable divs work with the keyboard. Done 17 Dec.
- [x] Core blocks are off by default, the core theme blocks (Site Title, Query Loop ...) too (owner, 19 Dec). Onboarding may turn some on later (dynamic_blocks saved on).
- [x] WooCommerce blocks stay in the inserter (owner, 19 Dec).

Audit of 19 Dec (blocks-audit-report-2026-12-19, fixes in fixes-report-2026-12-19):
- [x] High and medium done 19 Dec: Image alt text + Decorative; JS/PHP parity harnesses fixed; removed palette colors clear their fields; animations clip sideways overflow; braces icon for variables; 11px minimum; drawn margin/padding box; Global styles counters, labels, red Reset; colors by name; Orbit phone values.
- Owner 19 Dec: the Style tab keeps its 9 icons in one row (tooltips on hover); no split, no names under the icons.
- [x] Low items done 19 Dec (low-items-report-2026-12-19/): U5 Align self row and reverse icon, U6 Image capitals, hint and Object fit Cover, Icon size placeholder and × 24px, U8 Global styles on a phone (tab fade, footer ⋯), U10 back row and counts, U11 search at the top (sticky), U12 quieter ID line, B6 audit scripts run again, F2 main landmark and skip link, F3 named demo colours, F4 tap targets.
- [x] Window's X after an invalid value: Done 20 Dec (global-styles-x-close-report-2026-12-20/). In block/site editor mode, clicking X (or Escape/backdrop) with an invalid field now asks to discard and closes/reverts instead of trapping the user.
- [x] Block styles per screen (Global styles, Blocks tab): Done 20 Dec 2026 (block-styles-per-screen-report-2026-12-20/). Unified sparse responsive storage under blocks[key][responsive][viewId], widest-first @media CSS, canvas_only() scoping, view switcher + lazy accordions + Customized filter, globalLayer() cascade, and Style Sets deep-merge.
- [x] Hide Site Editor > Styles and the Font Library: Done 20 Dec (clean-slate.php hides #global-styles-navigation-item, top-bar Styles button, core Styles sidebar, and redirects ?p=/styles).

Checks done 17 Dec (states-fonts-a11y-report-2026-12-17): the Site Editor with our panel, Firefox and WebKit (front end and editor), keyboard only, editing with an Editor's rights.
- [ ] Manual real-device QA (owner): a person listening with a real screen reader (NVDA, VoiceOver); Safari on a real Mac or iPhone.

## Phase 0 — Tidying (anytime)

- [x] Console error "isFeatureActive" in the Site Editor: our own full screen switch. Fixed 17 Dec.
- [x] Bricks leftovers: all Bricks code removed (ai-overlay, ?bricks=run checks, SEO extractor, activity log type, snippet templates, menu option, editor CSS); SVG sanitizer now bundled in lib/svg-sanitizer. Done 18 Dec (bricks-leftovers-report-2026-12-18).
- [x] Orbit (23) relied on stretch: Align set to Stretch on 56 blocks, same as before again. Done 17 Dec.
- [x] Server: PHP files in hidden folders could be run from the web. Blocked 17 Dec 2026 for every project, with logs and databases (main Caddyfile).
- [x] `docs/findings-block-editor.md` described the old `core/html` structure, replaced by `snn` mode (the converter default). Archived 21 Dec as `docs/research/block-editor-core-html-2026-11-04.md` with a banner, links and README fixed (phase0-tidying-report-2026-12-21).
- [x] Old Orbit pages `7`, `19`, `21` on the dev site: nothing linked to them; trashed 21 Dec after a full backup (restorable from Trash for 30 days). Orbit `23` stays. Left over from yesterday's contract smoke test: page `815` "Contract Smoke Temp" (not in this item).

## Phase 1 — Block Architecture & Component Foundation (start here)

Standardize the contract and component model *before* building 20–100+ blocks so nothing has to be rewritten across folders later:
- [x] **100+ Block Contract & Generator**: Done 20 Dec 2026 (`block-contract-generator-report-2026-12-20/`). Formalized `blocks/_template/` (`block.php`, `editor.js`, `style.css`, `front.js`, `editor.css`), added `includes/block/make-block.php` CLI generator, made `snn_native_block_detail()` & `html-to-snn-blocks.php` auto-discover all registered blocks, and added `block-contract-test.php`, `block-generator-test.php`, and `.build/shots/block-contract-smoke.js`.
- [x] **CSS & JS loading for 100+ blocks**: Done 20 Dec 2026 (`block-assets-scaling-report-2026-12-20/`). Front-end block `style.css` registers disk `path` for automatic WP inlining (0 extra `<link>` requests; unused and condition-hidden blocks emit 0 bytes) and `front.js` loads deferred in footer only when `uses_front()` is true; editor CSS is now bundled into one cached `snn-editor-css` file; `window.snn.data` sends `sharedAttributes`/`linkAttributes` once (-90.3% projected at 100 blocks) with `snn.js` hydration; `de_DE`/locale JS translations are cached on disk; `canvas-styles.js` uses O(1) `Map`/`WeakMap`. Verified by `block-assets-scaling-test.php` (32/32) and `.build/shots/block-assets-scaling-verify.js` (13/13).
- [x] **Custom Component System (Bricks-style)**: Done 21 Dec 2026 (`components-report-2026-12-21/`, `docs/components.md`). Masters (`snn_component`, Admins only), properties bound by node ID + attribute path to any control (views, states, bundles @image/@link/@padding/@margin/@radius/@visible), variants (classes + values), slots with allowed blocks, instances drawn live with native fields and Reset, Edit master/Back, Detach, Create component, Editors instance-only, 3 AI abilities. Verified by `components-test.php` (85/85) and `.build/shots/components-verify.js` (66/66).

## Phase 1.5 — SNN Translate (built 22 Dec 2026)

The theme's own translation system and editor, no plugin: [translation.md](translation.md). Polylang is deactivated on the dev site.

- [x] Blocks, components, synced patterns, theme and plugin texts, `/de/` addresses, editor, settings.
- [x] Plugins and themes as a whole (scan, search, language packs, .po) and the overview with word counts: 22 Dec 2026, `plugin-translation-report-2026-12-22/`.
- [x] Formatted texts in the editor (real bold, italic, links; one colour per kind on both sides): 22 Dec 2026, `rich-editor-report-2026-12-22/`.
- [x] Languages in the admin bar, lists and block editor; categories, attributes, menus, custom fields, product options; search, cart and redirects in the visitor's language; drop-down switcher: 23 Dec 2026, `translation-complete-report-2026-12-23/`.
- [x] Translated addresses, order emails in the customer's language, ACF fields, automatic excerpts, two Safari faults: 23 Dec 2026, `translation-open-topics-report-2026-12-23/`.
- [x] Translation memory, review by a second person, role Translator with languages: 24 Dec 2026, `translation-memory-report-2026-12-24/`.
- [ ] A test with a real AI key (owner), a real iPhone (owner).

## Phase 1.6 — SNN SEO (built 22 Dec 2026)

New core, settings screen, editor panel, structured data, sitemap: [seo.md](seo.md). Redirects, separate: [redirects.md](redirects.md).

- [x] All 17 bugs of seo-research-report-2026-12-22 and steps S1 to S6 (seo-build-report-2026-12-22).
- [x] 23 Dec 2026: 12 bugs of the audit, nine tabs, AI switches (shared line, Bing tags, "Do not quote"), results of Google and Bing, 3 MCP tools, the panel on products and categories, drawn share pictures, AI alt texts, own JSON-LD, link ideas, import of title patterns and All in One SEO (seo-complete-report-2026-12-23).
- [ ] Connect a real Search Console property and a real Bing key.
- [ ] Try with a real AI key, a real Yoast site and Google's Rich Results Test.
- [ ] The `breadcrumbs` block of Phase 2 uses `SNN_SEO_Breadcrumbs::trail()`.

## Phase 1.7 — SNN Mail (built 23 Dec 2026)

Providers, log, retry, backup, domain check, template: [mail.md](mail.md). Report: `mail-build-report-2026-12-23/`.

- [x] 12 bugs of smtp-research-report-2026-12-23; 5 APIs, 16 ready SMTP providers; Mail Logs as a page of its own with shared tabs (owner), on by default, last 100 mails.
- [ ] One real send per API with real keys (owner), Microsoft 365 first; Brevo with a picture inside the mail.
- [ ] The Form block of Phase 2 sends through `wp_mail()`; nothing else is needed.

## Phase 1.8 — Settings audit (23 Dec 2026)

All 27 settings pages, 22 faults, order of work: `settings-audit-report-2026-12-23/`.

- [x] Login: Turnstile and the question are really checked, limit per visitor, hidden address, redirect, preview of the login page ([login.md](login.md), `login-report-2026-12-23/`).
- [ ] Turnstile with real keys on a live domain (owner).
- [x] Cookie consent rebuilt ([cookies.md](cookies.md)), "Disable comments" everywhere with product reviews kept (`comments-off.php`), blocked REST addresses and "Hide user names from visitors", 404 and search templates, the Search block, no IP addresses, browsers or keys in the logs: 24 Dec 2026, `repairs-report-2026-12-24/`. Order of all open work: `open-topics-report-2026-12-24/`.
- [x] Cookie banner, step 1 (leaks): fonts, style sheets and pictures wait for a yes, the WP Consent API follows the choice (WooCommerce left alone), high contrast mode; the scanner finds fonts and pictures, an address can be added by hand: 24 Dec 2026, `cookie-redirects-report-2026-12-24/`.
- [x] Redirects as in the mockup and its 5 faults; post types and taxonomies renew the permalinks; the switch "Hide WP Version" without effect is gone: 24 Dec 2026, same report.
- [x] Cookie banner, steps 2 to 4: scanner over all pages, 34 ready services, ten styles and five layouts, video covers, settings page with live preview: 24 Dec 2026, `cookie-banner-report-2026-12-24/`.
- [x] Security page, Search Logs, Activity Logs ([login.md](login.md), [logs.md](logs.md)): 24 Dec 2026, `security-logs-report-2026-12-24/`.
- [x] Blog home and category addresses show their posts: 26 Dec 2026, `templates-report-2026-12-26/`.
- [ ] Bricks child theme: the cookie and comments repair is part of the branch `fix/repairs-2026-12` and waits for the owner. The leaks repaired in step 1 (24 Dec 2026) are not in it yet.

## Phase 1.9 — MCP for our blocks (24 Dec 2026)

[mcp.md](mcp.md). Reports: `mcp-first-report-2026-12-24/` (audit), `mcp-native-report-2026-12-24/` (built).

- [x] Repair: writes really save, block markup stays intact, HTML is refused over MCP instead of being stored broken, tools that saved nothing are not offered, WordPress's own abilities follow the switches, wrong Global styles are refused.
- [x] Native tools: guide, short schema by topic, outline, build, edit by block ID, undo, global classes, single colors and variables, components from blocks, templates and parts, media upload.
- [x] Div and Container can be ul, ol, li, figure, blockquote, address; Text can be li, blockquote, figcaption. Font family takes a variable on a block (it wrote nothing before). The `snn-canvas` template keeps the Global styles for pages made of blocks.
- [ ] A real AI client (claude.ai) builds a site; what it misunderstands goes into the guide.
- [x] Design history: the last 100 versions of Global styles, classes and global CSS, for people (Global styles, History) and assistants (three tools). Done 24 Dec 2026 (design-history-report-2026-12-24/, [design-history.md](design-history.md)).
- [x] First whole site built by an AI (Claude) through the MCP alone, 24 Dec 2026 (mcp-client-report-2026-12-24/). Repaired: fluid sizes in rem were dropped without a word, icons in new buttons were not centred, show or hide did not open a block set to display none and said nothing to screen readers, `{site_url}/` gave two slashes. New: `snn/update-site-settings`.
- [ ] The same with claude.ai connected by the owner, without knowledge of the code.
- [ ] Missing for a whole site: a Menu block with the current page marked, a Form block (the test used the Code block). They are the first new blocks.
- [ ] Page styles, menus and WooCommerce product data as tools.
- [ ] The chat inside the editor uses the native tools too (it still has its own commands).
- [ ] Every new block comes with its MCP note and test.

## Phase 1.95 — Custom fields (built 25 Dec 2026)

Docs: [custom-fields.md](custom-fields.md). Report: `custom-fields-report-2026-12-25/`. Research: `custom-fields-research-2026-12-25/`, plan and prototype: `custom-fields-plan-2026-12-25/`. snn-brx is not part of this: the owner repairs it in another session.

- [x] Groups and 20 types, rows with several fields (one level), group settings closed by default, icon window with all dashicons and search.
- [x] Import and export (own files, snn-brx, ACF) with a preview and undo.
- [x] Forms in posts, categories, users and options pages; required, conditions, list column with Quick Edit, revisions.
- [x] Tags with formats, Query loop through the entries of a field, sorting by a field.
- [x] Translation (rows with fixed IDs), MCP, German.
- [ ] Later (owner agreed): CSV import of content as its own step; content of ACF websites with the first real move.
- [ ] Try on a real iPhone (tested with Safari's engine only).

## Phase 1.96 — Settings before the blocks (25 Dec 2026)

Research and order: `settings-next-report-2026-12-25/`. Plan and prototype of the new page: `admin-design-plan-2026-12-25/`.

- [x] Nine faults repaired: Draft Revision kept no backslashes and damaged blocks, renamed post types and taxonomies lost their entries, names WordPress uses, last administrator, allowlist, JSON uploads, forms of people without the admin area.
- [x] Admin Design ([admin-design.md](admin-design.md)), owner's idea: brand, menu (size, width, order, names, icons, roles), top bar, login, dashboard with every box. Login Settings and Dashboard Settings are gone; "Editing" has the rest. Report: `admin-design-report-2026-12-25/`.
- [x] Post Types & Taxonomies as one page ([post-types.md](post-types.md)), with presets and MCP tools. Report: `post-types-report-2026-12-25/`.
- [x] [Settings history](settings-history.md) with restore for post types, taxonomies and field groups.
- [x] **Every SNN Settings feature works over MCP** ([settings.md](settings.md)): two tools for all pages, group Settings with its own switch. Keys and passwords stay with people; features on and off, and the MCP switches, too. Report: `settings-report-2026-12-25/`.
- [x] **History for every settings page**, with restore: snippets, redirects, SEO, security, mail, roles, Admin Design, cookies and all others.
- [x] Start page with groups, search and the state of each page; export and import of all settings with a preview.
- [ ] Left of the shared base: keys in one place; MCP with its own switch (it still belongs to "AI Agent and Chat").
- [ ] Later points of Admin Design: favourites, a "More" group, an order for each role, pulling the menu wider with the mouse.

## Phase 1.97 — Dynamic tags (26 Dec 2026)

Research: `tags-research-report-2026-12-26/`. Built: `tag-options-report-2026-12-26/`, [dynamic-tags.md](dynamic-tags.md).

- [x] The four faults, the filter for own tags, options for every tag with a form in the list, 23 new tags, the logo setting. `{get_post_type}` gives the slug, `{post_type}` the name.
- [ ] Main category of a post (`{primary_category}`): needs a choice in the editor.
- [ ] In their phases: loops through terms and users (3), WooCommerce tags (4), comments, fields of ACF and others with the first real site.
- Not planned: running any PHP function or hook, server, session and cookie values, data about the visitor.

## Phase 2 — Essential Base, Navigation & Interactive Blocks

Unlocks real headers, footers, blog posts, landing pages, and drawers:
- [ ] **Base Content Blocks**: `list`, `quote`, `table` (confirm scope with owner per Dec 17 note), `link` (or confirm `snn/text` + `snn/button` link coverage), `divider`, `breadcrumbs`.
- [ ] **Navigation & Overlay Blocks**: `menu` (nested + mobile menu), `popup` and `off-canvas` (also powers mobile menus and WooCommerce mini-cart). `search` is done (24 Dec 2026).
- [ ] **Interactive & Media Blocks**: `accordion` (nestable), `tabs` (nestable), `slider` / `carousel` (nestable), `video`.
- [ ] **Form Block & Handling**: `form` block + saved entries, spam protection (integrate `turnstile-captcha.php`), mail/SMTP integration, consent and deletion (GDPR).

## Phase 3 — Query Loop v2 & Front-End Filtering

Unlocks archive, blog, search, and WooCommerce shop loops:
- [ ] **Pagination & Load More**: `pagination` block and load-more for any `SNN_Query_Loop`.
- [ ] **Terms & Users Query Types**: extend `query-loop.php` and `query-fields.js` beyond `WP_Query` posts.
- [ ] **Front-End Filters & Summary**: checkbox, range, search, sort filters, `query-results-summary`, and query merge / PHP query editor if needed.

## Phase 4 — WooCommerce (day one of the release)

Test shop: WooCommerce 11.4.1 and 11 sample products on `snn-block` and `bricks-test` (`.build/woo/seed.php`, safe to run again).
`clean-slate.php` must keep `styles => elements => array()`: without it WooCommerce crashes every page (`e029188`).
- [ ] Theme declares WooCommerce support (`woocommerce`, gallery/zoom/lightbox).
- [ ] Product data in dynamic tags (`dynamic-data.php`): price, sale, stock, SKU, rating, gallery.
- [ ] Product loop: sale, featured, stock, price, sorting, pagination.
- [ ] Product blocks (exception to tags-only rule): `add-to-cart`, `product-gallery`, `variations`, `mini-cart` (uses `off-canvas` from Phase 2).
- [ ] Shop styles in Global styles: product links, prices, sale badge, notices, form fields, one button look.
- [ ] Cart, checkout, account: style WooCommerce's own blocks.
- [ ] German shop rules: VAT and shipping note, base price, order button, withdrawal. Plan for a plugin such as Germanized; have a lawyer check it.
- [ ] Place a real test order and check the emails (note: dev server cannot send mail).

## Phase 5 — Site Editor Templates, Conditions & Starter Sites (after Phases 1–4)

Now that all blocks exist, build templates and starter sites cleanly once using `snn/*` blocks only:
- [x] **Site Editor templates**, brought forward by the owner on 26 Dec 2026 ([templates.md](templates.md), `templates-report-2026-12-26/`): `index` (blog), `archive`, `single`, `page`, `page-with-title`, header and footer; `search` and `404` have them too. Real pictures and posts in the Site Editor.
- [ ] Left of the templates: the Menu block in the header; `shop` and `product` of our own (WooCommerce's are used, without side space); a comment form for posts; the skip link has no target on WooCommerce's templates (the Content block in the Site Editor's inserter is no longer needed: `{the_content}` prints the same).
- [ ] **Template conditions**: server-side `{$type}_template_hierarchy` + `render_block_data` template-part swapping (approach proven 7 Dec) + template condition UI.
- [ ] **Landmarks**: `header` and `footer` are done (26 Dec 2026); `nav` comes with the Menu block.
- [ ] **Starter sites & pattern library**: `blog`, `editorial`, `shop` starter sites + reusable SNN patterns.
  Researched 26 Dec 2026, plan approved, waits for the blocks: [research/pattern-library-2026-12-26.md](research/pattern-library-2026-12-26.md), `pattern-library-report-2026-12-26/` (1,000 layouts, 16 design kits, 56 starter sites, first setup, MCP, public pages). Open: domain of the public library; blocks Map, Countdown, Before and after, Count-up number. While blocks are built, try each new one with two or three layouts of the catalogue.

## Phase 6 — Release, Ecosystem & Onboarding

- [ ] **Dynamic tags for plugins**: ACF, Meta Box and others in `dynamic-data.php`.
- [ ] **Bricks to SNN Block importer**: convert Bricks elements/classes/styles to the full `snn/*` block set.
- [ ] **Languages & i18n**: regenerate `snn.pot` (catching Dec 17–20 strings + all new blocks), update `de_DE` and other `.po`/`.mo` + JS JSONs, test Polylang / WPML with our blocks. Polylang tested 22 Dec 2026 on a test page (language tags, alternate links, page cache per language and device): pass. WPML not tested yet.
- [ ] **Version, CI & updates**: align theme version (`0.1.0` vs GitHub `v0.7`), add update check, run PHP suites + JS parity + 390px + accessibility checks automatically on GitHub.
- [ ] **User documentation**.
- [ ] **First-run onboarding** (owner, 17 Dec 2026; one of the last things we build): a modal for the admin after first install that sets up the site step by step (advanced users can skip easily on step 1; beginners are guided through designs, patterns, and dynamic block toggles).
  - [x] First version built 26 Dec 2026 as SNN Settings > Website Setup ([design-library.md](design-library.md), `onboarding-report-2026-12-26/`). Waits for the owner's feedback after his tests.
  Decisions, draft of the default set and first prototype: [research/onboarding-2026-12-26.md](research/onboarding-2026-12-26.md). Built after the pattern library.
