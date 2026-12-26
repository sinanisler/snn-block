<?php
/**
 * Test: the theme's templates, header and footer, and the editor's preview of a template.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/templates-test.php . Its post is removed at the end.
 */
$_SERVER += array( 'HTTP_HOST' => 'blocks.local', 'SERVER_NAME' => 'blocks.local', 'REQUEST_URI' => '/' );
require getenv( 'SNN_WP_LOAD' );
$pass = 0; $fail = 0;
function ok( $t, $v, $x = '' ) { global $pass, $fail; $v ? ++$pass : ++$fail; if ( ! $v ) { echo "FAIL $t [" . ( is_scalar( $x ) ? $x : wp_json_encode( $x ) ) . "]\n"; } }
$theme = get_stylesheet() . '//';
$flat = function ( $blocks ) use ( &$flat ) { $o = array(); foreach ( $blocks as $b ) { $o[] = $b; $o = array_merge( $o, $flat( $b['innerBlocks'] ) ); } return $o; };
foreach ( array( 'index', 'archive', 'single', 'page', 'page-with-title', 'search', '404' ) as $s ) {
	$t = get_block_file_template( $theme . $s ); ok( "$s exists", (bool) $t );
	$all = $flat( resolve_pattern_blocks( parse_blocks( $t->content ) ) );
	$core = array_diff( array_filter( array_column( $all, 'blockName' ), fn( $n ) => $n && 0 === strpos( $n, 'core/' ) ), array( 'core/template-part', 'core/post-content' ) );
	ok( "$s: only our blocks, the parts and the content", ! $core, array_values( $core ) );
	ok( "$s: header and footer", array( 'header', 'footer' ) === array_values( array_filter( array_map( fn( $b ) => 'core/template-part' === $b['blockName'] ? $b['attrs']['slug'] : '', $all ) ) ) );
	ok( "$s: one main", 1 === count( array_filter( $all, fn( $b ) => 'main' === ( $b['attrs']['tagName'] ?? '' ) ) ) );
	ok( "$s: the content", in_array( $s, array( 'single', 'page', 'page-with-title' ), true ) === in_array( 'core/post-content', array_column( $all, 'blockName' ), true ) );
}
foreach ( array( 'header', 'footer' ) as $s ) { ok( "$s has its area", $s === get_block_file_template( $theme . $s, 'wp_template_part' )->area ); }
ok( 'named in the page settings', 'Page with title' === get_block_file_template( $theme . 'page-with-title' )->title );
ok( 'the theme still brings no styles', empty( WP_Theme_JSON_Resolver::get_theme_data()->get_raw_data()['settings']['color']['palette'] ) );
$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Templates test post', 'post_date' => current_time( 'mysql' ) ) );
$ask = function ( $path, $data ) { $r = new WP_REST_Request( 'POST', '/snn/v1/' . $path ); foreach ( $data as $k => $v ) { $r->set_param( $k, $v ); } $a = rest_do_request( $r ); return array( $a->get_status(), $a->get_data() ); };
wp_set_current_user( 0 ); ok( 'no preview for visitors', $ask( 'dynamic-data/preview', array( 'text' => '{post_title}', 'post_id' => $theme . 'single' ) )[0] >= 401 );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] );
$before = $GLOBALS['wp_query'];
$x = $ask( 'dynamic-data/preview', array( 'text' => '{post_title}', 'post_id' => $theme . 'single' ) ); ok( 'template: the newest post', 'Templates test post' === ( $x[1]['text'] ?? '' ), $x );
$x = $ask( 'dynamic-data/preview', array( 'text' => '{post_title}', 'post_id' => $id ) ); ok( 'a post: itself', 'Templates test post' === ( $x[1]['text'] ?? '' ), $x );
$x = $ask( 'dynamic-data/preview', array( 'text' => '{archive_title}', 'post_id' => $theme . 'archive' ) ); ok( 'archive: a category', false !== strpos( $x[1]['text'] ?? '', ':' ), $x );
$x = $ask( 'dynamic-data/preview', array( 'text' => 'plain', 'post_id' => 0 ) ); ok( 'no post at all', 'plain' === ( $x[1]['text'] ?? '' ), $x );
$loop = '<!-- wp:snn/div {"query":{"enabled":true,"isMain":true}} --><!-- wp:snn/text {"content":"{post_title}"} /--><!-- /wp:snn/div -->';
$x = $ask( 'loop/preview', array( 'block' => $loop, 'post_id' => $theme . 'index' ) ); ok( 'blog: the loop has the posts', 200 === $x[0] && $x[1]['found'] === (int) ( new WP_Query( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false ) ) )->found_posts, $x[0] );
ok( 'the query is put back', $before === $GLOBALS['wp_query'] );
wp_delete_post( $id, true );
echo "$pass passed, $fail failed\n"; exit( $fail ? 1 : 0 );
