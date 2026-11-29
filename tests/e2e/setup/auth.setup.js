/**
 * Setup project of the fake-API suite: logs in once (storage state), resets the fake API and fails fast
 * when the site does not talk to it, so no spec ever writes to a real VideoOptimizer account.
 */
const {
	test: setup,
	expect,
	RequestUtils,
} = require( '@wordpress/e2e-test-utils-playwright' );
const { request } = require( '@playwright/test' );
const { FAKE, LIBRARY } = require( '../helpers' );

setup(
	'log in, reset the fake API and verify the redirect',
	async ( { baseURL } ) => {
		const requestUtils = await RequestUtils.setup( {
			baseURL,
			storageStatePath: 'artifacts/storage-states/admin.json',
			user: {
				username: process.env.WP_USERNAME || 'admin',
				password: process.env.WP_PASSWORD || 'password',
			},
		} );
		await requestUtils.setupRest();

		const fake = await request.newContext();
		await expect( await fake.post( `${ FAKE }/__reset` ) ).toBeOK();
		await fake.dispose();

		// The plugin must reach the fake API (mu-plugin + option videooptimizer_e2e_api), never the real one.
		const libraries = await requestUtils.rest( {
			path: '/videooptimizer/v1/libraries',
		} );
		const ids = JSON.stringify( libraries );
		expect(
			ids.includes( LIBRARY ),
			'The site does not use the fake VideoOptimizer API (mu-plugin/option missing); refusing to run write specs.'
		).toBe( true );
	}
);
