/**
 * Limits of the numeric settings (kept in sync with Settings::INT_LIMITS on the server).
 */
export const NUMBER_LIMITS = {
	ownership_index_interval: [ 5, 1440 ],
	lookup_budget_site: [ 1, 1000 ],
	lookup_budget_client: [ 1, 1000 ],
};

/**
 * Clamps the numeric settings of a draft to their limits.
 *
 * @param {Object} draft Changed settings.
 * @return {{values: Object, adjusted: string[]}} Draft with clamped numbers (empty or non-numeric ones removed, so the saved value stays) and the keys that were adjusted.
 */
export function clampSettings( draft ) {
	const values = { ...draft };
	const adjusted = [];
	Object.keys( NUMBER_LIMITS ).forEach( ( key ) => {
		if ( ! ( key in draft ) ) {
			return;
		}
		const [ min, max ] = NUMBER_LIMITS[ key ];
		const parsed = parseInt( draft[ key ], 10 );
		if ( Number.isNaN( parsed ) ) {
			// Like the server: an empty or non-numeric value keeps the saved setting.
			delete values[ key ];
			adjusted.push( key );
			return;
		}
		const clamped = Math.max( min, Math.min( max, parsed ) );
		values[ key ] = clamped;
		if ( String( draft[ key ] ) !== String( clamped ) ) {
			adjusted.push( key );
		}
	} );
	return { values, adjusted };
}
