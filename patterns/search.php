<?php
/**
 * Title: Search results
 * Slug: snn/search-results
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_page(
	/* translators: {search_term} is filled in: the words searched for. Keep it. */
	snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => esc_html__( 'Results for "{search_term}"', 'snn' ), 'conditions' => snn_pattern_if( '{results_count}', '>', '0' ) ) )
	. snn_pattern_block( 'text', array( 'tagName' => 'h1', 'content' => esc_html__( 'Nothing found for "{search_term}"', 'snn' ), 'conditions' => snn_pattern_if( '{results_count}', '==', '0' ) ) )
	. snn_pattern_block( 'text', array( 'content' => esc_html__( 'Try other or fewer words.', 'snn' ), 'conditions' => snn_pattern_if( '{results_count}', '==', '0' ) ) )
	. snn_pattern_block( 'search', array( 'width' => '100%', 'gap' => '8px' ) )
	. snn_pattern_block( 'div', array( 'tagName' => 'article', 'display' => 'flex', 'flexDirection' => 'column', 'gap' => '6px', 'width' => '100%', 'query' => array( 'enabled' => true, 'isMain' => true ) ),
		snn_pattern_block( 'text', array( 'tagName' => 'h2', 'content' => '{the_title:link}' ) )
		. snn_pattern_block( 'text', array( 'content' => '{the_excerpt:30}' ) )
	)
	. snn_pattern_block( 'text', array( 'tagName' => 'div', 'content' => '{paginate_links}', 'conditions' => snn_pattern_if( '{total_pages}', '>', '1' ) ) )
);
