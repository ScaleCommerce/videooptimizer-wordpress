[← README](../README.md)

# Theme integration

## Player theme in the native player

The theme of the organization/library/video (VideoOptimizer app) is applied to the native player as far as the browser's own controls allow. Block attributes override it.

| Theme key | Native player |
|---|---|
| `controls` | `controls` attribute; `false` only applies to videos that autoplay (muted), otherwise the visitor could not start them |
| `autoplay`, `mutedStart` | autoplay (always muted) / muted start |
| `loopButton` | `loop` |
| `preload` | `none` stays `none`; `auto` and `metadata` become `metadata` for above-the-fold videos (native players never buffer segments before playback); deferred videos never preload. Only a prioritised background hero buffers eagerly |
| `interactive: false` | `pointer-events: none`, no controls (unless the block sets `controls` explicitly), only for videos that autoplay directly |
| controls off (theme or `controls="0"`) on a directly shown video | a visible pause/play button (keyboard reachable, label switches "Pause video" / "Play video") in the bottom right corner of the video, also with `interactive: false` |
| `fullscreenButton`, `playbackSpeed` | `controlslist="nofullscreen noplaybackrate"` |
| `pictureInPicture` | `disablepictureinpicture` |
| `accentColor` | `--vo-player-accent` (controls, focus ring) |

Subtitles uploaded in VideoOptimizer appear as `<track>` elements (the video gets `crossorigin="anonymous"`); the viewer picks them in the browser's subtitle menu, the default track starts shown.

Other keys (`controlBarBg`, `playButton*`, `bigPlayButton`, `qualitySelector`, `volumeControl`, `timeDisplay`) have no native equivalent and are ignored; use the VideoOptimizer player for them.

The VideoOptimizer player (iframe) applies the whole theme itself.

## Pause/play button

Moving content that starts by itself and runs longer than five seconds needs a way to pause it (WCAG 2.2.2). The plugin therefore adds a visible, keyboard-reachable pause/play button to the looping background video of the Background Hero and to directly shown native players without controls.

If your theme brings its own control, switch the button off:

- **Site-wide**: setting "Show a pause/play button on autoplaying videos" (Defaults). The plugin then renders `data-vo-no-toggle` on the videos that play by themselves: the hero background and native players without controls that autoplay (also "Play while scrolling"). A native player without controls that does not autoplay keeps its button, because it is the only keyboard way to start it (WCAG 2.1.1). The setting only marks markup the plugin renders; video markup of your own must carry the attribute itself.
- **Per video or per area**: add the attribute `data-vo-no-toggle` to the `<video>` or to any ancestor element in your theme's markup, for example a section, a wrapper or `<body>`. It suppresses the button regardless of the setting. The attribute works by its presence, its value is ignored: `data-vo-no-toggle="false"` opts out as well; remove the attribute to keep the button.

```html
<body data-vo-no-toggle> … </body>
<section class="hero" data-vo-no-toggle> … </section>
```

The videos still autoplay, loop and pause when they scroll out of view; only the button is left out.

**Your own control**: on background heroes, "Play while scrolling" players and players with the plugin's button, any pause the plugin did not cause itself (your control calling `video.pause()`, media keys) counts as the visitor's, and the plugin sets `data-vo-user-paused` on the `<video>`. The plugin never starts a video automatically while it carries the attribute: no autoplay when its source is attached, no resume when it scrolls back into view, no restart after a stream fallback. Playing the video again (any `play` event) removes the attribute. Set `data-vo-user-paused` yourself when your control pauses a video that has not started yet (no `pause` event fires then), and remove it, or simply call `video.play()`, when your control starts it again. Like `data-vo-no-toggle` it works by its presence.

```js
// Theme control: pause, also before the video ever played.
video.setAttribute( 'data-vo-user-paused', '' );
video.pause();
// Theme control: play again.
video.removeAttribute( 'data-vo-user-paused' );
video.play();
```

When the button is off, your theme must provide another way to pause moving content that plays longer than five seconds (WCAG 2.2.2). Without the button a background hero that does not start by itself (`prefers-reduced-motion`, or autoplay blocked by the browser) only shows its poster until your theme's control starts it.
