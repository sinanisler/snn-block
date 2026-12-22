# SNN Translate

The theme's own translation system (owner, 22 Dec 2026: no translation plugin). Code: `includes/features/translation/`.
Screen: **SNN Settings → Translation**. Test: `tests/translation-test.php`.

## How it works
- One post per page. Translations are stored beside it and written into its blocks while `/de/…` is shown. Layout,
  styles and images are always the source's.
- Per document and language: `work` (saved while typing) and `live` (copied by **Publish**). Visitors see `live`.
- A translation is flagged "Source changed" when the source's hash differs.
- Documents: pages, posts, public post types, components, synced patterns, saved template parts, site name and
  tagline, theme and plugin texts.
- Theme and plugin texts: a locale with a `.mo` file works by itself. Texts without one are listed after an editor
  visits a translated page (only texts found in that page's HTML), up to 2,000.
- Formatting is shown as `<1>…</1>` markers. Dynamic tags `{…}` and placeholders `%s` must match the source.

## AI translation
Shown only while AI is enabled in **SNN Settings → AI Settings**; uses its provider, model and key (server side).
"Translate N with AI" fills only untranslated and changed texts, 20 per request, and can be stopped. Results are saved
as **AI drafts** and pass the same checks as typed text; a person confirms ("Looks good") or edits them, and Publish
puts them live (publishing does not require confirming each draft). Link addresses are never sent. Code: `ai.php`.

## New block
Declare every string attribute in `translatable()` (`rich`, `text`, `url`, `none`). The test fails otherwise.

## Not covered yet
- Translated URL slugs (`/de/about/` keeps the source slug).
- Texts printed by JavaScript (for example WooCommerce cart and checkout blocks) unless the plugin ships its `.mo`/JSON.
- Menus of the core Navigation block, category and tag names, emails, image files per language.
- Translation memory, glossary, review steps, a Translator role, XLIFF.
- Translated pages are not page-cached (`DONOTCACHEPAGE`).

## Later (owner, 22 Dec 2026: noted only, not started)
1. **Whole-website translation:** first scan everything, then the owner chooses what to translate, then run it.
2. **Onboarding:** a short, friendly first-run guide (languages, scan, choose, translate).
3. **MCP / abilities:** expose translation to the AI agent and MCP, like the theme's other abilities.
