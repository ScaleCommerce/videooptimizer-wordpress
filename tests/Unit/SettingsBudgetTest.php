<?php
/**
 * Numeric settings: lookup budgets and the index interval.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Unit;

use ScaleCommerce\VideoOptimizer\Render\LookupLimit;
use ScaleCommerce\VideoOptimizer\Settings\Settings;
use ScaleCommerce\VideoOptimizer\Settings\TokenCipher;

final class SettingsBudgetTest extends TestCase {

	public function test_defaults_are_the_former_fixed_values(): void {
		$this->assertSame( 30, Settings::lookup_budget_site() );
		$this->assertSame( 10, Settings::lookup_budget_client() );
		$this->assertSame( 15, Settings::index_interval() );
	}

	public function test_values_are_sanitized_to_their_ranges(): void {
		$settings = new Settings( new TokenCipher( 'k' ) );
		$settings->update(
			array(
				'lookup_budget_site'       => '5000',
				'lookup_budget_client'     => '0',
				'ownership_index_interval' => '2',
			)
		);
		$this->assertSame( 1000, Settings::lookup_budget_site() );
		$this->assertSame( 1, Settings::lookup_budget_client() );
		$this->assertSame( 5, Settings::index_interval() );

		$settings->update( array( 'ownership_index_interval' => '99999', 'lookup_budget_site' => '77' ) );
		$this->assertSame( 1440, Settings::index_interval() );
		$this->assertSame( 77, Settings::lookup_budget_site() );

		$settings->update( array( 'lookup_budget_site' => 'abc', 'ownership_index_interval' => array() ) );
		$this->assertSame( 77, Settings::lookup_budget_site(), 'garbage is ignored' );
		$this->assertSame( 1440, Settings::index_interval() );
	}

	public function test_a_garbage_stored_value_falls_back_to_the_default(): void {
		$this->options[ Settings::OPTION ] = array( 'lookup_budget_site' => 'x', 'ownership_index_interval' => 99999 );

		$this->assertSame( 30, Settings::lookup_budget_site() );
		$this->assertSame( 1440, Settings::index_interval() );
	}

	public function test_the_lookup_limit_uses_the_configured_budgets(): void {
		$this->options[ Settings::OPTION ] = array( 'lookup_budget_site' => 3, 'lookup_budget_client' => 2 );

		$this->assertTrue( LookupLimit::reserve() );
		$this->assertTrue( LookupLimit::reserve() );
		$this->assertFalse( LookupLimit::reserve(), 'the client share of 2 is used up' );

		$this->options[ Settings::OPTION ]['lookup_budget_client'] = 50;
		$this->assertTrue( LookupLimit::reserve() );
		$this->assertFalse( LookupLimit::reserve(), 'the site pool of 3 is used up' );
	}
}
