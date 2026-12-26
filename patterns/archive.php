<?php
/**
 * Title: Archive
 * Slug: snn/archive
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => '{archive_title}' ) )
	. snn_pattern_block( 'text', array( 'tagName' => 'div', 'content' => '{archive_description}', 'conditions' => snn_pattern_if( '{archive_description}', 'empty_not' ) ) )
	. snn_pattern_posts(),
	array(),
	array( 'maxWidth' => '1100px', 'gap' => '32px' )
);
