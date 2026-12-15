# Publishing Element Flow (maintainer checklist)

For Aziz only. The package code is ready; tagging `v0.1.0` and submitting to
Packagist are manual steps on purpose, so nothing is published by accident.
Estimated total time: about 30–45 minutes, most of it the Windows test.

Order matters: **Windows test first, then tag, then Packagist.** Once
Packagist sees a version, that tag must never be moved or deleted.

## 1. Windows test in bio-vault (about 15 minutes)

Your home PC (PHP 8.2.12) is the one setup that has never run this package.
Install it into bio-vault straight from GitHub, exactly like a user would:

```powershell
cd D:\SAMRAT\PROJECTS\bio-vault
composer config repositories.element-flow '{\"type\": \"vcs\", \"url\": \"https://github.com/xSAMRATx/laravel-element-flow\", \"no-api\": true}'
composer require xsamratx/laravel-element-flow:dev-master --dev
php artisan view:clear
php artisan serve
```

Make sure bio-vault's `.env` has `APP_ENV=local` and `APP_DEBUG=true`,
otherwise the package stays switched off (by design).

Checklist:

- [ ] Open a bio-vault page, hold **Alt** and hover a button: cyan outline
      plus a readable hint appears.
- [ ] **Alt+click** a button that talks to Laravel (for example a save or
      generate button): a new tab opens with the full flow tree.
- [ ] On the trace page, **plain-click** a `file:line` link: VS Code opens
      that exact line. (Ctrl+click in the browser is *not* the way; plain
      click is.)
- [ ] Paths look clean on Windows: `vscode://file/D:/...` with a normal
      drive colon, no `%3A`.
- [ ] In the terminal: `php artisan element-flow:last` prints the trace,
      and **Ctrl+click** on a `file:line` there opens VS Code.
- [ ] `php artisan element-flow:list` shows the saved traces.
- [ ] Light / Dark / System switch on the trace page works and is
      remembered after reload.

If anything fails, stop here and fix it before tagging. If all good,
decide whether bio-vault keeps the package as a dev dependency. To remove
the test install completely:

```powershell
composer remove xsamratx/laravel-element-flow --dev
composer config --unset repositories.element-flow
```

Do not commit bio-vault's `composer.json` / `composer.lock` changes from
this test unless you actually want to keep the package there.

## 2. Final check, then tag v0.1.0 (about 5 minutes)

```bash
git clone https://github.com/xSAMRATx/laravel-element-flow
cd laravel-element-flow
composer install
vendor/bin/phpunit        # expect: OK (29 tests)
```

`CHANGELOG.md` already lists everything under **v0.1.0 (first release)**;
there is no separate Unreleased section to move for this first tag.

Then tag and push the tag:

```bash
git pull
git tag -a v0.1.0 -m "Element Flow v0.1.0: Alt+click flow tracer for Laravel"
git push origin v0.1.0
```

Optional but nice: on GitHub, **Releases → Draft a new release**, pick tag
`v0.1.0`, title `v0.1.0`, and paste the v0.1.0 section from `CHANGELOG.md`
as the notes.

## 3. Submit to Packagist (about 10 minutes)

1. Go to <https://packagist.org> and log in with GitHub (or register).
2. Click **Submit** and paste the repository URL:
   `https://github.com/xSAMRATx/laravel-element-flow`
3. Packagist reads `composer.json`; confirm the package name is
   `xsamratx/laravel-element-flow`, then submit.
4. Turn on auto-update so future tags appear by themselves:
   - If you logged in with GitHub, Packagist usually sets this up for you;
     check the package page for the GitHub hook status.
   - Manual way: on Packagist, open your profile to find your API token.
     In the GitHub repo go to **Settings → Webhooks → Add webhook** with
     payload URL `https://packagist.org/api/github?username=YOUR_PACKAGIST_USERNAME`,
     content type `application/json`, secret = your Packagist API token,
     and only the **push** event.
   - No webhook? The package page on Packagist has an **Update** button;
     click it after every new tag.

## 4. Verify like a real user (about 10 minutes)

In a fresh Laravel app (or a throwaway copy), with **no** `repositories`
entry for element-flow:

```bash
composer require xsamratx/laravel-element-flow --dev
php artisan view:clear
php artisan serve
```

- [ ] Composer resolves `v0.1.0` from Packagist.
- [ ] Alt+click a button and the trace tab opens.
- [ ] Plain-click a `file:line` link and your editor opens that line.

After that, two small tidy-ups (ask bro, or do them yourself):

- README install section: make Packagist Option A and GitHub Option B.
- GitHub repo homepage: set it to
  `https://packagist.org/packages/xsamratx/laravel-element-flow`.
- Your own projects: replace the GitHub install with the Packagist one
  (`composer config --unset repositories.element-flow`, then
  `composer require xsamratx/laravel-element-flow:^0.1 --dev`).

## 5. Future releases

- Fixes only: bump the patch number (`v0.1.1`).
- New features: bump the minor number (`v0.2.0`). While the version starts
  with `0.`, a breaking change also bumps the minor number and must be
  called out clearly in the changelog.
- Before tagging, move the changelog bullets under a new version heading,
  run the tests, tag, push the tag. Never move or delete a published tag;
  ship a new version instead.
- **Parked on purpose:** Laravel 13 / PHP 8.5 support. Do not widen the
  `composer.json` constraints until it is actually tested, and keep
  PHP 8.2 / Laravel 11–12 working for the home PC.
