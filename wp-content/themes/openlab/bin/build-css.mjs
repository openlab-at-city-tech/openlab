/**
 * Bundles src/css/openlab.css into build/openlab.css.
 *
 * Lightning CSS inlines the @import files and lowers syntax that the
 * browserslist targets in package.json do not support.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import browserslist from 'browserslist';
import { browserslistToTargets, bundle } from 'lightningcss';

const root = join( import.meta.dirname, '..' );

const { code } = bundle( {
	filename: join( root, 'src/css/openlab.css' ),
	targets: browserslistToTargets( browserslist( null, { path: root } ) ),
} );

mkdirSync( join( root, 'build' ), { recursive: true } );
writeFileSync( join( root, 'build/openlab.css' ), code );
