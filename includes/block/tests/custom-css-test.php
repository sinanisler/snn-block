<?php
/**
 * Custom CSS: the CSS_MAX limit, the per-view texts (block_css) and the page / global CSS cleaning.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/custom-css-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_css_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$bp = SNN_Style::view_widths();
snn_css_check( 20000 === strlen( SNN_Style::clean_css( str_repeat( 'a', 25000 ) ) ), 'clean_css keeps CSS_MAX (20000) characters' );
snn_css_check( '%root%{color:red}' === SNN_Style::block_css( array( 'customCss' => '%root%{color:red}' ) ), 'desktop text alone is printed as it is' );
$all = SNN_Style::block_css( array( 'customCss' => 'a{b:c}', 'customCssTablet' => 't{u:v}', 'customCssMobile' => 'm{n:o}' ) );
snn_css_check( "a{b:c}\n@media (max-width:" . $bp['tablet'] . "px){t{u:v}}\n@media (max-width:" . $bp['mobile'] . 'px){m{n:o}}' === $all, 'tablet and mobile texts go in their media queries, in order' );
snn_css_check( 0 === strpos( SNN_Style::block_css( array( 'customCssMobile' => 'm{n:o}' ) ), '@media' ), 'a view text without a desktop text starts with its media query' );
snn_css_check( false === stripos( SNN_Style::block_css( array( 'customCssTablet' => '</style><script>x</script>' ) ), '</style' ), 'view texts are cleaned too' );
snn_css_check( '' === SNN_Custom_Css::clean( '@import url(x.css);' ), 'page and global CSS lose imports' );
$keys = get_registered_meta_keys( 'post', 'page' );
snn_css_check( ! empty( $keys['_snn_page_css']['show_in_rest'] ), 'page CSS meta is in the REST API' );
snn_css_check( array_key_exists( 'snn_global_css', get_registered_settings() ), 'global CSS is a registered setting' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
