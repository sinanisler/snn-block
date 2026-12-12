# Controls UX backlog (8 Dec 2026)

The block panel compared with the Bricks builder (relivio site, Bricks 2.4.6). One row per item; update the status
when an item moves. Earlier Bricks notes: bricks-live-tour-2026-11-05.md, bricks-style-detail-2026-11-06.md,
bricks-style-manager-2026-12-06.md.

Order agreed with the owner: fixes 1, 2, 4 → readability 5–8 → navigation 3, 9, 10 → controls 12–15, 19 → research 17.
16 and 18 are skipped for now.

| # | Item | How Bricks does it | Proposal | Status |
|---|------|--------------------|----------|--------|
| 1 | Card two's background changed when the Style tab opened | – | – | **Not a bug** (8 Dec): it was `.card:hover`, the mouse was still over the card. |
| 2 | Warning "snn-controls-css was added to the iframe incorrectly" | own canvas | Canvas rules in their own file via enqueue_block_assets | **Done** 8 Dec: editor/canvas.css; controls.css has no canvas selectors any more. |
| 3 | Clicks pick the innermost block; no "select parent" | Structure tree always open, follows the selection | Parent button (↑) in the panel head; List View follows the selection | **Done** 12 Dec: ↑ before the block name selects the parent; hold, right-click or ↓ on it opens the parent chain (Section › Container › Div with #ids). Alt+↑ selects the parent from page or canvas (block-nav.js; at the top it does nothing). List View opens on a selection (≥782px, not while the inserter is open, not again after closing it by hand) and scrolls the row into view (checked on the 519-block Orbit page). |
| 4 | Toolbar "V" (types var() into text) looks like the fields' "V" | one shield icon, only on variable fields | Own glyph and label | **Done** 8 Dec: "{ }", "Insert variable as text". |
| 5 | No sign of set / inherited values; no reset | yellow dot on set fields, device icon for breakpoint values, dot on the breakpoint button, inherited values as grey placeholders | Copy all four + × reset on hover | **Done** 8 Dec: already had dot, view-inherited placeholders and Reset; added class values as grey placeholders with the class name beside the label (classValue in controls.js, __classes from panel.js), the Tablet/Mobile icon beside the dot, a dot on a view button that holds values. Box-model sides show the class value but no class name. |
| 6 | V and ⚡ on every field (≈60 pairs) | only the shield on number fields; ⚡ only on text / colour / link; units typed in the field | Drop ⚡ from CSS fields, one V inside the field, typed units | **Done** 8 Dec: ⚡ only on text, links, colours, images (TextField showDynamic; `no-dyn` class moves the tools). V and typed units were already there. |
| 7 | Margin / padding take 8 rows | same cross, three link toggles by the label | Keep the cross, add link modes (opposite, all, none) | **Done** 8 Dec: BoxModel link mode '' / 'opposite' / 'all', two buttons (⇅ and link). |
| 8 | Scroll snap twice; three overflow selects | one of each | Remove the duplicate; X/Y behind "more" | **Done** 8 Dec: not a duplicate (align vs type) — renamed Snap align / Snap type; Overflow X/Y behind "+ Overflow X / Y", shown by themselves when set (OverflowRows). |
| 9 | Unlabelled style icons; no search | vertical icon rail with tooltips; "Search settings" at the panel foot filters to the matching control | Tooltips now; settings search; consider a vertical rail | **Done** 11 Dec: rail tooltips were already there; "Search settings" sticky at the panel foot lists matching Style rows of all groups (label, CSS name, section, aliases such as bg, radius), real controls; rail click or Esc clears. Content settings are not searched. |
| 10 | Class bar: edit target unclear | ID field + chip; one dropdown with Element classes / Global classes; the active chip is the edit target | ID and "+ Class" on one row; "Editing: block / .card"; two-group dropdown | **Done** 11 Dec (Bricks model, re-checked 11 Dec): one selector box = edit target (#id default, or the active class as a pill); click opens picker (Element ID / Block classes / Global classes, create, "#name" renames the ID); × deselects; ⋯ menu: copy ID/class name, copy/paste/reset styles, move block styles to class, rename (also double-click). Chips in one wrapping row, nothing when no class. Panel accent turns violet while a class is active; the class hint line is gone (locked hint stays). ID rename refuses duplicates. Covers most of #15 (no shortcuts yet). Edge-case pass 11 Dec (temp page, saved, front end 1440/390): Copy styles now copies only values the block set (defaults like display:block no longer leak into a class; ⋮ menu too); picker Enter picks a matching class before Create. |
| 11 | Breakpoint not shown in the panel | toolbar highlight + tooltip, no panel tint; device icon on fields | Device icon and breakpoint dots (with 5) | **Done** with #5; no panel tint. |
| 20 | View switch takes a panel row on every block | toolbar | Move it to the top bar, left of the core preview button; keep the core button | **Done** 12 Dec: editor/view-toolbar.js (icon-only ViewSwitch with value dots, same setDeviceType so it syncs both ways with the core button); panel head shows only a one-line note on Tablet/Mobile (ViewNote, "← Desktop"). Hidden below 600px (core hides its device menu there too). Post + site editor checked. |
| 12 | Text Content tab nearly empty | text (⚡), tag, type, style, Link to, separator | Link and dynamic source in Content | open |
| 13 | Background is basic | attachment, layers, overlay, video, position | Attachment, overlay, focal point first | open |
| 14 | Typography gaps | text shadow, font variation settings, weights of the font | Add those three | open |
| 15 | Copy / paste styles hidden | Copy / Paste / Remove in Structure head and right-click | Buttons in the panel head + Ctrl+Shift+C/V | open |
| 16 | "Only set values" filter | none | skip (search covers it) | skipped |
| 17 | Hover and other states | next to the class chip (not tested) | Research pass first | open |
| 18 | Grid editing on the canvas | none | later | skipped |
| 19 | Arrow keys to step values | typed units yes; arrows not tested | ↑/↓, Shift ×10 | **Already built** (TextField onKeyDown, styleProps.step). |

Screenshots of the 8 Dec Bricks pass were taken in the session (builder start, heading Content, Style rail Layout and
Typography, class dropdown, Mobile mode, Search settings); not stored in the repo.
