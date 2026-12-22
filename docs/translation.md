# SNN Translate

The theme's own translation system (owner, 22 Dec 2026: no translation plugin). Code: `includes/features/translation/`.
Screen: **SNN Settings → Translation**. Test: `tests/translation-test.php`.

## How it works
- One post per page. Translations are stored beside it and written into its blocks while `/de/…` is shown. Layout,
  styles and images are always the source's.
- Per document and language: `work` (saved while typing) and `live` (copied by **Publish**). Visitors see `live`.
- A translation is flagged "Source changed" when the source's hash differs.
- Documents: pages, posts, public post types, components (with the texts of their variants), synced patterns, saved
  templates and template parts, site name, tagline and cookie banner, theme and plugin texts.
- WordPress's own blocks, plugin blocks and classic content (product descriptions) are cut into the texts people read.
  They have no IDs, so a text is known by its words: it can move, but a rewritten one starts untranslated. Custom HTML,
  shortcodes and code are left alone.
- A block that gets a new ID (a copy placed before its original) keeps its live translation (`SNN_TR_Store::follow()`).
- **Settings → Hide outdated translations** (off by default): a text whose source changed shows the source to visitors
  until its translation is updated and published. Works for translations published since 22 Dec 2026.
- WordPress's own texts, dates and the writing direction follow the language. Saving the settings installs the WordPress
  language packs of the chosen languages; plugin packs (WooCommerce) come with WordPress's translation updates.
- Theme and plugin texts: a locale with a `.mo` file works by itself. Texts without one are listed after an editor
  visits a translated page (only texts found in that page's HTML), up to 2,000.
- Formatting is shown as `<1>…</1>` markers. Dynamic tags `{…}` must match the source, except
  words after `@fallback`, `@before`, `@after`, `@prev_text` and `@next_text`. Placeholders `%s` are checked only in theme
  and plugin texts.

## The editor
- Reached from **Translation**, from "Translate" in the page lists and in the admin bar of a page.
- Filters: All, Needs work, Source changed (new words green, old words red), AI drafts. A text someone works on stays in
  the list until the filter changes.
- A missing formatting marker is a hint with a button (select the words, click), never an error while typing.
- Undo after AI, Copy source or "Use for N more with the same text". Ctrl/Cmd+Enter confirms and goes to the next.
- "Also on this page" links to the components, patterns, saved header and footer, site name and theme texts.
- **Take offline** removes the live map only; Publish brings it back.

## AI translation
Shown only while AI is enabled in **SNN Settings → AI Settings**; uses its provider, model and key (server side). With
AI on but no key or model, the editor links to the setup. Results are saved as **AI drafts** and pass the same checks as
typed text; a person confirms or edits them (or marks all listed ones as checked). Publish does not require it.
- "Translate N with AI" fills only untranslated and changed texts, in steps of up to 20 texts or 6,000 characters. Equal
  texts are sent once. Up to 20 finished translations go along, so words stay the same.
- An answer that breaks formatting goes back once with its problem. A busy service (429, 5xx) is tried again after its
  Retry-After; a cut-off or unreadable answer is asked again in halves; after four failures in a row the run ends. A
  wrong key, no credit or an unknown model ends it at once.
- **Translation → Settings**: formal or informal address, and notes for the AI. Link addresses are never sent. Code: `ai.php`.

## New block
Declare every string attribute in `translatable()` (`rich`, `text`, `url`, `none`). The test fails otherwise.

## Not covered yet
- Translated URL slugs (`/de/about/` keeps the source slug).
- Texts printed by JavaScript (for example WooCommerce cart and checkout blocks) unless the plugin ships its `.mo`/JSON.
- Menus of the core Navigation block, category and tag names, emails, image files per language.
- Translation memory across pages, a glossary table, a Translator role, XLIFF.
- The screen's own texts are in English only (not in `languages/*.po` yet).
- Translated pages are not page-cached (`DONOTCACHEPAGE`).

## Later (owner, 22 Dec 2026: noted only, not started)
1. **Whole-website translation:** first scan everything, then the owner chooses what to translate, then run it.
2. **Onboarding:** a short, friendly first-run guide (languages, scan, choose, translate).
3. **MCP / abilities:** expose translation to the AI agent and MCP, like the theme's other abilities.
