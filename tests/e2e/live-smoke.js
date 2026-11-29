/* eslint-disable no-console */
/**
 * Live smoke against the real VideoOptimizer API (needs VO_E2E_TOKEN; used by .github/workflows/live-smoke.yml
 * and runnable locally: `VO_E2E_TOKEN=… node tests/e2e/live-smoke.js`).
 * Creates a temporary library, uploads the tiny fixture video, waits until it is ready, reads the public
 * embed payload and deletes the library in `finally`. Only that library is ever touched.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const BASE = (
	process.env.VO_API_BASE || 'https://api.videooptimizer.eu/api/v1'
).replace( /\/$/, '' );
const TOKEN = process.env.VO_E2E_TOKEN || '';
if ( ! TOKEN ) {
	console.log( 'VO_E2E_TOKEN is not set, skipping the live smoke.' );
	process.exit( 0 );
}

async function api( method, route, body ) {
	const response = await fetch( BASE + route, {
		method,
		headers: {
			Authorization: `Bearer ${ TOKEN }`,
			Accept: 'application/json',
			...( body ? { 'Content-Type': 'application/json' } : {} ),
			'User-Agent': 'VideoOptimizer-WordPress-E2E/1 (live smoke)',
		},
		body: body ? JSON.stringify( body ) : undefined,
	} );
	const text = await response.text();
	const json = text ? JSON.parse( text ) : {};
	if ( ! response.ok ) {
		throw new Error(
			`${ method } ${ route } -> HTTP ${ response.status } ${
				json.message || ''
			}`
		);
	}
	return json.data !== undefined ? json.data : json;
}

/**
 * Deletes temporary libraries of earlier (crashed or cancelled) runs that are older than an hour.
 * Only names of the exact form "Plugin QA <date> wordpress e2e" are touched.
 */
async function cleanupStale() {
	const libraries = await api( 'GET', '/libraries?limit=100' );
	const cutoff = Date.now() - 60 * 60_000;
	for ( const library of libraries ) {
		if (
			/^Plugin QA \d{4}-\d{2}-\d{2} wordpress e2e$/.test(
				library.name
			) &&
			Date.parse( library.created_at ) < cutoff
		) {
			await api( 'DELETE', `/libraries/${ library.id }` );
			console.log( `deleted stale library ${ library.id }` );
		}
	}
}

( async () => {
	await cleanupStale();
	const name = `Plugin QA ${ new Date()
		.toISOString()
		.slice( 0, 10 ) } wordpress e2e`;
	let library = null;
	// The source is 640x360 and the library only has the 360p rung: a source smaller than every rung never becomes ready.
	try {
		library = await api( 'POST', '/libraries', {
			name,
			codec: 'h264',
			resolutions: '360p',
		} );
		console.log( `created library ${ library.id }` );

		const file = fs.readFileSync(
			path.join( __dirname, 'fake-api', 'media', 'live.mp4' )
		);
		const init = await api( 'POST', '/videos/upload/initiate', {
			libraryId: library.id,
			filename: 'e2e.mp4',
			contentType: 'video/mp4',
			fileSize: file.length,
		} );
		const parts = [];
		for ( const part of init.parts ) {
			const start = ( part.partNumber - 1 ) * init.partSize;
			const put = await fetch( part.url, {
				method: 'PUT',
				body: file.subarray( start, start + init.partSize ),
			} );
			if ( ! put.ok ) {
				throw new Error(
					`part ${ part.partNumber } -> HTTP ${ put.status }`
				);
			}
			parts.push( {
				partNumber: part.partNumber,
				etag: put.headers.get( 'etag' ),
			} );
		}
		await api( 'POST', '/videos/upload/complete', {
			libraryId: library.id,
			uuid: init.uuid,
			key: init.key,
			uploadId: init.uploadId,
			title: 'e2e',
			parts,
		} );
		console.log( `uploaded ${ init.uuid }` );

		const deadline = Date.now() + 8 * 60_000;
		let video;
		do {
			await new Promise( ( resolve ) => setTimeout( resolve, 5000 ) );
			video = await api( 'GET', `/videos/${ init.uuid }` );
			console.log( `status ${ video.status }` );
		} while (
			video.status !== 'ready' &&
			video.status !== 'failed' &&
			Date.now() < deadline
		);
		if ( video.status !== 'ready' ) {
			throw new Error(
				`video did not become ready (status ${ video.status })`
			);
		}
		const embed = await api( 'GET', `/embed/${ init.uuid }` );
		if ( ! Array.isArray( embed.sources ) || ! embed.sources.length ) {
			throw new Error( 'embed has no sources' );
		}
		console.log( 'live smoke passed' );
	} finally {
		if ( library ) {
			await api( 'DELETE', `/libraries/${ library.id }` ).then(
				() => console.log( 'deleted library' ),
				( error ) => {
					console.error(
						'COULD NOT DELETE the temporary library:',
						error.message
					);
					process.exitCode = 1;
				}
			);
		}
	}
} )().catch( ( error ) => {
	console.error( error.message );
	process.exit( 1 );
} );
