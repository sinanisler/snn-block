# SNN Mail

How WordPress sends its mail, and what became of it. Built 23 Dec 2026. Code: `includes/features/mail/`. Screens:
**SNN Settings → SMTP Mail** (tabs SMTP Mail, Domain check, Custom Mail Template) and **SNN Settings → Mail Logs**, a page
of its own with the same tab bar (owner). Test: `tests/mail-test.php`, on a test site only: it empties the log.

## Parts

| File | Does |
|---|---|
| `mail.php` | Gives `wp_mail()` our mailer (filter `pre_wp_mail`), fills it (`phpmailer_init`) |
| `mailer.php` | `SNN_Mailer` (extends `WP_PHPMailer`), `SNN_Mail_Error` (temporary, network, partly) |
| `send.php` | `SNN_Mail_Send::deliver()`: main connection, backup, queue, log. The only place that decides |
| `api.php` | Microsoft 365, Amazon SES, Mailgun (finished mail); Brevo, SendGrid (its parts) |
| `providers.php` | All providers: fields, guide, server, SPF and DKIM names, hints for errors |
| `settings.php`, `crypt.php` | Option `snn_mail`, secrets encrypted; takes over the older options |
| `log.php`, `queue.php` | Table `{prefix}snn_mail_log`; retries by WP-Cron, sending again by hand |
| `alerts.php`, `domain.php`, `template.php` | Notice and webhook; DNS check; look of plain mails |
| `rest.php`, `admin.php`, `assets/` | Routes `snn/v1/mail`, `snn/v1/mail-log`; menu, tab bar; screens |

## Rules

- `wp_mail()` stays the only way in. Forms and WooCommerce need nothing.
- New SMTP provider: one entry in `providers.php`. New API: also a method of the same name in `api.php`.
- The log is on by default and keeps the last 100 mails (owner). A waiting mail is never removed by that limit.
- Retry after 1, 5 and 30 minutes, only when the provider was busy or not reachable. `wp_mail()` then returns true,
  because the mail is kept and will be sent; if it is lost in the end, the log and the notice say so.
- One of several recipients refused: no retry and no backup, the others would get the mail twice.
- A server that does not answer is left alone for five minutes, so not every visitor waits ten seconds.
- Secrets: encrypted with the salts of `wp-config.php`, never sent to the browser. Other salts: the screen asks for the
  key again, nothing is overwritten, WordPress sends by itself until then.
- Finished mails: links that log somebody in are not stored, so these mails cannot be sent again. Files are kept only
  while a mail waits or has failed (10 MB at most).
- The older "None" of the encryption used TLS when offered. It became "Automatic"; the new "None" means none.
- A mail with its own HTML frame (WooCommerce) never gets the template.
- Microsoft 365 signs in as an app (client credentials), company accounts only. Mails up to 3 MB with files.

- The status line on SMTP Mail comes from `SNN_Mail_Log::health()`: the newest mail that has a result.
- Every provider has `needs` (what the user must have at hand). No provider is recommended over another (owner).
- A mail another plugin or code took is "Result unknown" (status `unknown`).
- Domain check: the fifth entry of a row is the record to add, name and value, with copy buttons.
- Logo of the template: PNG, JPG or GIF only. "Send me this design" sends settings that are not saved yet.

## wp-config.php

`SNN_MAIL_SECRET`, `SNN_MAIL_SECRET_BACKUP`: the password or key of a connection. `SNN_MAIL_CRYPT_KEY`: an own key for
the encryption, for sites that change their salts.

## Filters

`snn_mail_api_url` (address of a request), `snn_mail_dns` (answers of DNS): used by the tests.
