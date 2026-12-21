# Components

Reusable, custom-designed parts that clients can change only through the inputs you give them. This replaces
WordPress's role-based content-only mode (owner decision, 20 Dec 2026). Built 21 Dec 2026.

Code: `includes/block/features/components.php` (model, render, REST, lifecycle), `includes/block/editor/components.js` and
`components.css` (editor), `includes/ai/abilities/components.php` (AI abilities). Tests: `includes/block/tests/components-test.php`,
`components-nested-test.php` and `components-lifecycle-test.php` (PHP, run on the dev database); browser checks on the dev
server: `.build/shots/components-verify.js`, `components-nested-verify.js` and `components-trash-verify.js`.

## Words

| Word | What it is |
| --- | --- |
| Master | A post of the type `snn_component` (wp-admin › Components). Its content is ordinary SNN blocks. Only users with `edit_theme_options` (Admins) can open it; filter `snn_component_master_cap` to change that. |
| Property | One input the client gets: `{ id, label, group, desc, type, bindings }`, kept in the meta `_snn_component_props` (JSON). |
| Binding | `{ node, path }`: which block (its `snnNodeId`) and which attribute path the property writes. One property can have many bindings. |
| Instance | The block `snn/component` on a page: `{ componentId, props }`. A prop it does not set keeps the master's value. |
| Slot | The block `snn/component-slot { name, label, allowedBlocks }`. In a master: an area the client may fill (its blocks are the default content). In an instance: that area's content. |

## Paths

Any attribute of a block can be bound, so every control of every block (and every future block) works from day one:

- An attribute: `content`, `text`, `color`, `paddingTop`, `globalClasses`, `conditions`, `customCss` …
- A view's value: `responsive.<view>.<key>` (`responsive.tablet.gap`, also the views a site adds)
- A state's value: `states.<state>.base.<key>`, `states.<state>.<view>.<key>`, `states.<state>.css`
- A bundle (one input for several attributes): `@image`, `@link`, `@padding`, `@margin`, `@radius` (also inside a
  view: `responsive.mobile.@padding`) and `@visible` (false drops the block from the HTML, with no CSS either).
- A property of a nested instance: `props.<innerPropId>`. A master can hold an instance of another master; its property
  can then set that instance's property (for example a card's title sets the heading inside it). With no value of its own,
  the nested property shows the nested master's own content. A variant's choice never reaches into a nested instance.

Every value an instance writes still goes through `SNN_Blocks::clean()`, so a client can never write what the block's
own panel could not (no event handlers, no style breakout, no script).

## Variants

A property of type `variant` has choices: `{ value, label, classes: [global class ids], sets: [ { node, path, value } ] }`.
A choice adds its global classes to the bound blocks and writes its values. `default` applies when the instance picks
none. A value the instance sets itself wins over the choice's.

## In the editor

- Master: the Component properties panel (Component tab) lists, groups, orders, edits and deletes properties. ⛓ on the
  right end of every row label binds that setting, in the view and state being edited; a bound row's label is purple.
  Bind property on the block toolbar opens a picker of every attribute, with view and state. Add variant makes a
  variant on the selected block. A duplicated block gets a new node ID.
- Instance: the server draws the master with the instance's values (live, about half a second), and the slots are
  edited in place. The inspector shows each property with a native field (colour swatch and variables, units, selects,
  switches, link group, image picker, four sides), Reset per property. Admins also get Edit master (with Back to the
  page) and Detach (plain blocks with the values baked in).
- Create component (block menu, admins): the selected blocks become a new master; an instance takes their place.
- A nested instance inside a master is a binding target: its Bind property picker lists "Properties of <component>" (the
  nested master's value properties), and the bound row names the nested component and its property. Add variant is off
  for an instance.
- Moving a used master to the trash (the list's row and bulk actions, or the block editor's Move to trash) asks first,
  with the number of pages that use it. Used on counts every page and master with an instance, nested ones included.
- Users without the master capability (Editors) see only the instance's properties and slots; the master editor, its
  REST route and Detach are refused.

## Rendering notes

- No wrapper: an instance prints the master's blocks only, and a slot prints its content only, so layout is the same
  as if the blocks were on the page.
- A component used several times on a page numbers its IDs (`card`, `card-2`, `card-3`).
- A component inside itself (directly or A → B → A) renders once and stops; depth is limited to 10.
- Query loops and dynamic data work inside and around components; a prop value may hold a dynamic tag.
- A draft master renders only for users who can edit it.
- A used master that leaves publish (trash, draft, private, pending) shows nothing on the pages that use it, and the
  editor who did it sees one notice on the next admin page. Restoring it tells nobody.
- Saving, unpublishing or deleting a master purges the pages that use it, through nested masters too: WordPress's object
  cache, WP Rocket, W3 Total Cache, WP Super Cache and LiteSpeed when they are active, and the action
  `snn_component_pages_changed( $master_id, $page_ids )` for any other cache. No page-cache plugin is active on the dev
  site, so the plugin paths are tested by stand-ins only.

## AI abilities

`snn/list-components`, `snn/create-component` (Admins; content markup or an HTML design, props), `snn/insert-component`
(props and slot content, at the end or the start of a post).
