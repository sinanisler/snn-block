# Cookie banner

Settings page: `includes/features/cookie-banner.php` (option `snn_cookie_settings_options`). Website: `includes/features/cookie/front.php` and `consent.js`. The Bricks child theme has the same three files.

## Rules

- **Nothing in the HTML depends on the visitor's choice**, so a page cache can keep the page for everybody. The banner is always printed, hidden; `consent.js` shows it.
- **Off until yes.** Listed scripts, frames, style sheets and pictures are switched off on the server (`SNN_Cookie_Consent::switch_off()`, output buffer): a script becomes `text/plain`, a frame loses its `src`, a style sheet its `href`, a picture its `src` and `srcset` (also those of lazy loading), a preload or preconnect its `href`. The addresses wait in `data-snn-…`. Listing `fonts.googleapis.com` also covers `fonts.gstatic.com`. The browser asks the outside server for nothing, also without JavaScript. What other scripts add later is held back in the browser (`guard()`), also `new Image().src = …`.
- **A choice belongs to a service, not to a place in the list.** Key: `md5( kind | code or address )`, 10 characters. Moving and renaming change nothing; a new service, new code or another kind is asked about again, the other answers stay.
- **Kinds:** necessary (always runs), functional, statistics, marketing. Older entries get a guess (`kind()`), shown in the settings.
- **Google consent mode:** `default denied` first in the head, then an `update`: statistics is `analytics_storage`, marketing is the three ad values. Clarity gets the same two. With no service listed the banner offers just the two kinds.
- **Taking a yes back** reloads the page (what runs cannot be stopped) and removes the cookies of well-known services.

- **WP Consent API:** with that plugin active, `wp_get_consent_type` is `optin` and `api()` passes the answer on: functional (always yes), preferences (our Functional), statistics, statistics-anonymous, marketing. Before an answer other plugins hear no.
- **WooCommerce is never touched** (owner, 24 Dec 2026): its cookies count as necessary, order source (`sbjs_…`) included. With the Consent API active WooCommerce would follow the marketing answer, so `leave_woocommerce()` keeps it working as without that plugin.
- **High contrast** (`forced-colors`): switches and buttons are drawn with borders and system colours.

## Stored

Cookie `snn_consent`: `{v, t (time), c: {key: 1|0}}`, one year. The two cookies of the old banner are removed; an old "Deny" is respected, an old "yes" is asked again because it was stored by position.

## For other code

- Class `snn-cookie-change` on a link or button opens the banner.
- `snnConsent.allows('statistics')`, `snnConsent.open()`, event `snn:consent` on the document (`detail`: functional, statistics, marketing).

## Limits

- Only what is listed is switched off. The scanner reads the HTML of one page; an address can also be added by hand.
- An `@import` inside a `<style>`, a background picture in CSS and a picture that a script writes with `innerHTML` are not held back.
- A script that writes another one with `document.write()` or loads an image as a tracker is only covered when that first script is listed itself.
- Inline code that sits in the page (not under Services) is not blocked. Put it under Services.

Tests: `cookie/tests/cookie-test.php` (server part), `.build/cookies/run.sh <x-temp> <shots>` (scratch site only, Chrome, Firefox and Safari's engine; install WooCommerce and WP Consent API there to test those parts too).
