# SNN Redirects

A feature of its own (owner, 22 Dec 2026): works without SEO and has its own switch. Code:
`includes/features/redirects/`. Screen: **SNN Settings → Redirects**, three tabs since 24 Dec 2026.

## Rules

- `/old/*` takes everything below, `~pattern` is a regular expression; 301, 302, 307, 410. CSV import (in parts of 100) and export.
- Addresses are compared in any case, also after the "?" (`SNN_Redirects::key()`).
- A page that gets a new address redirects the old one (switch on the screen).
- **Detours:** `chain()` says where a target leads when it is a redirect itself. Saving goes straight to the end; older detours are shown with "Remove detour". A redirect "for now" (302, 307) is never passed by.
- **Does the new address exist?** The screen asks the website itself with HEAD, four at a time. A missing target is pointed out before saving; "Save anyway" is possible. These checks are no visits (`is_check()`: HEAD, or a request from wp-admin, because Cloudflare turns HEAD into GET for files).
- `trace()` tells which rule answers an address ("Try an address").

## Not found

- Counted per address, people and robots apart (`hits`, `bots`; the name of the robot is not kept). No IP address, no browser. At most 300 addresses.
- Groups: links on the own website (with the page to edit), visitors from outside, robots and files.
- Each with the page it probably meant. Several at once: redirect, use the suggestions, ignore.
- An address leaves the list when a page is published there, a redirect is made, or the screen finds that it answers again.
- Weekly mail (off by default, `snn_redirects_weekly`): addresses people missed more than 10 times since the last mail.

## Stored

Option `snn_redirects` (`auto`, `count`, `mail`), `snn_redirects_ignored` (list of paths). Rules stay in the post type
`snn_301_redirects`, addresses not found in `snn_404_logs`.

- Never use SEO classes here. The screen borrows only the stylesheet `seo/assets/admin.css`.

Tests: `tests/redirects-test.php`, also with `SNN_NO_SEO=1` (SEO not loaded); `.build/redirects/run.sh <x-temp> <shots>` (scratch site only).
