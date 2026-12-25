# Settings history

The button **History** on Post Types & Taxonomies and on Custom Fields. Every saved change is a version, whoever made it: the page, an import, an assistant over MCP, WP-CLI. The last 100 stay.

Post types, taxonomies and field groups share one history, because they name each other. A restore takes whole versions or only some parts, and shows first what would change and which posts would get out of reach.

What a change did to content goes back too: posts under a new slug, posts converted to another type, field values under a new name. Going back is a version of its own, so it can be undone. The content of posts is not part of it; posts have the revisions of WordPress. Terms that were added stay.

Over MCP: `snn/settings-history` (list, or what a restore would change) and `snn/restore-settings`. It stops when posts would get out of reach, until `accept_warnings` is sent.

## Adding another setting

`SNN_Settings_History::add( area, array( options, diff, text, invert, fit, undo, warn, done ) )` in `includes/features/history/history.php`. The example is `includes/features/content-model/history.php`. Changes outside the options are written down with `SNN_Settings_History::move()`. Table: `<prefix>snn_settings_history`.
