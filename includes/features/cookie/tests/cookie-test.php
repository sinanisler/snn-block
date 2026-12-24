<?php
/**
 * What the server switches off. Run: SNN_WP_LOAD=/path/to/wp-load.php php cookie-test.php. Changes nothing.
 */
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require getenv( 'SNN_WP_LOAD' );
$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond, $show = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond ? '' : ' => ' . wp_json_encode( $show, JSON_UNESCAPED_SLASHES ) ) . "\n";
};
$listed = array(
	array( 'k' => 'fonts', 'urls' => array( 'https://fonts.googleapis.com/css2' ) ),
	array( 'k' => 'meta', 'urls' => array( 'https://www.facebook.com/tr' ) ),
	array( 'k' => 'cdn', 'urls' => array( 'https://cdn.example.org/' ) ),
);
$off = fn( $html ) => SNN_Cookie_Consent::switch_off( $html, $listed );
$h   = $off( '<link rel="stylesheet" id="f" href="https://fonts.googleapis.com/css2?family=Lato&amp;display=swap" media="all">' );
$ok( 'a font style sheet', ! preg_match( '/\shref=/', $h ) && false !== strpos( $h, 'data-snn-href="https://fonts.googleapis.com/css2?family=Lato' ) && false !== strpos( $h, 'data-snn-consent="fonts"' ), $h );
foreach ( array( 'preconnect', 'dns-prefetch', 'preload' ) as $rel ) {
	$h = $off( "<link rel='$rel' href='https://fonts.gstatic.com' crossorigin>" );
	$ok( "$rel to the server of the font files", false === strpos( $h, 'gstatic' ), $h );
}
$h = $off( '<link rel="stylesheet" href="https://fonts.gstatic.com.evil.org/a.css"><link rel="icon" href="https://cdn.example.org/i.png"><link rel="canonical" href="https://cdn.example.org/">' );
$ok( 'a similar server, icons and canonical stay', 3 === substr_count( $h, ' href=' ), $h );
$h = $off( '<img height="1" src="https://www.facebook.com/tr?id=1&amp;ev=PageView&amp;noscript=1"/>' );
$ok( 'a tracking picture', ! preg_match( '/\ssrc=/', $h ) && false !== strpos( $h, 'data-snn-src="https://www.facebook.com/tr?id=1' ), $h );
$ok( 'also inside noscript', ! preg_match( '/\ssrc=/', $off( '<noscript><img src="https://www.facebook.com/tr?id=1"></noscript>' ) ) );
$h = $off( '<img src="data:image/gif;base64,R0" data-src="https://cdn.example.org/a.jpg" data-srcset="https://cdn.example.org/a.jpg 1x, https://cdn.example.org/b.jpg 2x">' );
$ok( 'a lazy picture', ! preg_match( '/\s(src|data-src|data-srcset)=/', $h ) && false !== strpos( $h, 'data-snn-data-src=' ) && false !== strpos( $h, 'data-snn-data-srcset=' ), $h );
$own = '<link rel="stylesheet" href="' . home_url( '/a.css' ) . '"><img src="/b.jpg" srcset="/b.jpg 1x"><p>Größe</p>';
$ok( 'own files are not touched', $own === $off( $own ), $off( $own ) );
$h = $off( '<script src="https://cdn.example.org/x.js"></script><iframe src="https://cdn.example.org/y"></iframe>' );
$ok( 'scripts and frames as before', false !== strpos( $h, 'type="text/plain"' ) && false !== strpos( $h, 'data-snn-src="https://cdn.example.org/y"' ), $h );
echo "\n$pass passed, $fail failed\n";
