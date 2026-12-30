# Pastes for Nextcloud

A pastebin inside Nextcloud. Each paste is private, limited to specific users and groups, protected by a password, or
public. Optional expiration and burn after reading; syntax highlighting, rendered Markdown and a raw view.

- Build the frontend: `./build.sh` (Node 22 container)
- Deploy to the running Nextcloud container: `./deploy.sh` (bumps the patch version; commit the bump)
- Tests: `docker run --rm -u $(id -u):$(id -g) -v $PWD:/app -w /app composer:2 vendor/bin/phpunit tests/Unit`
- Release archive for the App Store: `./release.sh` (signs it when the key and certificate are in `~/.nextcloud/certificates`)
- Shorter links: `occ config:app:set pastes link_base --value=https://pastes.example.org`. That host has to forward
  `/s/<token>` and `/raw/<token>` to `/apps/pastes/s/<token>` and `/apps/pastes/raw/<token>`.

`PasteService::authorize()` is the only access check; every way to read a paste goes through it. Pastes are stored
unencrypted, so a server admin can read them, password or not.

Requires Nextcloud 35. License: AGPL-3.0-or-later.
