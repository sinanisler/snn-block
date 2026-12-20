<?php
/**
 * Automatic per-block contract test for snn-block.
 *
 * Run from the theme folder:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/block-contract-test.php
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/block-contract-test.php --block=snn/button
 *
 * Verifies every registered block (or --block=<name>) against the 100+ block contract:
 *   1. Folder & files: block.php, editor.js, style.css
 *   2. Class & WP registration: extends SNN_Block, skip_inner_blocks=true, core supports off
 *   3. Definition & attributes: valid name/title/tag/category, no reserved keys, clean() defaults & malformed safety
 *   4. Render: render_block() with defaults + snnVersion, no --snn- vars, wp-block-snn-<slug> class
 *   5. Editor JS: node --check, snn.registerBlock('<name>'), included in SNN_Block_Editor_Assets::script_files()
 *   6. Style CSS: selectors wrapped in :where(...) so panel Style settings always win
 *   7. AI Schema: snn_block_schema() auto-discovers the block
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$only = '';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( 0 === strpos( $arg, '--block=' ) ) {
		$only = substr( $arg, 8 );
	}
}

$pass = 0;
$fail = 0;
function bc_check( $label, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo 'PASS ' . $label . "\n";
	} else {
		++$fail;
		echo 'FAIL ' . $label . ( '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
	}
}

$defs         = SNN_Blocks::definitions();
$registry     = WP_Block_Type_Registry::get_instance();
$script_files = SNN_Block_Editor_Assets::script_files();
$schema       = function_exists( 'snn_block_schema' ) ? snn_block_schema() : array();

if ( '' !== $only ) {
	if ( ! isset( $defs[ $only ] ) ) {
		echo "FAIL {$only}: not found in SNN_Blocks::definitions()\n";
		exit( 1 );
	}
	$defs = array( $only => $defs[ $only ] );
}

foreach ( $defs as $name => $def ) {
	$folder    = $def['folder'];
	$class     = $def['class'];
	$dir       = SNN_Blocks::dir() . $folder . '/';
	$css_class = SNN_Blocks::block_class( $name );

	// 1. Folder & files.
	bc_check( "$name: block.php, editor.js, style.css exist", file_exists( $dir . 'block.php' ) && file_exists( $dir . 'editor.js' ) && file_exists( $dir . 'style.css' ) );

	// 2. Class & WP registration.
	bc_check( "$name: class {$class} extends SNN_Block", class_exists( $class ) && is_subclass_of( $class, 'SNN_Block' ) );
	$wp_type = $registry->get_registered( $name );
	bc_check( "$name: registered in WP_Block_Type_Registry", null !== $wp_type );
	bc_check( "$name: skip_inner_blocks=true and core supports off", $wp_type && ! empty( $wp_type->skip_inner_blocks ) && false === ( $wp_type->supports['color'] ?? true ) );

	// 3. Definition & attributes.
	bc_check( "$name: definition name matches snn/{$folder} and tag in tags", $name === 'snn/' . $folder && '' !== $def['title'] && in_array( $def['tag'], $def['tags'], true ) );
	$own      = (array) call_user_func( array( $class, 'attributes' ) );
	$reserved = array_intersect( array_keys( $own ), SNN_Blocks::reserved_keys( $name ) );
	bc_check( "$name: no reserved keys in own attributes", ! $reserved, implode( ',', $reserved ) );

	$cleaned_empty = SNN_Blocks::clean( array(), $name );
	$cleaned_bad   = SNN_Blocks::clean( array( 'tagName' => '<script>alert(1)</script>', 'customAttributes' => array( array( 'name' => 'onclick', 'value' => 'alert(1)' ) ) ), $name );
	bc_check( "$name: clean() handles empty and malformed input safely", is_array( $cleaned_empty ) && $cleaned_bad['tagName'] === $def['tag'] && empty( $cleaned_bad['customAttributes'] ) );

	// 4. Render.
	$html = render_block(
		array(
			'blockName'    => $name,
			'attrs'        => array( SNN_Block_Migrations::KEY => SNN_Block_Migrations::VERSION ),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
	$bare = call_user_func( array( $class, 'bare' ), $cleaned_empty );
	if ( $bare ) {
		bc_check( "$name: bare block renders string", is_string( $html ) );
	} else {
		bc_check( "$name: renders with {$css_class} and no --snn- vars", false !== strpos( $html, $css_class ) && false === strpos( $html, '--snn-' ) );
	}

	// 5. Editor JS.
	$js_path = $dir . 'editor.js';
	$js_src  = file_get_contents( $js_path );
	exec( 'node --check ' . escapeshellarg( $js_path ) . ' 2>&1', $out_node, $rc_node );
	$rel_js         = 'includes/block/blocks/' . $folder . '/editor.js';
	$needs_register = ! empty( $own ) || empty( $def['supports']['children'] );
	$has_register   = false !== strpos( $js_src, "registerBlock( '{$name}'" ) || false !== strpos( $js_src, "registerBlock('{$name}'" );
	bc_check( "$name: editor.js passes node --check and registers block", 0 === $rc_node && ( ! $needs_register || $has_register ) );
	bc_check( "$name: editor.js included in SNN_Block_Editor_Assets::script_files()", in_array( $rel_js, $script_files, true ) );

	// 6. Style CSS (root block rules wrapped in :where()).
	$css_src  = preg_replace( '/\/\*[\s\S]*?\*\//', '', file_get_contents( $dir . 'style.css' ) );
	$css_trim = trim( $css_src );
	$has_bare_root = (bool) preg_match( '/(^|[\r\n}])\s*\.' . preg_quote( $css_class, '/' ) . '\s*\{/', $css_trim );
	$css_ok        = '' === $css_trim || ( ! $has_bare_root && ( false !== strpos( $css_trim, ':where(' ) || false !== strpos( $css_trim, 'inherit' ) ) );
	bc_check( "$name: style.css wraps root selectors in :where()", $css_ok );

	// 7. AI Schema auto-discovery.
	$s_entry = $schema['blocks'][ $name ] ?? null;
	bc_check( "$name: auto-discovered by snn_block_schema()", is_array( $s_entry ) && ! empty( $s_entry['title'] ) && isset( $s_entry['attributes'], $s_entry['markup'], $s_entry['category'], $s_entry['supports'] ) );
}

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );
