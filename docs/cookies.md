# Cookie banner

SNN Settings → Cookie Settings. Loader: `includes/features/cookie-banner.php`; parts in `includes/features/cookie/`:

| File | What |
|---|---|
| `settings.php` | option `snn_cookie_settings_options` (shape 2), kinds, layouts, presets, cleaning, history |
| `services.php` | about 35 ready services with provider, purpose, cookies, country, policy; names servers and code |
| `scan.php` | what the browser found on the pages, weekly look, dashboard notice |
| `covers.php` | pictures of blocked videos, fetched by the server and kept in `uploads/snn-covers` |
| `look.php` | HTML, style and texts of the banner |
| `front.php`, `consent.js` | switching off, consent, preview |
| `count.php` | daily totals |
| `admin.php`, `assets/` | the settings page, route `snn/v1/cookies`, `[snn_cookie_list]` |

## Rules

- **Nothing in the HTML depends on the visitor's choice**, so a page cache can keep the page for everybody. The banner is always printed, hidden; `consent.js` shows it.
- **Off until yes.** Listed scripts, frames, style sheets and pictures are switched off on the server (`SNN_Cookie_Consent::switch_off()`, output buffer): a script becomes `text/plain`, a frame loses its `src`, a style sheet its `href`, a picture its `src` and `srcset` (also those of lazy loading), a preload or preconnect its `href`. The addresses wait in `data-snn-…`. The browser asks the outside server for nothing, also without JavaScript. What other scripts add later is held back in the browser (`guard()`), also `new Image().src = …`.
- **A choice belongs to a service, not to a place in the list.** Moving and renaming change nothing; a new service, new code or another kind is asked about again, the other answers stay.
- **Kinds:** necessary (always runs), functional, statistics, marketing. The visitor gets one switch a kind, with the services inside it. A dash on the switch: some of them.
- **A no is as easy as a yes:** both buttons look alike in every style. Nothing is ticked beforehand.
- **The first text names the services by itself** (`first_text()`), so it is right after a service was added. Own words replace it.
- **Imprint and privacy policy are never dimmed** and are found by themselves (WordPress's privacy page, a page called imprint/impressum).
- **Texts left empty come in the language of the page** (`de_DE.po`). Own words are translated under Translation → Site name and tagline.
- **Google consent mode:** `default denied` first in the head, then an `update`: statistics is `analytics_storage`, marketing is the three ad values. Clarity gets the same two. With no service listed the banner offers just the two kinds.
- **Taking a yes back** reloads the page (what runs cannot be stopped) and removes the cookies of well-known services.
- **WP Consent API:** with that plugin active, `wp_get_consent_type` is `optin` and `api()` passes the answer on. Before an answer other plugins hear no.
- **WooCommerce is never touched** (owner, 24 Dec 2026): its cookies count as necessary, order source (`sbjs_…`) included. With the Consent API active WooCommerce would follow the marketing answer, so `leave_woocommerce()` keeps it working as without that plugin.
- **High contrast** (`forced-colors`): switches and buttons are drawn with borders and system colours.

## Look

Ten presets (`SNN_Cookie_Settings::presets()`), five layouts: card, bar, floating bar, window, side panel. "Your website" takes colours and corners from Global styles; its accent is darkened until text on it has a contrast of 4.6. The page warns below 4.5. See-through styles are measured against the worst background, and are never thinner than 60 %.

## Scanner

"Check all pages" opens each page once in a hidden frame of the administrator's own browser, with every service allowed, and notes what comes from other servers. So it sees what scripts load later, which the server cannot. An ad blocker hides some. The weekly look reads ten pages on the server and knows only what stands in their HTML.

## Blocked videos

The cover shows the video's picture from the own server, one button "Play video" (once) and "Always allow". Pictures come from YouTube and Vimeo, fetched by the server in the background, never by the visitor.

## Stored

Cookie `snn_consent`: `{v, t (time), r (round), c: {key: 1|0}}`. A yes counts 12 months, a no 6 (Options). "Ask everybody again" raises the round. Old cookies: a "Deny" is respected, a "yes" of the first version is asked again because it was stored by position.

Option `snn_cookie_history`: the last 60 versions of the banner with date, in case an authority asks. Daily totals: three numbers a day, no visitor, 400 days.

## For other code

- Class `snn-cookie-change` on a link or button opens the banner.
- `{cookie_list}` in a Text block or `[snn_cookie_list]` prints all services for the privacy policy.
- `snnConsent.allows('statistics')`, `snnConsent.open()`, event `snn:consent` on the document (`detail`: functional, statistics, marketing).

## Limits

- Only what is listed is switched off.
- An `@import` inside a `<style>`, a background picture in CSS and a picture that a script writes with `innerHTML` are not held back.
- A script that writes another one with `document.write()` or loads an image as a tracker is only covered when that first script is listed itself.
- Inline code that sits in the page (not under Services) is not blocked. Put it under Services.
- The texts, storage times and providers of the ready services were written from general knowledge (24 Dec 2026), not compared one by one with the providers' pages, and are not legal advice: a lawyer looks at them once.

Tests: `cookie/tests/cookie-test.php` (server part); `.build/cookies/all.sh <x-temp> <shots>` (settings page and visitors; scratch site only, three browsers; with WooCommerce and WP Consent API). `looks.js` makes a picture of every style. German texts: `.build/cookies/german.py`.
