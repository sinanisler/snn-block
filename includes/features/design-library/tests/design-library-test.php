<?php
/**
 * Test: design presets, patterns, Website Setup and their MCP tools. Changes the website: only on a scratch site.
 * Run as www-data: SNN_WP_LOAD=/path/wp-load.php php includes/features/design-library/tests/design-library-test.php
 */
$_SERVER += array( 'HTTP_HOST' => 'blocks.local', 'SERVER_NAME' => 'blocks.local', 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET' );
require getenv( 'SNN_WP_LOAD' );
if ( false === strpos( ABSPATH, 'temp' ) ) {
	exit( "Only on a scratch site.\n" );
}
$pass = 0; $fail = 0;
function ok( $t, $v, $x = '' ) { global $pass, $fail; $v ? ++$pass : ++$fail; if ( ! $v ) { echo "FAIL $t [" . mb_substr( is_scalar( $x ) ? (string) $x : wp_json_encode( $x ), 0, 400 ) . "]\n"; } }
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0];
wp_set_current_user( $admin );
$state = function () {
	wp_cache_flush(); SNN_Global_Classes::flush();
	$c = get_option( SNN_Global_Classes::OPTION, null ); if ( is_array( $c ) ) { unset( $c['log'] ); }
	return md5( serialize( array( get_option( SNN_Global_Styles::OPTION, null ), $c, array_map( 'get_option', array( 'blogname', 'show_on_front', 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ) ), wp_list_pluck( get_posts( array( 'post_type' => array( 'page', 'wp_template_part' ), 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'ID' ) ), 'post_content', 'ID' ) ) ) );
};
SNN_Setup::undo(); delete_option( SNN_Setup::OPTION );
$styles0 = get_option( SNN_Global_Styles::OPTION, null ); $classes0 = get_option( SNN_Global_Classes::OPTION, null );
$put = function ( $o, $v ) { null === $v ? delete_option( $o ) : update_option( $o, $v ); SNN_Global_Classes::flush(); };

// Presets
foreach ( SNN_Design_Kit::grounds() as $g => $x ) {
	foreach ( array_merge( array_column( SNN_Design_Kit::palettes(), 1 ), array( '#ffffff', '#000000', '#ffff00', '#808080', '#0e1016' ) ) as $hex ) {
		$c = SNN_Design_Kit::colors( array( 'ground' => $g, 'primary' => $hex ) );
		$low = min( array_map( fn( $p ) => SNN_Design_Kit::contrast( $c[ $p[0] ], $c[ $p[1] ] ), array( array( 'text', 'background' ), array( 'text', 'surface' ), array( 'text-soft', 'background' ), array( 'text-soft', 'surface' ), array( 'primary-text', 'background' ), array( 'primary-text', 'surface' ), array( 'on-primary', 'primary' ), array( 'on-dark', 'dark' ) ) ) );
		ok( "readable: $g $hex", $low >= 4.5, $low );
		ok( "button is seen: $g $hex", SNN_Design_Kit::contrast( $c['primary'], $c['background'] ) >= ( 'dark' === $g ? 2.9 : 1.25 ), $c );
	}
}
$lost = array();
foreach ( SNN_Design_Kit::pairs() as $pair => $x ) { foreach ( SNN_Design_Kit::TEXT as $text => $y ) { foreach ( SNN_Design_Kit::SPACE as $space => $z ) { foreach ( SNN_Design_Kit::SHAPE as $shape => $w ) {
	$want = SNN_Design_Kit::values( compact( 'pair', 'text', 'space', 'shape' ) );
	$got  = SNN_Setup::preview_values( SNN_Design_Kit::clean( compact( 'pair', 'text', 'space', 'shape' ) ) );
	foreach ( $want['variables'] as $v ) { if ( ( array_column( $got['variables'], 'value', 'name' )[ $v['name'] ] ?? '' ) !== $v['value'] ) { $lost[] = $v['name']; } }
	foreach ( $want['blocks'] as $b => $set ) { foreach ( $set as $k => $v ) { if ( ( $got['blocks'][ $b ][ $k ] ?? '' ) !== $v ) { $lost[] = "$pair $b.$k"; } } }
} } } }
ok( 'Global styles keep every value', ! $lost, array_unique( $lost ) );
ok( 'wrong choices become the start', SNN_Design_Kit::START === SNN_Design_Kit::clean( array( 'ground' => 'x', 'primary' => 'red;}', 'pair' => array( 1 ), 'text' => 5 ) ) );

// Only what is missing
$put( SNN_Global_Classes::OPTION, array( 'classes' => array( array( 'id' => 'mine01', 'name' => 'card', 'style' => array( 'base' => array( 'color' => '#123456' ) ) ) ), 'categories' => array() ) );
SNN_Global_Styles::save( array( 'colors' => array( array( 'slug' => 'primary', 'color' => '#123456' ), array( 'slug' => 'mine', 'color' => '#abcdef' ) ) ) + SNN_Global_Styles::get_values() );
ok( 'not ready before', ! SNN_Design_Kit::ready() ); ok( 'touched', ! SNN_Design_Kit::untouched() );
ok( 'skip on a website with a design', array( 'fresh' => false ) === SNN_Setup::skip() );
$col = array_column( SNN_Global_Styles::get_values()['colors'], 'color', 'slug' );
ok( 'own colors stay', '#123456' === $col['primary'] && '#abcdef' === $col['mine'], $col ); ok( 'missing ones came', isset( $col['surface'], $col['on-dark'] ) );
ok( 'own class stays', '#123456' === SNN_Global_Classes::by_id()['mine01']['style']['base']['color'] ); ok( 'ready after', SNN_Design_Kit::ready() );

// Patterns
foreach ( SNN_Patterns::all() as $id => $p ) {
	foreach ( SNN_Patterns::TONES as $tone ) {
		$m = SNN_Patterns::markup( SNN_Patterns::nodes( $id, SNN_Patterns_Content::section( $p[3], 'bakery' ), $tone ) );
		ok( "$id $tone", ! is_wp_error( $m ) && false === strpos( $m, 'wp:core' ), is_wp_error( $m ) ? $m->get_error_message() : '' );
	}
	ok( "$id: no fixed color", ! is_wp_error( $m ) && ! preg_match( '/#[0-9a-f]{6}\b/i', $m ) );
	$e = SNN_Patterns::markup( SNN_Patterns::nodes( $id, array() ) );
	ok( "$id: without content", ! is_wp_error( $e ), is_wp_error( $e ) ? $e->get_error_message() : '' );
	$q = SNN_Patterns::markup( SNN_Patterns::nodes( $id, array( 'title' => '"Quotes" -- & <em>more</em> \\u0022 \\n', 'text' => "Müller's", 'items' => array( array( 'A "b"', 'c' ) ) ) ) );
	ok( "$id: difficult texts come back", ! is_wp_error( $q ) && serialize_blocks( parse_blocks( $q ) ) === $q );
}
ok( 'unknown pattern', array() === SNN_Patterns::nodes( 'nope', array() ) );
$r = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/block-patterns/patterns' ) )->get_data();
ok( '30 in the inserter', 30 === count( array_filter( $r, fn( $x ) => 0 === strpos( $x['name'], 'snn-library/' ) ) ) );

// The setup
$put( SNN_Global_Styles::OPTION, null ); $put( SNN_Global_Classes::OPTION, null );
$before = $state();
$in     = array( 'trade' => 'law', 'goal' => 'bookings', 'name' => 'Müller & "Söhne"', 'design' => 'classic', 'pages' => SNN_Setup::PAGES, 'off' => array(), 'details' => array( 'phone' => '+49 (40) 12 34', 'email' => 'a@example.com', 'address' => 'Weg 1, 20095 Hamburg' ) );
$c      = SNN_Setup::clean( array( 'trade' => array(), 'name' => '<script>x</script>Name', 'layouts' => array( 'hero' => 'cta-row' ), 'tones' => array( 'hero' => 'pink' ), 'pages' => array( 'about', 'evil' ), 'details' => array( 'email' => 'no' ) ) );
ok( 'choices are cleaned', 'business' === $c['trade'] && 'Name' === $c['name'] && 'hero-split' === $c['layouts']['hero'] && ! $c['tones'] && array( 'about' ) === $c['pages'] && '' === $c['details']['email'], $c );
$done = SNN_Setup::apply( $in );
ok( 'made', is_array( $done ), is_wp_error( $done ) ? $done->get_error_message() : '' );
$log = get_option( SNN_Setup::OPTION ); $ids = $log['pages'];
ok( 'start page', 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $ids['home'] && (int) get_option( 'page_for_posts' ) === $ids['blog'] );
foreach ( $ids as $p => $id ) { $t = get_post( $id )->post_content; $b = parse_blocks( $t ); ok( "$p: clean blocks", serialize_blocks( $b ) === $t && ! preg_match( '/wp:(?!snn\/)[a-z]/', $t ) ); $h = do_blocks( $t ); ok( "$p: no link to nowhere", ! preg_match( '/href="(#|)"/', $h ) ); if ( 'blog' !== $p ) { ok( "$p: one h1", 1 === substr_count( $h, '<h1' ), substr_count( $h, '<h1' ) ); } }
ok( 'imprint is public with the details', 'publish' === get_post_status( $ids['imprint'] ) && false !== strpos( do_blocks( get_post( $ids['imprint'] )->post_content ), 'Weg 1' ) );
ok( 'phone link', false !== strpos( do_blocks( get_post( $ids['contact'] )->post_content ), 'tel:+49401234' ) );
ok( 'pictures are in the media library', false === strpos( get_post( $ids['home'] )->post_content, 'design-library' ) && false !== strpos( get_post( $ids['home'] )->post_content, 'imageId' ) );
ok( 'fonts are on the website', array( 'besley', 'manrope' ) === array_values( array_intersect( array( 'besley', 'manrope' ), array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ) ) ) );
ok( 'header is ours', false !== strpos( get_block_template( get_stylesheet() . '//header', 'wp_template_part' )->content, 'main-menu' ) );
$again = SNN_Setup::apply( array( 'trade' => 'bakery' ) );
ok( 'a second run replaces the first', is_array( $again ) && 'trash' === get_post_status( $ids['home'] ) && 'draft' === get_post_status( get_option( SNN_Setup::OPTION )['pages']['imprint'] ) );
$photos = count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_snn_library_photo', 'numberposts' => -1 ) ) ); // phpcs:ignore
SNN_Setup::apply( array( 'trade' => 'bakery' ) );
ok( 'photos are made once', $photos === count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_snn_library_photo', 'numberposts' => -1 ) ) ) ); // phpcs:ignore
ok( 'taken back', SNN_Setup::undo() ); ok( 'all as before', $before === $state() ); ok( 'nothing more to take back', ! SNN_Setup::undo() );
$stop = function ( $empty, $a ) { return 'page' === $a['post_type'] && in_array( $a['post_name'], array( 'contact', 'kontakt' ), true ) ? true : $empty; };
add_filter( 'wp_insert_post_empty_content', $stop, 10, 2 ); $x = SNN_Setup::apply( $in ); remove_filter( 'wp_insert_post_empty_content', $stop, 10 );
ok( 'a broken run says so and leaves nothing', is_wp_error( $x ) && $before === $state(), $x );
ok( 'skip on an untouched website', array( 'fresh' => true ) === SNN_Setup::skip() && SNN_Design_Kit::ready() );

// Taking back leaves alone what a person made after the setup
$put( SNN_Global_Styles::OPTION, null ); $put( SNN_Global_Classes::OPTION, null ); delete_option( SNN_Setup::OPTION );
$opts = array(); foreach ( array( 'blogname', 'show_on_front', 'page_on_front', 'page_for_posts' ) as $o ) { $opts[ $o ] = get_option( $o ); }
$mine = array( 'trade' => 'law', 'name' => 'Later', 'details' => array( 'phone' => '1', 'email' => 'a@example.com', 'address' => 'x' ) );
SNN_Setup::apply( $mine );
$c = SNN_Global_Classes::get(); $c['classes'][] = array( 'id' => 'later1', 'name' => 'made-later', 'style' => array( 'base' => array( 'color' => '#111111' ) ) ); SNN_Global_Classes::save( $c ); SNN_Global_Classes::flush();
$v = SNN_Global_Styles::get_values(); $v['colors'][] = array( 'slug' => 'later-color', 'color' => '#abcdef' ); $v['variables'][] = array( 'name' => 'later-var', 'value' => '3px', 'category' => '' ); SNN_Global_Styles::save( $v );
$pg = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Mine' ) ); update_option( 'page_on_front', $pg ); update_option( 'blogname', 'New name' );
SNN_Setup::undo(); $v = SNN_Global_Styles::get_values(); $names = array_column( SNN_Global_Classes::get()['classes'], 'name' );
ok( 'a class made later stays, ours go', array( 'made-later' ) === array_values( $names ), $names );
ok( 'a color and a variable made later stay', in_array( 'later-color', array_column( $v['colors'], 'slug' ), true ) && in_array( 'later-var', array_column( $v['variables'], 'name' ), true ) && ! in_array( 'on-dark', array_column( $v['colors'], 'slug' ), true ) );
ok( 'start page and title chosen later stay', (int) get_option( 'page_on_front' ) === $pg && 'page' === get_option( 'show_on_front' ) && 'New name' === get_option( 'blogname' ) );
foreach ( $opts as $o => $x ) { update_option( $o, $x ); } wp_delete_post( $pg, true ); $put( SNN_Global_Styles::OPTION, null ); $put( SNN_Global_Classes::OPTION, null );
SNN_Setup::apply( array( 'goal' => 'sell', 'pages' => array( 'about' ) ) + $mine ); $h = get_post( (int) get_option( 'page_on_front' ) )->post_content; SNN_Setup::undo();
ok( 'label of the button fits its address', false !== strpos( $h, 'mailto:a@example.com' ) && false === strpos( $h, SNN_Patterns_Content::common()['goals']['sell'] ) );
SNN_Setup::apply( array( 'pages' => array( 'about' ) ) ); $h = get_post( (int) get_option( 'page_on_front' ) )->post_content; SNN_Setup::undo(); ok( 'no button that leads nowhere', false === strpos( $h, '"#"' ) );
$low = array(); foreach ( SNN_Design_Kit::grounds() as $g => $x ) { for ( $i = 0; $i < 4096; $i += 7 ) { $hex = sprintf( '#%1$x%1$x%2$x%2$x%3$x%3$x', $i >> 8, $i >> 4 & 15, $i & 15 ); $c = SNN_Design_Kit::colors( array( 'ground' => $g, 'primary' => $hex ) ); if ( SNN_Design_Kit::contrast( $c['on-primary'], $c['primary'] ) < 4.5 ) { $low[] = $hex; } } } ok( 'button text can be read on every main color', ! $low, $low );

// Rights
$post = function ( $d ) { $q = new WP_REST_Request( 'POST', '/snn/v1/setup' ); foreach ( $d as $k => $v ) { $q->set_param( $k, $v ); } return rest_do_request( $q ); };
ok( 'css for an administrator', false !== strpos( $post( array( 'do' => 'css', 'choices' => $in ) )->get_data()['css'], '--primary' ) );
wp_set_current_user( 0 ); ok( 'no visitor', 401 === $post( array( 'do' => 'undo' ) )->get_status() );
$ed = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) ); wp_set_current_user( $ed );
ok( 'no editor', 403 === $post( array( 'do' => 'apply' ) )->get_status() ); wp_set_current_user( $admin );
require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $ed );

// MCP
if ( function_exists( 'wp_get_ability' ) && wp_get_ability( 'snn/list-patterns' ) ) {
	$do = fn( $n, $i ) => wp_get_ability( $n )->execute( $i );
	$l  = $do( 'snn/list-patterns', array( 'find' => 'prices' ) ); ok( 'find patterns', 2 === count( $l['patterns'] ), array_column( $l['patterns'], 'pattern' ) );
	$pg = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Library test' ) );
	$a  = $do( 'snn/insert-pattern', array( 'post_id' => $pg, 'pattern' => 'services-cards', 'content' => array( 'title' => 'Three things', 'items' => array( array( 'One', 'a' ), array( 'Two', 'b' ) ) ), 'tone' => 'dark' ) );
	ok( 'insert', ! is_wp_error( $a ) && false !== strpos( get_post( $pg )->post_content, 'Three things' ), is_wp_error( $a ) ? $a->get_error_message() : '' );
	ok( 'wrong content is refused', is_wp_error( $do( 'snn/insert-pattern', array( 'post_id' => $pg, 'pattern' => 'services-cards', 'content' => array( 'headline' => 'x' ) ) ) ) );
	ok( 'wrong items are refused', is_wp_error( $do( 'snn/insert-pattern', array( 'post_id' => $pg, 'pattern' => 'services-cards', 'content' => array( 'items' => array( 'x' ) ) ) ) ) );
	$was = SNN_Global_Styles::get_values()['colors'];
	$d   = $do( 'snn/apply-design', array( 'palette' => 'forest', 'pair' => 'strong' ) );
	ok( 'apply design', ! is_wp_error( $d ) && '#2c6e49' === array_column( SNN_Global_Styles::get_values()['colors'], 'color', 'slug' )['primary'], is_wp_error( $d ) ? $d->get_error_message() : $d );
	$d2 = $do( 'snn/apply-design', array( 'shape' => 'round' ) ); ok( 'the rest stays', '#2c6e49' === $d2['design']['primary'] && 'strong' === $d2['design']['pair'], $d2 );
	ok( 'unknown value is refused', is_wp_error( $do( 'snn/apply-design', array( 'pair' => 'comic' ) ) ) );
	$u = $do( 'snn/restore-design', array( 'version' => $d['undo_version'], 'accept_warnings' => true ) ); ok( 'undo_version goes back', ! is_wp_error( $u ) && $was === SNN_Global_Styles::get_values()['colors'], is_wp_error( $u ) ? $u->get_error_message() : '' );
	foreach ( SNN_Patterns::all() as $id => $p ) {
		$ex = SNN_Patterns_Content::example( $p[3] ); $r = $do( 'snn/insert-pattern', array( 'post_id' => $pg, 'pattern' => $id, 'dry_run' => true, 'content' => $ex ) ); ok( "MCP takes the example of $id", ! is_wp_error( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );
		if ( isset( $ex['items'] ) ) { $r = $do( 'snn/insert-pattern', array( 'post_id' => $pg, 'pattern' => $id, 'content' => array( 'items' => array( array( 'title' => 'x' ) ) ) ) ); ok( "MCP explains wrong items of $id", is_wp_error( $r ) ); }
	}
	wp_delete_post( $pg, true );
}
$put( SNN_Global_Styles::OPTION, $styles0 ); $put( SNN_Global_Classes::OPTION, $classes0 ); delete_option( SNN_Setup::OPTION );
echo "$pass passed, $fail failed\n"; exit( $fail ? 1 : 0 );
