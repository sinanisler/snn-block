<?php
/**
 * Title: Footer
 * Slug: snn/footer
 * Inserter: no
 */

// phpcs:ignore WordPress.Security.EscapeOutput -- block markup, its texts escaped as block attributes.
echo snn_pattern_bar(
	snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => '© {wp_date:Y} {site_title}' ) )
	. snn_pattern_block( 'text', array( 'tagName' => 'span', 'content' => esc_html__( 'Privacy policy', 'snn' ), 'linkUrl' => '{get_privacy_policy_url}', 'conditions' => snn_pattern_if( '{get_privacy_policy_url}', 'empty_not' ) ) ),
	array( 'paddingTop' => '32px', 'paddingBottom' => '32px', 'fontSize' => '15px' )
);
