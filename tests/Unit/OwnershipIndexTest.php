<?php
/**
 * Ownership index: build, lookup, incremental updates, schedule.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Unit;

use Brain\Monkey\Functions;
use ScaleCommerce\VideoOptimizer\Api\ApiException;
use ScaleCommerce\VideoOptimizer\Api\Client;
use ScaleCommerce\VideoOptimizer\Render\Ownership;
use ScaleCommerce\VideoOptimizer\Render\OwnershipIndex;
use ScaleCommerce\VideoOptimizer\Settings\Settings;

final class OwnershipIndexTest extends TestCase {

	private const A   = '11111111-1111-4111-8111-111111111111';
	private const B   = '22222222-2222-4222-8222-222222222222';
	private const C   = '33333333-3333-4333-8333-333333333333';
	private const LIB = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
	private const L2  = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

	/**
	 * Pages the fake API serves, keyed by cursor ('' = first page).
	 *
	 * @var array<string, array{items: array<int, array<string, mixed>>, next_cursor: ?string}>
	 */
	public array $pages = array();

	/**
	 * Cursors requested.
	 *
	 * @var array<int, string>
	 */
	public array $requested = array();

	/**
	 * Calls of get_video().
	 *
	 * @var array<int, string>
	 */
	public array $lookups = array();

	/**
	 * Throw this from list_videos_page().
	 *
	 * @var ApiException|null
	 */
	public ?ApiException $fail = null;

	/**
	 * Warnings logged.
	 *
	 * @var int
	 */
	public int $logged = 0;

	/**
	 * Build lock state.
	 *
	 * @var array{owner: int, time: int}|null
	 */
	public ?array $lock = null;

	/**
	 * Stored delta.
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $delta_store = null;

	public float $now = 1000.0;

	public float $tick = 0.0;

	/**
	 * Scheduled events [hook => interval seconds|0 for single].
	 *
	 * @var array<string, int>
	 */
	public array $events = array();

	protected function set_up(): void {
		parent::set_up();
		$this->pages = array(
			'' => array(
				'items'       => array(
					array( 'uuid' => self::A, 'library_id' => self::LIB, 'status' => 'ready' ),
					array( 'uuid' => self::B, 'library_id' => self::L2, 'status' => 'processing' ),
				),
				'next_cursor' => 'c2',
			),
			'c2' => array(
				'items'       => array(
					array( 'uuid' => self::C, 'library_id' => self::LIB, 'status' => 'ready' ),
				),
				'next_cursor' => null,
			),
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( array_key_exists( $name, $this->options ) ) {
					return false;
				}
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->options[ $name ] );
				return true;
			}
		);
		Functions\when( 'add_filter' )->justReturn( true );
		Functions\when( 'wp_next_scheduled' )->alias( fn ( $hook ) => isset( $this->events[ $hook ] ) ? 5000 : false );
		Functions\when( 'wp_get_scheduled_event' )->alias(
			fn ( $hook ) => isset( $this->events[ $hook ] ) ? (object) array( 'interval' => $this->events[ $hook ] ) : false
		);
		Functions\when( 'wp_schedule_event' )->alias(
			function ( $time, $recurrence, $hook ) {
				$this->events[ $hook ] = 'videooptimizer_index_interval' === $recurrence ? Settings::index_interval() * 60 : 1;
				return true;
			}
		);
		Functions\when( 'wp_schedule_single_event' )->alias(
			function ( $time, $hook ) {
				$this->events[ $hook ] = 0;
				return true;
			}
		);
		Functions\when( 'wp_clear_scheduled_hook' )->alias(
			function ( $hook ) {
				unset( $this->events[ $hook ] );
				return 1;
			}
		);
	}

	private function client( string $token = 'tok' ): Client {
		$test = $this;

		return new class( static fn () => $token, 'https://api.videooptimizer.eu/api/v1', $test ) extends Client {
			public function __construct( callable $t, string $b, private $test ) {
				parent::__construct( $t, $b );
			}
			public function list_videos_checked( ?string $cursor = null ): array {
				$this->test->requested[] = (string) $cursor;
				$this->test->now        += $this->test->tick;
				if ( null !== $this->test->fail ) {
					throw $this->test->fail;
				}
				return $this->test->pages[ (string) $cursor ];
			}
			public function get_video( string $uuid ): array {
				$this->test->lookups[] = $uuid;
				throw new ApiException( 'Not found', 404 );
			}
		};
	}

	private function index( string $fp = 'fp', ?Client $client = null ): OwnershipIndex {
		$test = $this;

		return new class( $client ?? $this->client(), static fn () => $fp, fn () => $this->now, $test ) extends OwnershipIndex {
			public function __construct( Client $c, callable $f, callable $k, private $test ) {
				parent::__construct( $c, $f, $k );
			}
			protected function log( string $message ): void {
				++$this->test->logged;
			}
			protected function acquire_lock(): bool {
				$held = $this->test->lock ?? null;
				if ( null !== $held && (int) $held['time'] >= time() - OwnershipIndex::LOCK_TTL ) {
					return false;
				}
				$this->test->lock = array( 'owner' => spl_object_id( $this ), 'time' => time() );
				return true;
			}
			protected function read_delta_raw(): ?string {
				return null === $this->test->delta_store ? null : serialize( $this->test->delta_store );
			}
			protected function swap_delta( ?string $old, string $new ): bool {
				$current = null === $this->test->delta_store ? null : serialize( $this->test->delta_store );
				if ( $current !== $old ) {
					return false;
				}
				$this->test->delta_store = unserialize( $new );
				return true;
			}
			protected function release_lock(): void {
				if ( ( $this->test->lock['owner'] ?? null ) === spl_object_id( $this ) ) {
					$this->test->lock = null;
				}
			}
		};
	}

	public function test_build_pages_through_all_videos_and_stores_a_compact_non_autoloaded_snapshot(): void {
		$autoload = array();
		Functions\when( 'update_option' )->alias(
			function ( $name, $value, $auto = null ) use ( &$autoload ) {
				$this->options[ $name ] = $value;
				$autoload[ $name ]      = $auto;
				return true;
			}
		);
		$index  = $this->index();
		$result = $index->build();

		$this->assertSame( array( '', 'c2' ), $this->requested );
		$this->assertSame( array( 'status' => 'ok', 'count' => 3, 'complete' => true, 'pages' => 2 ), $result );
		$this->assertFalse( $autoload[ OwnershipIndex::OPTION ], 'not autoloaded' );
		$this->assertNull( $this->lock, 'the lock is released' );
		$this->assertSame( array( 'found' => true, 'library' => self::LIB, 'ready' => true ), $this->index()->lookup( self::A ) );
		$this->assertSame( array( 'found' => true, 'library' => self::L2, 'ready' => false ), $this->index()->lookup( self::B ) );
	}

	public function test_a_fresh_complete_snapshot_says_not_found_for_unknown_uuids(): void {
		$this->index()->build();

		$this->assertSame( array( 'found' => false ), $this->index()->lookup( '99999999-9999-4999-8999-999999999999' ) );
	}

	public function test_a_time_budget_hit_makes_the_snapshot_incomplete_and_warns_once(): void {
		$this->tick = 12.0; // Two pages take 24 s, the budget is 20 s.
		$result     = $this->index()->build();

		$this->assertSame( array( '', 'c2' ), $this->requested, 'the second page was still allowed to start at 12 s' );
		$this->assertTrue( $result['complete'], 'finished within two requests' );

		$this->requested = array();
		$this->tick      = 21.0;
		$this->pages['']['next_cursor'] = 'c2';
		$result                          = $this->index()->build();
		$this->assertSame( array( '' ), $this->requested );
		$this->assertFalse( $result['complete'] );
		$this->index()->build();
		$this->assertSame( 1, $this->logged, 'one warning a day' );

		$fresh = $this->index();
		$this->assertSame( array( 'found' => true, 'library' => self::LIB, 'ready' => true ), $fresh->lookup( self::A ) );
		$this->assertNull( $fresh->lookup( self::C ), 'incomplete: cannot conclude "not found"' );
	}

	public function test_the_page_budget_makes_the_snapshot_incomplete(): void {
		$this->pages = array();
		for ( $i = 0; $i < OwnershipIndex::MAX_PAGES + 5; $i++ ) {
			$this->pages[ 0 === $i ? '' : 'c' . $i ] = array(
				'items'       => array( array( 'uuid' => sprintf( '00000000-0000-4000-8000-%012d', $i ), 'library_id' => self::LIB, 'status' => 'ready' ) ),
				'next_cursor' => 'c' . ( $i + 1 ),
			);
		}
		$result = $this->index()->build();

		$this->assertSame( OwnershipIndex::MAX_PAGES, $result['pages'] );
		$this->assertFalse( $result['complete'] );
		$this->assertSame( OwnershipIndex::MAX_PAGES, $result['count'] );
	}

	public function test_a_failed_build_keeps_the_previous_snapshot_and_releases_the_lock(): void {
		$this->index()->build();
		$this->fail = new ApiException( 'down', 503 );
		$result     = $this->index()->build();

		$this->assertSame( 'failed', $result['status'] );
		$this->assertNull( $this->lock );
		$this->assertSame( array( 'found' => true, 'library' => self::LIB, 'ready' => true ), $this->index()->lookup( self::A ) );
	}

	public function test_only_one_build_runs_at_a_time_and_a_stale_lock_expires(): void {
		$this->lock = array( 'owner' => 0, 'time' => time() );
		$this->assertSame( 'locked', $this->index()->build()['status'] );
		$this->assertSame( array(), $this->requested, 'no API call while another build runs' );

		$this->lock = array( 'owner' => 0, 'time' => time() - OwnershipIndex::LOCK_TTL - 1 );
		$this->assertSame( 'ok', $this->index()->build()['status'] );
	}

	public function test_a_snapshot_of_another_token_or_older_than_twice_the_interval_is_missing_and_requests_a_refresh(): void {
		$this->index( 'one' )->build();
		$this->assertNull( $this->index( 'two' )->lookup( self::A ), 'scoped by the token' );
		$this->assertArrayHasKey( OwnershipIndex::HOOK_NOW, $this->events );

		$this->events = array();
		$this->transients = array();
		$this->options[ OwnershipIndex::META ]['built_at'] = time() - 2 * 15 * 60 - 5;
		$stale = $this->index( 'one' );
		$this->assertNull( $stale->lookup( self::A ), 'stale snapshot counts as missing' );
		$this->assertFalse( $stale->usable() );
		$this->assertArrayHasKey( OwnershipIndex::HOOK_NOW, $this->events, 'refreshed in the background' );

		$this->options[ OwnershipIndex::META ]['built_at'] = time() - 2 * 15 * 60 + 60;
		$this->assertTrue( $this->index( 'one' )->usable() );
	}

	public function test_a_refresh_request_is_throttled_and_never_builds_in_the_request(): void {
		$index = $this->index();
		$index->lookup( self::A );
		$index->lookup( self::B );

		$this->assertSame( array(), $this->requested );
		$this->assertSame( 1, $this->transient_writes[ OwnershipIndex::REQUESTED ] );
	}

	public function test_webhook_style_updates_add_change_and_remove_entries(): void {
		$this->index()->build();
		$index = $this->index();

		$index->apply( array( 'uuid' => strtoupper( self::B ), 'status' => 'ready' ) );
		$this->assertSame( array( 'found' => true, 'library' => self::L2, 'ready' => true ), $this->index()->lookup( self::B ), 'status flipped, library kept' );

		$new = '44444444-4444-4444-8444-444444444444';
		$index->apply( array( 'uuid' => $new, 'library_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'status' => 'processing' ) );
		$this->assertSame( array( 'found' => true, 'library' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'ready' => false ), $this->index()->lookup( $new ) );

		$index->apply( array( 'uuid' => '55555555-5555-4555-8555-555555555555', 'status' => 'ready' ) );
		$this->assertSame( array( 'found' => false ), $this->index()->lookup( '55555555-5555-4555-8555-555555555555' ), 'unknown library: not added' );

		$index->remove( self::A );
		$this->assertSame( array( 'found' => false ), $this->index()->lookup( self::A ) );
	}

	public function test_deleting_or_reprocessing_a_library_updates_its_videos(): void {
		$this->index()->build();
		$index = $this->index();

		$index->reset_library( strtoupper( self::LIB ) );
		$this->assertFalse( $this->index()->lookup( self::A )['ready'] );
		$this->assertFalse( $this->index()->lookup( self::C )['ready'] );

		$index->remove_library( self::LIB );
		$this->assertSame( array( 'found' => false ), $this->index()->lookup( self::A ) );
		$this->assertTrue( $this->index()->lookup( self::B )['found'], 'other libraries stay' );
	}

	public function test_updates_without_a_snapshot_do_nothing(): void {
		$this->index()->apply( array( 'uuid' => self::A, 'library_id' => self::LIB, 'status' => 'ready' ) );
		$this->index()->remove( self::A );

		$this->assertNull( $this->delta_store );
	}

	public function test_ten_thousand_videos_stay_well_below_two_megabytes(): void {
		$items = array();
		for ( $i = 0; $i < 100; $i++ ) {
			$items = array();
			for ( $j = 0; $j < 100; $j++ ) {
				$items[] = array( 'uuid' => wp_fake_uuid( $i * 100 + $j ), 'library_id' => 0 === $j % 2 ? self::LIB : self::L2, 'status' => 'ready' );
			}
			$this->pages[ 0 === $i ? '' : 'p' . $i ] = array( 'items' => $items, 'next_cursor' => $i < 99 ? 'p' . ( $i + 1 ) : null );
		}
		$this->index()->build();

		$this->assertLessThan( 1024 * 1024, strlen( serialize( $this->options[ OwnershipIndex::OPTION ] ) ) );
		$this->assertLessThan( 200, strlen( serialize( $this->options[ OwnershipIndex::META ] ) ), 'the meta option is tiny' );
		$this->assertCount( 10000, $this->options[ OwnershipIndex::OPTION ]['v'] );
	}

	public function test_a_fresh_complete_snapshot_needs_no_api_call_for_detail_lookups(): void {
		$this->index()->build();
		$this->lookups = array();
		$client        = $this->client();
		$ownership     = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );

		$this->assertSame( Ownership::FOUND, $ownership->check( self::A ) );
		$this->assertSame( Ownership::FOUND, $ownership->check( self::A, self::LIB ) );
		$this->assertSame( Ownership::NOT_FOUND, $ownership->check( self::A, self::L2 ), 'library check uses the snapshot' );
		$this->assertSame( Ownership::FOUND, $ownership->check( self::B ), 'not ready is found; the embed says "not ready yet"' );
		$this->assertSame( Ownership::NOT_FOUND, $ownership->check( '99999999-9999-4999-8999-999999999999' ) );
		$this->assertSame( array(), $this->lookups, 'zero per-uuid API calls' );
		$this->assertSame( array( '', 'c2' ), $this->requested, 'and no list call either' );
		$this->assertArrayNotHasKey( 'videooptimizer_own_fp_99999999-9999-4999-8999-999999999999', $this->transients, 'the snapshot answer is not cached as a verdict' );
	}

	public function test_random_uuids_never_use_up_the_lookup_budget_with_a_fresh_complete_snapshot(): void {
		$this->index()->build();
		$client    = $this->client();
		$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->assertSame( Ownership::NOT_FOUND, $ownership->check( wp_fake_uuid( $i ) ) );
		}

		$this->assertSame( array(), $this->lookups );
		$this->assertArrayNotHasKey( \ScaleCommerce\VideoOptimizer\Render\LookupLimit::KEY, $this->transients );
	}

	public function test_an_incomplete_or_missing_snapshot_falls_back_to_the_lookup_with_the_budget(): void {
		$client    = $this->client();
		$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );
		$this->assertSame( Ownership::NOT_FOUND, $ownership->check( self::A ) );
		$this->assertSame( array( self::A ), $this->lookups, 'no snapshot: per-uuid lookup' );

		$this->lookups = array();
		$this->tick    = 30.0;
		$this->index( 'fp', $client )->build();
		$this->tick = 0.0;
		$ownership  = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );
		$this->assertSame( Ownership::FOUND, $ownership->check( self::A ), 'in the incomplete snapshot' );
		$this->assertSame( array(), $this->lookups );
		$this->assertSame( Ownership::NOT_FOUND, $ownership->check( self::C ) );
		$this->assertSame( array( self::C ), $this->lookups, 'not in an incomplete snapshot: per-uuid lookup' );
	}

	public function test_a_new_video_in_the_snapshot_beats_a_cached_negative_result(): void {
		$client = $this->client();
		$this->transients[ 'videooptimizer_own_fp_' . self::A ] = array( 'state' => 'not_found' );
		$this->index( 'fp', $client )->build();
		$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );

		$this->assertSame( Ownership::FOUND, $ownership->check( self::A ) );
	}

	public function test_the_schedule_follows_the_interval_setting(): void {
		$this->options[ Settings::OPTION ] = array( 'ownership_index_interval' => 30 );
		$schedules                          = OwnershipIndex::add_schedule( array() );
		$this->assertSame( 1800, $schedules[ OwnershipIndex::SCHEDULE ]['interval'] );

		OwnershipIndex::schedule();
		$this->assertSame( 1800, $this->events[ OwnershipIndex::HOOK ] );

		$this->options[ Settings::OPTION ] = array( 'ownership_index_interval' => 60 );
		OwnershipIndex::schedule();
		$this->assertSame( 3600, $this->events[ OwnershipIndex::HOOK ], 'rescheduled with the new interval' );

		OwnershipIndex::unschedule();
		$this->assertSame( array(), $this->events );
	}

	public function test_nothing_is_scheduled_or_requested_without_a_token(): void {
		$client = new class( static fn () => null, 'https://api.videooptimizer.eu/api/v1' ) extends Client {};
		$index  = new OwnershipIndex( $client, static fn () => '', fn () => $this->now );
		$index->ensure_scheduled();
		$index->lookup( self::A );

		$this->assertSame( array(), $this->events );
	}

	public function test_a_positive_verdict_beats_an_index_miss(): void {
		$client = $this->client();
		$this->index( 'fp', $client )->build();
		$unknown = '99999999-9999-4999-8999-999999999999';
		$this->transients[ 'videooptimizer_own_fp_' . $unknown ] = array( 'state' => 'found', 'library' => self::LIB );
		$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );

		$this->assertSame( Ownership::FOUND, $ownership->check( $unknown ), 'seeded by a list page, not in the index yet' );
		$this->assertSame( array(), $this->lookups );
	}

	public function test_a_video_deleted_in_videooptimizer_costs_one_embed_call_in_two_requests(): void {
		$client = $this->client();
		$this->index( 'fp', $client )->build();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'is_singular' )->justReturn( true );
		$_GET['vo_video'] = self::A;
		$embed_calls      = 0;
		$forgotten        = 0;
		$embeds           = $this->createMock( \ScaleCommerce\VideoOptimizer\Render\EmbedRepository::class );
		$embeds->method( 'get' )->willReturnCallback(
			function () use ( &$embed_calls ) {
				++$embed_calls;
				return null;
			}
		);
		$embeds->method( 'failure' )->willReturn( array( 'status' => 404, 'outage' => false ) );
		$embeds->method( 'forget' )->willReturnCallback(
			function () use ( &$forgotten ) {
				++$forgotten;
			}
		);
		Functions\when( 'do_action' )->alias(
			function ( $hook, ...$args ) use ( $client ) {
				if ( OwnershipIndex::REMOVE === $hook ) {
					$this->index( 'fp', $client )->remove( ...$args );
				}
			}
		);
		for ( $request = 0; $request < 2; $request++ ) {
			$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );
			$detail    = new \ScaleCommerce\VideoOptimizer\Render\DetailPage( $embeds, $ownership );
			$this->assertSame( Ownership::NOT_FOUND, $detail->resolve( '' )['state'] );
		}

		$this->assertSame( 1, $embed_calls, 'the second request is answered from the index' );
		$this->assertSame( 0, $forgotten, 'the embed failure marker is kept' );
		$this->assertSame( array(), $this->lookups );
		$_GET = array();
	}

	public function test_only_full_video_objects_update_the_index(): void {
		$this->index()->build();
		$index = $this->index();
		$index->apply( array( 'success' => true, 'uuid' => self::A ) );
		$index->apply( array( 'uuid' => '66666666-6666-4666-8666-666666666666', 'library_id' => self::LIB ) );

		$this->assertSame( array( 'found' => false ), $this->index()->lookup( '66666666-6666-4666-8666-666666666666' ) );
		$this->assertTrue( $this->index()->lookup( self::A )['ready'], 'no status: untouched' );
	}

	public function test_a_malformed_page_aborts_the_build_and_keeps_the_previous_snapshot(): void {
		$this->index()->build();
		$this->fail = new ApiException( 'Unexpected response from the video list.', 502 );
		$this->assertSame( 'failed', $this->index()->build()['status'] );
		$status = $this->index()->status();
		$this->assertSame( 3, $status['count'] );
		$this->assertTrue( $status['failed'] );
	}

	public function test_incremental_changes_survive_a_build_that_was_running(): void {
		$this->index()->build();
		$during = $this->index();
		$new    = '44444444-4444-4444-8444-444444444444';
		// A webhook arrives while another build is between its reads and its write: simulated by a delta
		// timestamped after the build started.
		$this->delta_store = array( 'u' => array( $new => array( self::LIB, true, time() + 5 ) ), 'd' => array( self::A => time() + 5 ), 'l' => array() );
		$during->build();

		$fresh = $this->index();
		$this->assertTrue( $fresh->lookup( $new )['found'] );
		$this->assertSame( array( 'found' => false ), $fresh->lookup( self::A ) );
		$this->assertSame( array( 'u' => array(), 'd' => array(), 'l' => array() ), $this->delta_store, 'merged deltas are pruned' );
	}

	public function test_the_freshness_check_does_not_load_the_big_snapshot(): void {
		$this->index()->build();
		$reads = array();
		Functions\when( 'get_option' )->alias(
			function ( $name, $default = false ) use ( &$reads ) {
				$reads[] = $name;
				return $this->options[ $name ] ?? $default;
			}
		);
		$index = $this->index();
		$index->usable();
		$index->status();

		$this->assertNotContains( OwnershipIndex::OPTION, $reads );
	}

	public function test_a_failure_before_the_first_snapshot_is_recorded_with_its_message_and_logged_once(): void {
		$this->fail = new ApiException( 'Your plan does not include the API.', 403 );
		$this->assertSame( 'failed', $this->index()->build()['status'] );
		$this->index()->build();
		$status = $this->index()->status();

		$this->assertTrue( $status['failed'] );
		$this->assertNotSame( '', $status['message'] );
		$this->assertSame( 0, $status['built_at'] );
		$this->assertFalse( $status['fresh'] );
		$this->assertSame( 1, $this->logged, 'logged once an hour' );
		$this->assertNull( $this->index()->lookup( self::A ) );
	}

	public function test_a_refresh_right_after_a_build_is_skipped_unless_forced(): void {
		$this->index()->build();
		$this->requested = array();
		$this->index()->refresh();
		$this->assertSame( array(), $this->requested, 'grace: the other event just built it' );

		$this->options[ OwnershipIndex::META ]['built_at'] = time() - 120;
		$this->index()->refresh();
		$this->assertSame( array( '', 'c2' ), $this->requested );
	}

	public function test_a_stale_index_takes_no_delta_writes(): void {
		$this->index()->build();
		$this->delta_store = null;
		$this->options[ OwnershipIndex::META ]['built_at'] = time() - 3 * 15 * 60;
		$index = $this->index();
		$index->remove( self::A );
		$index->apply( array( 'uuid' => self::B, 'library_id' => self::LIB, 'status' => 'ready' ) );
		$index->remove_library( self::LIB );

		$this->assertNull( $this->delta_store );
	}

	public function test_a_snapshot_from_another_build_than_the_meta_counts_as_missing(): void {
		$this->index()->build();
		$this->options[ OwnershipIndex::META ]['built_at'] += 1;

		$this->assertNull( $this->index()->lookup( self::A ) );
	}

	public function test_a_cached_positive_verdict_does_not_load_the_snapshot(): void {
		$client = $this->client();
		$this->index( 'fp', $client )->build();
		$this->transients[ 'videooptimizer_own_fp_' . self::C ] = array( 'state' => 'found', 'library' => self::LIB );
		$reads = array();
		Functions\when( 'get_option' )->alias(
			function ( $name, $default = false ) use ( &$reads ) {
				$reads[] = $name;
				return $this->options[ $name ] ?? $default;
			}
		);
		$ownership = new Ownership( $client, static fn () => 'fp', $this->index( 'fp', $client ) );

		$this->assertSame( Ownership::FOUND, $ownership->check( self::C ) );
		$this->assertNotContains( OwnershipIndex::OPTION, $reads );
	}

	public function test_status_reports_count_time_and_completeness(): void {
		$this->assertSame( 0, $this->index()->status()['count'] );
		$this->index()->build();
		$status = $this->index()->status();

		$this->assertSame( 3, $status['count'] );
		$this->assertTrue( $status['complete'] );
		$this->assertTrue( $status['fresh'] );
		$this->assertSame( 15, $status['interval'] );
	}
}

/**
 * A distinct valid uuid for a number.
 *
 * @param int $n Number.
 */
function wp_fake_uuid( int $n ): string {
	return sprintf( '00000000-0000-4000-8000-%012d', $n );
}
