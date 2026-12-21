/**
 * Bundles src/css/openlab.css into build/openlab.css.
 *
 * Lightning CSS inlines the @import files and lowers syntax that the
 * browserslist targets in package.json do not support.
 *
 * Browsers ignore a var() that names an unknown property, so a misspelled
 * token stops the build.
 */
import { globSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import browserslist from 'browserslist';
import { browserslistToTargets, bundle } from 'lightningcss';

const root = join( import.meta.dirname, '..' );

const { code } = bundle( {
	filename: join( root, 'src/css/openlab.css' ),
	targets: browserslistToTargets( browserslist( null, { path: root } ) ),
} );

const read = ( file ) => readFileSync( join( root, file ), 'utf8' );
const defined = new Set( read( 'src/css/tokens.css' ).match( /--openlab-[\w-]+(?=:)/g ) );
const unknown = [ 'style.less', ...globSync( 'src/css/**/*.css', { cwd: root } ) ].flatMap( ( file ) =>
	[ ...read( file ).matchAll( /var\(\s*(--openlab-[\w-]+)/g ) ]
		.filter( ( [ , name ] ) => ! defined.has( name ) )
		.map( ( [ , name ] ) => `${ file }: ${ name }` )
);

if ( unknown.length ) {
	console.error( `Not defined in src/css/tokens.css:\n${ unknown.join( '\n' ) }` );
	process.exit( 1 );
}

mkdirSync( join( root, 'build' ), { recursive: true } );
writeFileSync( join( root, 'build/openlab.css' ), code );
