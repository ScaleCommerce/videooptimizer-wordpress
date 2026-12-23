/**
 * Admin flows against the fake API: library list, video detail edits, upload with a stubbed storage
 * and the rejected-token state.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { LIBRARY, UUID, control } = require( '../helpers' );

const ADMIN = '/wp-admin/admin.php?page=videooptimizer';

test.beforeEach( async ( { request } ) => {
	await control.reset( request );
} );
test.afterAll( async ( { request } ) => {
	await control.mode( request, { storageDelayMs: 0 } );
	await control.reset( request );
} );

test( 'libraries page lists the libraries', async ( { page } ) => {
	await page.goto( ADMIN + '#/libraries' );
	const app = page.locator( '#videooptimizer-admin' );
	await expect( app ).toContainText( 'E2E Library' );
	await expect( app ).toContainText( 'Second Library' );
} );

test( 'video list opens the detail page; title and tags are saved', async ( {
	page,
	request,
} ) => {
	await page.goto( ADMIN );
	const app = page.locator( '#videooptimizer-admin' );
	await app
		.getByRole( 'button', { name: /Fixture video two/ } )
		.first()
		.click();
	await expect( page ).toHaveURL( new RegExp( `#/video/${ UUID.two }` ) );

	const title = app.getByLabel( 'Title', { exact: true } );
	await expect( title ).toHaveValue( 'Fixture video two' );
	await title.fill( 'Renamed by E2E' );
	await title.press( 'Enter' );
	await expect
		.poll( async () => ( await control.video( request, UUID.two ) ).title )
		.toBe( 'Renamed by E2E' );

	const tags = app.getByLabel( 'Tags', { exact: true } );
	await tags.fill( 'e2e-tag' );
	await tags.press( 'Enter' );
	await app.getByRole( 'button', { name: 'Save tags' } ).click();
	await expect
		.poll( async () => ( await control.video( request, UUID.two ) ).tags )
		.toEqual( [ 'e2e-tag' ] );
} );

test( 'upload shows progress, sends every part to the stubbed storage and lists the new video', async ( {
	page,
	request,
} ) => {
	// Three 256 KB parts, each answered after 700 ms: the progress bar is observable.
	await control.mode( request, { storageDelayMs: 700 } );
	await page.goto( ADMIN );
	const app = page.locator( '#videooptimizer-admin' );
	await expect( app ).toContainText( 'Fixture video one' );
	await app.locator( 'input[type="file"]' ).setInputFiles( {
		name: 'e2e-upload.mp4',
		mimeType: 'video/mp4',
		buffer: Buffer.alloc( 600 * 1024, 1 ),
	} );
	const bar = app.locator( '.vo-uploads [role="progressbar"]' );
	await expect( bar ).toBeVisible();
	await expect
		.poll(
			async () => Number( await bar.getAttribute( 'aria-valuenow' ) ),
			{
				timeout: 10_000,
			}
		)
		.toBeGreaterThan( 0 );
	await expect( app.locator( '.vo-uploads__name' ) ).toHaveText(
		'e2e-upload.mp4'
	);
	await expect
		.poll(
			async () =>
				( await control.log( request ) ).filter(
					( e ) => e.method === 'PUT'
				).length,
			{ timeout: 15_000 }
		)
		.toBe( 3 );
	await expect
		.poll( async () =>
			( await control.log( request ) ).some(
				( e ) => e.path === '/videos/upload/complete'
			)
		)
		.toBe( true );
	// The new video shows up in the list (title = file name without extension).
	await expect(
		app.locator( '.vo-card__title', { hasText: 'e2e-upload' } )
	).toBeVisible( { timeout: 15_000 } );
} );

test( 'a rejected token shows the connection error, not a green badge', async ( {
	page,
	request,
} ) => {
	await control.mode( request, { tokenRejected: true } );
	await page.goto( ADMIN + '#/settings' );
	const app = page.locator( '#videooptimizer-admin' );
	await expect( app ).toContainText( 'Connection failed' );
	await expect( app ).not.toContainText( 'Connected' );
} );

test( 'removing a resolution names it and asks before anything is saved', async ( {
	page,
	request,
} ) => {
	await page.goto( ADMIN + '#/libraries' );
	const app = page.locator( '#videooptimizer-admin' );
	await app
		.getByRole( 'button', { name: 'Encoding settings' } )
		.first()
		.click();
	await app.getByRole( 'checkbox', { name: '720p' } ).uncheck();
	await app.getByRole( 'button', { name: 'Save encoding settings' } ).click();

	const dialog = page.getByRole( 'dialog' );
	await expect( dialog ).toContainText( 'Saving removes 720p.' );
	await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
	await expect( dialog ).toBeHidden();
	expect(
		( await control.log( request ) ).filter( ( e ) => e.method === 'PATCH' )
	).toEqual( [] );

	await app.getByRole( 'button', { name: 'Save encoding settings' } ).click();
	await dialog.getByRole( 'button', { name: 'Save and delete' } ).click();
	await expect
		.poll( async () => {
			const state = await control.state( request );
			return state.libraries.find( ( l ) => l.id === LIBRARY )
				.resolutions;
		} )
		.toBe( '480p' );
} );
