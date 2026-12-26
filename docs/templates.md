# Templates

Built 26 Dec 2026. Files in `templates/` and `parts/`; their blocks come from `patterns/`, so the first texts are in the language of the website. Everything is edited in Appearance > Editor.

| Template | Used for |
|---|---|
| `index` | The blog page: posts as cards, with page links |
| `archive` | Categories, tags, authors, dates, post types without a template of their own |
| `single` | A post, and entries of other post types |
| `page` | A page: header, its content, footer. No title: a designed page has its own H1 |
| `page-with-title` | Chosen in the page settings: the title as H1 above the content |
| `snn-canvas` | Chosen in the page settings: only the content, no header or footer |
| `search`, `404` | Search results, address not found |
| parts `header`, `footer` | Site name and search; year, site name and privacy policy. WooCommerce's templates use them too |

## Title, content and the rest while core blocks are off

- "Core blocks off" only removes them from the inserter. They stay registered, so a template that has one still works.
- Title, date, terms, picture, excerpt, previous and next, archive title and page links are dynamic tags in our own Text and Image blocks (owner, 7 Dec 2026: no blocks of our own for them).
- The content is the exception: `core/post-content`. The tag `{post_content}` goes through `wp_kses_post`, which removes forms and embeds, and it cannot be edited in place when the editor shows the template. Do not replace it by the tag.
- It is not in the inserter while core blocks are off, so it cannot be added again after it was deleted (Undo, or Reset of the template, brings it back). Open: the owner decides whether the Site Editor offers it.

## In the Site Editor

A template has no post of its own. `SNN_Block_Preview::as_shown()` shows it with an example: the newest entry, or the list, it is for. Tags stay tags in the canvas so they can be edited; pictures, field previews and the later items of a loop are real.

`theme.json` holds only the names of the templates and parts; `clean-slate.php` lets those two keys through.

Tests: `includes/block/tests/templates-test.php`. Demo posts: `.build/templates/demo.php` on the dev site.
