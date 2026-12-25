# Login protection

Part of the feature Security Settings (no switch of its own). Code: `includes/features/login/` and
`login-url-security.php`; the look of the login page is in Admin Design ([admin-design.md](admin-design.md)). Settings: option
`snn_security_options`, cleaned by `SNN_Login_Admin::sanitize()`.

- **Check against robots** (`captcha.php`): Cloudflare Turnstile or a simple question, on login, registration, lost
  password and comments, also in WooCommerce. `SNN_Login_Captcha::check()` is the one place that decides. Every login with
  a password is checked, whatever form it comes from; also XML-RPC. Application passwords stay free.
- **Nobody is locked out by wrong keys:** Turnstile refuses only after the two keys worked once (Test the keys, or any
  login); the pair is remembered in `snn_turnstile_ok`. If Cloudflare later refuses the secret key, the check pauses and
  the screen says so. If Cloudflare is down, logins go on (the limit still counts), comments and registrations wait.
- The simple question: signed, valid 12 hours, once. It stops simple robots only.
- **Limit** (`limit.php`): wrong passwords per address, option `snn_login_limit` (not autoloaded, deleted when the time is
  over). `client_ip()` believes headers only from Cloudflare's servers or a proxy on the own machine. IPv6 counts per /64.
  A new password through the email lifts the block.
- **Hidden login address:** refuses addresses in use; `admin-post.php` stays open for forms; `/login` does not lead there.
- **Redirect after login** (`redirect.php`, option `ls_login_redirect_url`, field on the Security page) holds only for people who did not open a link to a certain page.
- Emergency, in wp-config.php: `SNN_DISABLE_CAPTCHA`, `SNN_DISABLE_LOGIN_LIMIT`, `SNN_DISABLE_CUSTOM_LOGIN` (each `true`).
- Filters: `snn_client_ip`, `snn_captcha_on_login` (false for a login form of a plugin that has no widget).

Tests, only on a scratch site: `includes/features/login/tests/login-test.php` (real requests, Cloudflare's test keys) and
`.build/login/run.sh` (Chrome, Firefox, Safari's engine).

**The Security page** (`includes/features/security-page.php`). At the top what is open, checked at every visit: limit, robots check, user names, XML-RPC, file editing, https, shown PHP errors, a user called "admin", waiting updates. "Switch on what is recommended" ticks four switches; nothing is saved before Save. `snn_security_on( 'name' )` tells other files whether a switch is on. Every switch is a key of the option `snn_security_options`:

| Switch | File |
|---|---|
| Robots check, limit, hidden address | `login/` |
| Hide user names, close REST addresses | `disable-wp-json-if-not-logged-in.php` |
| Close XML-RPC | `disable-xmlrpc.php` (no methods left, no address in the page) |
| Block file editing | `disable-file-editing.php` |
| Security headers | `security-headers.php` (nosniff, SAMEORIGIN, referrer, camera and microphone off) |
| Skip new default themes, Gravatar, emoji script, feed links | one small file each |

Browser test of the page: `.build/logs/run.sh`.
