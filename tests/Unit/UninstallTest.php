<?php
/**
 * Deleting the plugin removes what it stored.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Unit;

use Brain\Monkey\Functions;
use ScaleCommerce\VideoOptimizer\Media\DeleteOffers;

final class UninstallTest extends TestCase {

	public function test_removes_the_delete_offers_of_every_user(): void {
		$deleted = array();
		Functions\when( 'delete_option' )->justReturn( true );
		Functions\when( 'wp_clear_scheduled_hook' )->justReturn( 0 );
		Functions\when( 'delete_metadata' )->alias(
			static function ( ...$args ) use ( &$deleted ) {
				$deleted[] = $args;
				return true;
			}
		);
		$GLOBALS['wpdb'] = new class() {
			public string $options  = 'wp_options';
			public string $postmeta = 'wp_postmeta';
			public function query( string $sql ): int {
				return 0;
			}
		};
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'videooptimizer/videooptimizer.php' );

		require dirname( __DIR__, 2 ) . '/uninstall.php';
		unset( $GLOBALS['wpdb'] );

		$this->assertContains( array( 'user', 0, DeleteOffers::META, '', true ), $deleted );
	}
}
