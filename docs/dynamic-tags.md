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

## Options, on every tag

`features/tag-options.php`. A value stands in single or double quotes and may hold a tag itself.

| Option | Example |
|---|---|
| Text when empty | `{cf_job @fallback:'{the_title}'}` |
| Before, after | `{cf_price @before:'from ' @after:' €'}` |
| Shorten | `{the_title @words:6}`, `{the_title @chars:40}` |
| Case | `@upper`, `@lower`, `@capitalize` |
| Replace | `{the_permalink @replace:'https://'}`, `@replace:'a' @with:'b'` |
| Calculate, left to right | `{cf_price @times:1.19 @decimals:2}`; `@plus`, `@minus`, `@divided_by` |
| If, then, else | `{cf_stock @is:0 @then:'Sold out' @else:'{cf_stock} left'}`; `@is_not`, `@has`, `@more`, `@less`; only then and else: filled or empty |
| Another post or term | `{the_title @id:42}`, `{term_name @id:7}`: only what visitors may see |
| Time | `@relative` ("3 days ago"), `@until`, `@since` (empty when it does not fit), `@days` (a number, past days with a minus) |
| Links | `@link`, `@link:'https://…'`, `@newtab`, `@tel`, `@mailto` |
| Without HTML | `@plain` |
| Lists of terms | `@limit:1`, `@format:ul`, `@show:slug`, `@sep:' · '` |

The button beside each tag in the list opens a form that writes them (`controls/tag-options.js`). A field shows a note for a tag or an option there is not.

## Add a tag by code

```php
add_filter( 'snn/dynamic_data/tags', function ( $tags ) {
	$tags['opening_state'] = array(
		'label'    => 'Open now?',
		'group'    => 'site',
		'callback' => fn( $value, $options, $context ) => 'Open',
	);
	return $tags;
} );
```

`$value` is what stands after the colon, `$context` has `post_id`, `term`, `index`, `count`. `'html' => true` prints HTML as it is; `'options' => array( 'color' )` names options only this tag has. A tag of the theme cannot be replaced.

## The logo

Settings, General, Logo (`features/site-logo.php`). WordPress's own setting `site_logo`; the tags `{get_custom_logo}` and `{get_custom_logo:url}` and the header show it. Over MCP: `logo` in `snn/update-site-settings`.

## In the code

- `SNN_Dynamic_Data::html()` for page text (Text, Button). It checks what was typed first and puts the values of WordPress in afterwards.
- `render( ..., 'plain' )` for attributes, conditions, queries and SEO: no HTML.
- A new tag: `h()` for the output of a WordPress function, `raw()` for a value nobody has checked, `t()` for plain text.
- A Text block with the tag `p` that holds `{the_content}`, a description or comments is printed as a `div`.

Tests: `includes/block/tests/dynamic-tags-test.php`; all functions against WordPress on a scratch site: `.build/dynamic-tags/audit.php`.
