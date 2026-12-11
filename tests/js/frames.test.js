/**
 * Poster frames: loading and failed states per image.
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';
import Frames from '../../assets/src/admin/pages/VideoFrames';
import { api } from '../../assets/src/components/api';

jest.mock(
	'@wordpress/components',
	() => require( './helpers/wp-components-stub' ),
	{ virtual: true }
);

jest.mock( '../../assets/src/components/api', () => ( {
	...jest.requireActual( '../../assets/src/components/api' ),
	api: { thumbnails: jest.fn(), selectThumbnail: jest.fn() },
} ) );

global.IS_REACT_ACT_ENVIRONMENT = true;

let container;
let root;

beforeEach( async () => {
	api.thumbnails.mockResolvedValue( [
		{ index: 0, url: 'https://cdn/thumb_00.jpg' },
		{ index: 1, url: 'https://cdn/thumb_01.jpg' },
	] );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => {
		root.render(
			<Frames video={ { uuid: 'u' } } onChanged={ () => {} } />
		);
	} );
} );

afterEach( () => {
	act( () => root.unmount() );
	container.remove();
	jest.resetAllMocks();
} );

const items = () =>
	Array.from( container.querySelectorAll( '.vo-frames__item' ) );

describe( 'Frames', () => {
	it( 'is busy with a spinner and a reader text until the image loaded', () => {
		const [ first ] = items();
		expect( first.getAttribute( 'aria-busy' ) ).toBe( 'true' );
		expect( first.getAttribute( 'aria-label' ) ).toBe(
			'Use frame 1 as poster (loading)'
		);
		expect( first.querySelector( '.components-spinner' ) ).not.toBeNull();
		expect(
			first.querySelector( '.screen-reader-text' ).textContent
		).toMatch( /Loading frame 1/ );

		act( () => {
			first.querySelector( 'img' ).dispatchEvent( new Event( 'load' ) );
		} );
		expect( first.getAttribute( 'aria-busy' ) ).toBeNull();
		expect( first.getAttribute( 'aria-label' ) ).toBe(
			'Use frame 1 as poster'
		);
		expect( first.querySelector( '.components-spinner' ) ).toBeNull();
		// The other frame is still loading.
		expect( items()[ 1 ].getAttribute( 'aria-busy' ) ).toBe( 'true' );
	} );

	it( 'shows a failed state when the image cannot be loaded', () => {
		const second = items()[ 1 ];
		act( () => {
			second.querySelector( 'img' ).dispatchEvent( new Event( 'error' ) );
		} );
		expect( second.textContent ).toContain( 'Could not be loaded' );
		expect( second.getAttribute( 'aria-label' ) ).toBe(
			'Use frame 2 as poster (could not be loaded)'
		);
		expect( second.getAttribute( 'aria-busy' ) ).toBeNull();
		expect( second.querySelector( '.components-spinner' ) ).toBeNull();
	} );

	it( 'still picks a frame and shows the pick spinner', async () => {
		api.selectThumbnail.mockReturnValue( new Promise( () => {} ) );
		const first = items()[ 0 ];
		act( () => {
			first.querySelector( 'img' ).dispatchEvent( new Event( 'load' ) );
		} );
		await act( async () => first.click() );
		expect( api.selectThumbnail ).toHaveBeenCalledWith( 'u', 0 );
		expect( first.querySelector( '.components-spinner' ) ).not.toBeNull();
	} );
} );
