/**
 * Library browser: URL import notices and the "Change preview image" card action.
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';
import VideoBrowser from '../../assets/src/components/VideoBrowser';
import { PosterAction } from '../../assets/src/components/ui';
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
		tags: jest.fn(),
		videosPage: jest.fn(),
		ingest: jest.fn(),
		video: jest.fn(),
	},
} ) );

global.IS_REACT_ACT_ENVIRONMENT = true;

const READY = { uuid: 'u-ready', title: 'Ready one', status: 'ready' };
const BUSY = { uuid: 'u-busy', title: 'Busy one', status: 'processing' };
const flush = () => act( () => new Promise( ( r ) => setTimeout( r, 0 ) ) );

let container;
let root;

async function mount( props = {} ) {
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => {
		root.render( <VideoBrowser onSelect={ () => {} } { ...props } /> );
	} );
	await flush();
}

beforeEach( () => {
	api.libraries.mockResolvedValue( [ { id: 'lib', name: 'Lib' } ] );
	api.tags.mockResolvedValue( [] );
	api.videosPage.mockResolvedValue( { items: [ READY, BUSY ] } );
} );

afterEach( () => {
	act( () => root.unmount() );
	container.remove();
	jest.resetAllMocks();
} );

const byText = ( text ) =>
	Array.from( container.querySelectorAll( 'button' ) ).find(
		( b ) => b.textContent.trim() === text
	);

async function typeUrl( value ) {
	await act( async () => byText( 'Import URL' ).click() );
	const input = container.querySelector( 'input[type="url"]' );
	await act( async () => {
		const setter = Object.getOwnPropertyDescriptor(
			window.HTMLInputElement.prototype,
			'value'
		).set;
		setter.call( input, value );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
}

async function typeUrl2( value ) {
	const input = container.querySelector( 'input[type="url"]' );
	await act( async () => {
		const setter = Object.getOwnPropertyDescriptor(
			window.HTMLInputElement.prototype,
			'value'
		).set;
		setter.call( input, value );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
}

describe( 'URL import', () => {
	it( 'shows the live YouTube hint as info and keeps Import disabled', async () => {
		await mount();
		await typeUrl( 'https://www.youtube.com/watch?v=abc' );
		const notice = container.querySelector( '.components-notice' );
		expect( notice.className ).toContain( 'is-info' );
		expect( notice.textContent ).toMatch( /YouTube Studio/ );
		expect( byText( 'Import' ).disabled ).toBe( true );
	} );

	it( 'shows the API refusal of a video page as info, not as an error', async () => {
		api.ingest.mockRejectedValue(
			Object.assign( new Error( 'refused' ), {
				upstreamCode: 'source_url_video_platform',
			} )
		);
		await mount();
		await typeUrl( 'https://example.com/page' );
		await act( async () => byText( 'Import' ).click() );
		await flush();
		const notices = Array.from(
			container.querySelectorAll( '.components-notice' )
		);
		expect( notices ).toHaveLength( 1 );
		expect( notices[ 0 ].className ).toContain( 'is-info' );
		expect( notices[ 0 ].textContent ).toMatch( /YouTube Studio/ );
	} );

	it( 'keeps every other import error an error', async () => {
		api.ingest.mockRejectedValue(
			Object.assign( new Error( 'Too big' ), { upstreamCode: 'x' } )
		);
		await mount();
		await typeUrl( 'https://example.com/a.mp4' );
		await act( async () => byText( 'Import' ).click() );
		await flush();
		const error = container.querySelector( '.components-notice.is-error' );
		expect( error.textContent ).toBe( 'Too big' );
		expect( container.querySelector( '.is-info' ) ).toBeNull();
	} );
} );

describe( 'import after a refusal', () => {
	it( 'stays disabled until the URL changes', async () => {
		api.ingest.mockRejectedValue(
			Object.assign( new Error( 'refused' ), {
				upstreamCode: 'source_url_video_platform',
			} )
		);
		await mount();
		await typeUrl( 'https://example.com/page' );
		await act( async () => byText( 'Import' ).click() );
		await flush();
		expect( byText( 'Import' ).disabled ).toBe( true );
		await typeUrl2( 'https://example.com/page.mp4' );
		expect( byText( 'Import' ).disabled ).toBe( false );
	} );
} );

describe( 'card action "Change preview image"', () => {
	it( 'is offered for ready videos only and opens the poster section', async () => {
		const onEditPoster = jest.fn();
		const onSelect = jest.fn();
		await mount( { onEditPoster, onSelect } );
		const actions = Array.from(
			container.querySelectorAll( '.vo-card__action' )
		);
		expect( actions ).toHaveLength( 1 );
		expect( actions[ 0 ].textContent ).toBe( 'Change preview image' );
		expect( actions[ 0 ].getAttribute( 'aria-label' ) ).toBe(
			'Change preview image: Ready one'
		);
		await act( async () => actions[ 0 ].click() );
		expect( onEditPoster ).toHaveBeenCalledWith( READY );
		// The card's own click is a separate button and stays untouched.
		expect( onSelect ).not.toHaveBeenCalled();
	} );

	it( 'is absent without the callback (picker, missing capability)', async () => {
		await mount();
		expect( container.querySelector( '.vo-card__action' ) ).toBeNull();
	} );

	it( 'renders nothing for videos that are not ready', () => {
		expect( PosterAction( { video: BUSY, onEdit: () => {} } ) ).toBeNull();
		expect( PosterAction( { video: READY } ) ).toBeNull();
	} );
} );
