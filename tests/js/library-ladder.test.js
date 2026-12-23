/**
 * Encoding settings of a library: the API deletes the renditions of every codec or resolution that
 * is missing from a sent list, so the form sends only what the user changed and asks before removals.
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';
import LibrariesPage from '../../assets/src/admin/pages/Libraries';
import { NoticesContext } from '../../assets/src/admin/notices';
import { api } from '../../assets/src/components/api';

jest.mock(
	'@wordpress/components',
	() => require( './helpers/wp-components-stub' ),
	{ virtual: true }
);

jest.mock( '../../assets/src/components/api', () => ( {
	...jest.requireActual( '../../assets/src/components/api' ),
	api: {
		libraries: jest.fn(),
		encodings: jest.fn(),
		updateLibrary: jest.fn(),
		reprocessLibrary: jest.fn(),
	},
} ) );

global.IS_REACT_ACT_ENVIRONMENT = true;

const option = ( key, label = key ) => ( {
	key,
	label,
	access: 'included',
	available: true,
} );
const ENCODINGS = {
	codecs: [ option( 'h264', 'H.264' ), option( 'h265', 'H.265' ) ],
	resolutions: [ option( '360p' ), option( '720p' ), option( '1080p' ) ],
};
const library = ( extra = {} ) => ( {
	id: 'lib',
	name: 'Lib',
	codec: 'h264',
	resolutions: '360p,720p',
	encoding_quality: 'performance',
	video_count: 2,
	media_managed: true,
	...extra,
} );

const flush = () => act( () => new Promise( ( r ) => setTimeout( r, 0 ) ) );
let container;
let root;
let notify;

const button = ( text ) =>
	Array.from( container.querySelectorAll( 'button' ) ).find(
		( b ) => b.textContent.trim() === text
	);
const box = ( text ) =>
	Array.from( container.querySelectorAll( 'label' ) )
		.find( ( l ) => l.textContent.trim() === text )
		.querySelector( 'input' );
const dialog = () => container.querySelector( '[role="dialog"]' );
const click = async ( element ) => {
	await act( async () => element.click() );
	await flush();
};
const save = () => click( button( 'Save encoding settings' ) );

/**
 * Opens the encoding settings of the library as loaded with the page.
 *
 * @param {Object=} stored Library fields.
 */
async function open( stored = {} ) {
	api.libraries.mockResolvedValue( [ library( stored ) ] );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => {
		root.render(
			<NoticesContext.Provider value={ notify }>
				<LibrariesPage />
			</NoticesContext.Provider>
		);
	} );
	await flush();
	await click( button( 'Encoding settings' ) );
}

// What the library looks like when it is read again before saving.
const changedElsewhere = ( stored ) =>
	api.libraries.mockResolvedValue( [ library( stored ) ] );

const sent = () => api.updateLibrary.mock.calls.map( ( call ) => call[ 1 ] );

beforeEach( () => {
	notify = jest.fn();
	api.encodings.mockResolvedValue( ENCODINGS );
	api.updateLibrary.mockImplementation( ( id, data ) =>
		Promise.resolve( { id, ...data } )
	);
	api.reprocessLibrary.mockResolvedValue( { queued: 2 } );
} );

afterEach( () => {
	act( () => root.unmount() );
	container.remove();
	jest.resetAllMocks();
} );

describe( 'library encoding settings', () => {
	it( 'sends neither list when only the quality changes', async () => {
		await open();
		const select = container.querySelector( 'select' );
		await act( async () => {
			select.value = 'quality';
			select.dispatchEvent(
				new window.Event( 'change', { bubbles: true } )
			);
		} );
		await save();
		await click( button( 'Only save' ) );

		expect( sent() ).toEqual( [ { encoding_quality: 'quality' } ] );
	} );

	it( 'sends only the list the user changed', async () => {
		await open();
		await click( box( '1080p' ) );
		await save();
		await click( button( 'Only save' ) );

		expect( sent() ).toEqual( [ { resolutions: '360p,720p,1080p' } ] );
	} );

	it( 'has nothing to save after a change is undone', async () => {
		await open();
		await click( box( '1080p' ) );
		await click( box( '1080p' ) );

		expect( button( 'Save encoding settings' ).disabled ).toBe( true );
	} );

	it( 'shows all resolutions for a library that stores none', async () => {
		await open( { resolutions: null } );

		[ '360p', '720p', '1080p' ].forEach( ( key ) =>
			expect( box( key ).checked ).toBe( true )
		);
		expect( button( 'Save encoding settings' ).disabled ).toBe( true );
	} );

	it( 'keeps an option somebody else added meanwhile', async () => {
		await open();
		await click( box( '1080p' ) );
		changedElsewhere( { codec: 'h264,h265', resolutions: '360p,720p' } );
		await click( box( 'H.265' ) );
		await click( box( 'H.265' ) );
		await save();
		await click( button( 'Only save' ) );

		expect( sent() ).toEqual( [ { resolutions: '360p,720p,1080p' } ] );
	} );

	it( 'merges the own change into the fresh list', async () => {
		await open();
		await click( box( 'H.265' ) );
		await click( box( '720p' ) );
		changedElsewhere( { resolutions: '360p,720p,1080p' } );
		await save();
		await click( button( 'Save, delete & re-encode 2 videos' ) );

		expect( sent() ).toEqual( [
			{ codec: 'h264,h265', resolutions: '360p,1080p' },
		] );
		expect( api.reprocessLibrary ).toHaveBeenCalledWith( 'lib', false );
	} );

	it.each( [
		[ 'cannot be read', () => Promise.reject( new Error( 'down' ) ) ],
		[ 'is gone', () => Promise.resolve( [] ) ],
	] )( 'does not save when the library %s', async ( name, answer ) => {
		await open();
		await click( box( '1080p' ) );
		api.libraries.mockImplementation( answer );
		await save();

		expect( api.updateLibrary ).not.toHaveBeenCalled();
		expect( dialog() ).toBeNull();
		expect( notify ).toHaveBeenCalledWith(
			expect.stringContaining( 'nothing was saved' ),
			'error'
		);
		expect( box( '1080p' ).checked ).toBe( true );
	} );

	it( 'keeps stored options the catalog does not list', async () => {
		await open( { codec: 'h264,vp9', resolutions: '360p,480p' } );
		await click( box( 'H.265' ) );
		await click( box( '720p' ) );
		await save();
		await click( button( 'Only save' ) );

		expect( sent() ).toEqual( [
			{ codec: 'h264,h265,vp9', resolutions: '360p,720p,480p' },
		] );
		expect( box( 'vp9' ).disabled ).toBe( true );
	} );

	it( 'never sends an empty list', async () => {
		await open();
		await click( box( '720p' ) );
		// Meanwhile somebody else removed the only resolution the form still has.
		changedElsewhere( { resolutions: '720p' } );
		await save();

		expect( api.updateLibrary ).not.toHaveBeenCalled();
		expect( dialog() ).toBeNull();
		expect( notify ).toHaveBeenCalledWith(
			expect.stringContaining( 'at least one' ),
			'error'
		);
	} );

	it( 'does not allow unchecking the last option', async () => {
		await open( { resolutions: '360p' } );

		expect( box( '360p' ).disabled ).toBe( true );
	} );

	it( 'asks before removing, and cancel keeps the form', async () => {
		await open( { codec: 'h264,h265' } );
		await click( box( 'H.265' ) );
		await click( box( '720p' ) );
		await save();

		expect( dialog().textContent ).toContain( 'H.265, 720p' );
		expect( dialog().textContent ).toContain(
			'all videos of this library'
		);
		expect( dialog().textContent ).not.toContain(
			'Re-encode all qualities'
		);
		expect( api.updateLibrary ).not.toHaveBeenCalled();

		await click( button( 'Cancel' ) );

		expect( dialog() ).toBeNull();
		expect( api.updateLibrary ).not.toHaveBeenCalled();
		expect( box( '720p' ).checked ).toBe( false );
		expect( box( 'H.265' ).checked ).toBe( false );
	} );

	it( 'saves a removal after the confirmation without offering a re-encode', async () => {
		await open();
		await click( box( '720p' ) );
		await save();
		await click( button( 'Save and delete' ) );

		expect( sent() ).toEqual( [ { resolutions: '360p' } ] );
		expect( api.reprocessLibrary ).not.toHaveBeenCalled();
		expect( button( 'Re-encode now' ) ).toBeUndefined();
	} );

	it( 'also asks when the library has no videos', async () => {
		await open( { video_count: 0 } );
		await click( box( '720p' ) );
		await save();

		expect( dialog().textContent ).toContain( '720p' );
		expect( api.updateLibrary ).not.toHaveBeenCalled();
	} );

	it( 'keeps an option added while the removal dialog is open', async () => {
		await open();
		await click( box( '720p' ) );
		await save();
		changedElsewhere( { codec: 'h264', resolutions: '360p,1080p,720p' } );
		await click( button( 'Save and delete' ) );

		// 1080p was added elsewhere: it is kept, and the removal is unchanged.
		expect( sent() ).toEqual( [ { resolutions: '360p,1080p' } ] );
	} );

	it( 'keeps an option added while the re-encode dialog is open', async () => {
		await open();
		await click( box( 'H.265' ) );
		await save();
		// An addition-only save is replanned too: vp9 added while the dialog is open stays.
		changedElsewhere( { codec: 'h264,vp9', resolutions: '360p,720p' } );
		await click( button( 'Save & re-encode 2 videos' ) );

		expect( sent() ).toEqual( [ { codec: 'h264,h265,vp9' } ] );
	} );

	it( 'names what the dialog did not list when the library changed', async () => {
		await open( { resolutions: '360p,720p,1080p' } );
		await click( box( '720p' ) );
		await click( box( '1080p' ) );
		changedElsewhere( { resolutions: '360p,720p' } );
		await save();
		expect( dialog().textContent ).toContain( 'removes 720p.' );

		changedElsewhere( { resolutions: '360p,720p,1080p' } );
		await click( button( 'Save and delete' ) );

		expect( api.updateLibrary ).not.toHaveBeenCalled();
		expect( dialog().textContent ).toContain( 'removes 720p, 1080p.' );

		await click( button( 'Save and delete' ) );

		expect( sent() ).toEqual( [ { resolutions: '360p' } ] );
	} );

	it.each( [
		[ 'cannot be read', () => Promise.reject( new Error( 'down' ) ) ],
		[ 'is gone', () => Promise.resolve( [] ) ],
	] )(
		'does not save on confirm when the library %s',
		async ( name, answer ) => {
			await open();
			await click( box( '720p' ) );
			await save();
			api.libraries.mockImplementation( answer );
			await click( button( 'Save and delete' ) );

			expect( api.updateLibrary ).not.toHaveBeenCalled();
			expect( dialog() ).toBeNull();
			expect( notify ).toHaveBeenCalledWith(
				expect.stringContaining( 'nothing was saved' ),
				'error'
			);
		}
	);

	it( 'sends a narrowed unrestricted library with the locked resolution still selected', async () => {
		api.encodings.mockResolvedValue( {
			...ENCODINGS,
			resolutions: [
				...ENCODINGS.resolutions,
				{
					key: '2160p',
					label: '4K',
					access: 'addon',
					available: false,
				},
			],
		} );
		await open( { resolutions: null } );
		await click( box( '360p' ) );
		await save();
		await click( button( 'Save and delete' ) );

		expect( sent() ).toEqual( [ { resolutions: '720p,1080p,2160p' } ] );
	} );

	it( 'shows the message of a refused save', async () => {
		await open();
		await click( box( '720p' ) );
		api.updateLibrary.mockRejectedValue(
			new Error( 'Resolution not included in your plan.' )
		);
		await save();
		await click( button( 'Save and delete' ) );

		expect( notify ).toHaveBeenCalledWith(
			'Resolution not included in your plan.',
			'error'
		);
		expect( box( '720p' ).checked ).toBe( false );
	} );

	it( 'warns that narrowing an unrestricted library deletes every other resolution', async () => {
		await open( { resolutions: null } );
		await click( box( '360p' ) );
		await save();

		expect( dialog().textContent ).toContain( 'no longer offered' );
	} );

	it( 'does not add that warning for a stored list', async () => {
		await open();
		await click( box( '360p' ) );
		await save();

		expect( dialog().textContent ).not.toContain( 'no longer offered' );
	} );

	it( 'saves a quality change without the catalog', async () => {
		api.encodings.mockRejectedValue( new Error( 'down' ) );
		await open();
		const select = container.querySelector( 'select' );
		await act( async () => {
			select.value = 'quality';
			select.dispatchEvent(
				new window.Event( 'change', { bubbles: true } )
			);
		} );
		await save();
		await click( button( 'Only save' ) );

		expect( sent() ).toEqual( [ { encoding_quality: 'quality' } ] );
	} );
} );
