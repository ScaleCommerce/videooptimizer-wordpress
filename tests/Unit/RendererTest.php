<?php
/**
 * Renderer output.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Unit;

use Brain\Monkey\Functions;
use ScaleCommerce\VideoOptimizer\Cache\PageCache;
use ScaleCommerce\VideoOptimizer\Render\Assets;
use ScaleCommerce\VideoOptimizer\Render\Embed;
use ScaleCommerce\VideoOptimizer\Render\EmbedRepository;
use ScaleCommerce\VideoOptimizer\Render\Renderer;
use ScaleCommerce\VideoOptimizer\Settings\Settings;
use ScaleCommerce\VideoOptimizer\Settings\TokenCipher;

final class RendererTest extends TestCase {

	private const UUID = 'e7ab89b1-b74f-42fd-b2a9-53bfe1d492a8';

	/**
	 * Embed payload returned by the fake repository (null = missing video).
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $embed;

	private Renderer $renderer;

	protected function set_up(): void {
		parent::set_up();

		$this->embed = Embed::normalize(
			self::UUID,
			array(
				'title'      => 'Demo <b>Film</b>',
				'duration'   => 90,
				'resolution' => '1080x1920',
				'poster'     => 'https://cdn.example/poster.jpg',
				'theme'      => array(
					'accentColor' => '#C72876',
					'controls'    => true,
				),
				'sources'    => array(
					array(
						'src'  => 'https://cdn.example/hls/master.m3u8',
						'type' => 'application/vnd.apple.mpegurl',
					),
					array(
						'src'   => 'https://cdn.example/720p.mp4',
						'type'  => 'video/mp4',
						'label' => '720p',
					),
				),
			)
		);

		$embeds = $this->createMock( EmbedRepository::class );
		$embeds->method( 'get' )->willReturnCallback( fn () => $this->embed );
		$embeds->method( 'failure' )->willReturnCallback( fn () => $this->failure );
		$assets = $this->createMock( Assets::class );
		$assets->expects( $this->any() )->method( 'enqueue' );

		$this->renderer = new Renderer( $embeds, new Settings( new TokenCipher( 'k' ) ), $assets );
	}

	public function test_facade_with_hosted_player(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID ) );

		$this->assertStringContainsString( 'class="vo-blocks videooptimizer videooptimizer--video"', $html );
		$this->assertStringContainsString( 'data-vo-embed="https://player.videooptimizer.eu/embed/' . self::UUID . '?autoplay=1&#038;muted=0"', $html );
		$this->assertStringContainsString( 'aspect-ratio:1080 / 1920', $html );
		$this->assertStringContainsString( 'vo-frame--portrait', $html );
		$this->assertStringContainsString( '--vo-player-accent:#C72876', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( '<b>', $html, 'title must be escaped' );
	}

	public function test_format_sets_the_ratio_and_fills_the_frame(): void {
		$html = $this->renderer->render(
			'video',
			array(
				'uuid'    => self::UUID,
				'format'  => '9:16',
				'focalX'  => 30,
				'focalY'  => 70,
				'player'  => 'native',
			)
		);

		$this->assertStringContainsString( 'aspect-ratio:9 / 16', $html );
		$this->assertStringNotContainsString( 'aspect-ratio:1080 / 1920', $html );
		$this->assertStringContainsString( '--vo-focus:30% 70%', $html );
		$this->assertStringContainsString( 'vo-frame--fit', $html );
		$this->assertStringContainsString( 'vo-frame--narrow', $html );
		$this->assertStringContainsString( 'data-vo-ratio="0.5625"', $html );
		$this->assertStringContainsString( 'fit=cover', $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'format' => '1:1' ) ) );
	}

	public function test_original_format_changes_nothing(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID ) );

		$this->assertStringNotContainsString( 'vo-frame--fit', $html );
		$this->assertStringNotContainsString( 'fit=cover', $html );
		$this->assertStringNotContainsString( '--vo-focus', $html );
		$this->assertStringContainsString( 'vo-frame--portrait', $html );
	}

	public function test_wide_and_square_formats_are_not_narrowed(): void {
		foreach ( array( '16:9', '1:1', '21:9' ) as $format ) {
			$html = $this->renderer->render( 'media-split', array( 'uuid' => self::UUID, 'format' => $format ) );
			$this->assertStringContainsString( 'vo-frame--fit', $html );
			$this->assertStringNotContainsString( 'vo-frame--narrow', $html );
		}
	}

	public function test_scroll_play_native_is_deferred_muted_and_driven_by_the_script(): void {
		foreach ( array( false, true ) as $priority ) {
			$html = $this->renderer->render(
				'video',
				array(
					'uuid'         => self::UUID,
					'player'       => 'native',
					'presentation' => 'direct',
					'scrollPlay'   => true,
					'priority'     => $priority,
				)
			);

			$this->assertStringContainsString( 'data-vo-scroll-play', $html );
			$this->assertStringContainsString( 'preload="none"', $html, 'no segments before playback' );
			$this->assertStringContainsString( ' muted', $html );
			$this->assertStringNotContainsString( ' autoplay', $html, 'the script starts it, honouring reduced motion' );
			$this->assertStringNotContainsString( 'data-vo-native-autoload', $html );
		}
	}

	public function test_scroll_play_hosted_has_urls_for_the_script_and_no_early_iframe(): void {
		$html = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'player'       => 'hosted',
				'presentation' => 'direct',
				'scrollPlay'   => true,
				'priority'     => true,
			)
		);

		$this->assertStringContainsString( 'data-vo-scroll-url="https://player.videooptimizer.eu/embed/' . self::UUID . '?autoplay=1&#038;muted=1"', $html );
		$this->assertStringContainsString( 'data-vo-scroll-fallback="https://player.videooptimizer.eu/embed/' . self::UUID . '"', $html );
		$this->assertStringNotContainsString( 'data-vo-autoload', $html );
		$this->assertSame( 1, substr_count( $html, '<iframe' ), 'only the noscript fallback' );
		$this->assertStringContainsString( 'vo-poster__img', $html );
	}

	public function test_scroll_play_is_ignored_for_click_to_play_presentations(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'presentation' => 'facade', 'scrollPlay' => true ) );

		$this->assertStringNotContainsString( 'data-vo-scroll', $html );
	}

	public function test_mini_player_wraps_a_direct_player_with_a_close_button(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'presentation' => 'direct', 'miniPlayer' => true, 'priority' => true ) );

		$this->assertStringContainsString( '<div class="vo-mini vo-mini--narrow" data-vo-mini><div class="vo-mini__box" tabindex="-1"><div class="vo-frame', $html );
		$this->assertStringContainsString( 'class="vo-mini__close" aria-label="Close mini player"', $html );

		$wide = $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'presentation' => 'direct', 'miniPlayer' => true, 'format' => '16:9' ) );
		$this->assertStringContainsString( 'class="vo-mini" data-vo-mini', $wide );
	}

	public function test_mini_player_needs_a_direct_presentation(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'presentation' => 'lightbox', 'miniPlayer' => true ) );

		$this->assertStringNotContainsString( 'vo-mini', $html );
	}

	public function test_chapters_render_the_player_directly_and_the_scene_row(): void {
		$html = $this->renderer->render( 'video-chapters', array( 'uuid' => self::UUID, 'scenes' => 3, 'player' => 'native' ) );

		$this->assertStringContainsString( 'videooptimizer--video-chapters', $html );
		$this->assertStringContainsString( '<video', $html, 'the player is shown directly' );
		$this->assertStringNotContainsString( 'vo-facade', $html );
		// 90 s: frames 0, 5, 9 at 8, 49, 81 s.
		$this->assertSame( 3, substr_count( $html, 'class="vo-scene"' ) );
		$this->assertStringContainsString( 'data-vo-seek="8"', $html );
		$this->assertStringContainsString( 'data-vo-seek="49"', $html );
		$this->assertStringContainsString( 'data-vo-seek="81"', $html );
		$this->assertStringContainsString( 'aria-label="00:49 Scene 2"', $html );
		$this->assertStringContainsString( 'src="https://api.videooptimizer.eu/api/v1/videos/' . self::UUID . '/thumbnails/5"', $html );
		$this->assertStringContainsString( 'width="320" height="180" alt="" loading="lazy" decoding="async"', $html );
		$this->assertStringContainsString( 'data-vo-embed-base="https://player.videooptimizer.eu/embed/' . self::UUID . '"', $html );
	}

	public function test_scene_times_use_the_exact_duration(): void {
		// 87.9 s rounds to 88, whose first frame would be at 8 s; the encoder sampled floor( 87.9 / 11 ) = 7.
		$this->embed = Embed::normalize( self::UUID, array( 'duration' => 87.9, 'poster' => 'https://cdn.example/p.jpg', 'sources' => array( array( 'src' => 'https://cdn.example/a/720p.mp4', 'type' => 'video/mp4', 'label' => '720p' ) ) ) );
		$html        = $this->renderer->render( 'video-chapters', array( 'uuid' => self::UUID, 'scenes' => 10 ) );

		$this->assertStringContainsString( 'data-vo-seek="7"', $html );
		$this->assertStringNotContainsString( 'data-vo-seek="8"', $html );
	}

	public function test_images_always_carry_an_empty_alt(): void {
		$poster = $this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
		$scenes = $this->renderer->render( 'video-chapters', array( 'uuid' => self::UUID ) );

		$this->assertStringContainsString( 'class="vo-poster__img"', $poster );
		$this->assertSame( substr_count( $poster, '<img' ), substr_count( $poster, ' alt=""' ) );
		$this->assertSame( substr_count( $scenes, '<img' ), substr_count( $scenes, ' alt=""' ) );
	}

	public function test_chapters_use_scene_titles_and_the_hosted_player(): void {
		$html = $this->renderer->render(
			'video-chapters',
			array(
				'uuid'        => self::UUID,
				'scenes'      => 4,
				'sceneTitles' => "Intro\nThe <b>demo</b>",
				'player'      => 'hosted',
			)
		);

		$this->assertStringContainsString( 'aria-label="00:08 Intro"', $html );
		$this->assertStringContainsString( 'aria-label="00:32 The demo"', $html );
		$this->assertStringContainsString( 'aria-label="00:57 Scene 3"', $html );
		$this->assertStringContainsString( '<span class="vo-scene__title">Intro</span>', $html );
		$this->assertStringContainsString( 'data-vo-autoload="https://player.videooptimizer.eu/embed/' . self::UUID . '"', $html );
	}

	public function test_chapters_without_a_known_duration_show_only_the_video(): void {
		$this->embed['duration']      = null;
		$this->embed['durationExact'] = null;
		$html                         = $this->renderer->render( 'video-chapters', array( 'uuid' => self::UUID ) );

		$this->assertStringNotContainsString( 'vo-scene', $html );
		$this->assertStringNotContainsString( 'data-vo-chapters', $html );
		$this->assertStringContainsString( 'vo-frame', $html );
	}

	public function test_chapters_support_the_mini_player(): void {
		$html = $this->renderer->render( 'video-chapters', array( 'uuid' => self::UUID, 'miniPlayer' => true ) );

		$this->assertStringContainsString( 'data-vo-mini', $html );
	}

	public function test_json_ld_uses_the_embed_upload_date_when_present(): void {
		Functions\when( 'get_post_time' )->justReturn( '2020-01-01T00:00:00+00:00' );
		$this->embed['uploadDate'] = '2026-05-04T10:00:00Z';

		$this->assertStringContainsString( '"uploadDate":"2026-05-04T10:00:00Z"', $this->renderer->render( 'video', array( 'uuid' => self::UUID ) ) );
	}

	public function test_json_ld_is_printed_once_and_escaped(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID ) ) . $this->renderer->render( 'video', array( 'uuid' => self::UUID ) );

		$this->assertSame( 1, substr_count( $html, 'application/ld+json' ) );
		$this->assertStringContainsString( '"duration":"PT1M30S"', $html );
		$this->assertStringContainsString( '\\u003Cb\\u003E', $html );
	}

	public function test_native_lightbox_prerenders_hidden_video(): void {
		$html = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'player'       => 'native',
				'presentation' => 'lightbox',
			)
		);

		$this->assertStringContainsString( 'data-vo-lightbox=', $html );
		$this->assertStringContainsString( '<div class="vo-native-holder" hidden><video class="vo-native" aria-label="Demo &lt;b&gt;Film&lt;/b&gt;" playsinline preload="none" controls', $html );
		$this->assertStringContainsString( 'data-hls="https://cdn.example/hls/master.m3u8"', $html );
		$this->assertStringContainsString( '<source src="https://cdn.example/720p.mp4" type="video/mp4">', $html );
	}

	public function test_direct_hosted_is_lazy_injected_unless_priority(): void {
		$lazy     = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'presentation' => 'direct',
				'controls'     => '0',
			)
		);
		$priority = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'presentation' => 'direct',
				'priority'     => true,
			)
		);

		$this->assertStringContainsString( 'data-vo-autoload="https://player.videooptimizer.eu/embed/' . self::UUID . '?controls=0"', $lazy );
		$this->assertStringContainsString( '<noscript><iframe', $lazy );
		$this->assertMatchesRegularExpression( '~^<div[^>]*><figure class="vo-video"><div[^>]*><iframe src="https://player.videooptimizer.eu/embed/' . self::UUID . '" [^>]*loading="eager"~', $priority );
		$this->assertStringContainsString( 'fetchpriority', $this->renderer->render( 'spotlight', array( 'uuid' => self::UUID, 'priority' => true ) ) );
	}

	public function test_native_direct_autoplay_is_muted(): void {
		$html = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'player'       => 'native',
				'presentation' => 'direct',
				'autoplay'     => '1',
				'priority'     => true,
			)
		);

		$this->assertStringContainsString( 'preload="metadata"', $html );
		$this->assertStringContainsString( ' autoplay muted', $html );
	}

	/**
	 * Renders a direct native video with the given theme keys merged into the embed theme.
	 *
	 * @param array<string, mixed> $theme Theme keys.
	 * @param array<string, mixed> $extra Extra attributes.
	 */
	private function native_with_theme( array $theme, array $extra = array() ): string {
		$this->embed['theme'] = array_merge( $this->embed['theme'], $theme );

		return $this->renderer->render(
			'video',
			array_merge(
				array(
					'uuid'         => self::UUID,
					'player'       => 'native',
					'presentation' => 'direct',
					'priority'     => true,
				),
				$extra
			)
		);
	}

	public function test_theme_preload_applies_to_above_the_fold_video(): void {
		$this->assertStringContainsString( 'preload="metadata"', $this->native_with_theme( array( 'preload' => 'metadata' ) ) );
		$this->assertStringContainsString( 'preload="metadata"', $this->native_with_theme( array( 'preload' => 'auto' ) ), 'auto is capped' );
		$this->assertStringContainsString( 'preload="none"', $this->native_with_theme( array( 'preload' => 'none' ) ) );
		$this->assertStringContainsString( 'preload="metadata"', $this->native_with_theme( array( 'preload' => 'bogus' ) ) );
	}

	public function test_theme_preload_never_wakes_a_deferred_video(): void {
		$html = $this->native_with_theme( array( 'preload' => 'auto' ), array( 'priority' => false ) );

		$this->assertStringContainsString( 'preload="none"', $html );
	}

	public function test_theme_interactive_false_makes_an_autoplaying_video_static(): void {
		$html = $this->native_with_theme(
			array(
				'interactive' => false,
				'autoplay'    => true,
			)
		);

		$this->assertStringContainsString( 'class="vo-native vo-native--static"', $html );
	}

	public function test_a_direct_native_video_without_controls_gets_a_visible_toggle(): void {
		$auto = $this->native_with_theme(
			array(
				'controls' => false,
				'autoplay' => true,
			)
		);
		$this->assertStringContainsString( 'data-vo-native-toggle', $auto );
		$this->assertStringContainsString( 'class="vo-bg-hero__toggle vo-native__toggle"', $auto );
		$this->assertStringContainsString( 'data-label-pause="Pause video" data-label-play="Play video" aria-label="Pause video"', $auto );
		$this->assertMatchesRegularExpression( '#</video><button type="button"[^>]*data-vo-native-toggle#', $auto, 'next to the video, inside the frame' );

		$static = $this->native_with_theme(
			array(
				'interactive' => false,
				'autoplay'    => true,
			)
		);
		$this->assertStringContainsString( 'vo-native--static', $static );
		$this->assertStringContainsString( 'data-vo-native-toggle', $static, 'a design element stays pausable' );

		$off = $this->native_with_theme( array(), array( 'controls' => '0' ) );
		$this->assertStringContainsString( 'data-vo-native-toggle', $off, 'a video without controls must be startable by keyboard' );
	}

	public function test_players_with_controls_or_behind_a_facade_have_no_toggle(): void {
		$this->assertStringNotContainsString( 'data-vo-native-toggle', $this->native_with_theme( array() ) );
		$this->assertStringNotContainsString(
			'data-vo-native-toggle',
			$this->native_with_theme( array(), array( 'presentation' => 'facade', 'controls' => '0' ) ),
			'the player behind a facade is started by the visitor'
		);
	}

	public function test_every_native_video_has_an_accessible_name(): void {
		$direct = $this->native_with_theme( array() );
		$this->assertStringContainsString( 'aria-label="Demo &lt;b&gt;Film&lt;/b&gt;"', $direct, 'the video title' );

		$this->embed['title'] = '';
		$this->assertStringContainsString( 'aria-label="Video"', $this->native_with_theme( array() ), 'fallback without a title' );
		$this->embed['title'] = 'Demo <b>Film</b>';

		$facade = $this->native_with_theme( array(), array( 'presentation' => 'facade' ) );
		$this->assertMatchesRegularExpression( '#<div class="vo-native-holder" hidden><video[^>]* aria-label="[^"]+"#', $facade, 'the player shown after the click' );

		$lightbox = $this->native_with_theme( array(), array( 'presentation' => 'lightbox' ) );
		$this->assertMatchesRegularExpression( '#<div class="vo-native-holder" hidden><video[^>]* aria-label="[^"]+"#', $lightbox );
	}

	public function test_theme_interactive_false_without_autoplay_stays_usable(): void {
		$html = $this->native_with_theme( array( 'interactive' => false ) );

		$this->assertStringNotContainsString( 'vo-native--static', $html );
	}

	public function test_explicit_controls_win_over_interactive_false(): void {
		$html = $this->native_with_theme(
			array(
				'interactive' => false,
				'autoplay'    => true,
			),
			array( 'controls' => '1' )
		);

		$this->assertStringContainsString( ' controls', $html );
		$this->assertStringNotContainsString( 'vo-native--static', $html );
	}

	public function test_static_video_has_no_controls_even_when_the_theme_shows_them(): void {
		$html = $this->native_with_theme(
			array(
				'interactive' => false,
				'autoplay'    => true,
				'controls'    => true,
			)
		);

		$this->assertStringContainsString( 'vo-native--static', $html );
		$this->assertStringNotContainsString( ' controls', $html );
	}

	public function test_theme_hides_controls_only_for_a_video_that_autoplays(): void {
		$plain = $this->native_with_theme( array( 'controls' => false ) );
		$this->assertStringContainsString( ' controls', $plain, 'no autoplay: the visitor needs the controls' );

		$auto = $this->native_with_theme(
			array(
				'controls' => false,
				'autoplay' => true,
			)
		);
		$this->assertStringNotContainsString( ' controls', $auto );

		$explicit = $this->native_with_theme( array( 'controls' => true ), array( 'controls' => '0' ) );
		$this->assertStringNotContainsString( ' controls', $explicit, 'the block setting wins' );
	}

	public function test_theme_buttons_map_to_native_controls(): void {
		$html = $this->native_with_theme(
			array(
				'fullscreenButton' => false,
				'playbackSpeed'    => false,
				'pictureInPicture' => false,
			)
		);

		$this->assertStringContainsString( 'controlslist="nofullscreen noplaybackrate"', $html );
		$this->assertStringContainsString( ' disablepictureinpicture', $html );
	}

	public function test_default_theme_adds_no_control_hints(): void {
		$html = $this->native_with_theme( array() );

		$this->assertStringNotContainsString( 'controlslist', $html );
		$this->assertStringNotContainsString( 'disablepictureinpicture', $html );
	}

	public function test_native_player_renders_subtitle_tracks_with_cors(): void {
		$this->embed['tracks'] = array(
			array(
				'src'     => 'https://cdn.example/subs/de.vtt?v=2',
				'srclang' => 'de',
				'label'   => 'Deutsch',
				'kind'    => 'captions',
				'default' => true,
			),
			array(
				'src'     => 'https://cdn.example/subs/en.vtt',
				'srclang' => 'en',
				'label'   => 'English "EN"',
				'kind'    => 'subtitles',
				'default' => false,
			),
		);
		$html                  = $this->native_with_theme( array() );

		$this->assertStringContainsString( ' crossorigin="anonymous"', $html );
		$this->assertStringContainsString( '<track kind="captions" srclang="de" label="Deutsch" src="https://cdn.example/subs/de.vtt?v=2" default>', $html );
		$this->assertStringContainsString( '<track kind="subtitles" srclang="en" label="English &quot;EN&quot;" src="https://cdn.example/subs/en.vtt">', $html );
	}

	public function test_native_lightbox_video_carries_tracks_too(): void {
		$this->embed['tracks'] = array(
			array(
				'src'     => 'https://cdn.example/subs/de.vtt',
				'srclang' => 'de',
				'label'   => 'Deutsch',
				'kind'    => 'subtitles',
				'default' => false,
			),
		);
		$html                  = $this->renderer->render(
			'video',
			array(
				'uuid'         => self::UUID,
				'player'       => 'native',
				'presentation' => 'lightbox',
			)
		);

		$this->assertStringContainsString( '<track kind="subtitles" srclang="de"', $html );
	}

	public function test_native_player_without_tracks_has_no_crossorigin(): void {
		$html = $this->native_with_theme( array() );

		$this->assertStringNotContainsString( 'crossorigin', $html );
		$this->assertStringNotContainsString( '<track', $html );
	}

	public function test_priority_facade_preloads_the_responsive_poster(): void {
		$this->embed['srcset'] = 'https://cdn.example/p480.jpg 480w, https://cdn.example/p1280.jpg 1280w';
		$html                  = $this->renderer->render(
			'video',
			array(
				'uuid'     => self::UUID,
				'priority' => true,
			)
		);

		$this->assertStringContainsString(
			'<link rel="preload" as="image" href="https://cdn.example/poster.jpg" imagesrcset="https://cdn.example/p480.jpg 480w, https://cdn.example/p1280.jpg 1280w" imagesizes="(min-width: 1200px) 1200px, 100vw" fetchpriority="high">',
			$html
		);
	}

	public function test_poster_is_preloaded_once_per_video(): void {
		$once = $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'priority' => true ) ) . $this->renderer->render( 'video', array( 'uuid' => self::UUID, 'priority' => true ) );

		$this->assertSame( 1, substr_count( $once, 'rel="preload"' ) );
	}

	public function test_lazy_surfaces_do_not_preload_the_poster(): void {
		$this->assertStringNotContainsString( 'rel="preload"', $this->renderer->render( 'video', array( 'uuid' => self::UUID ) ) );
	}

	public function test_priority_native_video_preloads_the_plain_poster(): void {
		$this->assertStringContainsString( '<link rel="preload" as="image" href="https://cdn.example/poster.jpg" fetchpriority="high">', $this->native_with_theme( array() ) );
	}

	public function test_priority_hero_preloads_the_plain_poster(): void {
		$hero = $this->renderer->render(
			'background-hero',
			array(
				'uuid'     => self::UUID,
				'priority' => true,
			)
		);

		$this->assertStringContainsString( '<link rel="preload" as="image" href="https://cdn.example/poster.jpg" fetchpriority="high">', $hero );
	}

	public function test_hero_renders_a_pause_button_hidden_until_scripts_run(): void {
		$html = $this->renderer->render( 'background-hero', array( 'uuid' => self::UUID ) );

		$this->assertStringContainsString( '<button type="button" class="vo-bg-hero__toggle" data-vo-hero-toggle data-label-pause="Pause background video" data-label-play="Play background video" aria-label="Pause background video" hidden>', $html );
	}

	public function test_pause_button_is_on_by_default_without_an_opt_out_marker(): void {
		$hero   = $this->renderer->render( 'background-hero', array( 'uuid' => self::UUID ) );
		$native = $this->native_with_theme(
			array(
				'controls' => false,
				'autoplay' => true,
			)
		);

		$this->assertStringContainsString( 'data-vo-hero-toggle', $hero );
		$this->assertStringContainsString( 'data-vo-native-toggle', $native );
		$this->assertStringNotContainsString( 'data-vo-no-toggle', $hero );
		$this->assertStringNotContainsString( 'data-vo-no-toggle', $native );
	}

	public function test_switching_the_pause_button_off_marks_the_videos_for_the_script(): void {
		$this->options[ Settings::OPTION ] = array( 'playback_toggle' => false );

		$hero = $this->renderer->render( 'background-hero', array( 'uuid' => self::UUID ) );
		$this->assertMatchesRegularExpression( '#<video class="vo-bg-hero__video"[^>]* data-vo-no-toggle>#', $hero );

		$native = $this->native_with_theme(
			array(
				'controls' => false,
				'autoplay' => true,
			)
		);
		$this->assertMatchesRegularExpression( '#<video class="vo-native"[^>]* data-vo-no-toggle[ >]#', $native );

		$this->assertMatchesRegularExpression(
			'#<video class="vo-native"[^>]* data-vo-no-toggle[ >]#',
			$this->native_with_theme( array(), array( 'priority' => false ) ),
			'autoplay once scrolled into view'
		);
		$this->assertMatchesRegularExpression(
			'#<video class="vo-native"[^>]* data-vo-no-toggle[ >]#',
			$this->native_with_theme( array( 'autoplay' => false ), array( 'scrollPlay' => true, 'controls' => '0' ) ),
			'play while scrolling'
		);

		$this->assertStringNotContainsString(
			'data-vo-no-toggle',
			$this->native_with_theme( array( 'controls' => true ) ),
			'a player with controls has no button to suppress'
		);
	}

	public function test_switching_the_pause_button_off_keeps_it_for_a_video_that_does_not_play_by_itself(): void {
		$this->options[ Settings::OPTION ] = array( 'playback_toggle' => false );

		$html = $this->native_with_theme( array( 'autoplay' => false ), array( 'controls' => '0' ) );

		$this->assertStringNotContainsString( 'autoplay', $html );
		$this->assertStringContainsString( 'data-vo-native-toggle', $html );
		$this->assertStringNotContainsString( 'data-vo-no-toggle', $html, 'the button is the only keyboard way to start it (WCAG 2.1.1)' );
	}

	public function test_the_pause_button_setting_defaults_to_on_and_is_saved_as_a_flag(): void {
		$settings = new Settings( new TokenCipher( 'k' ) );
		$this->assertTrue( $settings->flag( 'playback_toggle' ) );

		$settings->update( array( 'playback_toggle' => 'false' ) );
		$this->assertFalse( $settings->flag( 'playback_toggle' ) );
		$this->assertStringContainsString( 'data-vo-no-toggle', $this->renderer->render( 'background-hero', array( 'uuid' => self::UUID ) ) );

		$settings->update( array( 'playback_toggle' => true ) );
		$this->assertTrue( $settings->flag( 'playback_toggle' ) );
		$this->assertStringNotContainsString( 'data-vo-no-toggle', $this->renderer->render( 'background-hero', array( 'uuid' => self::UUID ) ) );
	}

	public function test_hero_without_a_video_has_no_pause_button(): void {
		$this->embed = null;

		$this->assertStringNotContainsString( 'vo-bg-hero__toggle', $this->renderer->render( 'background-hero', array( 'headline' => 'Hi' ) ) );
	}

	/**
	 * Failure the fake repository reports for a missing video.
	 *
	 * @var array{status: int, outage: bool}|null
	 */
	private ?array $failure = null;

	public function test_processing_and_temporarily_failed_videos_flag_the_page(): void {
		PageCache::reset_degraded();
		$this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
		$this->assertFalse( PageCache::is_degraded(), 'a healthy video does not' );

		$this->embed = Embed::normalize( self::UUID, array( 'title' => 'Processing' ) );
		$this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
		$this->assertTrue( PageCache::is_degraded(), 'video without playable sources' );

		PageCache::reset_degraded();
		$this->embed   = null;
		$this->failure = array(
			'status' => 500,
			'outage' => false,
		);
		$this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
		$this->assertTrue( PageCache::is_degraded(), 'temporary failure' );
	}

	public function test_token_and_rate_limit_failures_flag_the_page(): void {
		foreach ( array( 401, 403, 429, 0 ) as $status ) {
			PageCache::reset_degraded();
			$this->embed   = null;
			$this->failure = array(
				'status' => $status,
				'outage' => false,
			);
			$this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
			$this->assertTrue( PageCache::is_degraded(), (string) $status );
		}
	}

	public function test_deleted_videos_and_empty_blocks_stay_cacheable(): void {
		PageCache::reset_degraded();
		$this->embed   = null;
		$this->failure = array(
			'status' => 404,
			'outage' => false,
		);
		$this->renderer->render( 'video', array( 'uuid' => self::UUID ) );
		$this->assertFalse( PageCache::is_degraded(), 'a deleted video is stable' );

		$this->renderer->render( 'video', array( 'uuid' => '' ) );
		$this->assertFalse( PageCache::is_degraded(), 'an empty block is an editor problem' );
	}

	public function test_hero_validates_colors_and_cta(): void {
		$html = $this->renderer->render(
			'background-hero',
			array(
				'uuid'          => self::UUID,
				'headline'      => 'Hello',
				'headlineColor' => '#ff0000;background:url(x)',
				'textColor'     => '#00ff00',
				'ctaLabel'      => 'Go',
				'ctaUrl'        => 'javascript:alert(1)',
			)
		);

		$this->assertStringContainsString( 'style="--vo-hero-text:#00ff00"', $html );
		$this->assertStringNotContainsString( 'background:url', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( 'vo-btn', $html );
		$this->assertStringContainsString( 'class="vo-bg-hero__video" muted loop playsinline', $html );
		$this->assertStringContainsString( 'data-mp4="https://cdn.example/720p.mp4"', $html );
	}

	public function test_inner_content_replaces_text_stack(): void {
		$html = $this->renderer->render(
			'media-split',
			array(
				'uuid'     => self::UUID,
				'headline' => 'Ignored',
				'side'     => 'right',
			),
			'<h2>From blocks</h2>'
		);

		$this->assertStringContainsString( 'vo-media-split--right', $html );
		$this->assertStringContainsString( '<h2>From blocks</h2>', $html );
		$this->assertStringNotContainsString( 'Ignored</h2>', $html );
	}

	public function test_grid_renders_each_item(): void {
		$html = $this->renderer->render(
			'video-grid',
			array(
				'items'   => array(
					array(
						'uuid'  => self::UUID,
						'label' => 'One',
					),
					array(
						'uuid'  => self::UUID,
						'label' => 'Two',
					),
				),
				'columns' => 2,
			)
		);

		$this->assertSame( 2, substr_count( $html, 'class="vo-grid__item"' ) );
		$this->assertSame( 2, substr_count( $html, 'data-vo-lightbox=' ) );
		$this->assertStringContainsString( '--vo-grid-columns:2', $html );
	}

	public function test_wrapper_attributes_are_merged(): void {
		$html = $this->renderer->render( 'video', array( 'uuid' => self::UUID ), '', 'class="wp-block-videooptimizer-video alignwide" id="x"' );

		$this->assertStringStartsWith( '<div class="wp-block-videooptimizer-video alignwide vo-blocks videooptimizer videooptimizer--video" id="x">', $html );
	}

	public function test_missing_video_renders_nothing_for_visitors_and_notice_for_editors(): void {
		$this->embed = null;

		$this->assertSame( '', $this->renderer->render( 'video', array( 'uuid' => self::UUID ) ) );

		Functions\when( 'current_user_can' )->justReturn( true );
		$this->assertStringContainsString( 'vo-notice', $this->renderer->render( 'video', array( 'uuid' => self::UUID ) ) );
	}

	public function test_unknown_layout(): void {
		$this->assertSame( '', $this->renderer->render( 'carousel', array( 'uuid' => self::UUID ) ) );
	}
}
