[← README](../README.md)

# Working with videos

## First steps

1. **VideoOptimizer → Settings**: paste an organization API token (VideoOptimizer app → Organization → API tokens), then click *Save & test*. Pick a default library, player and presentation. See [Configuration](configuration.md).
2. **VideoOptimizer → Videos**: upload or import videos, then click one to change its poster, player defaults or copy its embed code.
3. **Editors**:
   - **Block editor**: insert one of the *VideoOptimizer* blocks. *Video + Text* and *Background Hero* use regular inner blocks for their text.
   - **Shortcode**: `[videooptimizer uuid="…"]`. Every block attribute works as a shortcode attribute, for example `layout="media-split" player="native" presentation="lightbox" autoplay="1" cta_url="/shop"`.
   - **Elementor**: use the *VideoOptimizer* widget.
4. **Media library**: *Send to VideoOptimizer* is available as a row action, bulk action and in the attachment details. On public https sites the server hands over the file URL. Locally or behind a password, the browser uploads the file instead.
5. **WooCommerce**: use the *Product videos (VideoOptimizer)* box on the product edit screen for gallery videos, the tab video and the hover preview. Each variation has an additional *Variation video* field.
6. **Webhook (optional)**: see [Operations](operations.md#webhook).

## The admin pages

- **Videos**: upload by drag and drop (presigned, directly to storage) or import from a URL, search, filter by tag, open a video to rename it, choose a poster frame or upload a custom poster, set player defaults, add subtitles, tags and metadata, and copy the embed code. The storage and bandwidth savings are shown here too.
- **Libraries** (administrators): create, rename and delete libraries and set their encoding settings.

## Libraries, codecs and resolutions

A library bundles videos with the same encoding settings (**VideoOptimizer → Libraries → Encoding settings**).

- **Adding** a codec or resolution applies to new uploads. Existing videos get it when you re-encode them; the plugin offers this when you save.
- **Removing** one deletes its files from all videos of the library as soon as you save, including videos already in use. The admin page names what is deleted and asks first. The files only come back when you select the option again and re-encode the videos.
- **Encoding quality** `performance` keeps files small, `quality` uses a higher bitrate at roughly 2.5 to 3 times the file size and CDN traffic. Existing videos follow after "Re-encode all qualities" (forced, 5 per hour).
- Only what you change is sent. An option somebody else added in the meantime is kept.
- A library without a stored resolution list uses all resolutions.
- Add-ons your organization has not unlocked are shown but cannot be selected, unless the library already uses them. A library without a stored resolution list cannot be narrowed while such a resolution stays selected: untick it.
- Deleting a library deletes all of its videos.

## Media library

*Send to VideoOptimizer* is available per file and as a bulk action. Once a video is ready, `core/video` blocks, `[video]` shortcodes and Elementor video widgets are delivered via VideoOptimizer; your content stays unchanged and the original file is served until then. After you delete a linked media file, the plugin asks whether to delete the video in VideoOptimizer too and lists the pages and products that still use it. Under Settings you can instead always keep videos, or always delete unused ones.

## WooCommerce

- Product videos in the gallery, after the images or after the first one. They work with FlexSlider, zoom and PhotoSwipe, and pause when you swipe away.
- One video per variation: the gallery jumps to it when the shopper selects that variation.
- WooCommerce's own gallery videos (feature "Product gallery videos", classic gallery and the *Product Gallery* block): once a media library video has been sent to VideoOptimizer and is ready, it is delivered from VideoOptimizer, with adaptive HLS and the VideoOptimizer poster.
- A "Video" product tab.
- Muted hover previews in shop and category grids (devices with a mouse, not with `prefers-reduced-motion`).

## Content elements

| Element | Block / shortcode `layout` | What it does |
|---|---|---|
| Video with chapters | `video-chapters` | The video shown directly plus 3–10 scene previews (the video's thumbnails). A click starts the video at that scene. Options: `scenes` (3–10, default 5), `scene_titles` (one per line, or separated by `\|` in a shortcode), `player`. |
| Video list | `video-list` | Cards of the ready videos of a library (`library`), optionally filtered by `tag`, `per_page` per page (1–48), `columns`. Paged with "First page / Next page" links (`?vo_cursor=…`; the links keep other query arguments such as WPML's `lang`, but not `utm_*`, `gclid`, `fbclid` and the other tracking parameters page caches ignore, see the filter `videooptimizer_ignored_query_args`). A card opens the page set in `detail_page` (page id) with the video in the URL, or a lightbox without one. |
| Video detail | `video-detail` | Shows the video named in `?vo_video=<uuid>` with its title, player and JSON-LD; the page title, a meta description and the canonical URL come from the video. A video named in the URL is shown only if it belongs to your organization (checked with the API token) and, with a `library` set on the element, to that library; anything else answers 404 without a title. While the video cannot be checked or is not ready (API outage, rate limit, lookup limit, still processing) the page answers 503 with `Retry-After: 60`, shows "temporarily unavailable", has no video title and no `noindex`; the same holds on pages and posts with a video list whose `vo_cursor` cannot be loaded right now (a permanent failure such as a deleted library does not answer 503). With Yoast SEO or Rank Math the title, description and canonical go through their filters. Without the argument it shows the default video (`uuid`). Switch off the meta description with the `videooptimizer_detail_meta` filter. |

Options for the video (and video + text) element:

- **Format** (`format`): `16:9`, `9:16`, `1:1`, `4:5`, `21:9` or original. The video fills the chosen ratio (native: `object-fit: cover`; hosted player: `fit=cover`). `focal_x` / `focal_y` (0–100) set the focal point of native video and poster; the hosted player always crops from the centre. 9:16 and 4:5 are limited to 420 px width.
- **Play while scrolling** (`scroll_play="1"`, direct players): starts muted when the video is half visible, pauses when it leaves, a visitor's pause sticks. Never autoplays with `prefers-reduced-motion` or Save-Data.
- **Floating mini player** (`mini_player="1"`, direct players; video and chapters): once started and scrolled out of view, the player is pinned to the bottom right (screens from 600 px) with a close button. Only CSS changes, the player is never moved, so playback continues. It pins only after the visitor started the video (not for autoplay or play-while-scrolling); Escape closes it, with a hosted player use the close button (keys inside the iframe do not reach the page).

The scene previews load `https://api.videooptimizer.eu/api/v1/videos/{uuid}/thumbnails/{n}` (public, redirects to the CDN): allow it in a strict `img-src` Content-Security-Policy. Video lists use the list endpoint (cached for five minutes, cleared when a video changes) and pages that contain a list are purged from page caches whenever any video changes.

## Search engines

Videos rendered by the plugin's elements are described as schema.org `VideoObject` (JSON-LD), once per video and page, when they have a poster image. Give videos real titles, the title ends up in the markup. For videos that should be found on their own, use a video list with a video detail page. The setting "schema.org VideoObject" or the filter `videooptimizer_schema` controls the markup.
