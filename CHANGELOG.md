# Changelog

All notable changes to this package. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning: [SemVer](https://semver.org/).

## [Unreleased]

## [2.4.5] - 2026-12-23

### Changed
- Library encoding settings: a library that uses all resolutions can be narrowed with locked add-on resolutions still selected, the API now accepts them ([#50](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/50)).

### Added
- `UPGRADE.md`: what existing installations have to do, per version ([#49](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/49))

## [2.4.4] - 2026-12-23

### Changed
- Library encoding settings: removing a codec or resolution asks first, naming it and saying that its files are deleted from all videos of the library, and asks again if the library changed meanwhile; a re-encode is only offered for added options and a changed quality ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).
- README rewritten, reference documentation moved to [docs/](https://github.com/ScaleCommerce/videooptimizer-wordpress/tree/main/docs), new plugin description ([#48](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/48)).

### Fixed
- Library encoding settings: codecs and resolutions are each only sent when changed, and the stored library is read again first, so an option added elsewhere since the page was opened is no longer removed ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).
- Library encoding settings: stored options that the catalog does not list are no longer dropped on save, and a library that uses all resolutions no longer shows none as selected ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).
- Library encoding settings: narrowing a library that uses all resolutions while a resolution the plan does not include is still selected is stopped with a message instead of an API error, and a quality change can be saved when the codec catalog did not load ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).
- Deleting the plugin also removes the pending delete offers stored per user ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).
- An empty codec or resolution list is rejected by the REST proxy also when it consists of separators only or is not a string ([#47](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/47)).

## [2.4.3] - 2026-12-11

### Added
- Video library: "Change preview image" on ready videos, for users who may change posters; it opens the video at its poster section ([#45](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/45)).

### Changed
- URL import: the hint for a YouTube link is information instead of a warning and explains why it cannot be imported and what to do instead; the API's refusal of such a link is shown the same way, other import errors stay errors ([#44](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/44)).
- Tested up to WordPress 7.2 ([#46](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/46)).
- Video detail: poster frames show a loading state until their image has arrived and a "could not be loaded" state when it fails, also in their accessible names ([#45](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/45)).

## [2.4.2] - 2026-12-01

### Added
- Opt-out for the pause/play button of background heroes and autoplaying native players without controls: setting "Show a pause/play button on autoplaying videos" (`playback_toggle`, default on) and the attribute `data-vo-no-toggle` on the video or any ancestor ([#43](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/43)).
- `data-vo-user-paused` on a `<video>`: set by a theme's own control or by the plugin on any pause it did not cause itself; while present, autoplay, scroll and visibility resume and the stream fallback never start the video ([#43](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/43)).

### Fixed
- A background hero paused by anything other than the plugin's button (a theme's control, media keys) resumed when it scrolled out of view and back ([#43](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/43)).

## [2.4.1] - 2026-11-29

### Upgrade
- Requires WordPress 6.6 (was 6.5): on 6.5 the blocks, the admin page and the editor integrations never loaded, and WordPress now refuses to activate the plugin there; update WordPress first ([#42](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/42)).

### Added
- CI runs the E2E suite on the minimum supported WordPress version (6.6) as well as on the latest ([#42](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/42)).

### Fixed
- Blocks, the settings/library page and the WooCommerce, Elementor and media library scripts did not load on WordPress 6.5 (script dependency `react-jsx-runtime` only exists from 6.6) ([#42](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/42)).

## [2.4.0] - 2026-11-29

### Upgrade
- The spotlight and video grid blocks edit their texts inline in the editor; the Text panel of the inspector is gone (the stored attributes are unchanged) ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- Autoplay, play while scrolling and the mini player are hidden in the inspector while the effective presentation (block setting or site default) is "Poster" or "Lightbox"; stored values are kept but have no effect in those presentations ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The two focal point sliders are replaced by a focal point picker on the poster (sliders remain while no poster image is available); it is hidden when the effective player (block setting or site default) is the VideoOptimizer player (iframe), which always crops from the centre. Stored `focalX`/`focalY` are unchanged ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The German translation addresses users informally ("du", like WordPress core de_DE) instead of "Sie" ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The built admin and block bundles changed; clear page and asset caches.

### Added
- Playwright E2E suite with a fake API and a test-only mu-plugin (admin, editor, frontend, axe), `npm run test:e2e`, GitHub Actions job `e2e` on wp-env; `npm run test:e2e:live` keeps the read-only real-API smoke tests ([#41](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/41)).
- Optional nightly/on-demand live smoke workflow with a temporary library, only with the secret `VO_E2E_TOKEN` ([#41](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/41)).

### Changed
- Spotlight eyebrow, headline and caption and the video grid headline and intro are inline `RichText` fields with placeholders; an empty spotlight shows them too ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- Focal point: `FocalPointPicker` on the video poster ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- Settings: the Save button sits in a sticky bar at the end of the form, below all cards ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).

### Fixed
- Admin: secondary text (item count, version) meets the WCAG AA contrast ratio ([#41](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/41)).

## [2.3.1] - 2026-11-29

### Upgrade
- The admin page prints the `VideoOptimizer` heading and `<hr class="wp-header-end">` from PHP before the app root; the app header no longer contains the `h1` and the content wrapper is a `div` instead of `main`. Custom CSS targeting `.vo-admin__title` or `main.vo-admin__main` needs to follow ([#39](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/39)).
- The "also delete in VideoOptimizer?" offer in the media library is mounted below the page header and uses core notice markup (`div.notice.inline`) instead of `.components-notice` ([#38](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/38)).
- The WooCommerce gallery video is labelled with the plain product name: the play button reads "Play video: <product>" (was "Play video: Video: <product>"), and the JSON-LD `VideoObject.name`, the iframe title and the native video `aria-label` change from "Video: <product>" to "<product>" ([#39](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/39)).
- The built admin, media and block bundles changed; clear page and asset caches.

### Fixed
- Settings: the "Connected" badge follows a connection test run on load ("Token saved" until it ran, "Connection failed" if the API rejects the token); errors stay until dismissed, scroll into view and are cleared on navigation; out-of-range numbers are adjusted with a hint ([#36](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/36)).
- Video detail: saving the title keeps the rendition row and unsaved tag/metadata input; the current poster is marked (`aria-pressed`) and previewed, the player reloads after poster changes (the player may still serve its cached poster for a few minutes); Enter saves the title; plurals use `_n()`; savings strip resets per library; document title per screen ([#37](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/37)).
- Media library: the delete offer appears for videos sent and deleted in the same session and the result is confirmed ([#38](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/38)).
- Page header: `wp-header-end`, no second `main` landmark, core `Placeholder` in the video grid block, snackbars no longer cover the Save button (also at narrow widths), the WooCommerce video thumbnail is square and the video slide as tall as the image slides, shorter block inspector option labels, modals focus the first field, detail layout order on narrow screens, "N videos shown, more available" ([#39](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/39)).

## [2.3.0] - 2026-11-29

### Upgrade
- Video detail pages verify the uuid against an ownership index: a uuid that is not in a fresh, complete index answers 404 without an API call; needs the token permission `library:view`. WP-Cron event `videooptimizer_refresh_index` (default 15 min) builds it; sites with `DISABLE_WP_CRON` need a system cron `wp videooptimizer index --quiet`, multisite per site (`--url`) ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).
- New non-autoloaded options `videooptimizer_ownership_index`, `_meta`, `_delta` (removed on uninstall) and settings `ownership_index_interval` (5-1440, default 15), `lookup_budget_site` (1-1000, default 30), `lookup_budget_client` (1-1000, default 10); the budgets also limit list cursors ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).
- A video uploaded without a webhook answers 404 until the next refresh ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).

### Added
- Ownership index with WP-Cron refresh, `wp videooptimizer index [--status]`, "Rebuild now" and state on the settings page; webhooks and admin changes update it ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).
- Settings for the site-wide and per-client lookup limits ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).

### Fixed
- A video deleted in VideoOptimizer no longer causes an embed request on every page view; its embed failure marker is kept ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).

## [2.2.2] - 2026-11-29

### Upgrade
- One client may use at most 10 of the 30 uncached video/cursor lookups a minute; the client is `REMOTE_ADDR`. Behind a proxy or CDN return the visitor's address from the new filter `videooptimizer_client_ip`, otherwise all visitors share one client's 10 lookups a minute ([#28](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/28)).
- A temporarily unavailable video detail page (API outage, rate limit, lookup limit, not ready yet) answers HTTP 503 with `Retry-After: 60` and no longer prints `noindex` (core `wp_robots`, Yoast SEO, Rank Math); a page or post with a video list whose `vo_cursor` cannot be loaded temporarily answers 503 too (not for a deleted library). `noindex`/404 stay for a verified "not found" ([#29](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/29)).
- Native players without controls print an extra `<button class="vo-bg-hero__toggle vo-native__toggle">` after the `<video>`; check custom CSS that positions or hides children of `.vo-frame` ([#31](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/31)).
- The accessible name of chapter scene buttons changed from "Start · 0:05" to "0:05 Start" (the translation string `%1$s · %2$s` is gone) ([#33](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/33)).

### Fixed
- Browser uploads no longer retry a part that storage answers with a 4xx other than 408/429 (e.g. an expired URL); the error names the HTTP status ([#34](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/34)).
- Chapter scene buttons are named "0:05 Start" (time first, like the visible text) instead of "Start · 0:05" ([#33](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/33)).
- Native `<video>` elements (direct, and the player shown after a facade or lightbox click) have an `aria-label` with the video title (fallback "Video") ([#32](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/32)).
- A directly shown native video without controls (autoplay with the theme's `controls: false`, play while scrolling, `controls="0"`) gets a visible, keyboard-reachable pause/play button (`.vo-bg-hero__toggle.vo-native__toggle`), also with `interactive: false` ([#31](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/31)).
- The video list's paging links no longer take over campaign/click parameters (`utm_*`, `gclid`, `gbraid`, `wbraid`, `dclid`, `fbclid`, `msclkid`, `_gl`, `srsltid`, `mc_cid`, `mc_eid`, `_ga`, `_ke`, `yclid`; filter `videooptimizer_ignored_query_args`) of the first visitor ([#30](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/30)).
- A crawler that hits a detail page during a short outage is no longer told to drop it ([#29](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/29)).
- One visitor can no longer use up the site-wide budget for uncached video lookups; videos verified as yours are remembered for 24 hours instead of one ([#28](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/28)).

### Changed
- CI runs the GitHub actions and the JavaScript toolchain on Node.js 24 ([#27](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/27)).

## [2.2.1] - 2026-11-28

### Fixed
- The 2.2.0 release build stopped in static analysis (PHPStan memory limit), so GitHub has no 2.2.0 release ZIP; 2.2.1 is the same code with the ZIP.

## [2.2.0] - 2026-11-28

### Upgrade
- A video named by `?vo_video=` is shown only if it belongs to your organization (verified once with the API token, cached for an hour; "not found" for five minutes) and, when the detail element has a library, to that library; otherwise the page answers 404 without any video title. The verification is scoped by the API token and dropped when the video changes. New uuids and `vo_cursor` values from the URL share a site-wide budget of 30 uncached lookups a minute and never set the API-down marker; rate-limited, not-yet-ready and outage results are temporary ("temporarily unavailable", page flagged `DONOTCACHEPAGE`), only a verified 404 is a cacheable 404; temporary detail pages print `noindex` (core `wp_robots`, Yoast SEO, Rank Math). Videos listed by a video list count as verified for their detail page ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Detail pages override the document title, meta description and canonical URL with the video's (`document_title_parts`, `get_canonical_url`; with Yoast SEO or Rank Math through their `wpseo_*` / `rank_math/*` filters, and no second meta description is printed); turn it off with the `videooptimizer_detail_meta` filter or by removing the filters ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Elements print neutral public notices (`div.vo-notice.vo-notice--public`: "could not be found", "temporarily unavailable", list failures) for visitors; style or hide them in your theme ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Video lists skip videos that are not ready and fill the page from up to three API calls; `vo_cursor` values are limited to 200 base64 characters ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Pages with a video list or detail element are purged from page caches whenever any video changes; list pages are cached in transients for five minutes (generation counter option `videooptimizer_list_generation`), list and detail pages use the query arguments `vo_cursor`, `vo_video`. The match is a plain `video-list` / `video-detail` substring in content and Elementor data, so shared template parts, reusable blocks or widgets with such an element purge the whole site on every video change; `?vo_video=` variants are purged from WP Rocket, W3 Total Cache, SG Optimizer and LiteSpeed by URL ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Scene previews load `https://api.videooptimizer.eu/api/v1/videos/{uuid}/thumbnails/{n}` (public, redirects to the CDN); allow it in a restrictive `img-src` Content-Security-Policy ([#21](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/21)).
- The mini player pins only after the visitor started playback (unmute, play, jump, scene click, or a click into a hosted player); autoplay and play-while-scrolling never pin, and opening a lightbox stops it. With a hosted player, keys typed inside the iframe do not reach the page, so Escape needs the close button there ([#24](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/24)).
- Poster images now carry an explicit `alt=""` (a second or third `loading` attribute on them comes from Elementor's or core's image filters, not from the plugin) ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Directly shown videos with the mini player option are wrapped in `div.vo-mini > div.vo-mini__box`; the box is pinned with `position: fixed` (z-index 99990) while pinned, adjust custom CSS if needed ([#24](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/24)).
- Frames with a format get `vo-frame--fit`, `data-vo-ratio` and the `--vo-focus` custom property; `vo-frame--narrow` limits 9:16 and 4:5 to 420 px ([#22](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/22)).
- `POST /libraries/{id}/reprocess` answers 400 when `force` is present but not a boolean (it used to be treated as `false`) ([#25](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/25)).

### Added
- Format option for the video and video + text elements (block, shortcode `format`, Elementor): original, 16:9, 9:16, 1:1, 4:5, 21:9 with a focal point (`focalX`/`focalY`); native video and poster use `object-fit: cover`, the hosted player gets `fit=cover` ([#22](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/22)).
- Play while scrolling for direct players (video, video + text; `scrollPlay`): starts muted at 50 % visibility, pauses when it leaves, a visitor's pause sticks, no autoplay with `prefers-reduced-motion` or Save-Data, hls.js is attached on first play ([#23](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/23)).
- Floating mini player for directly shown videos (`miniPlayer`): once playing and scrolled out of view the player is pinned bottom right (CSS only, from 600 px) with a close button, Escape support and a height placeholder; native and hosted ([#24](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/24)).
- New element "Video with chapters" (block `videooptimizer/video-chapters`, shortcode `layout="video-chapters"`, Elementor layout): the video shown directly plus 3–10 scene previews (the video's thumbnails, start at `floor(duration / 11 * (i + 1))`, optional titles); a click starts the video at that scene (`currentTime` / hosted `t=…&autoplay=1`) ([#21](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/21)).
- New elements "Video list" (`videooptimizer/video-list`, `layout="video-list"`: cards of a library's ready videos, optional tags, cursor paging, detail page or lightbox) and "Video detail" (`videooptimizer/video-detail`, `layout="video-detail"`: the video named by `?vo_video=<uuid>` with title, player and JSON-LD; unknown uuid answers 404, page title, meta description and canonical from the video), also as Elementor layouts ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Filter `videooptimizer_detail_meta` to turn off the detail page's meta description ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).

### Fixed
- Scene times use the exact (unrounded) video duration ([#21](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/21)).
- Pagination links keep other query arguments and work in subfolder installs ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- Library names and page titles in the Elementor selects are escaped ([#20](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/20)).
- The reprocess route rejects a non-boolean `force` with 400 ([#25](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/25)).
- The encoding quality field permanently says that existing videos need a reprocess with "Re-encode all qualities" ([#26](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/26)).

## [2.1.0] - 2026-11-28

### Upgrade
- When videos change (admin edit or webhook) the pages that show them are purged from WP Rocket, W3 Total Cache, LiteSpeed Cache, WP Super Cache, Speed Optimizer and the Cloudflare plugin if active, once per request and in a single call; whole-site purges (shared content, linked media library videos, token change) run at once, at most one per minute ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- Pages with a processing video or any API failure except "not found" are flagged `DONOTCACHEPAGE` (cached for 60 s instead with LiteSpeed Cache); disable with the `videooptimizer_cache_degraded_pages` filter ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- The theme's `controls: false` hides the native controls only for videos that autoplay; static (`interactive: false`) videos have no controls unless the block sets `controls` explicitly ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).
- The lightbox is a native `<dialog class="vo-lightbox">` (shown with `showModal()`, `[open]` instead of `[data-open]`); update custom CSS or scripts that targeted the old `div` ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- Background heroes contain a `button.vo-bg-hero__toggle`; hide it with CSS if a theme must not show it ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- Videos with "Above the fold" print a `<link rel="preload" as="image">` for their poster next to the player; disable it with the `videooptimizer_preload_poster` filter ([#17](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/17)).
- Native players with subtitles get `crossorigin="anonymous"` and `<track>` children; cached embed data without tracks refreshes within an hour (or run `wp videooptimizer flush`) ([#16](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/16)).
- Native `<video>` elements may now carry `preload` from the player theme (above the fold), `controlslist`, `disablepictureinpicture` and the class `vo-native--static`; check custom CSS or markup filters ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).

### Added
- Page cache purge for changed videos (found by searching content for the uuid), a whole-site purge when the API token changes, plus the action `videooptimizer_purge_video( $uuid, $post_ids, $all )` for custom setups (`$uuid` is '' for site-wide purges that concern no single video) and the filter `videooptimizer_shared_post_types` ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- Background heroes have a pause/play button (WCAG 2.2.2); with `prefers-reduced-motion` they show the poster and start on request ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- Above-the-fold posters are preloaded with `fetchpriority="high"` (matching `srcset`/`sizes` for facades) ([#17](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/17)).
- The native player renders the subtitle `tracks` of the embed as `<track>` elements (kind, srclang, label, default) ([#16](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/16)).

### Changed
- The lightbox is a modal `<dialog>`: focus stays inside, Escape closes it, the page behind is inert (set by hand without `showModal()`) ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- JSON-LD `uploadDate` uses the embed's `uploadDate` when the API sends one ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).
- Elementor video widgets opt out of Elementor's element cache ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- The native player applies the theme's `preload` (`auto` capped at `metadata`), `interactive`, `fullscreenButton`, `playbackSpeed` and `pictureInPicture` ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).

## [2.0.0] - 2026-11-27

### Upgrade
- Subtitles, tags, metadata and subtitle languages are written with the API token you already use: it needs `video:edit` (subtitles, tags, metadata) and `library:edit` (subtitle languages); without them the editor sees the API's message ([#8](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/8), [#9](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/9)).

### Added
- JavaScript tests for the frontend player: facade, lightbox, HLS wiring and fallbacks, deferred loading, reduced motion, heroes ([#14](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/14)).
- The Videos page shows the savings (storage reduction and estimated bandwidth saved, all-time and last 30 days; per library when one is selected) ([#10](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/10)).
- Plugin REST route `GET /videooptimizer/v1/savings` (cached for 5 minutes) ([#10](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/10)).
- Subtitles per video: list, upload (.vtt / .srt, replaces per language), download and delete, with kind (subtitles / captions) and default track ([#8](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/8)).
- Settings manage the organization's subtitle languages (add, remove; languages still in use are refused) ([#8](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/8)).
- Plugin REST routes `/subtitle-languages` and `/videos/{uuid}/subtitles[/{language}]`; changing subtitles drops the cached embed data ([#8](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/8)).
- Video detail shows and edits tags (with suggestions) and metadata key/values; URL import and upload accept them on the plugin REST routes ([#9](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/9)).
- The video browser filters by tag on the server; `GET /videooptimizer/v1/videos` accepts `tags` and `metadata[key]`, new route `GET /videooptimizer/v1/tags` ([#9](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/9)).
- Running uploads can be canceled in the video browser, and failed processing shows the API's error ([#11](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/11)).

### Changed
- Codecs and resolutions that are paid add-ons the organization has not unlocked carry an "Add-on not unlocked" badge ([#11](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/11)).
- The video browser loads 60 videos per page with "Load more" instead of every page on each reload, and keeps the loaded pages after uploads and edits ([#12](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/12)).
- After a transport error, rate limit or gateway error the plugin stops asking the API for uncached embeds for 60 seconds (cached videos are still served) ([#13](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/13)).

## [0.1.3] - 2026-11-27

### Upgrade
- Custom API base URLs (constant or filter) must be public hosts on port 80, 443 or 8080; allow others via the `http_request_host_is_external` and `http_allowed_safe_ports` filters ([#7](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/7)).

### Fixed
- MP4 fallback after an HLS error resumes playback for background heroes and scroll-autoload players ([#5](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/5)).
- Deleting, reprocessing or changing the ladder or quality of a library drops the cached embed data of its videos ([#6](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/6)).

### Security
- API calls no longer follow redirects (3xx is an error), reject unsafe URLs and refuse internal base URL hosts ([#7](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/7)).

## [0.1.2] - 2026-11-27

### Upgrade
- Embeds now load from `https://player.videooptimizer.eu`: allow it in your CSP `frame-src` and in consent tools (Borlabs, Complianz, ...), or define `VIDEOOPTIMIZER_EMBED_BASE_URL` as `https://videooptimizer.eu` to keep the old host ([#1](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/1)).

### Added
- Libraries show and set the encoding quality (`performance` | `quality`); after a change the plugin offers a forced re-encode of existing videos ([#2](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/2)).
- The plugin REST route `POST /videooptimizer/v1/libraries/{id}/reprocess` accepts `{"force": true}` ([#2](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/2)).
- URL import explains rejected video platform links (`source_url_video_platform`) and hints at the URL field to link a video file ([#3](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/3)).

### Changed
- App links point to `https://app.videooptimizer.eu` ([#1](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/1)).
- hls.js updated to 1.7.4 and cache-busted by its own content ([#4](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/4)).

### Fixed
- Library updates never send an empty codec or resolution list; the REST proxy rejects it ([#2](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/2)).
- API 403 messages such as trial locks are shown as sent; reprocess rate limits name the 5-per-hour limit ([#2](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/2)).
- Libraries no longer send the unknown `encoding_tier` field, which the API dropped silently ([#2](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/2)).

## [0.1.1] - 2026-11-27

### Changed
- API requests send a `User-Agent` with plugin, WordPress and PHP versions and site URL.

## [0.1.0] - 2026-09-29

First release.

### Added
- WP-Admin app: videos (multipart upload, URL import), poster, libraries with encoding ladder and reprocess, settings.
- Gutenberg blocks: Video, Video + Text, Background Hero, Spotlight, Video Grid.
- `[videooptimizer]` shortcode and Elementor widget.
- Players: VideoOptimizer iframe and native HTML5 (hls.js, MP4 fallback), as facade, lightbox or direct.
- Media library: send videos to VideoOptimizer (single, bulk, auto) and deliver optimized versions in `core/video`, `[video]` and Elementor.
- Ask to delete the VideoOptimizer video when a linked media library video is deleted; setting ask/keep/delete.
- WooCommerce: product gallery video slides, "Video" tab, hover previews, per-variation videos, optimized gallery videos.
- Library encoding changes offer to re-encode existing videos.
- Webhook receiver for `video.ready`/`video.failed` (HMAC-SHA256) with WP-Cron fallback.
- schema.org `VideoObject` JSON-LD.
- WP-CLI: `wp videooptimizer status|token|videos|send|sync|flush`.
- German translation.

### Security
- API token stored encrypted and write-only; `VIDEOOPTIMIZER_API_TOKEN` constant supported.
