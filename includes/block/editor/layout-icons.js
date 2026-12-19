/**
 * SNN layout icons: the pictures of the flex and grid settings, drawn as in the version 12 mock (the panel
 * previews: docs/research/controls-screens-2026-11-05/lab/panel-v3.html). Each picture is 14 by 14 with filled
 * boxes and a line for the axis. A flex column turns its pictures a quarter turn (the rotated flag).
 *
 * Exposes snn.layoutIcons: main(value, rotated), cross(value, rotated), direction(value), reverse(), columns(n).
 * Uses wp.element only.
 */
( function ( wp ) {
	const { createElement: h } = wp.element;

	/** Main-axis pictures (justify content): the boxes packed along the line. Stretch fills the line. */
	const MAIN = {
		'flex-start': { line: 'M2 1v12', boxes: [ [ 4, 4, 3, 6 ], [ 8, 4, 3, 6 ] ] },
		center: { line: 'M7 1v12', boxes: [ [ 3, 4, 3, 6 ], [ 8, 4, 3, 6 ] ] },
		'flex-end': { line: 'M12 1v12', boxes: [ [ 2, 4, 3, 6 ], [ 6, 4, 3, 6 ] ] },
		'space-between': { line: 'M1 1v12M13 1v12', boxes: [ [ 5.5, 4, 3, 6 ] ] },
		stretch: { line: null, boxes: [ [ 3, 2, 3, 10 ], [ 7.5, 2, 3, 10 ] ] },
	};

	/** Cross-axis pictures (align items, justify items): the boxes lined up across the line. */
	const CROSS = {
		'flex-start': { line: 'M1 2h12', boxes: [ [ 3, 3, 3, 7 ], [ 7.5, 3, 3, 4 ] ] },
		center: { line: 'M1 7h12', boxes: [ [ 3, 3.5, 3, 7 ], [ 7.5, 4.5, 3, 5 ] ] },
		'flex-end': { line: 'M1 12h12', boxes: [ [ 3, 5, 3, 7 ], [ 7.5, 8, 3, 4 ] ] },
		stretch: { line: null, boxes: [ [ 3, 2, 3, 10 ], [ 7.5, 2, 3, 10 ] ] },
		// Auto (align self): the parent decides, so the box is only an outline, dashed.
		auto: { line: 'M1 7h12', boxes: [], ghost: [ [ 3.5, 3.5, 7, 7 ] ] },
		baseline: { line: 'M1 9h12', boxes: [ [ 3, 5, 3, 4 ], [ 7.5, 3, 3, 6 ] ] },
	};

	/** The two directions, as Bricks draws them: bars stacked (column) or bars side by side (row). */
	const DIRECTION = {
		column: [ [ 2, 1.5, 10, 2.6 ], [ 2, 5.7, 10, 2.6 ], [ 2, 9.9, 10, 2.6 ] ],
		row: [ [ 1.5, 2, 2.6, 10 ], [ 5.7, 2, 2.6, 10 ], [ 9.9, 2, 2.6, 10 ] ],
	};

	/** Reverse: two arrows pointing opposite ways (the order flips), not a turning arrow (which reads as "refresh"). */
	function reversePic() {
		return h(
			'svg',
			{ className: 'snn-pic snn-pic-reverse', viewBox: '0 0 14 14', 'aria-hidden': 'true', focusable: 'false' },
			h( 'path', { d: 'M1.5 4.5h10M9 2l2.5 2.5L9 7', fill: 'none', strokeLinecap: 'round', strokeLinejoin: 'round' } ),
			h( 'path', { d: 'M12.5 9.5h-10M5 7l-2.5 2.5L5 12', fill: 'none', strokeLinecap: 'round', strokeLinejoin: 'round' } )
		);
	}

	/** n equal columns across the picture. */
	function columnBoxes( n ) {
		const w = ( 12 - ( n - 1 ) ) / n;
		return Array.from( { length: n }, ( _, i ) => [ 1 + i * ( w + 1 ), 4, w, 6 ] );
	}

	function picture( parts, rotated ) {
		const kids = [];
		if ( parts.line ) {
			kids.push( h( 'path', { key: 'line', d: parts.line, fill: 'none' } ) );
		}
		parts.boxes.forEach( ( b, i ) => {
			kids.push( h( 'rect', { key: 'b' + i, x: b[ 0 ], y: b[ 1 ], width: b[ 2 ], height: b[ 3 ], rx: 0.5 } ) );
		} );
		// Outlines only (dashed), for a choice that leaves the place to the parent.
		( parts.ghost || [] ).forEach( ( g, i ) => {
			kids.push( h( 'rect', { key: 'g' + i, x: g[ 0 ], y: g[ 1 ], width: g[ 2 ], height: g[ 3 ], rx: 0.5, style: { fill: 'none', strokeDasharray: '2 1.5' } } ) );
		} );
		return h(
			'svg',
			{
				className: 'snn-pic',
				viewBox: '0 0 14 14',
				'aria-hidden': 'true',
				focusable: 'false',
				style: rotated ? { transform: 'rotate(90deg)' } : undefined,
			},
			...kids
		);
	}

	snn.layoutIcons = {
		main: ( value, rotated ) => ( MAIN[ value ] ? picture( MAIN[ value ], rotated ) : null ),
		cross: ( value, rotated ) => ( CROSS[ value ] ? picture( CROSS[ value ], rotated ) : null ),
		direction: ( value ) => picture( { line: null, boxes: DIRECTION[ value ] || DIRECTION.row }, false ),
		reverse: () => reversePic(),
		columns: ( n ) => picture( { line: null, boxes: columnBoxes( n ) }, false ),
	};
} )( window.wp );
