<?php
/**
 * HTTP answer for temporarily unavailable pages.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Render;

use ScaleCommerce\VideoOptimizer\Api\ApiException;
use ScaleCommerce\VideoOptimizer\Cache\PageCache;

defined( 'ABSPATH' ) || exit;

/**
 * A temporary state of a video page (API outage, rate limit, exhausted lookup budget, video not
 * ready) answers 503 with `Retry-After: 60` and no noindex: crawlers retry later and keep the page.
 * `noindex` and 404 are for a verified "not found" only. The status is a header, so it can only be
 * set until the first output; list pages with a visitor-chosen cursor are therefore buffered from
 * the start of the template (watch()), because their failure is known only while the content renders.
 */
final class TemporaryResponse {

	public const RETRY_AFTER = 60;

	/**
	 * Hooks registration.
	 */
	public static function register_hooks(): void {
		add_action( 'template_redirect', array( self::class, 'watch' ), 1 );
	}

	/**
	 * Buffers the page when a list cursor is in the URL, so a failed lookup can still change the status.
	 */
	public static function watch(): void {
		if ( ! is_singular() || headers_sent() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only the names of the arguments are looked at.
		foreach ( array_keys( $_GET ) as $key ) {
			if ( is_string( $key ) && str_starts_with( $key, 'vo_cursor' ) ) {
				ob_start();

				return;
			}
		}
	}

	/**
	 * Whether a failed lookup is temporary (API unreachable, rate limit, server error). Anything
	 * else (404 deleted library, a rejected request) stays as it is and is not retried by crawlers.
	 *
	 * @param int $status API status (0 = transport error).
	 */
	public static function is_temporary( int $status ): bool {
		return ApiException::UNREACHABLE === $status || 429 === $status || $status >= 500;
	}

	/**
	 * Answers 503 with Retry-After (when no output has been sent yet) and keeps the page out of caches.
	 * Only real page requests: admin, AJAX, REST, feeds, embeds and previews are left alone.
	 */
	public static function send(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_embed() || is_preview() ) {
			return;
		}
		PageCache::mark_degraded();
		if ( headers_sent() ) {
			return;
		}
		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: ' . self::RETRY_AFTER );
	}
}
