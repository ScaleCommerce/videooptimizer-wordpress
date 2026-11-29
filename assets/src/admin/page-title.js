/**
 * Document title of the admin page, following core's "Screen ‹ Site — WordPress" pattern.
 */

/**
 * @param {string} label    Screen name, e.g. "Settings".
 * @param {string} original The page's original title.
 * @return {string} Title.
 */
export function buildTitle( label, original ) {
	const at = original.indexOf( ' ‹ ' );
	const suffix = at === -1 ? original : original.slice( at + 3 );
	return label + ' ‹ ' + suffix;
}

const original = typeof document === 'undefined' ? '' : document.title;

export function setPageTitle( label ) {
	document.title = buildTitle( label, original );
}
