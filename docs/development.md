[← README](../README.md)

# Development

## How it works

- `src/Api/Client.php`: the server-side API client (`wp_remote_request`):
  - bearer token, cursor pagination (at most 100 pages, stops if a cursor repeats)
  - one retry on 429 after at most 5 s
  - translated error messages
- `src/Rest/AdminController.php`: REST proxy at `/wp-json/videooptimizer/v1/*` used by the admin app, the block editor, Elementor and the media library.
- `src/Render/*`:
  - `EmbedRepository` caches the public `GET /embed/{uuid}`: 1 h when ready, 60 s while processing or after an error.
  - `Renderer` produces the markup for every editor.
  - `Assets` enqueues assets only where needed.
- `src/Media/*`: attachment↔video mapping, server-side URL transfer, and a cron fallback that polls status.
- `src/Woo/*`: meta box (product CRUD, HPOS-safe), gallery slides, product tab, hover previews.
- `src/Editor/*`: blocks, shortcode, core/video replacement, Elementor.
- `assets/src/*`: React UIs (`@wordpress/components`) and the vanilla frontend script. Built with `@wordpress/scripts`.

## Build and test

```bash
composer install          # PHP dev tools (PHPUnit, PHPCS/WPCS, PHPStan)
npm ci                    # build tooling (@wordpress/scripts, Playwright)
npm run build             # or: npm run start (watch)
```

| Command | What it does |
|---|---|
| `composer test` | PHP unit tests (Brain Monkey, no WordPress needed) |
| `bash tests/bin/run-integration.sh` | Integration tests against a real WordPress + WooCommerce. Needs a WordPress install and a test database; see `tests/wp-tests-config.php` for the environment variables. |
| `npm run test:unit` | Jest tests |
| `npm run test:e2e` | Playwright E2E (admin, editor, frontend, axe) against a WordPress with the fake VideoOptimizer API, see below. |
| `npm run test:e2e:live` | Read-only smoke tests against the real API and a site with demo content at `WP_URL` / `WOO_URL`. |
| `composer lint` / `composer fix` | PHPCS (WordPress Coding Standards) + PHPStan level 8 |
| `npm run lint` / `npm run lint:fix` | ESLint + Stylelint |
| `bash bin/i18n.sh` | Regenerate the POT, update `de_DE`, compile `.mo` + JS `.json` (needs WP-CLI) |
| `bash bin/zip.sh` | Release ZIP → `dist/videooptimizer.zip` (honours `.distignore`) |

`readme.txt` is the wordpress.org readme. CI (GitHub Actions) runs the unit tests on PHP 8.1–8.4, runs lint, builds the plugin, runs Plugin Check and the Playwright E2E suite (wp-env + fake API, about 5 minutes). On `v*` tags it attaches the ZIP to a GitHub release.

## End-to-end tests

The E2E suite needs no VideoOptimizer account: `tests/e2e/fake-api/server.js` is a small local stand-in for the API (OpenAPI-shaped fixtures, a storage stub that returns an ETag, a tiny MP4 + HLS), and the test-only mu-plugin `tests/e2e/mu-plugin/videooptimizer-e2e.php` redirects requests for `api.videooptimizer.eu` to it while the option `videooptimizer_e2e_api` is set. The plugin code is untouched; its https and public-host checks still apply.

```bash
npm ci && npm run build
npx playwright install chromium
npx wp-env start                          # site on http://localhost:8889 (admin / password)
node tests/e2e/fake-api/server.js &       # fake API on :4710
bash tests/e2e/bin/wp-env-prepare.sh      # permalinks, German locale, fake token, option for the mu-plugin
WP_BASE_URL=http://localhost:8889 WP_USERNAME=admin WP_PASSWORD=password npm run test:e2e
```

The specs use `@wordpress/e2e-test-utils-playwright` (Admin, Editor, RequestUtils): admin smoke in English and German, library and video flows, upload against the stubbed storage, the rejected-token state, inserting and rendering every block, inline text editing, focal point, facade, lightbox, chapters, mini player, list to detail, unknown uuid, and axe-core scans (no serious or critical violations). `node tests/e2e/live-smoke.js` (workflow `live-smoke.yml`, nightly and on demand) creates a temporary library on the real API, uploads a tiny video, waits for `ready` and deletes the library again; it only runs when the repository secret `VO_E2E_TOKEN` exists.
