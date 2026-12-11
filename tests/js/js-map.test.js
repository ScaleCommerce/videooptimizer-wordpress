/**
 * Every script that translates strings must be in js-map.json, or `wp i18n make-json --use-map`
 * silently drops its strings from the German JSON files.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const root = path.resolve( __dirname, '../..' );
const map = JSON.parse(
	fs.readFileSync( path.join( root, 'languages/js-map.json' ), 'utf8' )
);

function sources( dir ) {
	return fs
		.readdirSync( dir, { withFileTypes: true } )
		.flatMap( ( entry ) => {
			const full = path.join( dir, entry.name );
			if ( entry.isDirectory() ) {
				return sources( full );
			}
			return entry.name.endsWith( '.js' ) ? [ full ] : [];
		} );
}

describe( 'languages/js-map.json', () => {
	it( 'lists every source file that translates strings', () => {
		const missing = sources( path.join( root, 'assets/src' ) )
			.filter( ( file ) =>
				/\b(__|_n|_x|sprintf\( *__)\(/.test(
					fs.readFileSync( file, 'utf8' )
				)
			)
			.map( ( file ) => path.relative( root, file ) )
			.filter( ( file ) => ! map[ file ] );
		expect( missing ).toEqual( [] );
	} );
} );
