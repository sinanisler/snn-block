<?php
/**
 * Landmarks: the page content is the <main> landmark, with a "Skip to content" link first in the page.
 *
 * The templates render the post content as <main> (templates/*.html, tagName "main"). Core's own skip link is off
 * (clean-slate.php drops it with its stylesheet), so the theme prints its own: the first focusable element, hidden
 * until it gets focus. The main gets the id the link points to. Header and footer landmarks come with the templates.
 *
 * @package snn
 */

defined( 'ABSPATH' ) || exit;

const SNN_MAIN_ID = 'snn-main';

/** The <main> of the post content gets the skip link's target id (once per page, only when it has none). */
add_filter( 'render_block_core/post-content', 'snn_landmarks_main_id', 10, 2 );
function snn_landmarks_main_id( $html, $block ) {
	static $done = false;
	if ( $done || 'main' !== ( $block['attrs']['tagName'] ?? '' ) || is_admin() ) {
		return $html;
	}
	$tags = new WP_HTML_Tag_Processor( $html );
	if ( $tags->next_tag( 'main' ) && null === $tags->get_attribute( 'id' ) ) {
		$tags->set_attribute( 'id', SNN_MAIN_ID );
		$tags->set_attribute( 'tabindex', '-1' ); // So focus moves there in every browser when the link is used.
		$done = true;
		return $tags->get_updated_html();
	}
	return $html;
}

/** The skip link: first in the body. */
add_action( 'wp_body_open', 'snn_landmarks_skip_link', 1 );
function snn_landmarks_skip_link() {
	if ( is_admin() ) {
		return;
	}
	printf( '<a class="snn-skip-link" href="#%s">%s</a>', esc_attr( SNN_MAIN_ID ), esc_html__( 'Skip to content', 'snn' ) );
}

/** Its look: off-screen until focused, then a clear box at the top left. No outline on the main itself. */
add_action( 'wp_head', 'snn_landmarks_css', 20 );
function snn_landmarks_css() {
	if ( is_admin() ) {
		return;
	}
	echo '<style id="snn-skip-link">.snn-skip-link{position:absolute;top:8px;left:8px;z-index:100000;padding:12px 16px;background:#fff;color:#111;font:600 15px/1.2 system-ui,sans-serif;text-decoration:underline;border-radius:4px;box-shadow:0 2px 10px rgba(0,0,0,.25);transform:translateY(-200%)}.snn-skip-link:focus{transform:none;outline:2px solid currentColor;outline-offset:2px}#' . SNN_MAIN_ID . ':focus{outline:0}</style>' . "\n";
}
