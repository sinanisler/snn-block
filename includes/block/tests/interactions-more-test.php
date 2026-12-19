<?php
/**
 * Test of the newer interaction triggers and actions (Dec 2026): focus, blur, double click, leaves the viewport, page
 * scrolled to, mouse leaves the window, form events; set / remove / toggle attribute, browser storage, move focus, and
 * the "Only if" storage check. The browser side is tested by .build/shots/interactions-more-test.js.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/interactions-more-test.php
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
	$out = SNN_Block_Tools::sanitize_interactions( array( $item + array( 'target' => 'self' ) ) );
	return $out[0] ?? null;
};

foreach ( array( 'dblclick', 'focus', 'blur', 'leaveView', 'scroll', 'mouseleaveWindow', 'formSubmit', 'formChange', 'formInput' ) as $trigger ) {
	$r = $one( array( 'trigger' => $trigger, 'action' => 'hide' ) );
	check( "trigger $trigger is kept", $r && $trigger === $r['trigger'], wp_json_encode( $r ) );
}
foreach ( array( 'toggle', 'focusElement' ) as $action ) {
	$r = $one( array( 'trigger' => 'click', 'action' => $action ) );
	check( "action $action is kept", $r && $action === $r['action'], wp_json_encode( $r ) );
}

$r = $one( array( 'trigger' => 'scroll', 'action' => 'addClass', 'value' => 'is-stuck' ) );
check( 'scroll: 300px and down by default', $r && '300px' === $r['offset'] && 'down' === $r['dir'], wp_json_encode( $r ) );
foreach ( array( '50%', '100vh', '800', '0' ) as $at ) {
	$r = $one( array( 'trigger' => 'scroll', 'action' => 'hide', 'offset' => $at ) );
	check( "scroll point $at kept", $r && $at === $r['offset'], wp_json_encode( $r ) );
}
$r = $one( array( 'trigger' => 'scroll', 'action' => 'hide', 'offset' => 'calc(1px)', 'dir' => 'up', 'repeat' => 1 ) );
check( 'scroll: a broken point falls back, up and repeat kept', $r && '300px' === $r['offset'] && 'up' === $r['dir'] && true === $r['repeat'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'hide', 'repeat' => 1 ) );
check( 'repeat only on view and scroll triggers', $r && ! isset( $r['repeat'] ), wp_json_encode( $r ) );

$r = $one( array( 'trigger' => 'click', 'action' => 'setAttribute', 'attr' => 'Aria-Expanded', 'value' => 'true' ) );
check( 'set attribute: name lower case, value kept', $r && 'aria-expanded' === $r['attr'] && 'true' === $r['value'], wp_json_encode( $r ) );
foreach ( array( 'onclick', 'onmouseover', 'style', 'srcdoc', 'formaction', '1abc', '' ) as $bad ) {
	$r = $one( array( 'trigger' => 'click', 'action' => 'setAttribute', 'attr' => $bad, 'value' => 'x' ) );
	check( "attribute '$bad' refused", null === $r, wp_json_encode( $r ) );
}
$r = $one( array( 'trigger' => 'click', 'action' => 'setAttribute', 'attr' => 'href', 'value' => 'javascript:alert(1)' ) );
check( 'href javascript: refused', null === $r, wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'setAttribute', 'attr' => 'href', 'value' => 'https://example.com/a' ) );
check( 'href https kept', $r && 'https://example.com/a' === $r['value'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'setAttribute', 'attr' => 'title', 'value' => '<b>x</b>' ) );
check( 'attribute value is plain text', $r && 'x' === $r['value'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'blur', 'action' => 'toggleAttribute', 'attr' => 'open' ) );
check( 'toggle attribute', $r && 'open' === $r['attr'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'blur', 'action' => 'removeAttribute', 'attr' => 'hidden' ) );
check( 'remove attribute', $r && 'hidden' === $r['attr'], wp_json_encode( $r ) );

$r = $one( array( 'trigger' => 'click', 'action' => 'storageSet', 'key' => 'popup-seen', 'value' => '1', 'store' => 'session' ) );
check( 'storage save: session, key, value', $r && 'session' === $r['store'] && 'popup-seen' === $r['key'] && '1' === $r['value'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'storageIncrement', 'key' => 'visits', 'store' => 'weird' ) );
check( 'storage count up: local by default', $r && 'local' === $r['store'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'click', 'action' => 'storageRemove', 'key' => 'bad key!' ) );
check( 'storage key with spaces refused', null === $r, wp_json_encode( $r ) );

$r = $one( array( 'trigger' => 'pageLoad', 'action' => 'show', 'if' => array( 'key' => 'popup-seen', 'compare' => 'missing' ) ) );
check( 'only if: missing kept, no value', $r && 'missing' === $r['if']['compare'] && ! isset( $r['if']['value'] ), wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'pageLoad', 'action' => 'show', 'if' => array( 'key' => 'visits', 'compare' => '>', 'value' => '3', 'store' => 'session' ) ) );
check( 'only if: more than 3 in session', $r && '>' === $r['if']['compare'] && '3' === $r['if']['value'] && 'session' === $r['if']['store'], wp_json_encode( $r ) );
$r = $one( array( 'trigger' => 'pageLoad', 'action' => 'show', 'if' => array( 'key' => '', 'compare' => 'exists' ) ) );
check( 'only if without a key is dropped (the interaction stays)', $r && ! isset( $r['if'] ), wp_json_encode( $r ) );

$data = SNN_Block_Tools::editor_data();
check( 'editor data: 15 triggers', 15 === count( $data['triggers'] ) );
check( 'editor data: storage checks', 6 === count( $data['storageChecks'] ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
