<?php
/**
 * Test of the block animations (features/animation.php): the cleaning of tweens and of the Scroll Trigger, the
 * data-snn-anim JSON, and the preset list.
 *
 *   php includes/block/tests/animation-test.php
 *
 * Run with WordPress at SNN_WP_LOAD (the path to wp-load.php). Exit code 0 when every check passes, 1 otherwise.
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;

function anim_check( $ok, $label, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		return;
	}
	++$fail;
	echo 'FAIL ' . $label . ( '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
}

// Tweens.
$t = SNN_Animation::clean_tweens(
	array(
		array(
			'start'    => 0.5,
			'duration' => 2,
			'ease'     => 'elastic.out(1,0.4)',
			'target'   => 'children',
			'split'    => 'words',
			'from'     => array( 'y' => '40', 'color' => '#e3dccf', 'clipPath' => 'circle(0% at 50% 50%)', 'rotation' => 'random(-8,8)', 'x' => '-overflow' ),
			'to'       => array( 'y' => 0, 'counter' => 148 ),
			'mobile'   => array( 'from' => array( 'y' => 20 ) ),
		),
		array( 'from' => array(), 'to' => array() ),
	)
);
anim_check( 1 === count( $t ), 'a tween with nothing to play is dropped', wp_json_encode( $t ) );
anim_check( 40.0 === $t[0]['from']['y'] && '#e3dccf' === $t[0]['from']['color'] && 'circle(0% at 50% 50%)' === $t[0]['from']['clipPath'], 'numbers and texts are kept', wp_json_encode( $t[0]['from'] ) );
anim_check( 'random(-8,8)' === $t[0]['from']['rotation'] && '-overflow' === $t[0]['from']['x'], 'random() and -overflow are kept' );
anim_check( 'elastic.out(1,0.4)' === $t[0]['ease'] && 'children' === $t[0]['target'] && 'words' === $t[0]['split'], 'any ease, target and split are kept' );
anim_check( array( 'from' => array( 'y' => 20.0 ), 'to' => array() ) == $t[0]['mobile'] && ! isset( $t[0]['tablet'] ), 'a screen with values is kept, an empty one is not' );

$bad = SNN_Animation::clean_values( array( 'onComplete' => 'x', 'duration' => 3, 'innerHTML' => 'a', 'width' => 'url(x)', 'height' => '<b>', '9x' => 1, 'top' => true, 'left' => '10px' ) );
anim_check( array( 'left' => '10px' ) === $bad, 'callbacks, options, unsafe texts and bad keys are dropped', wp_json_encode( $bad ) );
$ease = SNN_Animation::clean_tweens( array( array( 'ease' => 'alert(1)', 'target' => '<b>', 'from' => array( 'x' => 1 ) ) ) );
anim_check( 'power2.out' === $ease[0]['ease'] && 'self' === $ease[0]['target'], 'a bad ease or target gives the default', wp_json_encode( $ease[0] ) );

// Scroll Trigger.
$s = SNN_Animation::clean_scroll( array( 'scrub' => '0.5', 'pin' => true, 'trigger' => 'parent', 'end' => '+=overflow', 'devices' => array( 'mobile' => false ) ) );
anim_check( 0.5 === $s['scrub'] && true === $s['pin'] && 'parent' === $s['trigger'] && '+=overflow' === $s['end'], 'scrub as seconds, pin, trigger and overflow end', wp_json_encode( $s ) );
anim_check( false === $s['devices']['mobile'] && true === $s['devices']['desktop'], 'a screen can be turned off' );
anim_check( false === SNN_Animation::clean_scroll( array() )['scrub'] && true === SNN_Animation::clean_scroll( array( 'scrub' => true ) )['scrub'], 'scrub off and on' );

// The attribute.
$json = SNN_Animation::block_attribute( array( 'gsapTweens' => $t, 'gsapScroll' => array( 'pin' => true ) ) );
$spec = json_decode( $json, true );
anim_check( is_array( $spec ) && true === $spec['trigger']['pin'] && 'words' === $spec['tweens'][0]['split'], 'data-snn-anim is the trigger and the tweens as JSON', $json );
anim_check( '' === SNN_Animation::block_attribute( array( 'gsapTweens' => array() ) ), 'no tweens, no attribute' );

// Presets.
$groups = SNN_Animation::options();
$items  = array_merge( ...array_map( fn( $g ) => $g['items'], $groups ) );
anim_check( count( $items ) > 100, 'the presets are listed', (string) count( $items ) );
$empty = array_filter( $items, fn( $i ) => ! $i['patch']['tween']['from'] && ! $i['patch']['tween']['to'] && empty( $i['patch']['tween']['split'] ) );
anim_check( ! $empty, 'every preset writes something', wp_json_encode( array_column( $empty, 'label' ) ) );
$fade = current( array_filter( $items, fn( $i ) => 'Fade In Up' === $i['label'] ) );
anim_check( $fade && 0.0 == $fade['patch']['tween']['from']['opacity'] && 1000.0 == $fade['patch']['tween']['from']['y'], 'Fade In Up writes opacity and y', wp_json_encode( $fade ) );

echo $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );
