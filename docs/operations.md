[← README](../README.md)

# Operations

## Webhook

In the VideoOptimizer app, create a webhook (Organization → Webhooks) for `video.ready` and `video.failed` that points to `https://your-site/wp-json/videooptimizer/v1/webhook`, and paste its secret into the plugin settings. Requests are verified with HMAC and protected against replay. The site must be publicly reachable. Without a webhook, WP-Cron checks processing media library videos every 5 minutes.

## Page caches

When videos change, the published posts that contain their uuid (blocks, shortcodes, Elementor data, WooCommerce product and variation videos) are purged in WP Rocket, W3 Total Cache, LiteSpeed Cache, WP Super Cache, Speed Optimizer (SiteGround) and the Cloudflare plugin, once at the end of the request and in a single call. The whole site is purged for videos in template parts, reusable blocks or widgets, videos linked to a media library item (core/video, `[video]`, galleries and media widgets reference the attachment, not the uuid), videos on more than 100 pages, more than 20 changed videos at once, and when the API token changes. A whole-site purge runs at once, at most one per minute; others within that minute share one follow-up (WP-Cron; with `DISABLE_WP_CRON` run it from a system cron). LiteSpeed Cache queues purges made during cron or after output and sends them with the next response. Nothing is searched if no page cache is active; hook `videooptimizer_purge_video( $uuid, $post_ids, $all )` to purge a custom cache or CDN (`$uuid` is '' for a site-wide purge that concerns no single video, such as a token change; `$all` is true whenever the whole site is purged). Pages with a processing video or any API failure except "not found" (temporary errors, rate limit, token or permission problems) are sent to page caches as uncacheable (`DONOTCACHEPAGE`; LiteSpeed Cache gets a 60 s TTL instead); deleted videos stay cacheable.

## Lookup limit

Without a usable ownership index (see [Video detail at scale](#video-detail-at-scale)), a video uuid (`?vo_video=`) or list cursor (`?vo_cursor=`) from the URL that is not cached yet costs one API call. Such lookups (and list pages with a new cursor, with or without the index) share a pool of 30 a minute for the whole site (setting "Video lookups per minute, whole site", 1 to 1000), and one client may use at most 10 of them a minute (setting "per visitor", 1 to 1000); beyond that the visitor sees "temporarily unavailable" for their own request (a page or post answers with status 503) and the pool is untouched. The client is `REMOTE_ADDR` (IPv6: its /64 prefix). Behind a proxy or CDN `REMOTE_ADDR` is the proxy, so return the visitor's address from the filter `videooptimizer_client_ip` (only from a header your proxy sets and only for requests that really came from it), the filter expects one address (of a comma-separated list the first entry is used). Example that trusts the CDN header only for requests from the CDN's own addresses (replace the list with your proxy's addresses):

```php
add_filter( 'videooptimizer_client_ip', function ( $ip ) {
	$proxies = array( '198.51.100.10', '198.51.100.11' ); // Your proxy / CDN addresses.
	if ( in_array( $ip, $proxies, true ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	}
	return $ip;
} );
```

A video verified as yours is remembered for 24 hours (a change in VideoOptimizer or a webhook drops it), "not found" for five minutes.

## Video detail at scale

A video detail page (`?vo_video=<uuid>`) must only show videos of your organization. Instead of one API call per unknown uuid, the plugin keeps an **ownership index**: a snapshot of every video of the token's organization (uuid, library, ready or not), built from `GET /videos` (100 per page, all libraries; 1,000 videos are 10 API calls). With a fresh, complete index a detail page needs **no API call at all**: a uuid in it is found, one that is not in it answers 404 (and `noindex`), so crawlers and random uuids cannot use up the lookup limit.

- **Refresh**: a WP-Cron event every 15 minutes (setting "Index refresh interval", 5 to 1440 minutes), never inside a visitor's request. A first build is requested in the background as soon as the token is set. "Rebuild now" on the settings page and `wp videooptimizer index` build it at once; `wp videooptimizer index --status` shows the count, build time and whether it is complete. A build takes at most 20 seconds and 200 pages (20,000 videos); beyond that the index is *incomplete*: it still confirms the videos it holds, but an unknown uuid is verified with a per-uuid lookup (and the lookup limit) as before, and a warning is written to the PHP error log once a day. Only one build runs at a time; a failed build keeps the previous index, is logged (at most hourly) and its reason (for example a plan or permission message from the API) is shown on the settings page.
- **Sites with `DISABLE_WP_CRON`**: WP-Cron does not run, so run the refresh from a system cron, for example every 15 minutes: `*/15 * * * * cd /path/to/wordpress && wp videooptimizer index --quiet` (or `wp cron event run --due-now` every minute). The command exits with 0 when another build is already running. The API token needs the permission `library:view` (the list endpoint); without it the build fails and detail pages keep using per-uuid lookups. On multisite every site has its own settings, token, index and cron event: run the command per site (`--url=<site>`) or `wp site list --field=url | xargs -I% wp --url=% videooptimizer index --quiet`.
- **Freshness**: an index older than twice the interval counts as missing (per-uuid lookups with the limit, a refresh is requested). The index is kept in the non-autoloaded option `videooptimizer_ownership_index` (about 50 bytes per video, so 10,000 videos are well below 1 MB), so an object cache flush does not drop it, and it belongs to one API token.
- **Updates in between**: webhooks (`video.ready` and `video.failed` are what VideoOptimizer sends; `video.deleted` is handled should it ever arrive, so a video deleted outside WordPress leaves the index with the next refresh) and changes in the admin (upload, URL import, edit, delete, deleting or re-encoding a library) update the index at once. A video uploaded without a webhook is not in the index until the next refresh (up to the interval) and answers 404 until then (404 pages send no-cache headers; a page cache that ignores them may keep its own 404 lifetime); a "not found" verdict cached for it is replaced by the index as soon as it knows the video, otherwise it expires after five minutes.
- **Settings and uninstall**: the interval and the two lookup limits are on the settings page (Video detail pages). Deactivating the plugin removes the cron events; deleting it removes the index option.

## API outages

Embed data is cached (1 hour when ready, 60 seconds while processing or after an error) and requested with a 3-second timeout. After an outage, embeds fail fast for 60 seconds.

## WP-CLI

- `wp videooptimizer index [--status]`
- `wp videooptimizer status`
- `wp videooptimizer token set <token>` / `wp videooptimizer token delete`
- `wp videooptimizer videos`
- `wp videooptimizer send <attachment-id>…`
- `wp videooptimizer sync`
- `wp videooptimizer flush [<uuid>]`
