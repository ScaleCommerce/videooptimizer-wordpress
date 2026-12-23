<div align="center">

# VideoOptimizer for WordPress & WooCommerce

**Videos that start fast, look sharp and set no cookies. Managed where you manage your site.**

![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-3858e9)
![WooCommerce 8+](https://img.shields.io/badge/WooCommerce-8%2B-7f54b3)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

[**Start your free 30-day trial**](https://videooptimizer.eu/en/integrations/wordpress) (no credit card) · [Pricing](https://videooptimizer.eu/en/pricing) · [Documentation](#documentation) · [Download](https://github.com/ScaleCommerce/videooptimizer-wordpress/releases) · [Report a bug](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues)

![WordPress page with a background video behind the headline and a video next to text](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-wordpress/main/docs/screenshots/website.jpg)

</div>

Video shows what a photo cannot: how something moves, sounds, fits and works. But an MP4 in the media library is one
heavy file for every device, and a YouTube embed brings Google, its logo and other people's videos onto your site.

[VideoOptimizer](https://videooptimizer.eu/) takes your original, encodes it in several qualities and delivers it through
a CDN. This plugin brings it into WordPress and WooCommerce: upload a video, place it with a block or choose it for a
product, done. The videos already in your media library can move over with one click, without editing your content.

## Why not just an MP4 or YouTube?

| | MP4 in the media library | YouTube embed | **VideoOptimizer** |
|---|---|---|---|
| Quality adapts to device and connection | No, one file for everyone | Yes | **Yes, 360p up to 4K** |
| Traffic | Comes from your server or its storage | YouTube | **CDN, not your web server** |
| Encoding, preview images | You do it by hand | Automatic | **Automatic, own preview image possible** |
| Cookies and tracking | None | Playback sends data to Google; visitor consent is usually required | **No cookies, no ad network** |
| Ads and suggested videos | None | Possible | **None** |
| Look | Your site | YouTube logo and controls | **Your site, your accent colour** |
| Subtitles | Yes, VTT files you add per block | Yes | **Yes, SRT or VTT, stored with the video** |
| Hosting | Your server | Google | **In the EU, by a German company** |

**Compared with an MP4:** a phone on mobile data gets a small version, a large screen a sharp one, and the player switches
while playing. With the default presentation only the preview image is loaded until a visitor presses play (Video with
Chapters, Video Detail, Background Hero and replaced media library videos are shown directly and load the player
or the video without a click), and video traffic does not hit your web server.

**Compared with YouTube:** visitors stay on your site. No ad before your product and no competitor suggested after it.
[More on the comparison](https://videooptimizer.eu/en/compare/youtube-alternative).

## Privacy: no cookies, made for the GDPR

- **No cookies.** Neither the plugin nor either of the two players sets one.
- **Two players, you choose.** The default is the hosted VideoOptimizer player (iframe), which keeps a few technical
  entries in the browser storage, no cookies. The **native player** stores nothing: set it as *Default player*. A video
  list without a detail page always uses the hosted player.
- **No third parties in the player:** no advertising network, no external trackers. Videos come from
  `videooptimizer.eu` hosts only.
- **Hosted in the EU**, contract with ScaleCommerce GmbH in Berlin, GDPR-compliant, data processing agreement (DPA)
  available from support.
- **Your API token stays on the server**, encrypted, and never reaches a browser.

What exactly is transmitted, and how to check it yourself: [Privacy and data protection](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/privacy.md).

## What you get

**Product videos in WooCommerce.** Videos in the product gallery, with zoom and lightbox, one per variation, a "Video"
product tab and muted hover previews in shop and category grids.

**Eight blocks.** Video, Video + Text, Background Hero, Spotlight, Video Grid, Video with Chapters, Video List and Video
Detail, plus the `[videooptimizer]` shortcode and an Elementor widget with the same options. Play in place, in a lightbox
or directly.

**Your existing videos.** *Send to VideoOptimizer* from the media library, one by one or in bulk. Video blocks, `[video]`
shortcodes and Elementor video widgets are then delivered via VideoOptimizer, your content stays unchanged.

**Everything in WP-Admin.** Upload by drag and drop (large files go straight to storage, no PHP upload limits) or import
from a URL, choose the preview image from suggested frames or upload your own, add subtitles, tags and metadata, manage
libraries and see the storage and bandwidth savings.

**Light on your pages.** Player scripts load only on pages with a video, the background hero pauses when it is out of
view, and cached pages are purged when a video changes (WP Rocket, W3 Total Cache, LiteSpeed Cache and others).

**Good for search engines.** Videos are described as schema.org `VideoObject`, so search engines know title, preview image
and duration.

**Accessible.** Keyboard operation, subtitles, a pause button for moving videos, and no autoplay of background videos and
native players for visitors who prefer reduced motion.

German translation included.

<div align="center">

![Video list of the VideoOptimizer screen in WP-Admin](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-wordpress/main/docs/screenshots/videos.jpg)

<sub>All videos of your libraries, right in WP-Admin.</sub>

![Video screen with player, preview images, tags and embed codes](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-wordpress/main/docs/screenshots/video-detail.jpg)

<sub>Player, preview image, tags and embed codes of a video.</sub>

![Block editor with VideoOptimizer blocks and their settings](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-wordpress/main/docs/screenshots/block-editor.jpg)

<sub>The VideoOptimizer blocks in the editor.</sub>

![Product video in the WooCommerce product gallery](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-wordpress/main/docs/screenshots/product-gallery.jpg)

<sub>A product video in the WooCommerce gallery.</sub>

</div>

## Quick start

You need WordPress 6.6 or later, PHP 8.1 or later (with sodium) and a VideoOptimizer account
([free 30-day trial](https://videooptimizer.eu/en/integrations/wordpress)). WooCommerce 8.0+ and Elementor are optional.

1. **Install the plugin.** Download `videooptimizer.zip` from the [latest release](https://github.com/ScaleCommerce/videooptimizer-wordpress/releases), then in WP-Admin go to
   **Plugins → Add New → Upload Plugin**, upload the ZIP and activate it.
2. **Connect your account.** Create an organization API token (`vp_...`) in VideoOptimizer and save it under
   **VideoOptimizer → Settings** (*Save & test*). It needs `library:view` to list videos and `video:create` to upload
   them; add the create, edit and delete permissions for what your team should do in WordPress.
3. **Upload a video** under **VideoOptimizer → Videos**.
4. **Show it:** insert a block from the **VideoOptimizer** category, or choose a video in the box
   "Product videos (VideoOptimizer)" of a product.

## Documentation

| Topic | Content |
|---|---|
| [Working with videos](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/usage.md) | Libraries, upload, media library, WooCommerce, blocks, shortcode, search engines |
| [Configuration](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/configuration.md) | Settings, token permissions, constants, filters and actions |
| [Privacy and data protection](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/privacy.md) | Cookies, storage, connections, data sent by the site |
| [Operations](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/operations.md) | Webhook, page caches, lookup limit, video index, WP-CLI, multisite |
| [Theme integration](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/theming.md) | Player theme, pause button |
| [Troubleshooting](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/troubleshooting.md) | Symptoms, causes, fixes |
| [Development](https://github.com/ScaleCommerce/videooptimizer-wordpress/blob/main/docs/development.md) | Architecture, tests and builds |

VideoOptimizer itself: [documentation](https://videooptimizer.eu/en/docs) · [API](https://api.videooptimizer.eu/)

## Update and uninstall

Read the [upgrade notes](UPGRADE.md) first. Then upload the ZIP of the new release under
**Plugins → Add New → Upload Plugin** and replace the installed version, or with WP-CLI:

```bash
wp plugin install https://github.com/ScaleCommerce/videooptimizer-wordpress/releases/latest/download/videooptimizer.zip --force
```

Clear page and asset caches afterwards.

Deactivating the plugin keeps the settings; videos placed with its blocks are no longer shown, media library videos fall
back to the original files. Deleting the plugin removes its settings including the API token and the video assignments of
posts and products. Your videos stay in your VideoOptimizer account.

## Contributing

Issues and pull requests are welcome at
[github.com/ScaleCommerce/videooptimizer-wordpress](https://github.com/ScaleCommerce/videooptimizer-wordpress/issues).

Sister projects: [videooptimizer-shopware](https://github.com/ScaleCommerce/videooptimizer-shopware) ·
[videooptimizer-sulu](https://github.com/ScaleCommerce/videooptimizer-sulu) ·
[videooptimizer-typo3](https://github.com/ScaleCommerce/videooptimizer-typo3)

## License

[MIT](LICENSE), © [ScaleCommerce GmbH](https://scale.sc/), the company behind VideoOptimizer. Ships
[hls.js](https://github.com/video-dev/hls.js) (Apache License 2.0), see [THIRD-PARTY-NOTICES.txt](THIRD-PARTY-NOTICES.txt).
