# Core reset: SNN global styles are the only design CSS (6 Dec 2026)

Test site: https://prototype.sinan.im/snn-block-v2/ (WordPress 7.1.5, PHP 8.5, fresh install, no plugins, branch `global-styles-v2`).

## Why

Until now our global styles were written into the theme layer of theme.json, and core printed them. Core also printed its own layout rules, preset variables, block-library CSS and every core block's CSS, and the user layer (`wp_global_styles`: Site Editor > Styles, the Font Library, the MCP `update-global-styles` ability) could override our values without anyone noticing. The rule now: nothing from core's style system reaches the front end or the editor canvas.

## What leaked before (measured on the fresh site)

| Where | Leak |
|---|---|
| Front end | `global-styles-inline-css` (2 KB: `.wp-site-blocks` alignments, `is-layout-*` rules, `--wp--preset--*`, element styles) |
| Front end | `wp-block-library-inline-css` (4 KB: admin colour variables, legacy preset classes, `.has-*` utilities, border-style helpers, `figure` margin) |
| Front end | the CSS of each core block used, `wp-img-auto-sizes-contain`, the skip-link CSS |
| Front end | `is-layout-flow` / `wp-elements-*` classes added by core's layout and elements supports |
| Editor canvas | core global styles from the server, **and again built in the browser** by the editor (both `core/block-editor` and `core/editor` stores) |
| Editor canvas | `wp-block-library-css` |
| Editor canvas | core's default editor styles (body 18px, `p { line-height: 1.8 }`), which apply to themes without editor styles |

## What changed

- `includes/features/clean-slate.php`: every theme.json layer is empty (default, blocks, theme, user). Global styles, block-support styles, Additional CSS, font-library `@font-face`, the auto-sizes fix and the skip link are unhooked. Core design style handles are dequeued (SNN handles are `snn-block-*` and stay). Layout and elements supports are off. In the editor: core global styles, block-library CSS and the default editor styles are removed from the settings and the canvas assets; a small script strips global styles that the editor builds again in the browser. The editor interface CSS (components, block toolbar, placeholders) stays.
- `includes/block/features/global-styles.php`: no theme.json. `site_css()` writes one stylesheet, handle `snn-global`, on the front end and in the canvas: `@font-face`, variables (`--black`, `--size-20`, `--font-system`, `--font-{slug}`), the root size, the site defaults on `body`, and the block defaults inside `:where()` so a block's own style always wins.
- `includes/block/engine/editor-assets.php`: the V picker has a Fonts group (`var(--font-…)`).
- `includes/block/tests/core-reset-test.php`: 16 checks (layers empty, hooks off, our CSS present, editor settings clean, the page HTML clean).

## Results

- Front end: one design stylesheet (`snn-global`) and the theme's header-only `style.css`. No core style element, no `is-layout-*` class, no `--wp--preset` name.
- Editor canvas: no core design CSS (checked for `alignleft`, `--wp--preset`, default editor styles, block-library).
- Orbit landing copied from the v1 site: front end pixel-identical at 390 px; at 1440 px the only difference is the auto-playing slider frame. Same page height (7 899 px).
- Editor vs front end: font, size, line height, weight, colour, margins and padding match for p, buttons and sections. h1/h2 differ only because they are fluid and the canvas is narrower.
- Existing tests: 491 checks in 11 suites pass. `core-reset-test.php`: 16 of 16.

## Things to know

- **Content that used core names breaks on purpose.** The Orbit page overrode `--wp--preset--font-family--system`; it must use `--font-system` now. Search old content for `--wp--preset` before moving it to this version.
- **Core blocks have no CSS now.** A core button is an unstyled link apart from our defaults. Core blocks are hidden from the inserter by default, so this only affects old content.
- **Site Editor > Styles and the Font Library change nothing** on the site. They are still visible; hide them in a later step.
- **MCP abilities** `snn/get-global-styles`, `snn/update-global-styles`, `snn/install-font` still write the user layer, which is now ignored. Point them at `snn_global_styles` in the MCP phase.
- **No skip link.** The template has no `<main>`, so core's link had nothing to target anyway. Add our own `<main>` and skip link with the header/footer templates.
