# SNN Block: roadmap and future notes

The one list of what is open. Updated 20 Dec 2026. Details of finished work are in the research files and reports.
Background for this list, with screenshots next to Bricks: https://prototype.sinan.im/snn-block/next-phase-report-2026-12-17/index.html

**Order (owner, 17 Dec 2026): first perfect the 8 blocks and the controls we have. Do NOT start new blocks until the
owner says so.** Part A is now. Parts B to E are notes for later.

## Decisions (owner)

- 20 Dec 2026: Site Editor templates, starter sites, and pattern libraries depend on having the full block set ready — it is too early to build templates before the new blocks (Part C) are developed.
- 20 Dec 2026: skip WordPress role-based content-only mode for safe client editing; instead build our own component system with limited inputs for custom-designed components (similar to Bricks).
- 17 Dec 2026: the theme sets no default spacing. People set all padding and gaps themselves; the side gutter belongs on the Section, not the Container. Built-in defaults (shown in the panel without a dot, not saved): Section flex, column, align center; Container flex, column, align start. No upgrade step for older pages while there is no live site. Do not suggest spacing defaults again.
- 17 Dec 2026: cart, checkout and account keep WooCommerce's own blocks, styled by us.
- 17 Dec 2026: product blocks (add to cart, gallery, variations, mini cart) may be built, as an exception to "templates use dynamic tags only".
- 17 Dec 2026: blog posts need list, quote and table. Read as: we build our own, which is the standing rule (never core blocks). The owner answered "yes" to an either/or question, so confirm before building.
- 17 Dec 2026: WooCommerce support from day one. The unified variables idea is dropped.
- 7 Dec 2026: templates are made in the WordPress Site Editor, no own theme builder. Dynamic tags do the template data.

## A. Now: the blocks and controls we have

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
- [x] Condition types: 50 in 6 groups (post, page and archive, user, date and time, visitor and browser, other), WordPress's own functions and the dynamic tags' data. Done 19 Dec (tests/conditions-test.php). Visitor conditions need a page cache that varies, or none.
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


Checks done 17 Dec (states-fonts-a11y-report-2026-12-17): the Site Editor with our panel, Firefox and WebKit (front end and editor), keyboard only, editing with an Editor's rights.
Still never done: a person listening with a real screen reader (NVDA, VoiceOver); Safari on a real Mac or iPhone.

## B. Later: the site around the blocks

- [ ] Site Editor templates: header, footer, page, single, archive, search, 404, shop, product. Today only index and snn-canvas; 404 is empty, single has no title, search prints whole pages.
- [ ] Template conditions (approach proven 7 Dec, see the server memory).
- [ ] Landmarks (header, nav, main, footer) and a skip link. The clean slate removes core's skip link.
- [x] Hide Site Editor > Styles and the Font Library: they change nothing. Done 20 Dec (clean-slate.php hides #global-styles-navigation-item, top-bar Styles button, core Styles sidebar, and redirects ?p=/styles).
- [ ] Starter sites: blog, editorial, shop.

## C. Later: new blocks (wait for the owner)

- [ ] First a block contract and generator for 100+ blocks: shared parts, schema for AI, translations, an automatic test per block.
- [ ] Base: link, list, quote, table, menu with mobile menu, form, video, slider, tabs, accordion.
- [ ] Form handling: saved entries, spam protection, mail, consent and deletion (GDPR).
- [ ] Popups and off-canvas.
- [ ] Components: our own component system with limited inputs for custom-designed reusable components (similar to Bricks) — replaces WordPress content-only mode for client editing.
- [ ] Query: pagination for any loop, load more, loops over terms and users, filters (checkbox, range, search, sort).

## D. Later: WooCommerce (day one of the release)

Test shop: WooCommerce 11.3.2 and 11 sample products on snn-block and bricks-test (.build/woo/seed.php, safe to run again).
clean-slate.php must keep `styles => elements => array()`: without it WooCommerce crashes every page (e029188).

- [ ] Theme declares WooCommerce support.
- [ ] Product data in dynamic tags: price, sale, stock, SKU, rating, gallery.
- [ ] Product loop: sale, featured, stock, price, sorting, pagination.
- [ ] Product blocks: add to cart, gallery, variations, mini cart.
- [ ] Shop styles in Global styles: product links, prices, sale badge, notices, form fields, one button look.
- [ ] Cart, checkout, account: style WooCommerce's blocks.
- [ ] German shop rules: VAT and shipping note, base price, order button, withdrawal. Plan for a plugin such as Germanized; have a lawyer check it.
- [ ] Place a real test order and check the emails (the server cannot send mail).

## E. Later: release and product

- [ ] Version and updates: the theme says 0.1.0, the newest GitHub release is v0.7, and no update check was found.
- [ ] Tests run on GitHub by themselves; a 390px and an accessibility check as tests.
- [ ] CSS loading with 100+ blocks.
- [ ] Bricks to SNN Block importer.
- [ ] Dynamic tags for plugins: ACF, Meta Box and others.
- [ ] Languages: the block editor texts checked on 17 Dec are missing from the German file (Text shadow, Scroll Trigger), and newer ones (Search settings, Conditional styles, Global styles) from snn.pot too. Also the texts added on 17 Dec (states, font upload, label warning) and 18 Dec (layers, dividers, breakpoints, dark mode). Regenerate and translate. Test Polylang / WPML with our blocks.
- [ ] User documentation.
- [ ] First-run onboarding (owner, 17 Dec 2026; waiting for the owner's decision on the details, probably one of the last things we build).
  A modal for the admin after the first install that sets up the site step by step. Advanced users can skip it easily on the first step.
  Beginners are guided all the way through, including choosing designs and patterns.

## F. Tidying

- [x] Console error "isFeatureActive" in the Site Editor: our own full screen switch. Fixed 17 Dec.
- [x] Bricks leftovers: all Bricks code removed (ai-overlay, ?bricks=run checks, SEO extractor, activity log type, snippet templates, menu option, editor CSS); SVG sanitizer now bundled in lib/svg-sanitizer. Done 18 Dec (bricks-leftovers-report-2026-12-18).
- [ ] findings-block-editor.md lists gaps of the old structure; recheck or archive.
- [ ] Old Orbit pages on the dev site (7, 19, 21).
- [x] Orbit (23) relied on stretch: Align set to Stretch on 56 blocks, same as before again. Done 17 Dec.
- [x] Server: PHP files in hidden folders could be run from the web. Blocked 17 Dec 2026 for every project, with logs and databases (main Caddyfile).
