# Settings history

The button **History** on every page of SNN Settings that has settings (not on Integrations: it has only keys). Every saved change is a version, whoever made it: the page, an import, an assistant over MCP, WP-CLI. The last 100 stay.

Post types, taxonomies and field groups share one history, because they name each other. A restore takes whole versions or only some parts, and shows first what would change and which posts would get out of reach.

What a change did to content goes back too: posts under a new slug, posts converted to another type, field values under a new name. Going back is a version of its own, so it can be undone. The content of posts is not part of it; posts have the revisions of WordPress. Terms that were added stay.

Over MCP: `snn/settings-history` (list, or what a restore would change) and `snn/restore-settings`, both with `area` (without it post types, taxonomies and field groups). It stops when posts would get out of reach, until `accept_warnings` is sent.

## The other pages

Each page has a history of its own, from the registry in [settings.md](settings.md). Keys and passwords are not in it. Redirects, snippets and roles are compared row by row. A restored PHP snippet comes back switched off, and a mail connection to another server without its password; the preview says so.

## Adding another setting

A settings page: `SNN_Settings::add()`, see [settings.md](settings.md). Settings that name each other, or that move content:

`SNN_Settings_History::add( area, array( options, diff, text, invert, fit, undo, warn, done ) )` in `includes/features/history/history.php`. The example is `includes/features/content-model/history.php`. Changes outside the options are written down with `SNN_Settings_History::move()`. Table: `<prefix>snn_settings_history`.
