<?php
/**
 * Link and button states in Global styles, variable font weights and the toggle state of an interaction. Saves nothing.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/global-element-states-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_ges_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$empty = SNN_Global_Styles::sanitize( array() );
$css   = SNN_Global_Styles::site_css( $empty );
snn_ges_check( ! preg_match( '/:hover|:focus|:active|outline|text-decoration/', $css ), 'nothing set: no state rule' );

$v = SNN_Global_Styles::sanitize( array( 'blocks' => array(
	'link'       => array( 'color_text' => 'black', 'underline' => 'none', 'hover_underline' => 'underline', 'hover_color_text' => 'white', 'focus_color' => 'black' ),
	'snn/button' => array( 'color_background' => 'black', 'hover_color_background' => 'white', 'focus_width' => '3px', 'active_color_text' => 'nope' ),
) ) );
$css = SNN_Global_Styles::site_css( $v );
snn_ges_check( false !== strpos( $css, ':where(a){color:var(--black);text-decoration:none}' ), 'link: base rule' );
snn_ges_check( false !== strpos( $css, ':where(a:hover){color:var(--white);text-decoration:underline}' ), 'link: hover rule' );
snn_ges_check( false !== strpos( $css, ':where(a:focus-visible){outline-style:solid;outline-width:2px;outline-color:var(--black)}' ), 'link: a focus ring with a color only is 2px' );
snn_ges_check( false !== strpos( $css, ':where(.wp-block-snn-button:focus-visible){outline-style:solid;outline-width:2px;outline-width:3px}' ), 'button: focus ring width' );
snn_ges_check( strpos( $css, ':where(a:hover)' ) < strpos( $css, ':where(.wp-block-snn-button){' ) && strpos( $css, ':where(.wp-block-snn-button){' ) < strpos( $css, ':where(.wp-block-snn-button:hover)' ), 'order: link states, button, button states' );
snn_ges_check( '' === ( $v['blocks']['snn/button']['active_color_text'] ?? '' ) && false === strpos( $css, ':active' ), 'an unknown color is dropped' );
$bad = SNN_Global_Styles::sanitize( array( 'blocks' => array( 'link' => array( 'underline' => 'blink;}' ) ) ) );
snn_ges_check( '' === ( $bad['blocks']['link']['underline'] ?? '' ), 'an unknown underline is dropped' );

snn_ges_check( 1 === preg_match( SNN_Global_Styles::WEIGHT_RE, '100 900' ) && ! preg_match( SNN_Global_Styles::WEIGHT_RE, '100 900;' ), 'weights: a range is valid, anything after it is not' );

$row = array( 'trigger' => 'click', 'action' => 'toggleClass', 'target' => 'menu', 'value' => 'is-open' );
snn_ges_check( 'expanded' === ( SNN_Block_Tools::sanitize_interactions( array( $row + array( 'state' => 'expanded' ) ) )[0]['state'] ?? '' ), 'interaction: the state is kept' );
snn_ges_check( ! isset( SNN_Block_Tools::sanitize_interactions( array( $row + array( 'state' => 'x' ) ) )[0]['state'] ), 'interaction: an unknown state is dropped' );

$icon = '<!-- wp:snn/icon {"linkAriaLabel":"Verified"} /-->';
snn_ges_check( false !== strpos( do_blocks( $icon ), 'role="img"' ) && false !== strpos( do_blocks( $icon ), 'aria-label="Verified"' ), 'icon: a label without a link names it as an image' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
