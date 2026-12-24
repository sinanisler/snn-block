# Activity Logs and Search Logs

Code: `includes/features/activity-logs.php` (one hook for each thing that happens), `logs/activity.php` (`SNN_Activity`: table, screen, export), `search-loggins.php` (`SNN_Searches`), `logs/assets/` (both screens). No IP address and no browser is stored in any log (owner, 24 Dec 2026).

## Activity

- Own table `<prefix>snn_activity`. Entries of the first version (posts) are moved once, without addresses, browsers and setting values, a thousand at a time when an administrator opens the admin area.
- `snn_log_user_activity( $action, $object, $object_id, $type )` writes an entry. The first line of `$object` is shown, the rest are the details. The same thing by the same person within ten minutes counts up (×6) instead of making a new line, so an attack on the login is one line.
- Kept for 90 days, at most 10,000 (both under Settings). `SNN_Activity::GOOD` are the kinds that are on until somebody chooses.
- `RED` and `YELLOW` mark what is serious. Keys and passwords in changed settings are replaced before they are written (`snn_hide_secrets()`).
- Export: what the filter shows, as CSV; a text that starts like a formula gets a `'` in front.

## Searches

- One term of the taxonomy `snn_search_count` for each word, small letters: `searches`, `months` (13), `last`, `found` (results of the last search). At most 1,000 words, the rarest go.
- Not counted: page 2, feeds, robots, people who can edit posts, and words with an address, a web address or a long number.
- "Send to a page" (option `snn_search_leads`): the word leads straight to a page of this website (302), in the visitor's language. Works also while counting is off.

Tests: `.build/four-faults/check.sh <x-temp>` (over HTTP), `.build/logs/run.sh <x-temp> <shots>` (browser, also the Security page).
