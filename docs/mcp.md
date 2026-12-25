# MCP: building sites with our blocks

An AI connects to the site (SNN Settings > MCP, one token each) and builds with the theme's own blocks, global classes,
variables, components and templates. Built 24 Dec 2026.

**Owner rule: the MCP is native.** It writes our blocks and settings directly, close to the block code, and aims at the
freedom of any HTML page. The theme has no HTML converter: to bring in an existing
HTML page, the AI reads it and builds it again with our blocks.

Code: `includes/ai/native/` (checks, tree, page, guide, abilities), `includes/ai/mcp/` (server, tokens, switches).
Tests: `includes/ai/native/tests/native-test.php` (`SNN_WP_LOAD=... php ...`), and over real HTTP
`.build/mcp-audit/setup.sh <x-temp>` then `native.py` (a whole small site, the ten tasks) and `editor.js`.

How a request travels, step by step (interactive): https://prototype.sinan.im/snn-block/mcp-flow-report-2026-12-24/

## Tools

| Tool | Does |
| --- | --- |
| `snn-start-here` | The guide, the blocks, and what the site has |
| `snn-get-block-schema` | One block, or one topic: styles, responsive, states, loop, conditions, interactions, animations, dynamic, icons, templates |
| `snn-get-page` | Outline with block IDs; one block in full; find |
| `snn-build-page` | A new page, or the whole content of one |
| `snn-edit-page` | set, insert, move, duplicate, delete, replace, wrap, unwrap, replace_text |
| `snn-undo-page` | Back to an earlier state |
| `snn-get-classes`, `snn-save-classes` | Global classes by name |
| `snn-design-history`, `snn-restore-design`, `snn-name-design` | Earlier versions of the design: list and compare, go back, give a name ([design-history.md](design-history.md)) |
| `snn-get-global-styles`, `snn-update-global-styles`, `snn-install-font` | Colors, variables, fonts, block styles |
| `snn-list-components`, `snn-create-component`, `snn-update-component` | Components |
| `snn-list-templates`, `snn-open-template` | Templates, header, footer |
| `snn-update-site-settings` | Site name, tagline, icon, start page and blog page (group Site) |
| `snn-get-settings`, `snn-save-settings` | Every page of SNN Settings, never keys or passwords (group Settings, [settings.md](settings.md)) |
| `snn-settings-history`, `snn-restore-settings` | Earlier versions of settings, by `area` |
| `snn-upload-media` | A file from an address or base64 |

Post types, taxonomies, custom fields and the settings history ([post-types.md](post-types.md), [settings-history.md](settings-history.md)), and all other abilities (posts, terms, SEO, media list) are found with `mcp-adapter-discover-abilities`.

## A block as an object

`{ "block": "section", "name": "Hero", "id": "hero", "tag": "header", "classes": ["hero"], "set": { "padding": "96px 24px" },
"tablet": {}, "mobile": {}, "hover": {}, "states": {}, "css": "", "children": [] }`

Everything in `set` is an attribute of the block, by its own name. `null` removes a value.

## Rules of every write

- A mistake saves nothing, and all mistakes are listed with their path. The check is the engine's own cleaning: what the
  block would drop is an error (`SNN_Native_Check`).
- The answer says what is stored, read back from the database. No change is reported as no change.
- A page that is open in the editor is not written (`force` only when the user says so).
- `expected_digest` refuses a write when the page changed since it was read.
- The state before is kept as a revision: `undo_revision`.
- A change of the design (Global styles, classes, fonts) answers with `undo_version`, for `snn-restore-design`.

## A new block

Its description, settings and tags are in the MCP by themselves. Add a line to the notes in `guide.php` when something
is not obvious, and its text attribute to `SNN_Native_Tree::TEXT_KEY`.

## The old HTML system: removed 24 Dec 2026

The converter (HTML design to blocks), its tool `snn/html-to-blocks` and its helpers are gone (owner's decision). Do not
build one again. What stays, in `includes/ai/blocks/page-code.php`: CSS, JavaScript and script files for one page, and the
few lines that show the CSS an old imported page has saved (`_snn_html_css`, class `snn-plain`), so such a page keeps its
look.
