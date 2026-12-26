# Design presets, patterns and Website Setup

Built 26 Dec 2026 as a first version for user tests: 30 patterns, 8 palettes, 5 backgrounds, 7 font pairs, 9 designs, 6 example trades in English and German. The plan for the large library is in [research/pattern-library-2026-12-26.md](research/pattern-library-2026-12-26.md); it goes on after the blocks (Menu and Form first).

Code: `includes/features/design-library/`.

| File | What |
|---|---|
| `kit.php` `SNN_Design_Kit` | A choice (palette, background, fonts, sizes, corners) worked out into Global styles and six global classes |
| `patterns.php` `SNN_Patterns` | The layouts. Each is a function: content in, block objects out |
| `content.php` `SNN_Patterns_Content` | Example texts and pictures by trade |
| `setup.php`, `assets/setup.js` `SNN_Setup` | SNN Settings > Website Setup: the screen, the preview, making and taking back |
| `includes/ai/native/design-library.php` | MCP: `snn/list-patterns`, `snn/insert-pattern`, `snn/apply-design` |

## One set of names

Every preset fills the same names: colors `background surface text text-soft line primary on-primary primary-text accent dark on-dark`; variables `text-*`, `space-*`, `section-space`, `gutter`, `radius-*`, `shadow-*`, `width-*`, `font-heading`, `font-body`; classes `btn`, `btn-outline`, `card`, `tone-soft`, `tone-dark`, `tone-accent`. Patterns use only these, never a fixed color. So a new palette changes the whole website, and a tone is one class on a section (it gives the names other values inside).

`colors()` works everything out from the main color and the background and keeps text at 4.5 to 1 or more. The names are what people see in Global styles and can change by hand.

`save()` lays a choice over Global styles: its names get its values, all others on the website stay. `$missing` only adds names that are not there.

## Website Setup

- Opens by itself once, for the first administrator after the theme is switched on, and only when nobody has made a design yet. "Skip" gives the neutral palette.
- The preview is the website itself (`/?snn_setup_preview=<nonce>`, administrators only), drawn by the code that makes the pages. Colors, fonts and sizes only change its style sheet; layouts and texts load it again in a second frame.
- Nothing is saved before the last step. `apply()` keeps what was there in the option `snn_setup`; `undo()` puts it back and moves the pages to the trash. An error in the middle takes everything back. A second run replaces the first. What a person adds or chooses after the run (colors, variables, fonts, classes, another start page, another site title) stays when it is taken back. One run at a time (option `snn_setup_lock`).
- The imprint is public only with name, address and email. The privacy page stays a draft; one that is there already is kept.
- Photos come into the media library once (meta `_snn_library_photo`).

## Patterns in the block inserter

Made only when the editor asks for them (`rest_pre_dispatch`). At most about 100: with 1,000 the request is 12.5 MB, so the large library needs a server of its own. They appear when the names above are on the website. WordPress's content-only mode for inserted patterns is off (owner, 20 Dec 2026).

The small previews in the inserter have a frame each; `global-classes.js` puts the global classes in them. After making a website, `setup.js` switches "Hide Title" on for its pages in this browser, because the website shows no title above the design.

A new pattern: one line in `SNN_Patterns::all()`, one function, and the tests below.

## Fonts and photos

`assets/fonts` (SIL Open Font License) and `assets/photos` (CC0), each with `LICENSES.txt` and the source of every file. The setup copies the chosen fonts to the website's font folder.

## Until the blocks are there

Header: links in a `nav`, folded behind a button on small screens with interactions; the Menu block replaces it. No form: the main button leads to the contact page with phone and email links. Questions are shown open, without an accordion.

## Tests, on a scratch site only

`tests/design-library-test.php`; in browsers `.build/onboarding/run.sh <x-temp> real.js` (the whole way and back), `matrix.js` (contrast and widths of every combination), `others.sh` (first visit, German, skip, three browsers), `second.js` (fast clicks, two windows, wrong email, 320 to 1920 px), `longname.js` (very long words in every design), `hammer.js` (random clicks).
