<?php
/**
 * Post types, taxonomies and the settings history: older data, saving, slugs, addresses, MCP, going back.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/content-model/tests/content-model-test.php
 * Only on a scratch site (its folder ends with -temp): it replaces post types, taxonomies and field groups.
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
if ( ! preg_match( '#-temp/?$#', ABSPATH ) ) {
	exit( "Scratch sites only.\n" );
}
$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $got = null ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || null === $got ? '' : '  ' . wp_json_encode( $got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . "\n";
};
$M    = 'SNN_Content_Model';
$H    = 'SNN_Settings_History';
$get  = function ( $path ) {
	$r = wp_remote_get( home_url( $path ), array( 'redirection' => 0, 'sslverify' => false, 'timeout' => 30 ) );
	return is_wp_error( $r ) ? $r->get_error_message() : array( wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_header( $r, 'location' ) );
};
$type = fn( $slug ) => array_column( SNN_Content_Model::types(), null, 'slug' )[ $slug ] ?? null;
$tax  = fn( $slug ) => array_column( SNN_Content_Model::taxes(), null, 'slug' )[ $slug ] ?? null;
$make = fn( $t, $title ) => wp_insert_post( array( 'post_type' => $t, 'post_status' => 'publish', 'post_title' => $title ) );
$mcp  = function ( $name, $in = array() ) {
	$r = wp_get_ability( $name )->execute( $in );
	return is_wp_error( $r ) ? 'ERR ' . $r->get_error_message() : $r;
};
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
global $wpdb;
$wpdb->query( "DELETE FROM $wpdb->posts WHERE post_type NOT IN ('page','post','wp_template','wp_global_styles','wp_navigation')" );
$wpdb->query( "DELETE FROM $wpdb->posts WHERE post_title LIKE 'CM %'" );
array_map( fn( $t ) => post_type_exists( $t['slug'] ) && unregister_post_type( $t['slug'] ), $M::types() );
array_map( fn( $t ) => taxonomy_exists( $t['slug'] ) && unregister_taxonomy( $t['slug'] ), $M::taxes() );
$wpdb->query( "DELETE FROM $wpdb->term_taxonomy WHERE taxonomy NOT IN ('category','post_tag','wp_theme')" );
foreach ( array( $M::TYPES, $M::TAXES, 'snn_field_groups', 'snn_settings_history_version', 'snn_custom_fields' ) as $o ) {
	delete_option( $o );
}
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}snn_settings_history" );
$H::record( 'content' );
wp_cache_flush();
SNN_Redirects::flush();

echo "# Data of the older version\n";
$old = array( 'name' => 'Trips', 'slug' => 'trips', 'private' => 0, 'dashicon' => 'dashicons-palmtree', 'supports' => array( 'title', 'editor', 'notes' ), 'show_in_menu' => 1, 'show_ui' => 1, 'show_in_nav_menus' => 1, 'show_order' => 0, 'has_archive' => 1, 'show_in_rest' => 1, 'hierarchical' => 1 );
update_option( $M::TYPES, array( $old, array( 'name' => 'Old', 'slug' => 'old', 'private' => 0 ) ) );
update_option( $M::TAXES, array( array( 'name' => 'Region', 'slug' => 'region', 'hierarchical' => 1, 'post_types' => array( 'trips', 'post' ), 'add_columns' => 1 ) ) );
$M::register();
$o = get_post_type_object( 'trips' );
$ok( 'registers with the same settings', $o->public && $o->hierarchical && true === $o->has_archive && 'trips' === $o->rewrite['slug'] && 'dashicons-palmtree' === $o->menu_icon );
$ok( 'one name is used for both labels', 'Trips' === $o->labels->singular_name && 'Trips' === $o->labels->name );
$ok( 'notes stay an option of the editor', array( array( 'notes' => true ) ) === get_all_post_type_supports( 'trips' )['editor'], get_all_post_type_supports( 'trips' ) );
$ok( 'a row without settings gets the ones it had', post_type_supports( 'old', 'comments' ) && get_post_type_object( 'old' )->hierarchical );
$ok( 'taxonomy with column', get_taxonomy( 'region' )->show_admin_column && array( 'trips', 'post' ) === get_taxonomy( 'region' )->object_type );
$rome = $make( 'trips', 'CM Rome' );
$bern = wp_insert_post( array( 'post_type' => 'trips', 'post_status' => 'publish', 'post_title' => 'CM Bern', 'post_parent' => $rome ) );
$ok( 'saving what was read changes no setting', true === $M::save( $M::types(), $M::taxes() ) && $type( 'trips' )['args']['hierarchical'] && $type( 'old' )['args']['hierarchical'] );
$raw = get_option( $M::TYPES )[0];
$ok( 'the stored form stays readable for the older version', ! array_diff_key( $old, $raw ) && 'Trips' === $raw['name'] && 'dashicons-palmtree' === $raw['dashicon'], $raw );
$ok( 'the page of a post answers', array( 200, '' ) === $get( '/trips/cm-rome/' ), $get( '/trips/cm-rome/' ) );

echo "# Labels and checks\n";
$row  = array( 'slug' => 'event', 'plural' => "Kid's \\ Events", 'singular' => "Kid's Event", 'rewrite' => 'events', 'icon' => 'calendar-alt' );
$all  = fn( ...$more ) => array_merge( $M::types(), $more );
$done = $M::save( $all( $row ), $M::taxes() );
$o    = get_post_type_object( 'event' );
$ok( 'new type with defaults', true === $done && ! $o->hierarchical && 'events' === $o->rewrite['slug'], $done );
$ok( 'quotes and backslash stay as they are, also after three saves', $M::save( $M::types(), $M::taxes() ) && $M::save( $M::types(), $M::taxes() ) && "Kid's \\ Events" === $type( 'event' )['plural'], $type( 'event' )['plural'] );
$ok( 'every label has the name', "Add Kid's Event" === $o->labels->add_new_item && "Edit Kid's Event" === $o->labels->edit_item && false !== strpos( $o->labels->not_found, 'Events' ) && ! preg_grep( '/\b(post|posts)\b/i', array( $o->labels->add_new_item, $o->labels->view_item, $o->labels->search_items, $o->labels->all_items, $o->labels->item_published ) ), (array) $o->labels );
$bad = function ( array $r, ?array $taxes = null ) use ( $M, $all ) {
	$before = $M::digest();
	$e      = $M::save( $all( $r ), $taxes ?? $M::taxes() );
	return is_wp_error( $e ) && $before === $M::digest() ? $e->get_error_data()['problems'] : 'saved';
};
foreach ( array( 'page', 'attachment', 'category', 'year', 'event' ) as $s ) {
	$ok( "refused slug: $s", isset( $bad( array( 'slug' => $s, 'plural' => 'X', 'singular' => 'X', 'rewrite' => 'x' ) )['types.3.slug'] ) );
}
$ok( 'refused: 21 characters', isset( $bad( array( 'slug' => str_repeat( 'a', 21 ), 'plural' => 'X', 'singular' => 'X' ) )['types.3.slug'] ) );
$ok( 'refused: labels missing', 2 === count( $bad( array( 'slug' => 'xx' ) ) ) );
$ok( 'refused: address in use', isset( $bad( array( 'slug' => 'happy', 'plural' => 'X', 'singular' => 'X', 'rewrite' => 'events' ) )['types.3.rewrite'] ) );
$ok( 'refused: taxonomy "category", 33 characters, no post type, unknown post type', 4 === count( (array) $M::save( $M::types(), array_merge( $M::taxes(), array( array( 'slug' => 'category', 'plural' => 'A', 'singular' => 'A', 'rewrite' => 'aa', 'post_types' => array( 'post' ) ), array( 'slug' => str_repeat( 'b', 33 ), 'plural' => 'A', 'singular' => 'A', 'rewrite' => 'bb', 'post_types' => array( 'post' ) ), array( 'slug' => 'ccc', 'plural' => 'A', 'singular' => 'A' ), array( 'slug' => 'ddd', 'plural' => 'A', 'singular' => 'A', 'post_types' => array( 'nope' ) ) ) ) )->get_error_data()['problems'] ) );
$ok( 'dry run saves nothing', true === $M::save( $all( array( 'slug' => 'dry', 'plural' => 'D', 'singular' => 'D' ) ), $M::taxes(), array( 'dry_run' => true ) ) && ! $type( 'dry' ) );
$ok( 'nothing ticked in Supports means nothing', true === $M::save( $all( array( 'slug' => 'bare', 'plural' => 'Bares', 'singular' => 'Bare', 'supports' => array(), 'args' => array( 'public' => false, 'show_in_menu' => false ) ) ), $M::taxes() ) && ! post_type_supports( 'bare', 'title' ) && ! post_type_supports( 'bare', 'editor' ) && ! get_post_type_object( 'bare' )->public && ! get_post_type_object( 'bare' )->has_archive );

echo "# New slug, new address, going back\n";
SNN_Fields::save_groups( array( array( 'title' => 'Trip', 'places' => array( 'types' => array( 'trips' ) ), 'fields' => array( array( 'label' => 'Days', 'name' => 'days', 'type' => 'number' ), array( 'label' => 'Next', 'name' => 'next', 'type' => 'related', 'target' => 'trips' ) ) ) ) );
update_post_meta( $rome, 'days', '7' );
$start  = $H::record( 'content' );
$start  = $H::versions( 'content' )[0]['version'];
$rename = function ( $from, $to, $patch = array() ) use ( $M ) {
	return array_map( fn( $t ) => $t['slug'] === $from ? array_merge( $t, array( 'was' => $from, 'slug' => $to ), $patch ) : $t, $M::types() );
};
$ok( 'rename', true === $M::save( $rename( 'trips', 'journey', array( 'rewrite' => 'journeys', 'plural' => 'Journeys', 'singular' => 'Journey' ) ), $M::taxes() ) );
$undo = $H::record( 'content' );
$ok( 'posts, taxonomy and field group moved along', 'journey' === get_post_type( $rome ) && in_array( 'journey', $tax( 'region' )['post_types'], true ) && array( 'journey' ) === SNN_Fields::groups()[0]['places']['types'] && 'journey' === SNN_Fields::groups()[0]['fields'][1]['target'] );
$ok( 'new address answers', array( 200, '' ) === $get( '/journeys/cm-rome/' ), $get( '/journeys/cm-rome/' ) );
$r = $get( '/trips/cm-rome/' );
$ok( 'old address leads there', 301 === $r[0] && false !== strpos( $r[1], '/journeys/cm-rome' ), $r );
$r = $get( '/trips/' );
$ok( 'old archive too', 301 === $r[0] && false !== strpos( $r[1], '/journeys/' ), $r );
$look = $H::preview( 'content', $undo );
$ok( 'preview says what changes, not "deleted and added"', 1 === count( array_filter( $look['changes'], fn( $c ) => 'post_types' === $c['part'] ) ) && 'change' === $look['changes'][0]['op'] && ! $look['warnings'], $look['changes'] );
$ok( 'restore', $undo === $H::versions( 'content' )[1]['version'] && 0 < $H::restore( 'content', $undo ) );
$ok( 'posts are back too', 'trips' === get_post_type( $rome ) && in_array( 'trips', $tax( 'region' )['post_types'], true ) && array( 'trips' ) === SNN_Fields::groups()[0]['places']['types'] );
$M::register();
$ok( 'the address is back, without a circle', array( 200, '' ) === $get( '/trips/cm-rome/' ), $get( '/trips/cm-rome/' ) );
$r = $get( '/journeys/cm-rome/' );
$ok( 'and the other one leads here', 301 === $r[0] && false !== strpos( $r[1], '/trips/cm-rome' ), $r );

echo "# Only one part, field names, converted posts\n";
$v1 = $H::versions( 'content' )[0]['version'];
$g  = SNN_Fields::groups();
$g[0]['fields'][0] = array( 'name' => 'nights', 'was' => 'days', 'label' => 'Nights' ) + $g[0]['fields'][0];
SNN_Fields::save_groups( $g );
$H::record( 'content' );
$ok( 'a field got another name, its value moved', '7' === get_post_meta( $rome, 'nights', true ) && '' === get_post_meta( $rome, 'days', true ) );
$M::save( $rename( 'trips', 'tour', array( 'rewrite' => 'trips' ) ), $M::taxes() );
$H::record( 'content' );
$u = $H::restore( 'content', $v1, array( 'field_groups' ) );
$ok( 'only the field groups go back; they know the new slug of the type', 'tour' === get_post_type( $rome ) && array( 'tour' ) === SNN_Fields::groups()[0]['places']['types'] && 'tour' === SNN_Fields::groups()[0]['fields'][1]['target'] && 'days' === SNN_Fields::groups()[0]['fields'][0]['name'] );
$ok( 'and the value has its old name', '7' === get_post_meta( $rome, 'days', true ), get_post_meta( $rome ) );
$H::restore( 'content', $u );
$ok( 'going back can be undone', '7' === get_post_meta( $rome, 'nights', true ) && 'nights' === SNN_Fields::groups()[0]['fields'][0]['name'] );
$own  = $make( 'event', 'CM Own event' );
$done = $M::save( array_values( array_filter( $M::types(), fn( $t ) => 'tour' !== $t['slug'] ) ), array_map( fn( $t ) => array( 'post_types' => array_values( array_diff( $t['post_types'], array( 'tour' ) ) ) ) + $t, $M::taxes() ), array( 'convert' => array( 'tour' => 'event' ) ) );
$undo = $H::record( 'content' );
$ok( 'delete and convert the posts', true === $done && 'event' === get_post_type( $rome ) && ! $type( 'tour' ), $done );
$H::restore( 'content', $undo );
$ok( 'undo takes only the converted posts back', 'tour' === get_post_type( $rome ) && 'event' === get_post_type( $own ) );
$ok( 'converting to an unknown type is refused', is_wp_error( $M::save( array_slice( $M::types(), 1 ), $M::taxes(), array( 'convert' => array( 'tour' => 'nope' ) ) ) ) );
$ok( 'inactive: not registered, posts stay', true === $M::save( array_map( fn( $t ) => array( 'active' => 'event' !== $t['slug'] ) + $t, $M::types() ), $M::taxes() ) && ! post_type_exists( 'event' ) && $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'event'" ) > 0 );
$ok( 'and back', true === $M::save( array_map( fn( $t ) => array( 'active' => true ) + $t, $M::types() ), $M::taxes() ) && post_type_exists( 'event' ) );

echo "# MCP\n";
$got = $mcp( 'snn/get-content-types' );
$ok( 'list', is_array( $got ) && in_array( 'tour', array_column( $got['post_types'], 'slug' ), true ) && isset( $got['presets']['events'] ), $got );
$got = $mcp( 'snn/save-post-type', array( 'post_type' => array( 'plural' => 'Dishes', 'singular' => 'Dish', 'icon' => 'food' ) ) );
$ok( 'make: slug, address and undo version', is_array( $got ) && 'dish' === $got['post_type']['slug'] && 'dishes' === $got['post_type']['rewrite'] && $got['undo_version'] > 0 && post_type_exists( 'dish' ), $got );
$first = $got['undo_version'] ?? 0;
$got   = $mcp( 'snn/save-post-type', array( 'post_type' => array( 'slug' => 'dish', 'args' => array( 'has_archive' => false ) ) ) );
$ok( 'change one thing, keep the rest', is_array( $got ) && ! $got['post_type']['args']['has_archive'] && 'food' === $got['post_type']['icon'] && 'Dishes' === $got['post_type']['plural'], $got );
$got = $mcp( 'snn/save-taxonomy', array( 'taxonomy' => array( 'plural' => 'Courses', 'singular' => 'Course', 'post_types' => array( 'dish' ), 'terms' => array( 'Starters', 'Mains & More' ) ) ) );
$ok( 'taxonomy with terms', is_array( $got ) && 2 === count( get_terms( array( 'taxonomy' => 'course', 'hide_empty' => false ) ) ), $got );
foreach ( array( array( 'post_type' => array( 'slug' => 'page', 'plural' => 'P', 'singular' => 'P' ) ), array( 'post_type' => array( 'slug' => 'dish', 'colour' => 'red' ) ), array( 'post_type' => array( 'slug' => 'dish', 'supports' => array( 'title', 'wings' ) ) ), array( 'post_type' => array( 'slug' => 'dish', 'args' => array( 'publicc' => true ) ) ), array( 'post_type' => array( 'slug' => 'nix', 'new_slug' => 'nux' ) ) ) as $in ) {
	$before = $M::digest();
	$got    = $mcp( 'snn/save-post-type', $in );
	$ok( 'refused: ' . wp_json_encode( $in['post_type'] ), is_string( $got ) && $before === $M::digest(), $got );
}
$got = $mcp( 'snn/save-post-type', array( 'post_type' => array(), 'preset' => 'testimonials' ) );
$ok( 'preset without taxonomy', is_array( $got ) && ! $got['post_type']['args']['public'] && 'Testimonial' === end( SNN_Fields::groups()[ count( SNN_Fields::groups() ) - 1 ] ) || 'Testimonial' === SNN_Fields::groups()[ count( SNN_Fields::groups() ) - 1 ]['title'], $got );
$got = $mcp( 'snn/save-post-type', array( 'post_type' => array( 'plural' => 'Our Projects' ), 'preset' => 'projects' ) );
$ok( 'preset with taxonomy, terms and fields', is_array( $got ) && 'our-projects' === $got['post_type']['rewrite'] && taxonomy_exists( 'service' ) && 3 === count( get_terms( array( 'taxonomy' => 'service', 'hide_empty' => false ) ) ) && 4 === count( SNN_Fields::groups_for( 'post', 'project' )[0]['fields'] ), $got );
$got = $mcp( 'snn/save-field-group', array( 'group' => array( 'title' => 'Dish', 'places' => array( 'types' => array( 'dish' ) ), 'fields' => array( array( 'label' => 'Price', 'type' => 'number' ) ) ) ) );
$ok( 'field groups answer with an undo version', is_array( $got ) && $got['undo_version'] > 0, $got );
$make( 'dish', 'CM Soup' );
$got = $mcp( 'snn/settings-history', array( 'limit' => 3 ) );
$ok( 'history lists in words', is_array( $got ) && 3 === count( $got['versions'] ) && false !== strpos( $got['versions'][0]['changes'][0], 'Dish (dish) added' ), $got );
$got = $mcp( 'snn/restore-settings', array( 'version' => $first ) );
$ok( 'restore stops when posts get out of reach', is_string( $got ) && false !== strpos( $got, 'Dishes' ) && post_type_exists( 'dish' ), $got );
$got = $mcp( 'snn/restore-settings', array( 'version' => $first, 'accept_warnings' => true ) );
$ok( 'restore with consent', is_array( $got ) && ! $type( 'dish' ) && ! $type( 'project' ) && ! $tax( 'course' ), $got );
$mcp( 'snn/restore-settings', array( 'version' => $got['undo_version'] ) );
$M::register();
$ok( 'and undone', $type( 'dish' ) && $type( 'project' ) && $tax( 'course' ) && 1 === SNN_Content_Model::counts( 'types' )['dish'] );
$ok( 'an unknown version', is_string( $mcp( 'snn/restore-settings', array( 'version' => 999999 ) ) ) );
wp_set_current_user( 0 );
$ok( 'not for visitors', is_string( $mcp( 'snn/save-post-type', array( 'post_type' => array( 'plural' => 'A', 'singular' => 'B' ) ) ) ) && is_string( $mcp( 'snn/restore-settings', array( 'version' => 1 ) ) ) );
$req = new WP_REST_Request( 'POST', '/snn/v1/settings-history' );
$ok( 'routes too', 401 === rest_do_request( $req )->get_status() && 401 === rest_do_request( new WP_REST_Request( 'POST', '/snn/v1/content-model' ) )->get_status() );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );

echo "# The route of the page, and the limit\n";
$send = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/snn/v1/content-model' );
	$r->set_body_params( $body );
	return rest_do_request( $r );
};
$ok( 'a page that is out of date saves nothing', 409 === $send( array( 'do' => 'save', 'digest' => 'old', 'data' => '{}' ) )->get_status() );
$res = $send( array( 'do' => 'template', 'slug' => 'single-dish' ) );
$ok( 'a template of its own', 200 === $res->get_status() && get_block_template( get_stylesheet() . '//single-dish' ), $res->get_data() );
$ok( 'a template for something else is refused', 400 === $send( array( 'do' => 'template', 'slug' => 'single-nope' ) )->get_status() );
$list = $M::types();
for ( $i = 0; $i < 105; $i++ ) {
	$list[0]['singular'] = 'N' . $i;
	$M::save( $list, $M::taxes() );
	$H::record( 'content' );
}
$ok( 'the last 100 versions stay', 100 === count( $H::versions( 'content', 500 ) ), count( $H::versions( 'content', 500 ) ) );
$same = $H::versions( 'content', 1 )[0]['version'];
$M::save( $M::types(), $M::taxes() );
$ok( 'saving without a change makes no version', 0 === $H::record( 'content' ) && $same === $H::versions( 'content', 1 )[0]['version'] );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
