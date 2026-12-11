# Releasing the KlyzioPay PHP SDK

- Repository: https://github.com/webarttechnology/klyziopay-php
- **Staging** (rehearsal): a `vX.Y.Z-rc.N` tag on GitHub, installed **straight from the repository** (no Packagist)
- **Production**: [`klyziopay/klyziopay-php`](https://packagist.org/packages/klyziopay/klyziopay-php) on Packagist, versions `vX.Y.Z`, submitted from the **production Packagist account**

Packagist doesn't take uploads and has no test site. It reads the GitHub repository and turns every `vX.Y.Z` tag into a
version, so `composer.json` has no `version` field (do not add one). Composer can also install directly from a Git
repository, which is the staging step.

## Before both stages
PHP 8.2 or newer and Composer on the release machine (`php -v`, `composer -V`), then:
```bash
composer validate --strict
php tests/run.php                  # or: composer test
```

## Stage 1: staging (GitHub tag, no Packagist)

1. Commit and push to `main`.
2. Tag the rc and push it: `git tag -a v0.1.0-rc.1 -m "rc 1" && git push origin v0.1.0-rc.1`
3. Test it in an empty folder with this `composer.json`:
   ```json
   {
       "repositories": [
           { "type": "vcs", "url": "https://github.com/webarttechnology/klyziopay-php" }
       ],
       "require": { "klyziopay/klyziopay-php": "0.1.0-rc.1" }
   }
   ```
   ```bash
   composer install
   php -r "require 'vendor/autoload.php'; var_dump(class_exists('KlyzioPay\\KlyzioPay'));"   # bool(true)
   ```
   While the repository is private, Composer asks for a GitHub token (create one at https://github.com/settings/tokens with read access to the repository).
4. Create a test payment with a `kp_test_sk_…` key and the staging API address as `base_url`.
5. Each fix: commit, push, tag the next rc (`v0.1.0-rc.2`, …).

## Stage 2: production (Packagist)

### One-time setup
1. Make the GitHub repository **public**. Packagist can only read public repositories.
2. Packagist account for production: at https://packagist.org/login/ choose "Login with GitHub", using the company GitHub account that has admin rights on `webarttechnology/klyziopay-php`, so Packagist can add its update hook.

### Publish the production version
1. Set the release date in `CHANGELOG.md`, commit and push to `main`.
2. Tag: `git tag -a v0.1.0 -m "klyziopay-php 0.1.0" && git push origin v0.1.0`
3. Submit: on https://packagist.org/packages/submit, paste `https://github.com/webarttechnology/klyziopay-php`, choose Check, then Submit. The name comes from `composer.json`: `klyziopay/klyziopay-php`; the first package submitted under the vendor `klyziopay` claims it.
4. On the package page, check the GitHub hook is active (no "not auto-updated" warning). Without it Packagist re-reads the repository about once a week.
5. Check, in an empty folder: `composer require klyziopay/klyziopay-php:0.1.0`, then the `class_exists` test above.

The rc tags also show on Packagist as pre-release versions. Composer never installs them unless asked for explicitly.

## Later releases
1. Update `VERSION` in `src/KlyzioPay.php`, the version line in `README.md` and the CHANGELOG. Validate and test, commit and push.
2. Staging: tag `vX.Y.Z-rc.1`, install from GitHub as above, test.
3. Production: push `main` **before** the tag, then `git tag -a vX.Y.Z -m "…" && git push origin vX.Y.Z`. Packagist picks it up through the hook.

If a release is wrong, release a new version. Deleting a tag removes the version from Packagist, but anyone who already installed it keeps it.
