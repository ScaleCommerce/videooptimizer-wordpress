=== VideoOptimizer ===
Contributors: scalecommerce
Tags: video, hls, woocommerce, product video, cdn
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 2.4.4
License: MIT
License URI: https://opensource.org/licenses/MIT

Fast, adaptive video that sets no cookies, managed in WordPress and delivered via CDN. Blocks, Elementor, WooCommerce product videos.

== Description ==

**Videos that start fast, look sharp and set no cookies. Managed where you manage your site.**

Video shows what a photo cannot: how something moves, sounds, fits and works. But an MP4 in the media library is one heavy file for every device, and a YouTube embed brings Google, its logo and other people's videos onto your site.

[VideoOptimizer](https://videooptimizer.eu/en/integrations/wordpress) takes your original, encodes it in several qualities and delivers it through a CDN. This plugin brings it into WordPress and WooCommerce: upload a video, place it with a block or choose it for a product, done. [Start a free 30-day trial](https://videooptimizer.eu/en/integrations/wordpress), no credit card.

= Why not just an MP4 or YouTube? =

* **Fits every device**: adaptive streaming from 360p up to 4K instead of one file for everyone. Encoding and preview images happen automatically.
* **Not from your web server**: videos come from a CDN.
* **No cookies, no ads, no suggested videos, no ad network.** With YouTube, playback sends data to Google; visitor consent is usually required.
* **Hosted in the EU** by ScaleCommerce GmbH, Berlin; GDPR-compliant, data processing agreement available from support.

[Comparison with YouTube](https://videooptimizer.eu/en/compare/youtube-alternative) · [Pricing](https://videooptimizer.eu/en/pricing)

= What you get =

* **WooCommerce**: product and variation videos in the product gallery (works with zoom and the lightbox; the gallery jumps to a variation's video when it is selected), a "Video" product tab and muted hover previews in shop and category grids. WooCommerce's own gallery videos (also in the new Product Gallery block) are delivered from VideoOptimizer once they have been sent and are ready.
* **Eight blocks**: Video, Video + Text, Background Hero, Spotlight, Video Grid, Video with Chapters, Video List and Video Detail, plus the `[videooptimizer]` shortcode and an **Elementor widget** with the same options.
* **Your existing videos**: send them from the media library with one click or in bulk. Video blocks, `[video]` shortcodes and Elementor video widgets are then delivered via VideoOptimizer, without content changes.
* **Manage everything in WP-Admin**: upload (large files straight to storage, no PHP limits), import by URL, choose poster frames or upload custom posters, subtitles, tags, libraries and their encoding settings.
* **Safe deletion**: when you delete a linked media file, the plugin asks whether to delete the video in VideoOptimizer too and shows where it is still used.
* **Search engines**: schema.org `VideoObject` data.
* **Privacy and security**: two players, the hosted VideoOptimizer player (default) or a native HTML5 player that stores nothing in the browser. The API token is stored encrypted and never reaches the browser. [Privacy details](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/privacy.md)
* **Light on your pages**: player scripts load only on pages with a video; with the default presentation only the preview image is loaded until a visitor presses play. Video with Chapters, Video Detail, Background Hero and replaced media library videos are shown directly and load the player or the video without a click.

[Documentation](https://github.com/ScaleCommerce/videooptimizer-wordpress#documentation)

= Requirements =

* A VideoOptimizer account and an organization API token (Organization → API tokens).
* PHP 8.1+, WordPress 6.6+. WooCommerce 8.0+ and Elementor are optional.

== External services ==

This plugin connects to the VideoOptimizer service operated by ScaleCommerce GmbH (Germany) to manage and deliver your videos:

* **VideoOptimizer API** (`https://api.videooptimizer.eu`): used from your server when you browse, upload, edit or delete videos in WP-Admin, and to read the public playback data (sources, poster) of the videos you embed. Your API token is sent with admin requests. Every request identifies the plugin with its version, the WordPress and PHP versions and your site address (in the User-Agent header). Video files you upload are transferred directly from your browser to VideoOptimizer storage.
* **VideoOptimizer player and CDN** (`https://player.videooptimizer.eu`, `*.cdn.videooptimizer.eu`): visitors' browsers load posters, video files and — if you use the VideoOptimizer player — the player iframe from there.

Privacy policy: https://scale.sc/ueber-uns/datenschutz — Legal notice: https://scale.sc/ueber-uns/impressum

== Installation ==

1. Install and activate the plugin.
2. In VideoOptimizer, create an organization API token (Organization → API tokens).
3. In WP-Admin go to **VideoOptimizer → Settings**, paste the token and click **Save & test**.
4. Upload videos under **VideoOptimizer → Videos** — or send existing ones from the media library — and add them with the VideoOptimizer blocks.

Optionally pin the token in `wp-config.php`: `define( 'VIDEOOPTIMIZER_API_TOKEN', 'vp_…' );`

== Frequently Asked Questions ==

= Which player should I use? =

The **VideoOptimizer player** (iframe, the default) uses the design you configure in your VideoOptimizer account and offers a quality selector; it keeps a few technical entries in the browser storage, no cookies. The **native player** is part of your page, styled by the browser, stores nothing and gives the best one-tap experience on iOS. Both use adaptive HLS. A video list without a detail page always uses the VideoOptimizer player.

= Does it work on local or password-protected sites? =

Yes. Uploads always go directly from your browser to VideoOptimizer. For media library transfers the plugin uses the server only on publicly reachable https sites, otherwise the browser.

= Do I need webhooks? =

No. Without a webhook, WordPress checks every five minutes whether media library videos are ready. With a webhook (Organization → Webhooks in VideoOptimizer) the status updates instantly.

= What happens when I delete a media library video? =

WordPress deletes only the media file. The plugin then asks whether the optimized copy should be deleted in VideoOptimizer too, and lists pages and products that still use it. Under Settings → Media library you can instead always keep videos, or always delete unused ones.

= What happens when I deactivate the plugin? =

Videos embedded with VideoOptimizer blocks are no longer shown; media library videos fall back to the original files. Deleting the plugin removes its settings and metadata — your videos in VideoOptimizer are never touched.

== Screenshots ==

1. Videos in WP-Admin with upload, search and status.
2. Video details: poster frames, custom poster and embed codes.
3. VideoOptimizer blocks in the block editor.
4. Product video in the WooCommerce gallery.
5. Settings.

== Changelog ==

= 2.4.4 =
* Library encoding settings: removing a codec or resolution asks first, because its files are deleted from all videos of the library at once. Options added elsewhere meanwhile are kept.
* Library encoding settings: a library that uses all resolutions shows them as selected.
* A changed quality can be saved when the codec list did not load.
* New documentation and plugin description.

= 2.4.3 =
* URL import: a YouTube link gets an explanation instead of a warning – why it cannot be imported and what to do instead.
* Video library: "Change preview image" on ready videos opens the poster section directly; poster frames show a loading and a failed state.
* Tested up to WordPress 7.2.

= 2.4.2 =
* Optional pause/play button: a setting and the attribute `data-vo-no-toggle` switch it off for themes that bring their own control; `data-vo-user-paused` keeps a theme's pause.
* A background hero paused by a theme's control no longer resumes when it scrolls back into view.

= 2.4.1 =
* Requires WordPress 6.6: on 6.5 the blocks and the admin page did not load.

= 2.4.0 =
* Block editor: spotlight and grid texts are edited inline, focal point with the WordPress focal point picker, options shown only where they apply.
* German translation uses the informal address like WordPress core.
* Playwright end-to-end tests for admin, editor and frontend.

= 2.3.1 =
* Admin: the connection badge follows a real connection test, errors stay visible, the video detail keeps unsaved input and marks the current poster, plural forms and page titles.
* Media library delete offer appears right away; WooCommerce gallery video thumbnail is square and the gallery no longer jumps.

= 2.3.0 =
* Video detail pages are verified from an index of your videos (refreshed by WP-Cron every 15 minutes and by webhooks) instead of one API lookup per video, so high-traffic sites and crawlers no longer run into the lookup limit.
* New settings: index refresh interval and the lookup limits; index status and "Rebuild now" in the settings; WP-CLI command `wp videooptimizer index`.

= 2.2.2 =
* Video detail: a short API outage answers 503 with Retry-After instead of noindex; one visitor can no longer use up the lookup limit for everyone.
* Accessibility: pause button for autoplaying videos without controls, accessible names for native players, scene buttons named like their visible text.
* Video list paging links drop campaign parameters; uploads no longer retry permanent errors.

= 2.2.1 =
* Same code as 2.2.0 with a working release build.

= 2.2.0 =
* New elements: video list (paged) and video detail (verified per video, title/meta for SEO plugins).
* New element: video with chapters (scene previews jump to the scene).
* Format option (16:9, 9:16, 1:1, 4:5, 21:9) with focal point.
* Play while scrolling pauses when the video leaves the view.
* Floating mini player once the visitor started the video.

= 2.1.0 =
* Native player follows the player theme (preload capped at metadata, interactive, fullscreen, playback speed, Picture-in-Picture).
* Subtitle tracks of the video in the native player.
* Poster preload for above-the-fold videos.
* Pause/play button for background heroes, modal dialog lightbox.
* Cached pages are purged when a video changes (WP Rocket, W3 Total Cache, LiteSpeed Cache, WP Super Cache, Speed Optimizer, Cloudflare).

= 2.0.0 =
* Subtitles per video (upload, download, delete) and organization subtitle languages.
* Tags and metadata in the video detail, tag filter in the video browser.
* Savings on the Videos page.
* Video browser loads 60 videos per page; uploads can be cancelled; add-on encodings show as locked.
* Embeds fail fast for 60 seconds after API outages.
* API token needs `video:edit` and `library:edit` for the new editing features.

= 0.1.3 =
* Background heroes and scroll-autoload players keep playing after the MP4 fallback.
* Deleting or reprocessing a library refreshes the cached embed data of its videos.
* API calls don't follow redirects and refuse internal base URL hosts (custom base URLs: public host on port 80, 443 or 8080).

= 0.1.2 =
* Embeds load from https://player.videooptimizer.eu (allow it in CSP frame-src and consent tools, or define VIDEOOPTIMIZER_EMBED_BASE_URL).
* Libraries: encoding quality (performance or quality) and an optional forced re-encode.
* URL import explains rejected video platform links such as YouTube.
* hls.js 1.7.4.

= 0.1.1 =
* Requests to the VideoOptimizer API now identify the plugin, WordPress and PHP versions and the site address in the User-Agent header.

= 0.1.0 =
* First release.

== Third-party code ==

* hls.js 1.7 — Apache License 2.0 — https://github.com/video-dev/hls.js (loaded on demand in browsers without native HLS).
