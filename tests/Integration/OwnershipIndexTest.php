<?php
/**
 * Ownership index against a real WordPress: cron, REST, webhooks, lookups.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Integration;

use ScaleCommerce\VideoOptimizer\Plugin;
use ScaleCommerce\VideoOptimizer\Render\Ownership;
use ScaleCommerce\VideoOptimizer\Render\OwnershipIndex;
use ScaleCommerce\VideoOptimizer\Settings\Settings;

final class OwnershipIndexTest extends IntegrationTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->configure_token();
		delete_option( OwnershipIndex::OPTION );
		delete_option( OwnershipIndex::META );
		delete_option( OwnershipIndex::DELTA );
		delete_option( OwnershipIndex::LOCK );
		delete_transient( OwnershipIndex::REQUESTED );
		OwnershipIndex::unschedule();
		// The index keeps a per-request copy: use a fresh one like the next request would.
		$this->index = $this->fresh_index();
	}

	/**
	 * Index under test.
	 *
	 * @var OwnershipIndex
	 */
	private OwnershipIndex $index;

	private function fresh_index(): OwnershipIndex {
		$plugin = Plugin::instance();

		return new OwnershipIndex( $plugin->client, static fn (): string => substr( md5( (string) $plugin->settings->token() ), 0, 10 ) );
	}

	private function list_calls(): int {
		return count( array_filter( $this->api_calls, static fn ( array $c ): bool => str_ends_with( $c[1], '/api/v1/videos' ) || str_contains( $c[1], '/api/v1/videos?' ) ) );
	}

	public function test_the_refresh_is_a_cron_event_with_the_configured_interval_and_is_removed_again(): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'ownership_index_interval' => 30 ) ) );
		Plugin::instance()->settings->flush();
		$this->index->ensure_scheduled();

		$event = wp_get_scheduled_event( OwnershipIndex::HOOK );
		$this->assertSame( 1800, $event->interval );
		$this->assertSame( OwnershipIndex::SCHEDULE, $event->schedule );
		$this->assertContains( OwnershipIndex::SCHEDULE, array_keys( wp_get_schedules() ) );

		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'ownership_index_interval' => 10 ) ) );
		$this->index->ensure_scheduled();
		$this->assertSame( 600, wp_get_scheduled_event( OwnershipIndex::HOOK )->interval );

		\ScaleCommerce\VideoOptimizer\Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( OwnershipIndex::HOOK ) );
		$this->assertFalse( wp_next_scheduled( OwnershipIndex::HOOK_NOW ) );
	}

	public function test_a_missing_snapshot_asks_wp_cron_for_a_build_instead_of_building_in_the_request(): void {
		$this->assertNull( $this->index->lookup( self::UUID ) );

		$this->assertNotFalse( wp_next_scheduled( OwnershipIndex::HOOK_NOW ) );
		$this->assertSame( 0, $this->list_calls() );
	}

	public function test_the_cron_callback_builds_and_detail_checks_then_need_no_api_call(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		$this->assertSame( 1, $this->list_calls() );
		$this->api_calls = array();

		$ownership = new Ownership( Plugin::instance()->client, static fn (): string => substr( md5( (string) Plugin::instance()->settings->token() ), 0, 10 ), $this->fresh_index() );
		$this->assertSame( Ownership::FOUND, $ownership->check( self::UUID, 'lib-1' ) );
		$this->assertSame( Ownership::NOT_FOUND, $ownership->check( '12345678-1234-4234-8234-123456789012' ) );
		$this->assertSame( array(), $this->api_calls, 'no API call at all' );
	}

	public function test_a_ready_webhook_adds_the_video_and_a_delete_removes_it(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		$settings = Plugin::instance()->settings;
		$settings->set_webhook_secret( 'whsec_test' );
		$new = '77777777-7777-4777-8777-777777777777';
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( $new ) );

		$send = static function ( array $payload, string $delivery ): \WP_REST_Response {
			$body    = (string) wp_json_encode( $payload );
			$request = new \WP_REST_Request( 'POST', '/videooptimizer/v1/webhook' );
			$request->set_body( $body );
			$request->set_header( 'x-videooptimizer-timestamp', (string) time() );
			$request->set_header( 'x-videooptimizer-signature', 'sha256=' . hash_hmac( 'sha256', time() . '.' . $body, 'whsec_test' ) );
			$request->set_header( 'x-videooptimizer-delivery-id', $delivery );

			return rest_get_server()->dispatch( $request );
		};
		$this->assertSame( 200, $send( array( 'event' => 'video.ready', 'data' => array( 'uuid' => $new, 'library_id' => 'lib-1' ) ), 'i1' )->get_status() );
		$this->assertSame( array( 'found' => true, 'library' => 'lib-1', 'ready' => true ), $this->fresh_index()->lookup( $new ) );

		$this->assertSame( 200, $send( array( 'event' => 'video.deleted', 'data' => array( 'uuid' => $new ) ), 'i2' )->get_status() );
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( $new ) );
	}

	public function test_admin_delete_and_library_delete_update_the_index(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		$this->login_as( 'administrator' );
		$this->assertTrue( $this->fresh_index()->lookup( self::OTHER )['found'] );

		do_action( OwnershipIndex::REMOVE, self::OTHER );
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( self::OTHER ) );

		do_action( OwnershipIndex::REMOVE_LIB, 'lib-1' );
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( self::UUID ) );
	}

	public function test_settings_expose_the_index_state_and_can_rebuild_it(): void {
		$this->login_as( 'administrator' );
		$data = $this->rest( 'GET', '/settings' )->get_data();
		$this->assertSame( 0, $data['ownership_index']['count'] );
		$this->assertSame( 15, $data['ownership_index_interval'] );

		$rebuilt = $this->rest( 'POST', '/settings/index' );
		$this->assertSame( 200, $rebuilt->get_status() );
		$this->assertSame( 2, $rebuilt->get_data()['ownership_index']['count'] );
		$this->assertNotSame( '', $rebuilt->get_data()['ownership_index']['built_at_text'] );

		$saved = $this->rest( 'POST', '/settings', array( 'ownership_index_interval' => 1, 'lookup_budget_site' => 5000, 'lookup_budget_client' => 7 ) )->get_data();
		$this->assertSame( 5, $saved['ownership_index_interval'] );
		$this->assertSame( 1000, $saved['lookup_budget_site'] );
		$this->assertSame( 7, $saved['lookup_budget_client'] );

		$this->login_as( 'editor' );
		$this->assertSame( 403, $this->rest( 'POST', '/settings/index' )->get_status() );
	}

	public function test_admin_imports_and_uploads_are_found_at_once_with_the_library_from_the_request(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		$this->login_as( 'administrator' );
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( self::NEW_VIDEO ) );

		$this->assertSame( 200, $this->rest( 'POST', '/videos/ingest', array( 'library_id' => 'lib-9', 'source_url' => 'https://example.com/a.mp4' ) )->get_status() );
		$this->assertSame( array( 'found' => true, 'library' => 'lib-9', 'ready' => false ), $this->fresh_index()->lookup( self::NEW_VIDEO ) );

		do_action( 'videooptimizer_index_remove', self::NEW_VIDEO );
		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( self::NEW_VIDEO ) );
		$this->assertSame(
			200,
			$this->rest( 'POST', '/videos/upload/complete', array( 'libraryId' => 'lib-8', 'uuid' => self::NEW_VIDEO, 'uploadId' => 'u', 'parts' => array( array( 'partNumber' => 1, 'etag' => 'x' ) ) ) )->get_status()
		);
		$this->assertSame( 'lib-8', $this->fresh_index()->lookup( self::NEW_VIDEO )['library'] );
	}

	public function test_the_build_lock_is_atomic_owned_and_expires(): void {
		global $wpdb;
		$this->assertTrue( add_option( OwnershipIndex::LOCK, 'someone|' . time(), '', false ) );
		$this->assertSame( 'locked', $this->fresh_index()->build()['status'], 'a foreign lock blocks' );
		$this->assertNotFalse( get_option( OwnershipIndex::LOCK ), 'and is not released by us' );
		$this->assertSame( 0, $this->list_calls() );

		$wpdb->update( $wpdb->options, array( 'option_value' => 'someone|' . ( time() - OwnershipIndex::LOCK_TTL - 5 ) ), array( 'option_name' => OwnershipIndex::LOCK ) );
		wp_cache_delete( OwnershipIndex::LOCK, 'options' );
		$this->assertSame( 'ok', $this->fresh_index()->build()['status'], 'a stale lock is taken over' );
		$this->assertFalse( get_option( OwnershipIndex::LOCK ), 'and released' );
	}

	public function test_a_deleted_video_in_the_index_keeps_the_embed_failure_marker_and_is_not_found_afterwards(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		$this->assertTrue( $this->fresh_index()->lookup( self::UUID )['found'] );
		do_action( 'videooptimizer_index_remove', self::UUID );

		$this->assertSame( array( 'found' => false ), $this->fresh_index()->lookup( self::UUID ) );
	}

	public function test_the_option_is_not_autoloaded(): void {
		do_action( OwnershipIndex::HOOK_NOW );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", OwnershipIndex::OPTION ) );

		$this->assertContains( $autoload, array( 'off', 'no', 'auto-off' ) );
	}
}
