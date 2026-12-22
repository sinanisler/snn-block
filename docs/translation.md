# SNN Translate: scope and research

Added 22 Dec 2026. Status: **research done, nothing built**. Start: before the block count grows (roadmap, Phase 1.5).

## 1. Goal

Editors, translators, project managers and clients translate a site in one polished editor, comparable to WPML's
Advanced Translation Editor, without ever touching layout. It runs on the site itself and knows our blocks natively.

## 2. What we learned

### Polylang 3.9.3 (free, code read on the dev site)
- Each language is a real post, linked to its siblings. URLs, `lang`, alternate links: done by Polylang. Tested with
  our text block on 22 Dec (cache-translation-report-2026-12-22).
- Theme/plugin strings: `pll_register_string()` registers, `pll__()` reads. Translations live in term meta
  `_pll_strings_translations` on the language. Registration is collected per request (`admin-strings.php`).
- Option strings: `wpml-config.xml` `<admin-texts>`, walked recursively (`translate-option.php`).
- Block strings: the free plugin parses `<gutenberg-blocks>` rules (`modules/wpml/wpml-config.php`) and hands them to
  `pll_blocks_*` filters, but nothing in the free code applies those filters. Block extraction, XLIFF and DeepL are
  Pro features. Template parts in the Site Editor are Pro too (readme).

### WPML (public docs and the Bricks integration; **plugin code not read yet**, paid, not on the server)
- Two editors: the Advanced Translation Editor (cloud service) and the older Classic editor inside wp-admin.
- ATE: source left, translation right, sentence-sized segments, protected formatting markers, separate rows for
  alt/title/aria-label, link fields, glossary, translation memory with fuzzy matches, spell check, preview,
  progress bar, "Complete" button, automatic translation in the same window.
- Block rules: `wpml-config.xml` with `<xpath>` (saved HTML) and `<key>` (attributes, nested, wildcards).
- Builder integration (read in `bricks/includes/integrations/wpml/wpml.php`): a "string package" per post
  (`wpml_start_string_package_registration`, `wpml_register_string` with id `element + field`,
  `wpml_delete_unused_package_strings`), then `wpml_page_builder_string_translated` writes the translations back into a
  copy of the layout. This is the pattern we copy: stable element ID + field = segment key.

### Our code (probed 22 Dec, 41 documents on the dev site)
- 872 blocks, about 1,774 words. Text sits in attributes: `content` 338, `text` 56, `linkUrl` 55,
  `linkAriaLabel` 17, `imageAlt` 17. 20 `content` values hold inline HTML. 2 code blocks hold HTML.
- `htmlId` is unique in all 41 documents. But users can edit it (it is the CSS ID).
- `snnNodeId` already exists as a hidden attribute on every block; only component masters fill it today.
- `parse_blocks` + `serialize_blocks` is byte-identical on 40 of 41. Page 659 (hand-written code block) gets its
  characters re-escaped. Same meaning, different bytes: test this, never assume.
- Component masters render with `new WP_Block()->render()`, which skips `render_block_data`. Component translation
  must go through `SNN_Components::apply()`.
- The theme already has a server-side AI proxy (`includes/ai/`) usable for pre-translation.

## 3. Where we are better placed than WPML and Polylang

We own the blocks. No XML/XPath guessing, no parsing of saved HTML: our blocks are dynamic and keep text in clean
attributes. Each block declares what is translatable, the preview can map a click to a segment, and it all runs on
the site (no cloud editor, no per-word credits, better for GDPR; AI pre-translation does send text out and must be
opt-in and disclosed).

## 4. Proposed design (recommendations; owner decides section 8)

**Base.** Polylang free handles languages, linking, URLs and SEO tags. We build extraction, memory and the editor.
A small adapter interface (current language, list languages, get/link translation) keeps WPML possible later.

**Block contract (do first).** Each block class gets `translatable()`: attribute path, type
(`plain`, `rich`, `url`, `media`, `attr`), label. The generator (`make-block.php`) and `block-contract-test.php` require
it for every text attribute, so block 100 cannot be forgotten. The same list can generate `wpml-config.xml`.

**Segment key.** `snnNodeId` + attribute path (fill it on every block, as `htmlId` is filled today). Fallback match by
source text hash. Include views/states paths only where a text or image can differ there.

**What gets extracted.**
| Source | Notes |
| --- | --- |
| Block text, button text, alt, caption, aria-label, link URL | Internal links suggest the translated page |
| Custom attributes `title`, `aria-label`, `placeholder`, `alt` | Allowlist, never others |
| Interaction values that are visible text | To be listed |
| Component instance props, slot content, master texts, variant text values | Via `apply()` |
| Post title, excerpt, slug, SEO title and description | |
| Template parts, templates (header, footer) | Render-time overlay, no duplicate post |
| Theme options: cookie banner, SEO archive titles, login texts | As admin strings |
| PHP/JS strings of the theme | Stay in `.po` files; not in this editor |
| Code block HTML | Text nodes only, later, flagged "check carefully" |

Dynamic tags (`{the_title}`) show as locked chips. Formatting (bold, link) shows as numbered protected tags; saving is
blocked when one is missing.

**Storage.** Two tables: `snn_segments` (object, key, language, source, source hash, target, status, user, time) and
`snn_tm` (language pair, source hash, source, target) plus a glossary. For posts, the translated post is **rebuilt from
the source structure + targets** on publish. So a design change on the source reaches every language; layout is not
edited per language.

**Statuses.** Untranslated, draft, AI draft, translated, approved, outdated (source changed; show old and new side by
side), locked.

## 5. The editor

Full-screen wp-admin app built with `@wordpress/components`, light and flat like our code drawer, admin theme colour
for accents, usable at 390px.

- **Top bar:** page, language pair, progress (% and words left), save state, Preview, Submit / Approve.
- **Left:** segment table (source | translation), grouped by section, with status chips, filters (all, untranslated,
  outdated, needs review) and search.
- **Right:** live preview of the translated page; click text to jump to its segment, and the reverse. Desktop/tablet/
  mobile switch, so German strings that break a button are seen at once.
- **Segment tools:** copy source, memory matches with %, glossary hints, AI suggest, note/comment, history.
- **Keyboard:** Ctrl+Enter confirm and next, Ctrl+Up/Down move, Ctrl+I copy source.
- **Autosave** per segment; never publishes by itself.
- **Dashboard:** all pages x languages with status and word counts, bulk assign, "translate missing".

**Roles.** Translator (assigned languages, text only), Reviewer/PM (approve, assign), Admin (settings, glossary).
Client accounts get Translator or Reviewer. Enforced in REST, not only in the UI.

## 6. Build order

| Step | Content | Done when |
| --- | --- | --- |
| T0 | `translatable()` contract, node IDs on all blocks, contract test | A block with an undeclared text attribute fails the suite |
| T1 | Extractor + rebuild engine, no UI | Every dev-site document: extract, rebuild with source as target, renders identical HTML |
| T2 | Segment tables, REST, Polylang link, outdated detection | Change one source text: exactly one segment turns outdated |
| T3 | Editor v1: table, statuses, preview click-through, autosave | A translator account translates Orbit (page 23) end to end; 1440 + 390 screenshots |
| T4 | Memory, glossary, AI pre-translate (opt-in) | Repeated sentence is offered; glossary term respected |
| T5 | Templates/parts, components, options, roles, review, dashboard | Header and footer translated with Polylang free |
| T6 | XLIFF export/import, WPML adapter, WooCommerce | Round trip through a CAT tool without loss |

## 7. Risks

- Layout locked to source: a language that needs another image or a hidden block needs a per-language override. Images
  and links are segments; visibility overrides are not in v1.
- Someone edits the translated post in the block editor: the next publish would overwrite it. v1: show a notice and
  open the translation editor instead.
- Page cache: translations need the same purge as components (`snn_component_pages_changed` pattern).
- Polylang is a third-party dependency; its post linking is what we rely on.
- Text expansion (German is longer than English) breaks layouts; the preview is the guard.
- WooCommerce products with Polylang need its paid add-on (to verify).

## 8. Open decisions for the owner

1. Base: Polylang free + our editor (recommended), our own language engine, or require Polylang Pro / WPML?
2. Layout locked to the source language (recommended), or free per-language layouts?
3. AI pre-translation: in v1 as opt-in (recommended), or later?
4. WooCommerce products: part of this, or after Phase 4?

## 9. Still to research

- WPML String Translation and Translation Management code: registration, job/XLIFF format, change detection. Needs the
  plugin zips from the owner (upload link). WPML and Polylang are GPL; we learn the approach and write our own code.
- Seeing ATE and Polylang Pro's screens first-hand (needs licences).
- Slug translation with Polylang free; Thai/CJK word counting and segmentation; RTL.

## Sources

- https://wpml.org/documentation/customizing-wpml/translation-editor/
- https://wpml.org/documentation/translating-your-contents/how-wpml-keeps-track-of-your-translations/
- https://wpml.org/documentation/support/language-configuration-files/make-custom-gutenberg-blocks-translatable
- https://polylang.pro/documentation/support/developers/how-to-make-a-custom-gutenberg-block-multilingual/
