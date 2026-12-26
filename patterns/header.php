<?php
/**
 * Title: Header
 * Slug: snn/header
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_bar(
	snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{site_title}', 'linkUrl' => '{site_url}', 'fontSize' => '20px', 'fontWeight' => '700' ) )
	. snn_pattern_block( 'search', array( 'width' => 'min(100%, 380px)', 'gap' => '8px' ) ),
	array( 'paddingTop' => '20px', 'paddingBottom' => '20px' )
);
