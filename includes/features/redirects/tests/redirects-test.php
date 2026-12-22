<?php
/**
 * SNN Redirects. Run: SNN_WP_LOAD=/path/to/wp-load.php php redirects-test.php
 * With SNN_NO_SEO=1 the SEO feature is not loaded: redirects must not need it. Removes what it creates.
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
if ( getenv( 'SNN_NO_SEO' ) ) {
	$wp_filter['pre_option_snn_disabled_features'][10][] = array( 'function' => function () {
		return array( 'snn-seo-settings' );
	}, 'accepted_args' => 1 );
}
require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond, $show = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond ? '' : ' => ' . wp_json_encode( $show ) ) . "\n";
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$made = array();
$keep = get_option( 'snn_redirects', null );
register_shutdown_function( function () use ( &$made, &$pass, &$fail, $keep ) {
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	null === $keep ? delete_option( 'snn_redirects' ) : update_option( 'snn_redirects', $keep );
	delete_transient( 'snn_all_redirects_cache' );
	echo "\n$pass passed, $fail failed\n";
} );
$ok( 'SEO is ' . ( getenv( 'SNN_NO_SEO' ) ? 'not loaded' : 'loaded' ), class_exists( 'SNN_SEO' ) === ! getenv( 'SNN_NO_SEO' ) );
$add_post = function ( array $a ) use ( &$made ) {
	$id     = wp_insert_post( $a + array( 'post_status' => 'publish', 'post_type' => 'page' ) );
	$made[] = $id;
	return $id;
};
$visit = function ( $path ) {
	$_SERVER['REQUEST_URI'] = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) . $path;
	$GLOBALS['wp_query']->set_404();
};
SNN_Redirects::save_settings( array( 'auto' => true, 'count' => true ) );
$one = $add_post( array( 'post_title' => 'SEO test page' ) );

echo "# Redirects\n";
$R    = 'SNN_Redirects';
$rule = function ( $from, $to, $code = 301 ) use ( $R, &$made ) {
	$id = $R::save( $from, $to, $code );
	if ( ! is_wp_error( $id ) ) {
		$made[] = $id;
	}
	return $id;
};
$rule( '/Seo-Alt/', '/seo-neu/' );
$rule( home_url( '/seo-ordner/*' ), '/seo-ziel/*' );
$rule( '~^/seo-news/(\d+)', '/seo-blog/$1/' );
$rule( '/seo-weg', '', 410 );
$rule( '/seo-kurz', 'https://example.org/x', 302 );
$ok( 'exact, any case, with query', '/seo-neu/?a=1' === $R::match( '/seo-ALT?a=1' )[1], $R::match( '/seo-ALT?a=1' ) );
$folder = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
$ok( 'also with the folder of the site', 301 === ( $R::match( $folder . '/seo-alt/' )[2] ?? 0 ) );
$ok( 'folder', '/seo-ziel/a/b' === $R::match( '/seo-ordner/a/b/' )[1], $R::match( '/seo-ordner/a/b/' ) );
$ok( 'a similar folder is another one', null === $R::match( '/seo-ordnerei/a/' ) );
$ok( 'pattern', '/seo-blog/42/' === $R::match( '/seo-news/42/' )[1] );
$ok( 'gone', 410 === $R::match( '/seo-weg/' )[2] );
$ok( 'other code and site', array( 'https://example.org/x', 302 ) === array_slice( $R::match( '/seo-kurz/' ), 1 ) );
$ok( 'umlauts', ! is_wp_error( $rule( '/seo-%C3%BCber/', '/seo-neu/' ) ) && null !== $R::match( '/seo-%c3%bcber/' ) );
$ok( 'twice is refused', is_wp_error( $rule( '/seo-alt', '/x/' ) ) );
$ok( 'a circle is refused', is_wp_error( $rule( '/seo-neu/', '/seo-alt/' ) ) && is_wp_error( $rule( '/seo-self/', '/seo-self' ) ) && is_wp_error( $rule( '/seo-f/*', '/seo-f/new/' ) ) );
$ok( 'a broken pattern and an empty target are refused', is_wp_error( $rule( '~(', '/x/' ) ) && is_wp_error( $rule( '/seo-a', '' ) ) && is_wp_error( $rule( '/seo-a', 'javascript:alert(1)' ) ) );
$ok( 'the home page is safe', is_wp_error( $rule( '/', '/x/' ) ) && is_wp_error( $rule( '/*', '/x/' ) ) );
$child = $add_post( array( 'post_title' => 'Seo child', 'post_parent' => $one ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-moved-page' ) );
$ok( 'a moved page redirects', '/seo-moved-page/' === ( $R::match( '/seo-test-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
$ok( 'and the pages below it', '/seo-moved-page/seo-child' === ( $R::match( '/seo-test-page/seo-child/' )[1] ?? '' ), $R::match( '/seo-test-page/seo-child/' ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-moved-twice' ) );
$ok( 'moved twice: no chain', '/seo-moved-twice/' === ( $R::match( '/seo-test-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-test-page' ) );
$ok( 'moved back: no rule in the way', null === $R::match( '/seo-test-page/' ) && '/seo-test-page/' === ( $R::match( '/seo-moved-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
foreach ( $R::all() as $r ) {
	if ( false !== strpos( $r['from'], 'seo-' ) ) {
		$R::delete( $r['id'] );
	}
}

echo "# Not found\n";
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['HTTP_REFERER']    = 'https://example.org/list?token=1';
$_SERVER['REMOTE_ADDR']     = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'TestBrowser';
foreach ( array( '/seo-tset-page/?x=1', '/seo-tset-page/', '/wp-login-old.php', '/.env' ) as $u ) {
	$visit( $u );
	$R::note_missing();
}
$row = current( array_filter( $R::missing(), function ( $m ) {
	return '/seo-tset-page' === $m['path'];
} ) );
$ok( 'counted per address', $row && 2 === $row['hits'], $row );
$ok( 'with the page it probably meant', '/seo-test-page/' === $row['suggest'], $row );
$ok( 'the source without its query', 'https://example.org/list' === $row['referrer'] );
$ok( 'probes are ignored', ! array_filter( $R::missing(), function ( $m ) {
	return false !== strpos( $m['path'], 'env' ) || false !== strpos( $m['path'], 'php' );
} ) );
$id = $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'snn_404_logs' AND post_title = '/seo-tset-page'" );
$ok( 'no IP address, no browser', false === strpos( wp_json_encode( get_post_meta( $id ) ), '203.0.113.9' ) && false === strpos( wp_json_encode( get_post_meta( $id ) ), 'TestBrowser' ) );
$R::forget( '/seo-tset-page/' );
$ok( 'can be removed', ! array_filter( $R::missing(), function ( $m ) {
	return '/seo-tset-page' === $m['path'];
} ) );

echo "# Settings and route\n";
$_SERVER['REQUEST_METHOD'] = 'GET';
SNN_Redirects::save_settings( array( 'count' => false ) );
$visit( '/seo-uncounted/' );
$R::note_missing();
$ok( 'counting off', ! in_array( '/seo-uncounted', array_column( $R::missing(), 'path' ), true ) && true === $R::settings()['auto'] );
SNN_Redirects::save_settings( array( 'auto' => false ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-off-move' ) );
$ok( 'automatic redirect off', null === $R::match( '/seo-test-page/' ) );
do_action( 'rest_api_init' );
$q = new WP_REST_Request( 'POST', '/snn/v1/redirects' );
$q->set_param( 'do', 'settings' );
$q->set_param( 'settings', array( 'auto' => true ) );
$d = rest_do_request( $q )->get_data();
$ok( 'route', true === $d['settings']['auto'] && false === $d['settings']['count'], $d );
wp_set_current_user( 0 );
$ok( 'closed to visitors', 401 === rest_do_request( new WP_REST_Request( 'GET', '/snn/v1/redirects' ) )->get_status() );
