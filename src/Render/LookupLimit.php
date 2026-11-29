<?php
/**
 * Limit for lookups driven by query strings.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Render;

use ScaleCommerce\VideoOptimizer\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A visitor can make the site ask the API about any uuid or cursor by editing the URL. New
 * (uncached) lookups of that kind share one pool a minute for the whole site (setting, default
 * MAX_PER_MINUTE), and one client may use at most its share of them (setting, default MAX_PER_CLIENT), so a single client cannot use up the pool
 * of everybody else. Beyond its limit a caller answers "temporarily unavailable" (never a cacheable
 * 404) without calling the API; a client over its own share does not consume the pool.
 *
 * The client is `REMOTE_ADDR` (IPv6: its /64 prefix). Behind a proxy or CDN return the visitor's
 * address from the `videooptimizer_client_ip` filter.
 */
final class LookupLimit {

	// Defaults; the limits are settings (Settings::lookup_budget_site() / lookup_budget_client()).
	public const MAX_PER_MINUTE = 30;
	public const MAX_PER_CLIENT = 10;
	public const KEY            = 'videooptimizer_lookup_rate';

	/**
	 * Takes one lookup from the client's share and from the pool.
	 *
	 * @return bool False when the client's share or the pool of this minute is used up.
	 */
	public static function reserve(): bool {
		$client_key = self::KEY . '_' . self::client_key();
		if ( self::used( $client_key ) >= Settings::lookup_budget_client() || self::used( self::KEY ) >= Settings::lookup_budget_site() ) {
			return false;
		}
		self::count( $client_key );
		self::count( self::KEY );

		return true;
	}

	/**
	 * Key of the requesting client: a hash of its IP address (IPv6 as /64 prefix).
	 */
	public static function client_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client's IP address for the per-client lookup limit. Sites behind a proxy or
		 * CDN return the visitor's address from the header their proxy sets (and only trust it when
		 * the request really came from that proxy); `REMOTE_ADDR` would be the proxy for everybody.
		 * One address is expected; if the value is a comma-separated list, its first entry is used.
		 *
		 * @param string $ip Address from `REMOTE_ADDR` ('' when unknown).
		 */
		$ip = (string) apply_filters( 'videooptimizer_client_ip', $ip );

		// A header such as X-Forwarded-For can hold a list: the first entry is the client.
		$ip = trim( explode( ',', $ip )[0] );

		$packed = '' === $ip ? false : @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input is a normal case.
		if ( false !== $packed && 16 === strlen( $packed ) ) {
			// IPv4-mapped (::ffff:a.b.c.d) is the IPv4 client; any other IPv6 address counts as its /64.
			$packed = str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ? substr( $packed, 12 ) : substr( $packed, 0, 8 );
		}

		return substr( md5( false === $packed ? 'unknown' : $packed ), 0, 16 );
	}

	/**
	 * Lookups counted for a key in this minute.
	 *
	 * @param string $key Counter name.
	 */
	private static function used( string $key ): int {
		if ( self::object_cache() ) {
			return (int) wp_cache_get( $key, 'videooptimizer' );
		}

		return (int) get_transient( $key );
	}

	/**
	 * Whether a persistent object cache offers atomic counters.
	 */
	private static function object_cache(): bool {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}

	/**
	 * Increments a counter that expires one minute after its first lookup. Never deletes and
	 * recreates it: with an object cache the increment is atomic (add + incr), otherwise the
	 * transient is overwritten (a concurrent request can at worst miscount by one).
	 *
	 * @param string $key Counter name.
	 */
	private static function count( string $key ): void {
		if ( self::object_cache() ) {
			wp_cache_add( $key, 0, 'videooptimizer', MINUTE_IN_SECONDS );
			wp_cache_incr( $key, 1, 'videooptimizer' );

			return;
		}
		$count = (int) get_transient( $key );
		if ( 0 === $count ) {
			set_transient( $key, 1, MINUTE_IN_SECONDS );

			return;
		}
		// Keeps the window of the first lookup: only the counter changes.
		$timeout = (int) get_option( '_transient_timeout_' . $key, 0 );
		set_transient( $key, $count + 1, $timeout > time() ? $timeout - time() : MINUTE_IN_SECONDS );
	}
}
