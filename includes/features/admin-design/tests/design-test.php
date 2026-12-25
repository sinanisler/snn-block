<?php
/**
 * Admin Design without a browser: cleaning, order with new and missing entries, who sees what, the older settings.
 * Only on a scratch site: SNN_WP_LOAD=/path/to/wp-load.php php design-test.php
 */

$load = getenv( 'SNN_WP_LOAD' );
if ( ! $load || ! preg_match( '#-temp/wp-load\.php$#', $load ) ) {
	exit( "Scratch sites only (…-temp).\n" );
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require $load;

$pass = 0;
$fail = 0;
function t( $name, $ok, $got = null ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' ' . wp_json_encode( $got ) ) . "\n";
}
$A    = 'SNN_Admin_Design';
$keep = get_option( $A::OPTION );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );

/* cleaning */
$c = $A::clean( array() );
t( 'nothing in, standard out', $c == $A::defaults(), $c ); // phpcs:ignore Universal.Operators.StrictComparisons -- 160 and 160.0.
$c = $A::clean( array(
	'brand' => array( 'name' => '<b>A</b>', 'logo' => 'javascript:alert(1)', 'menu' => 'red;}', 'active' => '#ABCDEF', 'footer' => '<a href="javascript:x" onclick="y">f</a><script>z</script>' ),
	'menu'  => array( 'size' => array( 'w' => 9999, 'py' => -4, 'fs' => 'x', 'is' => 14 ), 'subs' => 'evil', 'items' => array( 'snn-settings' => array( 'hide' => array( 'administrator' => 'hide', 'editor' => 'block' ) ), 'tools.php' => array( 'name' => ' T ', 'icon' => 'a"b', 'hide' => array( 'administrator' => 'block', 'nobody' => 'hide' ) ), 'index.php' => array( 'hide' => array( 'editor' => 'block' ) ) ), 'links' => array( array( 'id' => 'link-ab"1', 'name' => 'X', 'url' => 'javascript:1' ) ) ),
	'bar'   => array( 'hide' => array( 'my-account', 'wp-logo', 'a"b' ), 'no_admin' => array( 'administrator', 'subscriber', 'x' ) ),
	'dash'  => array( 'mode' => 'own', 'boxes' => array( 'a"b' => 'none', 'c' => array( 'editor', 'x' ), 'd' => 'maybe' ) ),
) );
t( 'colours, addresses, markup', 'A' === $c['brand']['name'] && '' === $c['brand']['logo'] && '' === $c['brand']['menu'] && '#abcdef' === $c['brand']['active'] && ! preg_match( '/script|onclick/', $c['brand']['footer'] ), $c['brand'] );
t( 'sizes stay in their limits', 320.0 === (float) $c['menu']['size']['w'] && 0.0 === (float) $c['menu']['size']['py'] && 14.0 === (float) $c['menu']['size']['fs'] && 'active' === $c['menu']['subs'], $c['menu']['size'] );
t( 'the administrator never loses the settings', ! isset( $c['menu']['items']['snn-settings']['hide']['administrator'] ) && 'block' === $c['menu']['items']['snn-settings']['hide']['editor'] );
t( 'the administrator is never refused a page', 'hide' === $c['menu']['items']['tools.php']['hide']['administrator'] && array( 'administrator' ) === array_keys( $c['menu']['items']['tools.php']['hide'] ), $c['menu']['items'] );
t( 'nobody is refused the dashboard', 'hide' === $c['menu']['items']['index.php']['hide']['editor'] );
t( 'links and icons', 'link-ab1' === $c['menu']['links'][0]['id'] && '' === $c['menu']['links'][0]['url'] && ! isset( $c['menu']['items']['tools.php']['icon'] ), $c['menu'] );
t( 'top bar and roles', array( 'wp-logo', 'ab' ) === $c['bar']['hide'] && array( 'subscriber' ) === $c['bar']['no_admin'], $c['bar'] );
t( 'boxes', array( 'ab' => 'none', 'c' => array( 'editor' ), 'd' => 'all' ) === $c['dash']['boxes'], $c['dash']['boxes'] );
t( 'black or white', '#ffffff' === $A::on( '#14342b' ) && '#000000' === $A::on( '#f5f1e6' ) );

/* order */
$M        = 'SNN_Design_Menu';
$M::$all  = array( 'a' => array( 'cap' => 'read' ), 'a>1' => array( 'from' => 'a' ), 'a>2' => array( 'from' => 'a' ), 'sep' => array( 'div' => 1 ), 'b' => array(), 'c' => array(), 'c>1' => array( 'from' => 'c' ) );
$M::$first = array( 'a' => array( 'a>1', 'a>2' ), 'sep' => array(), 'b' => array(), 'c' => array( 'c>1' ) );
$keys     = fn() => implode( ' ', array_map( fn( $e ) => $e['k'] . ( empty( $e['s'] ) ? '' : '[' . implode( ',', $e['s'] ) . ']' ), $M::tree() ) );
$set      = function ( array $menu ) use ( $A ) {
	$A::save( array( 'menu' => $menu ) );
};
$set( array() );
t( 'without an order: as it was', 'a[a>1,a>2] sep b c[c>1]' === $keys(), $keys() );
$set( array( 'tree' => array( array( 'k' => 'c', 's' => array( 'c>1' ) ), array( 'k' => 'b' ), array( 'k' => 'a', 's' => array( 'a>2', 'a>1' ) ) ) ) );
t( 'own order', 'c[c>1] b a[a>2,a>1]' === $keys(), $keys() );
$set( array( 'tree' => array( array( 'k' => 'c', 's' => array( 'c>1' ) ), array( 'k' => 'gone', 's' => array( 'gone>1' ) ), array( 'k' => 'a', 's' => array( 'a>1' ) ) ) ) );
t( 'new entries beside their old neighbour', 'c[c>1] gone[gone>1] a[a>1,a>2] b' === $keys(), $keys() );
$set( array( 'tree' => array( array( 'k' => 'a>2' ), array( 'k' => 'a', 's' => array( 'a>1', 'b' ) ) ) ) );
t( 'moved out and moved under', 'a>2 a[a>1,b] c[c>1]' === $keys(), $keys() );

/* roles */
$set( array( 'items' => array( 'x' => array( 'hide' => array( 'editor' => 'block', 'author' => 'hide' ) ) ) ) );
$who = function ( array $roles ) use ( $M ) {
	$u        = new WP_User();
	$u->roles = $roles;
	return $M::hidden( 'x', $u );
};
t( 'by role', 'block' === $who( array( 'editor' ) ) && 'hide' === $who( array( 'author' ) ) && '' === $who( array( 'administrator' ) ) );
t( 'two roles: hidden only when both are', '' === $who( array( 'editor', 'administrator' ) ) && 'hide' === $who( array( 'editor', 'author' ) ) );

/* older settings */
$old = array( 'snn_other_settings' => get_option( 'snn_other_settings' ), 'ls_login_custom_text' => get_option( 'ls_login_custom_text' ), 'snn_settings' => get_option( 'snn_settings' ) );
delete_option( $A::OPTION );
update_option( 'snn_other_settings', array( 'disable_dashboard_widgets' => 1, 'dashboard_custom_metabox_content' => 'Hi [x]', 'disable_admin_bar_roles' => array( 'editor' ) ) );
update_option( 'ls_login_custom_text', 'Call' );
update_option( 'snn_settings', array( 'login_logo_url' => 'https://a.test/l.png', 'custom_logo_url' => 'https://a.test' ) );
$A::take_over();
$n = $A::get();
t( 'older settings are taken over', 'own' === $n['dash']['mode'] && 'none' === $n['dash']['boxes']['dashboard_primary'] && 'Hi [x]' === $n['dash']['text'] && array( 'editor' ) === $n['bar']['no_bar'] && 'Call' === $n['login']['text'] && 'https://a.test/l.png' === $n['brand']['logo'] && 'https://a.test' === $n['login']['link'], $n );
$A::save( array() );
$A::take_over();
t( 'only once', '' === $A::get()['login']['text'] );
foreach ( $old + array( $A::OPTION => $keep ) as $k => $v ) {
	false === $v ? delete_option( $k ) : update_option( $k, $v );
}
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
