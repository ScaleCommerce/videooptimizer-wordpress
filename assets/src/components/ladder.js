/**
 * The encoding ladder: add-on gating and the key lists of a library.
 *
 * The API takes whole lists and deletes the renditions of every codec or resolution missing from
 * a sent list, from all videos of the library at once.
 */

const splitKeys = ( value ) =>
	String( value || '' )
		.split( ',' )
		.map( ( key ) => key.trim() )
		.filter( Boolean );

/**
 * Keys a library encodes. Without stored resolutions the API encodes all of them, and an empty
 * codec means h264.
 *
 * @param {Object}   library Library.
 * @param {string}   kind    'codecs' | 'resolutions'.
 * @param {string[]} catalog Keys of GET /encodings for this kind.
 * @return {string[]} Keys.
 */
export function storedKeys( library, kind, catalog ) {
	const keys = splitKeys(
		kind === 'codecs' ? library.codec : library.resolutions
	);
	if ( keys.length ) {
		return keys;
	}
	return kind === 'codecs' ? [ 'h264' ] : catalog;
}

export const sameKeys = ( a, b ) =>
	a.every( ( key ) => b.includes( key ) ) &&
	b.every( ( key ) => a.includes( key ) );

/**
 * Applies the user's changes to the list as it is stored now.
 *
 * @param {string[]} loaded   Keys when the form was loaded.
 * @param {string[]} selected Keys selected in the form.
 * @param {string[]} fresh    Keys stored now.
 * @return {string[]} Keys to save: what others added stays, the user's own changes win.
 */
export function mergeKeys( loaded, selected, fresh ) {
	return [
		...fresh.filter(
			( key ) => ! loaded.includes( key ) || selected.includes( key )
		),
		...selected.filter(
			( key ) => ! loaded.includes( key ) && ! fresh.includes( key )
		),
	];
}

/**
 * API value of a key list: catalog order, keys the catalog does not list are kept at the end.
 *
 * @param {string[]} keys    Keys.
 * @param {string[]} catalog Keys of GET /encodings.
 * @return {string} Comma separated keys.
 */
export const joinKeys = ( keys, catalog ) =>
	[
		...catalog.filter( ( key ) => keys.includes( key ) ),
		...keys.filter( ( key ) => ! catalog.includes( key ) ),
	].join( ',' );

/**
 * Whether an option may be enabled on a library and whether it is a locked add-on.
 *
 * The library's own `available_codecs` / `available_resolutions` list is authoritative when it has
 * entries; without it the organization catalog (`available` of GET /encodings) decides. An add-on
 * option the organization has not unlocked is `locked`, so the UI can point at the upgrade.
 *
 * @param {Object} option  Encoding option {key, access, available}.
 * @param {Object} library Library.
 * @param {string} kind    'codecs' | 'resolutions'.
 * @return {{selectable: boolean, locked: boolean}} State.
 */
export function optionState( option, library, kind ) {
	const allow = ( library && library[ `available_${ kind }` ] ) || [];
	const selectable = allow.length
		? allow.includes( option.key )
		: option.available !== false;
	const locked =
		! selectable && option.access === 'addon' && option.available === false;

	return { selectable, locked };
}
