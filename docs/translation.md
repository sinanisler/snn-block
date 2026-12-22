# SNN Translate: scope and research

Added 22 Dec 2026. Status: **building** (T0–T3). Start: before the block count grows (roadmap, Phase 1.5).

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

## 4. Decisions (22 Dec 2026)

The owner approved the report and the editor mockup and asked for a deep review, then implementation. These four
follow the recommendations and can still be changed:
1. Polylang free for languages, linking and URLs; our own extraction and editor.
2. All languages share the source layout.
3. AI drafts opt-in, not before T4.
4. WooCommerce after Phase 4.

Code lives in `includes/features/translation/` (owner, 22 Dec).

## 5. Code review before building (22 Dec)

Fixed (commit b87063b, test `text-cleaning-test.php`):
1. Image block removed `%20` / `%C3%BC` from link and picture URLs (`sanitize_text_field`).
2. Link ARIA labels and custom attributes over 300 bytes were cut inside a character; the whole value then vanished.
3. A button without a link printed dynamic tags in its ARIA label as typed.

Found, handled by the design below:
- Users without `unfiltered_html` would have block attributes filtered on save: publishing a translation must not
  run KSES over content copied from the source. Translators' input is validated separately.
- A translator could type `{wp_user_email}` or `{cf_…}` and expose data: dynamic tags must match the source.
- `esc_url_raw` removes `{ }`: a URL with a dynamic tag cannot be edited.
- Blocks with no saved value show a default (`Button`): read cleaned values, not raw attributes.
- Old block versions: migrate attributes before writing into them.
- Page CSS, page styles, page code, featured image and template are post meta: a translation needs them.
- Query blocks may hold post and term IDs: map them to the language.

## 6. Design

**Segment key:** block `htmlId` (unique, always filled) + `|` + field path; `#2` for a repeated ID. If an ID is
renamed, a stored translation whose source text is identical is adopted. No new IDs and no change to page saving.

**Field contract:** each block class has `translatable()`: attribute => `rich`, `text`, `url` or `none`. A test
fails when a string attribute of any block is missing. Link fields come from `SNN_Block_Link`.

**Extracted:** text, button text, image alt (also the library's alt), custom caption, link URL and label, hrefs inside
rich text, custom attributes `title` `aria-label` `placeholder` `alt`, component instance values, component master
texts, post title, excerpt, slug, SEO title and description. Values with no letters are skipped.

**Formatting:** tags become `<1>…</1>` markers. Each must appear once, correctly nested. Translators never type HTML.

**Storage:** meta `_snn_tr_{lang}` on the **source** post: key => source hash, source shown, target, status
(`draft`, `done`), user, time. `outdated` is computed by comparing hashes, so no save hooks. Writes take a database
lock. A save carries the hash the translator saw; a changed source answers with a conflict.

**Publishing:** source blocks + targets => the Polylang translation post (created as draft the first time). Layout,
page meta, template and featured image come from the source. A translation that was made by hand is only replaced
after a confirmation. Internal links without a target point to the translated page when one is published.

**Components:** instance values are page segments. Master texts are translated on the master and applied while it
renders in that language (`snn_component_blocks` filter); they go live on publish, not on autosave.

**Preview:** the source page with the current drafts applied, for logged-in users who may translate it. Clicking a
text selects its segment (by element ID).

**Permissions (v1):** whoever may edit the source post; publishing needs the publish right. Filter
`snn_translation_can`. A dedicated Translator role is T5.

**Not in v1:** templates and template parts, theme option strings, code block HTML, terms, menus, translation memory,
glossary, AI, comments, review/approval, XLIFF, WooCommerce, per-language images.

## 7. Build order

| Step | Content | State |
| --- | --- | --- |
| T0 | `translatable()` contract and test | |
| T1 | Extract and rebuild | |
| T2 | Storage, Polylang, REST, outdated detection | |
| T3 | Editor v1 with preview | |
| T4 | Memory (exact and fuzzy), glossary, opt-in AI | open |
| T5 | Templates, parts, options, menus, terms, Translator role, review | open |
| T6 | XLIFF, WPML adapter, WooCommerce | open |

## 8. Risks

- Editing a translated page in the block editor is overwritten at the next publish (a notice says so).
- German text is longer: check the preview at all three widths.
- Polylang is a third-party dependency.

## 9. Still to research

- WPML String Translation and Translation Management code (needs the plugin zips).
- Thai/CJK word counting; RTL.

## Sources

- https://wpml.org/documentation/customizing-wpml/translation-editor/
- https://wpml.org/documentation/translating-your-contents/how-wpml-keeps-track-of-your-translations/
- https://wpml.org/documentation/support/language-configuration-files/make-custom-gutenberg-blocks-translatable
- https://polylang.pro/documentation/support/developers/how-to-make-a-custom-gutenberg-block-multilingual/
