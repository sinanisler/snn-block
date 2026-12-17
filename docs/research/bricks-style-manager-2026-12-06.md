# Bricks 2.4 Style Manager: UX study and our spec (6 Dec 2026)

Looked at live on relivio (Bricks 2.4.6, toolbar CSS3 icon, Ctrl + .). Nothing was saved there.

## What Bricks has

One modal, a left menu with nine numbered pages (keyboard 1–9): Theme styles, Classes, Variables, Colors, Typography, Spacing, Framework, Settings, Browser. Top right: hide canvas, full screen, save.

| Page | What it does | Worth copying |
|---|---|---|
| Theme styles | Named sets with conditions; collapsible groups (Conditions, Stylesheet, General, Colors, Links, Contextual spacing, Content, Typography, Popup, Elements); dots mark groups with values; settings search | **A live preview pane on the right with device buttons.** The change is seen while it is made |
| Classes | Categories (left, counts, new-category field), list (right), include / exclude search, sort, filter, bulk select, import / export, delete; add field at the bottom | Same two-column layout for classes and variables |
| Variables | Same layout: categories with counts, rows `--name = value`, add row at the bottom; a category can be tied to a scale ("COLORS" badge for the palette) | Categories, the inline add row, include / exclude search |
| Colors | Palettes (dropdown), rows: swatch, `var(--name)`, hex. Edit row: dark-mode value, light shades, dark shades, transparent shades (toggles), utility classes per property (background-color, color, border-color, outline-color, fill, stroke) | Shades and dark mode as toggles on one colour; a colour is a variable |
| Typography / Spacing | **Scale generator**: name; prefix (`text-`); scale type (T-shirt or numeric); baseline step (`m`); Minimum (mobile) base size + ratio; Maximum (desktop) base size + ratio; manual-values switch. Preview: each step with min / max px and sample text at both sizes. "Regenerate variables" writes the category; utility classes optional (`text-*`) | The whole flow. The preview with real sample text is the best part |

## Where SNN is today

Tabs: Global styles, Page styles, Block styles, Colours, Sizes, Typography (font library + heading sizes). Sizes are a flat list with a "Fluid" checkbox that hides its min / max. No categories, no shades, no classes, no generator, no preview, reload after save.

## Spec for SNN (in build order)

1. **Variables** (replaces Sizes): categories (`snn_global_styles.variables = [{category, name, value | fluid{min,max,minVp,maxVp}}]`), two-column layout, include / exclude search, inline add row. A fluid variable shows min, max and the viewports in the row, with the SNN-BRX clamp calculator inline (values in px, root 15px).
2. **Scale generator** (Typography and Spacing pages, one engine): prefix, T-shirt / numeric steps, baseline step, mobile base + ratio, desktop base + ratio, min / max viewport. Preview each step at both sizes with sample text (type) or bars (spacing). Generates or regenerates one variable category; a generated variable can still be edited (then it is marked manual).
3. **Colours**: categories (palettes), per colour: light / dark / transparent shades as toggles (generated variables `--brand-l-1…`, `--brand-d-1…`, `--brand-t-10…`), dark-mode value later.
4. **Global classes**: categories, list, the block Style tab edits a class (the same controls), class + block style shown together; lock.
5. **Panel**: left menu with numbered pages and keys 1–9, live canvas update without reload, preview at device widths, import / export JSON. Keep the modal for now; full screen toggle.

Theme-style conditions (per post type) stay later (P3).

## Dropped (owner, 17 Dec 2026): one unified place for variables

No longer planned. Variables and Colours stay on their own pages. The note below is history.

Bricks splits variables across three places (Variables, Colors, Typography / Spacing scales). The owner wants **all variables in one place** in SNN and has an idea for how; ask him before designing it. Until then the Variables page is extended, and colours stay on their own page.
