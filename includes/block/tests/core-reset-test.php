<?php
/**
 * Core reset: nothing from core's style system reaches the page; SNN global styles are the only design CSS.
 *
 * Run from the command line:
 *   SNN_WP_LOAD=/path/to/wp-load.php SNN_TEST_URL=https://site/some-page/ php includes/block/tests/core-reset-test.php
 * SNN_TEST_URL is a published page with core and SNN blocks (optional: the HTML checks are skipped without it).
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
require $wp_load;

$pass = 0;
$fail = 0;
function snn_reset_check( $ok, $label ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}

// theme.json: every layer is empty.
foreach ( array( 'default', 'blocks', 'theme', 'custom' ) as $origin ) {
	WP_Theme_JSON_Resolver::clean_cached_data();
	$data = WP_Theme_JSON_Resolver::get_merged_data( $origin )->get_raw_data();
	snn_reset_check( ! array_filter( $data['styles'] ?? array() ) && empty( $data['settings']['color']['palette'] ) && empty( $data['settings']['typography']['fontFamilies'] ), "theme.json layer up to '$origin' has no styles, palette or fonts" );
}
WP_Theme_JSON_Resolver::clean_cached_data();
snn_reset_check( is_array( wp_get_global_styles() ) && is_array( wp_get_global_styles()['elements'] ?? null ), 'wp_get_global_styles() is an array with elements (WooCommerce reads it without a check)' );
snn_reset_check( '' === trim( preg_replace( '#/\*.*?\*/#s', '', wp_get_global_stylesheet( array( 'variables', 'presets' ) ) ) ), 'core global stylesheet: no variables or presets' );

// Hooks: core's design output is unhooked.
snn_reset_check( false === has_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' ), 'global styles are not enqueued' );
snn_reset_check( false === has_action( 'wp_head', 'wp_print_font_faces' ), 'font library @font-face is not printed' );
snn_reset_check( false === has_filter( 'render_block', 'wp_render_layout_support_flag' ), 'layout support is off' );
snn_reset_check( snn_clean_slate_is_core_style( 'wp-block-paragraph' ) && ! snn_clean_slate_is_core_style( 'snn-block-text' ), 'core block CSS handles match, SNN handles do not' );
snn_reset_check( false !== has_action( 'admin_init', 'snn_clean_slate_redirect_site_editor_styles' ), 'Site Editor ?p=/styles redirect is hooked' );
snn_reset_check( false !== has_action( 'admin_head', 'snn_clean_slate_site_editor_styles_css' ), 'Site Editor core Styles CSS hide is hooked' );
snn_reset_check( false !== has_action( 'enqueue_block_editor_assets', 'snn_clean_slate_site_editor_styles_script' ), 'Site Editor core Styles JS guard is hooked' );

// Our stylesheet carries the values.
$css = SNN_Global_Styles::site_css( SNN_Global_Styles::get_values() );
snn_reset_check( false !== strpos( $css, '--font-system:' ) && false !== strpos( $css, 'html{font-size:' ), 'site_css has the font variables and the root size' );
snn_reset_check( false === strpos( $css, '--wp--preset' ), 'site_css uses no core preset names' );

// Editor settings: no core styles.
$settings = get_block_editor_settings( array(), new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) ) );
$leaks    = array_filter( $settings['styles'], function ( $s ) {
	return ! empty( $s['isGlobalStyles'] ) && '' !== trim( (string) ( $s['css'] ?? '' ) );
} );
snn_reset_check( ! $leaks, 'editor settings: no core global styles' );
snn_reset_check( false === strpos( (string) ( $settings['__unstableResolvedAssets']['styles'] ?? '' ), 'wp-block-library' ), 'editor canvas assets: no block-library CSS' );

// The page HTML.
$url = getenv( 'SNN_TEST_URL' );
if ( $url ) {
	$html = wp_remote_retrieve_body( wp_remote_get( $url, array( 'sslverify' => false, 'timeout' => 30 ) ) );
	preg_match_all( '#<(?:style|link)[^>]*\bid=[\'"]([^\'"]+)[\'"]#', $html, $m );
	$core = array_filter( $m[1], function ( $id ) {
		return preg_match( '/^(global-styles|wp-block-|core-block-supports|classic-theme-styles|wp-img-auto-sizes)/', $id );
	} );
	snn_reset_check( ! $core, 'page: no core style elements (' . implode( ', ', $core ) . ')' );
	snn_reset_check( in_array( 'snn-global-inline-css', $m[1], true ), 'page: snn-global stylesheet is printed' );
	snn_reset_check( false === strpos( $html, 'is-layout-' ) && false === strpos( $html, '--wp--preset' ), 'page: no is-layout classes or preset variables' );
}

echo "$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
