/**
 * Client for the plugin's REST proxy (/wp-json/videooptimizer/v1). The API token never reaches
 * the browser; only presigned storage URLs do (for direct uploads).
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { PAGE_SIZE } from './paging';

const BASE = '/videooptimizer/v1';
const enc = encodeURIComponent;

function request( path, options = {} ) {
	return apiFetch( { path: BASE + path, ...options } ).catch( ( error ) => {
		const err = new Error(
			( error && error.message ) ||
				__( 'The request failed.', 'videooptimizer' )
		);
		err.code = error && error.code;
		err.status = error && error.data ? error.data.status : null;
		err.upstreamCode =
			error && error.data ? error.data.upstream_code : null;
		err.upstreamStatus =
			error && error.data ? error.data.upstream_status : null;
		throw err;
	} );
}

const get = ( path ) => request( path );
const post = ( path, data = {} ) => request( path, { method: 'POST', data } );
const patch = ( path, data = {} ) => request( path, { method: 'PATCH', data } );
const del = ( path ) => request( path, { method: 'DELETE' } );

export const api = {
	status: () => get( '/status' ),
	getSettings: () => get( '/settings' ),
	saveSettings: ( data ) => post( '/settings', data ),
	deleteToken: () => del( '/settings/token' ),
	testConnection: () => post( '/settings/test' ),
	rebuildIndex: () => post( '/settings/index' ),

	libraries: () => get( '/libraries' ),
	createLibrary: ( data ) => post( '/libraries', data ),
	updateLibrary: ( id, data ) => patch( '/libraries/' + enc( id ), data ),
	deleteLibrary: ( id ) => del( '/libraries/' + enc( id ) ),
	reprocessLibrary: ( id, force = false ) =>
		post(
			'/libraries/' + enc( id ) + '/reprocess',
			force ? { force } : {}
		),
	encodings: () => get( '/encodings' ),
	uploadLibrary: () => get( '/upload-library' ),

	savings: ( { libraryId = '', from = '', to = '' } = {} ) => {
		const q = new URLSearchParams();
		if ( libraryId ) {
			q.set( 'library_id', libraryId );
		}
		if ( from && to ) {
			q.set( 'from', from );
			q.set( 'to', to );
		}
		const query = q.toString();
		return get( '/savings' + ( query ? '?' + query : '' ) );
	},

	tags: () => get( '/tags' ),

	subtitleLanguages: () => get( '/subtitle-languages' ),
	createSubtitleLanguage: ( data ) => post( '/subtitle-languages', data ),
	deleteSubtitleLanguage: ( code ) =>
		del( '/subtitle-languages/' + enc( code ) ),
	subtitles: ( uuid ) => get( '/videos/' + enc( uuid ) + '/subtitles' ),
	uploadSubtitle: (
		uuid,
		file,
		{ language, kind = '', isDefault = null }
	) => {
		const form = new window.FormData();
		form.append( 'file', file, file.name );
		form.append( 'language', language );
		if ( kind ) {
			form.append( 'kind', kind );
		}
		if ( typeof isDefault === 'boolean' ) {
			form.append( 'is_default', isDefault ? 'true' : 'false' );
		}
		return request( '/videos/' + enc( uuid ) + '/subtitles', {
			method: 'POST',
			body: form,
		} );
	},
	downloadSubtitle: ( uuid, language ) =>
		get( '/videos/' + enc( uuid ) + '/subtitles/' + enc( language ) ),
	deleteSubtitle: ( uuid, language ) =>
		del( '/videos/' + enc( uuid ) + '/subtitles/' + enc( language ) ),

	videosPage: ( {
		libraryId = '',
		cursor = '',
		limit = PAGE_SIZE,
		tags = [],
		metadata = {},
	} = {} ) => {
		const q = new URLSearchParams( { limit: String( limit ) } );
		if ( tags.length ) {
			q.set( 'tags', tags.join( ',' ) );
		}
		Object.entries( metadata ).forEach( ( [ key, value ] ) =>
			q.set( 'metadata[' + key + ']', value )
		);
		if ( libraryId ) {
			q.set( 'library_id', libraryId );
		}
		if ( cursor ) {
			q.set( 'cursor', cursor );
		}
		return get( '/videos?' + q.toString() );
	},
	video: ( uuid ) => get( '/videos/' + enc( uuid ) ),
	updateVideo: ( uuid, data ) => patch( '/videos/' + enc( uuid ), data ),
	deleteVideo: ( uuid ) => del( '/videos/' + enc( uuid ) ),
	ingest: ( data ) => post( '/videos/ingest', data ),
	initiateUpload: ( data ) => post( '/videos/upload/initiate', data ),
	completeUpload: ( data ) => post( '/videos/upload/complete', data ),

	thumbnails: ( uuid ) =>
		get( '/videos/' + enc( uuid ) + '/thumbnails' ).then(
			( r ) => ( r && r.thumbnails ) || []
		),
	selectThumbnail: ( uuid, index ) =>
		post( '/videos/' + enc( uuid ) + '/thumbnail', {
			thumbnailIndex: index,
		} ),
	initiatePoster: ( uuid, data ) =>
		post( '/videos/' + enc( uuid ) + '/poster/initiate', data ),
	completePoster: ( uuid, key ) =>
		post( '/videos/' + enc( uuid ) + '/poster/complete', { key } ),
	selectPoster: ( uuid, data ) =>
		post( '/videos/' + enc( uuid ) + '/poster/select', data ),
	deletePoster: ( uuid ) => del( '/videos/' + enc( uuid ) + '/poster' ),

	videoUsage: ( uuid ) => get( '/videos/' + enc( uuid ) + '/usage' ),
	deleteOffers: () => get( '/delete-offers' ),
	resolveDeleteOffer: ( uuid, remove ) =>
		post( '/delete-offers/' + enc( uuid ), { delete: remove } ),

	attachment: ( id ) => get( '/attachments/' + id ),
	linkAttachment: ( id, data ) =>
		post( '/attachments/' + id + '/link', data ),
	unlinkAttachment: ( id ) => del( '/attachments/' + id + '/link' ),
	sendAttachmentUrl: ( id ) => post( '/attachments/' + id + '/send-url' ),
};

// Per-page cache for single video lookups (block editor, pickers).
const videoCache = new Map();

export function getVideoCached( uuid ) {
	if ( ! uuid ) {
		return Promise.resolve( null );
	}
	if ( ! videoCache.has( uuid ) ) {
		videoCache.set(
			uuid,
			api.video( uuid ).catch( ( error ) => {
				videoCache.delete( uuid );
				throw error;
			} )
		);
	}
	return videoCache.get( uuid );
}

export function primeVideoCache( video ) {
	if ( video && video.uuid ) {
		videoCache.set( video.uuid, Promise.resolve( video ) );
	}
}

export function forgetVideo( uuid ) {
	videoCache.delete( uuid );
}

/**
 * poster_url is a stable CDN URL cached for ~30 days whose image changes in place, so admin
 * previews add a cache-busting token that changes after every poster edit. Never store it.
 */
let bust = Date.now();
export const bumpPosterCache = () => {
	bust = Date.now();
};
export function posterPreview( video ) {
	const url =
		video && ( video.poster_url || video.thumbnail_url || video.poster );
	if ( ! url ) {
		return null;
	}
	return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + '_vo=' + bust;
}

/**
 * Display title without a trailing file extension.
 *
 * @param {Object} video Video.
 * @return {string} Title.
 */
export function videoTitle( video ) {
	const title = ( video && video.title ) || '';
	return (
		title.replace( /\.(mp4|m4v|mov|webm|mkv|avi|wmv|mpe?g)$/i, '' ) ||
		__( 'Untitled video', 'videooptimizer' )
	);
}

export function formatDuration( seconds ) {
	const s = Math.round( Number( seconds ) || 0 );
	if ( ! s ) {
		return '';
	}
	const h = Math.floor( s / 3600 );
	const m = Math.floor( ( s % 3600 ) / 60 );
	const sec = String( s % 60 ).padStart( 2, '0' );
	return h
		? `${ h }:${ String( m ).padStart( 2, '0' ) }:${ sec }`
		: `${ m }:${ sec }`;
}

/**
 * Whether a URL points to a video platform page (YouTube), which the API refuses for URL import.
 *
 * @param {string} value URL typed by the user.
 * @return {boolean} True for youtube.com, youtu.be, youtube-nocookie.com and their subdomains.
 */
export function isVideoPlatformUrl( value ) {
	try {
		const host = new URL( String( value ).trim() ).hostname.toLowerCase();
		return [ 'youtube.com', 'youtu.be', 'youtube-nocookie.com' ].some(
			( domain ) => host === domain || host.endsWith( '.' + domain )
		);
	} catch ( e ) {
		return false;
	}
}

/**
 * Explains why a YouTube link cannot be imported (shown as information, not as an error).
 *
 * @return {string} The notice text.
 */
export function videoPlatformNotice() {
	return __(
		'YouTube links point to a web page, not to the video file. VideoOptimizer needs the file itself to convert and deliver it. Upload the video as a file instead – you can download your own YouTube videos in YouTube Studio.',
		'videooptimizer'
	);
}

/**
 * Whether an API error is the refusal of a video page URL (YouTube) as import source.
 *
 * @param {Error} error Error from the REST proxy.
 * @return {boolean} True for that one refusal.
 */
export function isVideoPlatformRefusal( error ) {
	return !! error && error.upstreamCode === 'source_url_video_platform';
}

export function formatBytes( bytes ) {
	const b = Number( bytes ) || 0;
	if ( b < 1024 ) {
		return b + ' B';
	}
	const units = [ 'KB', 'MB', 'GB', 'TB' ];
	let value = b / 1024;
	let i = 0;
	while ( value >= 1024 && i < units.length - 1 ) {
		value /= 1024;
		i++;
	}
	return value.toFixed( value < 10 ? 1 : 0 ) + ' ' + units[ i ];
}
