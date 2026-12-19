// Parity test for the global classes, JavaScript side: runs the editor's copy (editor/global-classes.js declarationsOf())
// on the cases written by global-classes-test.php, and compares each with the declarations the PHP writes
// (SNN_Global_Classes::declarations()). Run with Node:
//   node includes/block/tests/global-classes-parity.js includes/block/tests/global-classes-cases.json
// Exits 0 when every case agrees, 1 otherwise, and prints the first disagreements.
'use strict';
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const file = process.argv[ 2 ];
if ( ! file ) {
	console.error( 'usage: node global-classes-parity.js cases.json' );
	process.exit( 2 );
}
const data = JSON.parse( fs.readFileSync( file, 'utf8' ) );

// The browser's globals, as far as the two files read them when they load.
globalThis.window = globalThis;
globalThis.snn = { data: { styleTable: data.table, states: data.states }, panel: {} };
globalThis.wp = {
	i18n: { __: ( s ) => s, sprintf: ( s ) => s },
	data: { useSelect: () => ( {} ) },
	element: { createElement: () => null, useEffect: () => {}, useMemo: ( f ) => f() },
};
const editor = path.join( __dirname, '..', 'editor' );
vm.runInThisContext( fs.readFileSync( path.join( editor, '..', 'controls', 'color-picker.js' ), 'utf8' ) ); // the color rule, loaded first as in the editor
vm.runInThisContext( fs.readFileSync( path.join( editor, 'style-props.js' ), 'utf8' ) );
vm.runInThisContext( fs.readFileSync( path.join( editor, 'global-classes.js' ), 'utf8' ) );
const G = globalThis.snn.globalClasses;

let pass = 0;
let fail = 0;
const shown = [];
data.cases.forEach( ( c, i ) => {
	const got = G.declarationsOf( c.values ).map( ( d ) => d[ 0 ] + ':' + d[ 1 ] ).join( ';' );
	const expect = c.decls.join( ';' );
	if ( got === expect ) {
		pass++;
	} else {
		fail++;
		if ( shown.length < 5 ) {
			shown.push( '#' + i + ' ' + JSON.stringify( c.values ) + '\n  php: ' + expect + '\n  js:  ' + got );
		}
	}
} );
shown.forEach( ( s ) => console.log( s ) );
console.log( pass + ' agree, ' + fail + ' differ' );
process.exit( fail ? 1 : 0 );
