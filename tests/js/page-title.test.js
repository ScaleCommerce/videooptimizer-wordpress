import { buildTitle } from '../../assets/src/admin/page-title';

describe( 'buildTitle', () => {
	it( 'replaces the screen name and keeps the site part', () => {
		expect( buildTitle( 'Settings', 'Videos ‹ My Site — WordPress' ) ).toBe(
			'Settings ‹ My Site — WordPress'
		);
	} );

	it( 'works with a title that has no screen name', () => {
		expect( buildTitle( 'Settings', 'My Site' ) ).toBe(
			'Settings ‹ My Site'
		);
	} );
} );
