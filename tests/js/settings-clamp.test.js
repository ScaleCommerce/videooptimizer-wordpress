/**
 * Client-side limits of the numeric settings.
 */
import {
	NUMBER_LIMITS,
	clampSettings,
} from '../../assets/src/admin/settings-clamp';

describe( 'clampSettings', () => {
	it( 'mirrors the server limits', () => {
		expect( NUMBER_LIMITS ).toEqual( {
			ownership_index_interval: [ 5, 1440 ],
			lookup_budget_site: [ 1, 1000 ],
			lookup_budget_client: [ 1, 1000 ],
		} );
	} );

	it( 'keeps values in range and reports nothing adjusted', () => {
		const result = clampSettings( {
			lookup_budget_site: '30',
			woo_tab: true,
		} );
		expect( result.values ).toEqual( {
			lookup_budget_site: 30,
			woo_tab: true,
		} );
		expect( result.adjusted ).toEqual( [] );
	} );

	it( 'clamps out-of-range values and names the adjusted keys', () => {
		const result = clampSettings( {
			ownership_index_interval: '2',
			lookup_budget_site: 5000,
			lookup_budget_client: '10',
		} );
		expect( result.values ).toEqual( {
			ownership_index_interval: 5,
			lookup_budget_site: 1000,
			lookup_budget_client: 10,
		} );
		expect( result.adjusted ).toEqual( [
			'ownership_index_interval',
			'lookup_budget_site',
		] );
	} );

	it( 'keeps the saved value for empty or non-numeric input', () => {
		const result = clampSettings( {
			lookup_budget_client: '',
			lookup_budget_site: 'abc',
		} );
		expect( result.values ).toEqual( {} );
		expect( result.adjusted ).toEqual( [
			'lookup_budget_site',
			'lookup_budget_client',
		] );
	} );
} );
