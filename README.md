<!-- Keep these links in step with src/supportLinks.js. -->
**Support the Project:**

[![Support on Patreon](https://img.shields.io/badge/Support-Patreon-orange.svg)](https://www.patreon.com/cw/MugatuCreations)
[![Buy Me a Coffee](https://img.shields.io/badge/Buy%20Me%20a%20Coffee-mugatucreations-FFDD00.svg?logo=buy-me-a-coffee&logoColor=black)](https://buymeacoffee.com/mugatucreations)
[![PayPal](https://img.shields.io/badge/PayPal-@mccarjac-00457C.svg?logo=paypal)](https://paypal.me/mccarjac)
[![Venmo](https://img.shields.io/badge/Venmo-@mccarjac-3D95CE.svg?logo=venmo)](https://venmo.com/mccarjac)
[![Cash App](https://img.shields.io/badge/Cash%20App-$mccarjac-00C244.svg?logo=cash-app)](https://cash.app/$mccarjac)

# Pastes for Nextcloud

![A Python paste with syntax highlighting](screenshots/paste.png)

Share text and code by link from Nextcloud 35.

- Four visibility levels: private (only you), specific users and groups, password-protected, or public to anyone with the link. There is no public list of pastes.
- Every paste has an unguessable link, which stays the same when you edit the paste or change who can open it.
- Expiration: 1 hour, 1 day, 1 week, 1 month or never.
- Burn after reading: the paste is deleted once someone other than its owner opens it. Readers have to click "Reveal" first, so link previews in chat apps don't use it up.
- Syntax highlighting, with the language detected or chosen. Markdown pastes can be shown rendered or as source.
- Copy, download and raw view. Public pastes have a plain-text address, `/raw/<token>`, that works with `curl`.
- Sharing: only the owner can edit or delete a paste. Pastes shared with you or your groups are listed under "Shared with me".
- Wrong passwords and guessed links count towards Nextcloud's brute-force protection.

Pastes are up to 1 MB of text. They are stored unencrypted in the Nextcloud database, so a server admin can read them, password or not.

## Layout

- `lib/Service/PasteService.php`: access rules, passwords, expiration and burning. `authorize()` is the only access check, and every way to read a paste goes through it. Tested by `tests/Unit/PasteServiceTest.php`.
- `lib/Controller/ApiController.php`: OCS API under `/ocs/v2.php/apps/pastes/api/v1`.
- `lib/Controller/PageController.php`: the app page, the shared-link page (`/s/<token>`) and the raw view (`/raw/<token>`).
- `lib/BackgroundJob/ExpireJob.php`: deletes expired pastes every hour. Reads already refuse them before that.
- `lib/Listener/CleanupListener.php`: removes a deleted user's pastes, and shares with deleted users and groups.
- `src/`: Vue 3 + `@nextcloud/vue` 9 frontend (`main.js` for the app, `public.js` for the shared-link page).

## Shorter links

Links can use a shorter address than the Nextcloud one:

```sh
occ config:app:set pastes link_base --value=https://pastes.example.org
```

That host has to redirect `/s/<token>` and `/raw/<token>` to `/apps/pastes/s/<token>` and `/apps/pastes/raw/<token>` on the Nextcloud host.

## Build and deploy

```sh
./build.sh    # frontend, in a node:22 container
docker run --rm -u $(id -u):$(id -g) -v $PWD:/app -w /app composer:2 sh -c 'composer install -q && vendor/bin/phpunit tests/Unit'
./deploy.sh   # copies into the nextcloud container's custom_apps, reloads Apache (opcache), enables/upgrades
```

`deploy.sh` bumps the patch version on every run, so browsers load the new scripts and new migrations run. Commit the bump.

## Releasing to the Nextcloud App Store

The signing key and certificate live outside the repo, in `~/.nextcloud/certificates/pastes.{key,crt}` (override with `PASTES_CERT_DIR`). Never commit the key. The certificate comes from a pull request to [app-certificate-requests](https://github.com/nextcloud/app-certificate-requests).

Once, before the first release, register the app at https://apps.nextcloud.com/developer/apps/new?app_id=pastes. The form asks for a signature over the app ID:

```sh
echo -n "pastes" | openssl dgst -sha512 -sign ~/.nextcloud/certificates/pastes.key | openssl base64
```

For each release:

1. Set the version in `appinfo/info.xml`, `package.json` and `package-lock.json`, and add a matching `## x.y.z - date` section to `CHANGELOG.md`. `deploy.sh` bumps the version on every run, so check it before releasing. Commit to `main`.
2. Run `./release.sh`. It writes `build/pastes-<version>.tar.gz` and, when the signing key exists, its `.sig`. When the certificate exists, it also adds `appinfo/signature.json` (Nextcloud's code-integrity check) to the archive.
3. Create a GitHub release tagged `v<version>` and attach the `.tar.gz`. GitHub's automatic source archives don't have the layout the store needs.
4. Submit the attached archive's download URL and the contents of the `.sig` file at https://apps.nextcloud.com/developer/apps/releases/new.

Don't rebuild or replace the archive after signing it: the signature only matches that exact file.

## Licence

AGPL-3.0-or-later. See [COPYING](COPYING).
