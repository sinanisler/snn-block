<?php
/**
 * Test of the breakpoints a site adds, the colour shades, dark mode, background layers, shape dividers, masonry, text
 * columns, outline, clip path and background video, on the PHP side.
 *
 *   SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/design-controls-test.php
 *
 * It stores its own Global styles and puts the stored option back at the end. Exit code 0 when every check passes.
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function dc_check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( ! $ok && '' !== $detail ? ' — ' . substr( is_string( $detail ) ? $detail : wp_json_encode( $detail ), 0, 600 ) : '' ) . "\n";
}
$saved = get_option( SNN_Global_Styles::OPTION, null );
$dyn   = array( 'post_id' => 0, 'index' => null, 'count' => null );

// Breakpoints.
$bp = SNN_Global_Styles::breakpoints_from( array( 'tablet' => 991, 'mobile' => 478, 'extra' => array(
	array( 'id' => 'bp-lap', 'name' => 'Laptop', 'width' => 1280 ),
	array( 'id' => 'bp-big', 'name' => '', 'width' => '640' ),
	array( 'id' => 'bp-dup', 'name' => 'Same as Tablet', 'width' => 991 ),
	array( 'id' => 'x"><script>', 'name' => 'Bad id', 'width' => 700 ),
	array( 'id' => 'bp-low', 'name' => 'Too small', 'width' => 20 ),
) ) );
dc_check( 'breakpoints: good ones are kept, wrong ones dropped', array( 'bp-lap', 'bp-big' ) === array_column( $bp['extra'], 'id' ), $bp );
dc_check( 'breakpoints: a name that is empty is the width', '640px' === $bp['extra'][1]['name'] );
dc_check( 'views: widest first', array( 'bp-lap' => 1280, 'tablet' => 991, 'bp-big' => 640, 'mobile' => 478 ) === SNN_Global_Styles::views( $bp ) );
update_option( SNN_Global_Styles::OPTION, array( 'breakpoints' => $bp ), true );
$a   = array( 'paddingTop' => '1px', 'responsive' => SNN_Style::clean_responsive( array( 'mobile' => array( 'paddingTop' => '5px' ), 'bp-big' => array( 'paddingTop' => '4px' ), 'bp-lap' => array( 'paddingTop' => '2px' ), 'bp-gone' => array( 'paddingTop' => '9px' ) ) ) );
$css = SNN_Style::view_rules( $a, $dyn );
dc_check( 'views: the media rules run from wide to narrow', 1 === preg_match( '/1280px.*2px.*640px.*4px.*478px.*5px/', $css ) && false === strpos( $css, '9px' ), $css );
$css = SNN_Style::state_rules( $a + array( 'states' => array( 'hover' => array( 'base' => array( 'opacity' => '50' ), 'bp-big' => array( 'opacity' => '80' ), 'mobile' => array( 'opacity' => '50' ) ) ) ), $dyn, 'hover' );
dc_check( 'states: hover has values on an added breakpoint', 1 === preg_match( '/opacity:0.5.*640px.*opacity:0.8.*478px.*opacity:0.5/', $css ), $css );
$css = SNN_Global_Classes::css( array( 'name' => 'box', 'style' => SNN_Global_Classes::clean_style( array( 'base' => array( 'color' => '#111' ), 'bp-lap' => array( 'color' => '#222' ) ) ) ) );
dc_check( 'classes: the same', '.box{color:#111}@media (max-width:1280px){.box{color:#222}}' === $css, $css );
dc_check( 'custom CSS of an added breakpoint', false !== strpos( SNN_Style::block_css( array( 'customCssViews' => array( 'bp-lap' => '%root%{color:red}' ) ) ), '@media (max-width:1280px){%root%{color:red}}' ) );

// Shades and dark mode.
$v = SNN_Global_Styles::sanitize( array( 'dark_mode' => 'auto', 'colors' => array( array( 'slug' => 'brand', 'color' => '#804020', 'dark' => '#c0a080', 'shades' => true ), array( 'slug' => 'ink', 'color' => '#111', 'dark' => 'red' ) ) ) );
dc_check( 'colours: dark and shades are kept, a wrong dark value is not', isset( $v['colors'][0]['dark'], $v['colors'][0]['shades'] ) && ! isset( $v['colors'][1]['dark'] ), $v['colors'] );
$light = SNN_Global_Styles::shades( $v['colors'][0] );
$dark  = SNN_Global_Styles::shades( $v['colors'][0], true );
dc_check( 'shades: ten, 500 is the colour, light to dark', 10 === count( $light ) && '#804020' === $light[500] && $light[50] > $light[900] );
dc_check( 'shades: turned round in dark mode', '#c0a080' === $dark[500] && $dark[50] < $dark[900], $dark );
$css = SNN_Global_Styles::site_css( $v );
dc_check( 'dark mode auto: device rule and switch', false !== strpos( $css, '@media (prefers-color-scheme:dark){:root:not([data-snn-theme=light]){color-scheme:dark;--brand:#c0a080' ) && false !== strpos( $css, ':root[data-snn-theme=dark]{' ) );
$v['dark_mode'] = 'button';
dc_check( 'dark mode button: no device rule', false === strpos( SNN_Global_Styles::site_css( $v ), 'prefers-color-scheme' ) );
$v['dark_mode'] = 'off';
dc_check( 'dark mode off: nothing is added', false === strpos( SNN_Global_Styles::site_css( $v ), 'color-scheme' ) );
$v = SNN_Global_Styles::sanitize( array( 'colors' => array( array( 'slug' => 'brand', 'color' => '#804020', 'shades' => true ) ), 'blocks' => array( 'site' => array( 'color_text' => 'brand-900' ) ) ) );
dc_check( 'a shade can be used in Block styles', 'brand-900' === ( $v['blocks']['site']['color_text'] ?? '' ), $v['blocks']['site'] );
dc_check( 'the V picker has the shades', false !== strpos( wp_json_encode( SNN_Block_Editor_Assets::variables( $v ) ), 'var(--brand-100)' ) );

// Background layers.
$decl = function ( $a ) use ( $dyn ) {
	return implode( ';', SNN_Style_Props::declarations( $a, $dyn ) ) . ';';
};
$layers = wp_json_encode( array( array( 'type' => 'color', 'color' => 'rgba(0, 0, 0, 0.4)' ), array( 'type' => 'image', 'image' => 'url(https://a.b/c.jpg)', 'position' => 'left top' ) ) );
$css    = $decl( array( 'backgroundLayers' => $layers, 'backgroundImage' => 'url(https://a.b/d.jpg)' ) );
dc_check( 'layers: every list has one entry per image', false !== strpos( $css, 'background-size:auto, cover, cover;background-position:0% 0%, left top, 0% 0%;background-repeat:repeat, no-repeat, repeat;' ), $css );
$css = $decl( array( 'backgroundLayers' => wp_json_encode( array( array( 'type' => 'image', 'image' => 'url(x);}</style><script>' ), array( 'type' => 'color', 'color' => 'red;}' ) ) ) ) );
dc_check( 'layers: nothing unsafe gets out', false === strpos( $css, 'background-image' ), $css );
$long = SNN_Style::clean_responsive( array( 'tablet' => array( 'backgroundLayers' => wp_json_encode( array_fill( 0, 8, array( 'type' => 'image', 'image' => 'url(https://example.com/' . str_repeat( 'a', 200 ) . '.jpg)' ) ) ) ) ) );
dc_check( 'layers: a long list is not cut on a view', 8 === count( (array) json_decode( $long['tablet']['backgroundLayers'], true ) ) );

// Shape dividers, masonry, columns, outline, clip path.
$a   = array( 'shapeTop' => 'wave', 'responsive' => array( 'mobile' => array( 'shapeTopHeight' => '20px' ) ) );
$css = SNN_Style::view_rules( $a, $dyn );
dc_check( 'shapes: a view changes the ::after', false !== strpos( $css, '.%CLASS%::after{content:""' ) && false !== strpos( $css, '100% 20px' ), $css );
dc_check( 'shapes: the block is their box', false !== strpos( $decl( $a ), 'position:relative;isolation:isolate' ) );
dc_check( 'shapes: an ::after state steps aside', '' === SNN_Style::state_rules( $a + array( 'states' => array( 'sel:&::after' => array( 'content' => 'x' ) ) ), $dyn, 'sel:&::after' ) );
dc_check( 'masonry: only in a grid', false !== strpos( $decl( array( 'display' => 'grid', 'masonry' => '1' ) ), '--snn-masonry:1' ) && false === strpos( $decl( array( 'display' => 'flex', 'masonry' => '1' ) ), 'masonry' ) );
dc_check( 'columns: not in a flex box', false !== strpos( $decl( array( 'columnCount' => '3' ) ), 'column-count:3' ) && false === strpos( $decl( array( 'display' => 'flex', 'columnCount' => '3' ) ), 'column-count' ) );
dc_check( 'outline: solid when only a width is set', false !== strpos( $decl( array( 'outlineWidth' => '2' ) ), 'outline-width:2px;outline-style:solid' ) && false !== strpos( $decl( array( 'outlineWidth' => '2', 'outlineStyle' => 'none' ) ), 'outline-style:none' ) );
dc_check( 'clip path: shapes only, brackets closed', '' === SNN_Style_Props::check( 'clip', 'url(#a)' ) && '' === SNN_Style_Props::check( 'clip', 'circle(50%' ) && 'circle(50%)' === SNN_Style_Props::check( 'clip', 'circle(50%)' ) );

// Background video.
$html = do_blocks( '<!-- wp:snn/div {"htmlId":"v","backgroundVideo":"https://a.b/c.mp4","backgroundVideoMobile":"0"} --><!-- wp:snn/text {"content":"Hi"} /--><!-- /wp:snn/div -->' );
dc_check( 'video: after the content, loaded by the script, off on phones', 1 === preg_match( '/Hi.*<video class="snn-bg-video" data-src="https:\/\/a\.b\/c\.mp4" data-max="478".*muted loop playsinline/s', $html ), $html );
foreach ( array( 'javascript:alert(1)', 'https://a.b/c.mp4" onerror="x', 'data:video/mp4,x' ) as $bad ) {
	dc_check( 'video: refused: ' . $bad, '' === SNN_Background_Video::html( array( 'backgroundVideo' => $bad ), $dyn ) );
}

null === $saved ? delete_option( SNN_Global_Styles::OPTION ) : update_option( SNN_Global_Styles::OPTION, $saved, true );
dc_check( 'the stored option is back', get_option( SNN_Global_Styles::OPTION, null ) === $saved );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
