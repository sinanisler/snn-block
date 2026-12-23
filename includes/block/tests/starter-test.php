<?php
/**
 * Test of the starter values (starter in a block's definition, editor/starters.js) and of the Button's version 3 step.
 * The rule: what a new block starts with is written on the block, never in a stylesheet, and can be changed or cleared.
 *
 * Run with WordPress at SNN_WP_LOAD. Exit code 0 when every check passes, 1 otherwise.
 */
$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function st_check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || '' === $detail ? '' : '  [' . $detail . ']' ) . "\n";
}
$v      = SNN_Block_Migrations::VERSION;
$render = function ( $name, array $attrs ) {
	return render_block( array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
};

// Which blocks start with something.
$with = array();
foreach ( SNN_Blocks::definitions() as $name => $def ) {
	if ( $def['starter'] ) {
		$with[] = $name;
	}
	$known = array_merge( $def['starter'], ...array_values( array_map( function ( $s ) { return $s['add'] ?? array(); }, $def['starterGlobal'] ) ) );
	foreach ( $known as $key => $value ) {
		$row = SNN_Style_Props::TABLE[ $key ] ?? null;
		st_check( "$name: starter $key is a valid style value", $row && '' !== SNN_Style_Props::check( $row[1], $value, $row[2] ), (string) $value );
	}
}
sort( $with );
st_check( 'only Icon, Button and Search (its width and gap) have starter values', array( 'snn/button', 'snn/icon', 'snn/search' ) === $with, implode( ',', $with ) );
st_check( 'a Section writes no value on itself', array() === SNN_Blocks::definition( 'snn/section' )['starter'] );
foreach ( array( 'snn/section' => 'center', 'snn/container' => 'flex-start' ) as $name => $align ) {
	$of = function ( array $attrs ) use ( $render, $name, $v ) {
		return $render( $name, $attrs + array( 'snnVersion' => $v ) );
	};
	st_check( "$name: align $align is its default, not saved", '' === SNN_Blocks::attributes( $name )['alignItems']['default'] && false !== strpos( $of( array() ), 'align-items:' . $align ) );
	st_check( "$name: a grid does not take it", false === strpos( $of( array( 'display' => 'grid' ) ), 'align-items' ) );
	st_check( "$name: a tablet grid turns it off", (bool) preg_match( '/@media[^{]*\{[^{]*\{display:grid;align-items:normal/', $of( array( 'responsive' => array( 'tablet' => array( 'display' => 'grid' ) ) ) ) ) );
	st_check( "$name: a choice counts in a grid", (bool) preg_match( '/align-items:(center|flex-end|end)/', $of( array( 'display' => 'grid', 'alignItems' => 'flex-end' ) ) ) );
	st_check( "$name: stretch can be chosen", false !== strpos( $render( $name, array( 'alignItems' => 'stretch', 'snnVersion' => $v ) ), 'align-items:stretch' ) );
}
st_check( 'a new Section starts with a Container', array( 'snn/container' ) === SNN_Blocks::definition( 'snn/section' )['starterChildren'] );

$css = SNN_Global_Styles::site_css( SNN_Global_Styles::sanitize( array() ) );
st_check( 'a Container writes no value on itself', array() === SNN_Blocks::definition( 'snn/container' )['starter'] );
st_check( 'the site stylesheet: padding and border are inside a set width, except in an imported design', false !== strpos( $css, ':where([class*="wp-block-snn-"]:not(.snn-plain)){box-sizing:border-box}' ) );
st_check( 'the site stylesheet: a Container is full width, centred, at most 1200px', false !== strpos( $css, ':where(.wp-block-snn-container:not(.snn-plain)){width:100%;margin-left:auto;margin-right:auto}' ) && false !== strpos( $css, ':where(.wp-block-snn-container:not(.snn-plain)){max-width:1200px}' ) );
st_check( 'Centre the block off writes no auto margins', false !== strpos( $render( 'snn/container', array( 'maxWidth' => '300px', 'maxWidthOff' => '1', 'snnVersion' => $v ) ), 'margin-left:0' ) );

// Nothing in a stylesheet, nothing on a block that did not get it from the inserter.
foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
	$file = SNN_Blocks::dir() . $folder . '/style.css';
	$css  = file_exists( $file ) ? preg_replace( '#/\*.*?\*/#s', '', file_get_contents( $file ) ) : '';
	if ( 'search' === $folder ) {
		$css = preg_replace( '/[^{}]*\.(snn-search-(field|button)|screen-reader-text)[^{}]*\{[^}]*\}/', '', $css ); // its field and button have no blocks of their own
	}
	$css  = preg_replace( '/[a-z-]+:\s*inherit/', '', $css ); // taking the parent's value is not a look
	st_check( "$folder: no colour, size or layout in style.css", ! preg_match( '/#[0-9a-f]{3,8}|rgb|\d(px|em|rem)|max-width|display|cursor|text-decoration/i', $css ), $css );
}
foreach ( array( 'snn/section', 'snn/container', 'snn/icon', 'snn/button' ) as $name ) {
	$html = $render( $name, array( 'snnVersion' => $v ) );
	st_check( "$name with nothing set prints no starter value", ! preg_match( '/60px|1200px|40px|0\.75em|#000|cursor|max-width/', $html ), $html );
}

// On the block: printed, changed, cleared.
$look = SNN_Button_Block::STARTER + array( 'snnVersion' => $v );
$html = $render( 'snn/button', $look );
st_check( 'a new Button prints its values as its own', false !== strpos( $html, 'background-color:#000000' ) && false !== strpos( $html, 'padding-left:1.5em' ), $html );
$html = $render( 'snn/button', array( 'backgroundColor' => '', 'paddingLeft' => '' ) + $look );
st_check( 'a cleared value is gone', false === strpos( $html, 'background-color' ) && false === strpos( $html, 'padding-left' ), $html );

// A global class wins over a starter nobody changed, and loses to a value the author set.
SNN_Global_Classes::flush();
add_filter( 'pre_option_snn_global_classes', function () {
	return array( 'classes' => array( array( 'id' => 'sttest', 'name' => 'st-test', 'category' => '', 'locked' => false, 'style' => array( 'base' => array( 'backgroundColor' => '#ff0000' ) ) ) ), 'categories' => array(), 'trash' => array(), 'log' => array() );
} );
$html = $render( 'snn/button', $look + array( 'globalClasses' => array( 'sttest' ) ) );
st_check( 'starter values are weak under a global class', (bool) preg_match( '/:where\(\.snn-s-\w+\)\{[^}]*background-color:#000000/', $html ), $html );
$html = $render( 'snn/button', array( 'backgroundColor' => '#00ff00' ) + $look + array( 'globalClasses' => array( 'sttest' ) ) );
st_check( 'a changed value stays strong under a global class', ! preg_match( '/:where\([^)]*\)\{[^}]*#00ff00/', $html ) && false !== strpos( $html, '#00ff00' ), $html );

// Version 3: an older button keeps its look.
$cases = array(
	'old plain button'       => array( 'text' => 'Go', 'snnVersion' => 2 ),
	'old button, own values' => array( 'backgroundColor' => '#7c5cff', 'paddingLeft' => '0', 'justifyContent' => 'flex-start', 'snnVersion' => 2 ),
	'old border, no width'   => array( 'borderStyle' => 'solid', 'snnVersion' => 2 ),
	'old snn-plain'          => array( 'cssClasses' => 'x snn-plain', 'snnVersion' => 2 ),
	'old with a class'       => array( 'globalClasses' => array( 'abcdef' ), 'snnVersion' => 2 ),
	'new, cleared'           => array( 'text' => 'Go', 'snnVersion' => $v ),
);
$out = array();
foreach ( $cases as $label => $raw ) {
	$out[ $label ] = SNN_Block_Migrations::run( $raw, 'SNN_Button_Block' );
}
st_check( 'an old button gets the look', '#000000' === ( $out['old plain button']['backgroundColor'] ?? '' ) && '1.5em' === $out['old plain button']['paddingLeft'] );
$r = $out['old button, own values'];
st_check( 'what it set itself stays', '#7c5cff' === $r['backgroundColor'] && '0' === $r['paddingLeft'] && 'flex-start' === $r['justifyContent'] && '#ffffff' === $r['color'] );
st_check( 'a border style without a width stays invisible', '0' === ( $out['old border, no width']['borderWidth'] ?? '' ) );
foreach ( array( 'old snn-plain', 'old with a class', 'new, cleared' ) as $label ) {
	st_check( "$label: nothing is added", ! isset( $out[ $label ]['backgroundColor'] ) );
}
$list = array();
foreach ( $cases as $label => $raw ) {
	$list[] = array( 'label' => $label, 'raw' => $raw, 'php' => $out[ $label ] );
}
file_put_contents( rtrim( sys_get_temp_dir(), '/\\' ) . DIRECTORY_SEPARATOR . 'starter-cases.json', wp_json_encode( $list ) );
echo $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );
