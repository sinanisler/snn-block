# Admin Design

SNN Settings → Admin Design: name, logo and colours of the admin area, the menu, the top bar, the login page and the
dashboard. Code: `includes/features/admin-design/`. One option, `snn_admin_design`, cleaned by `SNN_Admin_Design::clean()`.
What is not set stays exactly as WordPress makes it: without a setting, no style and no filter changes anything.

| File | What |
|---|---|
| `admin-design.php` | the option, cleaning, taking over the older settings once |
| `menu.php` | order, names, icons, links, dividers, sizes, hide and close |
| `look.php`, `bar-tools.php` | colours, logo above the menu, footer, titles; top bar; admin area by role |
| `login.php` | the look of the login page. Its protection and the redirect are in [login.md](login.md) |
| `dashboard.php` | welcome, large buttons, own content, boxes |
| `admin.php`, `assets/` | the screen and its route `snn/v1/admin-design` (administrators only) |

**Menu.** Keys: a main entry is its slug, a submenu entry `parent>slug`, an own link `link-…`, a divider `div-…`.

- The menu is rebuilt in the filter `parent_file`, never in `admin_menu`: WordPress decides by the first place of an entry
  whether its page may be opened. Moved earlier, the page answers "not found".
- An entry that is not in the saved order (a new plugin) is put beside its old neighbour and marked "new" on the screen.
- **Hide** only tidies up. **Close the page too** also refuses the page (403), with the list and the editor of that post
  type. It is no replacement for rights: the REST API and files follow the role (Role Manager).
- Several roles: something is hidden only when it is hidden for each of them.
- Administrators cannot hide this screen from themselves. Emergency: `wp-admin/?snn_design=off` shows the plain admin area
  for an hour, only to the administrator who opened it; `?snn_design=on` ends it.
- Width 160 to 320 px. All sizes hold on computers only; phones keep high entries.

**Colours.** Classic screens, components and the design tokens since WordPress 7.1 (`--wpds-…`). The editors write their
own colours into style attributes, therefore the `!important` in that one rule.

**Dashboard.** Boxes: all, none, or one by one (everybody, nobody, some roles). Plugins add boxes only on the dashboard
itself: they are remembered in `snn_dashboard_boxes`. Content with shortcodes is drawn by a small page of the website
(`/?snn_dashboard_content=1`, only for people who may see it) in a frame, so neither changes the look of the other.

**Editing** (`other-settings.php`, option `snn_other_settings`) has what is left of the former Dashboard Settings:
versions, "Create Revision", comments, pictures in lists.

Tests, only on a scratch site: `includes/features/admin-design/tests/design-test.php`, `.build/admin-design/run.sh`
(Chromium, Firefox, Safari's engine; needs WooCommerce), `.build/admin-design/repairs.php` (the nine faults of 25 Dec 2026).
