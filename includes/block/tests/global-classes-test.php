<?php
/**
 * Test of the global classes (features/global-classes.php): the store is cleaned (names, ids, categories, styles), a
 * class's CSS writes only what it sets (no table defaults), views write only their changes, states and custom CSS are
 * scoped to the class, a block prints its classes' names and their rules once, and on a block with classes the values it
 * only has from its defaults are weak (:where), so the class can change them while the block's own values still win.
 *
 * Also writes global-classes-cases.json: random class levels with the declarations PHP writes, for the editor's copy
 * (global-classes.js declarationsOf()); run node includes/block/tests/global-classes-parity.js with that file.
 *
 * Run from the command line, with WordPress at SNN_WP_LOAD (the path to wp-load.php):
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/block/tests/global-classes-test.php
 *
 * The store is put back as it was. Exit code 0 when every check passes, 1 otherwise.
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function gc_check( $label, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
	} else {
		++$fail;
		echo "FAIL: $label" . ( $detail ? "\n      $detail" : '' ) . "\n";
	}
}

$saved = get_option( SNN_Global_Classes::OPTION, null );
wp_set_current_user( 1 ); // save() goes through guard(): only a user who may edit the global styles writes the store.

/* Names and cleaning ---------------------------------------------------- */

gc_check( 'a plain name is kept', 'card' === SNN_Global_Classes::clean_name( 'card' ) );
gc_check( 'a leading dot is dropped', 'card' === SNN_Global_Classes::clean_name( '.card' ) );
gc_check( 'a name may not start with a digit', '' === SNN_Global_Classes::clean_name( '2col' ) );
gc_check( 'snn- is reserved', '' === SNN_Global_Classes::clean_name( 'snn-card' ) );
gc_check( 'wp- is reserved', '' === SNN_Global_Classes::clean_name( 'WP-block' ) );
gc_check( 'no spaces or markup', '' === SNN_Global_Classes::clean_name( 'a b' ) && '' === SNN_Global_Classes::clean_name( 'a<b' ) );

$clean = SNN_Global_Classes::clean(
	array(
		'categories' => array( array( 'id' => 'cat001', 'name' => 'Cards' ), array( 'id' => 'cat001', 'name' => 'Again' ), array( 'id' => 'x', 'name' => 'Bad id' ) ),
		'classes'    => array(
			array( 'id' => 'card01', 'name' => 'card', 'category' => 'cat001', 'locked' => 'true', 'style' => array( 'base' => array( 'gap' => '10', 'nope' => 'x' ), 'css' => '%root%{color:red}</style><script>' ) ),
			array( 'id' => 'card02', 'name' => 'Card' ),
			array( 'id' => 'card01', 'name' => 'other', 'category' => 'missing' ),
			array( 'name' => 'snn-x' ),
			'not a class',
		),
	)
);
gc_check( 'one category: the repeat and the bad id are dropped', 1 === count( $clean['categories'] ) );
gc_check( 'two classes: the case-insensitive repeat and the reserved name are dropped', 2 === count( $clean['classes'] ), wp_json_encode( $clean['classes'] ) );
gc_check( 'a repeated id gets a new id', 'card01' !== $clean['classes'][1]['id'] && '' !== SNN_Global_Classes::clean_id( $clean['classes'][1]['id'] ) );
gc_check( 'an unknown category becomes none', '' === $clean['classes'][1]['category'] );
gc_check( 'the lock flag is a boolean', true === $clean['classes'][0]['locked'] );
gc_check( 'unknown style keys are dropped', array( 'gap' => '10' ) === $clean['classes'][0]['style']['base'] );
gc_check( 'custom CSS cannot close the style element', false === stripos( $clean['classes'][0]['style']['css'], '</style' ) );
gc_check(
	'class states are not part of a class',
	array() === SNN_Global_Classes::clean_style( array( 'states' => array( 'class:is-open' => array( 'base' => array( 'gap' => '1' ) ) ) ) )
);
gc_check( 'the attribute keeps good ids once, in order', array( 'card01', 'card02' ) === SNN_Global_Classes::clean_attribute( array( 'card01', 'x', 'card02', 'card01', 5 ) ) );

/* CSS ------------------------------------------------------------------- */

$css = SNN_Global_Classes::css( array( 'id' => 't00001', 'name' => 'tint', 'style' => array( 'base' => array( 'backgroundColor' => '#eee' ) ) ) );
gc_check( 'a class writes only what it sets (no display, no flex defaults)', '.tint{background-color:#eee}' === $css, $css );

$css = SNN_Global_Classes::css( array( 'id' => 't00002', 'name' => 'row', 'style' => array( 'base' => array( 'flexDirection' => 'row', 'gridColumns' => '3' ) ) ) );
gc_check( 'a flex value without a display is written (the block is flex)', false !== strpos( $css, 'flex-direction:row' ) && false === strpos( $css, 'display:' ), $css );
gc_check( 'a grid value without a display is written (the block is grid)', false !== strpos( $css, 'grid-template-columns:' ), $css );

$css = SNN_Global_Classes::css(
	array(
		'id'    => 't00003',
		'name'  => 'box',
		'style' => array(
			'base'   => array( 'display' => 'grid', 'gap' => '24', 'paddingTop' => '32' ),
			'tablet' => array( 'gap' => '24' ),
			'mobile' => array( 'display' => 'block' ),
			'states' => array( 'hover' => array( 'base' => array( 'paddingTop' => '40' ) ) ),
			'css'    => '%root% h2{color:red}',
		),
	)
);
gc_check( 'the base rule', 0 === strpos( $css, '.box{display:grid;gap:24px;padding-top:32px;align-items:normal}' ), $css );
gc_check( 'a view that changes nothing writes nothing', false === strpos( $css, '991px' ), $css );
gc_check( 'a view that sets display block writes it (to undo the grid)', false !== strpos( $css, '@media (max-width:478px){.box{display:block}}' ), $css );
gc_check( 'the hover state is the class with :hover', false !== strpos( $css, '.box:hover{padding-top:40px}' ), $css );
gc_check( 'the custom CSS is scoped to the class', false !== strpos( $css, '.box h2{color:red}' ), $css );

/* Render ----------------------------------------------------------------- */

SNN_Global_Classes::save(
	array(
		'classes' => array(
			array( 'id' => 'rgrid1', 'name' => 'as-grid', 'style' => array( 'base' => array( 'display' => 'grid', 'gap' => '20' ) ) ),
			array( 'id' => 'rtint1', 'name' => 'tint', 'style' => array( 'base' => array( 'backgroundColor' => '#eee' ) ) ),
		),
	)
);

// A render outside a page: the rules come as style elements before the block.
$html = do_blocks( '<!-- wp:snn/section {"globalClasses":["rgrid1","gone00","rtint1"],"paddingTop":"10"} /-->' );
gc_check( 'the names go on the element in order, an unknown id is skipped', (bool) preg_match( '/class="wp-block-snn-section as-grid tint snn-s-/', $html ), $html );
gc_check( 'the class rules come before the block', 0 === strpos( $html, '<style>.as-grid{display:grid;gap:20px;align-items:normal}</style><style>.tint{background-color:#eee}</style>' ), $html );
gc_check( 'the defaults of a block with classes are weak', false !== strpos( $html, ':where(.snn-s-' ) && (bool) preg_match( '/:where\(\.snn-s-[a-f0-9]+\)\{display:flex;flex-direction:column;flex-wrap:nowrap;align-items:center\}/', $html ), $html );
gc_check( 'what the author set stays strong', (bool) preg_match( '/\.snn-s-([a-f0-9]+)\.snn-s-\1\{padding-top:10px\}/', $html ), $html );

$plain = do_blocks( '<!-- wp:snn/section /-->' );
gc_check( 'a block without classes is unchanged (inline defaults outside a page)', false !== strpos( $plain, 'style="display:flex;flex-direction:column;flex-wrap:nowrap;align-items:center"' ), $plain );

// In a page: the class rules are kept once, for the footer, and printed before the blocks' rules.
do_action( 'template_redirect' );
do_blocks( '<!-- wp:snn/div {"globalClasses":["rtint1"]} /--><!-- wp:snn/div {"globalClasses":["rtint1"]} /-->' );
gc_check( 'a class used twice is kept once', array( 'gc-rtint1' ) === array_keys( SNN_Style_Sheet::pending_classes() ) );
ob_start();
SNN_Style_Sheet::print_sheet();
$sheet = ob_get_clean();
gc_check( 'the sheet prints the class rules first', false !== strpos( $sheet, "<style id=\"snn-styles\">\n.tint{" ), $sheet );

/* Parity cases for the editor's copy -------------------------------------- */

$keys   = array( 'display', 'flexDirection', 'flexWrap', 'gap', 'gridColumns', 'paddingTop', 'backgroundColor', 'opacity', 'justifyContent', 'alignItems', 'maxWidth', 'overflow' );
$values = array(
	'display'         => array( 'flex', 'grid', 'block', 'none', 'inline-flex' ),
	'flexDirection'   => array( 'row', 'column', 'row-reverse' ),
	'flexWrap'        => array( 'wrap', 'nowrap' ),
	'gap'             => array( '10', '2rem', 'var(--space-m)' ),
	'gridColumns'     => array( '3', '1fr 2fr' ),
	'paddingTop'      => array( '0', '12', '5%' ),
	'backgroundColor' => array( '#fff', 'var(--brand)' ),
	'opacity'         => array( '50', '100' ),
	'justifyContent'  => array( 'center', 'space-between' ),
	'alignItems'      => array( 'center', 'flex-end' ),
	'maxWidth'        => array( '1200', '80ch' ),
	'overflow'        => array( 'hidden', 'auto' ),
);
mt_srand( 7 );
$cases = array();
for ( $i = 0; $i < 300; $i++ ) {
	$level = array();
	foreach ( $keys as $key ) {
		if ( mt_rand( 0, 3 ) === 0 ) {
			$level[ $key ] = $values[ $key ][ mt_rand( 0, count( $values[ $key ] ) - 1 ) ];
		}
	}
	$cases[] = array(
		'values' => $level,
		'decls'  => SNN_Global_Classes::declarations( $level ),
	);
}
$file = __DIR__ . '/global-classes-cases.json';
file_put_contents(
	$file,
	wp_json_encode(
		array(
			'table'  => SNN_Style_Props::for_editor(),
			'states' => SNN_Style::STATES,
			'cases'  => $cases,
		)
	)
);
gc_check( 'parity cases written', is_file( $file ) );

/* Trash and log -------------------------------------------------------- */

wp_set_current_user( 1 );
$st = fn( $gap ) => array( 'base' => array( 'gap' => $gap ) );
SNN_Global_Classes::save( array( 'classes' => array( array( 'id' => 'tcard1', 'name' => 'tcard', 'style' => $st( '10' ) ) ) ) );
$s1 = SNN_Global_Classes::save( array( 'classes' => array( array( 'id' => 'tcard1', 'name' => 'tcard', 'style' => $st( '10' ) ), array( 'id' => 'tbox01', 'name' => 'tbox' ) ) ) );
$last = end( $s1['log'] );
gc_check( 'log: create', 'created' === $last['action'] && 'tbox' === $last['name'] && '' !== $last['by'], wp_json_encode( $last ) );

$s2 = SNN_Global_Classes::save( array( 'classes' => array( array( 'id' => 'tcard1', 'name' => 'tcard2', 'locked' => true, 'style' => $st( '20' ) ) ), 'trash' => array( array( 'class' => array( 'id' => 'tbox01', 'name' => 'tbox' ), 'deleted' => 5 ) ), 'log' => array( array( 'action' => 'created', 'name' => 'fake' ) ) ) );
$acts = array_column( array_slice( $s2['log'], count( $s1['log'] ) ), 'action' );
gc_check( 'log: rename, lock, styles, trash', array( 'renamed', 'locked', 'styles', 'trashed' ) === $acts, wp_json_encode( $acts ) );
gc_check( 'log: a log sent by the editor is ignored', ! in_array( 'fake', array_column( $s2['log'], 'name' ), true ) );
$styles = array_values( array_filter( $s2['log'], fn( $e ) => 'styles' === $e['action'] ) );
gc_check( 'log: styles names the changed key', 'gap' === end( $styles )['detail'] );
gc_check( 'trash keeps the class', 1 === count( $s2['trash'] ) && 'tbox01' === $s2['trash'][0]['class']['id'] && 5 === $s2['trash'][0]['deleted'] );

$s3 = SNN_Global_Classes::save( array( 'classes' => array_merge( $s2['classes'], array( $s2['trash'][0]['class'] ) ), 'trash' => array(), 'log' => $s2['log'] ) );
gc_check( 'restore keeps the id and logs it', 'tbox01' === $s3['classes'][1]['id'] && 'restored' === end( $s3['log'] )['action'] );

$s4 = SNN_Global_Classes::save( array( 'classes' => array( $s3['classes'][0] ), 'trash' => array( array( 'class' => $s3['classes'][1] ) ), 'log' => $s3['log'] ) );
$s5 = SNN_Global_Classes::save( array( 'classes' => $s4['classes'], 'trash' => array(), 'log' => $s4['log'] ) );
gc_check( 'emptying the trash logs deleted', 'deleted' === end( $s5['log'] )['action'] && 'tbox' === end( $s5['log'] )['name'] );

$s6 = SNN_Global_Classes::save( array( 'classes' => array(), 'log' => $s5['log'] ) );
gc_check( 'deleting without trash logs deleted', 'deleted' === end( $s6['log'] )['action'] && 'tcard2' === end( $s6['log'] )['name'] );

$dupe = SNN_Global_Classes::clean( array( 'classes' => array( array( 'id' => 'same01', 'name' => 'a' ) ), 'trash' => array( array( 'class' => array( 'id' => 'same01', 'name' => 'b' ) ), array( 'class' => array( 'id' => 'okay01', 'name' => 'a' ) ) ) ) );
gc_check( 'trash: a live id is dropped, a live name is allowed', 1 === count( $dupe['trash'] ) && 'okay01' === $dupe['trash'][0]['class']['id'] );
$many = array();
for ( $i = 0; $i < 230; $i++ ) {
	$many[] = array( 'action' => 'created', 'name' => 'n' . $i );
}
gc_check( 'log is capped', SNN_Global_Classes::MAX_LOG === count( SNN_Global_Classes::clean( array( 'log' => $many ) )['log'] ) );
gc_check( 'unknown log actions are dropped', array() === SNN_Global_Classes::clean( array( 'log' => array( array( 'action' => 'hacked' ) ) ) )['log'] );

/* Put the store back ------------------------------------------------------ */
remove_filter( 'pre_update_option_' . SNN_Global_Classes::OPTION, array( 'SNN_Global_Classes', 'guard' ), 10 );
if ( null === $saved ) {
	delete_option( SNN_Global_Classes::OPTION );
} else {
	update_option( SNN_Global_Classes::OPTION, $saved );
}

echo "$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
