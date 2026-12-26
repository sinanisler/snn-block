<?php
/**
 * The theme's own templates and the header and footer are patterns in patterns/, so their first texts are in the language of the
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

/** The frame the templates share: the main landmark with one column. $box: other values for that column. */
function snn_pattern_page( $inside, array $attrs = array(), array $box = array() ) {
	return snn_pattern_block( 'section', $attrs + array( 'tagName' => 'main', 'htmlId' => 'snn-main', 'paddingTop' => '80px', 'paddingBottom' => '80px', 'paddingLeft' => '24px', 'paddingRight' => '24px' ),
		snn_pattern_block( 'container', $box + array( 'width' => '100%', 'maxWidth' => '720px', 'gap' => '20px' ), $inside )
	);
}

/** One row over the whole width, for the header and the footer. The template part around it is the landmark. */
function snn_pattern_bar( $inside, array $attrs ) {
	return snn_pattern_block( 'section', $attrs + array( 'tagName' => 'div', 'paddingLeft' => '24px', 'paddingRight' => '24px' ),
		snn_pattern_block( 'container', array( 'width' => '100%', 'maxWidth' => '1100px', 'flexDirection' => 'row', 'flexWrap' => 'wrap', 'alignItems' => 'center', 'justifyContent' => 'space-between', 'gap' => '16px' ), $inside )
	);
}

/**
 * The place of the post's own content. This is WordPress's block, not the tag {post_content}: it can be edited in place
 * when the editor shows the template, and it keeps forms and embeds, which a tag's output loses.
 */
function snn_pattern_content() {
	return snn_pattern_block( 'div', array( 'width' => '100%' ), "<!-- wp:post-content {\"layout\":{\"type\":\"default\"}} /-->" );
}

/** The posts of the address (blog, category, archive) as cards, the page links, and a text when there are none. */
function snn_pattern_posts() {
	return snn_pattern_block( 'div', array( 'display' => 'grid', 'gridColumns' => 'repeat(auto-fill, minmax(min(100%, 300px), 1fr))', 'gap' => '40px 32px', 'width' => '100%', 'conditions' => snn_pattern_if( '{results_count}', '>', '0' ) ),
		snn_pattern_block( 'div', array( 'tagName' => 'article', 'display' => 'flex', 'flexDirection' => 'column', 'gap' => '10px', 'query' => array( 'enabled' => true, 'isMain' => true ) ),
			snn_pattern_block( 'image', array( 'imageDynamic' => '{featured_image:large}', 'altDecorative' => true, 'captionType' => 'none', 'width' => '100%', 'aspectRatio' => '3/2', 'objectFit' => 'cover', 'stretch' => true, 'conditions' => snn_pattern_if( '{featured_image}', 'empty_not' ) ) )
			. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{post_date}', 'fontSize' => '14px' ) )
			. snn_pattern_block( 'text', array( 'tagName' => 'h2', 'content' => '{post_title:link}', 'fontSize' => '22px' ) )
			. snn_pattern_block( 'text', array( 'content' => '{post_excerpt:24}' ) )
		)
	)
	. snn_pattern_block( 'text', array( 'content' => esc_html__( 'There are no posts here yet.', 'snn' ), 'conditions' => snn_pattern_if( '{results_count}', '==', '0' ) ) )
	. snn_pattern_block( 'text', array( 'tagName' => 'div', 'content' => '{pagination}', 'conditions' => snn_pattern_if( '{total_pages}', '>', '1' ) ) );
}

/** Shown only when a dynamic tag is filled ("empty_not") or not ("empty"), or compares with a value. */
function snn_pattern_if( $tag, $compare, $value = '' ) {
	return array( array( array( 'key' => 'dynamic_data', 'dynamic' => $tag, 'compare' => $compare, 'value' => $value ) ) );
}
