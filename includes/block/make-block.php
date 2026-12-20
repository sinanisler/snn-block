<?php
/**
 * Block Generator CLI for snn-block.
 *
 * Scaffolds a new block folder in includes/block/blocks/<slug>/ from blocks/_template/.
 * Run from the theme root:
 *   php includes/block/make-block.php <slug> [options]
 *
 * Options:
 *   --title="My Block"     Inserter title (default: Title Case of slug)
 *   --tag=div              Default HTML tag (default: div)
 *   --tags=div,section     Comma-separated allowed tags (default: div,section,span)
 *   --icon=block-default   Dashicon name (default: block-default)
 *   --category=design      Inserter category (default: design)
 *   --order=100            Inserter order (default: 100)
 *   --children             Enable inner blocks (supports.children = true, render() returns null)
 *   --loop                 Enable query loop support (supports.loop = true)
 *   --link                 Enable link support (supports.link = true)
 *   --no-hover             Disable hover style support (supports.hover = false)
 *   --front                Include front.js and uses_front() in block.php
 *   --editor-css           Include editor.css
 *   --dry-run              Preview generated files without writing to disk
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$args = array_slice( $argv, 1 );
if ( empty( $args ) || in_array( '--help', $args, true ) || in_array( '-h', $args, true ) ) {
	echo "Usage: php includes/block/make-block.php <slug> [--title=...] [--tag=div] [--tags=div,section,span] [--icon=block-default] [--category=design] [--order=100] [--children] [--loop] [--link] [--no-hover] [--front] [--editor-css] [--dry-run]\n";
	exit( empty( $args ) ? 1 : 0 );
}

$slug = '';
$opts = array(
	'title'      => '',
	'tag'        => 'div',
	'tags'       => 'div,section,span',
	'icon'       => 'block-default',
	'category'   => 'design',
	'order'      => 100,
	'children'   => false,
	'loop'       => false,
	'link'       => false,
	'no-hover'   => false,
	'front'      => false,
	'editor-css' => false,
	'dry-run'    => false,
);

foreach ( $args as $arg ) {
	if ( 0 !== strpos( $arg, '--' ) ) {
		if ( '' === $slug ) {
			$slug = $arg;
		}
		continue;
	}
	$eq = strpos( $arg, '=' );
	if ( false !== $eq ) {
		$k = substr( $arg, 2, $eq - 2 );
		$v = substr( $arg, $eq + 1 );
		if ( array_key_exists( $k, $opts ) ) {
			$opts[ $k ] = 'order' === $k ? (int) $v : $v;
		}
	} else {
		$k = substr( $arg, 2 );
		if ( array_key_exists( $k, $opts ) && is_bool( $opts[ $k ] ) ) {
			$opts[ $k ] = true;
		}
	}
}

if ( ! preg_match( '/^[a-z][a-z0-9-]{0,48}$/', $slug ) ) {
	fwrite( STDERR, "Error: slug must be lowercase kebab-case (a-z, 0-9, -), got '{$slug}'.\n" );
	exit( 1 );
}

$blocks_dir = __DIR__ . '/blocks/';
$tpl_dir    = $blocks_dir . '_template/';
$target_dir = $blocks_dir . $slug . '/';

if ( ! is_dir( $tpl_dir ) ) {
	fwrite( STDERR, "Error: template folder not found at {$tpl_dir}.\n" );
	exit( 1 );
}

if ( file_exists( $target_dir ) && ! $opts['dry-run'] ) {
	fwrite( STDERR, "Error: block folder already exists: {$target_dir}\n" );
	exit( 1 );
}

$class_name = 'SNN_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $slug ) ) ) . '_Block';
$title      = '' !== trim( $opts['title'] ) ? trim( $opts['title'] ) : ucwords( str_replace( '-', ' ', $slug ) );
$block_name = 'snn/' . $slug;
$css_class  = 'wp-block-snn-' . $slug;
$tag        = preg_replace( '/[^a-z0-9]/', '', strtolower( $opts['tag'] ) ) ?: 'div';
$tags_arr   = array_values( array_unique( array_filter( array_map( function ( $t ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( trim( $t ) ) );
}, explode( ',', $opts['tags'] ) ) ) ) );
if ( ! in_array( $tag, $tags_arr, true ) ) {
	array_unshift( $tags_arr, $tag );
}
$tags_php   = "array( '" . implode( "', '", $tags_arr ) . "' )";
$icon       = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $opts['icon'] ) ) ?: 'block-default';
$category   = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $opts['category'] ) ) ?: 'design';
$order      = (int) $opts['order'];
$title_php  = str_replace( "'", "\\'", $title );

// 1. block.php
$block_php = file_get_contents( $tpl_dir . 'block.php' );
$block_php = str_replace(
	array(
		'SNN_Template_Block',
		"'snn/template'",
		"__( 'Template', 'snn' )",
		"const TAGS = array( 'div', 'section', 'span' );",
		"'tag'      => 'div'",
		"'icon'     => 'editor-code'",
		"'category' => 'design'",
		"'order'    => 900",
	),
	array(
		$class_name,
		"'{$block_name}'",
		"__( '{$title_php}', 'snn' )",
		"const TAGS = {$tags_php};",
		"'tag'      => '{$tag}'",
		"'icon'     => '{$icon}'",
		"'category' => '{$category}'",
		"'order'    => {$order}",
	),
	$block_php
);

if ( $opts['children'] ) {
	$block_php = str_replace( "'children' => false", "'children' => true", $block_php );
	$block_php = preg_replace(
		'/\/\*\* The block\x27s own settings, with their defaults\. \*\/[\s\S]*?return esc_html\([^;]+;\s*\}/',
		"/** The block's own settings, with their defaults. */\n\tpublic static function attributes() {\n\t\treturn array();\n\t}\n\n\t/** The block's own settings, cleaned. */\n\tpublic static function clean( \$raw ) {\n\t\treturn array();\n\t}\n\n\t/** Return null so the engine renders inner blocks. */\n\tpublic static function render( array \$a, array \$dyn ) {\n\t\treturn null;\n\t}",
		$block_php
	);
}
if ( $opts['loop'] ) {
	$block_php = str_replace( "'loop'     => false", "'loop'     => true", $block_php );
}
if ( $opts['link'] ) {
	$block_php = str_replace( "'link'     => false", "'link'     => true", $block_php );
}
if ( $opts['no-hover'] ) {
	$block_php = str_replace( "'hover'    => true", "'hover'    => false", $block_php );
}
if ( $opts['front'] ) {
	$block_php = preg_replace(
		'/\}\s*$/',
		"\n\t/** Load front.js when this block is rendered. */\n\tpublic static function uses_front( array \$a ) {\n\t\treturn true;\n\t}\n}\n",
		$block_php
	);
}

// 2. editor.js
$editor_js = file_get_contents( $tpl_dir . 'editor.js' );
$editor_js = str_replace(
	array(
		"'snn/template'",
		"__( 'Template', 'snn' )",
		"__( 'Template text', 'snn' )",
		'TEMPLATE editor script for a new block (generated by make-block.php).',
	),
	array(
		"'{$block_name}'",
		"__( '{$title_php}', 'snn' )",
		"__( '{$title_php} text', 'snn' )",
		"Editor script for {$block_name}.",
	),
	$editor_js
);
if ( $opts['children'] ) {
	$editor_js = str_replace(
		"const { Group, Row, TextField } = snn.controls;",
		"const { InnerBlocks } = wp.blockEditor;\n\tconst { Group } = snn.controls;",
		$editor_js
	);
	$editor_js = preg_replace(
		'/h\(\s*Row,\s*\{ label: __\([^)]+\)[^}]+\},\s*h\( TextField[^)]+\)\s*\),\s*/s',
		'',
		$editor_js
	);
	$editor_js = str_replace( 'function Pane( { a, set, pick, def, base, hovering } ) {', 'function Pane( { a, pick, def, hovering } ) {', $editor_js );
	$editor_js = str_replace( 'const { TagRow, isChanged, ContentRest: Rest } = snn.panel;', 'const { TagRow, ContentRest: Rest } = snn.panel;', $editor_js );
	$editor_js = preg_replace(
		'/function Canvas\( \{ a, tag, rootProps \} \) \{[\s\S]*?\n\t\}/',
		"function Canvas( { tag, rootProps } ) {\n\t\treturn h( tag || '{$tag}', rootProps || {}, h( InnerBlocks ) );\n\t}",
		$editor_js
	);
}

// 3. style.css
$style_css = file_get_contents( $tpl_dir . 'style.css' );
$style_css = str_replace(
	array(
		'wp-block-snn-template',
		'TEMPLATE stylesheet for a new block (copy to blocks/<name>/style.css).',
	),
	array(
		$css_class,
		"Stylesheet for {$block_name}.",
	),
	$style_css
);

$files = array(
	'block.php' => $block_php,
	'editor.js' => $editor_js,
	'style.css' => $style_css,
);

if ( $opts['front'] ) {
	$front_js = file_get_contents( $tpl_dir . 'front.js' );
	$front_js = str_replace(
		array( 'SNN_Template_Block', 'wp-block-snn-template', 'TEMPLATE front-end script (optional).' ),
		array( $class_name, $css_class, "Front-end script for {$block_name}." ),
		$front_js
	);
	$files['front.js'] = $front_js;
}

if ( $opts['editor-css'] ) {
	$editor_css = file_get_contents( $tpl_dir . 'editor.css' );
	$editor_css = str_replace( 'TEMPLATE editor-only stylesheet (optional).', "Editor-only stylesheet for {$block_name}.", $editor_css );
	$files['editor.css'] = $editor_css;
}

if ( $opts['dry-run'] ) {
	echo "[dry-run] Would create {$target_dir}\n";
	foreach ( array_keys( $files ) as $f ) {
		echo "  - {$f}\n";
	}
	exit( 0 );
}

if ( ! mkdir( $target_dir, 0775, true ) ) {
	fwrite( STDERR, "Error: could not create {$target_dir}\n" );
	exit( 1 );
}

foreach ( $files as $name => $content ) {
	file_put_contents( $target_dir . $name, $content );
}

echo "Created {$block_name} ({$class_name}) in includes/block/blocks/{$slug}/:\n";
foreach ( array_keys( $files ) as $f ) {
	echo "  - {$f}\n";
}
echo "Next:\n";
echo "  1. Test contract: SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/block-contract-test.php --block={$block_name}\n";
echo "  2. Update i18n:   php languages/make-js-translations.php\n";
