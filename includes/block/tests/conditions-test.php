<?php
/**
 * Test of the block conditions (SNN_Block_Tools::sanitize_conditions() and passes()): every condition of the catalog is
 * cleaned and checked against a real post, user and request. The page type conditions run on a real query (go_to-like).
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/conditions-test.php
 */
$_SERVER['HTTP_HOST']       = 'localhost';
$_SERVER['REQUEST_URI']     = '/shop/shoes/?utm_source=news&x=1';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
$_SERVER['HTTP_REFERER']    = 'https://www.google.com/search?q=snn';
$_GET['utm_source']         = 'news';
$_COOKIE['consent']         = 'all';
require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
function check( $name, $ok, $info = '' ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . ( $ok ? '' : ' :: ' . $info ) . "\n";
}

// A post with a parent, a term, an excerpt, a custom field and a featured image.
$parent = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Cond parent', 'post_status' => 'publish' ) );
$child  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Cond child', 'post_name' => 'cond-child', 'post_status' => 'publish', 'post_parent' => $parent, 'post_excerpt' => 'Short', 'post_author' => 1, 'post_date' => '2026-01-15 10:00:00' ) );
$post   = $cond_post_id = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'Cond post', 'post_status' => 'publish', 'post_author' => 1 ) );
$cat    = wp_insert_term( 'Cond news', 'category', array( 'slug' => 'cond-news' ) );
$cat_id = is_wp_error( $cat ) ? (int) get_term_by( 'slug', 'cond-news', 'category' )->term_id : (int) $cat['term_id'];
wp_set_post_terms( $post, array( $cat_id ), 'category' );
update_post_meta( $child, 'price', '42' );
$img = (int) ( get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'fields' => 'ids', 'post_mime_type' => 'image' ) )[0] ?? 0 );
if ( $img ) {
	set_post_thumbnail( $child, $img );
}

$one = function ( $key, $compare, $value, $dynamic = null, $post_id = 0 ) {
	$c = array( 'key' => $key, 'compare' => $compare, 'value' => $value );
	if ( null !== $dynamic ) {
		$c['dynamic'] = $dynamic;
	}
	$sets = SNN_Block_Tools::sanitize_conditions( array( array( $c ) ) );
	if ( ! $sets ) {
		return 'dropped';
	}
	return SNN_Block_Tools::passes( $sets, array( 'post_id' => $post_id ) );
};

// Catalog: every key cleans and has its value kind.
$cat_keys = array_keys( SNN_Block_Tools::catalog() );
check( 'catalog has 50+ conditions', count( $cat_keys ) >= 50, count( $cat_keys ) );
foreach ( $cat_keys as $key ) {
	$sets = SNN_Block_Tools::sanitize_conditions( array( array( array( 'key' => $key ) ) ) );
	check( "cleans: $key", 1 === count( $sets ), wp_json_encode( $sets ) );
}
$data = SNN_Block_Tools::editor_data();
check( 'editor data has the left labels', 'Field key' === wp_list_filter( $data['conditions'], array( 'key' => 'post_meta' ) )[ array_key_first( wp_list_filter( $data['conditions'], array( 'key' => 'post_meta' ) ) ) ]['leftLabel'] );

// Post.
check( 'post parent is', true === $one( 'post_parent', '==', (string) $parent, null, $child ) );
check( 'post parent 0 = no parent', true === $one( 'post_parent', '==', '0', null, $parent ) );
check( 'post parent is not', false === $one( 'post_parent', '!=', (string) $parent, null, $child ) );
check( 'post author', true === $one( 'post_author', '==', '1', null, $child ) );
check( 'post slug', true === $one( 'post_slug', '==', 'cond-child', null, $child ) );
check( 'post date before', true === $one( 'post_date', '<', '2026-02-01', null, $child ) );
check( 'post date after', false === $one( 'post_date', '>', '2026-02-01', null, $child ) );
check( 'post age in days more than 30', true === $one( 'post_age_days', '>', '30', null, $child ) );
check( 'post id at least', true === $one( 'post_id', '>=', (string) $child, null, $child ) );
if ( $img ) {
	check( 'featured image has', true === $one( 'featured_image', '==', '', null, $child ) );
}
check( 'featured image has not', true === $one( 'featured_image', '!=', '', null, $post ) );
check( 'excerpt has', true === $one( 'post_excerpt', '==', '', null, $child ) );
check( 'post term has (slug)', true === $one( 'post_term', '==', 'cond-news', 'category', $post ) );
check( 'post term has (ID)', true === $one( 'post_term', '==', (string) $cat_id, 'category', $post ) );
check( 'post term has not', true === $one( 'post_term', '!=', 'cond-news', 'category', $child ) );
check( 'custom field is', true === $one( 'post_meta', '==', '42', 'price', $child ) );
check( 'custom field more than', true === $one( 'post_meta', '>', '40', 'price', $child ) );
check( 'custom field empty', true === $one( 'post_meta', 'empty', '', 'nope', $child ) );
check( 'post format standard', true === $one( 'post_format', '==', 'standard', null, $post ) );
check( 'comments count 0', true === $one( 'post_comments', '==', '0', null, $post ) );
check( 'sticky no', true === $one( 'sticky', '==', '0', null, $post ) );
check( 'password protected no', true === $one( 'password', '==', '0', null, $post ) );

// User: logged out, then admin.
wp_set_current_user( 0 );
check( 'logged out: user id 0', true === $one( 'user_id', '==', '0' ) );
check( 'logged out: cannot edit_posts', true === $one( 'user_can', '!=', 'edit_posts' ) );
check( 'logged out: user field is empty', true === $one( 'user_meta', 'empty', '', 'nickname' ) );
wp_set_current_user( 1 );
check( 'admin: user id 1', true === $one( 'user_id', '==', '1' ) );
check( 'admin: can manage_options', true === $one( 'user_can', '==', 'manage_options' ) );
check( 'admin wrote the post', true === $one( 'user_is_author', '==', '1', null, $child ) );
check( 'admin registered before 2100', true === $one( 'user_registered', '<', '2100-01-01' ) );
check( 'user field nickname not empty', true === $one( 'user_meta', 'empty_not', '', 'nickname' ) );
check( 'session tokens are never read', false === $one( 'user_meta', 'empty_not', '', 'session_tokens' ) );

// Date and time.
check( 'time of day after 00:00', true === $one( 'time', '>', '00:00' ) || '00:00' === current_time( 'H:i' ) );
check( 'time cleans HH:MM only', 'dropped' !== $one( 'time', '<', '25:99' ) && array( '' ) === array_column( SNN_Block_Tools::sanitize_conditions( array( array( array( 'key' => 'time', 'value' => '25:99' ) ) ) )[0], 'value' ) );
check( 'datetime before 2100', true === $one( 'datetime', '<', '2100-01-01T00:00' ) );
check( 'month is this month', true === $one( 'month', '==', current_time( 'n' ) ) );
check( 'year at least 2026', true === $one( 'year', '>=', '2026' ) );
check( 'day of month', true === $one( 'day_of_month', '==', current_time( 'j' ) ) );

// Visitor and browser (request set at the top).
check( 'browser safari (iPhone)', true === $one( 'browser', '==', 'safari' ) );
check( 'os ios', true === $one( 'os', '==', 'ios' ) );
check( 'device mobile', true === $one( 'device', '==', 'mobile' ) );
check( 'edge is not chrome', 'edge' === SNN_Block_Tools::client( 'browser', 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36 Edg/120' ) );
check( 'chrome is not safari', 'chrome' === SNN_Block_Tools::client( 'browser', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36' ) );
check( 'firefox', 'firefox' === SNN_Block_Tools::client( 'browser', 'Mozilla/5.0 (Windows NT 10.0; rv:121.0) Gecko/20100101 Firefox/121.0' ) );
check( 'windows desktop', 'windows' === SNN_Block_Tools::client( 'os', 'Mozilla/5.0 (Windows NT 10.0)' ) && 'desktop' === SNN_Block_Tools::client( 'device', 'Mozilla/5.0 (Windows NT 10.0)' ) );
check( 'url is the path', true === $one( 'url', '==', '/shop/shoes' ) );
check( 'url contains', true === $one( 'url', 'contains', 'shoes' ) );
check( 'url parameter is', true === $one( 'url_parameter', '==', 'news', 'utm_source' ) );
check( 'url parameter missing is empty', true === $one( 'url_parameter', 'empty', '', 'nope' ) );
check( 'referrer contains google', true === $one( 'referrer', 'contains', 'google.' ) );
check( 'cookie is', true === $one( 'cookie', '==', 'all', 'consent' ) );
check( 'cookie name keeps name characters only', 'consentx' === SNN_Block_Tools::sanitize_conditions( array( array( array( 'key' => 'cookie', 'dynamic' => 'con<sent>x' ) ) ) )[0][0]['dynamic'] );

// Other.
check( 'site option blogname not empty', true === $one( 'site_option', 'empty_not', '', 'blogname' ) );
check( 'site option not allowed reads empty', true === $one( 'site_option', 'empty', '', 'admin_email' ) );
check( 'plugin active (woocommerce)', ( class_exists( 'WooCommerce' ) ) === $one( 'plugin_active', '==', 'woocommerce/woocommerce.php' ) );
check( 'dynamic data still works', true === $one( 'dynamic_data', 'contains', 'Cond', '{post_title}', $child ) );

// Page type on real queries.
global $wp_query, $wp_the_query;
$go = function ( $args ) {
	global $wp_query, $wp_the_query;
	$wp_the_query = new WP_Query( $args ); // phpcs:ignore
	$wp_query     = $wp_the_query; // phpcs:ignore
};
$go( array( 'page_id' => $child ) );
check( 'page type: page', true === $one( 'page_type', '==', 'page' ) );
check( 'page type: singular', true === $one( 'page_type', '==', 'singular' ) );
check( 'page type: not archive', true === $one( 'page_type', '!=', 'archive' ) );
$go( array( 'cat' => $cat_id ) );
check( 'page type: category', true === $one( 'page_type', '==', 'category' ) );
check( 'archive term by slug', true === $one( 'archive_term', '==', 'cond-news', 'category' ) );
check( 'archive of post type post', true === $one( 'archive_type', '==', 'post' ) );
$go( array( 's' => 'hello' ) );
check( 'page type: search', true === $one( 'page_type', '==', 'search' ) );
check( 'search words', true === $one( 'search_term', '==', 'hello' ) );
wp_reset_query();

// And / Or still work.
$sets = SNN_Block_Tools::sanitize_conditions( array( array( array( 'key' => 'user_id', 'compare' => '==', 'value' => '999' ) ), array( array( 'key' => 'device', 'compare' => '==', 'value' => 'mobile' ), array( 'key' => 'os', 'compare' => '==', 'value' => 'ios' ) ) ) );
check( 'or of two sets, and inside', true === SNN_Block_Tools::passes( $sets ) );

wp_delete_post( $child, true );
wp_delete_post( $parent, true );
wp_delete_post( $cond_post_id, true );
wp_delete_term( $cat_id, 'category' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
