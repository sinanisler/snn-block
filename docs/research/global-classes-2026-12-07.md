# Global classes (7 Dec 2026)

Study of Bricks 2.4.6 global classes (live builder on the relivio prototype, and its PHP), and what SNN Block built from it.

## 1. How Bricks does it

**Storage** (`wp_options`):

| Option | Holds |
|---|---|
| `bricks_global_classes` | List of `{ id, name, settings, category, user_id, modified }`. `settings` is the same settings object an element has (`_padding`, `_background`, `_cssCustom` …), and `selectors` holds per-selector settings |
| `bricks_global_classes_categories` | `{ id, name }` |
| `bricks_global_classes_locked` | ids of locked classes |
| `bricks_global_classes_trash` | deleted classes (restorable) |
| `bricks_global_classes_changes` | last 25 saves that changed the count (an audit log, `update_option_bricks_global_classes`) |

An element keeps **ids**, not names: `settings._cssGlobalClasses = ["ginxep", "febkpf"]`. Renaming a class never touches a page.

**CSS** (`Assets::generate_global_classes()`): only the classes used on the page are printed. Each class runs through the **same generator as an element**, with the selector `.class-name` instead of `#brxe-id`. Order is element-encounter order by default, or "Class Manager order" (setting `globalClassesLoadOrder`, 2.4). Element ID styles beat class styles.

**Builder UI** (screenshots taken during the study):

- The element header shows the ID (`#top`) and the class chips under it (`.rl-section .rl-hero .rl-grad`).
- Clicking the ID field opens a popup: "Class name …" input, **Element classes (3)**, **Global classes (75/78)** filtered as you type; typing a new name offers to create it.
- Hovering a class row shows: Remove · Lock · Copy styles · Paste styles · Reset styles · Move to trash.
- Clicking a chip makes the class **active**: it replaces `#top` in the field (blue), and every Style control now writes the class. The style dots show the class's values.
- **Style Manager → Classes** (Ctrl + .): Name include / Name exclude / Sort / Filter; Categories column (All, Uncategorized, counts, new category); Classes list with select-all, lock, export, delete; Edit column: Custom CSS with `%root%`, Rename, Lock, Duplicate, selected classes, preview. Toolbar: trash, import, export.

## 2. What SNN Block built (v1)

| Part | File |
|---|---|
| Store, cleaning, CSS, usage REST route | `includes/block/features/global-classes.php` |
| Block attribute `globalClasses` (ids) | `engine/registry.php` |
| Render: names on the element, class rules once per page, weak defaults | `engine/render.php`, `engine/style-sheet.php` |
| Editor store, panel layer and writer, canvas CSS | `editor/global-classes.js` |
| Class bar in the block header (chips + picker) | `editor/panel/panel.js` (`ClassBar`) |
| Class Manager (Global Styles → Classes) | `editor/class-manager.js`, hooks in `editor/global-styles.js` |
| Tests | `tests/global-classes-test.php` (31 checks), `tests/global-classes-parity.js` (300 PHP↔JS cases) |

**Decisions:**

1. **One option, `snn_global_classes`** = `{ classes: [ { id, name, category, locked, style } ], categories: [ { id, name } ] }`. Lock and category live on the class (Bricks splits them into extra options).
2. **The option is a REST site setting**, edited in the editor as the core `root/site` entity. An edit is an editor undo step, and the page's **Save** lists "Global classes" in WordPress's own save panel, the same as Bricks saving classes with the page. The Global Styles window's Save also saves them, and its Cancel puts them back.
3. **Blocks keep ids**, as Bricks does.
4. **A class's style has the shape of our style layer**: `base`, `tablet`, `mobile`, `css`, `states` (hover, focus …). The panel edits a class with the **same controls**: while a class chip is active, `L = G.layer( class )` and `Lset = G.writer( class )` replace the block (panel.js), and states stack on top of that.
5. **A class writes only what it sets.** The table writes defaults for `display`, `flex-direction` and `flex-wrap` when empty; a class drops those unless it sets them. A flex or grid value without a display is still written (the block itself is flex or grid).
6. **Cascade:** class rules print first, as `.name` (0-1-0); a block's own rule is `.snn-s-x.snn-s-x` (0-2-0), so **the block's own values win** (Bricks: ID beats class). A block that carries classes moves the declarations it only has **from its defaults** (Section: `display:flex; flex-direction:column; flex-wrap:nowrap`) into `:where(.snn-s-x)` (0-0-0), so a class *can* change them. Blocks without classes are unchanged (all old tests pass).
7. **Locked** classes show in the panel but the Style pane is inert, with a hint.
8. **Delete** removes the class from blocks on the open page; other pages keep the id, which prints nothing.

## 3. Built 7 Dec 2026 (second pass)

- **Trash**: Delete moves a class to `trash` in the same option (id, name, category, styles, date, user). Blocks keep the id on every page, including the open one; it prints nothing while the class is in the trash, and Restore brings it back everywhere under the same id (name gets `-2` if taken). **Delete forever** / **Empty trash** drop it and strip the id from the open page only. Cap 200.
- **Change log**: written by the server on save (`SNN_Global_Classes::log_changes()`, from the `pre_update_option` guard) by comparing the old and new store, so the editor cannot skip or fake it. Actions: created, renamed (old → new), styles (changed keys), locked/unlocked, category, trashed, restored, deleted. Last 200, with user and time. Class Manager → Log view.
- **Copy / paste / reset styles** for classes, on the same clipboard as a block's Copy styles / Paste styles (`snn.styleClipboard` from block-clipboard.js), so styles go block ↔ class either way. Paste merges (pasted values win). Locked classes are skipped.
- **Move block styles to class**: ⇥ on a class chip in the block panel (shown when the block set style values itself). Moves only values that differ from the block type's defaults; class states (`class:is-open`) stay on the block. The block gets the class if it did not have it. Two undo steps (class + block are separate stores).

## 4. Not built yet (later)

- **Class order** setting (load order = manager order; we print in page encounter order). Drag to reorder in the manager.
- **Selectors inside a class** (`.card h2` as a sub-style with controls); today that is custom CSS with `%root%`.
- **MCP / AI abilities**: `snn/global-classes` read and write for agents, and the HTML → blocks converter mapping CSS classes to global classes.
- **Utility classes generated from variables** (Bricks 2.4 "utility classes" from scales): waits for the unified variables decision.
- A class picker inside the **Site Editor** canvas (works through the same store; not tested there yet).
