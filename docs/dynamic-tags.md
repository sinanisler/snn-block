# Dynamic tags

`includes/block/features/dynamic-data.php`. A tag has the name of its WordPress function: `{the_title}`, `{the_content}`, `{the_terms:genre}`. The older names (`{post_title}`, `{post_content}`) work on.

## The rule (owner, 26 Dec 2026)

**What a WordPress function prints, its tag prints as it is.** WordPress checks titles, content, excerpts, comments, captions, bios and descriptions when they are saved, by the rights of the person who saves. Do not put `wp_kses_post()` or `esc_html()` on them again.

Checked here is only what WordPress hands out raw:

| What | How |
|---|---|
| Meta values (`get_post_meta`, `cf_`, `get_term_meta`, author and user meta) | HTML as in a post; no scripts. WordPress saves meta without a check, and people who may only write drafts can fill custom fields |
| `{url_parameter:x}` | Text only: anybody can write it |
| A tag inside an attribute, `href="{the_permalink}"` | Plain text, or a quotation mark in a title would break the HTML |
| Typed text around tags, `@before`, `@after` | The formats of a post |

Closed on purpose: meta keys with `_` (WordPress's own rule), user meta that names passwords, tokens or keys, `{get_option}` outside a list of public settings (options hold API keys), `{bloginfo:admin_email}`. Filters: `snn/dynamic_data/meta_allowed`, `snn/dynamic_data/allowed_options`.

## In the code

- `SNN_Dynamic_Data::html()` for page text (Text, Button). It checks what was typed first and puts the values of WordPress in afterwards.
- `render( ..., 'plain' )` for attributes, conditions, queries and SEO: no HTML.
- A new tag: `h()` for the output of a WordPress function, `raw()` for a value nobody has checked, `t()` for plain text.
- A Text block with the tag `p` that holds `{the_content}`, a description or comments is printed as a `div`.

Tests: `includes/block/tests/dynamic-tags-test.php`; all functions against WordPress on a scratch site: `.build/dynamic-tags/audit.php`.
