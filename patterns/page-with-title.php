<?php
/**
 * Title: Page with title
 * Slug: snn/page-with-title
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page( snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => '{post_title}' ) ) . snn_pattern_content() );
