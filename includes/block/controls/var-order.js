/**
 * The V picker's one rule, shared by the block sidebar (controls.js) and the Global styles window (global-styles.js).
 *
 * All variables are CSS variables, so every field may use any of them: nothing is hidden, folded or disabled.
 * Only the order follows the field: the groups of its own kind come first, then the rest.
 *   color: colours, sizes, fonts
 *   font:  fonts, sizes, colours
 *   any other field (size, number, text): sizes, colours, fonts
 *
 * groups: [ { key, label, kind: 'color'|'size'|'font', items: [ { label, value, color?, hint? } ] } ]
 */
( function () {
	window.snn = window.snn || {};
	if ( window.snn.varOrder ) {
		return;
	}
	var ORDER = {
		color: [ 'color', 'size', 'font' ],
		font: [ 'font', 'size', 'color' ],
		size: [ 'size', 'color', 'font' ],
	};

	/** The groups in the order of the field's kind; groups keep their own order within a kind. */
	window.snn.varOrder = function ( groups, kind ) {
		var order = ORDER[ kind ] || ORDER.size;
		var rank = function ( g ) {
			var i = order.indexOf( g.kind );
			return i === -1 ? order.length : i;
		};
		return ( groups || [] ).map( function ( g, i ) {
			return { g: g, i: i };
		} ).sort( function ( a, b ) {
			return rank( a.g ) - rank( b.g ) || a.i - b.i;
		} ).map( function ( x ) {
			return x.g;
		} );
	};

	/** Groups filtered by a search: a group stays when one of its items' names contains the text. */
	window.snn.varFilter = function ( groups, query ) {
		var q = String( query || '' ).trim().toLowerCase();
		if ( ! q ) {
			return groups;
		}
		return groups.map( function ( g ) {
			return Object.assign( {}, g, { items: g.items.filter( function ( it ) {
				return String( it.label ).toLowerCase().indexOf( q ) !== -1;
			} ) } );
		} ).filter( function ( g ) {
			return g.items.length;
		} );
	};
} )();
