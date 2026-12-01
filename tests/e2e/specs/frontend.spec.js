/**
 * Frontend with the fake API: facade playback, lightbox, chapters, mini player, list -> detail,
 * unknown uuid, hero pause button opt-out. Pages are created through the REST API.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { UUID, control } = require( '../helpers' );

const block = ( name, attrs = {} ) =>
	`<!-- wp:videooptimizer/${ name } ${ JSON.stringify( attrs ) } /-->`;
const spacer =
	'<!-- wp:spacer {"height":"1400px"} --><div style="height:1400px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->';

test.beforeAll( async ( { request } ) => {
	await control.reset( request );
} );
// Only the pages this file created are deleted (never deleteAllPages(): it would wipe demo content).
const created = [];
test.afterAll( async ( { requestUtils } ) => {
	for ( const id of created.splice( 0 ) ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	}
} );
test.beforeEach( async ( { page } ) => {
	// The hosted player is an iframe to the real player host: keep the suite offline.
	await page.route( /player\.videooptimizer\.eu/, ( route ) =>
		route.fulfill( {
			contentType: 'text/html',
			body: '<html><body></body></html>',
		} )
	);
} );

async function pageWith( requestUtils, content, title = 'E2E page' ) {
	const page = await requestUtils.createPage( {
		title,
		content,
		status: 'publish',
	} );
	created.push( page.id );
	return page.link;
}

test( 'facade loads no media before the click and then starts the native player', async ( {
	page,
	requestUtils,
} ) => {
	const url = await pageWith(
		requestUtils,
		block( 'video', {
			uuid: UUID.one,
			player: 'native',
			presentation: 'facade',
		} )
	);
	const media = [];
	page.on( 'request', ( r ) => {
		if ( /\/media\/(hls|video)/.test( r.url() ) ) {
			media.push( r.url() );
		}
	} );
	await page.goto( url );
	const facade = page.locator( '.vo-facade' ).first();
	await expect( facade ).toBeVisible();
	expect( media ).toEqual( [] );
	await facade.click();
	await expect( page.locator( '.vo-frame video' ) ).toBeVisible();
	await expect
		.poll( () => media.length, { timeout: 15_000 } )
		.toBeGreaterThan( 0 );
} );

test( 'lightbox opens as a modal, closes with Escape and returns focus', async ( {
	page,
	requestUtils,
} ) => {
	const url = await pageWith(
		requestUtils,
		block( 'spotlight', { uuid: UUID.one, headline: 'Lightbox' } )
	);
	await page.goto( url );
	const trigger = page.locator( '.vo-spotlight [data-vo-lightbox]' );
	await trigger.click();
	const box = page.locator( '.vo-lightbox' );
	await expect( box ).toHaveAttribute( 'open', '' );
	expect( await box.evaluate( ( el ) => el.matches( ':modal' ) ) ).toBe(
		true
	);
	await expect( box.locator( '.vo-lightbox__close' ) ).toBeFocused();
	await page.keyboard.press( 'Escape' );
	await expect( box ).not.toHaveAttribute( 'open', '' );
	await expect( trigger ).toBeFocused();
} );

test( 'chapters: a scene click seeks the video', async ( {
	page,
	requestUtils,
} ) => {
	const url = await pageWith(
		requestUtils,
		block( 'video-chapters', {
			uuid: UUID.one,
			scenes: 3,
			player: 'native',
		} )
	);
	await page.goto( url );
	const scenes = page.locator( '.vo-scenes .vo-scene' );
	await expect( scenes ).toHaveCount( 3 );
	const video = page.locator( '.vo-chapters video' );
	await scenes.nth( 1 ).click();
	// The media is really loaded (needs a codec the browser can decode) and playback advances.
	await expect
		.poll( () => video.evaluate( ( v ) => v.readyState ), {
			timeout: 15_000,
		} )
		.toBeGreaterThanOrEqual( 2 );
	await expect
		.poll( () => video.evaluate( ( v ) => v.currentTime ), {
			timeout: 15_000,
		} )
		.toBeGreaterThan( 1.5 );
	const before = await video.evaluate( ( v ) => v.currentTime );
	await expect
		.poll( () => video.evaluate( ( v ) => v.currentTime ), {
			timeout: 5_000,
		} )
		.toBeGreaterThan( before );
} );

test( 'mini player pins after the visitor started playback and can be closed', async ( {
	page,
	requestUtils,
} ) => {
	const url = await pageWith(
		requestUtils,
		block( 'video-chapters', {
			uuid: UUID.one,
			scenes: 3,
			player: 'native',
			miniPlayer: true,
		} ) + spacer
	);
	await page.goto( url );
	const mini = page.locator( '[data-vo-mini]' );
	await page.locator( '.vo-scenes .vo-scene' ).nth( 1 ).click();
	await page.evaluate( () =>
		window.scrollTo( 0, document.body.scrollHeight )
	);
	await expect( mini ).toHaveClass( /is-pinned/ );
	await mini.locator( '.vo-mini__close' ).click();
	await expect( mini ).not.toHaveClass( /is-pinned/ );
} );

test( 'list links to the detail page; an unknown uuid is a 404', async ( {
	page,
	requestUtils,
} ) => {
	const detail = await requestUtils.createPage( {
		title: 'E2E detail',
		content: block( 'video-detail' ),
		status: 'publish',
	} );
	created.push( detail.id );
	const listUrl = await pageWith(
		requestUtils,
		block( 'video-list', { perPage: 12, detailPage: detail.id } ),
		'E2E list'
	);
	await page.goto( listUrl );
	const cards = page.locator( '.vo-list__items .vo-card' );
	await expect( cards ).toHaveCount( 3 );
	await cards.first().locator( 'a' ).click();
	await expect( page ).toHaveURL( /vo_video=/ );
	await expect( page.locator( '.vo-detail .vo-frame' ) ).toBeVisible();

	const response = await page.goto(
		`${ detail.link }${ detail.link.includes( '?' ) ? '&' : '?' }vo_video=${
			UUID.unknown
		}`
	);
	expect( response.status() ).toBe( 404 );
	await expect( page.locator( '.vo-detail' ) ).toHaveCount( 0 );
} );

test( 'the hero pause button can be switched off site-wide', async ( {
	page,
	requestUtils,
} ) => {
	const url = await pageWith(
		requestUtils,
		block( 'background-hero', { uuid: UUID.one, headline: 'Hero' } )
	);
	const toggle = page.locator( '.vo-bg-hero [data-vo-hero-toggle]' );

	await page.goto( url );
	await expect( toggle ).toBeVisible();

	const save = ( enabled ) =>
		requestUtils.rest( {
			method: 'POST',
			path: '/videooptimizer/v1/settings',
			data: { playback_toggle: enabled },
		} );
	await save( false );
	try {
		await page.goto( url );
		await expect(
			page.locator( '.vo-bg-hero video[data-vo-no-toggle]' )
		).toHaveCount( 1 );
		await expect( toggle ).toBeHidden();
	} finally {
		await save( true );
	}
} );
