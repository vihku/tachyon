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

1. Push a tag `v<upstream version>-vihku.<n>`. GitHub Actions
   (`.github/workflows/docker.yml`) builds and smoke-tests the image as CI. It also
   pushes `ghcr.io/vihku/tachyon:<tag>`, but that package is private and the
   server does not use it.

       git tag v4.8.0-vihku.2 && git push origin v4.8.0-vihku.2

2. On the server (`ssh vihku`) build the image from this public repo (about 6 min,
   no registry login needed):

       nice -n 15 docker build -t vihku-tachyon:v4.8.0-vihku.2 \
         -f .docker/release/Dockerfile "https://github.com/vihku/tachyon.git#v4.8.0-vihku.2"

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
