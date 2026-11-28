<?php
/**
 * Test of the class states (SNN_Style::clean_states(), state_selector(), all_state_rules()): a class on the block, its
 * parent or an ancestor; kept while empty; bad names dropped; printed after the element states, in their order.
 * Run: php includes/block/tests/class-states-test.php (WordPress at SNN_WP_LOAD).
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

$clean = SNN_Style::clean_states(
	array(
		'class:is-open'   => array( 'on' => 'ancestor', 'label' => 'Open', 'base' => array( 'color' => '#111' ), 'tablet' => array( 'color' => '#222' ) ),
		'hover'           => array( 'base' => array( 'color' => '#333' ) ),
		'class:is-active' => array( 'on' => 'self' ),
		'class:is-y'      => array( 'on' => 'parent', 'base' => array( 'display' => 'none' ) ),
		'class:bad name'  => array( 'base' => array( 'color' => '#000' ) ),
		'class:1x'        => array( 'base' => array( 'color' => '#000' ) ),
		'class:odd-on'    => array( 'on' => 'sideways', 'base' => array( 'color' => '#444' ) ),
	)
);
check( 'element states first, class states in their order', array( 'hover', 'class:is-open', 'class:is-active', 'class:is-y', 'class:odd-on' ) === array_keys( $clean ), wp_json_encode( array_keys( $clean ) ) );
check( 'an empty class state is kept', isset( $clean['class:is-active'] ) );
check( 'label and place kept', 'Open' === $clean['class:is-open']['label'] && 'ancestor' === $clean['class:is-open']['on'] );
check( 'an unknown place is self', 'self' === $clean['class:odd-on']['on'] );

$css = SNN_Style::all_state_rules( array( 'states' => $clean ), array() );
check( 'ancestor selector', false !== strpos( $css, '.is-open .%CLASS%{color:#111}' ), $css );
check( 'ancestor view rule', false !== strpos( $css, '@media (max-width:991px){.is-open .%CLASS%{color:#222}}' ), $css );
check( 'parent selector', false !== strpos( $css, '.is-y>.%CLASS%{display:none}' ), $css );
check( 'self selector', false !== strpos( $css, '.%CLASS%.odd-on{color:#444}' ), $css );
check( 'hover before class states', strpos( $css, ':hover' ) < strpos( $css, '.is-open' ), $css );
check( 'empty class state prints nothing', false === strpos( $css, 'is-active' ), $css );
check( 'state CSS uses the state selector', false !== strpos( SNN_Style::all_state_rules( array( 'states' => SNN_Style::clean_states( array( 'class:x' => array( 'on' => 'ancestor', 'css' => '%root%{top:0}' ) ) ) ), array() ), '.x .%CLASS%{top:0}' ) );

$shown = SNN_Style::all_state_rules( array( 'display' => 'none', 'states' => SNN_Style::clean_states( array( 'class:is-open' => array( 'on' => 'ancestor', 'base' => array( 'display' => 'block' ) ) ) ) ), array() );
check( 'a state turns a hidden block back to block', false !== strpos( $shown, '.is-open .%CLASS%{display:block}' ), $shown );
$hov = SNN_Style::all_state_rules( array( 'display' => 'flex', 'states' => SNN_Style::clean_states( array( 'hover' => array( 'base' => array( 'display' => 'block' ) ) ) ) ), array() );
check( 'hover turns a flex block to block', false !== strpos( $hov, ':hover{display:block}' ), $hov );

echo "\n$pass passed, $fail failed\n";
