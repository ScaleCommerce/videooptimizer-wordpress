[← README](../README.md)

# Privacy and data protection

VideoOptimizer is made for sites that have to follow the GDPR: hosting in the EU, a German contracting party
(ScaleCommerce GmbH, Berlin), no advertising network and no third-party trackers. A data processing agreement (DPA) is
available from VideoOptimizer support.

## Which player is used

The **default player is the hosted VideoOptimizer player** (iframe). You can change it under **VideoOptimizer →
Settings → Default player** to the native player, and each block, shortcode or Elementor widget can override it.

| Where | Player |
|---|---|
| Blocks, shortcode and Elementor widget without their own choice; media library videos (`core/video`, `[video]`, Elementor video); WooCommerce gallery slides and "Video" tab | the *Default player* setting (hosted unless changed) |
| Video list without a detail page (lightbox) | always hosted |
| Background hero | always a native `<video>` |
| WooCommerce hover preview and WooCommerce's own gallery videos | always a native `<video>` |
| Video preview and embed code in WP-Admin | always hosted |

## What happens in the visitor's browser

| | Native player | Hosted player (default) |
|---|---|---|
| Cookies | none | none |
| Browser storage | nothing from VideoOptimizer | technical entries of the player inside its iframe (`nuxt-color-mode`, `vo_tab_id`, `vue-router:scroll`) |
| Connections | `*.videooptimizer.eu` for preview images and video files | `*.videooptimizer.eu` for player, preview images and video files |
| Third parties such as ad networks | none | none |

The behaviour of both players was checked in Chrome in December 2026: cookies, storage and requests listed while a video
played. The plugin's own frontend code uses no cookies, `localStorage` or `sessionStorage`, and its scripts, including
hls.js, are served by your site. You can repeat the check in the developer tools of your browser (Application and
Network).

## Before a visitor presses play

The *Default presentation* setting is "Poster, plays in place". Some elements do not follow it and are **shown directly
by default**, so the hosted player iframe or the video stream loads without a click: **Video with Chapters**, **Video
Detail**, **Background Hero** (always a native video that starts on its own), media library videos delivered in place
of a `core/video`, `[video]` or Elementor video, and WooCommerce's own gallery videos. For Video Detail you can choose a
poster presentation on the element; Video with Chapters and Background Hero are always shown directly.

- **Poster, plays in place / in a lightbox:** the preview image is loaded from VideoOptimizer. No player iframe and no
  video is requested until the click.
- **Shown directly, hosted player:** the player iframe loads when it scrolls into view (immediately with "priority" or
  without JavaScript).
- **Shown directly, native player:** the preview image is loaded, and near the viewport the stream's playlists. Videos
  with "priority" load metadata; autoplaying videos and the background hero start on their own.
- **Video with chapters:** the scene previews are loaded from `api.videooptimizer.eu`, which redirects to the CDN.

Like every image or video from a CDN, these requests transmit the visitor's IP address and browser details to the
delivery network. Name VideoOptimizer in your privacy policy. Cookies that WordPress, WooCommerce or other plugins set
are not affected by this plugin.

If you want nothing at all to be stored, set the default player to **native**, do not override it with the hosted player
in blocks or shortcodes, and give every video list a detail page.

## What your server sends

- **API requests**, with the token for admin actions, without it for the public embed data used while rendering pages.
  Every request identifies the plugin with a `User-Agent` such as
  `VideoOptimizer-WordPress/2.4.3 (WordPress 6.8.1; PHP 8.3.14; +https://www.example.com)`: plugin, WordPress and PHP
  version and the site address. VideoOptimizer uses it to show which plugin versions an organization runs.
- **Media library transfers:** when a media file is sent to VideoOptimizer, the server passes its public URL, or the
  browser uploads the file. Automatic sending of new uploads is off by default.
- **Uploads** go from the editor's browser directly to VideoOptimizer storage.

For the lookup limit of video detail pages and list pages the plugin keeps a short-lived counter on your server, keyed by
a hash of the visitor's IP address.

## API token

The token is stored encrypted on the server. The admin pages talk to VideoOptimizer through your WordPress REST API; for
uploads the browser only receives short-lived presigned URLs.

*This page describes the technology and is not legal advice.*
