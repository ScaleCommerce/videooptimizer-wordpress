<?php
/**
 * Snapshot of the videos of the token's organization.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Render;

use ScaleCommerce\VideoOptimizer\Api\ApiException;
use ScaleCommerce\VideoOptimizer\Api\Client;
use ScaleCommerce\VideoOptimizer\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A video uuid taken from a URL must belong to the organization of the API token. Instead of one
 * `GET /videos/{uuid}` per unknown uuid, the plugin keeps a snapshot of every video of the
 * organization (`GET /videos`, 100 per page, all libraries): uuid, library and whether it is ready.
 * With a fresh complete snapshot a detail page needs no API call at all.
 *
 * The snapshot is a non-autoloaded option (not a transient: an object cache flush must not drop
 * it) next to a tiny meta option (token fingerprint, build time, completeness) that is all the
 * schedule and freshness checks read, so the big option is only loaded by lookups and updates.
 * Incremental changes (webhooks, admin) go into a small delta option that lookups read first and
 * the next build merges (changes made while it ran are kept), so a build never loses them. It is rebuilt by WP-Cron (and `wp videooptimizer index`),
 * never in a visitor's request, and kept up to date by webhooks and admin changes. A snapshot older
 * than twice the refresh interval counts as missing. A build that hits its time or page budget is
 * "incomplete": it can confirm a video but cannot prove that one does not exist.
 */
class OwnershipIndex {

	public const OPTION        = 'videooptimizer_ownership_index';
	public const META          = 'videooptimizer_ownership_index_meta';
	public const DELTA         = 'videooptimizer_ownership_index_delta';
	public const LOCK          = 'videooptimizer_ownership_index_lock';
	public const HOOK          = 'videooptimizer_refresh_index';
	public const HOOK_NOW      = 'videooptimizer_refresh_index_now';
	public const SCHEDULE      = 'videooptimizer_index_interval';
	public const REQUESTED     = 'videooptimizer_index_requested';
	public const WARNED        = 'videooptimizer_index_warned';
	public const FAILED_LOGGED = 'videooptimizer_index_failed_logged';
	public const UPDATE        = 'videooptimizer_index_update';
	public const REMOVE        = 'videooptimizer_index_remove';
	public const REMOVE_LIB    = 'videooptimizer_index_remove_library';
	public const RESET_LIB     = 'videooptimizer_index_reset_library';

	public const TIME_BUDGET = 20;
	public const MAX_PAGES   = 200;
	public const GRACE       = 60;
	public const LOCK_TTL    = 180; // Above the worst case of a build: 20 s budget plus a slow request and one 429 retry.

	/**
	 * API client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Fingerprint of the current API token.
	 *
	 * @var callable
	 */
	private $fingerprint;

	/**
	 * Returns the current time in seconds (float).
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Per-request copy of the meta option (false = not loaded).
	 *
	 * @var array<string, mixed>|null|false
	 */
	private array|null|false $meta = false;

	/**
	 * Per-request copy of the snapshot (false = not loaded).
	 *
	 * @var array{libs: array<int, string>, v: array<string, int>, built_at: int, complete: bool}|null|false
	 */
	private array|null|false $snapshot = false;

	/**
	 * Per-request copy of the delta (null = not loaded).
	 *
	 * @var array{u: array<string, array{0: string, 1: bool, 2: int}>, d: array<string, int>, l: array<string, array{0: string, 1: int}>}|null
	 */
	private ?array $delta = null;

	/**
	 * Lock token of a running build.
	 *
	 * @var string
	 */
	private string $lock_token = '';

	/**
	 * Whether a refresh was requested in this request already.
	 *
	 * @var bool
	 */
	private bool $requested = false;

	/**
	 * Constructor.
	 *
	 * @param Client        $client      API client.
	 * @param callable|null $fingerprint Short fingerprint of the token (the snapshot belongs to one token).
	 * @param callable|null $clock       Returns the time in seconds as float (tests inject one).
	 */
	public function __construct( Client $client, ?callable $fingerprint = null, ?callable $clock = null ) {
		$this->client      = $client;
		$this->fingerprint = $fingerprint ?? static fn (): string => '';
		$this->clock       = $clock ?? static fn (): float => microtime( true );
	}

	/**
	 * Hooks registration.
	 */
	public function register_hooks(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval -- the interval is a setting.
		add_action( self::HOOK, array( $this, 'refresh' ) );
		add_action( self::HOOK_NOW, array( $this, 'refresh' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'ensure_scheduled' ) );
		add_action( self::UPDATE, array( $this, 'apply' ) );
		add_action( self::REMOVE, array( $this, 'remove' ) );
		add_action( self::REMOVE_LIB, array( $this, 'remove_library' ) );
		add_action( self::RESET_LIB, array( $this, 'reset_library' ) );
	}

	/* ---------------------------------------------------------------- Schedule */

	/**
	 * Adds the refresh interval (from the setting).
	 *
	 * @param array<string, array<string, mixed>> $schedules Schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_schedule( array $schedules ): array {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => Settings::index_interval() * MINUTE_IN_SECONDS,
			'display'  => 'VideoOptimizer ownership index',
		);

		return $schedules;
	}

	/**
	 * Makes sure the recurring refresh exists with the configured interval, and asks for a first
	 * build when there is no usable snapshot yet.
	 */
	public function ensure_scheduled(): void {
		if ( ! $this->client->is_configured() ) {
			return;
		}
		self::schedule();
		if ( ! $this->usable() ) {
			$this->request_refresh();
		}
	}

	/**
	 * Schedules the recurring refresh (replaces one with another interval).
	 */
	public static function schedule(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval -- the interval is a setting.
		$seconds = Settings::index_interval() * MINUTE_IN_SECONDS;
		$event   = wp_get_scheduled_event( self::HOOK );
		if ( is_object( $event ) && (int) ( $event->interval ?? 0 ) === $seconds ) {
			return;
		}
		if ( is_object( $event ) ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
		wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::HOOK );
	}

	/**
	 * Removes the scheduled events.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK_NOW );
	}

	/**
	 * Asks WP-Cron for a refresh as soon as possible (at most once per interval, never builds in
	 * the visitor's request).
	 */
	public function request_refresh(): void {
		if ( $this->requested || ! $this->client->is_configured() ) {
			return;
		}
		$this->requested = true;
		if ( false !== get_transient( self::REQUESTED ) ) {
			return;
		}
		set_transient( self::REQUESTED, 1, min( Settings::index_interval() * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS ) );
		if ( ! wp_next_scheduled( self::HOOK_NOW ) ) {
			wp_schedule_single_event( time(), self::HOOK_NOW );
		}
	}

	/**
	 * Cron callback: rebuilds the snapshot.
	 */
	public function refresh(): void {
		if ( ! $this->client->is_configured() ) {
			return;
		}
		// The recurring and the requested event can fire together: the second one finds a fresh index.
		$meta = $this->read_meta();
		if ( null !== $meta && time() - (int) $meta['built_at'] < self::GRACE ) {
			return;
		}
		$this->build();
	}

	/* ---------------------------------------------------------------- Build */

	/**
	 * Rebuilds the snapshot from the API. Failures and a running build keep the previous snapshot.
	 *
	 * @return array{status: string, count: int, complete: bool, pages: int} status: ok, locked or failed.
	 */
	public function build(): array {
		$result = array(
			'status'   => 'locked',
			'count'    => 0,
			'complete' => false,
			'pages'    => 0,
		);
		if ( ! $this->lock() ) {
			return $result;
		}

		$started = time();
		try {
			$clock    = ( $this->clock )();
			$libs     = array();
			$lib_ids  = array();
			$videos   = array();
			$cursor   = null;
			$complete = true;
			$pages    = 0;
			while ( true ) {
				if ( $pages >= self::MAX_PAGES || ( ( $this->clock )() - $clock ) >= self::TIME_BUDGET ) {
					$complete = false;
					break;
				}
				$page = $this->client->list_videos_checked( $cursor );
				++$pages;
				foreach ( $page['items'] as $video ) {
					$uuid    = $video['uuid'] ?? null;
					$library = $video['library_id'] ?? null;
					if ( ! is_string( $uuid ) || ! Embed::is_uuid( $uuid ) || ! is_string( $library ) || '' === $library ) {
						continue;
					}
					$library = strtolower( $library );
					if ( ! isset( $lib_ids[ $library ] ) ) {
						$lib_ids[ $library ] = count( $libs );
						$libs[]              = $library;
					}
					$status                        = is_string( $video['status'] ?? null ) ? $video['status'] : '';
					$videos[ strtolower( $uuid ) ] = self::pack( $lib_ids[ $library ], 'ready' === $status );
				}
				$next = $page['next_cursor'];
				if ( null === $next ) {
					break;
				}
				if ( $next === $cursor ) {
					$complete = false; // A misbehaving upstream must not loop.
					break;
				}
				$cursor = $next;
			}
		} catch ( ApiException $e ) {
			$this->record_failure( $e->user_message() );
			$this->unlock();
			$result['status'] = 'failed';

			return $result;
		}

		// Changes made while the build ran are not in the pages it read: merge them.
		$delta = $this->read_delta( true );
		foreach ( $delta['l'] as $library => $op ) {
			$index = array_search( $library, $libs, true );
			if ( $op[1] < $started || false === $index ) {
				continue;
			}
			foreach ( $videos as $uuid => $code ) {
				if ( ( $code >> 1 ) === $index ) {
					if ( 'd' === $op[0] ) {
						unset( $videos[ $uuid ] );
					} else {
						$videos[ $uuid ] = self::pack( $index, false );
					}
				}
			}
		}
		foreach ( $delta['u'] as $uuid => $entry ) {
			if ( $entry[2] < $started ) {
				continue;
			}
			$index = array_search( $entry[0], $libs, true );
			if ( false === $index ) {
				$index  = count( $libs );
				$libs[] = $entry[0];
			}
			$videos[ $uuid ] = self::pack( (int) $index, $entry[1] );
		}
		foreach ( $delta['d'] as $uuid => $time ) {
			if ( $time >= $started ) {
				unset( $videos[ $uuid ] );
			}
		}

		$built    = time();
		$snapshot = array(
			'libs'     => $libs,
			'v'        => $videos,
			'built_at' => $built,
			'complete' => $complete,
		);
		$meta     = array(
			'token'     => ( $this->fingerprint )(),
			'built_at'  => $built,
			'complete'  => $complete,
			'count'     => count( $videos ),
			'failed_at' => 0,
			'message'   => '',
		);
		update_option( self::OPTION, $snapshot, false );
		$stored = get_option( self::OPTION ) === $snapshot;
		if ( $stored ) {
			update_option( self::META, $meta, true );
			$stored = get_option( self::META ) === $meta;
		}
		if ( ! $stored ) {
			// For example a database packet size limit for a very large snapshot.
			$message = 'The index could not be stored (' . count( $videos ) . ' videos).';
			$this->log( 'VideoOptimizer: ' . $message . ' Unknown video uuids are verified one by one.' );
			$this->record_failure( $message, false );
			$this->unlock();

			return array(
				'status'   => 'failed',
				'count'    => 0,
				'complete' => false,
				'pages'    => $pages,
			);
		}
		// Keep only what changed after the delta was read; everything else is in the snapshot now.
		$this->mutate_delta(
			static function ( array $current ) use ( $delta ): array {
				foreach ( array( 'u', 'd', 'l' ) as $kind ) {
					foreach ( $current[ $kind ] as $key => $value ) {
						if ( ( $delta[ $kind ][ $key ] ?? null ) === $value ) {
							unset( $current[ $kind ][ $key ] );
						}
					}
				}

				return $current;
			}
		);
		$this->snapshot = $snapshot;
		$this->meta     = $meta;
		$this->unlock();
		if ( ! $complete ) {
			$this->warn_truncated( count( $videos ) );
		}

		return array(
			'status'   => 'ok',
			'count'    => count( $videos ),
			'complete' => $complete,
			'pages'    => $pages,
		);
	}

	/**
	 * Remembers that the last build failed (with the reason), also before a first snapshot exists.
	 * The previous snapshot stays in use. Logged at most once an hour.
	 *
	 * @param string $message Reason (the API's message).
	 * @param bool   $log     Whether to log it (rate-limited).
	 */
	private function record_failure( string $message, bool $log = true ): void {
		$meta              = $this->read_meta() ?? array(
			'token'    => ( $this->fingerprint )(),
			'built_at' => 0,
			'complete' => false,
			'count'    => 0,
		);
		$meta['failed_at'] = time();
		$meta['message']   = substr( $message, 0, 300 );
		update_option( self::META, $meta, true );
		$this->meta = $meta;
		if ( $log && false === get_transient( self::FAILED_LOGGED ) ) {
			set_transient( self::FAILED_LOGGED, 1, HOUR_IN_SECONDS );
			$this->log( 'VideoOptimizer: the ownership index build failed: ' . $message );
		}
	}

	/**
	 * Logs once a day that the organization has more videos than one build covers.
	 *
	 * @param int $count Videos indexed.
	 */
	private function warn_truncated( int $count ): void {
		if ( false !== get_transient( self::WARNED ) ) {
			return;
		}
		set_transient( self::WARNED, 1, DAY_IN_SECONDS );
		$this->log( sprintf( 'VideoOptimizer: the ownership index is incomplete (%d videos indexed within the time/page budget); unknown video uuids are verified one by one.', $count ) );
	}

	/**
	 * Writes a line to the PHP error log.
	 *
	 * @param string $message Message.
	 */
	protected function log( string $message ): void {
		error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the operator needs to know the index is incomplete.
	}

	/**
	 * Takes the build lock: one atomic INSERT IGNORE (like core's upgrader lock); a lock older than
	 * LOCK_TTL is taken over with a compare-and-swap.
	 */
	protected function acquire_lock(): bool {
		global $wpdb;
		$token = wp_generate_password( 12, false );
		$value = $token . '|' . time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')", self::LOCK, $value ) );
		if ( 1 === (int) $inserted ) {
			$this->lock_token = $token;

			return true;
		}
		$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s", self::LOCK ) );
		$parts   = explode( '|', $current );
		$since   = (int) end( $parts );
		if ( $since < time() - self::LOCK_TTL ) {
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s", $value, self::LOCK, $current ) );
			if ( 1 === (int) $taken ) {
				$this->lock_token = $token;

				return true;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		return false;
	}

	/**
	 * Releases the lock, but only our own.
	 */
	protected function release_lock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s AND `option_value` LIKE %s", self::LOCK, $wpdb->esc_like( $this->lock_token ) . '|%' ) );
		$this->lock_token = '';
	}

	/**
	 * Takes the build lock.
	 */
	private function lock(): bool {
		return $this->acquire_lock();
	}

	/**
	 * Releases the build lock.
	 */
	private function unlock(): void {
		$this->release_lock();
	}

	/* ---------------------------------------------------------------- Lookup */

	/**
	 * What the snapshot knows about a uuid.
	 *
	 * @param string $uuid Lower-case uuid.
	 * @return array{found: bool, library?: string, ready?: bool}|null Null: the snapshot cannot tell
	 *         (missing, stale, or incomplete and the uuid is not in it) and the caller falls back.
	 */
	public function lookup( string $uuid ): ?array {
		$meta = $this->meta();
		if ( null === $meta || ! $this->fresh( $meta ) ) {
			$this->request_refresh();

			return null;
		}
		$delta = $this->read_delta();
		if ( isset( $delta['d'][ $uuid ] ) ) {
			return array( 'found' => false );
		}
		if ( isset( $delta['u'][ $uuid ] ) ) {
			return array(
				'found'   => true,
				'library' => $delta['u'][ $uuid ][0],
				'ready'   => $delta['u'][ $uuid ][1],
			);
		}
		$snapshot = $this->snapshot();
		if ( null === $snapshot || $snapshot['built_at'] !== $meta['built_at'] ) {
			return null; // Meta and snapshot come from different builds (or the snapshot is gone).
		}
		$code = $snapshot['v'][ $uuid ] ?? null;
		if ( null === $code ) {
			return true === $snapshot['complete'] ? array( 'found' => false ) : null;
		}
		$library = (string) ( $snapshot['libs'][ $code >> 1 ] ?? '' );
		$ready   = 1 === ( $code & 1 );
		$op      = $delta['l'][ $library ][0] ?? '';
		if ( 'd' === $op ) {
			return array( 'found' => false );
		}

		return array(
			'found'   => true,
			'library' => $library,
			'ready'   => 'r' === $op ? false : $ready,
		);
	}

	/**
	 * Whether a fresh snapshot of the current token exists (reads the meta option only).
	 */
	public function usable(): bool {
		$meta = $this->meta();

		return null !== $meta && $this->fresh( $meta );
	}

	/**
	 * Index state for the admin page and the CLI.
	 *
	 * @return array{count: int, built_at: int, complete: bool, fresh: bool, failed: bool, message: string, interval: int, next_run: int}
	 */
	public function status(): array {
		$meta = $this->read_meta();
		$next = wp_next_scheduled( self::HOOK );

		return array(
			'count'    => null === $meta ? 0 : (int) $meta['count'],
			'built_at' => null === $meta ? 0 : (int) $meta['built_at'],
			'complete' => null !== $meta && true === $meta['complete'],
			'fresh'    => null !== $meta && $this->fresh( $meta ),
			'failed'   => null !== $meta && (int) $meta['failed_at'] > 0,
			'message'  => null === $meta ? '' : (string) $meta['message'],
			'interval' => Settings::index_interval(),
			'next_run' => false === $next ? 0 : (int) $next,
		);
	}

	/**
	 * Whether the snapshot is younger than twice the refresh interval.
	 *
	 * @param array<string, mixed> $meta Meta.
	 */
	private function fresh( array $meta ): bool {
		return time() - (int) $meta['built_at'] <= 2 * Settings::index_interval() * MINUTE_IN_SECONDS;
	}

	/* ---------------------------------------------------------------- Incremental updates */

	/**
	 * Adds or updates one video (webhook, admin upload/edit) in the delta. Only full video objects
	 * count (string `status`); ignored without a snapshot of this token or when the library is unknown.
	 *
	 * @param array<string, mixed> $video Video object (uuid, library_id, status).
	 */
	public function apply( array $video ): void {
		$uuid = $video['uuid'] ?? null;
		if ( ! is_string( $uuid ) || ! Embed::is_uuid( $uuid ) || ! is_string( $video['status'] ?? null ) || ! $this->usable() ) {
			return;
		}
		$uuid    = strtolower( $uuid );
		$library = is_string( $video['library_id'] ?? null ) ? strtolower( $video['library_id'] ) : '';
		if ( '' === $library ) {
			$known   = $this->read_delta( true )['u'][ $uuid ][0] ?? '';
			$library = (string) $known;
			if ( '' === $library ) {
				$snapshot = $this->snapshot();
				$code     = $snapshot['v'][ $uuid ] ?? null;
				$library  = null === $code ? '' : (string) ( $snapshot['libs'][ $code >> 1 ] ?? '' );
			}
			if ( '' === $library ) {
				return;
			}
		}
		$ready = 'ready' === $video['status'];
		$this->mutate_delta(
			static function ( array $delta ) use ( $uuid, $library, $ready ): array {
				unset( $delta['d'][ $uuid ] );
				$delta['u'][ $uuid ] = array( $library, $ready, time() );

				return $delta;
			}
		);
	}

	/**
	 * Removes one video.
	 *
	 * @param string $uuid Video uuid.
	 */
	public function remove( string $uuid ): void {
		if ( ! $this->usable() ) {
			return; // No build would merge it: a stale index is rebuilt from the API anyway.
		}
		$uuid = strtolower( $uuid );
		$this->mutate_delta(
			static function ( array $delta ) use ( $uuid ): array {
				unset( $delta['u'][ $uuid ] );
				$delta['d'][ $uuid ] = time();

				return $delta;
			}
		);
	}

	/**
	 * Removes every video of a library (library deleted).
	 *
	 * @param string $library_id Library uuid.
	 */
	public function remove_library( string $library_id ): void {
		$this->library_op( $library_id, 'd' );
	}

	/**
	 * Marks every video of a library as not ready (library re-encoding); webhooks or the next
	 * refresh flip them back.
	 *
	 * @param string $library_id Library uuid.
	 */
	public function reset_library( string $library_id ): void {
		$this->library_op( $library_id, 'r' );
	}

	/**
	 * Records a library-wide change in the delta.
	 *
	 * @param string $library_id Library uuid.
	 * @param string $op         'd' (deleted) or 'r' (reset to not ready).
	 */
	private function library_op( string $library_id, string $op ): void {
		if ( ! $this->usable() ) {
			return;
		}
		$library = strtolower( $library_id );
		$this->mutate_delta(
			static function ( array $delta ) use ( $library, $op ): array {
				foreach ( $delta['u'] as $uuid => $entry ) {
					if ( $entry[0] === $library ) {
						if ( 'd' === $op ) {
							unset( $delta['u'][ $uuid ] );
						} else {
							$delta['u'][ $uuid ][1] = false;
						}
					}
				}
				$delta['l'][ $library ] = array( $op, time() );

				return $delta;
			}
		);
	}

	/* ---------------------------------------------------------------- Storage */

	/**
	 * Packs a library index and the ready flag into one integer.
	 *
	 * @param int  $library Index into the library list.
	 * @param bool $ready   Whether the video is ready.
	 */
	private static function pack( int $library, bool $ready ): int {
		return ( $library << 1 ) | ( $ready ? 1 : 0 );
	}

	/**
	 * Meta of the current token's snapshot, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private function meta(): ?array {
		if ( false === $this->meta ) {
			$this->meta = $this->read_meta();
		}

		return $this->meta;
	}

	/**
	 * Reads the meta option (always from storage).
	 *
	 * @return array<string, mixed>|null
	 */
	private function read_meta(): ?array {
		$stored = get_option( self::META, null );
		if ( ! is_array( $stored ) || ( $stored['token'] ?? null ) !== ( $this->fingerprint )() ) {
			return null;
		}

		return array(
			'token'     => (string) $stored['token'],
			'built_at'  => (int) ( $stored['built_at'] ?? 0 ),
			'complete'  => true === ( $stored['complete'] ?? false ),
			'count'     => (int) ( $stored['count'] ?? 0 ),
			'failed_at' => (int) ( $stored['failed_at'] ?? 0 ),
			'message'   => is_string( $stored['message'] ?? null ) ? $stored['message'] : '',
		);
	}

	/**
	 * The big snapshot (loaded on first use).
	 *
	 * @return array{libs: array<int, string>, v: array<string, int>, built_at: int, complete: bool}|null
	 */
	private function snapshot(): ?array {
		if ( false === $this->snapshot ) {
			$stored         = get_option( self::OPTION, null );
			$this->snapshot = null;
			if ( is_array( $stored ) && is_array( $stored['v'] ?? null ) && is_array( $stored['libs'] ?? null ) ) {
				$videos         = $stored['v'];
				$libs           = $stored['libs'];
				$this->snapshot = array(
					'libs'     => $libs,
					'v'        => $videos,
					'built_at' => (int) ( $stored['built_at'] ?? 0 ),
					'complete' => true === ( $stored['complete'] ?? false ),
				);
			}
		}

		return $this->snapshot;
	}

	/**
	 * The delta (changes since the last build), always read from storage (never a stale object cache copy).
	 *
	 * @param bool $fresh Read it again instead of using the per-request copy.
	 * @return array{u: array<string, array{0: string, 1: bool, 2: int}>, d: array<string, int>, l: array<string, array{0: string, 1: int}>}
	 */
	private function read_delta( bool $fresh = false ): array {
		if ( null === $this->delta || $fresh ) {
			$this->delta = self::parse_delta( $this->read_delta_raw() );
		}

		return $this->delta;
	}

	/**
	 * Decodes the stored delta.
	 *
	 * @param string|null $raw Serialized delta.
	 * @return array{u: array<string, array{0: string, 1: bool, 2: int}>, d: array<string, int>, l: array<string, array{0: string, 1: int}>}
	 */
	private static function parse_delta( ?string $raw ): array {
		$stored = null === $raw ? false : unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- our own option, no classes allowed.
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'u' => is_array( $stored['u'] ?? null ) ? $stored['u'] : array(),
			'd' => is_array( $stored['d'] ?? null ) ? $stored['d'] : array(),
			'l' => is_array( $stored['l'] ?? null ) ? $stored['l'] : array(),
		);
	}

	/**
	 * Changes the delta with a compare-and-swap loop, so parallel webhooks and admin requests never
	 * overwrite each other.
	 *
	 * @param callable $change Receives the current delta, returns the new one.
	 */
	private function mutate_delta( callable $change ): void {
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$old = $this->read_delta_raw();
			$new = $change( self::parse_delta( $old ) );
			$raw = serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- same format as the options API.
			if ( $raw === $old || $this->swap_delta( $old, $raw ) ) {
				$this->delta = $new;

				return;
			}
		}
		$this->delta = null; // Lost five races: the next refresh corrects the index.
	}

	/**
	 * The stored delta, read straight from the database.
	 */
	protected function read_delta_raw(): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s", self::DELTA ) );

		return null === $value ? null : (string) $value;
	}

	/**
	 * Replaces the stored delta only if it is still `$old` (null: only if absent).
	 *
	 * @param string|null $old Value read before.
	 * @param string      $replacement New value.
	 */
	protected function swap_delta( ?string $old, string $replacement ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( null === $old ) {
			$done = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')", self::DELTA, $replacement ) );
		} else {
			$done = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s", $replacement, self::DELTA, $old ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::DELTA, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return $done;
	}
}
