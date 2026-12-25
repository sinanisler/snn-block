# Post Types & Taxonomies

SNN Settings → Post Types & Taxonomies. Code: `includes/features/content-model/`.

One list: every post type with its taxonomies below it, the own ones first, those of WordPress and plugins closed at the end (own taxonomies can be attached to them). A click opens the settings in the list. The names are the ones of WordPress (Supports, Has Archive, Show in REST); the "?" beside each one explains it.

- **Add New:** an empty post type, a taxonomy, or a preset (Events, Team, Projects, Testimonials) with its taxonomy, terms and field group.
- **Slug:** changing it moves posts, taxonomies, terms and field groups along. Slugs of WordPress and plugins are refused.
- **Rewrite Slug:** the base of the addresses, independent of the slug. With Redirects on, the old base leads to the new one (301).
- **Active:** off means not registered; settings and posts stay.
- **Delete** asks what happens with the posts: deactivate only, convert them, or leave them in the database.
- **Relations** shows taxonomies, field groups and the templates `single-{slug}` and `archive-{slug}`.
- Changes made elsewhere while the page is open (an assistant, a second window) are never overwritten: saving stops and says so.

New post types are not hierarchical. Lists of older versions keep every setting they had.

## Data

Options `snn_custom_post_types` and `snn_taxonomies`, in the form of the older version with new keys beside it (`singular`, `rewrite`, `active`). Everything reads and saves through `SNN_Content_Model` (`types()`, `taxes()`, `save()`): the page, MCP, the import of custom fields. `save()` is all or nothing.

## AI (MCP)

| Tool | Does |
| --- | --- |
| `snn/get-content-types` | Post types, taxonomies, numbers, presets |
| `snn/save-post-type` | Makes or changes one; only the keys that are sent change. `preset` for a ready start |
| `snn/save-taxonomy` | The same for a taxonomy, with terms to add |
| `snn/settings-history`, `snn/restore-settings` | [Settings history](settings-history.md) |

Nothing is deleted over MCP; `active: false` switches one off. Every write answers with `undo_version`.

## Tests

`includes/features/content-model/tests/content-model-test.php`, only on a scratch site (`-temp`). In the project: `.build/content-model/php.sh`, then `e2e.js` in Chromium, Firefox and WebKit.
