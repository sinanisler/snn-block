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
echo "# Chains, capitals, tracing\n";
$a = $rule( '/seo-one/', '/seo-two/' );
$rule( '/seo-two/', '/seo-three/' );
$ok( 'a chain is seen', array( '/seo-three/', 1 ) === $R::chain( '/seo-two/' ), $R::chain( '/seo-two/' ) );
$rule( '/seo-three/', '/seo-four/' );
$ok( 'and followed to its end', array( '/seo-four/', 2 ) === $R::chain( '/seo-two/' ), $R::chain( '/seo-two/' ) );
$t = $R::trace( home_url( '/seo-one/' ) );
$ok( 'trace: rule, end, steps', '/seo-one' === $t['rule']['from'] && '/seo-four/' === $t['to'] && 3 === $t['steps'], $t );
$ok( 'shortened', 1 === $R::shorten( array( $a ) ) && '/seo-four/' === $R::match( '/seo-one' )[1], $R::match( '/seo-one' ) );
$rule( '/seo-tmp/', '/seo-later/', 302 );
$ok( 'a redirect "for now" is no chain', null === $R::chain( '/seo-tmp/' ) );
$ok( 'ends at gone', array( '', 1 ) === $R::chain( '/seo-weg/' ), $R::chain( '/seo-weg/' ) );
$ok( 'folders, other sites and pages are no chain', null === $R::chain( '/seo-ziel/*' ) && null === $R::chain( 'https://example.org/seo-two/' ) && null === $R::chain( '/seo-nothing/' ) );
$ok( 'trace: another website', ! empty( $R::trace( 'https://example.org/seo-one/' )['elsewhere'] ) );
$q1 = $rule( '/seo-Shop/?ID=5&Color=Blue', '/seo-neu/' );
$ok( 'capitals after the "?"', ! is_wp_error( $q1 ) && '/seo-neu/' === ( $R::match( '/seo-shop?ID=5&Color=Blue' )[1] ?? '' ) && '/seo-neu/' === ( $R::match( '/seo-shop/?id=5&color=blue' )[1] ?? '' ), $R::match( '/seo-shop?ID=5&Color=Blue' ) );
$ok( 'the query is kept as typed', '/seo-shop?ID=5&Color=Blue' === get_post_meta( $q1, 'redirect_from', true ), get_post_meta( $q1, 'redirect_from', true ) );
$ok( 'another query is another address', null === $R::match( '/seo-shop/?ID=6' ) && null === $R::match( '/seo-shop/' ) );
$ok( 'the same with other capitals is refused', is_wp_error( $rule( '/seo-shop?id=5&color=blue', '/seo-x/' ) ) );
$took  = array();
$count = 0;
foreach ( array( 1, 2, 3 ) as $part ) {
	$start = microtime( true );
	for ( $i = 0; $i < 100; $i++ ) {
		$count += is_wp_error( $rule( "/seo-bulk-$part-$i/", '/seo-neu/' ) ) ? 0 : 1;
	}
	$took[] = microtime( true ) - $start;
}
$ok( 'an import does not get slower with every line', 300 === $count && $took[2] < 2.5 * $took[0], array( $count, $took ) );
echo '     300 rules in ' . round( array_sum( $took ), 1 ) . " s\n";
$ok( 'the list in memory is right', wp_json_encode( $R::all() ) === ( function () use ( $R ) {
	$R::flush();
	return wp_json_encode( $R::all() );
} )() );

foreach ( $R::all() as $r ) {
	if ( false !== strpos( $r['from'], 'seo-' ) ) {
		$R::delete( $r['id'] );
	}
}

echo "# Not found\n";
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['HTTP_REFERER']    = 'https://example.org/list?token=1';
$_SERVER['REMOTE_ADDR']     = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0 TestBrowser';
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

echo "# People, robots, own links\n";
$ask = function ( $path, $from = '', $agent = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) Safari/604.1' ) use ( $visit, $R ) {
	$_SERVER['HTTP_REFERER']    = $from;
	$_SERVER['HTTP_USER_AGENT'] = $agent;
	$visit( $path );
	$R::note_missing();
};
$get = function ( $path ) use ( $R ) {
	$all = array_values( array_filter( $R::missing(), fn( $m ) => $path === $m['path'] ) );
	return $all[0] ?? null;
};
$robot = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$ask( '/seo-robot-only/', '', $robot );
$ask( '/seo-robot-only/', '', $robot );
$m = $get( '/seo-robot-only' );
$ok( 'robots are counted apart', $m && 0 === $m['hits'] && 2 === $m['bots'] && 'bots' === $m['group'], $m );
$ask( '/seo-robot-only/' );
$ok( 'a person makes it a lost visitor', 'people' === $get( '/seo-robot-only' )['group'] && 1 === $get( '/seo-robot-only' )['hits'] );
$ok( 'which robots', $R::is_robot( '' ) && $R::is_robot( 'curl/8.1' ) && $R::is_robot( 'facebookexternalhit/1.1' ) && $R::is_robot( 'Mozilla/5.0 (compatible; bingbot/2.0)' ) && ! $R::is_robot( 'Mozilla/5.0 (Linux; Android 14; Cubot X70) Chrome/120 Mobile Safari/537.36' ) );
$ask( '/apple-touch-icon.png', home_url( '/' ) );
$ask( '/seo-old-picture.jpg' );
$ok( 'files are no lost visitors', 'bots' === $get( '/apple-touch-icon.png' )['group'] && 'bots' === $get( '/seo-old-picture.jpg' )['group'] );
$ask( '/seo-broken/', get_permalink( $one ) );
$ask( '/seo-broken/', 'https://example.org/' );
$m = $get( '/seo-broken' );
$ok( 'a link on the own website stays the source', 'own' === $m['group'] && 'SEO test page' === $m['source']['title'] && false !== strpos( $m['source']['edit'], 'post=' . $one ), $m );
$R::ignore( array( '/seo-broken/' ) );
$ask( '/seo-broken/' );
$ok( 'ignored: gone and not counted again', null === $get( '/seo-broken' ) && in_array( '/seo-broken', $R::ignored(), true ) );
$R::unignore( '/seo-broken' );
$ask( '/seo-broken/' );
$ok( 'counted again', null !== $get( '/seo-broken' ) && ! in_array( '/seo-broken', $R::ignored(), true ) );
$ask( '/seo-check.png', admin_url( 'admin.php?page=snn-301-redirects' ) );
$ok( 'a check of the screen is no visit', null === $get( '/seo-check.png' ) );
$ask( '/seo-comes-back/' );
$add_post( array( 'post_title' => 'Back', 'post_name' => 'seo-comes-back' ) );
$ok( 'a new page takes its address off the list', null === $get( '/seo-comes-back' ) );

echo "# Weekly mail\n";
$sent = array();
add_filter( 'pre_wp_mail', function ( $null, $mail ) use ( &$sent ) {
	$sent[] = $mail;
	return true;
}, 10, 2 );
$R::save_settings( array( 'mail' => true ) );
$ok( 'planned when it is switched on', (bool) wp_next_scheduled( 'snn_redirects_weekly' ) );
for ( $i = 0; $i < 12; $i++ ) {
	$ask( '/seo-often/' );
	$ask( '/seo-often-bot/', '', $robot );
}
$R::mail();
$ok( 'names what people missed often, not the robots', 1 === count( $sent ) && false !== strpos( $sent[0]['message'], '/seo-often: 12' ) && false === strpos( $sent[0]['message'], 'seo-often-bot' ) && false === strpos( $sent[0]['message'], 'seo-broken' ), $sent );
$R::mail();
$ok( 'nothing new: no mail', 1 === count( $sent ) );
$R::save_settings( array( 'mail' => false ) );
$ok( 'and off again', ! wp_next_scheduled( 'snn_redirects_weekly' ) );
foreach ( $R::missing() as $m ) {
	if ( preg_match( '#^/(seo-|apple-touch)#', $m['path'] ) ) {
		$R::forget( $m['path'] );
	}
}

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
$call = function ( array $body ) {
	$q = new WP_REST_Request( 'POST', '/snn/v1/redirects' );
	array_map( array( $q, 'set_param' ), array_keys( $body ), $body );
	return rest_do_request( $q )->get_data();
};
$call( array( 'do' => 'save', 'from' => '/seo-r2/', 'to' => '/seo-r3/', 'code' => 301 ) );
$d = $call( array( 'do' => 'save', 'from' => '/seo-r1/', 'to' => '/seo-r2/', 'code' => 301 ) );
$ok( 'saving onto a redirect goes straight to its end', '/seo-r3/' === ( $d['straight'] ?? '' ) && '/seo-r3/' === $R::match( '/seo-r1/' )[1], $d['straight'] ?? null );
$ids = array_column( array_filter( $R::all(), fn( $r ) => 0 === strpos( $r['from'], '/seo-r' ) ), 'id' );
$d   = $call( array( 'do' => 'delete', 'ids' => $ids ) );
$ok( 'several deleted at once', 2 === count( $ids ) && ! array_filter( $d['rules'], fn( $r ) => 0 === strpos( $r['from'], '/seo-r' ) ) );
$d = $call( array( 'do' => 'import', 'more' => true, 'rows' => array( array( 'from' => '/seo-i1/', 'to' => '/x/' ), array( 'from' => '/seo-i1/', 'to' => '/y/' ) ) ) );
$ok( 'import in parts', 1 === $d['added'] && 1 === count( $d['errors'] ) && ! isset( $d['rules'] ), $d );
$R::delete( current( array_filter( $R::all(), fn( $r ) => '/seo-i1' === $r['from'] ) )['id'] );
wp_set_current_user( 0 );
$ok( 'closed to visitors', 401 === rest_do_request( new WP_REST_Request( 'GET', '/snn/v1/redirects' ) )->get_status() );
