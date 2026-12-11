/**
 * YouTube links: the refusal is advice (info), and the poster route of the detail page.
 */
import {
	isVideoPlatformRefusal,
	videoPlatformNotice,
} from '../../assets/src/components/api';
import { parseVideoParam, videoHash } from '../../assets/src/admin/routes';

describe( 'isVideoPlatformRefusal', () => {
	it( 'matches only the API code of the video page refusal', () => {
		expect(
			isVideoPlatformRefusal( {
				upstreamCode: 'source_url_video_platform',
			} )
		).toBe( true );
		expect( isVideoPlatformRefusal( { upstreamCode: 'other' } ) ).toBe(
			false
		);
		expect( isVideoPlatformRefusal( new Error( 'x' ) ) ).toBe( false );
		expect( isVideoPlatformRefusal( null ) ).toBe( false );
	} );

	it( 'explains the file requirement', () => {
		expect( videoPlatformNotice() ).toMatch( /YouTube Studio/ );
	} );
} );

describe( 'video routes', () => {
	const UUID = 'e7ab89b1-b74f-42fd-b2a9-53bfe1d492a8';

	it( 'builds and parses the detail and poster hashes', () => {
		expect( videoHash( UUID ) ).toBe( '#/video/' + UUID );
		expect( videoHash( UUID, 'poster' ) ).toBe(
			'#/video/' + UUID + '/poster'
		);
		expect( parseVideoParam( UUID ) ).toEqual( {
			uuid: UUID,
			section: '',
		} );
		expect( parseVideoParam( UUID + '/poster' ) ).toEqual( {
			uuid: UUID,
			section: 'poster',
		} );
	} );

	it( 'falls back to the list for an empty or invalid uuid', () => {
		const none = { uuid: '', section: '' };
		expect( parseVideoParam( '' ) ).toEqual( none );
		expect( parseVideoParam( 'abc' ) ).toEqual( none );
		expect( parseVideoParam( 'abc/poster' ) ).toEqual( none );
		expect( parseVideoParam( '/poster' ) ).toEqual( none );
	} );
} );
