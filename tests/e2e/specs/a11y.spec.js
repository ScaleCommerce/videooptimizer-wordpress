/**
 * axe-core scan: no serious or critical violations on the admin screens and a page with the blocks.
 */
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { UUID, control } = require( '../helpers' );

const created = [];
test.beforeAll( async ( { request } ) => {
	await control.reset( request );
} );
test.afterAll( async ( { requestUtils } ) => {
	for ( const id of created.splice( 0 ) ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	}
} );

async function scan( page, include ) {
	const results = await new AxeBuilder( { page } )
		.include( include )
		.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ] )
		.analyze();
	return results.violations
		.filter( ( v ) => [ 'serious', 'critical' ].includes( v.impact ) )
		.map(
			( v ) =>
				`${ v.id }: ${ v.nodes
					.map( ( n ) => n.target.join( ' ' ) )
					.join( ' | ' ) }`
		);
}

const SCREENS = [
	[ 'videos', '#/' ],
	[ 'libraries', '#/libraries' ],
	[ 'settings', '#/settings' ],
	[ 'video detail', `#/video/${ UUID.one }` ],
];

for ( const [ name, hash ] of SCREENS ) {
	test( `admin ${ name } has no serious accessibility violations`, async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/admin.php?page=videooptimizer' + hash );
		await expect(
			page.locator( '#videooptimizer-admin .components-spinner' )
		).toHaveCount( 0 );
		await expect(
			page.locator( '#videooptimizer-admin' )
		).not.toContainText( 'Loading…' );
		expect( await scan( page, '#videooptimizer-admin' ) ).toEqual( [] );
	} );
}

test( 'a page with the blocks has no serious accessibility violations', async ( {
	page,
	requestUtils,
} ) => {
	const blocks = [
		[
			'video',
			{ uuid: UUID.one, player: 'native', presentation: 'facade' },
		],
		[ 'media-split', { uuid: UUID.one } ],
		[ 'spotlight', { uuid: UUID.one, headline: 'Spotlight' } ],
		[
			'video-grid',
			{ items: [ { uuid: UUID.one, label: 'One' } ], headline: 'Grid' },
		],
		[ 'video-chapters', { uuid: UUID.one, scenes: 3 } ],
	]
		.map(
			( [ n, a ] ) =>
				`<!-- wp:videooptimizer/${ n } ${ JSON.stringify( a ) } /-->`
		)
		.join( '\n' );
	const created_ = await requestUtils.createPage( {
		title: 'E2E a11y',
		content: blocks,
		status: 'publish',
	} );
	created.push( created_.id );
	await page.route( /player\.videooptimizer\.eu/, ( route ) =>
		route.fulfill( { contentType: 'text/html', body: '' } )
	);
	// No reveal animation: axe would measure contrast on a half-transparent element.
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	await page.goto( created_.link );
	expect( await scan( page, '.entry-content, main' ) ).toEqual( [] );
} );
