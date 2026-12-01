<?php
/**
 * Frontend renderer.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Render;

use ScaleCommerce\VideoOptimizer\Cache\PageCache;
use ScaleCommerce\VideoOptimizer\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders every layout (video, media-split, background-hero, spotlight, video-grid) plus the
 * shared video surface. Blocks, shortcode, Elementor, the core/video replacement and WooCommerce
 * all go through here, so the markup and behaviour are identical everywhere.
 *
 * Players:
 *  - hosted: the VideoOptimizer iframe player (/embed/{uuid}) – themable in the VideoOptimizer app.
 *  - native: a <video> in the page, HLS via Safari or hls.js (lazy-loaded), MP4 fallback.
 * Presentations:
 *  - facade:   poster button, swapped for the player in place on click.
 *  - lightbox: poster button opening a modal player.
 *  - direct:   the player itself; lazily injected once scrolled into view unless "priority".
 */
class Renderer {

	/**
	 * Embed lookups.
	 *
	 * @var EmbedRepository
	 */
	private EmbedRepository $embeds;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Video list pages (null: lists are not available, e.g. in tests that do not need them).
	 *
	 * @var VideoLists|null
	 */
	private ?VideoLists $lists;

	/**
	 * Detail request resolver (null: the detail element cannot show URL videos).
	 *
	 * @var DetailPage|null
	 */
	private ?DetailPage $detail;

	/**
	 * Lists rendered on this page (their cursor argument is numbered).
	 *
	 * @var int
	 */
	private int $list_count = 0;

	/**
	 * UUIDs whose JSON-LD was already printed on this page.
	 *
	 * @var array<string, true>
	 */
	private array $schema_printed = array();

	/**
	 * Posters already preloaded on this page.
	 *
	 * @var array<string, true>
	 */
	private array $poster_preloaded = array();

	/**
	 * Constructor.
	 *
	 * @param EmbedRepository $embeds   Embed lookups.
	 * @param Settings        $settings Settings.
	 * @param Assets          $assets   Asset loader.
	 * @param VideoLists|null $lists    Video list pages.
	 * @param DetailPage|null $detail   Detail request resolver.
	 */
	public function __construct( EmbedRepository $embeds, Settings $settings, Assets $assets, ?VideoLists $lists = null, ?DetailPage $detail = null ) {
		$this->embeds   = $embeds;
		$this->settings = $settings;
		$this->assets   = $assets;
		$this->lists    = $lists;
		$this->detail   = $detail;
	}

	/**
	 * Renders a layout.
	 *
	 * @param string               $layout        One of Attributes::LAYOUTS.
	 * @param array<string, mixed> $raw           Raw attributes (see Attributes::schema()).
	 * @param string               $content       Pre-rendered inner content (InnerBlocks / enclosed shortcode), trusted HTML.
	 * @param string               $wrapper_attrs Extra wrapper attributes (e.g. get_block_wrapper_attributes()), already escaped.
	 */
	public function render( string $layout, array $raw, string $content = '', string $wrapper_attrs = '' ): string {
		if ( ! in_array( $layout, Attributes::LAYOUTS, true ) ) {
			return '';
		}
		$a = Attributes::normalize( $raw );
		if ( '' === $a['presentation'] ) {
			$a['presentation'] = '' !== Attributes::DEFAULT_PRESENTATION[ $layout ] ? Attributes::DEFAULT_PRESENTATION[ $layout ] : $this->settings->string( 'default_presentation' );
		}

		$this->assets->enqueue();

		$html = match ( $layout ) {
			'video'           => $this->layout_video( $a ),
			'media-split'     => $this->layout_media_split( $a, $content ),
			'background-hero' => $this->layout_hero( $a, $content ),
			'spotlight'       => $this->layout_spotlight( $a ),
			'video-grid'      => $this->layout_grid( $a ),
			'video-chapters'  => $this->layout_chapters( $a ),
			'video-list'      => $this->layout_list( $a ),
			'video-detail'    => $this->layout_detail( $a ),
		};
		if ( '' === $html ) {
			return '';
		}

		$classes = 'vo-blocks videooptimizer videooptimizer--' . $layout;
		if ( '' !== $wrapper_attrs ) {
			// Merge our classes into the block wrapper's class attribute.
			if ( preg_match( '/\bclass="([^"]*)"/', $wrapper_attrs ) ) {
				$wrapper_attrs = (string) preg_replace( '/\bclass="([^"]*)"/', 'class="$1 ' . esc_attr( $classes ) . '"', $wrapper_attrs, 1 );
			} else {
				$wrapper_attrs .= ' class="' . esc_attr( $classes ) . '"';
			}

			return '<div ' . $wrapper_attrs . '>' . $html . '</div>';
		}

		return '<div class="' . esc_attr( $classes ) . '">' . $html . '</div>';
	}

	/**
	 * Just the video surface for one uuid (used by the core/video replacement, Woo gallery/tab).
	 *
	 * @param string               $uuid    Video uuid.
	 * @param array<string, mixed> $options presentation, player, autoplay, muted, loop, controls, priority, label, sizes.
	 */
	public function surface_for( string $uuid, array $options = array() ): string {
		$a = Attributes::normalize( array_merge( $options, array( 'uuid' => $uuid ) ) );
		if ( '' === $a['presentation'] ) {
			$a['presentation'] = $this->settings->string( 'default_presentation' );
		}
		$this->assets->enqueue();

		$embed = $this->load_embed( $a['uuid'] );
		if ( null === $embed ) {
			return $this->missing_notice( $a['uuid'] );
		}

		$label = is_string( $options['label'] ?? null ) ? $options['label'] : $a['title'];
		$sizes = is_string( $options['sizes'] ?? null ) ? $options['sizes'] : '100vw';

		return $this->surface( $embed, $a, $label, $sizes, (bool) $a['priority'] );
	}

	/**
	 * Embed lookup that keeps pages with a processing video or a temporary API failure out of page caches.
	 *
	 * @param string $uuid Video uuid ('' when none was chosen).
	 * @return array<string, mixed>|null
	 */
	private function load_embed( string $uuid ): ?array {
		$embed = $this->embeds->get( $uuid );
		if ( '' === $uuid ) {
			return $embed;
		}
		if ( null === $embed ) {
			$failure = $this->embeds->failure( $uuid );
			if ( null !== $failure ) {
				PageCache::report_failure( $failure['status'] );
			}
		} elseif ( ! $embed['playable'] ) {
			PageCache::mark_degraded();
		}

		return $embed;
	}

	/* ---------------------------------------------------------------- Layouts */

	/**
	 * Single video.
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_video( array $a ): string {
		$embed = $this->load_embed( $a['uuid'] );
		if ( null === $embed ) {
			return $this->missing_notice( $a['uuid'] );
		}

		$html = $this->mini( $this->surface( $embed, $a, $a['title'], '(min-width: 1200px) 1200px, 100vw', $a['priority'] ), $embed, $a );
		if ( '' !== $a['caption'] ) {
			$html .= '<figcaption class="vo-caption">' . esc_html( $a['caption'] ) . '</figcaption>';
		}

		return '<figure class="vo-video">' . $html . '</figure>';
	}

	/**
	 * Floating mini player: wraps a directly shown player so the script can pin it to the bottom
	 * right once playback started and it scrolls out of view (CSS only, the player is never moved).
	 *
	 * @param string               $html  Surface markup.
	 * @param array<string, mixed> $embed Normalized embed.
	 * @param array<string, mixed> $a     Attributes.
	 */
	private function mini( string $html, array $embed, array $a ): string {
		if ( empty( $a['miniPlayer'] ) || 'direct' !== $a['presentation'] ) {
			return $html;
		}
		$format = (string) ( $a['format'] ?? '' );
		if ( '' !== $format && in_array( $format, Attributes::FORMATS, true ) ) {
			[ $fw, $fh ] = array_map( 'intval', explode( ':', $format ) );
			$narrow      = $fw < $fh;
		} else {
			$narrow = 'portrait' === $embed['orientation'];
		}

		return sprintf(
			'<div class="vo-mini%1$s" data-vo-mini><div class="vo-mini__box" tabindex="-1">%2$s<button type="button" class="vo-mini__close" aria-label="%3$s"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></button></div></div>',
			$narrow ? ' vo-mini--narrow' : '',
			$html,
			esc_attr__( 'Close mini player', 'videooptimizer' )
		);
	}

	/**
	 * Video next to text.
	 *
	 * @param array<string, mixed> $a       Attributes.
	 * @param string               $content Inner content.
	 */
	private function layout_media_split( array $a, string $content ): string {
		$embed = $this->load_embed( $a['uuid'] );
		$media = null === $embed ? $this->missing_notice( $a['uuid'] ) : $this->surface( $embed, $a, $a['headline'], '(min-width: 820px) 45vw, 100vw', $a['priority'] );

		$body = '' !== trim( $content ) ? $content : $this->text_stack( $a, false );

		return sprintf(
			'<section class="vo-block vo-media-split vo-media-split--%1$s%2$s"><div class="vo-container vo-media-split__grid"><div class="vo-media-split__media">%3$s</div><div class="vo-media-split__body">%4$s</div></div></section>',
			esc_attr( $a['side'] ),
			$a['priority'] ? '' : ' vo-reveal',
			$media,
			$body
		);
	}

	/**
	 * Full-bleed looping background video with overlay text.
	 *
	 * @param array<string, mixed> $a       Attributes.
	 * @param string               $content Inner content.
	 */
	private function layout_hero( array $a, string $content ): string {
		$embed = $this->load_embed( $a['uuid'] );

		$styles = array();
		if ( '' !== $a['headlineColor'] ) {
			$styles[] = '--vo-hero-heading:' . $a['headlineColor'];
		}
		if ( '' !== $a['textColor'] ) {
			$styles[] = '--vo-hero-text:' . $a['textColor'];
		}

		$video = '';
		if ( null !== $embed ) {
			$video = $this->poster_preload( $embed, null, $a['priority'] ) . $this->background_video( $embed, $a['priority'] ) . $this->hero_toggle() . $this->schema( $embed, $a['headline'] );
		} elseif ( '' !== $a['uuid'] ) {
			$video = $this->missing_notice( $a['uuid'] );
		}

		$body = '' !== trim( $content ) ? $content : $this->text_stack( $a, true );

		return sprintf(
			'<section class="vo-block vo-bg-hero vo-bg-hero--%1$s vo-bg-hero--overlay-%2$s"%3$s>%4$s<div class="vo-bg-hero__overlay"></div><div class="vo-container vo-bg-hero__content">%5$s</div></section>',
			esc_attr( $a['height'] ),
			esc_attr( $a['overlay'] ),
			array() !== $styles ? ' style="' . esc_attr( implode( ';', $styles ) ) . '"' : '',
			$video,
			$body
		);
	}

	/**
	 * Centered headline + large video + caption.
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_spotlight( array $a ): string {
		$embed = $this->load_embed( $a['uuid'] );
		$media = null === $embed ? $this->missing_notice( $a['uuid'] ) : $this->surface( $embed, $a, $a['headline'], '(min-width: 1000px) 960px, 100vw', $a['priority'] );

		$html  = '<section class="vo-block vo-spotlight' . ( $a['priority'] ? '' : ' vo-reveal' ) . '"><div class="vo-container vo-spotlight__inner">';
		$html .= '' !== $a['eyebrow'] ? '<span class="vo-eyebrow">' . esc_html( $a['eyebrow'] ) . '</span>' : '';
		$html .= '' !== $a['headline'] ? '<h2 class="vo-heading">' . esc_html( $a['headline'] ) . '</h2>' : '';
		$html .= $media;
		$html .= '' !== $a['caption'] ? '<p class="vo-spotlight__caption">' . esc_html( $a['caption'] ) . '</p>' : '';

		return $html . '</div></section>';
	}

	/**
	 * Grid of videos (lightbox by default).
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_grid( array $a ): string {
		$tiles = '';
		foreach ( $a['items'] as $index => $item ) {
			$embed = $this->load_embed( $item['uuid'] );
			if ( null === $embed ) {
				$tiles .= $this->missing_notice( $item['uuid'] );
				continue;
			}
			$surface = $this->surface( $embed, $a, $item['label'], '(min-width: 900px) 33vw, (min-width: 560px) 50vw, 100vw', $a['priority'] && 0 === $index );
			$tiles  .= '<figure class="vo-grid__item">' . $surface . ( '' !== $item['label'] ? '<figcaption>' . esc_html( $item['label'] ) . '</figcaption>' : '' ) . '</figure>';
		}
		if ( '' === $tiles && '' === $a['headline'] ) {
			return '';
		}

		$html  = '<section class="vo-block vo-grid' . ( $a['priority'] ? '' : ' vo-reveal' ) . '"><div class="vo-container">';
		$html .= '' !== $a['headline'] ? '<h2 class="vo-heading">' . esc_html( $a['headline'] ) . '</h2>' : '';
		$html .= '' !== $a['intro'] ? '<p class="vo-grid__intro">' . esc_html( $a['intro'] ) . '</p>' : '';
		$html .= '<div class="vo-grid__items" style="--vo-grid-columns:' . (int) $a['columns'] . '">' . $tiles . '</div>';

		return $html . '</div></section>';
	}

	/**
	 * Video shown directly plus a row of scene previews; a click starts the video at that scene.
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_chapters( array $a ): string {
		$embed = $this->load_embed( $a['uuid'] );
		if ( null === $embed ) {
			return $this->missing_notice( $a['uuid'] );
		}

		// Scenes only work on a player that is on the page.
		$a['presentation'] = 'direct';
		$html              = $this->mini( $this->surface( $embed, $a, $a['title'], '(min-width: 1200px) 1200px, 100vw', $a['priority'] ), $embed, $a );
		if ( '' !== $a['caption'] ) {
			$html .= '<figcaption class="vo-caption">' . esc_html( $a['caption'] ) . '</figcaption>';
		}

		$list = $this->scene_list( $embed, $a );

		return sprintf(
			'<figure class="vo-video vo-chapters"%1$s>%2$s%3$s</figure>',
			'' !== $list ? self::attrs(
				array(
					'data-vo-chapters'   => true,
					'data-vo-embed-base' => $this->embed_url( $embed['uuid'], $a, false ),
				)
			) : '',
			$html,
			$list
		);
	}

	/**
	 * Cards of the videos of a library, paged with the API cursor (links with a query argument).
	 * A card opens the detail page (video uuid in the URL) or, without one, the lightbox.
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_list( array $a ): string {
		$param = 0 === $this->list_count ? 'vo_cursor' : 'vo_cursor' . $this->list_count;
		++$this->list_count;

		$cursor = self::request_arg( $param );
		$cursor = VideoLists::is_cursor( $cursor ) ? $cursor : null;
		$page   = null === $this->lists ? null : $this->lists->page( $a['libraryId'], $a['tag'], $cursor, (int) $a['perPage'] );
		if ( null === $page ) {
			$failure = null === $this->lists ? null : $this->lists->failure();
			if ( null !== $failure ) {
				PageCache::report_failure( $failure );
				if ( null !== $cursor && TemporaryResponse::is_temporary( $failure ) ) {
					// A follow-up page that cannot be loaded right now: 503, not noindex. A permanent
					// failure (deleted library, rejected request) is not a reason to ask crawlers to retry.
					TemporaryResponse::send();
				}
			}

			return $this->list_notice( null !== $failure ? __( 'The videos are temporarily unavailable.', 'videooptimizer' ) : '' );
		}

		$detail = (int) $a['detailPage'] > 0 && 'publish' === get_post_status( (int) $a['detailPage'] ) ? (string) get_permalink( (int) $a['detailPage'] ) : '';
		$cards  = '';
		foreach ( $page['items'] as $index => $video ) {
			$cards .= $this->card( $video, $detail, 0 === $index && $a['priority'] );
			$cached = $this->embeds->cached( $video['uuid'] );
			if ( null !== $cached && ! $cached['playable'] ) {
				PageCache::mark_degraded();
			}
		}
		// An empty page with a next cursor still shows the link: older ready videos exist.
		if ( '' === $cards && null === $page['next'] && '' === $a['headline'] ) {
			return $this->list_notice( __( 'There are no videos yet.', 'videooptimizer' ) );
		}

		$html  = '<section class="vo-block vo-list' . ( $a['priority'] ? '' : ' vo-reveal' ) . '"><div class="vo-container">';
		$html .= '' !== $a['headline'] ? '<h2 class="vo-heading">' . esc_html( $a['headline'] ) . '</h2>' : '';
		$html .= '' !== $a['intro'] ? '<p class="vo-grid__intro">' . esc_html( $a['intro'] ) . '</p>' : '';
		$html .= '' !== $cards ? '<ul class="vo-list__items" role="list" style="--vo-grid-columns:' . (int) $a['columns'] . '">' . $cards . '</ul>' : '';
		// A cursor the API rejected was dropped (first page shown): no "First page" link on page 1.
		$html .= $this->pagination( $param, $this->lists->cursor_dropped() ? null : $cursor, $page['next'] );

		return $html . '</div></section>';
	}

	/**
	 * One card of the list.
	 *
	 * @param array<string, mixed> $video    Card data (see VideoLists::cards()).
	 * @param string               $detail   Permalink of the detail page ('' = lightbox).
	 * @param bool                 $priority First card above the fold.
	 */
	private function card( array $video, string $detail, bool $priority ): string {
		$title  = '' !== $video['title'] ? $video['title'] : __( 'Video', 'videooptimizer' );
		$embed  = $this->embeds->cached( $video['uuid'] );
		$poster = $embed['poster'] ?? $video['poster'];
		$thumb  = '';
		if ( null !== $poster ) {
			$thumb = '<img' . self::attrs(
				array(
					'class'         => 'vo-poster__img',
					'src'           => $poster,
					'srcset'        => $embed['srcset'] ?? null,
					'sizes'         => null !== ( $embed['srcset'] ?? null ) ? '(min-width: 900px) 33vw, (min-width: 560px) 50vw, 100vw' : null,
					'width'         => 640,
					'height'        => 360,
					'alt'           => '',
					'loading'       => $priority ? 'eager' : 'lazy',
					'decoding'      => 'async',
					'fetchpriority' => $priority ? 'high' : null,
				)
			) . '>';
		}
		$body = '<span class="vo-card__thumb">' . $thumb . self::play_icon()
			. ( null !== $video['duration'] && $video['duration'] > 0 ? '<span class="vo-card__duration">' . esc_html( Scenes::clock( $video['duration'] ) ) . '</span>' : '' )
			. '</span><span class="vo-card__title">' . esc_html( $title ) . '</span>';

		if ( '' !== $detail ) {
			return '<li class="vo-card"><a class="vo-card__link" href="' . esc_url( add_query_arg( array( 'vo_video' => $video['uuid'] ), $detail ) ) . '">' . $body . '</a></li>';
		}

		return '<li class="vo-card"><button type="button" class="vo-card__link" data-vo-player="hosted" data-vo-lightbox="' . esc_url( $this->embed_url( $video['uuid'], array(), true ) ) . '" aria-label="'
			/* translators: %s: video title */
			. esc_attr( sprintf( __( 'Play video: %s', 'videooptimizer' ), $title ) ) . '">' . $body . '</button></li>';
	}

	/**
	 * "First page / Next page" links.
	 *
	 * @param string      $param  Query argument of this list.
	 * @param string|null $cursor Current cursor.
	 * @param string|null $next   Cursor of the next page.
	 */
	private function pagination( string $param, ?string $cursor, ?string $next ): string {
		if ( null === $cursor && null === $next ) {
			return '';
		}
		$base = self::current_url();
		$html = '<nav class="vo-pagination" aria-label="' . esc_attr__( 'Video pages', 'videooptimizer' ) . '">';
		if ( null !== $cursor ) {
			$html .= '<a class="vo-pagination__link" rel="first" href="' . esc_url( remove_query_arg( $param, $base ) ) . '">' . esc_html__( 'First page', 'videooptimizer' ) . '</a>';
		}
		if ( null !== $next ) {
			$html .= '<a class="vo-pagination__link" rel="next" href="' . esc_url( add_query_arg( array( $param => $next ), $base ) ) . '">' . esc_html__( 'Next page', 'videooptimizer' ) . '</a>';
		}

		return $html . '</nav>';
	}

	/**
	 * Editors see why a list is empty; visitors only get a neutral message for failures.
	 *
	 * @param string $message Message for visitors ('' = editors only).
	 */
	private function list_notice( string $message ): string {
		if ( '' !== $message && ! current_user_can( 'edit_posts' ) ) {
			return '<div class="vo-notice vo-notice--public" role="note">' . esc_html( $message ) . '</div>';
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}

		return '<div class="vo-notice" role="note"><strong>VideoOptimizer:</strong> ' . esc_html( '' !== $message ? $message : __( 'The video list could not be loaded. Check the API token and the library. Only editors see this notice.', 'videooptimizer' ) ) . '</div>';
	}

	/**
	 * The video whose uuid is in the URL (`vo_video`), with title and player; without one the
	 * element's default video.
	 *
	 * @param array<string, mixed> $a Attributes.
	 */
	private function layout_detail( array $a ): string {
		$request = null === $this->detail ? null : $this->detail->resolve( $a['libraryId'] );
		if ( null !== $request ) {
			// The URL names the video: it must belong to the organization (and library).
			if ( Ownership::UNAVAILABLE === $request['state'] ) {
				PageCache::mark_degraded();

				return '<div class="vo-notice vo-notice--public" role="note">' . esc_html__( 'This video is temporarily unavailable.', 'videooptimizer' ) . '</div>';
			}
			if ( Ownership::FOUND !== $request['state'] ) {
				return '<div class="vo-notice vo-notice--public" role="note">' . esc_html__( 'This video could not be found.', 'videooptimizer' ) . '</div>';
			}
			$uuid = $request['uuid'];
		} else {
			$uuid = (string) $a['uuid'];
		}

		$embed = $this->load_embed( $uuid );
		if ( null === $embed ) {
			return null === $request ? $this->missing_notice( $uuid ) : '<div class="vo-notice vo-notice--public" role="note">' . esc_html__( 'This video is temporarily unavailable.', 'videooptimizer' ) . '</div>';
		}

		$title = '' !== $embed['title'] ? $embed['title'] : __( 'Video', 'videooptimizer' );
		$html  = '<article class="vo-block vo-detail"><div class="vo-container"><h2 class="vo-heading vo-detail__title">' . esc_html( $title ) . '</h2>';
		$html .= $this->surface( $embed, $a, $title, '(min-width: 1200px) 1200px, 100vw', $a['priority'] );
		$html .= '' !== $a['caption'] ? '<p class="vo-detail__caption">' . esc_html( $a['caption'] ) . '</p>' : '';

		return $html . '</div></article>';
	}

	/**
	 * A query argument of the current request (unslashed string), null when absent.
	 *
	 * @param string $name Argument name.
	 */
	public static function request_arg( string $name ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, validated by every caller.
		$value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : null;

		return $value;
	}

	/**
	 * URL of the current page (base for pagination links): the permalink of a singular page, else
	 * the request path below the site URL (subfolder installs keep working), with the current query
	 * arguments (other lists, WPML's `lang`, …) except the detail video.
	 */
	private static function current_url(): string {
		global $wp;
		$id   = get_queried_object_id();
		$base = $id > 0 && is_singular() ? (string) get_permalink( $id ) : home_url( '/' . ltrim( (string) ( $wp->request ?? '' ), '/' ) );
		$args = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, values are sanitized.
		foreach ( $_GET as $key => $value ) {
			if ( is_string( $key ) && DetailPage::PARAM !== $key && is_string( $value ) && ! self::is_ignored_arg( $key ) ) {
				$args[ sanitize_key( $key ) ] = sanitize_text_field( wp_unslash( $value ) );
			}
		}

		return array() === $args ? $base : add_query_arg( $args, $base );
	}

	/**
	 * Whether a query argument is campaign/click tracking that page caches leave out of their cache
	 * key. It must not end up in paging links: the first visitor's value would be served to everybody.
	 *
	 * @param string $key Argument name.
	 */
	private static function is_ignored_arg( string $key ): bool {
		$key = strtolower( $key );
		if ( str_starts_with( $key, 'utm_' ) ) {
			return true;
		}

		/**
		 * Filters the query arguments (besides `utm_*`) that paging links do not take over from the
		 * current request: tracking parameters that page caches ignore in their cache key.
		 *
		 * @param string[] $names Lower-case argument names.
		 */
		$names = apply_filters(
			'videooptimizer_ignored_query_args',
			array( 'gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', '_gl', 'srsltid', 'mc_cid', 'mc_eid', '_ga', '_ke', 'yclid' )
		);

		return in_array( $key, array_map( 'strtolower', (array) $names ), true );
	}

	/**
	 * The row of scene buttons ('' when the duration is unknown).
	 *
	 * @param array<string, mixed> $embed Normalized embed.
	 * @param array<string, mixed> $a     Attributes.
	 */
	private function scene_list( array $embed, array $a ): string {
		// The exact length (cached embeds from before 2.2.0 only have the rounded one).
		$duration = (float) ( $embed['durationExact'] ?? $embed['duration'] ?? 0 );
		if ( $duration <= 0 ) {
			return '';
		}
		$titles = Scenes::titles( (string) $a['sceneTitles'] );
		$items  = '';
		foreach ( Scenes::indices( (int) $a['scenes'] ) as $position => $frame ) {
			$start = Scenes::start( $duration, $frame );
			$clock = Scenes::clock( $start );
			$title = $titles[ $position ] ?? '';
			$name  = '' !== $title ? $title : sprintf(
				/* translators: %d: scene number */
				__( 'Scene %d', 'videooptimizer' ),
				$position + 1
			);
			$items .= '<li class="vo-scenes__item"><button' . self::attrs(
				array(
					'type'         => 'button',
					'class'        => 'vo-scene',
					'data-vo-seek' => (string) $start,
					// The visible text is the time, then the title: the name starts with it (WCAG 2.5.3).
					'aria-label'   => $clock . ' ' . $name,
				)
			) . '><img' . self::attrs(
				array(
					'class'    => 'vo-scene__img',
					'src'      => Scenes::thumbnail_url( Settings::api_base_url(), $embed['uuid'], $frame ),
					'width'    => 320,
					'height'   => 180,
					'alt'      => '',
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			) . '><span class="vo-scene__time">' . esc_html( $clock ) . '</span>'
				. ( '' !== $title ? '<span class="vo-scene__title">' . esc_html( $title ) . '</span>' : '' )
				. '</button></li>';
		}

		return '<ul class="vo-scenes" role="list" aria-label="' . esc_attr__( 'Scenes', 'videooptimizer' ) . '">' . $items . '</ul>';
	}

	/**
	 * Eyebrow, headline, subline/text and CTA from attributes (when no inner content is given).
	 *
	 * @param array<string, mixed> $a    Attributes.
	 * @param bool                 $hero Hero variant (light eyebrow, subline).
	 */
	private function text_stack( array $a, bool $hero ): string {
		$html  = '' !== $a['eyebrow'] ? '<span class="vo-eyebrow' . ( $hero ? ' vo-eyebrow--light' : '' ) . '">' . esc_html( $a['eyebrow'] ) . '</span>' : '';
		$html .= '' !== $a['headline'] ? '<h2 class="vo-heading">' . esc_html( $a['headline'] ) . '</h2>' : '';
		if ( $hero && '' !== $a['subline'] ) {
			$html .= '<p class="vo-bg-hero__subline">' . esc_html( $a['subline'] ) . '</p>';
		}
		if ( '' !== $a['text'] ) {
			$html .= '<div class="vo-prose">' . wpautop( $a['text'] ) . '</div>';
		}
		if ( '' !== $a['ctaLabel'] && '' !== $a['ctaUrl'] ) {
			$html .= '<a class="vo-btn" href="' . esc_url( $a['ctaUrl'] ) . '">' . esc_html( $a['ctaLabel'] ) . '</a>';
		}

		return $html;
	}

	/* ---------------------------------------------------------------- Surface */

	/**
	 * The shared video surface: poster/facade, lightbox trigger or player.
	 *
	 * @param array<string, mixed> $embed    Normalized embed.
	 * @param array<string, mixed> $a        Attributes (player, presentation, autoplay, …).
	 * @param string               $label    Accessible label / schema name.
	 * @param string               $sizes    <img sizes>.
	 * @param bool                 $priority Above the fold: eager, no lazy injection.
	 */
	private function surface( array $embed, array $a, string $label, string $sizes, bool $priority ): string {
		$player       = in_array( $a['player'], Settings::PLAYERS, true ) ? $a['player'] : $this->settings->string( 'default_player' );
		$player       = in_array( $player, Settings::PLAYERS, true ) ? $player : 'hosted';
		$presentation = $a['presentation'];
		$click        = 'direct' !== $presentation;
		$label        = '' !== $label ? $label : ( '' !== $embed['title'] ? $embed['title'] : __( 'Video', 'videooptimizer' ) );
		$url          = $this->embed_url( $embed['uuid'], $a, $click );

		$frame_attrs = array(
			'class'          => 'vo-frame' . ( null !== $embed['orientation'] ? ' vo-frame--' . $embed['orientation'] : '' ),
			'data-vo-player' => $player,
		);
		$styles      = array();
		$format      = (string) ( $a['format'] ?? '' );
		if ( '' !== $format && in_array( $format, Attributes::FORMATS, true ) ) {
			// "Every format from one video": the chosen ratio wins, the video fills it (cover).
			[ $fw, $fh ]                  = array_map( 'intval', explode( ':', $format ) );
			$frame_attrs['class']         = 'vo-frame vo-frame--fit' . ( $fw < $fh ? ' vo-frame--narrow' : '' );
			$frame_attrs['data-vo-ratio'] = (string) round( $fw / $fh, 4 );
			$styles[]                     = 'aspect-ratio:' . $fw . ' / ' . $fh;
			$styles[]                     = '--vo-focus:' . (int) ( $a['focalX'] ?? 50 ) . '% ' . (int) ( $a['focalY'] ?? 50 ) . '%';
		} elseif ( null !== $embed['width'] && null !== $embed['height'] ) {
			$styles[] = 'aspect-ratio:' . $embed['width'] . ' / ' . $embed['height'];
		}
		$accent = Attributes::safe_color( $embed['theme']['accentColor'] ?? null );
		if ( '' !== $accent ) {
			$styles[] = '--vo-player-accent:' . $accent;
		}
		if ( array() !== $styles ) {
			$frame_attrs['style'] = implode( ';', $styles );
		}

		$scroll  = ! $click && ! empty( $a['scrollPlay'] );
		$poster  = $this->poster_img( $embed, $sizes, $priority );
		$preload = $this->poster_preload( $embed, $click || ( $scroll && 'hosted' === $player ) ? $sizes : null, $priority && ( $click || 'native' === $player || $scroll ) );

		if ( ! $click ) {
			if ( 'native' === $player ) {
				$inner = $this->native_video( $embed, $a, $priority, ! $priority, $label );
			} elseif ( $scroll ) {
				// Play while scrolling: the script injects the player once it is half visible
				// (muted autoplay) or, for visitors who must not get motion, as a plain player.
				$frame_attrs['data-vo-scroll-url']      = $this->embed_url(
					$embed['uuid'],
					array_merge(
						$a,
						array(
							'autoplay' => '1',
							'muted'    => '1',
						)
					),
					false
				);
				$frame_attrs['data-vo-scroll-fallback'] = $url;
				$inner                                  = $poster . '<noscript>' . $this->iframe( $url, $label, false ) . '</noscript>';
			} elseif ( $priority ) {
				$inner = $this->iframe( $url, $label, true );
			} else {
				// Injected by JS once scrolled into view; noscript keeps it working without JS.
				$frame_attrs['data-vo-autoload'] = $url;
				$inner                           = $poster . '<noscript>' . $this->iframe( $url, $label, false ) . '</noscript>';
			}
		} else {
			$trigger_attr = 'lightbox' === $presentation ? 'data-vo-lightbox' : 'data-vo-embed';
			$inner        = sprintf(
				'<button type="button" class="vo-facade" data-vo-player="%1$s" %2$s="%3$s" aria-label="%4$s">%5$s%6$s</button>',
				esc_attr( $player ),
				$trigger_attr,
				esc_url( $url ),
				/* translators: %s: video title */
				esc_attr( sprintf( __( 'Play video: %s', 'videooptimizer' ), $label ) ),
				$poster,
				self::play_icon()
			);
			if ( 'native' === $player ) {
				$inner .= '<div class="vo-native-holder" hidden>' . $this->native_video( $embed, $a, false, false, $label ) . '</div>';
			}
		}

		return $preload . '<div' . self::attrs( $frame_attrs ) . '>' . $inner . '</div>' . $this->schema( $embed, $label );
	}

	/**
	 * Hosted player URL with only the explicitly set player params (unset ones follow the player
	 * theme configured in VideoOptimizer). Click-to-play surfaces autoplay with sound.
	 *
	 * @param string               $uuid  Video uuid.
	 * @param array<string, mixed> $a     Attributes.
	 * @param bool                 $click Opened by a click (facade/lightbox).
	 */
	public function embed_url( string $uuid, array $a, bool $click ): string {
		$query = array();
		foreach ( array( 'autoplay', 'controls', 'loop', 'muted' ) as $param ) {
			$value = (string) ( $a[ $param ] ?? '' );
			if ( '0' === $value || '1' === $value ) {
				$query[ $param ] = $value;
			}
		}
		if ( '' !== (string) ( $a['format'] ?? '' ) ) {
			$query['fit'] = 'cover';
		}
		if ( $click ) {
			// The visitor clicked play: start immediately, with sound unless explicitly muted.
			if ( '0' !== ( $query['autoplay'] ?? '' ) ) {
				$query['autoplay'] = '1';
			}
			if ( ! isset( $query['muted'] ) ) {
				$query['muted'] = '0';
			}
		}

		$url = Settings::embed_base_url() . '/embed/' . rawurlencode( $uuid );

		return array() === $query ? $url : $url . '?' . http_build_query( $query );
	}

	/**
	 * Hosted player iframe.
	 *
	 * @param string $url   Embed URL.
	 * @param string $title Accessible title.
	 * @param bool   $eager Load eagerly.
	 */
	private function iframe( string $url, string $title, bool $eager ): string {
		return sprintf(
			'<iframe src="%1$s" title="%2$s" loading="%3$s" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>',
			esc_url( $url ),
			esc_attr( $title ),
			$eager ? 'eager' : 'lazy'
		);
	}

	/**
	 * Native <video> built from the embed sources (HLS master + MP4/WebM fallbacks). Deferred
	 * (preload=none, no autoplay) unless $eager, so it fetches nothing until played.
	 *
	 * @param array<string, mixed> $embed    Normalized embed.
	 * @param array<string, mixed> $a        Attributes.
	 * @param bool                 $eager    Above the fold: preload + autoplay when requested.
	 * @param bool                 $autoload Play once scrolled into view (direct, non-priority).
	 * @param string               $label    Accessible name (the video title).
	 */
	private function native_video( array $embed, array $a, bool $eager, bool $autoload, string $label ): string {
		$theme    = $embed['theme'];
		$autoplay = self::resolve( $a['autoplay'], ! empty( $theme['autoplay'] ) );
		$muted    = self::resolve( $a['muted'], ! empty( $theme['mutedStart'] ) );
		$loop     = self::resolve( $a['loop'], ! empty( $theme['loopButton'] ) );

		// Play while scrolling (direct players only): muted, started and paused by the script.
		$scroll = ( $eager || $autoload ) && ! empty( $a['scrollPlay'] );
		if ( $scroll ) {
			$autoplay = true;
			$muted    = true;
			$eager    = false;
			$autoload = true;
		}

		$direct = $eager || $autoload;
		// The theme hides the controls only for a video that really starts by itself (muted);
		// otherwise it could not be played. An explicit block setting always wins.
		$theme_controls = ! isset( $theme['controls'] ) || (bool) $theme['controls'] || ! ( $direct && $autoplay );
		$controls       = self::resolve( $a['controls'], $theme_controls );
		// interactive=false (pure design element) only applies to videos that start by themselves
		// and drops the controls, which could not be used anyway.
		// An explicit block `controls` setting wins: then the video stays usable.
		$static   = $direct && $autoplay && '1' !== (string) $a['controls'] && isset( $theme['interactive'] ) && false === $theme['interactive'];
		$controls = $controls && ! $static;
		// Native players never buffer segments before playback: the theme's `auto` is capped at `metadata`.
		$preload = isset( $theme['preload'] ) && 'none' === $theme['preload'] ? 'none' : 'metadata';

		// Native controls cannot hide single buttons; these hints cover what browsers support.
		$controls_list = array();
		if ( isset( $theme['fullscreenButton'] ) && false === $theme['fullscreenButton'] ) {
			$controls_list[] = 'nofullscreen';
		}
		if ( isset( $theme['playbackSpeed'] ) && false === $theme['playbackSpeed'] ) {
			$controls_list[] = 'noplaybackrate';
		}

		$attrs = array(
			'class'                   => 'vo-native' . ( $static ? ' vo-native--static' : '' ),
			'aria-label'              => $label,
			'playsinline'             => true,
			// Deferred players never preload: they fetch nothing until played.
			'preload'                 => $eager ? $preload : 'none',
			'controls'                => $controls,
			'controlslist'            => implode( ' ', $controls_list ),
			'disablepictureinpicture' => isset( $theme['pictureInPicture'] ) && false === $theme['pictureInPicture'],
			'loop'                    => $loop,
			'poster'                  => $embed['poster'],
			'data-hls'                => $embed['hls'],
		);
		if ( $eager && $autoplay ) {
			// Browsers only allow autoplay when muted.
			$attrs['autoplay'] = true;
			$attrs['muted']    = true;
		} elseif ( $muted || ( $autoload && $autoplay ) ) {
			$attrs['muted'] = true;
		}
		if ( $scroll ) {
			$attrs['data-vo-scroll-play'] = true;
		} elseif ( $autoload && $autoplay ) {
			$attrs['data-vo-native-autoload'] = true;
		}
		if ( ! $controls ) {
			// Without controls the video must still be startable by tapping it.
			$attrs['data-vo-tap'] = true;
		}
		// Without native controls the visitor needs a visible, keyboard-reachable way to pause and
		// start (WCAG 2.2.2, 2.1.1); it also stays usable when the theme makes the video static.
		$has_toggle = $direct && ! $controls;
		if ( $has_toggle && $autoplay ) {
			// The site-wide opt-out only covers videos that play by themselves (autoplay, also while
			// scrolling); for the others the button is the only keyboard way to start them.
			$attrs['data-vo-no-toggle'] = $this->no_toggle();
		}

		$sources = '';
		foreach ( $embed['files'] as $file ) {
			$sources .= '<source src="' . esc_url( $file['src'] ) . '" type="' . esc_attr( $file['type'] ) . '">';
		}

		$tracks = '';
		foreach ( (array) ( $embed['tracks'] ?? array() ) as $track ) {
			$tracks .= '<track' . self::attrs(
				array(
					'kind'    => $track['kind'],
					'srclang' => $track['srclang'],
					'label'   => $track['label'],
					'src'     => $track['src'],
					'default' => $track['default'],
				)
			) . '>';
		}
		if ( '' !== $tracks ) {
			// The CDN sends Access-Control-Allow-Origin: *; text tracks need a CORS request.
			$attrs['crossorigin'] = 'anonymous';
		}

		$toggle = $has_toggle ? $this->hero_toggle( true ) : '';

		return '<video' . self::attrs( $attrs ) . '>' . $sources . $tracks . '</video>' . $toggle;
	}

	/**
	 * Muted looping background <video> for the hero. Reduced-motion users only see the poster.
	 *
	 * @param array<string, mixed> $embed    Normalized embed.
	 * @param bool                 $priority Above the fold.
	 */
	private function background_video( array $embed, bool $priority ): string {
		$fallback = null;
		foreach ( $embed['files'] as $file ) {
			// Largest MP4 up to 1080p for browsers without HLS/MSE.
			if ( 'video/mp4' === $file['type'] && ( null === $fallback || ! preg_match( '/(1440|2160)p/', $file['label'] ) ) ) {
				$fallback = $file['src'];
			}
		}

		return '<video' . self::attrs(
			array(
				'class'             => 'vo-bg-hero__video',
				'muted'             => true,
				'loop'              => true,
				'playsinline'       => true,
				'aria-hidden'       => 'true',
				'preload'           => $priority ? 'auto' : 'metadata',
				'poster'            => $embed['poster'],
				'data-hls'          => $embed['hls'],
				'data-mp4'          => $fallback,
				'data-vo-no-toggle' => $this->no_toggle(),
			)
		) . '></video>';
	}

	/**
	 * Whether the pause/play button is switched off site-wide. The frontend script skips every video
	 * inside an element with `data-vo-no-toggle`, so the setting and a theme's own marker on the
	 * video or any ancestor share one check. The button is still rendered and simply stays hidden.
	 */
	private function no_toggle(): bool {
		return ! $this->settings->flag( 'playback_toggle' );
	}

	/**
	 * Pause/play button (WCAG 2.2.2): for the looping background video and for a native player
	 * without controls. Hidden until the frontend script runs, because without it the video does
	 * not play at all (background) or cannot be controlled.
	 *
	 * @param bool $native Button of a native player (not of the hero background).
	 */
	private function hero_toggle( bool $native = false ): string {
		$pause = $native ? __( 'Pause video', 'videooptimizer' ) : __( 'Pause background video', 'videooptimizer' );
		$play  = $native ? __( 'Play video', 'videooptimizer' ) : __( 'Play background video', 'videooptimizer' );

		return '<button' . self::attrs(
			array(
				'type'                  => 'button',
				'class'                 => 'vo-bg-hero__toggle' . ( $native ? ' vo-native__toggle' : '' ),
				'data-vo-hero-toggle'   => $native ? null : true,
				'data-vo-native-toggle' => $native ? true : null,
				'data-label-pause'      => $pause,
				'data-label-play'       => $play,
				'aria-label'            => $pause,
				'hidden'                => true,
			)
		) . '>'
			. '<svg class="vo-bg-hero__toggle-pause" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M7 5h4v14H7zM13 5h4v14h-4z" fill="currentColor"/></svg>'
			. '<svg class="vo-bg-hero__toggle-play" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.5.86l11-6.86a1 1 0 0 0 0-1.72l-11-6.86A1 1 0 0 0 8 5.14z" fill="currentColor"/></svg>'
			. '</button>';
	}

	/**
	 * Responsive poster <img>.
	 *
	 * @param array<string, mixed> $embed    Normalized embed.
	 * @param string               $sizes    Sizes attribute.
	 * @param bool                 $priority Eager + high fetch priority.
	 */
	private function poster_img( array $embed, string $sizes, bool $priority ): string {
		if ( null === $embed['poster'] ) {
			return '';
		}

		return '<img' . self::attrs(
			array(
				'class'         => 'vo-poster__img',
				'src'           => $embed['poster'],
				'srcset'        => $embed['srcset'],
				'sizes'         => null !== $embed['srcset'] ? $sizes : null,
				'width'         => $embed['width'],
				'height'        => $embed['height'],
				'alt'           => '',
				'loading'       => $priority ? 'eager' : 'lazy',
				'decoding'      => 'async',
				'fetchpriority' => $priority ? 'high' : null,
			)
		) . '>';
	}

	/**
	 * Preload hint for the poster of an above-the-fold video, once per page and video. Matches the
	 * poster <img> (srcset and sizes) when given $sizes, otherwise the plain `poster` attribute.
	 *
	 * @param array<string, mixed> $embed    Normalized embed.
	 * @param string|null          $sizes    Sizes attribute of the poster <img>; null for a <video poster>.
	 * @param bool                 $priority Above the fold.
	 */
	private function poster_preload( array $embed, ?string $sizes, bool $priority ): string {
		if ( ! $priority || null === $embed['poster'] || isset( $this->poster_preloaded[ $embed['uuid'] ] ) ) {
			return '';
		}

		/**
		 * Filters whether the poster of an above-the-fold video is preloaded.
		 *
		 * @param bool                 $preload Whether to print the preload link.
		 * @param array<string, mixed> $embed   Normalized embed payload.
		 */
		if ( ! apply_filters( 'videooptimizer_preload_poster', true, $embed ) ) {
			return '';
		}
		$this->poster_preloaded[ $embed['uuid'] ] = true;
		$with_set                                 = null !== $sizes && null !== $embed['srcset'];

		return '<link' . self::attrs(
			array(
				'rel'           => 'preload',
				'as'            => 'image',
				'href'          => $embed['poster'],
				'imagesrcset'   => $with_set ? $embed['srcset'] : null,
				'imagesizes'    => $with_set ? $sizes : null,
				'fetchpriority' => 'high',
			)
		) . '>';
	}

	/**
	 * Schema.org VideoObject JSON-LD, once per video per page.
	 *
	 * @param array<string, mixed> $embed Normalized embed.
	 * @param string               $name  Preferred name.
	 */
	private function schema( array $embed, string $name ): string {
		if ( ! $this->settings->flag( 'schema' ) || isset( $this->schema_printed[ $embed['uuid'] ] ) || null === $embed['poster'] ) {
			return '';
		}
		$this->schema_printed[ $embed['uuid'] ] = true;

		$name = '' !== $name ? $name : $embed['title'];
		$data = array(
			'@context'     => 'https://schema.org',
			'@type'        => 'VideoObject',
			'name'         => '' !== $name ? $name : __( 'Video', 'videooptimizer' ),
			'description'  => '' !== $embed['title'] ? $embed['title'] : $name,
			'thumbnailUrl' => $embed['poster'],
			'embedUrl'     => Settings::embed_base_url() . '/embed/' . rawurlencode( $embed['uuid'] ),
		);
		// The embed's own upload date wins; the post date is the fallback.
		$post_date = $embed['uploadDate'] ?? get_post_time( 'c', true );
		if ( is_string( $post_date ) && '' !== $post_date ) {
			$data['uploadDate'] = $post_date;
		}
		$duration = Embed::iso_duration( $embed['duration'] );
		if ( null !== $duration ) {
			$data['duration'] = $duration;
		}
		$largest = end( $embed['files'] );
		if ( is_array( $largest ) ) {
			$data['contentUrl'] = $largest['src'];
		}

		/**
		 * Filters the schema.org VideoObject printed for a video (return an empty array to skip).
		 *
		 * @param array<string, mixed> $data  JSON-LD data.
		 * @param array<string, mixed> $embed Normalized embed payload.
		 */
		$data = (array) apply_filters( 'videooptimizer_schema', $data, $embed );
		if ( array() === $data ) {
			return '';
		}

		return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
	}

	/**
	 * Visible only to editors: explains why a video is not shown. Visitors get nothing.
	 *
	 * @param string $uuid Video uuid ('' when none was chosen).
	 */
	private function missing_notice( string $uuid ): string {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		$message = '' === $uuid
			? __( 'No video selected yet.', 'videooptimizer' )
			/* translators: %s: video uuid */
			: sprintf( __( 'The video %s could not be loaded (deleted, or VideoOptimizer is unreachable). Only editors see this notice.', 'videooptimizer' ), $uuid );

		return '<div class="vo-notice" role="note"><strong>VideoOptimizer:</strong> ' . esc_html( $message ) . '</div>';
	}

	/**
	 * Tri-state ('' | '1' | '0') to bool with a fallback for ''.
	 *
	 * @param mixed $value    Tri-state value.
	 * @param bool  $fallback Value for ''.
	 */
	private static function resolve( mixed $value, bool $fallback ): bool {
		return '1' === $value ? true : ( '0' === $value ? false : $fallback );
	}

	/**
	 * Builds an escaped attribute string; true renders a boolean attribute, null/false/'' skip it.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	public static function attrs( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value || ( '' === $value && 'alt' !== $name ) ) {
				continue;
			}
			if ( true === $value ) {
				$out .= ' ' . $name;
				continue;
			}
			$value = (string) $value;
			$out  .= ' ' . $name . '="' . ( in_array( $name, array( 'src', 'poster', 'href', 'data-hls', 'data-mp4', 'data-vo-autoload', 'data-vo-scroll-url', 'data-vo-scroll-fallback' ), true ) ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}

		return $out;
	}

	/**
	 * Play button icon.
	 */
	public static function play_icon(): string {
		return '<span class="vo-poster__play" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.5.86l11-6.86a1 1 0 0 0 0-1.72l-11-6.86A1 1 0 0 0 8 5.14z" fill="currentColor"/></svg></span>';
	}
}
