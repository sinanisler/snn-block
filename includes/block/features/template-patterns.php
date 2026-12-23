<?php
/**
 * The theme's own templates (404, search) are patterns in patterns/, so their first texts are in the language of the
 * website. In the Site Editor they open as normal blocks. This builds the markup of a pattern from arrays.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One snn block as markup. $inside: the markup of the blocks inside it, or null for a block without any. */
function snn_pattern_block( $name, array $attrs = array(), $inside = null ) {
	$attrs[ SNN_Block_Migrations::KEY ] = SNN_Block_Migrations::VERSION;
	return get_comment_delimited_block_content( 'snn/' . $name, $attrs, null === $inside ? '' : "\n" . $inside . "\n" ) . "\n";
}

/** The frame both templates share: the main landmark with one column. */
function snn_pattern_page( $inside, array $attrs = array() ) {
	return snn_pattern_block( 'section', $attrs + array( 'tagName' => 'main', 'htmlId' => 'snn-main', 'paddingTop' => '80px', 'paddingBottom' => '80px', 'paddingLeft' => '24px', 'paddingRight' => '24px' ),
		snn_pattern_block( 'container', array( 'width' => '100%', 'maxWidth' => '720px', 'gap' => '20px' ), $inside )
	);
}

/** Shown only when a dynamic tag is filled ("empty_not") or not ("empty"), or compares with a value. */
function snn_pattern_if( $tag, $compare, $value = '' ) {
	return array( array( array( 'key' => 'dynamic_data', 'dynamic' => $tag, 'compare' => $compare, 'value' => $value ) ) );
}
