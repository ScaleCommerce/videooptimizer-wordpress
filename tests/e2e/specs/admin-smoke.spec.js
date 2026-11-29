/**
 * Admin smoke: every screen of the app loads without console errors, raw translation keys or
 * unreplaced placeholders, in English and German.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { UUID, setLocale, rawKeys } = require( '../helpers' );

const SCREENS = [
	[ 'videos', '#/', 'Fixture video one' ],
	[ 'libraries', '#/libraries', 'E2E Library' ],
	[ 'settings', '#/settings', null ],
	[ 'video detail', `#/video/${ UUID.one }`, UUID.one ],
];

for ( const locale of [ 'en_US', 'de_DE' ] ) {
	test.describe( `admin smoke (${ locale })`, () => {
		test.beforeAll( async ( { requestUtils } ) => {
			await setLocale( requestUtils, locale );
		} );
		test.afterAll( async ( { requestUtils } ) => {
			await setLocale( requestUtils, 'en_US' );
		} );

		for ( const [ name, hash, expected ] of SCREENS ) {
			test( `${ name } loads clean`, async ( { page } ) => {
				const errors = [];
				page.on( 'pageerror', ( e ) => errors.push( e.message ) );
				page.on( 'console', ( m ) => {
					if ( m.type() === 'error' ) {
						errors.push( m.text() );
					}
				} );
				await page.goto(
					'/wp-admin/admin.php?page=videooptimizer' + hash
				);
				const app = page.locator( '#videooptimizer-admin' ).first();
				await expect( app ).toBeVisible();
				if ( expected ) {
					await expect( app ).toContainText( expected );
				}
				await expect(
					page.locator( '.components-spinner' )
				).toHaveCount( 0, {
					timeout: 15_000,
				} );
				const text = await app.innerText();
				expect( rawKeys( text ) ).toEqual( [] );
				expect( errors ).toEqual( [] );
				expect(
					await page.locator( 'h1' ).first().textContent()
				).toMatch( /VideoOptimizer/ );
			} );
		}
	} );
}
