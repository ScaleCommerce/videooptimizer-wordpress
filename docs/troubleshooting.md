[← README](../README.md)

# Troubleshooting

| Symptom | Cause / fix |
|---|---|
| "VideoOptimizer is not connected yet" | No token, or the WP salts changed. Enter the token again. |
| 401 / "token is invalid" | The token was revoked or has expired. Create a new **organization** token. |
| 403 "plan limit" | The plan (for example the trial) limits libraries or videos. Upgrade, or delete unused videos. |
| Uploads/poster disabled for a library | The library is delivery-only (`media_managed: false`). |
| A video shows the original file | It is still processing. Webhook or cron will pick it up, or run `wp videooptimizer sync`. |
| A video is missing on the page | Deleted in VideoOptimizer. Editors see a notice, visitors see nothing. |
| Media library transfer fails on a protected site | Set *Transfer method* to *Always upload from the browser*. |
| Blocks or the admin page do not load | WordPress older than 6.6. Update WordPress. |
| Hosted player stays empty | Allow `https://player.videooptimizer.eu` in your Content-Security-Policy (`frame-src`) and in consent tools. |
| Scene previews are missing | Allow `https://api.videooptimizer.eu` and the CDN hosts in `img-src`. |
| Detail page answers 404 for a new upload | The ownership index does not know it yet: set up the webhook, click "Rebuild now" or wait for the next refresh. |
| "The library could not be loaded, so nothing was saved" | The API could not be reached while saving library encoding settings. Try again. |
