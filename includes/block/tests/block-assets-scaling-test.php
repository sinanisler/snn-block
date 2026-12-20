<?php
/**
 * Rigorous test suite for 100+ block CSS & JS asset scaling (Phase 1, Item 2):
 *   - Strict per-page front-end style.css & front.js loading (only rendered blocks, conditional front.js,
 *     hidden-by-condition blocks load nothing, nested blocks load only what is rendered)
 *   - Front-end style.css disk path registration (for wp_maybe_inline_styles) & deferred front.js
 *   - Editor CSS bundling into a single cached file (snn-editor-css) + reuse on second enqueue
 *   - Editor translations disk caching per locale (de_DE)
 *   - Deduplicated window.snn.data.definitions + 100% JS/PHP attribute hydration parity via snn.js
 *   - 100-block payload & asset scaling benchmark
 *
 * Run:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/block-assets-scaling-test.php
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;

function asset_check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo 'PASS ' . $name . "\n";
	} else {
		++$fail;
		echo 'FAIL ' . $name . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
	}
}

/** Clears enqueued block style/script queues between isolated render checks (keeps registrations). */
function reset_block_queues() {
	$styles  = wp_styles();
	$scripts = wp_scripts();
	foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
		$sh = SNN_Blocks::handle( $folder );
		$jh = SNN_Blocks::handle( $folder, true );
		wp_dequeue_style( $sh );
		wp_dequeue_script( $jh );
		$styles->done   = array_values( array_diff( $styles->done, array( $sh ) ) );
		$scripts->done  = array_values( array_diff( $scripts->done, array( $jh ) ) );
	}
}

function enqueued_block_styles() {
	$out = array();
	foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
		$h = SNN_Blocks::handle( $folder );
		if ( wp_style_is( $h, 'enqueued' ) ) {
			$out[] = $h;
		}
	}
	sort( $out );
	return $out;
}

function enqueued_block_scripts() {
	$out = array();
	foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
		$h = SNN_Blocks::handle( $folder, true );
		if ( wp_script_is( $h, 'enqueued' ) ) {
			$out[] = $h;
		}
	}
	sort( $out );
	return $out;
}

/* ------------------------------------------------------------------
 * 1. Front-end registration: path for inlining & defer for front.js
 * ---------------------------------------------------------------- */
$styles_obj  = wp_styles();
$scripts_obj = wp_scripts();
foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
	$css = SNN_Blocks::file( $folder, 'style.css' );
	if ( '' !== $css ) {
		$h    = SNN_Blocks::handle( $folder );
		$path = $styles_obj->get_data( $h, 'path' );
		asset_check( "front style $h registers disk path for inlining", is_string( $path ) && is_file( $path ), (string) $path );
	}
	$js = SNN_Blocks::file( $folder, 'front.js' );
	if ( '' !== $js ) {
		$h        = SNN_Blocks::handle( $folder, true );
		$strategy = $scripts_obj->get_data( $h, 'strategy' );
		$group    = $scripts_obj->get_data( $h, 'group' );
		asset_check( "front script $h uses defer strategy in footer", 'defer' === $strategy && 1 === (int) $group, "strategy=$strategy group=$group" );
	}
}

/* ------------------------------------------------------------------
 * 2. Strict per-page front-end enqueueing
 * ---------------------------------------------------------------- */
reset_block_queues();
do_blocks( '<!-- wp:snn/text {"content":"Hello"} /-->' );
asset_check( 'single snn/text enqueues ONLY snn-block-text style', enqueued_block_styles() === array( 'snn-block-text' ), implode( ', ', enqueued_block_styles() ) );
asset_check( 'single snn/text enqueues zero block front scripts', enqueued_block_scripts() === array(), implode( ', ', enqueued_block_scripts() ) );

reset_block_queues();
do_blocks( '<!-- wp:snn/image {"imageUrl":"https://example.com/a.jpg","linkTo":"none"} /-->' );
asset_check( 'snn/image without lightbox enqueues style only', enqueued_block_styles() === array( 'snn-block-image' ), implode( ', ', enqueued_block_styles() ) );
asset_check( 'snn/image without lightbox does NOT enqueue front.js', enqueued_block_scripts() === array(), implode( ', ', enqueued_block_scripts() ) );

reset_block_queues();
do_blocks( '<!-- wp:snn/image {"imageUrl":"https://example.com/a.jpg","linkTo":"lightbox"} /-->' );
asset_check( 'snn/image with lightbox enqueues front.js', enqueued_block_scripts() === array( 'snn-block-image-front' ), implode( ', ', enqueued_block_scripts() ) );

reset_block_queues();
$hidden = '<!-- wp:snn/image {"imageUrl":"https://example.com/a.jpg","linkTo":"lightbox","conditions":[[{"key":"post_id","compare":"==","value":"99999999"}]]} /-->';
wp_set_current_user( 0 );
$hidden_html = do_blocks( $hidden );
asset_check( 'block hidden by condition renders empty', '' === trim( $hidden_html ), $hidden_html );
asset_check( 'block hidden by condition enqueues zero block styles', enqueued_block_styles() === array(), implode( ', ', enqueued_block_styles() ) );
asset_check( 'block hidden by condition enqueues zero block scripts', enqueued_block_scripts() === array(), implode( ', ', enqueued_block_scripts() ) );

reset_block_queues();
$nested = '<!-- wp:snn/section --><!-- wp:snn/container --><!-- wp:snn/button {"text":"Go"} /--><!-- /wp:snn/container --><!-- /wp:snn/section -->';
do_blocks( $nested );
asset_check( 'nested section+container+button enqueues exact 3 styles', enqueued_block_styles() === array( 'snn-block-button', 'snn-block-container', 'snn-block-section' ), implode( ', ', enqueued_block_styles() ) );

/* ------------------------------------------------------------------
 * 3. Editor CSS bundling (snn-editor-css) & reuse
 * ---------------------------------------------------------------- */
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
if ( ! $admins ) {
	echo "FAIL no administrator user\n";
	exit( 1 );
}
wp_set_current_user( (int) $admins[0] );

SNN_Block_Editor_Assets::enqueue();
$css_handle = SNN_Block_Editor_Assets::BUNDLE_CSS;
asset_check( 'joined editor CSS is enqueued', wp_style_is( $css_handle, 'enqueued' ) );
$leaked_css = array_filter(
	array( 'snn-controls', 'snn-color-picker', 'snn-animation-pane', 'snn-icon-picker', 'snn-block-image-editor', 'snn-block-code-editor' ),
	function ( $h ) {
		return wp_style_is( $h, 'enqueued' );
	}
);
asset_check( 'no separate editor stylesheet is enqueued', empty( $leaked_css ), implode( ', ', $leaked_css ) );

$css_src  = (string) $styles_obj->registered[ $css_handle ]->src;
$upload   = wp_upload_dir( null, false );
$css_name = basename( parse_url( $css_src, PHP_URL_PATH ) );
$css_path = trailingslashit( $upload['basedir'] ) . SNN_Block_Editor_Assets::CACHE_DIR . '/' . $css_name;
asset_check( 'joined editor CSS exists in uploads cache', is_file( $css_path ), $css_path );

$css_body    = is_file( $css_path ) ? (string) file_get_contents( $css_path ) : '';
$missing_css = array();
$pos         = array();
foreach ( SNN_Block_Editor_Assets::style_files() as $file ) {
	$at = strpos( $css_body, '/* ' . $file . " */\n" );
	if ( false === $at ) {
		$missing_css[] = $file;
	} else {
		$pos[] = $at;
	}
}
$ordered_css = true;
for ( $i = 1; $i < count( $pos ); $i++ ) {
	$ordered_css = $ordered_css && $pos[ $i ] > $pos[ $i - 1 ];
}
asset_check( 'every editor stylesheet is inside joined CSS', empty( $missing_css ), implode( ', ', $missing_css ) );
asset_check( 'editor stylesheets are concatenated in exact load order', empty( $missing_css ) && $ordered_css );

$css_mtime = filemtime( $css_path );
clearstatcache();
SNN_Block_Editor_Assets::enqueue();
clearstatcache();
asset_check( 'second enqueue reuses cached editor CSS file', filemtime( $css_path ) === $css_mtime );

/* ------------------------------------------------------------------
 * 4. Editor translations disk cache
 * ---------------------------------------------------------------- */
$force_de = static function () {
	return 'de_DE';
};
add_filter( 'determine_locale', $force_de );
$t1         = SNN_Block_Editor_Assets::bundle_translations( null, false, SNN_Block_Editor_Assets::BUNDLE, 'snn' );
$i18n_files = glob( trailingslashit( $upload['basedir'] ) . SNN_Block_Editor_Assets::CACHE_DIR . '/editor-i18n-snn-de_DE-*.json' );
asset_check( 'bundled de_DE translations cached on disk', is_array( $i18n_files ) && 1 === count( $i18n_files ) );
$t2 = SNN_Block_Editor_Assets::bundle_translations( null, false, SNN_Block_Editor_Assets::BUNDLE, 'snn' );
asset_check( 'second de_DE translation read returns identical JSON', is_string( $t1 ) && $t1 === $t2 );
remove_filter( 'determine_locale', $force_de );

/* ------------------------------------------------------------------
 * 5. Deduplicated window.snn.data + 100% JS/PHP hydration parity
 * ---------------------------------------------------------------- */
$before_arr = $scripts_obj->get_data( SNN_Block_Editor_Assets::BUNDLE, 'before' );
$before     = is_array( $before_arr ) ? (string) end( $before_arr ) : (string) $before_arr;
preg_match( '/window\.snn\.data = (\{.*\});/s', $before, $m );
$payload = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
asset_check( 'window.snn.data JSON parses cleanly', is_array( $payload ) );
asset_check( 'window.snn.data exposes sharedAttributes once', ! empty( $payload['sharedAttributes'] ) && count( $payload['sharedAttributes'] ) > 100 );
asset_check( 'window.snn.data exposes linkAttributes once', ! empty( $payload['linkAttributes'] ) && isset( $payload['linkAttributes']['linkUrl'] ) );

$compact_defs_bytes = strlen( wp_json_encode( $payload['definitions'] ) );
$shared_bytes       = strlen( wp_json_encode( $payload['sharedAttributes'] ) ) + strlen( wp_json_encode( $payload['linkAttributes'] ) );
$avg_per_block      = $compact_defs_bytes / max( 1, count( $payload['definitions'] ) );
$projected_100_kb   = round( ( $shared_bytes + $avg_per_block * 100 ) / 1024, 1 );
asset_check( "deduplicated definitions avg < 1.5 KB/block (projected 100 blocks: {$projected_100_kb} KB)", $avg_per_block < 1500, round( $avg_per_block ) . ' bytes/block' );

// Execute real editor/snn.js in Node and assert hydrated def.attributes === PHP SNN_Blocks::attributes() for every block.
$tmp_data = tempnam( sys_get_temp_dir(), 'snn_data_' );
file_put_contents( $tmp_data, $before );
$snn_js      = SNN_PATH . 'includes/block/editor/snn.js';
$node_script = 'const fs = require("fs"), vm = require("vm"); const sandbox = { window: {} }; sandbox.globalThis = sandbox.window; vm.runInNewContext(fs.readFileSync(process.argv[1], "utf8"), sandbox); vm.runInNewContext(fs.readFileSync(process.argv[2], "utf8"), sandbox); const out = {}; sandbox.window.snn.data.definitions.forEach(d => { out[d.name] = d.attributes; }); process.stdout.write(JSON.stringify(out));';
$cmd         = 'node -e ' . escapeshellarg( $node_script ) . ' ' . escapeshellarg( $tmp_data ) . ' ' . escapeshellarg( $snn_js );
$hydrated_json = shell_exec( $cmd );
@unlink( $tmp_data );
$hydrated = json_decode( (string) $hydrated_json, true );
asset_check( 'snn.js hydrates definitions in Node without error', is_array( $hydrated ) && count( $hydrated ) === count( SNN_Blocks::definitions() ) );

$mismatches = array();
foreach ( array_keys( SNN_Blocks::definitions() ) as $bname ) {
	$php_attrs = SNN_Blocks::attributes( $bname );
	$js_attrs  = $hydrated[ $bname ] ?? null;
	if ( ! is_array( $js_attrs ) ) {
		$mismatches[] = "$bname: missing in JS";
		continue;
	}
	$php_keys = array_keys( $php_attrs );
	$js_keys  = array_keys( $js_attrs );
	sort( $php_keys );
	sort( $js_keys );
	if ( $php_keys !== $js_keys ) {
		$mismatches[] = "$bname: key diff";
		continue;
	}
	foreach ( $php_attrs as $k => $spec ) {
		if ( wp_json_encode( $spec ) !== wp_json_encode( $js_attrs[ $k ] ) ) {
			$mismatches[] = "$bname.$k mismatch";
			break;
		}
	}
}
asset_check( '100% PHP/JS attribute hydration parity across all blocks', empty( $mismatches ), implode( '; ', $mismatches ) );

/* ------------------------------------------------------------------
 * 6. Deep-clone isolation & bundled CSS URL rewriting hardening
 * ---------------------------------------------------------------- */
$tmp_data2 = tempnam( sys_get_temp_dir(), 'snn_iso_' );
file_put_contents( $tmp_data2, $before );
$iso_script = 'const fs = require("fs"), vm = require("vm"); const s = { window: {} }; s.globalThis = s.window; vm.runInNewContext(fs.readFileSync(process.argv[1], "utf8"), s); vm.runInNewContext(fs.readFileSync(process.argv[2], "utf8"), s); const defs = s.window.snn.data.definitions; defs[0].attributes.query.default.perPage = "999"; defs[0].attributes.globalClasses.default.push("mutated"); process.stdout.write(JSON.stringify({ q: defs[1].attributes.query.default.perPage, gc: defs[1].attributes.globalClasses.default.length }));';
$iso_out = json_decode( (string) shell_exec( 'node -e ' . escapeshellarg( $iso_script ) . ' ' . escapeshellarg( $tmp_data2 ) . ' ' . escapeshellarg( $snn_js ) ), true );
@unlink( $tmp_data2 );
asset_check( 'snn.js deep-clones shared defaults (no cross-block mutation)', is_array( $iso_out ) && '999' !== (string) ( $iso_out['q'] ?? '' ) && 0 === (int) ( $iso_out['gc'] ?? -1 ), wp_json_encode( $iso_out ) );

$raw_css  = "\xEF\xBB\xBF@charset \"UTF-8\"; .a{background:url(./img/bg.svg)} .b{background:url(\"data:image/svg+xml,%3Csvg/%3E\")} .c{background:url(https://cdn.example/x.png)}";
$prep_css = SNN_Block_Editor_Assets::prepare_bundled_css( $raw_css, 'includes/block/blocks/demo/editor.css' );
asset_check( 'prepare_bundled_css strips BOM and @charset', false === strpos( $prep_css, '@charset' ) && 0 !== strpos( $prep_css, "\xEF\xBB\xBF" ) );
asset_check( 'prepare_bundled_css rewrites relative url() to theme URL', false !== strpos( $prep_css, 'url(' . SNN_URL . 'includes/block/blocks/demo/img/bg.svg)' ), $prep_css );
asset_check( 'prepare_bundled_css preserves data: and https: URLs', false !== strpos( $prep_css, 'url("data:image/svg+xml,%3Csvg/%3E")' ) && false !== strpos( $prep_css, 'url(https://cdn.example/x.png)' ) );

echo "\nSummary: compact defs = {$compact_defs_bytes}B (" . round( $avg_per_block ) . "B/block), shared = {$shared_bytes}B, projected 100 blocks = {$projected_100_kb} KB\n";
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
