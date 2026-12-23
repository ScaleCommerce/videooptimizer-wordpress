[← README](../README.md)

# Configuration

## API token

Create an **organization** API token in the VideoOptimizer app (Organization → API tokens) and save it under **VideoOptimizer → Settings** (*Save & test*). It is stored encrypted (libsodium, key derived from the WordPress salts) and is never sent to the browser. If the salts change, enter the token again. Alternatively, pin it in `wp-config.php`: `define( 'VIDEOOPTIMIZER_API_TOKEN', 'vp_…' );`

Permissions of the token: `library:view` to list videos and `video:create` to upload them; add the create, edit and delete permissions for what your team should do in WordPress (for example `video:edit` for subtitles, tags and metadata, `library:edit` for subtitle languages and library settings).

## Who may do what in WordPress

| Capability | Allows |
|---|---|
| `upload_files` | browse, upload, import and edit videos, use them in content |
| `manage_options` | settings, libraries, subtitle languages |
| `delete_others_posts` | delete videos |

The filter `videooptimizer_capability` changes this.

## Settings

| Setting | Default | Notes |
|---|---|---|
| Library for new uploads | first media-managed library | used for media library transfers |
| Default player | VideoOptimizer player | `hosted` (iframe) or `native` |
| Default presentation | Poster, plays in place | `facade`, `lightbox`, `direct` |
| Deliver optimized media library videos | on | core/video, `[video]`, Elementor video |
| Send new uploads automatically | off | server-side on public sites, otherwise queued for the browser |
| Transfer method | automatic | force browser uploads for protected sites |
| When a linked media file is deleted | ask | `ask`, `keep`, or `delete` (only if unused). Videos still in use are never deleted without asking. |
| WooCommerce gallery / position / tab / hover | on / after images / on / on | |
| Video lookups per minute, whole site / per visitor | 30 / 10 | 1 to 1000, see [Operations](operations.md#lookup-limit) |
| Index refresh interval | 15 minutes | 5 to 1440, see [Operations](operations.md#video-detail-at-scale) |
| schema.org VideoObject | on | filter `videooptimizer_schema` |
| Pause/play button on autoplaying videos | on | background heroes and native players without controls; see [Theme integration](theming.md#pauseplay-button) |

**Constants**:
- `VIDEOOPTIMIZER_API_TOKEN`
- `VIDEOOPTIMIZER_API_BASE_URL`, `VIDEOOPTIMIZER_EMBED_BASE_URL` (staging)

**Filters**:
- `videooptimizer_capability`
- `videooptimizer_api_base_url`, `videooptimizer_embed_base_url`
- `videooptimizer_schema`
- `videooptimizer_core_video_options`
- `videooptimizer_enqueue_early`
- `videooptimizer_preload_poster`
- `videooptimizer_cache_degraded_pages`, `videooptimizer_shared_post_types`

**Actions**: `videooptimizer_webhook`, `videooptimizer_purge_video`.
