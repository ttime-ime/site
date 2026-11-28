# T-Time site

A [Grav](https://getgrav.org) site (flat-file, PHP 8+). Everything of ours is under `user/`:

| Path | What |
|---|---|
| `user/pages/01.home/home.md` + `user/themes/ttime/templates/home.html.twig` | Front page: features (page) and the OS-aware download (template) |
| `user/themes/ttime/templates/linux.html.twig` | Linux install instructions (`/linux`; `user/pages/02.linux/linux.md` only sets the title) |
| `user/themes/ttime/` | Black-and-white theme; `images/` holds only the three OS icons |
| `user/plugins/github-latest/` | Twig function `latest_release()`: newest GitHub release, release candidates included |
| `user/config/` | Site, system and plugin configuration |

`system/`, `bin/` and `index.php` are stock Grav 2.2.35 (needs PHP 8.3 or newer). `vendor/` is not committed:
copy it from a Grav release or run `composer install`.

## Run locally

```sh
cd site && php -S localhost:8766 system/router.php
```

## Deployment (GitHub Pages)

Pages serves static files only, so CI renders the Grav site to HTML (`scripts/build-static.sh`
into `dist/`) and publishes that (`.github/workflows/pages.yml`). It runs on every push to
`main`, every three hours, and on demand; the newest release is baked in at build time.

One-time setup: Settings → Pages → Source: **GitHub Actions**. Without a `CNAME` file the site
is at `https://ttime-ime.github.io/site/` (links are rewritten to that prefix); to use a custom
domain, add its name as a `CNAME` file at the repo root and set it under Settings → Pages.

To rebuild as soon as a release is published, run `gh workflow run pages.yml --repo ttime-ime/site`
from the ttime release workflow, or use "Run workflow" in the Actions tab.

Local check: `composer install --no-dev && BASE=/site scripts/build-static.sh`.

## Notes

- The download buttons come from the GitHub API (cached for an hour in `cache/`; a stale
  copy is used if GitHub is unreachable). A platform with no matching file in the newest
  release shows "Not in this release yet". Asset patterns are in the plugin's `rules()`.
- To publish only final releases, set `include_prereleases: false` in
  `user/config/plugins/github-latest.yaml`.
- Grav 2 sandboxes Twig written inside page content, so anything that calls `latest_release()` lives in a theme template, not in a page.
- Never commit `user/accounts/` or `user/config/security.yaml`.
