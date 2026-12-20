<?php
/**
 * End-to-end test for make-block.php (100+ Block Generator).
 *
 * Generates temporary test blocks (leaf + container with front.js & editor.css),
 * runs block-contract-test.php on each in a fresh PHP process, verifies translation
 * discovery and front-end asset registration, and cleans up the temp folders.
 *
 * Run from the theme folder:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/block-generator-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$theme_dir = dirname( __DIR__, 3 );
$wp_load   = getenv( 'SNN_WP_LOAD' ) ?: '/srv/projects/snn-block/wp-load.php';
$blocks    = array( 'contract-probe', 'contract-probe-box' );

$cleanup = function () use ( $theme_dir, $blocks ) {
	foreach ( $blocks as $slug ) {
		$dir = $theme_dir . '/includes/block/blocks/' . $slug;
		if ( is_dir( $dir ) ) {
			exec( 'rm -rf ' . escapeshellarg( $dir ) );
		}
	}
};
register_shutdown_function( $cleanup );
$cleanup();

$pass = 0;
$fail = 0;
function bg_check( $label, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo 'PASS ' . $label . "\n";
	} else {
		++$fail;
		echo 'FAIL ' . $label . ( '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
	}
}

// 1. Dry-run test.
$cmd_dry = sprintf( 'cd %s && php includes/block/make-block.php contract-probe --dry-run 2>&1', escapeshellarg( $theme_dir ) );
exec( $cmd_dry, $out_dry, $rc_dry );
bg_check( 'make-block.php --dry-run exits 0 without writing', 0 === $rc_dry && ! is_dir( $theme_dir . '/includes/block/blocks/contract-probe' ) );

// 2. Generate leaf block.
$cmd1 = sprintf( 'cd %s && php includes/block/make-block.php contract-probe --title="Contract Probe" --tag=div --tags=div,section --category=text --order=950 2>&1', escapeshellarg( $theme_dir ) );
exec( $cmd1, $out1, $rc1 );
bg_check( 'make-block.php generates leaf block contract-probe', 0 === $rc1 && file_exists( $theme_dir . '/includes/block/blocks/contract-probe/block.php' ) );

// 3. Generate container block with --children --front --editor-css.
$cmd2 = sprintf( 'cd %s && php includes/block/make-block.php contract-probe-box --title="Contract Probe Box" --children --front --editor-css 2>&1', escapeshellarg( $theme_dir ) );
exec( $cmd2, $out2, $rc2 );
bg_check( 'make-block.php generates container block with front.js and editor.css', 0 === $rc2 && file_exists( $theme_dir . '/includes/block/blocks/contract-probe-box/front.js' ) && file_exists( $theme_dir . '/includes/block/blocks/contract-probe-box/editor.css' ) );

// 4. Duplicate guard.
exec( $cmd1, $out_dup, $rc_dup );
bg_check( 'make-block.php refuses to overwrite existing block', 0 !== $rc_dup );

// 5. Run block-contract-test.php on both generated blocks in fresh WP processes.
foreach ( $blocks as $slug ) {
	$out_c = array();
	$cmd_c = sprintf(
		'cd %s && SNN_WP_LOAD=%s php includes/block/tests/block-contract-test.php --block=snn/%s 2>&1',
		escapeshellarg( $theme_dir ),
		escapeshellarg( $wp_load ),
		$slug
	);
	exec( $cmd_c, $out_c, $rc_c );
	bg_check( "block-contract-test.php passes for generated snn/{$slug}", 0 === $rc_c, implode( ' | ', array_slice( $out_c, -3 ) ) );
}

// 6. Verify i18n script discovery (glob in make-js-translations.php pattern).
$glob_files = glob( $theme_dir . '/includes/block/blocks/*/editor.js' );
$found_probe = false;
foreach ( $glob_files as $gf ) {
	if ( false !== strpos( $gf, '/contract-probe/editor.js' ) ) {
		$found_probe = true;
	}
}
bg_check( 'i18n glob discovers generated editor.js', $found_probe );

// 7. Verify front.js syntax with node --check and --children editor.js has no leftover Row/TextField.
exec( 'node --check ' . escapeshellarg( $theme_dir . '/includes/block/blocks/contract-probe-box/front.js' ) . ' 2>&1', $out_f, $rc_f );
bg_check( 'generated front.js passes node --check', 0 === $rc_f );
$box_js = file_get_contents( $theme_dir . '/includes/block/blocks/contract-probe-box/editor.js' );
bg_check( 'generated --children editor.js strips exampleText Row cleanly', false === strpos( $box_js, 'exampleText' ) && false === strpos( $box_js, 'isChanged(' ) && false !== strpos( $box_js, 'InnerBlocks' ) );

$cleanup();
echo "\n" . $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );
