<?php
/**
 * Title: Header
 * Slug: snn/header
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_bar(
	// The logo (Settings, General), or the name of the website when there is none.
	snn_pattern_block( 'image', array( 'imageDynamic' => '{get_custom_logo:url}', 'altText' => '{site_title}', 'captionType' => 'none', 'loading' => 'eager', 'linkTo' => 'url', 'linkUrl' => '{site_url}', 'width' => '160px', 'conditions' => snn_pattern_if( '{get_custom_logo:url}', 'empty_not' ) ) )
	. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '{site_title}', 'linkUrl' => '{site_url}', 'fontSize' => '20px', 'fontWeight' => '700', 'conditions' => snn_pattern_if( '{get_custom_logo:url}', 'empty' ) ) )
	. snn_pattern_block( 'search', array( 'width' => 'min(100%, 380px)', 'gap' => '8px' ) ),
	array( 'paddingTop' => '20px', 'paddingBottom' => '20px' )
);
