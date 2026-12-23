<?php
/**
 * Login protection, tested with real requests to a real site. ONLY on a scratch site (it changes settings and users):
 * SNN_WP_LOAD=/srv/projects/<name>-temp/wp-load.php php login-test.php     WooCommerce adds its own checks.
 * Uses Cloudflare's public test keys, so the server must reach challenges.cloudflare.com.
 */

$load = (string) getenv( 'SNN_WP_LOAD' );
if ( ! preg_match( '#-temp/wp-load\.php$#', $load ) ) {
	exit( "Only on a scratch site whose folder ends with -temp.\n" );
}
$_SERVER['HTTP_HOST']   = getenv( 'SNN_HOST' ) ?: 'prototype.sinan.im';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $load;
require_once ABSPATH . 'wp-admin/includes/admin.php';
add_filter( 'sanitize_option_snn_security_options', array( 'SNN_Login_Admin', 'sanitize' ) ); // As the settings screen does.

$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond, $show = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond ? '' : ' => ' . substr( (string) wp_json_encode( $show ), 0, 400 ) ) . "\n";
};

const SITE_OK    = '1x00000000000000000000AA';
const SECRET_OK  = '1x0000000000000000000000000000000AA';
const SECRET_NO  = '2x0000000000000000000000000000000AA';
const TOKEN      = 'XXXX.DUMMY.TOKEN.XXXX';
$pw = 'Right-Pass-1!';

$mock = WPMU_PLUGIN_DIR . '/snn-login-test.php';
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( $mock, '<?php if ( isset( $_SERVER["HTTP_X_TEST_REMOTE"] ) ) { $_SERVER["REMOTE_ADDR"] = $_SERVER["HTTP_X_TEST_REMOTE"]; } add_filter( "snn_turnstile_verify_url", function ( $u ) { return get_option( "snn_test_offline" ) ? "http://127.0.0.1:9/" : $u; } ); add_action( "admin_post_nopriv_snn_probe", function () { exit( "FORM OK" ); } );' );
foreach ( array( 'victim' => 'editor', 'shopper' => 'subscriber' ) as $name => $role ) {
	$u = get_user_by( 'login', $name );
	$u ? wp_set_password( $pw, $u->ID ) : wp_insert_user( array( 'user_login' => $name, 'user_pass' => $pw, 'user_email' => $name . '@example.com', 'role' => $role ) );
}
update_option( 'users_can_register', 1 );
$post = wp_insert_post( array( 'post_title' => 'Comments', 'post_status' => 'publish', 'comment_status' => 'open' ) );
$page = wp_insert_post( array( 'post_title' => 'Team', 'post_name' => 'team', 'post_type' => 'page', 'post_status' => 'publish' ) );
register_shutdown_function( function () use ( &$pass, &$fail, $mock, $post, $page ) {
	unlink( $mock );
	wp_delete_post( $post, true );
	wp_delete_post( $page, true );
	update_option( 'snn_security_options', array( 'captcha_type' => 'none' ) );
	foreach ( array( 'snn_test_offline', 'snn_turnstile_ok', 'snn_turnstile_problem', 'snn_login_limit', 'ls_login_redirect_url' ) as $o ) {
		delete_option( $o );
	}
	echo "\n$pass passed, $fail failed\n";
} );

$ip  = '198.51.100.7';
$web = function ( $path, $data = null, array $o = array() ) use ( &$ip ) {
	$c = curl_init( 0 === strpos( $path, 'http' ) ? $path : home_url( $path ) );
	curl_setopt_array( $c, array(
		CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_TIMEOUT => 30,
		CURLOPT_RESOLVE => array( $_SERVER['HTTP_HOST'] . ':443:127.0.0.1' ),
		// Plays the address of the connection; the small plugin above reads it, during this test only.
		CURLOPT_HTTPHEADER => array_merge( array( 'X-Test-Remote: ' . ( $o['ip'] ?? $ip ) ), $o['headers'] ?? array() ),
		CURLOPT_COOKIE => $o['cookie'] ?? 'wordpress_test_cookie=WP%20Cookie%20check',
	) );
	if ( null !== $data ) {
		curl_setopt( $c, CURLOPT_POSTFIELDS, is_array( $data ) ? http_build_query( $data ) : $data );
	}
	$raw  = (string) curl_exec( $c );
	$size = curl_getinfo( $c, CURLINFO_HEADER_SIZE );
	$head = substr( $raw, 0, $size );
	preg_match( '/^location:\s*(\S+)/mi', $head, $m );
	return array( 'code' => curl_getinfo( $c, CURLINFO_RESPONSE_CODE ), 'to' => $m[1] ?? '', 'head' => $head, 'body' => substr( $raw, $size ), 'in' => (bool) preg_match( '/^set-cookie: wordpress_logged_in_[^=]+=[^;\s]{20}/mi', $head ) );
};
$login = function ( array $more = array(), array $o = array() ) use ( $web, $pw ) {
	return $web( $o['path'] ?? '/wp-login.php', $more + array( 'log' => 'victim', 'pwd' => $pw, 'testcookie' => 1 ), $o );
};
$set   = function ( array $options ) {
	delete_option( 'snn_login_limit' );
	delete_option( 'snn_turnstile_ok' );
	delete_option( 'snn_turnstile_problem' );
	delete_option( 'snn_security_options' );
	update_option( 'snn_security_options', $options );
};
$turnstile = array( 'captcha_type' => 'turnstile', 'turnstile_site_key' => SITE_OK, 'turnstile_secret_key' => SECRET_OK );
$fresh     = function () {
	wp_cache_flush();
};
$say       = function ( $r ) {
	return array( $r['code'], $r['to'], preg_match( '#id="login_error"[^>]*>(.*?)</div>#s', $r['body'], $m ) ? trim( wp_strip_all_tags( $m[1] ) ) : '' );
};

echo "# Turnstile\n";
$set( $turnstile );
$r = $web( '/wp-login.php' );
$ok( 'the login page has the widget and the script', false !== strpos( $r['body'], 'data-sitekey="' . SITE_OK ) && false !== strpos( $r['body'], 'turnstile/v0/api.js' ) );
$r = $web( '/' );
$ok( 'the home page does not contact Cloudflare', false === strpos( $r['body'], 'challenges.cloudflare.com' ) );
$r = $login();
$ok( 'keys never proven: nobody is locked out', $r['in'], $say( $r ) );
$r = $login( array( 'cf-turnstile-response' => TOKEN ) );
$fresh();
$ok( 'the first login with a good answer switches the protection on', $r['in'] && 'on' === SNN_Login_Captcha::state(), SNN_Login_Captcha::state() );
$r = $login();
$ok( 'right password without an answer: refused', ! $r['in'] && false !== strpos( $r['body'], 'confirm that you are a person' ), $say( $r ) );
foreach ( array( 'an action in the address' => array( 'path' => '/wp-login.php?action=whatever' ), 'the login of an admin page' => array( 'path' => '/wp-login.php?redirect_to=x&reauth=1' ) ) as $name => $o ) {
	$r = $login( array(), $o );
	$ok( "around it with $name: refused", ! $r['in'], $say( $r ) );
}
$r = $login( array( 'cf-turnstile-response[]' => 'x' ) );
$ok( 'an answer that is a list: refused, no error page', ! $r['in'] && 200 === $r['code'], $say( $r ) );
$r = $login( array( 'cf-turnstile-response' => TOKEN, 'pwd' => 'wrong' ) );
$ok( 'a good answer with a wrong password: refused', ! $r['in'], $say( $r ) );
$xml = function ( $pass ) {
	return '<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value><string>victim</string></value></param><param><value><string>' . $pass . '</string></value></param></params></methodCall>';
};
$r = $web( '/xmlrpc.php', $xml( $pw ), array( 'headers' => array( 'Content-Type: text/xml' ) ) );
$ok( 'XML-RPC with the password: refused', false !== strpos( $r['body'], 'faultCode' ), substr( $r['body'], 0, 300 ) );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
list( $app ) = WP_Application_Passwords::create_new_application_password( get_user_by( 'login', 'victim' )->ID, array( 'name' => 'test' . wp_rand() ) );
$r = $web( '/xmlrpc.php', $xml( $app ), array( 'headers' => array( 'Content-Type: text/xml' ) ) );
$ok( 'XML-RPC with an application password (apps): still works', false !== strpos( $r['body'], 'blogName' ), substr( $r['body'], 0, 300 ) );
$r = $web( '/wp-json/wp/v2/users/me', null, array( 'headers' => array( 'Authorization: Basic ' . base64_encode( 'victim:' . $app ) ) ) );
$ok( 'REST with an application password: still works', 200 === $r['code'], $r['code'] );

$mail = 'new' . wp_rand() . '@example.com';
$r    = $web( '/wp-login.php?action=register', array( 'user_login' => 'bot' . wp_rand(), 'user_email' => $mail ) );
$fresh();
$ok( 'registration without an answer: refused', ! email_exists( $mail ), $say( $r ) );
$r = $web( '/wp-login.php?action=register', array( 'user_login' => 'person' . wp_rand(), 'user_email' => $mail, 'cf-turnstile-response' => TOKEN ) );
$fresh();
$ok( 'registration with an answer: works', (bool) email_exists( $mail ), $say( $r ) );
$key = function () {
	wp_cache_flush();
	return get_user_by( 'login', 'shopper' )->user_activation_key;
};
$was = $key();
$r   = $web( '/wp-login.php?action=lostpassword', array( 'user_login' => 'shopper' ) );
$ok( 'lost password without an answer: refused', $was === $key(), $say( $r ) );
$r = $web( '/wp-login.php?action=lostpassword', array( 'user_login' => 'shopper', 'cf-turnstile-response' => TOKEN ) );
$ok( 'lost password with an answer: works', $was !== $key(), $say( $r ) );
$n = function () use ( $post ) {
	wp_cache_flush();
	return (int) get_comments( array( 'post_id' => $post, 'count' => true, 'status' => 'all' ) );
};
$comment = array( 'comment_post_ID' => $post, 'author' => 'A', 'email' => 'a@example.com' );
$r = $web( '/wp-comments-post.php', $comment + array( 'comment' => 'spam ' . wp_rand() ) );
$ok( 'comment without an answer: refused', 403 === $r['code'] && 0 === $n(), $r['code'] );
$r = $web( '/wp-comments-post.php', $comment + array( 'comment' => 'hello ' . wp_rand(), 'cf-turnstile-response' => TOKEN ) );
$ok( 'comment with an answer: works', 302 === $r['code'] && 1 === $n(), $r['code'] );

update_option( 'snn_test_offline', 1 );
$r = $login( array( 'cf-turnstile-response' => TOKEN ) );
$ok( 'Cloudflare is down: the owner still gets in', $r['in'], $say( $r ) );
$r = $login();
$ok( 'Cloudflare is down, no answer sent: refused', ! $r['in'], $say( $r ) );
$r = $web( '/wp-comments-post.php', $comment + array( 'comment' => 'down ' . wp_rand(), 'cf-turnstile-response' => TOKEN ) );
$ok( 'Cloudflare is down: comments wait', 403 === $r['code'], $r['code'] );
delete_option( 'snn_test_offline' );

$set( array( 'turnstile_secret_key' => SECRET_NO ) + $turnstile );
update_option( 'snn_turnstile_ok', md5( SITE_OK . '|' . SECRET_NO ) );
$r = $login( array( 'cf-turnstile-response' => TOKEN ) );
$ok( 'Cloudflare says the answer is false: refused', ! $r['in'], $say( $r ) );
$set( array( 'turnstile_secret_key' => 'changed-at-cloudflare' ) + $turnstile );
update_option( 'snn_turnstile_ok', md5( SITE_OK . '|changed-at-cloudflare' ) );
$r = $login( array( 'cf-turnstile-response' => TOKEN ) );
$fresh();
$ok( 'the secret key is no longer valid: in, and the screen says so', $r['in'] && 'untested' === SNN_Login_Captcha::state() && 'secret' === get_option( 'snn_turnstile_problem' ), $say( $r ) );

echo "# Simple question\n";
$set( array( 'captcha_type' => 'math' ) );
$ask = function ( $path = '/wp-login.php' ) use ( $web ) {
	$r = $web( $path );
	preg_match( '/What is (\d) \+ (\d)\?/', $r['body'], $q );
	preg_match( '/name="snn_math_id" value="([^"]+)"/', $r['body'], $i );
	return array( 'snn_math' => (string) ( ( $q[1] ?? 0 ) + ( $q[2] ?? 0 ) ), 'snn_math_id' => $i[1] ?? '', 'snn_hp' => '' );
};
$a = $ask();
$ok( 'question on the page, with a label', '' !== $a['snn_math_id'] );
$r = $login( $a );
$ok( 'right answer: in', $r['in'], $say( $r ) );
$r = $login( $a );
$ok( 'the same answer a second time: refused', ! $r['in'], $say( $r ) );
$r = $login( array( 'js_enabled' => 'yes', 'math_captcha' => 1, 'captcha_solution' => 1 ) );
$ok( 'the old trick (own answer, own solution): refused', ! $r['in'], $say( $r ) );
$a             = $ask();
$a['snn_math'] = (string) ( $a['snn_math'] + 1 );
$r             = $login( $a );
$ok( 'wrong answer: refused', ! $r['in'], $say( $r ) );
$a = $ask();
$r = $login( array( 'snn_math_id' => preg_replace( '/^\d+/', (string) ( time() + 5 ), $a['snn_math_id'] ) ) + $a );
$ok( 'changed time in the question: refused', ! $r['in'], $say( $r ) );
$r = $login( array( 'snn_hp' => 'http://spam' ) + $ask() );
$ok( 'the hidden trap field filled in: refused', ! $r['in'], $say( $r ) );
$r = $login();
$ok( 'nothing sent: refused', ! $r['in'], $say( $r ) );
$was = $key();
$web( '/wp-login.php?action=lostpassword', array( 'user_login' => 'shopper' ) );
$ok( 'lost password without an answer: refused', $was === $key() );
$web( '/wp-login.php?action=lostpassword', array( 'user_login' => 'shopper' ) + $ask( '/wp-login.php?action=lostpassword' ) );
$ok( 'lost password with an answer: works', $was !== $key() );

echo "# Limit\n";
$limit = array( 'captcha_type' => 'none', 'enable_limit_login' => '1', 'max_login_attempts' => 3, 'login_reset_time' => 2 );
$set( $limit );
$r = $login( array( 'pwd' => 'wrong' ) );
$ok( 'says how many tries are left', false !== strpos( $r['body'], '2 more tries' ), $say( $r ) );
$login( array( 'pwd' => 'wrong' ) );
$login( array( 'pwd' => 'wrong' ) );
$r = $login();
$ok( 'three wrong passwords: the right one no longer helps', ! $r['in'] && false !== strpos( $r['body'], '2 hours' ), $say( $r ) );
$r = $login( array(), array( 'ip' => '198.51.100.8' ) );
$ok( 'another visitor is not affected', $r['in'], $say( $r ) );
$r = $web( '/xmlrpc.php', $xml( $pw ), array( 'headers' => array( 'Content-Type: text/xml' ) ) );
$ok( 'blocked in XML-RPC too', false !== strpos( $r['body'], 'faultCode' ) );
$cf = function ( $visitor ) {
	return array( 'ip' => '172.69.109.5', 'headers' => array( 'CF-Connecting-IP: ' . $visitor ) );
};
for ( $i = 0; $i < 3; $i++ ) {
	$login( array( 'pwd' => 'wrong' ), $cf( '203.0.113.50' ) );
}
$r = $login( array(), $cf( '203.0.113.50' ) );
$ok( 'behind Cloudflare: the attacker is blocked', ! $r['in'], $say( $r ) );
$r = $login( array(), $cf( '203.0.113.51' ) );
$ok( 'behind Cloudflare: a neighbour on the same Cloudflare server gets in', $r['in'], $say( $r ) );
$r = $login( array(), array( 'headers' => array( 'CF-Connecting-IP: 203.0.113.99' ) ) );
$ok( 'a made-up Cloudflare header does not free a blocked address', ! $r['in'], $say( $r ) );
for ( $i = 0; $i < 3; $i++ ) {
	$login( array( 'pwd' => 'wrong' ), array( 'ip' => '2001:db8:1:2::' . $i ) );
}
$r = $login( array(), array( 'ip' => '2001:db8:1:2:aaaa::1' ) );
$ok( 'IPv6: changing the second half of the address does not help', ! $r['in'], $say( $r ) );

$seen = function ( $remote, $forwarded = null, $cf = null ) {
	$keep = $_SERVER;
	$_SERVER['REMOTE_ADDR'] = $remote;
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
	null === $forwarded || $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
	null === $cf || $_SERVER['HTTP_CF_CONNECTING_IP'] = $cf;
	$ip      = SNN_Login_Limit::client_ip();
	$_SERVER = $keep;
	return $ip;
};
foreach ( array(
	array( 'direct visitor', array( '203.0.113.5' ), '203.0.113.5' ),
	array( 'direct visitor with made-up headers', array( '203.0.113.5', '1.1.1.1', '2.2.2.2' ), '203.0.113.5' ),
	array( 'proxy on this server: its own entry, not the one the visitor sent', array( '127.0.0.1', '9.9.9.9, 203.0.113.6' ), '203.0.113.6' ),
	array( 'proxy on this server behind Cloudflare', array( '10.0.0.2', '9.9.9.9, 172.71.160.9', '203.0.113.7' ), '203.0.113.7' ),
	array( 'Cloudflare by IPv6', array( '2606:4700::1', null, '2001:db8::5' ), '2001:db8::5' ),
	array( 'just outside of Cloudflare', array( '172.80.0.1', null, '203.0.113.8' ), '172.80.0.1' ),
	array( 'Cloudflare with a broken header', array( '172.69.1.1', null, 'x<script>' ), '172.69.1.1' ),
	array( 'nothing known', array( '' ), '' ),
) as $case ) {
	$ok( 'address of a ' . $case[0], $case[2] === $seen( ...$case[1] ), $seen( ...$case[1] ) );
}

$set( array( 'max_login_attempts' => 50 ) + $limit );
$multi = curl_multi_init();
$all   = array();
for ( $i = 0; $i < 20; $i++ ) {
	$c = curl_init( home_url( '/wp-login.php' ) );
	curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_RESOLVE => array( $_SERVER['HTTP_HOST'] . ':443:127.0.0.1' ), CURLOPT_HTTPHEADER => array( 'X-Test-Remote: 198.51.100.77' ), CURLOPT_POSTFIELDS => 'log=victim&pwd=wrong' ) );
	curl_multi_add_handle( $multi, $c );
	$all[] = $c;
}
do {
	curl_multi_exec( $multi, $run );
	curl_multi_select( $multi );
} while ( $run );
$fresh();
$ok( '20 wrong passwords at the same moment: all 20 count', 20 === ( get_option( 'snn_login_limit' )['198.51.100.77']['n'] ?? 0 ), get_option( 'snn_login_limit' ) );
$set( $limit );
$login( array( 'pwd' => 'wrong' ) );
$login();
$fresh();
$ok( 'a right password clears the count', ! get_option( 'snn_login_limit' ), get_option( 'snn_login_limit' ) );
update_option( 'snn_login_limit', array( $ip => array( 'n' => 3, 't' => time() - 8000, 'b' => time() - 1 ) ), false );
$r = $login();
$ok( 'time over: in again', $r['in'], $say( $r ) );
$set( array( 'captcha_type' => 'turnstile' ) + $turnstile + $limit );
update_option( 'snn_turnstile_ok', md5( SITE_OK . '|' . SECRET_OK ) );
for ( $i = 0; $i < 4; $i++ ) {
	$login();
}
$fresh();
$ok( 'a missing Turnstile answer is not counted as a wrong password', ! get_option( 'snn_login_limit' ), get_option( 'snn_login_limit' ) );

if ( class_exists( 'WooCommerce' ) ) {
	echo "# WooCommerce\n";
	$account = get_permalink( wc_get_page_id( 'myaccount' ) );
	update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
	update_option( 'woocommerce_registration_generate_password', 'no' );
	update_option( 'woocommerce_coming_soon', 'no' );
	$form = function ( $name, $url ) use ( $web ) {
		return preg_match( '/name="' . $name . '" value="([^"]+)"/', $web( $url )['body'], $m ) ? $m[1] : '';
	};
	$in   = function ( array $more = array() ) use ( $web, $form, $account, $pw ) {
		return $web( $account, $more + array( 'username' => 'shopper', 'password' => $pw, 'login' => 'Log in', 'woocommerce-login-nonce' => $form( 'woocommerce-login-nonce', $account ) ) );
	};
	wp_set_password( $pw, get_user_by( 'login', 'shopper' )->ID );
	$ok( 'the account page has the widget twice (login, register)', 2 === substr_count( $web( $account )['body'], 'class="cf-turnstile"' ), substr_count( $web( $account )['body'], 'class="cf-turnstile"' ) );
	$ok( 'login without an answer: refused', ! $in()['in'] );
	$ok( 'login with an answer: works', $in( array( 'cf-turnstile-response' => TOKEN ) )['in'] );
	$reg = function ( $mail, array $more = array() ) use ( $web, $form, $account ) {
		$web( $account, $more + array( 'email' => $mail, 'password' => 'Long-Pass-99!x', 'register' => 'Register', 'woocommerce-register-nonce' => $form( 'woocommerce-register-nonce', $account ) ) );
		wp_cache_flush();
		return (bool) email_exists( $mail );
	};
	$ok( 'registration without an answer: refused', ! $reg( 'w' . wp_rand() . '@example.com' ) );
	$ok( 'registration with an answer: works', $reg( 'w' . wp_rand() . '@example.com', array( 'cf-turnstile-response' => TOKEN ) ) );
	$lost = function ( array $more = array() ) use ( $web, $form ) {
		$url = wc_lostpassword_url();
		$web( $url, $more + array( 'user_login' => 'shopper', 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $form( 'woocommerce-lost-password-nonce', $url ) ) );
	};
	$was = $key();
	$lost();
	$ok( 'lost password without an answer: refused', $was === $key() );
	$lost( array( 'cf-turnstile-response' => TOKEN ) );
	$ok( 'lost password with an answer: works', $was !== $key() );
	$set( $limit );
	update_option( 'snn_login_limit', array( $ip => array( 'n' => 3, 't' => time(), 'b' => time() + 600 ) ), false );
	$ok( 'a blocked address cannot use the account page', ! $in()['in'] );
}

echo "# Hidden login address\n";
$set( array( 'captcha_type' => 'none', 'enable_custom_login_url' => '1', 'custom_login_slug' => 'my-door' ) );
$r = $web( '/my-door/' );
$ok( 'the new address shows the login, not "not found"', 200 === $r['code'] && false !== strpos( $r['body'], 'id="loginform"' ), $r['code'] );
$r = $login( array(), array( 'path' => '/my-door/' ) );
$ok( 'login works there', $r['in'], $say( $r ) );
foreach ( array( '/wp-login.php', '/wp-admin/', '/login', '/login/', '/admin', '/dashboard/' ) as $path ) {
	$r = $web( $path );
	$ok( "$path does not give it away", false === strpos( $r['to'] . $r['body'], 'my-door' ), array( $r['code'], $r['to'] ) );
}
$r = $web( '/wp-admin/admin-post.php?action=snn_probe' );
$ok( 'forms of visitors through admin-post.php work', 'FORM OK' === $r['body'], array( $r['code'], $r['to'] ) );
$ok( 'a new page cannot take this address', 'my-door' !== wp_unique_post_slug( 'my-door', 0, 'publish', 'page', 0 ) );
$slug = function ( $value ) {
	global $wp_settings_errors;
	$wp_settings_errors = array();
	update_option( 'snn_security_options', array( 'captcha_type' => 'none', 'enable_custom_login_url' => '1', 'custom_login_slug' => $value ) );
	return array( get_option( 'snn_security_options' )['custom_login_slug'], count( get_settings_errors( 'snn_security_options' ) ) );
};
foreach ( array( 'team' => 'a page', 'wp-admin' => 'WordPress', 'login' => 'a well-known address', 'de' => 'a language' ) as $value => $what ) {
	$ok( "address of $what: refused, the old one stays", array( 'my-door', 1 ) === $slug( $value ), $slug( $value ) );
}
$ok( 'a free address is taken', array( 'side-door', 0 ) === $slug( 'Side Door!' ) || array( 'sidedoor', 0 ) === $slug( 'Side Door!' ), $slug( 'Side Door!' ) );

echo "# Settings and redirect\n";
$set( $turnstile );
update_option( 'snn_security_options', array( 'turnstile_secret_key' => '' ) + $turnstile );
$ok( 'an empty secret field keeps the saved key', SECRET_OK === get_option( 'snn_security_options' )['turnstile_secret_key'] );
$same = get_option( 'snn_security_options' );
$ok( 'cleaning twice changes nothing', SNN_Login_Admin::sanitize( $same ) === $same );
$ok( 'settings of the other fields stay', isset( SNN_Login_Admin::sanitize( array( 'disable_xmlrpc' => '1', 'disabled_rest_endpoints' => array( '/x' ) ) )['disabled_rest_endpoints'] ) );
$set( array( 'captcha_type' => 'none' ) );
update_option( 'ls_login_redirect_url', home_url( '/team/' ) );
$r = $login( array( 'redirect_to' => admin_url() ) );
$ok( 'fixed address after a normal login', home_url( '/team/' ) === $r['to'], $r['to'] );
$r = $login( array( 'redirect_to' => admin_url( 'edit.php' ) ) );
$ok( 'whoever opened a link gets to that page', admin_url( 'edit.php' ) === $r['to'], $r['to'] );
delete_option( 'ls_login_redirect_url' );
update_option( 'snn_settings', array( 'login_logo_url' => '', 'custom_logo_url' => '' ) );
$ok( 'an empty logo link leads to the home page', home_url( '/' ) === apply_filters( 'login_headerurl', '' ), apply_filters( 'login_headerurl', '' ) );
