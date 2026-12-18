<?php
/**
 * Test of the animations per screen: the screens are the views of Global styles, a screen can set its own timing, values
 * and Scroll Trigger, and what is kept is cleaned.
 *
 *   SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/animation-views-test.php
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function av_check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( ! $ok ? ' — ' . wp_json_encode( $detail ) : '' ) . "\n";
}
$saved = get_option( SNN_Global_Styles::OPTION, null );
update_option( SNN_Global_Styles::OPTION, array( 'breakpoints' => array( 'tablet' => 900, 'mobile' => 500, 'extra' => array( array( 'id' => 'bp-lap', 'name' => 'Laptop', 'width' => 1280 ) ) ) ), true );

av_check( 'the screens are the views of Global styles', array( 'desktop' => 0, 'bp-lap' => 1280, 'tablet' => 900, 'mobile' => 500 ) === SNN_Animation::runtime_views(), SNN_Animation::runtime_views() );
av_check( 'the pane gets every screen', array( 'desktop', 'bp-lap', 'tablet', 'mobile' ) === SNN_Animation::editor_data()['devices'] );

$t = SNN_Animation::clean_tween( array(
	'from'   => array( 'y' => 40 ),
	'tablet' => array( 'duration' => '2', 'ease' => 'expo.out', 'stagger' => 'x', 'from' => array( 'y' => 10 ) ),
	'bp-lap' => array( 'start' => 0.5 ),
	'mobile' => array( 'ease' => 'alert(1)', 'staggerFrom' => 'center' ),
	'evil'   => array( 'from' => array( 'y' => 1 ) ),
) );
av_check( 'a screen keeps its own timing and values', array( 'from' => array( 'y' => 10.0 ), 'duration' => 2.0, 'ease' => 'expo.out' ) === $t['tablet'], $t['tablet'] ?? null );
av_check( 'an added breakpoint keeps its timing', array( 'start' => 0.5 ) === ( $t['bp-lap'] ?? null ) );
av_check( 'a wrong ease is dropped, a good choice kept', array( 'staggerFrom' => 'center' ) === ( $t['mobile'] ?? null ), $t['mobile'] ?? null );
av_check( 'an unknown key is dropped', ! isset( $t['evil'] ) );
av_check( 'timing alone is no motion', null === SNN_Animation::clean_tween( array( 'tablet' => array( 'duration' => 2 ) ) ) );

$s = SNN_Animation::clean_scroll( array(
	'pin'     => true,
	'devices' => array( 'mobile' => false, 'bp-lap' => '0' ),
	'views'   => array( 'mobile' => array( 'pin' => false, 'scrub' => '0.5', 'start' => 'top 90%', 'end' => '<script>' ), 'tablet' => array(), 'x' => array( 'pin' => true ) ),
) );
av_check( 'a screen keeps its own scroll settings', array( 'mobile' => array( 'start' => 'top 90%', 'scrub' => 0.5, 'pin' => false ) ) === ( $s['views'] ?? null ), $s['views'] ?? null );
av_check( 'play on: every screen, off where set', array( 'mobile' => false, 'bp-lap' => false, 'desktop' => true, 'tablet' => true ) === $s['devices'], $s['devices'] );
av_check( 'no screen values: no views key', ! isset( SNN_Animation::clean_scroll( array() )['views'] ) );

null === $saved ? delete_option( SNN_Global_Styles::OPTION ) : update_option( SNN_Global_Styles::OPTION, $saved, true );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
