# Design history

Every saved change of the design is kept, the last 100 versions. One history for three things, because they use each other: Global styles, global classes, global CSS. Pages have their own revisions in WordPress; page styles are part of the page.

## For people

Global styles window, **History**. Each version says when, who and what changed. **Compare** shows what would change; untick a part to keep it as it is now. **Go back to this version** saves at once, and the design before it stays in the history, so going back can be undone. With unsaved changes a version can be looked at, not put back.

Give a version a name (for example "Before redesign") and it is never deleted automatically, up to 50 named ones.

## For assistants (MCP)

| Tool | Does |
|---|---|
| `snn-design-history` | Lists the versions; with a version, what would change |
| `snn-restore-design` | Goes back, whole or some parts. Stops when something in use would break, unless `accept_warnings` is set. `dry_run` only looks |
| `snn-name-design` | Names a version, or the design of now |

Every tool that changes the design answers with `undo_version`.

## Rules

- Nothing is stored when nothing changed.
- Changes close together are one version: 10 minutes for an assistant, 1 minute for people. The single steps can be undone for one hour.
- The first change also stores the design before it. A change made past WordPress (database, import) is found at the next one.
- A class made after the version goes to the trash of the classes, with its id; it comes back with the same id.
- Font files stay on the server while a version names them.
- A page that uses a color, variable or class the version does not have is named in a warning.
- An editor that was open before a change made elsewhere still holds the old design, and saves it with the next design change. The history has the other one.

## Code

`includes/block/features/design-history.php` (own table `<prefix>snn_design_history`, REST `snn/v1/design-history`), `includes/block/editor/design-history.js`, tools in `includes/ai/native/abilities.php`. Test: `includes/block/tests/design-history-test.php`, on a scratch site only.
