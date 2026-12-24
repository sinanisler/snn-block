# SNN Translate

The theme's own translation system (owner, 22 Dec 2026: no translation plugin). Code: `includes/features/translation/`.
Screen: **SNN Settings → Translation**. Tests: `tests/translation-test.php`,
`tests/plugins-test.php`, `tests/lists-test.php`, `tests/addresses-test.php`, `tests/shared-test.php`, `tests/review-test.php` (run them as the web server's user, so the files they write belong to it).

## How it works
- One post per page. Translations are stored beside it and written into its blocks while `/de/…` is shown. Layout,
  styles and images are always the source's.
- Per document and language: `work` (saved while typing) and `live` (copied by **Publish**). Visitors see `live`.
- A translation is flagged "Source changed" when the source's hash differs.
- Documents: pages, posts, public post types, components (with the texts of their variants), synced patterns, saved
  templates and template parts, site name, tagline and cookie banner, theme and plugin texts seen on pages, and whole
  plugins and themes.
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
- Formatting is stored as `<1>…</1>` markers, so a sentence is always translated whole and its tags (address, class, colour)
  come from the source. Bold, italic, colours and line breaks may be moved, repeated or left out; links must be used;
  unknown tags and tags with placeholders exactly once (`SNN_TR_Text::rules()`). A translation of the website may add
  `<b>`, `<i>` and `<br/>`; one of a plugin may not. Dynamic tags `{…}` must match the source, except
  words after `@fallback`, `@before`, `@after`, `@prev_text` and `@next_text`. Placeholders `%s` are checked only in theme
  and plugin texts.

## Languages in the admin bar, lists and block editor (bar.php)
- On the website the admin bar names the language shown. Its menu: each language with its state (● published, yellow
  changed, half a dot for a draft, ○ not translated). A click on the language shows the same page in it, "Translate" opens the editor.
- In the admin the menu belongs to the post, category or translation that is open: a click translates, "View" shows the page.
- The admin bar of `/de/` pages stays in the language of the person (`SNN_TR_Front::pause()`). Never call `get_user_locale()`
  there: it asks our own `locale` filter and loops.
- Lists of pages, posts, products and components have one mark per language. The block editor has a "Translations" panel.
- Only for people who can edit posts; "Translate" only for what they may edit.

## More than the page (lists.php, fields.php)
- **Categories, tags and attributes** (`terms`) and classic **Menus** (`menus`) are documents of their own. The Navigation
  block's menus are posts (`wp_navigation`).
- Custom fields of the types text, textarea, double and rich text, also repeaters. ACF fields are found by themselves
  (text, text area, WYSIWYG, group, repeater, flexible content). Fields of other plugins: filter `snn_translation_fields`. Choices (select, radio) are left alone: code compares them.
- Products: own attributes and options, button text, purchase note, descriptions of variations. The value a form sends stays
  the source's.
- Search on `/de/` also looks in the published translations (meta `_snn_trx_de`, plain words), never in protected pages.
- Requests without a language in their address (REST, admin-ajax, wc-ajax, comments) get that of the page they come from
  (`background()`), except `context=edit`. Redirects stay in the language. `/DE/`, `/de` and `/de/de/` lead to `/de/`.
- Visitors' switcher: codes, names or a drop-down (Settings, or `[snn_languages look="menu"]`).
- Dev site tests over real HTTP: `.build/translation-audit/situations.php`, `.build/admin-bar/bar.js`, `visitor.js`.

## Components and patterns in a page (shared.php)
- The page editor also lists the texts of its components and synced patterns, as a marked group "Shared: Pricing Card", at
  the end of the section they are in. They stay documents of their own: one translation for all pages.
- Only texts the page really shows. `SNN_TR_Shared::in()` puts marks into the master's texts and looks which ones are left
  after `SNN_Components::apply()`: own texts, hidden parts, filled slots, variants and nested components are right by
  themselves. The others (`away`) come with "5 more texts, not on this page".
- They never count in the page's percent and never stop it (owner). A line above the list says how many still show in the
  source language, with a way to them.
- A complete component or pattern is offered with Publish: "Also publish Pricing Card, used on 4 pages", ticked. It needs all of its own
  texts for that, also those another page shows.
- Who may not edit the component sees only that something is open.
- "Open alone" (`&from=<page>`): the preview is the page, the arrow leads back to it.
- In the editor such a text has the key `1243~pricing-btn|text`. `docOf()` and `keyIn()` take it apart before it is sent.
- Browser tests (dev site): `.build/admin-bar/shared.sh [webkit] <outDir>`, `.build/editor-ux/run.sh shared-ai.js`. All tests in a row: `.build/translation-audit/all.sh`.

## Translated addresses (paths.php)
- Every page has a row "Address", every category too, and "Categories, tags and attributes" has the first parts of addresses
  (product, category). Nobody has to fill them: the first Publish makes the word from the
  translated title or name (`SNN_TR_Paths::auto()`), once, as WordPress does. A typed word stays. The same word as the source keeps its address.
- `/de/ueber-uns/` is turned into `/about/` before WordPress routes, `SNN_TR_Front::url()` turns links the other way. All
  addresses go through `url()`: never put `/de/` in front of an address by hand.
- `/de/about/` and former addresses answer 301 to the current one. A page of the source language always keeps its own word.
- Option `snn_tr_paths`, made again after a publish and at the end of a request that saved posts or terms (3,000 addresses:
  0.3 s). Post meta `_snn_trg_de`: the published word.

## Emails (emails.php)
- An order keeps the language it was made in (`_snn_lang`), a customer the one of the sign-up. WooCommerce's emails to
  them are written in it, also when an admin changes the order. Emails to the shop stay in the website's language.
- "Shop emails" is a document with the owner's own subjects, headings, closing texts and footer.
- `SNN_TR_Front::enter( 'de' )` … `leave()` puts any piece of code into a language. Every callback must do nothing while
  `lang()` is ''. WooCommerce keeps the first subject it builds: `forget()` after each email.
- Test with a real checkout: `.build/translation-audit/order.php` (dev site, emails are caught).

## Overview (the first tab)
- Cards for the chosen language: words on the website, translated, still to translate, to check, published. Below: progress
  by language and by type of content, plugins and themes, and what to translate next.
- Words are those of the source, without markup, dynamic tags and placeholders. Links do not count. Chinese and Japanese are
  counted by characters, Thai by five characters a word.
- The numbers of a post are kept in its meta `_snn_tr_count` until it, its translation or the languages change. Many
  uncounted posts are counted in steps while the overview is open. Code: `counts.php`, `views.php`.

## Plugins and themes (like Loco Translate)
- **Scan** reads the PHP, JavaScript and `block.json` files of a plugin (nothing of it is run) in steps of six seconds.
  Checked against WooCommerce's own `.pot`: every text except font names and web addresses, none too many.
- **Find a text** searches all scanned plugins and themes by the original, your text or the language pack's text.
- **Language packs**: what a pack translates counts as translated and is shown in the editor. "Get free language packs"
  installs the waiting ones from WordPress.org.
- The site's own language is offered too: to translate a plugin on a site in one language (also while "Translate this
  website" is off), or to change its wording.
- **Publish** writes `wp-content/languages/snn/<domain>-<language>.l10n.php` (and `.js.php` for scripts). WordPress loads it
  before the language pack, on the website, in the admin area and in emails. Plugin updates never touch it; after an
  update the list asks for a new scan. Missing files are written again from the database.
- Every plural form is a row of its own ("For 2, 3, 4 …"). It goes live when all forms have a text.
- `.po` export and import, for the plugin's own text domain. Fuzzy entries arrive as AI drafts.
- For administrators only (filter `snn_translation_can`). Tables: `snn_tr_texts`, `snn_tr_words`. Code: `scan.php`,
  `bundles.php`, `files.php`.
- Limits: texts a plugin builds from variables, or keeps in its settings, are not found. Texts of WordPress itself come from
  its language packs. "Website" and "Admin area" are judged by the file's folder.

## The editor
- Reached from **Translation**, from "Translate" in the page lists and in the admin bar of a page.
- One line a text (`Row`): source, translation, a sign for its state. Everything one can do with the current text is in the
  bar at the bottom (`Bar`): a row never changes its height while one works. Keep it so: a click must land where it was aimed.
- Tab and Shift+Tab go from translation to translation. Enter confirms and goes to the next (Shift+Enter: new line; a
  source with several lines keeps Enter for them). Ctrl/Cmd+Enter goes to the next that needs work, Alt+C copies the
  source, Ctrl/Cmd+. goes to the bar and Esc back.
- Filters: All, Needs work, Source changed (new words green, old words red), To check (drafts of the AI, the memory and translators), Notes, Your texts (plugins). A text
  someone works on stays in the list until the filter changes.
- Formatted texts show bold, italic, links and line breaks as they are, never codes or HTML (`rich.js`). Plain texts (titles,
  buttons, alt texts) stay plain. Ctrl/Cmd+B and I, Shift+Enter; pasted text keeps bold and italic only.
- One background colour per kind of formatting (bold, italic, link, code and placeholder, other), the same in the source, in
  the translation and on the buttons: `--f-*` in `admin.css`. A piece inside another shows with the outer one as its frame.
  The piece at the cursor or under the mouse is outlined on both sides.
- A link that is still missing has a dashed outline in the source and a button in the bar (select the words, click), never an
  error while typing. Enter stays on such a text.
- Buttons are the normal WordPress ones. No rounded buttons.
- Undo after AI, Copy source or "Use for N more with the same text".
- Rows are drawn by the hundred while one scrolls. Counts are made again only when a text is saved.
- Browser tests: `.build/editor-ux/run.sh` with `keys.js`, `rich.js` (also with `BROWSER=firefox`) or `.build/shots/translation-ux-e2e.js` (on the dev site).
- "Also on this page" links to the saved header and footer, site name, theme texts and parts of which the page shows no text.
- **Take offline** removes the live map only; Publish brings it back.
- **Only 100% goes online** (owner, 23 Dec 2026): `SNN_TR_Store::publish()` refuses a document with open texts (new, or with
  a changed source), so REST does too. AI drafts count as translated, links and addresses do not count. Not for plugins, themes and "Texts seen on
  your pages" (`needs_all()`). A page that gets a new text later stays online; its next publish waits. Components, patterns
  and headers are documents of their own: the message after Publish names those that are not finished. Filter for imports
  and tests: `snn_translation_publish_partial`.
- The progress line goes over the whole width under the header: percent of texts, one colour per state, "next one" goes to
  the next open text whatever filter or search is on. Publish is `aria-disabled` until then and a click says why.
- The editor is a workspace of its own (body class `snn-tr-app`): no admin menu, no notices. The admin bar stays.

## AI translation
Shown only while AI is enabled in **SNN Settings → AI Settings**; uses its provider, model and key (server side). With
AI on but no key or model, the editor links to the setup. Results are saved as **AI drafts** and pass the same checks as
typed text; a person confirms or edits them (or marks all listed ones as checked). Publish does not require checking them.
- "Translate N with AI" fills only untranslated and changed texts, in steps of up to 20 texts or 6,000 characters. Equal
  texts are sent once. Up to 20 finished translations go along, so words stay the same.
- An answer that breaks formatting goes back once with its problem. A busy service (429, 5xx) is tried again after its
  Retry-After; a cut-off or unreadable answer is asked again in halves; after four failures in a row the run ends. A
  wrong key, no credit or an unknown model ends it at once.
- **Translation → Settings**: formal or informal address, and notes for the AI. Link addresses are never sent. Code: `ai.php`.

## Translation memory (memory.php)
- Every text a person translated or checked is remembered with its translation: table `snn_tr_memory`, one row for each sentence and document,
  so typing never leaves half sentences. A sentence outlives its page. No AI drafts, nothing that waits for a check, no addresses, no plugin texts.
- **Fill N from memory** in the editor puts in the translations of the very same sentences as drafts to check (`a` = 2).
- A similar sentence (60 % and more) stands above the bar with its percent and what differs. Alt+M or "Use" takes it over. Administrators can forget one.
- "Translate with AI" takes known sentences from the memory first, which costs nothing, and gets similar ones as examples.
- Settings: "Remember translations" and "Forget all". Filter `snn_translation_memory`. Translations from before are taken over once.

## Translators and the review (review.php)
- Role **Translator** (`snn_translator`, capability `snn_translate`): sees only the Translation screen, translates everything but private pages, plugins and
  themes; cannot edit pages or publish. On the user's page: the languages somebody translates into (none = all).
- **Settings → A second person checks translations**: what somebody saves who cannot publish waits (`a` = 3), and Publish refuses while a text is unchecked,
  AI drafts included. "Send for a check" tells the reviewers (overview, and an email if an address is set).
- The reviewer opens "To check": Enter says yes and goes to the next. "Write a note" leaves a sentence on a text; "Send back" returns the page
  with its notes. A new text takes its note away; "Keep it as it is" does too.
- Who can publish needs nobody else for the own texts.
- Tests: `tests/review-test.php`; browser: `.build/review/run.sh <x-temp> <shots>`.

## New block
Declare every string attribute in `translatable()` (`rich`, `text`, `url`, `none`). The test fails otherwise.

## Not covered yet
- WordPress's own emails (password reset), image files per language, custom fields of terms and options pages, texts a script brings itself.
- A glossary table, XLIFF.
- Must-use plugins and WordPress itself in the list of plugins and themes.
- The screen's own texts are in English only (not in `languages/*.po` yet).
- Translated pages are not page-cached (`DONOTCACHEPAGE`).

## Later (owner, 22 Dec 2026: noted only, not started)
1. **Whole-website translation:** first scan everything, then the owner chooses what to translate, then run it.
2. **Onboarding:** a short, friendly first-run guide (languages, scan, choose, translate).
3. **MCP / abilities:** expose translation to the AI agent and MCP, like the theme's other abilities.
