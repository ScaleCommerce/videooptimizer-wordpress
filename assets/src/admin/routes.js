/**
 * Video detail hash routes: `#/video/<uuid>` and `#/video/<uuid>/poster` (opens at the poster section).
 */

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/**
 * Builds the hash of a video's detail page.
 *
 * @param {string} uuid    Video UUID.
 * @param {string} section Optional section, e.g. `poster`.
 * @return {string} The hash, starting with `#/video/`.
 */
export function videoHash( uuid, section = '' ) {
	return '#/video/' + uuid + ( section ? '/' + section : '' );
}

/**
 * Splits the route parameter of a video page.
 *
 * @param {string} param Everything after `#/video/`.
 * @return {{uuid: string, section: string}} The UUID and the (possibly empty) section.
 */
export function parseVideoParam( param ) {
	const [ uuid = '', section = '' ] = String( param ).split( '/' );
	return UUID.test( uuid ) ? { uuid, section } : { uuid: '', section: '' };
}
