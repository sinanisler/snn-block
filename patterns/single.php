<?php
/**
 * Title: Post
 * Slug: snn/single
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => '{post_title}' ) )
	. snn_pattern_block( 'div', array( 'display' => 'flex', 'flexWrap' => 'wrap', 'columnGap' => '16px', 'rowGap' => '4px', 'fontSize' => '15px' ),
		snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{post_date}' ) )
		. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{post_terms:category @link}', 'conditions' => snn_pattern_if( '{post_terms:category}', 'empty_not' ) ) )
	)
	. snn_pattern_block( 'image', array( 'imageDynamic' => '{featured_image:large}', 'width' => '100%', 'loading' => 'eager', 'stretch' => true, 'conditions' => snn_pattern_if( '{featured_image}', 'empty_not' ) ) )
	. snn_pattern_content()
	. snn_pattern_block( 'div', array( 'tagName' => 'nav', 'customAttributes' => array( array( 'name' => 'aria-label', 'value' => __( 'More posts', 'snn' ) ) ), 'display' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'space-between', 'gap' => '16px', 'width' => '100%', 'marginTop' => '32px' ),
		snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{previous_post}' ) )
		. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{next_post}' ) )
	)
);
