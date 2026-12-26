<?php
/**
 * Title: Post
 * Slug: snn/single
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => '{the_title}' ) )
	. snn_pattern_block( 'div', array( 'display' => 'flex', 'flexWrap' => 'wrap', 'columnGap' => '16px', 'rowGap' => '4px', 'fontSize' => '15px' ),
		snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{the_date}' ) )
		. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{the_category}', 'conditions' => snn_pattern_if( '{the_category}', 'empty_not' ) ) )
		/* translators: {reading_time} is filled in with a number. Keep it. */
		. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => esc_html__( '{reading_time} min to read', 'snn' ), 'conditions' => snn_pattern_if( '{reading_time}', 'empty_not' ) ) )
	)
	. snn_pattern_block( 'image', array( 'imageDynamic' => '{the_post_thumbnail_url:large}', 'width' => '100%', 'loading' => 'eager', 'stretch' => true, 'conditions' => snn_pattern_if( '{the_post_thumbnail_url}', 'empty_not' ) ) )
	. snn_pattern_content()
	. snn_pattern_block( 'div', array( 'tagName' => 'nav', 'customAttributes' => array( array( 'name' => 'aria-label', 'value' => __( 'More posts', 'snn' ) ) ), 'display' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'space-between', 'gap' => '16px', 'width' => '100%', 'marginTop' => '32px' ),
		snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{previous_post_link}' ) )
		. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{next_post_link}' ) )
	)
);
