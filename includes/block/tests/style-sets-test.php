<?php
/**
 * Conditional styles (features/style-sets.php): what is stored, where a style applies, and how styles are laid over each
 * other. Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/style-sets-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function ss_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$backup = get_option( SNN_Global_Styles::OPTION );
$front  = array( get_option( 'show_on_front' ), get_option( 'page_on_front' ), get_option( 'page_for_posts' ) );
$parent = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ss parent' ) );
$child  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ss child', 'post_parent' => $parent ) );
$post   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'ss post' ) );
$blog   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ss blog' ) );
$cat    = wp_insert_term( 'ss cat', 'category' )['term_id'];
$sub    = wp_insert_term( 'ss sub', 'category', array( 'parent' => $cat ) )['term_id'];
wp_set_post_terms( $post, array( $sub ), 'category' );

$colour = SNN_Global_Styles::get_values()['colors'][0]['slug'];
$cond   = function ( $type, $values = array(), $more = array() ) {
	return $more + array( 'type' => $type, 'values' => array_map( 'strval', $values ) );
};
$clean  = function ( $sets ) {
	return SNN_Global_Styles::sanitize( array( 'sets' => $sets ) + SNN_Global_Styles::get_values(), true );
};
$on     = function ( $conditions, $place, $more = array() ) use ( $clean ) {
	return SNN_Style_Sets::applies( $clean( array( $more + array( 'name' => 'T', 'conditions' => $conditions ) ) )['sets'][0], $place );
};
$at     = array( 'SNN_Style_Sets', 'for_post' );
$place  = function ( $set ) {
	return $set + $GLOBALS['ss_nowhere'];
};
$ss_nowhere = SNN_Style_Sets::for_post( 0 );

try {
	// Stored values.
	$s = $clean( array( array( 'name' => ' <b>Shop</b> ', 'conditions' => array( $cond( 'ids', array( 5, 'x', 5 ) ), $cond( 'nope' ) ), 'blocks' => array( 'site' => array( 'color_text' => 'no-such', 'base_size' => '18px', 'line_height' => '' ), 'evil' => array( 'x' => 'y' ) ), 'typography' => array( 'headings' => array( 'h1' => 'red;}' ) ), 'fluid' => array( 'typography.headings.h2' => array( 'min' => 20, 'max' => 40, 'minVp' => 400, 'maxVp' => 1400 ) ) ) ) )['sets'][0];
	ss_check( 'Shop' === $s['name'] && '' !== $s['id'] && true === $s['on'], 'a style gets a clean name, an ID, and is on' );
	ss_check( array( array( 'exclude' => false, 'type' => 'ids', 'values' => array( '5' ), 'children' => false ) ) === $s['conditions'], 'unknown conditions and bad values are dropped' );
	ss_check( array( 'site' => array( 'base_size' => '18px' ) ) === $s['blocks'], 'only set, valid fields are kept' );
	ss_check( ! isset( $s['typography']['headings']['h1'] ) && 0 === strpos( $s['typography']['headings']['h2'], 'clamp(20px' ), 'a bad heading size is dropped, a fluid one becomes a clamp' );
	$two = $clean( array( array( 'id' => 'a' ), array( 'id' => 'a' ) ) )['sets'];
	ss_check( $two[0]['id'] !== $two[1]['id'], 'two styles never share an ID' );
	ss_check( $clean( array( $s ) )['sets'][0] === $s, 'cleaning twice changes nothing' );
	ss_check( SNN_Style_Sets::MAX === count( $clean( array_fill( 0, 50, array() ) )['sets'] ), 'the number of styles is limited' );

	// Where a style applies.
	ss_check( ! $on( array(), $at( $parent ) ), 'no conditions: nowhere' );
	ss_check( $on( array( $cond( 'any' ) ), $at( $parent ) ) && $on( array( $cond( 'any' ) ), $place( array( '404' => true ) ) ), 'entire site: everywhere' );
	ss_check( ! $on( array( $cond( 'any' ) ), $at( $parent ), array( 'on' => false ) ), 'switched off: nowhere' );
	ss_check( 10 === $on( array( $cond( 'ids', array( $parent ) ) ), $at( $parent ) ) && ! $on( array( $cond( 'ids', array( $parent ) ) ), $at( $child ) ), 'one page: that page only' );
	ss_check( 8 === $on( array( $cond( 'ids', array( $parent ), array( 'children' => true ) ) ), $at( $child ) ), 'with child pages: the child too, less specific' );
	ss_check( $on( array( $cond( 'singular', array( 'post' ) ) ), $at( $post ) ) && ! $on( array( $cond( 'singular', array( 'post' ) ) ), $at( $parent ) ), 'a post type' );
	ss_check( $on( array( $cond( 'singular' ) ), $at( $post ) ) && $on( array( $cond( 'singular' ) ), $at( $parent ) ) && ! $on( array( $cond( 'singular' ) ), $place( array( 'search' => true ) ) ), 'single pages of any type' );
	ss_check( $on( array( $cond( 'terms', array( "category:$sub" ) ) ), $at( $post ) ) && ! $on( array( $cond( 'terms', array( "category:$cat" ) ) ), $at( $post ) ) && $on( array( $cond( 'terms', array( "category:$cat" ), array( 'children' => true ) ) ), $at( $post ) ), 'content with a term, and its child terms' );
	$arch = $place( array( 'archive' => array( 'any', 'tax:category' ), 'term' => "category:$sub" ) );
	ss_check( 3 === $on( array( $cond( 'archive' ) ), $arch ) && 7 === $on( array( $cond( 'archive', array( 'tax:category' ) ) ), $arch ) && ! $on( array( $cond( 'archive', array( 'author' ) ) ), $arch ), 'archives: any, or of one kind' );
	ss_check( $on( array( $cond( 'term_archive', array( "category:$sub" ) ) ), $arch ) && ! $on( array( $cond( 'term_archive', array( "category:$cat" ) ) ), $arch ) && $on( array( $cond( 'term_archive', array( "category:$cat" ), array( 'children' => true ) ) ), $arch ), 'the archive of a term, and of its child terms' );
	ss_check( $on( array( $cond( 'search' ) ), $place( array( 'search' => true ) ) ) && $on( array( $cond( '404' ) ), $place( array( '404' => true ) ) ) && ! $on( array( $cond( '404' ) ), $at( $post ) ), 'search results and the 404 page' );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $parent );
	update_option( 'page_for_posts', $blog );
	ss_check( 9 === $on( array( $cond( 'front' ) ), $at( $parent ) ) && ! $on( array( $cond( 'front' ) ), $at( $child ) ), 'the front page' );
	ss_check( $on( array( $cond( 'blog' ) ), $at( $blog ) ) && ! $on( array( $cond( 'singular', array( 'page' ) ) ), $at( $blog ) ), 'the blog page is a list, not a single page' );

	// Exclude.
	$ex = $cond( 'ids', array( $child ), array( 'exclude' => true ) );
	ss_check( $on( array( $cond( 'any' ), $ex ), $at( $parent ) ) && ! $on( array( $cond( 'any' ), $ex ), $at( $child ) ) && ! $on( array( $ex, $cond( 'any' ) ), $at( $child ) ), 'an exclude wins, in any order' );
	ss_check( $on( array( $ex ), $at( $parent ) ) && ! $on( array( $ex ), $at( $child ) ), 'excludes only: everywhere else' );

	// Layers.
	$v = $clean( array(
		array( 'id' => 'page', 'conditions' => array( $cond( 'ids', array( $parent ) ) ), 'blocks' => array( 'site' => array( 'line_height' => '2' ) ) ),
		array( 'id' => 'all', 'conditions' => array( $cond( 'any' ) ), 'blocks' => array( 'site' => array( 'line_height' => '1.1', 'base_size' => '19px' ), 'snn/button' => array( 'radius' => '4px 8px' ) ), 'typography' => array( 'headings' => array( 'h1' => '50px' ) ) ),
	) );
	$base = SNN_Global_Styles::site_css( $v );
	$here = SNN_Global_Styles::site_css( $v, $at( $parent ) );
	ss_check( false === strpos( $base, '19px' ), 'without a place: the default style alone' );
	ss_check( false !== strpos( $here, 'line-height:2}' ) && false !== strpos( $here, 'html{font-size:19px}' ) && false !== strpos( $here, ':where(h1){font-size:50px}' ), 'the more specific style wins, whatever its place in the list; the rest falls through' );
	ss_check( false !== strpos( $here, ':where(.wp-block-snn-button){border-radius:4px 8px}' ), 'a style can set a block' );
	ss_check( substr_count( $here, ':where(h1){' ) === 1, 'one set of rules is printed, not one per style' );
	ss_check( false !== strpos( SNN_Global_Styles::site_css( $v, $at( $post ) ), 'line-height:1.1}' ), 'elsewhere the general style applies' );
	$live = SNN_Global_Styles::live( $v, $post, null, 'page' );
	ss_check( array( 'all' ) === $live['matched'] && false !== strpos( $live['css'], 'line-height:2}' ), 'the editor shows the open style and still says which apply' );

	// Saved and printed.
	wp_set_current_user( 1 );
	SNN_Global_Styles::save( $v );
	ss_check( SNN_Global_Styles::get_values()['sets'] === $v['sets'], 'styles are saved with the Global styles' );
	ss_check( '19px' === SNN_Global_Styles::root_size( $post ), 'the editor root size follows the style of the post' );
	$res = wp_get_ability( 'snn/update-global-styles' )->execute( array( 'breakpoints' => array( 'tablet' => 990 ) ) );
	ss_check( ! is_wp_error( $res ) && 2 === count( SNN_Global_Styles::get_values()['sets'] ), 'an AI update of something else keeps them' );
	SNN_Global_Styles::patch( array( 'colors' => array( array( 'slug' => 'only', 'color' => '#111111' ) ) ) );
	$after = SNN_Global_Styles::get_values()['sets'];
	ss_check( ! isset( $after[0]['blocks']['site']['color_text'] ), 'a color that is gone leaves the styles too' );
	ss_check( '#111111' === SNN_Global_Styles::sanitize( array( 'colors' => array( array( 'slug' => 'only', 'color' => '#111111' ) ), 'blocks' => array( 'site' => array( 'color_text' => '#111111' ) ) ) )['blocks']['site']['color_text'], 'a plain color value is not touched' );

	// The search of the conditions editor.
	$req = new WP_REST_Request( 'GET', '/snn/v1/style-sets/search' );
	$req->set_query_params( array( 'kind' => 'post', 'q' => 'ss par' ) );
	ss_check( array( (string) $parent ) === array_column( rest_do_request( $req )->get_data(), 'value' ), 'search finds a page by its title' );
	$req->set_query_params( array( 'kind' => 'term', 'include' => "category:$sub" ) );
	ss_check( array( 'ss sub' ) === array_column( rest_do_request( $req )->get_data(), 'label' ), 'and the name of a chosen term' );
	wp_set_current_user( 0 );
	ss_check( in_array( rest_do_request( $req )->get_status(), array( 401, 403 ), true ), 'the search is closed to visitors' );

	// Lengths, boxes and the old size names.
	$refs = array( 'colors' => array(), 'fonts' => array(), 'sizes' => array( 'text-m' ), 'weights' => array() );
	$len  = function ( $type, $value ) use ( $refs ) {
		return SNN_Block_Defaults::clean_value( $type, $value, '', $refs );
	};
	ss_check( 'var(--text-m)' === $len( 'length', 'text-m' ) && 'var(--text-m)' === $len( 'length', 'var(--text-m)' ) && '' === $len( 'length', 'var(--gone)' ), 'a stored size name becomes its variable; an unknown one is dropped' );
	ss_check( '1px 2rem var(--text-m) 0' === $len( 'box', '1px  2rem var(--text-m) 0' ) && '' === $len( 'box', '1px 2px 3px 4px 5px' ) && '' === $len( 'box', '1px red' ), 'a box takes one to four lengths' );
} finally {
	wp_set_current_user( 1 );
	update_option( SNN_Global_Styles::OPTION, $backup );
	update_option( 'show_on_front', $front[0] );
	update_option( 'page_on_front', $front[1] );
	update_option( 'page_for_posts', $front[2] );
	foreach ( array( $child, $parent, $post, $blog ) as $id ) {
		wp_delete_post( $id, true );
	}
	wp_delete_term( $sub, 'category' );
	wp_delete_term( $cat, 'category' );
}
ss_check( get_option( SNN_Global_Styles::OPTION ) == $backup, 'test left the stored values as it found them' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
