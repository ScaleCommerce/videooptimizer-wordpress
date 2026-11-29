/**
 * Block editor: insert every block, publish and check the frontend markup; inline text editing of the
 * spotlight; focal point picker visibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { UUID, control } = require( '../helpers' );

const BLOCKS = [
	[ 'video', { uuid: UUID.one, presentation: 'facade' }, '.vo-frame' ],
	[ 'media-split', { uuid: UUID.one }, '.vo-media-split .vo-frame' ],
	[ 'background-hero', { uuid: UUID.one }, '.vo-bg-hero video' ],
	[
		'spotlight',
		{ uuid: UUID.one, headline: 'E2E headline' },
		'.vo-spotlight h2',
	],
	[
		'video-grid',
		{
			items: [
				{ uuid: UUID.one, label: 'One' },
				{ uuid: UUID.two, label: 'Two' },
			],
		},
		'.vo-grid__item:nth-child(2)',
	],
	[ 'video-list', { perPage: 12 }, '.vo-list__items .vo-card' ],
	[ 'video-detail', { uuid: UUID.one }, '.vo-detail .vo-frame' ],
	[ 'video-chapters', { uuid: UUID.one, scenes: 3 }, '.vo-scenes .vo-scene' ],
];

// Only the posts these tests created are deleted again (ids are tracked, nothing is searched for).
const created = [];
test.beforeAll( async ( { request } ) => {
	await control.reset( request );
} );
test.afterAll( async ( { requestUtils } ) => {
	for ( const id of created.splice( 0 ) ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ id }`,
			params: { force: true },
		} );
	}
} );

/**
 * Creates a post in the editor and remembers its id for the cleanup.
 *
 * @param {Object} admin Admin fixture.
 * @param {Object} page  Page.
 * @param {string} title Post title.
 */
async function newPost( admin, page, title ) {
	await admin.createNewPost( { title } );
	created.push(
		await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getCurrentPostId()
		)
	);
}

for ( const [ name, attributes, selector ] of BLOCKS ) {
	test( `insert ${ name }, publish and render`, async ( {
		admin,
		editor,
		page,
	} ) => {
		await newPost( admin, page, `E2E ${ name }` );
		await editor.insertBlock( {
			name: `videooptimizer/${ name }`,
			attributes,
		} );
		const postId = await editor.publishPost();
		await page.goto( `/?p=${ postId }` );
		await expect( page.locator( selector ).first() ).toBeAttached();
		if ( name !== 'video-list' ) {
			await expect(
				page.locator( 'script[type="application/ld+json"]' ).first()
			).toBeAttached();
		}
	} );
}

test( 'spotlight texts are edited inline and stored as plain text', async ( {
	admin,
	editor,
	page,
} ) => {
	await newPost( admin, page, 'E2E inline' );
	await editor.insertBlock( {
		name: 'videooptimizer/spotlight',
		attributes: { uuid: UUID.one },
	} );
	const canvas = editor.canvas;
	await canvas.getByRole( 'textbox', { name: 'Headline' } ).click();
	await page.keyboard.type( 'Tom & Jerry\'s "show"' );
	await canvas.getByRole( 'textbox', { name: 'Caption' } ).click();
	await page.keyboard.type( 'A caption' );
	const blocks = await editor.getBlocks();
	expect( blocks[ 0 ].attributes.headline ).toBe( 'Tom & Jerry\'s "show"' );
	expect( blocks[ 0 ].attributes.caption ).toBe( 'A caption' );
	const postId = await editor.publishPost();
	await page.goto( `/?p=${ postId }` );
	await expect( page.locator( '.vo-spotlight h2' ) ).toHaveText(
		'Tom & Jerry\'s "show"'
	);
	await expect( page.locator( '.vo-spotlight__caption' ) ).toHaveText(
		'A caption'
	);
} );

test( 'focal point picker shows for a cropped format and not for the hosted player', async ( {
	admin,
	editor,
	page,
} ) => {
	await newPost( admin, page, 'E2E focal' );
	await editor.insertBlock( {
		name: 'videooptimizer/video',
		attributes: { uuid: UUID.one, format: '1:1', player: 'native' },
	} );
	await editor.openDocumentSettingsSidebar();
	// The Format panel is open by default when a format is set.
	await expect(
		page.locator( '.components-focal-point-picker' )
	).toBeVisible();
	const [ { clientId } ] = await editor.getBlocks( { full: true } );
	await page.evaluate(
		( id ) =>
			window.wp.data
				.dispatch( 'core/block-editor' )
				.updateBlockAttributes( id, { player: 'hosted' } ),
		clientId
	);
	await expect(
		page.locator( '.components-focal-point-picker' )
	).toHaveCount( 0 );
} );

test( 'a video is chosen through the picker modal', async ( {
	admin,
	editor,
	page,
} ) => {
	await newPost( admin, page, 'E2E picker' );
	await editor.insertBlock( { name: 'videooptimizer/video' } );
	await editor.canvas.getByRole( 'button', { name: 'Choose video' } ).click();
	const picker = page.getByRole( 'dialog' );
	await picker.getByRole( 'button', { name: /Fixture video two/ } ).click();
	await expect
		.poll( async () => ( await editor.getBlocks() )[ 0 ].attributes.uuid )
		.toBe( UUID.two );
} );
