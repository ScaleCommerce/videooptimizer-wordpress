/**
 * When the media library asks for delete offers.
 */
import { shouldRefreshOffers } from '../../assets/src/media/offers';

const model = ( attributes ) => ( { get: ( key ) => attributes[ key ] } );

describe( 'shouldRefreshOffers', () => {
	it( 'refreshes for a deleted video even if the model was loaded before it was sent', () => {
		expect( shouldRefreshOffers( model( { type: 'video' } ) ) ).toBe(
			true
		);
	} );

	it( 'refreshes for a video that is known to be linked', () => {
		expect(
			shouldRefreshOffers( model( { videooptimizer: { uuid: 'x' } } ) )
		).toBe( true );
	} );

	it( 'ignores other attachments', () => {
		expect( shouldRefreshOffers( model( { type: 'image' } ) ) ).toBe(
			false
		);
	} );
} );
