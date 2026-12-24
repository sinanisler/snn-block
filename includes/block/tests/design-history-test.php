<?php
/**
 * Test of the design history (features/design-history.php). It empties the history and changes the design, then puts the
 * design back: for a scratch site only (its folder must end with -temp), never for a site in use.
 *
 *   SNN_WP_LOAD=/path/to/<name>-temp/wp-load.php php includes/block/tests/design-history-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$wp_load = (string) getenv( 'SNN_WP_LOAD' );
if ( ! preg_match( '#-temp/wp-load\.php$#', $wp_load ) ) {
	echo "Scratch site only (SNN_WP_LOAD=.../<name>-temp/wp-load.php).\n";
	exit( 1 );
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function dh( $ok, $what, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	echo $ok ? '' : 'FAIL ' . $what . ( '' === $detail ? '' : ' | ' . mb_substr( (string) wp_json_encode( $detail ), 0, 600 ) ) . "\n";
}
function dh_rows() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SNN_Design_History::table() );
}
function dh_age( $seconds, $where = '1=1' ) {
	global $wpdb;
	$wpdb->query( 'UPDATE ' . SNN_Design_History::table() . " SET time = DATE_SUB(time, INTERVAL $seconds SECOND) WHERE $where" );
}
function dh_colors( array $set ) {
	$c = array();
	foreach ( $set as $slug => $hex ) {
		$c[] = array( 'slug' => $slug, 'color' => $hex );
	}
	SNN_Global_Styles::patch( array( 'colors' => $c ) );
	return SNN_Design_History::record();
}
function dh_color( $slug ) {
	return array_column( SNN_Global_Styles::get_values()['colors'], 'color', 'slug' )[ $slug ] ?? null;
}
function dh_class( array $rows, array $trash = array() ) {
	return wp_get_ability( 'snn/save-classes' )->execute( array_filter( array( 'classes' => $rows, 'trash' => $trash ) ) );
}
function dh_names() {
	return array_column( SNN_Global_Classes::get()['classes'], 'name' );
}

global $wpdb;
wp_set_current_user( 1 );
$keep = array( get_option( SNN_Global_Styles::OPTION ), get_option( SNN_Global_Classes::OPTION ), get_option( SNN_Custom_Css::OPTION ) );
$page = 0;
array_map( 'delete_option', array( SNN_Global_Styles::OPTION, SNN_Global_Classes::OPTION, SNN_Custom_Css::OPTION ) ); // From a new site's design, whatever the site had.
SNN_Design_History::ready();
SNN_Design_History::record();
$wpdb->query( 'TRUNCATE ' . SNN_Design_History::table() );

try {
	/* Recording. */
	$start = dh_color( 'black' );
	$undo  = dh_colors( array( 'black' => '#000000', 'one' => '#111111' ) );
	dh( $undo > 0 && 2 === dh_rows(), 'the first change keeps the design before it too', dh_rows() );
	dh( 0 === dh_colors( array( 'black' => '#000000', 'one' => '#111111' ) ) && 2 === dh_rows(), 'saving the same design makes no version' );
	$undo2 = dh_colors( array( 'black' => '#000000', 'one' => '#222222' ) );
	$items = SNN_Design_History::items();
	dh( 3 === dh_rows() && 2 === count( $items ) && 2 === $items[0]['steps'], 'two changes close together are one version with two steps', $items );
	dh( $items[0]['now'] && false !== strpos( $items[0]['text'], 'one' ), 'the newest version is marked as now and says what changed', $items[0] );
	dh( 3 === count( SNN_Design_History::items( 50, true ) ), 'the steps can be listed' );
	dh_age( 120 );
	dh_colors( array( 'black' => '#000000', 'one' => '#333333' ) );
	dh( 3 === count( SNN_Design_History::items() ), 'a change two minutes later is a version of its own' );
	$who                          = 'mcp';
	$GLOBALS['snn_mcp_request']   = true;
	$GLOBALS['snn_mcp_token']     = array( 'id' => 'x', 'name' => 'Claude', 'access' => 'write' );
	dh_colors( array( 'black' => '#000000', 'one' => '#444444' ) );
	dh_age( 300 );
	dh_colors( array( 'black' => '#000000', 'one' => '#555555' ) );
	$items = SNN_Design_History::items();
	dh( 4 === count( $items ) && 'mcp' === $items[0]['source'] && 'Claude' === $items[0]['by'] && 2 === $items[0]['steps'], 'an assistant five minutes later is still the same version, with its name', $items[0] );
	dh_age( 400 );
	dh_colors( array( 'black' => '#000000', 'one' => '#666666' ) );
	dh( 5 === count( SNN_Design_History::items() ), 'after ten minutes it is a new one' );
	unset( $GLOBALS['snn_mcp_request'], $GLOBALS['snn_mcp_token'] );

	/* Going back, step by step and whole. */
	$r = SNN_Design_History::restore( $undo2 );
	dh( ! is_wp_error( $r ) && '#111111' === dh_color( 'one' ), 'back to a single step', $r );
	$items = SNN_Design_History::items();
	dh( 'restore' === $items[0]['source'] && $undo2 === $items[0]['restored'] && $items[0]['now'], 'going back is a version too', $items[0] );
	SNN_Design_History::restore( $r['undo'] );
	dh( '#666666' === dh_color( 'one' ), 'and can be undone' );
	$r = SNN_Design_History::restore( $undo );
	dh( null === dh_color( 'one' ) && $start === dh_color( 'black' ), 'back to the very first design', $r );
	$n = dh_rows();
	$r = SNN_Design_History::restore( $undo );
	dh( false === $r['restored'] && dh_rows() === $n, 'going back to what is there does nothing', $r );
	dh( is_wp_error( SNN_Design_History::restore( 999999 ) ), 'a version that is gone is an error' );

	/* Styles, classes and CSS together, and parts. */
	dh_age( 4000 );
	dh_colors( array( 'black' => '#000000', 'brand' => '#aa0000' ) );
	dh_class( array( array( 'name' => 'dh-a', 'set' => array( 'color' => 'var(--brand)', 'gap' => '4px' ) ) ) );
	update_option( SNN_Custom_Css::OPTION, '.dh{color:red}' );
	$named = SNN_Design_History::name_now( 'Before' );
	dh( is_int( $named ), 'the design of now gets a name', $named );
	dh_age( 4000 );
	dh_colors( array( 'black' => '#000000', 'brand' => '#00aa00', 'fresh' => '#0000aa' ) );
	$b = dh_class( array( array( 'name' => 'dh-a', 'set' => array( 'gap' => '9px' ) ), array( 'name' => 'dh-b', 'set' => array( 'color' => 'var(--fresh)' ) ) ) );
	dh( ! empty( $b['undo_version'] ), 'an MCP class change says how to undo it', $b );
	update_option( SNN_Custom_Css::OPTION, '' );
	SNN_Design_History::record();
	$id_b = array_column( SNN_Global_Classes::get()['classes'], 'id', 'name' )['dh-b'];
	$page = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'dh', 'post_content' => serialize_blocks( array( SNN_Native_Tree::block( 'snn/text', array( 'content' => 'x', 'color' => 'var(--fresh)', 'globalClasses' => array( $id_b ) ) ) ) ) ) ) );
	$plan = SNN_Design_History::preview( $named );
	$by   = array_count_values( array_column( $plan['changes'], 'part' ) );
	dh( 2 === ( $by['colors'] ?? 0 ) && 2 === ( $by['classes'] ?? 0 ) && 1 === ( $by['css'] ?? 0 ), 'the comparison names every difference', $plan['changes'] );
	dh( 2 === count( $plan['warnings'] ) && false !== strpos( implode( ' ', $plan['warnings'] ), '--fresh' ) && false !== strpos( implode( ' ', $plan['warnings'] ), 'dh-b' ), 'and warns about a color and a class in use on a page', $plan['warnings'] );
	$plan = SNN_Design_History::preview( $named, array( 'colors' ) );
	dh( false !== strpos( implode( ' ', $plan['warnings'] ), 'classes' ), 'only the colors: a class would lose its color', $plan['warnings'] );
	SNN_Design_History::restore( $named, array( 'colors' ) );
	dh( '#aa0000' === dh_color( 'brand' ) && in_array( 'dh-b', dh_names(), true ) && '' === get_option( SNN_Custom_Css::OPTION ), 'a part alone leaves the rest' );
	$a = wp_get_ability( 'snn/restore-design' )->execute( array( 'version' => $named ) );
	dh( is_wp_error( $a ) && in_array( 'dh-b', dh_names(), true ), 'MCP does nothing while something in use would break', is_wp_error( $a ) ? $a->get_error_message() : $a );
	$a = wp_get_ability( 'snn/restore-design' )->execute( array( 'version' => $named, 'accept_warnings' => true ) );
	$s = SNN_Global_Classes::get();
	dh( ! is_wp_error( $a ) && array( 'dh-a' ) === dh_names() && '4px' === $s['classes'][0]['style']['base']['gap'] && '.dh{color:red}' === get_option( SNN_Custom_Css::OPTION ), 'the whole version is back', $a );
	dh( in_array( $id_b, array_map( function ( $x ) {
		return $x['class']['id'];
	}, $s['trash'] ), true ), 'a class made since then is in the trash, not gone' );
	SNN_Design_History::restore( $a['undo_version'] );
	$s = SNN_Global_Classes::get();
	dh( in_array( 'dh-b', dh_names(), true ) && ! in_array( $id_b, array_map( function ( $x ) {
		return $x['class']['id'];
	}, $s['trash'] ), true ), 'and comes back with the same id when that is undone' );
	dh( array_column( $s['classes'], 'id', 'name' )['dh-b'] === $id_b, 'so the page has it again' );

	/* A change past WordPress. */
	dh_age( 4000 );
	$raw                            = get_option( SNN_Global_Styles::OPTION );
	$raw['colors'][0]['color']      = '#0f0f0f';
	$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $raw ) ), array( 'option_name' => SNN_Global_Styles::OPTION ) );
	wp_cache_flush();
	$n = count( SNN_Design_History::items() );
	SNN_Global_Styles::patch( array( 'typography' => array( 'headings' => array( 'h1' => '5rem' ) ) ) );
	SNN_Design_History::record();
	$n = count( SNN_Design_History::items() ) - $n;
	dh( 2 === $n, 'a change made in the database is kept before the next one', $n );

	/* Fonts. */
	dh_age( 4000 );
	$face = array( array( 'bytes' => 'wOF2' . str_repeat( "\0", 60 ), 'weight' => '400', 'style' => 'normal', 'label' => 'latin' ) );
	snn_font_install( 'History Test', $face );
	$src  = array_column( SNN_Global_Styles::get_values()['fonts'], null, 'slug' )['history-test']['faces'][0]['src'];
	$dir  = wp_get_font_dir();
	$file = $dir['path'] . '/' . basename( $src );
	dh( file_exists( $file ), 'a font is installed', $file );
	SNN_Design_History::record();
	$with = SNN_Design_History::items()[0]['id'];
	dh_age( 4000 );
	SNN_Global_Styles::remove_font( 'history-test' );
	dh( file_exists( $file ) && ! in_array( 'history-test', array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ), true ), 'removing it keeps the file for the history' );
	SNN_Design_History::restore( $with );
	dh( in_array( 'history-test', array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ), true ), 'so the font comes back' );
	SNN_Global_Styles::remove_font( 'history-test' );
	rename( $file, $file . '.away' );
	$plan = SNN_Design_History::preview( $with );
	dh( false !== strpos( implode( ' ', $plan['warnings'] ), 'History Test' ), 'a font whose file is gone is named', $plan['warnings'] );
	rename( $file . '.away', $file );

	/* The limit. */
	for ( $i = 0; $i < 110; $i++ ) {
		dh_age( 4000 );
		dh_colors( array( 'black' => sprintf( '#%06x', $i + 5 ) ) );
	}
	$items = SNN_Design_History::items( 200 );
	dh( SNN_Design_History::MAX + 1 === count( $items ), 'the last ' . SNN_Design_History::MAX . ' stay, and the named one', count( $items ) );
	dh( $named === end( $items )['id'] && 'Before' === end( $items )['name'], 'the named one is the oldest', end( $items ) );
	dh( ! file_exists( $file ), 'the font file went with the last version that had it' );
	$r = SNN_Design_History::restore( $named );
	dh( '#aa0000' === dh_color( 'brand' ), 'and it still works', $r );
	SNN_Design_History::name( $named, '' );
	dh_age( 4000 );
	dh_colors( array( 'black' => '#123123' ) );
	dh( null === SNN_Design_History::get( $named ), 'without its name it goes' );

	/* Rights. */
	$user = wp_insert_user( array( 'user_login' => 'dh-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'user_email' => 'dh@example.test' ) );
	wp_set_current_user( $user );
	foreach ( array( array( 'GET', '' ), array( 'POST', '' ), array( 'GET', '/1' ), array( 'POST', '/1/restore' ) ) as $q ) {
		$req = new WP_REST_Request( $q[0], '/snn/v1/design-history' . $q[1] );
		$req->set_param( 'name', 'x' );
		dh( 403 === rest_do_request( $req )->get_status(), 'an editor may not ' . $q[0] . ' ' . $q[1] );
	}
	wp_set_current_user( 1 );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $user );
	dh( 200 === rest_do_request( new WP_REST_Request( 'GET', '/snn/v1/design-history' ) )->get_status(), 'an admin may' );
	$size = (int) $wpdb->get_var( 'SELECT SUM(LENGTH(data)) FROM ' . SNN_Design_History::table() );
	echo 'size of ' . dh_rows() . ' rows: ' . size_format( $size ) . "\n";
} finally {
	if ( $page ) {
		wp_delete_post( $page, true );
	}
	foreach ( array( SNN_Global_Styles::OPTION, SNN_Global_Classes::OPTION, SNN_Custom_Css::OPTION ) as $i => $option ) {
		false === $keep[ $i ] ? delete_option( $option ) : update_option( $option, $keep[ $i ] );
	}
}
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
