<?php
/**
 * Plugin Name: VideoOptimizer E2E fake API (test only)
 * Description: Redirects requests for api.videooptimizer.eu to a local fake API while the option `videooptimizer_e2e_api` is set. Never ship this file; it is only installed by the E2E setup.
 *
 * The plugin itself is untouched: its https/public-host hardening still validates the real base URL,
 * only the transport is replaced here.
 *
 * @package VideoOptimizer
 */

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		static $busy = false;
		$fake = get_option( 'videooptimizer_e2e_api' );
		if ( $busy || false !== $pre || ! is_string( $fake ) || '' === $fake ) {
			return $pre;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( 'api.videooptimizer.eu' !== $host ) {
			return $pre;
		}
		$target = rtrim( $fake, '/' ) . substr( $url, strlen( 'https://api.videooptimizer.eu' ) );
		$args['reject_unsafe_urls'] = false;
		$busy                       = true;
		$response                   = wp_remote_request( $target, $args );
		$busy                       = false;
		return $response;
	},
	10,
	3
);
