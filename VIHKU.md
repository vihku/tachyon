# vihku fork of Tachyon

This is the webmail at https://epost.vihku.ee, a fork of
[kimusan/Tachyon](https://github.com/kimusan/Tachyon) (itself a SnappyMail fork),
licensed AGPLv3. Our changes live on the `vihku` branch, which is the default branch.
This public repository is where users of epost.vihku.ee get the modified source the
AGPL requires.

## Our changes

- **Scheduled send** (`v4.8.0-vihku.2`): "Send later…" in the compose menu picks a time
  up to 30 days ahead. The message goes to the SMTP server at once with RFC 4865
  `HOLDUNTIL`, and Stalwart holds it in its queue until then (Stalwart's
  `MtaExtensions.futureRelease` is set to 30d for authenticated users). The Date header is
  the scheduled time. Once scheduled it cannot be cancelled from the webmail; an admin can
  delete it from Stalwart's queue. Test: `php test/smtp-future-release.php`.
- **Schedule send in a menu on the Send button** (`v4.8.0-vihku.3`): Send is a split button;
  its ▾ menu has Send and Schedule send.
- **Startup errors** (`v4.8.0-vihku.3`): if a script fails to load, the page fetches it
  once more past the browser cache and retries. If it still fails it shows a
  translated explanation (reload with Ctrl+Shift+R) with the technical reason below.
- **Version per release** (`v4.8.0-vihku.3`): see Release below.
- **Split Send button looks like one button** and a clearer schedule hint (`v4.8.0-vihku.4`).
- **Scheduled list with cancel** (`v4.8.0-vihku.5`): with `[labs] jmap_submission_url` set in
  `application.ini`, scheduled messages are submitted over JMAP (RFC 8621 EmailSubmission
  with `HOLDUNTIL`) using the user's own login. "Scheduled (n)" appears under the system
  folders while anything is pending; its popup lists them and cancels one, which moves its
  copy from Sent to Drafts. Without the setting, scheduling falls back to SMTP FUTURERELEASE
  with no list. Code: `tachyon_util/jmapsubmission.php`, `DoScheduledList`/`DoScheduledCancel`
  in `Actions/Messages.php`, `View/Popup/Scheduled.js`, `Stores/User/Scheduled.js`.
- **Scheduled list stops its timed refresh after a failed load** (`v4.8.0-vihku.6`), so a tab
  with an outdated password does not keep failing logins against the mail server.
- **pisuhand.ee portal top bar** (`v4.8.0-vihku.7`): when served under `*.pisuhand.ee`
  (`epost.pisuhand.ee`, behind the portal login, proxied to this server), the page loads the
  portal's top bar and app switcher from `/__pisuhand/bar.js` and shrinks itself by the bar's
  44px. Nothing changes on any other host. Code: the loader in `app/templates/Index.html`,
  the height rule in `dev/Styles/@Boot.css`.
- **Schedule picker opens on today + 30 min** (`v4.8.0-vihku.8`): buttons "In 30 min", "Tomorrow
  08:00" and Cancel (was "Send now instead"; the Monday button is gone).
- **pisuhand.ee login is the only login** (plugin `plugins/pisuhand-login`, 2026-12-07): the
  portal forwards the signed-in person; the plugin opens their mailboxes (vihku.ee and
  augustroosi.ee) as main + additional accounts, with no webmail login. Installed into the data
  folder, not the image. See the plugin's README. Test: `php test/pisuhand-login.php`.

## Branches and tags

- `vihku`: upstream release tag + our commits. Work here.
- `master`: untouched mirror of upstream; ignore it.
- Release tags: `v<upstream version>-vihku.<n>`, e.g. `v4.8.0-vihku.1`.

## Release

1. Set `"version"` in `package.json` to `<upstream version>.<n>` and tag
   `v<upstream version>-vihku.<n>`, e.g. version `4.8.0.4` with tag `v4.8.0-vihku.4`.
   The version is part of every static file URL (`/tachyon/v/<version>/...`), so a new
   one makes browsers fetch the new files. Reusing a version mixes a cached old
   `app.min.js` with the new page and the webmail fails to start. The GitHub build
   refuses a tag whose version does not match.

       git commit -am "Release 4.8.0.4" && git tag v4.8.0-vihku.4 && git push origin vihku v4.8.0-vihku.4

   GitHub Actions (`.github/workflows/docker.yml`) builds and smoke-tests the image as
   CI. It also pushes `ghcr.io/vihku/tachyon:<tag>`, but that package is private and the
   server does not use it.

2. On the server (`ssh vihku`) build the image from this public repo (about 6 min,
   no registry login needed):

       nice -n 15 docker build -t vihku-tachyon:v4.8.0-vihku.4 \
         -f .docker/release/Dockerfile "https://github.com/vihku/tachyon.git#v4.8.0-vihku.4"

3. In `/opt/tachyon/docker-compose.yml` set `image: vihku-tachyon:<tag>`
   (keep `pull_policy: never`) and run `docker compose up -d` in `/opt/tachyon`.
   Settings and user data live in `/opt/tachyon/data` and survive image changes.
   Roll back by setting the previous tag.

## Taking a new upstream release

    git fetch upstream --tags
    git merge v4.9.0          # resolve conflicts, keep our changes
    git push origin vihku
    git tag v4.9.0-vihku.1 && git push origin v4.9.0-vihku.1

## Local build (optional)

    docker build -f .docker/release/Dockerfile -t tachyon:dev .
