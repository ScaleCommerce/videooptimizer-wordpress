<?php
/**
 * VideoOptimizer REST API client.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Thin server-side client for https://api.videooptimizer.eu/api/v1. The token is only ever used
 * here, so it never reaches the browser. Payloads are wrapped in { "data": … } except /encodings.
 *
 * @see https://api.videooptimizer.eu/developers
 */
class Client {

	public const PAGE_LIMIT      = 100;
	public const MAX_PAGES       = 100;
	public const MAX_RETRY_AFTER = 5;
	public const TIMEOUT         = 30;
	public const EMBED_TIMEOUT   = 3;

	/**
	 * Resolves the API token lazily (null when not configured).
	 *
	 * @var callable(): ?string
	 */
	private $token_provider;

	/**
	 * API base URL without trailing slash.
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * Constructor.
	 *
	 * @param callable(): ?string $token_provider Returns the API token.
	 * @param string              $base_url       API base URL (must be https).
	 */
	public function __construct( callable $token_provider, string $base_url ) {
		$this->token_provider = $token_provider;
		$this->base_url       = rtrim( $base_url, '/' );
	}

	/**
	 * Whether a token is available.
	 */
	public function is_configured(): bool {
		return null !== ( $this->token_provider )();
	}

	/* ---------------------------------------------------------------- Libraries */

	/**
	 * All libraries (all pages).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_libraries(): array {
		return $this->request_all_pages( '/libraries' );
	}

	/**
	 * Creates a library.
	 *
	 * @param array<string, mixed> $payload name, description, codec, resolutions.
	 * @return array<string, mixed>
	 */
	public function create_library( array $payload ): array {
		return $this->request_data( 'POST', '/libraries', $payload );
	}

	/**
	 * Updates a library.
	 *
	 * @param string               $id      Library id.
	 * @param array<string, mixed> $payload Fields to change.
	 * @return array<string, mixed>
	 */
	public function update_library( string $id, array $payload ): array {
		return $this->request_data( 'PATCH', '/libraries/' . rawurlencode( $id ), $payload );
	}

	/**
	 * Deletes a library and all of its videos.
	 *
	 * @param string $id Library id.
	 */
	public function delete_library( string $id ): void {
		$this->request( 'DELETE', '/libraries/' . rawurlencode( $id ) );
	}

	/**
	 * Re-queues encoding of every video in a (media-managed) library.
	 *
	 * @param string $id    Library id.
	 * @param bool   $force Also re-encode renditions that are already finished (needed after changing
	 *                      the encoding quality; the API allows 5 per hour).
	 * @return array<string, mixed> {queued}
	 */
	public function reprocess_library( string $id, bool $force = false ): array {
		return $this->request_data( 'POST', '/libraries/' . rawurlencode( $id ) . '/reprocess', $force ? array( 'force' => true ) : null );
	}

	/**
	 * Codecs and resolutions the organization may enable. Not wrapped in { data }.
	 *
	 * @return array<string, mixed> {codecs, resolutions}
	 */
	public function list_encodings(): array {
		return $this->request( 'GET', '/encodings' )['body'];
	}

	/**
	 * The organization's tags with the number of videos carrying each, alphabetically.
	 *
	 * @return array<int, array<string, mixed>> Each {name, video_count}.
	 */
	public function list_tags(): array {
		return self::list_of_arrays( $this->request( 'GET', '/tags' )['body']['data'] ?? null );
	}

	/**
	 * The organization's subtitle languages (code, label, video_count), in player order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_subtitle_languages(): array {
		return self::list_of_arrays( $this->request( 'GET', '/subtitle-languages' )['body']['data'] ?? null );
	}

	/**
	 * Adds a subtitle language (BCP 47 code; the label defaults to the language's own name).
	 *
	 * @param string $code  Language code.
	 * @param string $label Optional label shown in the player menu.
	 * @return array<string, mixed>
	 */
	public function create_subtitle_language( string $code, string $label = '' ): array {
		$payload = array( 'code' => $code );
		if ( '' !== $label ) {
			$payload['label'] = $label;
		}

		return $this->request_data( 'POST', '/subtitle-languages', $payload );
	}

	/**
	 * Removes a subtitle language (409 while videos still have subtitles in it).
	 *
	 * @param string $code Language code.
	 */
	public function delete_subtitle_language( string $code ): void {
		$this->request( 'DELETE', '/subtitle-languages/' . rawurlencode( $code ) );
	}

	/**
	 * Savings compared with serving the original files: file-size reduction of the encoded versions
	 * and the (estimated) bandwidth saved. Covers the organization or one library or video.
	 *
	 * @param string|null $from       First UTC day of a range (YYYY-MM-DD, with `$to`).
	 * @param string|null $to         Last UTC day, inclusive.
	 * @param string|null $library_id Restrict to one library.
	 * @param string|null $video_uuid Restrict to one video.
	 * @return array<string, mixed> {traffic_available, compression, range, all_time}
	 */
	public function get_savings( ?string $from = null, ?string $to = null, ?string $library_id = null, ?string $video_uuid = null ): array {
		$query = array_filter(
			array(
				'from'       => $from,
				'to'         => $to,
				'library_id' => $library_id,
				'video_uuid' => $video_uuid,
			),
			static fn ( ?string $value ): bool => null !== $value && '' !== $value
		);

		$data = $this->request( 'GET', '/savings', null, $query )['body']['data'] ?? null;

		return is_array( $data ) ? $data : array();
	}

	/* ---------------------------------------------------------------- Videos */

	/**
	 * One page of videos, newest first.
	 *
	 * @param string|null          $library_id Optional library filter.
	 * @param string|null          $cursor     Pagination cursor.
	 * @param int                  $limit      Page size (max 100).
	 * @param array<string, mixed> $filters    Optional `tags` (names, all required) and `metadata`
	 *                                         (key => exact value, at most 5).
	 * @return array{items: array<int, array<string, mixed>>, next_cursor: ?string}
	 */
	public function list_videos_page( ?string $library_id = null, ?string $cursor = null, int $limit = self::PAGE_LIMIT, array $filters = array() ): array {
		$query = array( 'limit' => max( 1, min( self::PAGE_LIMIT, $limit ) ) );
		if ( is_array( $filters['tags'] ?? null ) && array() !== $filters['tags'] ) {
			$query['tags'] = implode( ',', array_map( 'strval', $filters['tags'] ) );
		}
		if ( is_array( $filters['metadata'] ?? null ) ) {
			foreach ( $filters['metadata'] as $key => $value ) {
				$query[ 'metadata[' . $key . ']' ] = (string) $value;
			}
		}
		if ( null !== $cursor && '' !== $cursor ) {
			$query['cursor'] = $cursor;
		}
		$path = null !== $library_id && '' !== $library_id ? '/libraries/' . rawurlencode( $library_id ) . '/videos' : '/videos';

		$body       = $this->request( 'GET', $path, null, $query )['body'];
		$pagination = is_array( $body['pagination'] ?? null ) ? $body['pagination'] : array();
		$next       = true === ( $pagination['has_more'] ?? false ) && is_string( $pagination['next_cursor'] ?? null ) && '' !== $pagination['next_cursor'] ? $pagination['next_cursor'] : null;

		return array(
			'items'       => self::list_of_arrays( $body['data'] ?? null ),
			'next_cursor' => $next,
		);
	}

	/**
	 * One page of the organization's videos (all libraries) with a strictly validated envelope: a
	 * 2xx answer without `data` (list) and `pagination.has_more` (bool, plus `next_cursor` when true)
	 * is an error, so a malformed body can never pass for an empty list.
	 *
	 * @param string|null $cursor Pagination cursor.
	 * @return array{items: array<int, array<string, mixed>>, next_cursor: ?string}
	 * @throws ApiException When the response has an unexpected shape.
	 */
	public function list_videos_checked( ?string $cursor = null ): array {
		$query = array( 'limit' => self::PAGE_LIMIT );
		if ( null !== $cursor && '' !== $cursor ) {
			$query['cursor'] = $cursor;
		}
		$body       = $this->request( 'GET', '/videos', null, $query )['body'];
		$pagination = $body['pagination'] ?? null;
		if ( ! is_array( $body['data'] ?? null ) || ! is_array( $pagination ) || ! is_bool( $pagination['has_more'] ?? null ) ) {
			throw new ApiException( 'Unexpected response from the video list.', 502 );
		}
		$next = null;
		if ( true === $pagination['has_more'] ) {
			if ( ! is_string( $pagination['next_cursor'] ?? null ) || '' === $pagination['next_cursor'] ) {
				throw new ApiException( 'Unexpected response from the video list.', 502 );
			}
			$next = $pagination['next_cursor'];
		}

		return array(
			'items'       => self::list_of_arrays( $body['data'] ),
			'next_cursor' => $next,
		);
	}

	/**
	 * Every video (all pages), optionally of one library.
	 *
	 * @param string|null $library_id Optional library filter.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_videos( ?string $library_id = null ): array {
		$path = null !== $library_id && '' !== $library_id ? '/libraries/' . rawurlencode( $library_id ) . '/videos' : '/videos';

		return $this->request_all_pages( $path );
	}

	/**
	 * A single video including renditions.
	 *
	 * @param string $uuid Video uuid.
	 * @return array<string, mixed>
	 */
	public function get_video( string $uuid ): array {
		return $this->request_data( 'GET', '/videos/' . rawurlencode( $uuid ) );
	}

	/**
	 * Updates title, player options, tags and/or metadata. Note: the write field is `option`
	 * (singular). `tags` replaces the whole set; `metadata` is merged (a null value removes a key,
	 * a null `metadata` removes all of them).
	 *
	 * @param string               $uuid    Video uuid.
	 * @param array<string, mixed> $payload {title?, option?, tags?, metadata?}.
	 * @return array<string, mixed>
	 */
	public function update_video( string $uuid, array $payload ): array {
		return $this->request_data( 'PATCH', '/videos/' . rawurlencode( $uuid ), $payload );
	}

	/**
	 * The subtitles of a video, one per language (empty when it has none).
	 *
	 * @param string $uuid Video uuid.
	 * @return array<int, array<string, mixed>>
	 * @throws ApiException On any failure except a missing video.
	 */
	public function list_subtitles( string $uuid ): array {
		try {
			$body = $this->request( 'GET', '/videos/' . rawurlencode( $uuid ) . '/subtitles' )['body'];
		} catch ( ApiException $e ) {
			if ( 404 === $e->status() ) {
				return array();
			}
			throw $e;
		}

		return self::list_of_arrays( $body['data'] ?? null );
	}

	/**
	 * Uploads (or replaces) the subtitle of one language: an SRT or WebVTT file of up to 2 MB.
	 *
	 * @param string      $uuid       Video uuid.
	 * @param string      $filename   File name (.srt or .vtt).
	 * @param string      $contents   File contents, bytes as uploaded (UTF-8, UTF-16 or Windows-1252).
	 * @param string      $language   BCP 47 code from the organization's subtitle languages.
	 * @param string|null $kind       subtitles|captions; null keeps the existing kind.
	 * @param bool|null   $is_default Show this track automatically; null keeps the current setting.
	 * @return array<string, mixed> {subtitle, skipped_cues}
	 * @throws \Exception When no random boundary can be generated.
	 */
	public function upload_subtitle( string $uuid, string $filename, string $contents, string $language, ?string $kind = null, ?bool $is_default = null ): array {
		$boundary = 'videooptimizer' . bin2hex( random_bytes( 12 ) );
		$filename = preg_replace( '/[^A-Za-z0-9._ -]/', '_', basename( $filename ) );
		$fields   = array( 'language' => $language );
		if ( null !== $is_default ) {
			$fields['is_default'] = $is_default ? 'true' : 'false';
		}
		if ( null !== $kind ) {
			$fields['kind'] = $kind;
		}

		$body = '';
		foreach ( $fields as $name => $value ) {
			$body .= '--' . $boundary . "\r\n" . 'Content-Disposition: form-data; name="' . $name . '"' . "\r\n\r\n" . $value . "\r\n";
		}
		$body .= '--' . $boundary . "\r\n" . 'Content-Disposition: form-data; name="file"; filename="' . ( '' !== (string) $filename ? $filename : 'subtitle.vtt' ) . '"' . "\r\n" . 'Content-Type: application/octet-stream' . "\r\n\r\n" . $contents . "\r\n" . '--' . $boundary . "--\r\n";

		$data = $this->request(
			'POST',
			'/videos/' . rawurlencode( $uuid ) . '/subtitles',
			null,
			array(),
			true,
			self::TIMEOUT,
			true,
			array(
				'body'         => $body,
				'content_type' => 'multipart/form-data; boundary=' . $boundary,
			)
		)['body']['data'] ?? null;

		return is_array( $data ) ? $data : array();
	}

	/**
	 * The stored WebVTT file of one subtitle.
	 *
	 * @param string $uuid     Video uuid.
	 * @param string $language Language code.
	 */
	public function download_subtitle( string $uuid, string $language ): string {
		return $this->request( 'GET', '/videos/' . rawurlencode( $uuid ) . '/subtitles/' . rawurlencode( $language ) )['raw'];
	}

	/**
	 * Removes the subtitle of one language.
	 *
	 * @param string $uuid     Video uuid.
	 * @param string $language Language code.
	 */
	public function delete_subtitle( string $uuid, string $language ): void {
		$this->request( 'DELETE', '/videos/' . rawurlencode( $uuid ) . '/subtitles/' . rawurlencode( $language ) );
	}

	/**
	 * Deletes a video.
	 *
	 * @param string $uuid Video uuid.
	 */
	public function delete_video( string $uuid ): void {
		$this->request( 'DELETE', '/videos/' . rawurlencode( $uuid ) );
	}

	/**
	 * Starts a presigned multipart upload. The browser PUTs the parts straight to storage.
	 *
	 * @param array<string, mixed> $payload libraryId, filename, contentType, fileSize.
	 * @return array<string, mixed> {uuid, key, uploadId, partSize, partCount, parts[]}
	 */
	public function initiate_upload( array $payload ): array {
		return $this->request_data( 'POST', '/videos/upload/initiate', $payload );
	}

	/**
	 * Completes a presigned multipart upload (idempotent).
	 *
	 * @param array<string, mixed> $payload libraryId, uuid, key, uploadId, parts[], title?.
	 * @return array<string, mixed>
	 */
	public function complete_upload( array $payload ): array {
		return $this->request_data( 'POST', '/videos/upload/complete', $payload );
	}

	/**
	 * Creates a video from a public https URL; VideoOptimizer downloads it.
	 *
	 * @param array<string, mixed> $payload library_id, source_url, title?.
	 * @return array<string, mixed> {uuid, status}
	 */
	public function ingest_url( array $payload ): array {
		return $this->request_data( 'POST', '/videos', $payload );
	}

	/**
	 * The 10 candidate poster frames.
	 *
	 * @param string $uuid Video uuid.
	 * @return array<int, array<string, mixed>> [{index, url}]
	 */
	public function list_thumbnails( string $uuid ): array {
		$data = $this->request_data( 'GET', '/videos/' . rawurlencode( $uuid ) . '/thumbnails' );

		return self::list_of_arrays( $data['thumbnails'] ?? null );
	}

	/**
	 * Picks one of the 10 frames as poster.
	 *
	 * @param string $uuid  Video uuid.
	 * @param int    $index Frame index 0–9.
	 * @return array<string, mixed>
	 */
	public function select_thumbnail( string $uuid, int $index ): array {
		return $this->request_data( 'POST', '/videos/' . rawurlencode( $uuid ) . '/thumbnail', array( 'thumbnailIndex' => $index ) );
	}

	/**
	 * Starts a custom poster upload (single presigned PUT).
	 *
	 * @param string               $uuid    Video uuid.
	 * @param array<string, mixed> $payload contentType, fileSize.
	 * @return array<string, mixed> {key, uploadUrl}
	 */
	public function initiate_poster( string $uuid, array $payload ): array {
		return $this->request_data( 'POST', '/videos/' . rawurlencode( $uuid ) . '/poster/initiate', $payload );
	}

	/**
	 * Completes a custom poster upload.
	 *
	 * @param string $uuid Video uuid.
	 * @param string $key  Storage key from initiate.
	 * @return array<string, mixed>
	 */
	public function complete_poster( string $uuid, string $key ): array {
		return $this->request_data( 'POST', '/videos/' . rawurlencode( $uuid ) . '/poster/complete', array( 'key' => $key ) );
	}

	/**
	 * Switches the poster source.
	 *
	 * @param string               $uuid    Video uuid.
	 * @param array<string, mixed> $payload source (custom|thumbnail), thumbnailIndex?.
	 * @return array<string, mixed>
	 */
	public function select_poster( string $uuid, array $payload ): array {
		return $this->request_data( 'POST', '/videos/' . rawurlencode( $uuid ) . '/poster/select', $payload );
	}

	/**
	 * Removes the custom poster.
	 *
	 * @param string $uuid Video uuid.
	 */
	public function delete_poster( string $uuid ): void {
		$this->request( 'DELETE', '/videos/' . rawurlencode( $uuid ) . '/poster' );
	}

	/**
	 * Public embed payload (sources, poster, theme). Runs during page rendering: no token, a short
	 * timeout and never a retry sleep, so a slow upstream can never block the page.
	 *
	 * @param string $uuid Video uuid.
	 * @return array<string, mixed>
	 */
	public function get_embed( string $uuid ): array {
		$response = $this->request( 'GET', '/embed/' . rawurlencode( $uuid ), null, array(), false, self::EMBED_TIMEOUT, false );

		return is_array( $response['body']['data'] ?? null ) ? $response['body']['data'] : array();
	}

	/* ---------------------------------------------------------------- Transport */

	/**
	 * Follows the cursor of a paginated endpoint and merges all items.
	 *
	 * @param string $path API path.
	 * @return array<int, array<string, mixed>>
	 */
	private function request_all_pages( string $path ): array {
		$items    = array();
		$cursor   = null;
		$previous = null;

		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$query = array( 'limit' => self::PAGE_LIMIT );
			if ( null !== $cursor ) {
				$query['cursor'] = $cursor;
			}

			$body  = $this->request( 'GET', $path, null, $query )['body'];
			$items = array_merge( $items, self::list_of_arrays( $body['data'] ?? null ) );

			$pagination = $body['pagination'] ?? null;
			if ( ! is_array( $pagination ) || true !== ( $pagination['has_more'] ?? false ) ) {
				break;
			}
			$cursor = is_string( $pagination['next_cursor'] ?? null ) ? $pagination['next_cursor'] : null;
			// Stop on an empty or repeated cursor so a misbehaving upstream cannot loop forever.
			if ( null === $cursor || '' === $cursor || $cursor === $previous ) {
				break;
			}
			$previous = $cursor;
		}

		return $items;
	}

	/**
	 * Request returning the unwrapped { data } object.
	 *
	 * @param string                    $method HTTP method.
	 * @param string                    $path   API path.
	 * @param array<string, mixed>|null $json   JSON body.
	 * @return array<string, mixed>
	 */
	private function request_data( string $method, string $path, ?array $json = null ): array {
		$data = $this->request( $method, $path, $json )['body']['data'] ?? null;

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Performs a request; throws ApiException on transport errors and HTTP >= 400.
	 *
	 * @param string                     $method     HTTP method.
	 * @param string                     $path       API path.
	 * @param array<string, mixed>|null  $json       JSON body.
	 * @param array<string, mixed>       $query      Query parameters.
	 * @param bool                       $auth       Send the bearer token.
	 * @param int                        $timeout    Timeout in seconds.
	 * @param bool                       $retry_429  Retry once after Retry-After on 429.
	 * @param array<string, string>|null $upload    Raw body and content type (multipart uploads).
	 * @return array{status: int, body: array<string, mixed>, raw: string}
	 * @throws ApiException On failure.
	 */
	private function request( string $method, string $path, ?array $json = null, array $query = array(), bool $auth = true, int $timeout = self::TIMEOUT, bool $retry_429 = true, ?array $upload = null ): array {
		if ( 0 !== stripos( $this->base_url, 'https://' ) ) {
			throw new ApiException( 'The VideoOptimizer API base URL must use https.', 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
		}
		if ( ! self::is_public_base_url( $this->base_url ) ) {
			throw new ApiException( 'The VideoOptimizer API base URL must point to a public host.', 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
		}

		$headers = array( 'Accept' => 'application/json' );
		if ( $auth ) {
			$token = ( $this->token_provider )();
			if ( null === $token || '' === $token ) {
				throw new ApiException( 'VideoOptimizer API token is not configured.', ApiException::NOT_CONFIGURED ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$args = array(
			'method'             => $method,
			'timeout'            => $timeout,
			'headers'            => $headers,
			// Identifies plugin, WordPress and PHP version plus the site to VideoOptimizer.
			'user-agent'         => UserAgent::get(),
			// Authenticated calls must never be redirected, and never reach internal addresses.
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
		);
		if ( null !== $json ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( (object) $json );
		}
		if ( null !== $upload ) {
			$args['headers']['Content-Type'] = $upload['content_type'];
			$args['body']                    = $upload['body'];
		}

		$url = $this->base_url . $path;
		if ( array() !== $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), $url );
		}

		for ( $attempt = 0; ; $attempt++ ) {
			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) ) {
				if ( 'A valid URL was not provided.' === $response->get_error_message() ) {
					throw new ApiException( 'WordPress rejected the VideoOptimizer API base URL: it must be a public host on port 80, 443 or 8080 (see the http_request_host_is_external and http_allowed_safe_ports filters).', 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
				}
				throw new ApiException( $response->get_error_message(), ApiException::UNREACHABLE ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			// Respect Retry-After once; paginated loops count against the API's read limit (600 reads/min per token).
			if ( 429 === $status && $retry_429 && 0 === $attempt ) {
				sleep( self::retry_after( wp_remote_retrieve_header( $response, 'retry-after' ) ) );
				continue;
			}
			break;
		}

		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = '' === $raw ? array() : json_decode( $raw, true );
		$decoded = is_array( $decoded ) ? $decoded : array();

		if ( $status >= 300 && $status < 400 ) {
			throw new ApiException( 'VideoOptimizer API answered with an unexpected redirect (HTTP ' . $status . ').', 502 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
		}

		if ( $status >= 400 ) {
			$message = 'VideoOptimizer request failed (HTTP ' . $status . ').';
			foreach ( array( 'message', 'statusMessage' ) as $key ) {
				if ( is_string( $decoded[ $key ] ?? null ) && '' !== $decoded[ $key ] ) {
					$message = $decoded[ $key ];
					break;
				}
			}
			$code = is_array( $decoded['data'] ?? null ) && is_string( $decoded['data']['code'] ?? null ) ? $decoded['data']['code'] : '';
			throw new ApiException( $message, $status, null, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- returned as JSON by the REST API, never echoed as HTML.
		}

		return array(
			'status' => $status,
			'body'   => $decoded,
			'raw'    => $raw,
		);
	}

	/**
	 * Whether the base URL has a public host: no userinfo, query or fragment, no localhost, no
	 * single-label names and no private or reserved IP literals (checked after IDN conversion).
	 *
	 * @param string $url Base URL.
	 */
	private static function is_public_base_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host = rtrim( strtolower( trim( (string) ( $parts['host'] ?? '' ), '[]' ) ), '.' );
		if ( '' === $host ) {
			return false;
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return self::is_global_ip( $host );
		}
		if ( function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( false === $ascii ) {
				return false;
			}
			$host = rtrim( $ascii, '.' );
		}
		// A numeric or hex last label is an IPv4 shorthand (127.1, 0x7f.0.0.1, 2130706433), never a TLD.
		$labels = explode( '.', $host );
		if ( preg_match( '/^(0x[0-9a-f]*|\d+)$/', (string) end( $labels ) ) ) {
			return false;
		}

		return count( $labels ) > 1 && 'localhost' !== $host && ! str_ends_with( $host, '.localhost' );
	}

	/**
	 * Whether an IP literal is globally routable (no private, loopback, link-local, CGNAT,
	 * documentation or mapped addresses).
	 *
	 * @param string $ip IP address.
	 */
	private static function is_global_ip( string $ip ): bool {
		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		if ( defined( 'FILTER_FLAG_GLOBAL_RANGE' ) ) {
			$flags |= FILTER_FLAG_GLOBAL_RANGE;
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, $flags ) ) {
			return false;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}
		if ( 4 === strlen( $packed ) ) {
			// 100.64.0.0/10 (carrier-grade NAT).
			return ! ( 100 === ord( $packed[0] ) && ( ord( $packed[1] ) & 0xC0 ) === 0x40 );
		}

		if ( "\0\0\0\0\0\0\0\0\0\0\xff\xff" === substr( $packed, 0, 12 ) ) {
			return false; // IPv4-mapped IPv6 address.
		}

		return "\x20\x01\x0d\xb8" !== substr( $packed, 0, 4 ); // Documentation prefix 2001:db8.
	}

	/**
	 * Seconds to wait from a Retry-After header, capped so admin requests never hang.
	 *
	 * @param mixed $value Header value.
	 */
	private static function retry_after( mixed $value ): int {
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
			return 1;
		}

		return min( (int) $value, self::MAX_RETRY_AFTER );
	}

	/**
	 * Filters a decoded list down to its array items.
	 *
	 * @param mixed $value Decoded value.
	 * @return array<int, array<string, mixed>>
	 */
	private static function list_of_arrays( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_filter( $value, 'is_array' ) );
	}
}
