# Custom fields

SNN Settings → Custom Fields. Code: `includes/features/fields/`.

## Groups and fields

A group has a name, an icon and places where it is shown: post types, taxonomies, users, or an options page of its own (an entry in the admin menu, filled in by editors). Groups with the same name share one options page. The option is `snn_field_groups`. Lists of the older version (`snn_custom_fields`) are read as they are and written in the new form with the first save. Old values stay readable, dates in every old format too.

Types: text, long text, formatted text, number, email, link, one choice, several choices, on/off, date, time, date and time, image, gallery, file, related posts, place, color, rows (several fields, one level), heading and text.

- **Name:** changing it moves the saved values along.
- **Required** stops publishing in the block editor. Drafts can always be saved.
- **Show only if** depends on another field of the same group.
- **Column in the list of posts** also gives Quick Edit.
- Dates are stored as `2027-02-20`, numbers with a point: both can be sorted and filtered.
- Values are part of the revisions.
- Deleting a field or group never deletes content.
- **History** has the earlier versions, with restore ([settings-history.md](settings-history.md)).

## Tags

| Tag | Shows |
| --- | --- |
| `{cf_start}` | the field, dates as in the WordPress settings |
| `{cf_start:j. F Y}` | a date in an own format |
| `{cf_level:value}` | the stored value of a choice |
| `{cf_photo:large}`, `{cf_photo:alt}` | an image in a size, or its texts |
| `{cf_price:2}`, `{cf_price:unit}` | a number with two decimals in the site's language, or with its unit |
| `{cf_tickets:link}`, `{cf_tickets:text}` | a finished link, or only its text |
| `{cf_place:lat}`, `{cf_place:lng}` | the map point |
| `{cf_photos:count}` | how many entries |
| `{option:phone}` | a field of an options page |
| `{row:item}` | in a loop: a field of the row; for pictures `url`, `alt`, `caption` |
| `{term_meta:job}`, `{author_meta:job}` | the field of the category or author |

The drop-down behind the lightning icon lists them all, dates with ready formats.

## Loops

Query loop → Repeat for each → **Entry of a field** runs through rows, a gallery or related posts, and also through the way back ("Events that chose this one"). Posts can be sorted by a field (Order by → Custom field).

## Import and export

- **Export:** chosen groups as one JSON file, with the post types and taxonomies they need, and the content of options pages if ticked.
- **Import** reads files of SNN Block, SNN-BRX and Advanced Custom Fields. A preview shows what is new, what is left out and why. For a group that exists: add what is missing, replace, keep both, leave out.
- **Undo the last import** brings the groups from before back.

This moves the fields, not the content of posts. ACF flexible content is left out.

## AI (MCP)

`snn/get-fields`, `snn/save-field-group` (admins), `snn/get-field-values`, `snn/set-field-values`. A wrong value is refused with the right form.

## Tests

`includes/features/fields/tests/fields-test.php`, only on a scratch site (folder ending in `-temp`). In the project: `.build/cf-audit/php.sh`, then `e2e.sh`, then `panel.sh`.
