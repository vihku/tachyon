# pisuhand-login

The webmail at epost.pisuhand.ee has no login of its own: the pisuhand.ee portal login
decides who you are, and this plugin opens that person's mailboxes.

- The portal (Caddy on pisuhand) forwards the signed-in person in `X-Pisuhand-User`
  and the shared secret in `X-Pisuhand-Proxy`. Without the right secret nothing happens.
- `?PisuhandLogin` logs in to the person's mailboxes from `mailboxes.json`: the first one
  is the main account, the rest become additional accounts (the account menu switches
  between them). Mailbox passwords come from `passwords.json` and never reach the browser.
- Every account restored from a session passes `filter.account`. Another person in the same
  browser, a missing secret, or a mailbox taken away ends the session, and the page logs in
  again for whoever is there.
- `js/auto-login.js` sends the login view to `?PisuhandLogin` (one retry per 30 s).

Settings: `PISUHAND_DATA_DIR` (default `/var/lib/tachyon/pisuhand`; files, since php-fpm
clears the environment) holds

- `proxy-secret` — the portal's `X-Pisuhand-Proxy` value (root, mode 640, group = the web user).
- `mailboxes.json` — `{"users": {"<person>": ["main@x", "other@y"]}}`, written by pisuhand's
  `tools/access.py apply`. A person's first mailbox must be their own (Tachyon keeps the
  additional-account list under the main account); access.py checks this.
- `passwords.json` — `{"<mailbox>": "<password>"}`, written by vihku's
  `deploy/mail/webmail-passwords` (root, mode 640, group = the web user).

Install: copy this folder to `<data>/_data_/_default_/plugins/pisuhand-login/`, and in
`application.ini` set `[plugins] enable = On` and `enabled_list = "pisuhand-login"`.
Test: `php test/pisuhand-login.php`.
