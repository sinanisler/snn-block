<?php
/**
 * The AI / MCP abilities write the SNN global styles (snn_global_styles, snn_global_css), never core's wp_global_styles
 * post, the Font Library or the Additional CSS. Run:
 * SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/global-styles-abilities-test.php
 * Needs network access to Google Fonts for the "google" install.
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_gsa_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}
function snn_gsa_run( $name, $input = array() ) {
	$ability = wp_get_ability( $name );
	return $ability ? $ability->execute( $input ) : new WP_Error( 'missing', $name . ' is not registered' );
}
function snn_gsa_core_counts() {
	$n = array();
	foreach ( array( 'wp_global_styles', 'wp_font_family', 'wp_font_face' ) as $type ) {
		$posts = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'posts_per_page' => -1 ) );
		$n[ $type ] = count( $posts ) . ':' . md5( implode( '|', wp_list_pluck( $posts, 'post_content' ) ) );
	}
	$n['custom_css'] = md5( (string) wp_get_custom_css() );
	return $n;
}

$history       = SNN_Design_History::newest();
$backup_styles = get_option( SNN_Global_Styles::OPTION );
$backup_editor = get_option( SNN_Block_Editor_Settings::OPTION );
$backup_css    = get_option( SNN_Custom_CSS::OPTION );
$core_before   = snn_gsa_core_counts();
$files         = array();

try {
	wp_set_current_user( 1 );

	// get-global-styles: the theme's own values.
	$got = snn_gsa_run( 'snn/get-global-styles' );
	snn_gsa_check( ! is_wp_error( $got ) && isset( $got['values']['colors'], $got['values']['variables'], $got['values']['blocks'] ), 'get returns the SNN values (colors, variables, blocks)' );
	snn_gsa_check( ! isset( $got['settings'] ) && ! isset( $got['styles'] ), 'get has no theme.json settings/styles' );
	snn_gsa_check( isset( $got['fields']['site'] ) && isset( $got['limits']['fonts'] ), 'get lists the block-default fields and the limits' );

	// update: colours, variables, headings, a block default.
	$colors   = $got['values']['colors'];
	$colors[] = array( 'slug' => 'ability-ink', 'color' => '#06060A' );
	$vars     = $got['values']['variables'];
	$vars[]   = array( 'name' => 'ability-space', 'value' => '1.5rem', 'category' => 'Ability test' );
	$vars[]   = array( 'name' => 'ability-fluid', 'category' => 'Ability test', 'fluid' => array( 'min' => 24, 'max' => 40, 'minVp' => 390, 'maxVp' => 1440 ) );
	$res = snn_gsa_run( 'snn/update-global-styles', array(
		'colors'     => $colors,
		'variables'  => $vars,
		'typography' => array( 'headings' => array( 'h1' => '3.5rem' ) ),
		'blocks'     => array( 'site' => array( 'base_size' => '17px' ) ),
	) );
	$v = SNN_Global_Styles::get_values();
	snn_gsa_check( ! is_wp_error( $res ) && true === $res['updated'], 'update answers updated' );
	snn_gsa_check( in_array( 'ability-ink', array_column( $v['colors'], 'slug' ), true ), 'the new color is in the option' );
	snn_gsa_check( '1.5rem' === ( $v['sizes']['ability-space'] ?? '' ), 'the new variable is in the option' );
	snn_gsa_check( 0 === strpos( $v['sizes']['ability-fluid'] ?? '', 'clamp(' ), 'a fluid variable becomes a clamp' );
	snn_gsa_check( in_array( 'Ability test', $v['categories'], true ), 'its category is added' );
	snn_gsa_check( '3.5rem' === $v['typography']['headings']['h1'] && $got['values']['typography']['headings']['h2'] === $v['typography']['headings']['h2'], 'h1 changes, h2 is kept (merge)' );
	snn_gsa_check( ! isset( $v['fluid']['typography.headings.h1'] ), 'a heading sent as a plain size stops being fluid' );
	snn_gsa_check( ( isset( $got['values']['fluid']['typography.headings.h2'] ) ) === isset( $v['fluid']['typography.headings.h2'] ), 'other headings keep their fluid setting' );
	snn_gsa_run( 'snn/update-global-styles', array( 'fluid' => array( 'typography.headings.h1' => array( 'min' => 30, 'max' => 60, 'minVp' => 390, 'maxVp' => 1440 ) ), 'typography' => array( 'headings' => array( 'h1' => '1rem' ) ) ) );
	snn_gsa_check( 0 === strpos( SNN_Global_Styles::get_values()['typography']['headings']['h1'], 'clamp(30px' ), 'a heading sent with fluid settings becomes a clamp' );
	snn_gsa_check( '17px' === $v['blocks']['site']['base_size'], 'a block default is stored' );
	$css = SNN_Global_Styles::site_css( $v );
	snn_gsa_check( false !== strpos( $css, '--ability-ink:#06060a' ) && false !== strpos( $css, 'html{font-size:17px}' ), 'the site stylesheet prints them' );

	// Invalid values and unknown keys are refused, and nothing changes.
	$before = SNN_Global_Styles::get_values();
	$bad    = array(
		'an invalid heading size'    => array( 'typography' => array( 'headings' => array( 'h1' => 'red;}body{' ) ) ),
		'an invalid color'           => array( 'colors' => array( array( 'slug' => 'x', 'color' => 'nonsense' ) ) ),
		'an invalid single color'    => array( 'set_colors' => array( array( 'slug' => 'x', 'color' => 'nonsense' ) ) ),
		'an unknown key'             => array( 'colours' => array() ),
		'an unknown block setting'   => array( 'blocks' => array( 'site' => array( 'nonsense' => '1px' ) ) ),
		'removing an unknown color'  => array( 'remove_colors' => array( 'not-there' ) ),
	);
	foreach ( $bad as $what => $input ) {
		$res = snn_gsa_run( 'snn/update-global-styles', $input );
		snn_gsa_check( is_wp_error( $res ) && SNN_Global_Styles::get_values() === $before, $what . ' is refused and nothing changes' );
	}
	$res = snn_gsa_run( 'snn/update-global-styles', array( 'set_colors' => array( array( 'slug' => 'ability-one', 'color' => '#123456' ) ), 'set_variables' => array( array( 'name' => 'ability-space', 'value' => '2rem' ) ) ) );
	$now = SNN_Global_Styles::get_values();
	snn_gsa_check( ! is_wp_error( $res ) && count( $now['colors'] ) === count( $before['colors'] ) + 1 && '2rem' === $now['sizes']['ability-space'], 'set_colors and set_variables change only what they name' );
	snn_gsa_run( 'snn/update-global-styles', array( 'remove_colors' => array( 'ability-one' ) ) );
	snn_gsa_check( count( SNN_Global_Styles::get_values()['colors'] ) === count( $before['colors'] ), 'remove_colors removes one' );

	// The old theme.json shape is refused, not silently ignored.
	$legacy = snn_gsa_run( 'snn/update-global-styles', array( 'settings' => array( 'color' => array( 'palette' => array() ) ) ) );
	snn_gsa_check( is_wp_error( $legacy ) && 'snn_theme_json_shape' === $legacy->get_error_code(), 'theme.json "settings" is refused with a clear error' );

	// global_css goes to snn_global_css (cleaned), not to the Additional CSS.
	$res = snn_gsa_run( 'snn/update-global-styles', array( 'global_css' => '.ability-test{color:var(--ability-ink)}</style><script>' ) );
	$g   = (string) get_option( SNN_Custom_CSS::OPTION );
	snn_gsa_check( true === $res['global_css'] && false !== strpos( $g, '.ability-test' ), 'global_css is stored in snn_global_css' );
	snn_gsa_check( false === stripos( $g, '</style' ) && false === stripos( $g, '<script' ), 'global_css is cleaned' );
	snn_gsa_check( $g === snn_gsa_run( 'snn/get-global-styles' )['global_css'], 'get returns the global CSS' );

	// install-font from files (base64): WOFF2 normal + TTF italic in one family.
	$woff2 = 'wOF2' . str_repeat( "\0", 60 );
	$ttf   = "\x00\x01\x00\x00" . str_repeat( "\0", 60 );
	$res   = snn_gsa_run( 'snn/install-font', array(
		'family' => 'Ability Test Sans',
		'source' => 'files',
		'files'  => array(
			array( 'base64' => base64_encode( $woff2 ), 'weight' => '400', 'style' => 'normal' ),
			array( 'base64' => base64_encode( $ttf ), 'weight' => '400', 'style' => 'italic' ),
		),
	) );
	snn_gsa_check( ! is_wp_error( $res ) && 'ability-test-sans' === $res['slug'] && 2 === count( $res['faces'] ), 'files install: 2 faces' );
	snn_gsa_check( 'var(--font-ability-test-sans)' === ( $res['variable'] ?? '' ), 'files install returns the variable' );
	$font = null;
	foreach ( SNN_Global_Styles::get_values()['fonts'] as $f ) {
		if ( 'ability-test-sans' === $f['slug'] ) {
			$font = $f;
		}
	}
	snn_gsa_check( null !== $font, 'the font is in snn_global_styles' );
	$styles = $font ? array_column( $font['faces'], 'format', 'style' ) : array();
	snn_gsa_check( 'woff2' === ( $styles['normal'] ?? '' ) && 'truetype' === ( $styles['italic'] ?? '' ), 'italic is kept, each face has its format' );
	$files = $font ? array_column( $font['faces'], 'src' ) : array();
	$dir   = wp_get_font_dir();
	$exist = array_filter( $files, function ( $u ) use ( $dir ) {
		return file_exists( trailingslashit( $dir['path'] ) . substr( $u, strlen( trailingslashit( $dir['url'] ) ) ) );
	} );
	snn_gsa_check( 2 === count( $exist ), 'both files are in the font directory' );
	$fcss = SNN_Global_Styles::font_faces_css( SNN_Global_Styles::get_values() );
	snn_gsa_check( false !== strpos( $fcss, 'font-style:italic' ) && false !== strpos( $fcss, 'format("truetype")' ), '@font-face prints italic and the real format' );

	// A second install of the same family merges (a 700 is added, the 400s stay).
	$res = snn_gsa_run( 'snn/install-font', array( 'family' => 'Ability Test Sans', 'source' => 'files', 'files' => array( array( 'base64' => base64_encode( $woff2 ), 'weight' => '700' ) ) ) );
	snn_gsa_check( ! is_wp_error( $res ) && 3 === count( $res['faces'] ), 'installing again adds faces (3)' );
	foreach ( $res['faces'] ?? array() as $f ) {
		$files[] = $f['url'];
	}

	// A bad file is refused and nothing is left behind.
	$bad = snn_gsa_run( 'snn/install-font', array( 'family' => 'Ability Bad', 'source' => 'files', 'files' => array( array( 'base64' => base64_encode( 'not a font' ) ) ) ) );
	snn_gsa_check( is_wp_error( $bad ) && ! in_array( 'ability-bad', array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ), true ), 'a file that is not a font is refused' );

	// install-font from Google, with italics.
	$res = snn_gsa_run( 'snn/install-font', array( 'family' => 'Syne', 'weights' => array( '700' ), 'styles' => array( 'normal' ), 'subsets' => array( 'latin' ) ) );
	snn_gsa_check( ! is_wp_error( $res ) && count( $res['faces'] ) >= 1, 'google install: Syne 700' );
	$res2 = snn_gsa_run( 'snn/install-font', array( 'family' => 'Lora', 'weights' => array( '400' ), 'styles' => array( 'normal', 'italic' ), 'subsets' => array( 'latin' ) ) );
	$st   = is_wp_error( $res2 ) ? array() : array_unique( array_column( $res2['faces'], 'style' ) );
	snn_gsa_check( in_array( 'italic', $st, true ) && in_array( 'normal', $st, true ), 'google install: Lora normal + italic' );
	foreach ( array( $res, $res2 ) as $r ) {
		if ( ! is_wp_error( $r ) ) {
			foreach ( $r['faces'] as $f ) {
				$files[] = $f['url'];
			}
		}
	}
	snn_gsa_check( isset( SNN_Block_Editor_Assets::font_weights()->syne ), 'the editor font menus see the new font' );

	// The old helper names (used by the VPS mu-plugin) write the option too.
	$r = snn_font_install( 'Ability Helper', array( array( 'bytes' => $woff2, 'weight' => '500', 'style' => 'normal', 'label' => 'latin' ) ) );
	snn_gsa_check( ! is_wp_error( $r ) && 'ability-helper' === $r['slug'], 'snn_font_install() writes the option' );
	foreach ( $r['faces'] ?? array() as $f ) {
		$files[] = $f['url'];
	}

	// remove_fonts uninstalls and deletes the files.
	$res  = snn_gsa_run( 'snn/update-global-styles', array( 'remove_fonts' => array( 'ability-test-sans', 'ability-helper', 'syne', 'lora' ) ) );
	$left = array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' );
	snn_gsa_check( ! is_wp_error( $res ) && ! array_intersect( $left, array( 'ability-test-sans', 'ability-helper', 'syne', 'lora' ) ), 'remove_fonts uninstalls them' );
	$still = array_filter( array_unique( $files ), function ( $u ) use ( $dir ) {
		return file_exists( trailingslashit( $dir['path'] ) . substr( $u, strlen( trailingslashit( $dir['url'] ) ) ) );
	} );
	snn_gsa_check( (bool) $still, 'their files stay while a version of the design history names them' );

	// Nothing reached core's style system.
	snn_gsa_check( snn_gsa_core_counts() === $core_before, 'wp_global_styles, the Font Library and Additional CSS are untouched' );
} finally {
	foreach ( array( 'ability-test-sans', 'ability-helper', 'syne', 'lora' ) as $slug ) {
		if ( in_array( $slug, array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ), true ) ) {
			SNN_Global_Styles::remove_font( $slug );
		}
	}
	update_option( SNN_Global_Styles::OPTION, $backup_styles );
	false === $backup_editor ? delete_option( SNN_Block_Editor_Settings::OPTION ) : update_option( SNN_Block_Editor_Settings::OPTION, $backup_editor );
	false === $backup_css ? delete_option( SNN_Custom_CSS::OPTION ) : update_option( SNN_Custom_CSS::OPTION, $backup_css );
	SNN_Design_History::forget_after( $history );
	$still = array_filter( array_unique( $files ), function ( $u ) {
		$d = wp_get_font_dir();
		return file_exists( trailingslashit( $d['path'] ) . substr( $u, strlen( trailingslashit( $d['url'] ) ) ) );
	} );
	snn_gsa_check( ! $still, 'and go with the last version that names them' );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
