<?php
/**
 * Block IDs (engine/ids.php): run with SNN_WP_LOAD set, php includes/block/tests/ids-test.php. Writes nothing.
 */
require getenv( 'SNN_WP_LOAD' );
$pass = 0;
$fail = 0;
$ok   = function ( $t, $v ) use ( &$pass, &$fail ) {
	$v ? $pass++ : $fail++;
	echo ( $v ? 'PASS ' : 'FAIL ' ) . $t . "\n";
};
$ids = function ( $c ) {
	$o = array();
	$w = function ( $bs ) use ( &$w, &$o ) {
		foreach ( $bs as $b ) {
			if ( 0 === strpos( (string) $b['blockName'], 'snn/' ) ) {
				$o[] = $b['attrs']['htmlId'] ?? '';
			}
			$w( $b['innerBlocks'] );
		}
	};
	$w( parse_blocks( $c ) );
	return $o;
};
$src = '<!-- wp:paragraph --><p>core</p><!-- /wp:paragraph --><!-- wp:snn/div {"htmlId":"keep-me"} --><!-- wp:snn/text {"content":"a"} /--><!-- wp:snn/text {"htmlId":"keep-me","content":"copy"} /--><!-- wp:snn/text {"htmlId":"item-{post_id}"} /--><!-- wp:snn/text {"htmlId":"item-{post_id}"} /--><!-- /wp:snn/div -->';
$changed = false;
$out = SNN_Block_Ids::fill( $src, $changed );
$got = $ids( $out );
$ok( 'something was filled', $changed );
$ok( 'an ID that is set is kept', 'keep-me' === $got[0] );
$ok( 'a block without ID gets one', (bool) preg_match( '/^snn-[a-z0-9]{8}$/', $got[1] ) );
$ok( 'a doubled ID: the later block gets a new one', 'keep-me' !== $got[2] && preg_match( '/^snn-[a-z0-9]{8}$/', $got[2] ) );
$ok( 'a dynamic ID is never replaced', 'item-{post_id}' === $got[3] && 'item-{post_id}' === $got[4] );
$ok( 'core blocks and text stay as they were', false !== strpos( $out, '<!-- wp:paragraph --><p>core</p><!-- /wp:paragraph -->' ) );
$again = SNN_Block_Ids::fill( $out, $changed );
$ok( 'a second pass changes nothing', ! $changed && $again === $out );
$plain = '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->';
$ok( 'content with no SNN block is untouched', SNN_Block_Ids::fill( $plain ) === $plain );
$data = SNN_Block_Ids::on_insert( array( 'post_type' => 'page', 'post_content' => wp_slash( '<!-- wp:snn/text {"content":"say \"hi\""} /-->' ) ), array() );
$ok( 'on save: ID added and quotes survive the slashes', 1 === preg_match( '/"htmlId":"snn-[a-z0-9]{8}"/', wp_unslash( $data['post_content'] ) ) && false !== strpos( wp_unslash( $data['post_content'] ), 'say \u0022hi\u0022' ) );
echo "$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
