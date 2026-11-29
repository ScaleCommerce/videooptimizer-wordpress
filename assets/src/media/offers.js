/**
 * Pure helpers for the media library delete offers.
 */

/**
 * Whether deleting this attachment in the media grid can have created an offer. The grid's model
 * is not updated when a video is sent in the same session, so every deleted video counts.
 *
 * @param {Object} model Backbone attachment model.
 * @return {boolean} Whether to refresh the offers.
 */
export function shouldRefreshOffers( model ) {
	const state = model.get( 'videooptimizer' );
	return !! ( ( state && state.uuid ) || model.get( 'type' ) === 'video' );
}
