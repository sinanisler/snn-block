<?php
/**
 * Test of the interactions' cleaning (SNN_Block_Tools::sanitize_interactions()): class targets, the Repeats trigger
 * and the group actions (set one, next, previous). The front end side runs in the browser (front/interactions.js).
 * Run: php includes/block/tests/interactions-test.php (WordPress at SNN_WP_LOAD).
 */
$_SERVER['HTTP_HOST'] = 'localhost';
require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
function check( $name, $ok, $info = '' ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . ( $ok ? '' : ' :: ' . $info ) . "\n";
}
$one = function ( array $item ) {
	$out = SNN_Block_Tools::sanitize_interactions( array( $item ) );
	return $out[0] ?? null;
};

$r = $one( array( 'trigger' => 'click', 'action' => 'removeClass', 'target' => '.tab-btn', 'value' => 'is-active' ) );
check( 'a class target keeps its dot', $r && '.tab-btn' === $r['target'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'hide', 'target' => '.' ) );
check( 'a class target without a name is dropped', null === $r, wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'hide', 'target' => 'my id!' ) );
check( 'an ID target keeps the ID characters', $r && 'myid' === $r['target'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'interval', 'action' => 'nextClass', 'target' => 's', 'value' => 'a b' ) );
check( 'Repeats has 5000 ms by default', $r && 5000 === $r['every'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'interval', 'every' => 50, 'action' => 'nextClass', 'target' => 's', 'value' => 'a b' ) );
check( 'Repeats is at least 500 ms', $r && 500 === $r['every'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'interval', 'every' => 999999, 'action' => 'nextClass', 'target' => 's', 'value' => 'a b' ) );
check( 'Repeats is at most a minute', $r && 60000 === $r['every'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'setClass', 'target' => 's', 'value' => 'at-1 at-2', 'pick' => 'at-2' ) );
check( 'Set one keeps its pick', $r && 'at-2' === $r['pick'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'setClass', 'target' => 's', 'value' => 'at-1 at-2', 'pick' => 'other' ) );
check( 'Set one with a pick outside its group is dropped', null === $r, wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'prevClass', 'target' => 'self', 'value' => 'a b c' ) );
check( 'Previous keeps its group', $r && 'a b c' === $r['value'] && ! isset( $r['pick'] ), wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'nextClass', 'target' => 'self', 'value' => '' ) );
check( 'a group action without a group is dropped', null === $r, wp_json_encode( $r ) );

echo "\n$pass passed, $fail failed\n";
