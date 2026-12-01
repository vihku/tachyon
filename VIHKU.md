# vihku fork of Tachyon

This is the webmail at https://epost.vihku.ee, a fork of
[kimusan/Tachyon](https://github.com/kimusan/Tachyon) (itself a SnappyMail fork),
licensed AGPLv3. Our changes live on the `vihku` branch, which is the default branch.
This public repository is where users of epost.vihku.ee get the modified source the
AGPL requires.

## Branches and tags

- `vihku`: upstream release tag + our commits. Work here.
- `master`: untouched mirror of upstream; ignore it.
- Release tags: `v<upstream version>-vihku.<n>`, e.g. `v4.8.0-vihku.1`.

## Release

Pushing a `v*` tag runs `.github/workflows/docker.yml`, which builds, smoke-tests
and pushes `ghcr.io/vihku/tachyon:<tag>` (amd64 only).

    git tag v4.8.0-vihku.2 && git push origin v4.8.0-vihku.2

Then on the server (`ssh vihku`), in `/opt/tachyon/docker-compose.yml` set
`image: ghcr.io/vihku/tachyon:<tag>` and run `docker compose up -d`.
Settings and user data live in `/opt/tachyon/data` and survive image changes.

## Taking a new upstream release

    git fetch upstream --tags
    git rebase --onto v4.9.0 v4.8.0 vihku    # or: git merge v4.9.0
    git push --force-with-lease origin vihku
    git tag v4.9.0-vihku.1 && git push origin v4.9.0-vihku.1

## Local build (optional)

    docker build -f .docker/release/Dockerfile -t tachyon:dev .
