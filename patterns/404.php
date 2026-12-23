<?php
/**
 * Title: 404
 * Slug: snn/404
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => esc_html__( 'This page does not exist', 'snn' ) ) )
	. snn_pattern_block( 'text', array( 'content' => esc_html__( 'The link may be old, or the address has a typing mistake.', 'snn' ) ) )
	/* translators: {suggested_page:link} is filled in: the page probably meant. Keep it. */
	. snn_pattern_block( 'text', array( 'content' => esc_html__( 'Did you mean: {suggested_page:link}', 'snn' ), 'conditions' => snn_pattern_if( '{suggested_page}', 'empty_not' ) ) )
	. snn_pattern_block( 'search', array( 'width' => '100%', 'gap' => '8px' ) )
	. snn_pattern_block( 'button', array( 'text' => esc_html__( 'Go to the home page', 'snn' ), 'linkUrl' => '{site_url}' ) + SNN_Button_Block::STARTER ),
	array( 'minHeight' => '70vh', 'justifyContent' => 'center' )
);
