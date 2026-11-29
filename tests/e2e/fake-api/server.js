/**
 * Fake VideoOptimizer API for the E2E suite: OpenAPI-shaped fixtures (libraries, videos, embed,
 * savings, tags, uploads), a storage PUT stub that returns an ETag, and a tiny local MP4 + HLS.
 *
 *   node tests/e2e/fake-api/server.js            # listens on E2E_FAKE_PORT (default 4710)
 *
 * E2E_FAKE_PUBLIC is the origin the *browser* uses to reach this server (default http://localhost:4710);
 * the WordPress server reaches it through the mu-plugin (see tests/e2e/mu-plugin).
 * Test controls: POST /__reset, POST /__mode {"tokenRejected":bool,"embedDown":bool,"storageDelayMs":n}, GET /__log.
 */
const http = require( 'http' );
const fs = require( 'fs' );
const path = require( 'path' );

const PORT = Number( process.env.E2E_FAKE_PORT || 4710 );
const PUBLIC = (
	process.env.E2E_FAKE_PUBLIC || `http://localhost:${ PORT }`
).replace( /\/$/, '' );
const MEDIA = path.join( __dirname, 'media' );

const LIB_A = '11111111-1111-4111-8111-111111111111';
const LIB_B = '22222222-2222-4222-8222-222222222222';
const VIDEOS = {
	one: 'aaaaaaaa-0000-4000-8000-000000000001',
	two: 'aaaaaaaa-0000-4000-8000-000000000002',
	three: 'aaaaaaaa-0000-4000-8000-000000000003',
};
const UNKNOWN = 'ffffffff-ffff-4fff-8fff-ffffffffffff';

let state;
let mode;
let log;

function reset() {
	mode = { tokenRejected: false, embedDown: false, storageDelayMs: 0 };
	log = [];
	const base = ( uuid, title, library, extra = {} ) => ( {
		uuid,
		title,
		status: 'ready',
		ready: true,
		error: null,
		duration: 6,
		resolution: '320x180',
		views: 3,
		poster_url: `${ PUBLIC }/media/poster.jpg`,
		thumbnail_url: `${ PUBLIC }/media/thumb_00.jpg`,
		poster: { source: 'thumbnail', custom_status: 'none' },
		hls_url: `${ PUBLIC }/api/v1/videos/${ uuid }/hls/master.m3u8`,
		embed_url: `${ PUBLIC }/player/embed/${ uuid }`,
		library_id: library,
		options: {
			loop: false,
			muted: false,
			preload: true,
			autoplay: false,
			responsive: true,
		},
		metadata: {},
		tags: [],
		renditions: [ { quality: '180p', codec: 'h264', format: 'mp4' } ],
		created_at: '2026-11-01T10:00:00.000Z',
		...extra,
	} );
	state = {
		libraries: [
			{
				id: LIB_A,
				name: 'E2E Library',
				description: null,
				codec: 'h264',
				resolutions: '480p,720p',
				encoding_quality: 'performance',
				video_count: 3,
				storage_usage: 1048576,
				media_managed: true,
				created_at: '2026-11-01T09:00:00.000Z',
				updated_at: '2026-11-01T09:00:00.000Z',
				available_codecs: [ 'h264' ],
				available_resolutions: [ '360p', '480p', '720p', '1080p' ],
			},
			{
				id: LIB_B,
				name: 'Second Library',
				description: 'Empty',
				codec: 'h264',
				resolutions: '480p',
				encoding_quality: 'performance',
				video_count: 0,
				storage_usage: 0,
				media_managed: false,
				created_at: '2026-11-02T09:00:00.000Z',
				updated_at: '2026-11-02T09:00:00.000Z',
				available_codecs: [ 'h264' ],
				available_resolutions: [ '360p', '480p', '720p', '1080p' ],
			},
		],
		videos: [
			base( VIDEOS.one, 'Fixture video one', LIB_A, {
				tags: [ 'demo' ],
			} ),
			base( VIDEOS.two, 'Fixture video two', LIB_A ),
			base( VIDEOS.three, 'Fixture video three', LIB_A ),
		],
		uploads: {},
	};
}
reset();

function embedFor( video ) {
	return {
		theme: {
			accentColor: '#8347EA',
			controlBarBg: 'rgba(0,0,0,0.7)',
			playButtonShape: 'round',
			playButtonSize: 'medium',
			controls: true,
			bigPlayButton: true,
			fullscreenButton: true,
			pictureInPicture: true,
			playbackSpeed: true,
			qualitySelector: true,
			volumeControl: true,
			timeDisplay: true,
			loopButton: false,
			autoplay: false,
			mutedStart: false,
			interactive: true,
			preload: 'auto',
		},
		sources: [
			{
				src: `${ PUBLIC }/media/hls/master.m3u8`,
				type: 'application/vnd.apple.mpegurl',
				label: 'auto',
				codec: 'hls',
				size: null,
				bitrate: null,
			},
			{
				src: `${ PUBLIC }/media/video.mp4`,
				type: 'video/mp4',
				label: '180p',
				codec: 'h264',
				size: 157120,
				bitrate: null,
			},
		],
		poster: `${ PUBLIC }/media/poster.jpg`,
		posterSrcset: [
			{ width: 320, height: 180, url: `${ PUBLIC }/media/poster.jpg` },
		],
		tracks: [],
		title: video.title,
		duration: video.duration,
		resolution: video.resolution,
		views: video.views,
		uploadDate: video.created_at,
	};
}

function send( res, status, body, headers = {} ) {
	const json =
		typeof body === 'string' || Buffer.isBuffer( body )
			? body
			: JSON.stringify( body );
	res.writeHead( status, {
		'Content-Type':
			typeof body === 'string' || Buffer.isBuffer( body )
				? 'text/plain'
				: 'application/json',
		'Access-Control-Allow-Origin': '*',
		'Access-Control-Expose-Headers': 'ETag',
		...headers,
	} );
	res.end( json );
}

function error( res, status, message ) {
	send( res, status, { message, statusMessage: message } );
}

function page( items, url ) {
	const limit = Math.min(
		100,
		Number( url.searchParams.get( 'limit' ) || 20 )
	);
	const start = Number( url.searchParams.get( 'cursor' ) || 0 );
	const slice = items.slice( start, start + limit );
	const more = start + limit < items.length;
	return {
		data: slice,
		pagination: {
			next_cursor: more ? String( start + limit ) : null,
			has_more: more,
		},
	};
}

const MIME = {
	'.mp4': 'video/mp4',
	'.m3u8': 'application/vnd.apple.mpegurl',
	'.ts': 'video/mp2t',
	'.jpg': 'image/jpeg',
};

function serveMedia( req, res, url ) {
	const rel = path
		.normalize( url.pathname.replace( /^\/media\//, '' ) )
		.replace( /^(\.\.[/\\])+/, '' );
	let file = path.join( MEDIA, rel );
	if ( /thumb_\d+\.jpg$/.test( rel ) ) {
		file = path.join( MEDIA, 'poster.jpg' );
	}
	if (
		! file.startsWith( MEDIA ) ||
		! fs.existsSync( file ) ||
		fs.statSync( file ).isDirectory()
	) {
		return error( res, 404, 'Not found' );
	}
	const size = fs.statSync( file ).size;
	const headers = {
		'Content-Type':
			MIME[ path.extname( file ) ] || 'application/octet-stream',
		'Access-Control-Allow-Origin': '*',
		'Accept-Ranges': 'bytes',
	};
	const range = /bytes=(\d*)-(\d*)/.exec( req.headers.range || '' );
	if ( range ) {
		const start = range[ 1 ] ? Number( range[ 1 ] ) : 0;
		const end = range[ 2 ]
			? Math.min( Number( range[ 2 ] ), size - 1 )
			: size - 1;
		res.writeHead( 206, {
			...headers,
			'Content-Range': `bytes ${ start }-${ end }/${ size }`,
			'Content-Length': end - start + 1,
		} );
		return fs.createReadStream( file, { start, end } ).pipe( res );
	}
	res.writeHead( 200, { ...headers, 'Content-Length': size } );
	return fs.createReadStream( file ).pipe( res );
}

function readBody( req ) {
	return new Promise( ( resolve ) => {
		const chunks = [];
		req.on( 'data', ( c ) => chunks.push( c ) );
		req.on( 'end', () => {
			const raw = Buffer.concat( chunks ).toString( 'utf8' );
			try {
				resolve( raw ? JSON.parse( raw ) : {} );
			} catch ( e ) {
				resolve( {} );
			}
		} );
	} );
}

const server = http.createServer( async ( req, res ) => {
	const url = new URL( req.url, PUBLIC );
	const p = url.pathname;

	if ( req.method === 'OPTIONS' ) {
		res.writeHead( 204, {
			'Access-Control-Allow-Origin': '*',
			'Access-Control-Allow-Methods': 'GET, PUT, POST, OPTIONS',
			'Access-Control-Allow-Headers': '*',
			'Access-Control-Expose-Headers': 'ETag',
		} );
		return res.end();
	}
	if ( p === '/__health' ) {
		return send( res, 200, { ok: true } );
	}
	if ( p === '/__reset' ) {
		reset();
		return send( res, 200, { ok: true } );
	}
	if ( p === '/__mode' ) {
		Object.assign( mode, await readBody( req ) );
		return send( res, 200, mode );
	}
	if ( p === '/__state' ) {
		return send( res, 200, state );
	}
	if ( p === '/__log' ) {
		return send( res, 200, log );
	}
	if ( p.startsWith( '/media/' ) ) {
		return serveMedia( req, res, url );
	}
	// Storage stub: any PUT answers 200 with an ETag, like a presigned S3 part upload.
	if ( p.startsWith( '/storage/' ) && req.method === 'PUT' ) {
		req.resume();
		return req.on( 'end', () => {
			log.push( { method: 'PUT', path: p } );
			setTimeout(
				() =>
					send( res, 200, '', {
						ETag: '"fake-etag-' + p.split( '/' ).pop() + '"',
					} ),
				mode.storageDelayMs
			);
		} );
	}
	// Hosted player stand-in.
	if ( p.startsWith( '/player/embed/' ) ) {
		res.writeHead( 200, { 'Content-Type': 'text/html' } );
		return res.end(
			'<!doctype html><title>player</title><video controls src="/media/video.mp4"></video>'
		);
	}

	const m = /^\/api\/v1(\/.*)$/.exec( p );
	if ( ! m ) {
		return error( res, 404, 'Not found' );
	}
	const route = m[ 1 ];
	const method = req.method;
	const embed = /^\/embed\/([0-9a-f-]{36})$/.exec( route );
	if ( embed ) {
		const video = state.videos.find( ( v ) => v.uuid === embed[ 1 ] );
		if ( mode.embedDown ) {
			return error( res, 503, 'Service unavailable' );
		}
		return video
			? send( res, 200, { data: embedFor( video ) } )
			: error( res, 404, 'Video not found' );
	}

	if (
		mode.tokenRejected ||
		! /^Bearer \S+/.test( req.headers.authorization || '' )
	) {
		return error( res, 401, 'Invalid or expired API token.' );
	}
	const body =
		method === 'GET' || method === 'DELETE' ? {} : await readBody( req );
	log.push( { method, path: route } );
	const find = ( uuid ) => state.videos.find( ( v ) => v.uuid === uuid );
	let r;

	if ( method === 'GET' && route === '/libraries' ) {
		return send( res, 200, page( state.libraries, url ) );
	}
	if ( method === 'POST' && route === '/libraries' ) {
		const lib = {
			...state.libraries[ 1 ],
			id:
				'33333333-3333-4333-8333-' +
				String( Date.now() ).padStart( 12, '0' ).slice( -12 ),
			name: body.name || 'New',
			video_count: 0,
		};
		state.libraries.push( lib );
		return send( res, 201, { data: lib } );
	}
	if ( ( r = /^\/libraries\/([0-9a-f-]{36})$/.exec( route ) ) ) {
		const lib = state.libraries.find( ( l ) => l.id === r[ 1 ] );
		if ( ! lib ) {
			return error( res, 404, 'Library not found' );
		}
		if ( method === 'PATCH' ) {
			Object.assign( lib, body );
		}
		if ( method === 'DELETE' ) {
			state.libraries = state.libraries.filter( ( l ) => l !== lib );
			return send( res, 204, '' );
		}
		return send( res, 200, { data: lib } );
	}
	if (
		( r = /^\/libraries\/([0-9a-f-]{36})\/videos$/.exec( route ) ) &&
		method === 'GET'
	) {
		return send(
			res,
			200,
			page(
				state.videos.filter( ( v ) => v.library_id === r[ 1 ] ),
				url
			)
		);
	}
	if ( method === 'GET' && route === '/videos' ) {
		return send( res, 200, page( state.videos, url ) );
	}
	if ( method === 'POST' && route === '/videos/upload/initiate' ) {
		const uuid =
			'bbbbbbbb-0000-4000-8000-' +
			String( Object.keys( state.uploads ).length + 1 ).padStart(
				12,
				'0'
			);
		const key = `uploads/${ uuid }/${ body.filename }`;
		state.uploads[ uuid ] = { key, body };
		const partSize = 256 * 1024;
		const count = Math.max(
			1,
			Math.ceil( ( body.fileSize || 1 ) / partSize )
		);
		return send( res, 200, {
			data: {
				uuid,
				key,
				uploadId: 'upload-' + uuid,
				partSize,
				partCount: count,
				parts: Array.from( { length: count }, ( _x, i ) => ( {
					partNumber: i + 1,
					url: `${ PUBLIC }/storage/${ uuid }/part${ i + 1 }`,
				} ) ),
			},
		} );
	}
	if ( method === 'POST' && route === '/videos/upload/complete' ) {
		const upload = state.uploads[ body.uuid ];
		if ( ! upload ) {
			return error( res, 404, 'Upload not found' );
		}
		if ( ! find( body.uuid ) ) {
			state.videos.unshift( {
				...state.videos[ 0 ],
				uuid: body.uuid,
				title: body.title || 'Upload',
				library_id: body.libraryId,
				tags: [],
				created_at: new Date().toISOString(),
			} );
		}
		return send( res, 200, { data: find( body.uuid ) } );
	}
	if ( ( r = /^\/videos\/([0-9a-f-]{36})$/.exec( route ) ) ) {
		const video = find( r[ 1 ] );
		if ( ! video ) {
			return error( res, 404, 'Video not found' );
		}
		if ( method === 'PATCH' ) {
			if ( typeof body.title === 'string' ) {
				video.title = body.title;
			}
			if ( Array.isArray( body.tags ) ) {
				video.tags = body.tags;
			}
			if ( body.metadata && typeof body.metadata === 'object' ) {
				for ( const [ k, v ] of Object.entries( body.metadata ) ) {
					if ( v === null ) {
						delete video.metadata[ k ];
					} else {
						video.metadata[ k ] = v;
					}
				}
			}
		}
		if ( method === 'DELETE' ) {
			state.videos = state.videos.filter( ( v ) => v !== video );
			return send( res, 204, '' );
		}
		return send( res, 200, { data: video } );
	}
	if ( ( r = /^\/videos\/([0-9a-f-]{36})\/thumbnails$/.exec( route ) ) ) {
		return send( res, 200, {
			data: {
				thumbnails: Array.from( { length: 10 }, ( _x, index ) => ( {
					index,
					url: `${ PUBLIC }/media/thumb_${ String( index ).padStart(
						2,
						'0'
					) }.jpg`,
				} ) ),
			},
		} );
	}
	if ( ( r = /^\/videos\/([0-9a-f-]{36})\/subtitles$/.exec( route ) ) ) {
		return send( res, 200, { data: [] } );
	}
	if ( method === 'GET' && route === '/subtitle-languages' ) {
		return send( res, 200, { data: [] } );
	}
	if ( method === 'GET' && route === '/tags' ) {
		const counts = {};
		state.videos.forEach( ( v ) =>
			v.tags.forEach(
				( t ) => ( counts[ t ] = ( counts[ t ] || 0 ) + 1 )
			)
		);
		return send( res, 200, {
			data: Object.keys( counts )
				.sort()
				.map( ( name ) => ( { name, video_count: counts[ name ] } ) ),
		} );
	}
	if ( method === 'GET' && route === '/savings' ) {
		return send( res, 200, {
			data: {
				traffic_available: true,
				compression: {
					videos: 3,
					original_bytes: 30000000,
					encoded_bytes: 10000000,
					reduced_percent: 66.7,
				},
				range: null,
				all_time: {
					delivered_bytes: 1000000,
					estimated_original_bytes: 3000000,
					saved_bytes: 2000000,
					saved_percent: 66.7,
				},
			},
		} );
	}
	if ( method === 'GET' && route === '/encodings' ) {
		return send( res, 200, {
			codecs: [
				{
					key: 'h264',
					label: 'H.264',
					access: 'included',
					available: true,
				},
			],
			resolutions: [ '360p', '480p', '720p', '1080p' ].map( ( key ) => ( {
				key,
				label: key,
				access: 'included',
				available: true,
			} ) ),
		} );
	}
	return error( res, 404, 'Unknown endpoint ' + method + ' ' + route );
} );

server.listen( PORT, () => {
	process.stdout.write(
		`Fake VideoOptimizer API on :${ PORT } (public ${ PUBLIC })\n`
	);
} );

module.exports = { LIB_A, LIB_B, VIDEOS, UNKNOWN };
