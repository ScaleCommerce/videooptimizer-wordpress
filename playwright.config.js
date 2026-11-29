/**
 * End-to-end tests (`just e2e`, `just e2e-live`, CI).
 *
 *  - fake: admin, editor and frontend specs against the local fake API (tests/e2e/fake-api). Needs a
 *    WordPress with the fake-API mu-plugin (tests/e2e/mu-plugin) and WP_BASE_URL / WP_USERNAME / WP_PASSWORD.
 *  - live: read-only smoke tests against the real API and the demo content (WP_URL, WOO_URL).
 */
const { defineConfig, devices } = require( '@playwright/test' );

const fakePort = Number( process.env.E2E_FAKE_PORT || 4710 );

module.exports = defineConfig( {
	testDir: './tests/e2e',
	timeout: 60_000,
	retries: process.env.CI ? 1 : 0,
	workers: 1,
	reporter: process.env.CI
		? [ [ 'list' ], [ 'html', { open: 'never' } ] ]
		: [ [ 'list' ] ],
	use: {
		...devices[ 'Desktop Chrome' ],
		launchOptions: { args: [ '--disable-dev-shm-usage' ] },
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		...( process.env.E2E_CHANNEL ? { channel: process.env.E2E_CHANNEL } : {} ),
		trace: 'retain-on-failure',
	},
	projects: [
		{
			name: 'setup',
			testDir: './tests/e2e/setup',
			testMatch: /.*\.setup\.js/,
		},
		{
			name: 'fake',
			dependencies: [ 'setup' ],
			testDir: './tests/e2e/specs',
			use: {
				storageState: 'artifacts/storage-states/admin.json',
			},
		},
		{ name: 'live', testDir: './tests/e2e/live' },
	],
	webServer: {
		command: 'node tests/e2e/fake-api/server.js',
		url: `http://localhost:${ fakePort }/__health`,
		reuseExistingServer: true,
		timeout: 20_000,
	},
} );
