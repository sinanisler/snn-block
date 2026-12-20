/**
 * TEMPLATE front-end script (optional). Loaded only on pages where the block is rendered
 * and SNN_Template_Block::uses_front( $a ) returns true.
 */
( function () {
	'use strict';

	function initBlock( el ) {
		if ( el.dataset.snnReady ) {
			return;
		}
		el.dataset.snnReady = '1';
	}

	function initAll() {
		var nodes = document.querySelectorAll( '.wp-block-snn-template' );
		for ( var i = 0; i < nodes.length; i++ ) {
			initBlock( nodes[ i ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}
} )();
