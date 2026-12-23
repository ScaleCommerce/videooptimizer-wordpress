/**
 * Shared helpers of the fake-API specs.
 */
const FAKE = `http://localhost:${ process.env.E2E_FAKE_PORT || 4710 }`;

const UUID = {
	one: 'aaaaaaaa-0000-4000-8000-000000000001',
	two: 'aaaaaaaa-0000-4000-8000-000000000002',
	three: 'aaaaaaaa-0000-4000-8000-000000000003',
	unknown: 'ffffffff-ffff-4fff-8fff-ffffffffffff',
};
const LIBRARY = '11111111-1111-4111-8111-111111111111';

const control = {
	reset: ( request ) => request.post( `${ FAKE }/__reset` ),
	mode: ( request, data ) => request.post( `${ FAKE }/__mode`, { data } ),
	log: async ( request ) => ( await request.get( `${ FAKE }/__log` ) ).json(),
	state: async ( request ) =>
		( await request.get( `${ FAKE }/__state` ) ).json(),
	video: async ( request, uuid ) =>
		(
			await ( await request.get( `${ FAKE }/__state` ) ).json()
		).videos.find( ( v ) => v.uuid === uuid ),
};

/**
 * Sets the locale of the logged-in user (en_US or de_DE).
 *
 * @param {Object} requestUtils RequestUtils.
 * @param {string} locale       Locale.
 */
async function setLocale( requestUtils, locale ) {
	await requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/users/me',
		data: { locale },
	} );
}

/**
 * Text of a page that must not contain raw translation keys or unreplaced placeholders.
 *
 * @param {string} text Visible text.
 * @return {string[]} Findings.
 */
function rawKeys( text ) {
	return [
		...text.matchAll(
			/%(?:\d\$)?[sd]|\bvideooptimizer\.(?!eu\b)[a-z_]+\.[a-z_.]+/g
		),
	].map( ( m ) => m[ 0 ] );
}

module.exports = { FAKE, UUID, LIBRARY, control, setLocale, rawKeys };
