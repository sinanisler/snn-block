# SNN Redirects

A feature of its own (owner, 22 Dec 2026): works without SEO and has its own switch. Code:
`includes/features/redirects/`. Screen: **SNN Settings → Redirects**. Test: `tests/redirects-test.php`, also with
`SNN_NO_SEO=1` (SEO not loaded).

- `/old/*` takes everything below, `~pattern` is a regular expression; 301, 302, 307, 410. CSV import and export.
- A page that gets a new address redirects the old one (switch on the screen).
- Not found: counted per address with the page it probably meant. No IP address, no browser. At most 300 addresses.
- Settings: option `snn_redirects` (`auto`, `count`). Rules stay in the post type `snn_301_redirects`.
- Never use SEO classes here. The screen borrows only the stylesheet `seo/assets/admin.css`.
