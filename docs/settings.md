# All settings in one form

`includes/features/settings/`. Built 25 Dec 2026. Every page of SNN Settings is an **area**: one array, read without keys and passwords, written through the cleaning of its own page. MCP, the history, export and import all use it.

- `settings.php` the registry: load, plan (what would change, with warnings), store, words for a change, export, import
- `areas.php` the areas, one for each page whose feature is on
- `transfer.php`, `start.js`, `start.css` the start page: groups, search, state of each page, export and import, features on and off
- `includes/ai/native/settings.php` the two MCP tools

## Rules for everything that is not the page itself

1. **Keys and passwords** are never shown, never in the history, never in a file, never taken from an assistant. Only "saved or not".
2. **A saved key never goes to another server.** Another mail server, AI address or protected address through a restore or a file drops the password. An assistant cannot change these addresses at all (`locked`).
3. **PHP never starts by itself.** New or changed PHP snippets come switched off; a person switches them on under Code Snippets, where they are tested.
4. A mistake saves nothing and is named. A risk is a warning and needs a yes.

## MCP

`snn/get-settings` (list of areas, or one area; `find` for redirects, snippets, roles) and `snn/save-settings` (`area`, `settings`, `dry_run`, `accept_warnings`). Objects are merged, lists replaced, `null` removes a row. The answer has `undo_version` for `snn/restore-settings` with the same `area`. The group **Settings** on the MCP page decides; writing is off until it is switched on. Not reachable: the MCP switches and tokens, features on and off (read only).

## Export and import

One JSON file (`format: snn-settings`). What the file has replaces the setting here; redirects, snippets, roles, post types, cookie services and AI presets that are only here stay (a new list of rows needs an `import` callback for that). From another website, pictures, pages and folders are left out (`local`); snippets are matched by title; roles limited to certain pages are left out. Global styles have an export of their own.

## A new settings page

Add an area in `areas.php` with `SNN_Settings::add()` (the keys are described there), its search words in `SNN_Settings_Start::finds()` and its group in `groups()`. History button, MCP, export and import then work by themselves.

Values of older versions that today's checks would refuse stay as they are when something else is changed: a `clean` compares with `SNN_Settings::load()`.

Tests, scratch site with WooCommerce only: `tests/settings-test.php`; all: `.build/settings/run.sh <x-temp> <shots dir>` as a job, alone. Second look: `.build/settings/review.sh` (older data, imports, junk) and `off.sh` (every feature switched off).
