<?php
/**
 * Title: Blog
 * Slug: snn/blog
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => esc_html__( 'Blog', 'snn' ) ) )
	. snn_pattern_posts(),
	array(),
	array( 'maxWidth' => '1100px', 'gap' => '32px' )
);
