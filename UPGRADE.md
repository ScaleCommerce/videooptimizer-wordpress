# Upgrade notes

What existing installations have to do or check, newest version first. When you skip versions, follow every section above
your current version, starting with the oldest. Versions without a section need no action beyond the normal update. All
changes: [CHANGELOG](CHANGELOG.md).

## 2.4.1

- Requires WordPress 6.6 (was 6.5): on 6.5 the blocks, the admin page and the editor integrations never loaded, and WordPress now refuses to activate the plugin there; update WordPress first ([#42](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/42)).

## 2.4.0

- The spotlight and video grid blocks edit their texts inline in the editor; the Text panel of the inspector is gone (the stored attributes are unchanged) ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- Autoplay, play while scrolling and the mini player are hidden in the inspector while the effective presentation (block setting or site default) is "Poster" or "Lightbox"; stored values are kept but have no effect in those presentations ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The two focal point sliders are replaced by a focal point picker on the poster (sliders remain while no poster image is available); it is hidden when the effective player (block setting or site default) is the VideoOptimizer player (iframe), which always crops from the centre. Stored `focalX`/`focalY` are unchanged ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The German translation addresses users informally ("du", like WordPress core de_DE) instead of "Sie" ([#40](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/40)).
- The built admin and block bundles changed; clear page and asset caches.

## 2.3.1

- The admin page prints the `VideoOptimizer` heading and `<hr class="wp-header-end">` from PHP before the app root; the app header no longer contains the `h1` and the content wrapper is a `div` instead of `main`. Custom CSS targeting `.vo-admin__title` or `main.vo-admin__main` needs to follow ([#39](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/39)).
- The "also delete in VideoOptimizer?" offer in the media library is mounted below the page header and uses core notice markup (`div.notice.inline`) instead of `.components-notice` ([#38](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/38)).
- The WooCommerce gallery video is labelled with the plain product name: the play button reads "Play video: <product>" (was "Play video: Video: <product>"), and the JSON-LD `VideoObject.name`, the iframe title and the native video `aria-label` change from "Video: <product>" to "<product>" ([#39](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/39)).
- The built admin, media and block bundles changed; clear page and asset caches.

## 2.3.0

- Video detail pages verify the uuid against an ownership index: a uuid that is not in a fresh, complete index answers 404 without an API call; needs the token permission `library:view`. WP-Cron event `videooptimizer_refresh_index` (default 15 min) builds it; sites with `DISABLE_WP_CRON` need a system cron `wp videooptimizer index --quiet`, multisite per site (`--url`) ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).
- New non-autoloaded options `videooptimizer_ownership_index`, `_meta`, `_delta` (removed on uninstall) and settings `ownership_index_interval` (5-1440, default 15), `lookup_budget_site` (1-1000, default 30), `lookup_budget_client` (1-1000, default 10); the budgets also limit list cursors ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).
- A video uploaded without a webhook answers 404 until the next refresh ([#35](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/35)).

## 2.2.2

- One client may use at most 10 of the 30 uncached video/cursor lookups a minute; the client is `REMOTE_ADDR`. Behind a proxy or CDN return the visitor's address from the new filter `videooptimizer_client_ip`, otherwise all visitors share one client's 10 lookups a minute ([#28](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/28)).
- A temporarily unavailable video detail page (API outage, rate limit, lookup limit, not ready yet) answers HTTP 503 with `Retry-After: 60` and no longer prints `noindex` (core `wp_robots`, Yoast SEO, Rank Math); a page or post with a video list whose `vo_cursor` cannot be loaded temporarily answers 503 too (not for a deleted library). `noindex`/404 stay for a verified "not found" ([#29](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/29)).
- Native players without controls print an extra `<button class="vo-bg-hero__toggle vo-native__toggle">` after the `<video>`; check custom CSS that positions or hides children of `.vo-frame` ([#31](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/31)).
- The accessible name of chapter scene buttons changed from "Start · 0:05" to "0:05 Start" (the translation string `%1$s · %2$s` is gone) ([#33](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/33)).

## 2.2.0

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

## 2.1.0

- When videos change (admin edit or webhook) the pages that show them are purged from WP Rocket, W3 Total Cache, LiteSpeed Cache, WP Super Cache, Speed Optimizer and the Cloudflare plugin if active, once per request and in a single call; whole-site purges (shared content, linked media library videos, token change) run at once, at most one per minute ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- Pages with a processing video or any API failure except "not found" are flagged `DONOTCACHEPAGE` (cached for 60 s instead with LiteSpeed Cache); disable with the `videooptimizer_cache_degraded_pages` filter ([#19](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/19)).
- The theme's `controls: false` hides the native controls only for videos that autoplay; static (`interactive: false`) videos have no controls unless the block sets `controls` explicitly ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).
- The lightbox is a native `<dialog class="vo-lightbox">` (shown with `showModal()`, `[open]` instead of `[data-open]`); update custom CSS or scripts that targeted the old `div` ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- Background heroes contain a `button.vo-bg-hero__toggle`; hide it with CSS if a theme must not show it ([#18](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/18)).
- Videos with "Above the fold" print a `<link rel="preload" as="image">` for their poster next to the player; disable it with the `videooptimizer_preload_poster` filter ([#17](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/17)).
- Native players with subtitles get `crossorigin="anonymous"` and `<track>` children; cached embed data without tracks refreshes within an hour (or run `wp videooptimizer flush`) ([#16](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/16)).
- Native `<video>` elements may now carry `preload` from the player theme (above the fold), `controlslist`, `disablepictureinpicture` and the class `vo-native--static`; check custom CSS or markup filters ([#15](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/15)).

## 2.0.0

- Subtitles, tags, metadata and subtitle languages are written with the API token you already use: it needs `video:edit` (subtitles, tags, metadata) and `library:edit` (subtitle languages); without them the editor sees the API's message ([#8](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/8), [#9](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/9)).

## 0.1.3

- Custom API base URLs (constant or filter) must be public hosts on port 80, 443 or 8080; allow others via the `http_request_host_is_external` and `http_allowed_safe_ports` filters ([#7](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/7)).

## 0.1.2

- Embeds now load from `https://player.videooptimizer.eu`: allow it in your CSP `frame-src` and in consent tools (Borlabs, Complianz, ...), or define `VIDEOOPTIMIZER_EMBED_BASE_URL` as `https://videooptimizer.eu` to keep the old host ([#1](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues/1)).
