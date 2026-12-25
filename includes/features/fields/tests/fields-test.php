<?php
/**
 * Custom fields: storing, every type, values of the older version, tags, loops, revisions, translation, MCP, import.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/fields/tests/fields-test.php
 * Only on a scratch site (its folder ends with -temp): it replaces the field groups.
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
if ( ! preg_match( '#-temp/?$#', ABSPATH ) ) {
	exit( "Scratch sites only.\n" );
}
$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $got = null ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || null === $got ? '' : '  ' . wp_json_encode( $got, JSON_UNESCAPED_UNICODE ) ) . "\n";
};
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
foreach ( array( SNN_Fields::OPTION, SNN_Fields::OLD, 'snn_field_groups_before', 'snn_opt_phone', 'snn_opt_hours', 'snn_opt_telephone', 'snn_custom_post_types', 'snn_translation' ) as $o ) {
	delete_option( $o );
}
foreach ( get_posts( array( 'post_type' => array( 'post', 'page', 'attachment' ), 'post_status' => 'any', 'numberposts' => -1, 'title' => '' ) ) as $p ) {
	if ( 0 === strpos( $p->post_title, 'CF ' ) ) {
		wp_delete_post( $p->ID, true );
	}
}
$make = fn( $title, $type = 'page' ) => wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'CF ' . $title, 'post_content' => 'x' ) );
$pic  = function ( $n ) {
	$up = wp_upload_bits( "cf-$n.png", null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => "CF pic $n", 'post_excerpt' => "Caption $n", 'post_status' => 'inherit' ), $up['file'] );
	update_post_meta( $id, '_wp_attachment_image_alt', "Alt $n" );
	return $id;
};
$tag  = fn( $t, $id = 0, $mode = 'plain' ) => SNN_Dynamic_Data::render( $t, array( 'post_id' => $id ), $mode );
$html = fn( $markup, $id ) => SNN_Dynamic_Data::with_post( get_post( $id ), fn() => preg_replace( '#<style>.*?</style>#s', '', do_blocks( $markup ) ) );

echo "# The older version\n";
$old = array( 'taxonomies' => array(), 'post_type' => array( 'page' ), 'choices' => '', 'repeater' => 0, 'author' => 0, 'options_page' => 0, 'quick_edit' => 0, 'column_width' => '' );
update_option( SNN_Fields::OLD, array(
	array( 'group_name' => 'Trip', 'label' => 'Departure', 'name' => 'departure', 'type' => 'date', 'date_format' => 'MM.DD.YYYY' ) + $old,
	array( 'group_name' => 'Trip', 'label' => 'Level', 'name' => 'level', 'type' => 'select', 'choices' => "easy:Easy going\nhard:Hard" ) + $old,
	array( 'group_name' => 'Trip', 'label' => 'Facts', 'name' => 'facts', 'type' => 'double_text', 'repeater' => 1 ) + $old,
	array( 'group_name' => 'Trip', 'label' => 'Tips', 'name' => 'tips', 'type' => 'text', 'repeater' => 1 ) + $old,
	array( 'group_name' => 'Trip', 'label' => 'Photos', 'name' => 'photos', 'type' => 'media', 'repeater' => 1 ) + $old,
	array( 'group_name' => 'Trip', 'label' => 'Place', 'name' => 'place', 'type' => 'map' ) + $old,
	array( 'group_name' => 'Contact', 'label' => 'Phone', 'name' => 'phone', 'type' => 'text', 'options_page' => 1, 'post_type' => array() ) + $old,
) );
$a1 = $pic( 1 );
$a2 = $pic( 2 );
$trip = $make( 'Trip' );
foreach ( array( 'departure' => '02.20.2027', 'level' => 'easy', 'facts' => array( array( 'Length', '12 km' ), array( 'Time', '4 h' ) ), 'tips' => array( 'Water', 'Hat' ), 'photos' => array( $a1, $a2 ), 'location_latitude' => '52.5', 'location_longitude' => '13.4' ) as $k => $v ) {
	update_post_meta( $trip, $k, $v );
}
$groups = SNN_Fields::groups();
$ok( 'the flat list becomes groups', array( 'Trip', 'Contact' ) === array_column( $groups, 'title' ) && array( 'date', 'choice', 'rows', 'rows', 'gallery', 'map' ) === array_column( $groups[0]['fields'], 'type' ), $groups );
$ok( 'nothing is written for that', false === get_option( SNN_Fields::OPTION ) );
$ok( 'its dates are read, month first too', '20 Feb 2027' === $tag( '{cf_departure:j M Y}', $trip ), $tag( '{cf_departure:j M Y}', $trip ) );
$ok( 'a choice shows its label', 'Easy going' === $tag( '{cf_level}', $trip ) && 'easy' === $tag( '{cf_level:value}', $trip ) );
$read = fn( $name ) => SNN_Fields::get( 'post', $trip, SNN_Fields::find( 'post', $name, 'page' ) );
$ok( 'pairs become rows', 'Time' === $read( 'facts' )[1]['first'] && '4 h' === $read( 'facts' )[1]['second'], $read( 'facts' ) );
$ok( 'a plain list becomes rows', 'Hat' === $read( 'tips' )[1]['value'], $read( 'tips' ) );
$ok( 'the place is read', '52.5' === $read( 'place' )['lat'] );

echo "# Saving groups\n";
$f    = fn( $label, $name, $type, $more = array() ) => array( 'label' => $label, 'name' => $name, 'type' => $type ) + $more;
$new  = array(
	array( 'title' => 'Event', 'icon' => 'calendar-alt', 'places' => array( 'types' => array( 'page' ), 'taxes' => array( 'category' ), 'users' => true, 'options' => false ), 'fields' => array(
		$f( 'Text', 't_text', 'text' ), $f( 'Long', 't_long', 'textarea' ), $f( 'Rich', 't_rich', 'rich' ), $f( 'Price', 'price', 'number', array( 'unit' => '€' ) ), $f( 'Mail', 't_mail', 'email' ),
		$f( 'Entry', 'entry', 'choice', array( 'choices' => "Free\npaid : Ticket" ) ), $f( 'Days', 'days', 'choices', array( 'choices' => "mo : Monday\ntu : Tuesday" ) ), $f( 'On', 't_on', 'toggle' ),
		$f( 'Start', 'start', 'date', array( 'format' => 'd.m.Y' ) ), $f( 'Doors', 'doors', 'time', array( 'format' => 'g:i a' ) ), $f( 'Both', 't_both', 'datetime', array( 'format' => 'd.m.Y H:i' ) ),
		$f( 'Cover', 'cover', 'image' ), $f( 'Pictures', 'pictures', 'gallery' ), $f( 'Paper', 'paper', 'file' ), $f( 'Site', 'site', 'link' ), $f( 'People', 'people', 'related', array( 'target' => 'post' ) ), $f( 'Where', 'where', 'map' ), $f( 'Color', 'tint', 'color' ),
		$f( 'Program', 'program', 'rows', array( 'fields' => array( $f( 'Time', 'time', 'time', array( 'format' => 'H:i' ) ), $f( 'Item', 'item', 'text' ), $f( 'Photo', 'photo', 'image' ), $f( 'Nested', 'bad', 'rows' ) ) ) ),
		array( 'label' => 'Note', 'type' => 'note', 'help' => 'Read me' ),
	) ),
	array( 'title' => 'Company', 'places' => array( 'options' => true ), 'fields' => array( $f( 'Phone', 'phone', 'text' ), $f( 'Hours', 'hours', 'rows', array( 'fields' => array( $f( 'Day', 'day', 'text' ), $f( 'Open', 'open', 'text' ) ) ) ) ) ),
);
$ok( 'saved', true === SNN_Fields::save_groups( $new ) );
$groups = SNN_Fields::groups();
$ok( 'all 20 types', ! array_diff( SNN_Fields::TYPES, array_column( $groups[0]['fields'], 'type' ) ) );
$ok( 'rows in rows are refused', array( 'time', 'item', 'photo' ) === array_column( SNN_Fields::find( 'post', 'program', 'page' )['fields'], 'name' ) );
$twice = $new;
$twice[0]['fields'][1]['name'] = 't_text';
$err = SNN_Fields::save_groups( $twice );
$ok( 'a name used twice stops everything', is_wp_error( $err ) && isset( $err->get_error_data()['problems']['0.1'] ) && $groups === SNN_Fields::groups() );
$twice = $new;
$twice[] = array( 'title' => 'Other', 'places' => array( 'types' => array( 'page' ) ), 'fields' => array( $f( 'P', 'price', 'text' ) ) );
$ok( 'the same name in another group of the same place', is_wp_error( SNN_Fields::save_groups( $twice ) ) );
$twice[2]['places'] = array( 'types' => array( 'post' ) );
$ok( 'is fine in another place', true === SNN_Fields::save_groups( $twice ) && true === SNN_Fields::save_groups( $new ) );
$bad = $new;
$bad[0]['fields'][0]['name'] = 'wp_capabilities';
$ok( 'names WordPress needs for users are refused', is_wp_error( SNN_Fields::save_groups( $bad ) ) );
$many = $new;
for ( $i = 0; $i < 300; $i++ ) {
	$many[1]['fields'][] = $f( "B $i", "b_$i", 'text' );
}
$r = new WP_REST_Request( 'POST', '/snn/v1/fields' );
$r->set_body_params( array( 'do' => 'save', 'groups' => wp_json_encode( $many ) ) );
$ok( '302 fields, none is lost', 200 === rest_do_request( $r )->get_status() && 302 === count( SNN_Fields::groups()[1]['fields'] ) );
SNN_Fields::save_groups( $new );

echo "# Values\n";
$ev  = $make( 'Event' );
$who = array( $make( 'Ada', 'post' ), $make( 'Bo', 'post' ), $make( 'Cy', 'post' ) );
$all = array( 't_text' => "It's \"good\" \\ 5 < 6", 't_long' => "One\nTwo", 't_rich' => '<p>A <strong>b</strong></p><script>x</script>', 'price' => '18.50', 't_mail' => 'a@example.com', 'entry' => 'paid', 'days' => array( 'mo', 'tu' ), 't_on' => true, 'start' => '2027-02-20', 'doors' => '18:30', 't_both' => '2027-02-20T18:30', 'cover' => $a1, 'pictures' => array( $a2, $a1 ), 'paper' => $a1, 'site' => array( 'url' => 'https://example.com/', 'text' => 'Example', 'tab' => true ), 'people' => array( $who[1], $who[0] ), 'where' => array( 'address' => 'Berlin', 'lat' => 52.52, 'lng' => 13.4 ), 'tint' => '#3858e9', 'program' => array( array( '_id' => 'aa', 'time' => '18:00', 'item' => 'Doors' ), array( 'time' => '20:00', 'item' => 'Concert', 'photo' => $a2 ), array( 'time' => '', 'item' => '' ) ) );
$ok( 'every type is stored', 19 === count( (array) SNN_Fields::save( 'post', $ev, 'page', $all, true ) ), SNN_Fields::save( 'post', $ev, 'page', $all, true ) );
$show = array( '{cf_t_text}' => "It's \"good\" \\ 5 < 6", '{cf_price}' => '18.50', '{cf_price:unit}' => '18.50 €', '{cf_entry}' => 'Ticket', '{cf_days}' => 'Monday, Tuesday', '{cf_t_on}' => 'Yes', '{cf_start}' => '20.02.2027', '{cf_start:Y}' => '2027', '{cf_doors}' => '6:30 pm', '{cf_t_both}' => '20.02.2027 18:30', '{cf_cover:alt}' => 'Alt 1', '{cf_site}' => 'https://example.com/', '{cf_site:text}' => 'Example', '{cf_people}' => 'CF Bo, CF Ada', '{cf_where}' => 'Berlin', '{cf_where:lat}' => '52.52', '{cf_tint}' => '#3858e9', '{cf_pictures:count}' => '2', '{post_meta:start:Y}' => '2027' );
foreach ( $show as $t => $want ) {
	$ok( "$t", $want === $tag( $t, $ev ), $tag( $t, $ev ) );
}
$ok( '{cf_cover} is the address of the picture', wp_get_attachment_url( $a1 ) === $tag( '{cf_cover}', $ev ) );
$ok( 'text is safe in a page', 'It&#039;s &quot;good&quot; \\ 5 &lt; 6' === $tag( '{cf_t_text}', $ev, 'html' ), $tag( '{cf_t_text}', $ev, 'html' ) );
$ok( 'formatted text stays, scripts do not', false !== strpos( $tag( '{cf_t_rich}', $ev, 'html' ), '<strong>b</strong>' ) && false === strpos( get_post_meta( $ev, 't_rich', true ), '<script' ) );
$ok( 'line breaks of a long text', false !== strpos( $tag( '{cf_t_long}', $ev, 'html' ), '<br' ) );
$rows = get_post_meta( $ev, 'program', true );
$ok( 'an empty row is left out, each row has an ID', 2 === count( $rows ) && 'aa' === $rows[0]['_id'] && 6 === strlen( $rows[1]['_id'] ), $rows );
$wrong = array( 'price' => 'cheap', 't_mail' => 'nope', 'entry' => 'other', 'days' => array( 'we' ), 'start' => '20.02.2027', 'doors' => '25:00', 'cover' => 999999, 'people' => array( $ev ), 'where' => array( 'lat' => 99, 'lng' => 1 ), 'tint' => 'blue', 'program' => array( array( 'time' => 'late' ) ), 'nothing' => 'x' );
$was = get_post_meta( $ev, 't_text', true );
foreach ( $wrong as $k => $v ) {
	$got = SNN_Fields::save( 'post', $ev, 'page', array( 't_text' => 'changed', $k => $v ), true );
	$ok( "a wrong $k stops everything", is_wp_error( $got ) && $was === get_post_meta( $ev, 't_text', true ), $got );
}
SNN_Fields::save( 'post', $ev, 'page', array( 'start' => 'nonsense', 'tint' => '' ) );
$ok( 'in a form a wrong value keeps the old one, an empty one removes it', '2027-02-20' === get_post_meta( $ev, 'start', true ) && ! metadata_exists( 'post', $ev, 'tint' ) );
$cat = wp_insert_term( 'CF cat ' . wp_rand(), 'category' )['term_id'];
SNN_Fields::save( 'term', $cat, 'category', array( 'start' => '2027-03-01' ), true );
$uid = get_current_user_id();
SNN_Fields::save( 'user', $uid, '', array( 'program' => array( array( 'item' => 'Mine' ) ), 't_text' => 'Baker' ), true );
SNN_Fields::save( 'option', 0, '', array( 'phone' => "030 'x'", 'hours' => array( array( '_id' => 'h1', 'day' => 'Monday', 'open' => '8 to 12' ), array( '_id' => 'h2', 'day' => 'Friday', 'open' => '8 to 18' ) ) ), true );
$ok( 'category', '01.03.2027' === SNN_Dynamic_Data::render( '{term_meta:start}', array( 'post_id' => $ev, 'term' => get_term( $cat ) ) ) );
wp_update_post( array( 'ID' => $ev, 'post_author' => $uid ) );
$ok( 'author, rows too', 'Baker' === $tag( '{author_meta:t_text}', $ev ) && 'Mine' === SNN_Fields::loop( 'author:program', $ev )['rows'][0]['values']['item'] );
$ok( 'options page', "030 'x'" === $tag( '{option:phone}' ) && "030 'x'" === $tag( '{get_options_fields:phone}' ) );
$ok( 'never another setting', '' === $tag( '{option:admin_email}' ) && '' === $tag( '{get_options_fields:admin_email}' ) );
$ok( 'not in the REST API', ! array_intersect( array( 'start', 'phone' ), array_keys( (array) rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/pages/$ev" ) )->get_data()['meta'] ) ) );

echo "# Sorting and filtering\n";
$d = array();
foreach ( array( 'Feb 2027' => '2027-02-20', 'Dec 2026' => '2026-12-31', 'Jan 2027' => '2027-01-05' ) as $t => $v ) {
	$d[ $t ] = $make( $t );
	SNN_Fields::save( 'post', $d[ $t ], 'page', array( 'start' => $v, 'price' => (string) ( 100 - 45 * count( $d ) ) ), true );
}
$ids  = implode( ',', $d );
$run  = fn( $q ) => array_map( fn( $p ) => substr( $p->post_title, 3 ), SNN_Query_Loop::posts( SNN_Query_Loop::sanitize( array( 'enabled' => true, 'postType' => 'page', 'include' => $ids ) + $q ) )['posts'] );
$got  = $run( array( 'orderBy' => 'field', 'orderField' => 'start', 'order' => 'ASC' ) );
$ok( 'by date', array( 'Dec 2026', 'Jan 2027', 'Feb 2027' ) === $got, $got );
$got = $run( array( 'orderBy' => 'field', 'orderField' => 'price', 'order' => 'DESC' ) );
$ok( 'by number', array( 'Feb 2027', 'Dec 2026', 'Jan 2027' ) === $got, $got );
$got = $run( array( 'orderBy' => 'field', 'orderField' => 'start', 'order' => 'ASC', 'metaQuery' => array( array( 'key' => 'start', 'compare' => '>=', 'value' => '2027-01-01', 'type' => 'DATE' ) ) ) );
$ok( 'from a date on', array( 'Jan 2027', 'Feb 2027' ) === $got, $got );

echo "# Loops in blocks\n";
$loop = fn( $field, $inner ) => '<!-- wp:snn/div ' . wp_json_encode( array( 'htmlId' => 'cfl', 'query' => array( 'enabled' => true, 'source' => 'field', 'field' => $field ) ) ) . ' -->' . $inner . '<!-- /wp:snn/div -->';
$txt  = fn( $t ) => '<!-- wp:snn/text ' . wp_json_encode( array( 'htmlId' => 'cft', 'content' => $t ) ) . ' /-->';
$out  = $html( $loop( 'post:program', $txt( '{row:time} {row:item} in {post_title}, {query_loop_index}' ) ), $ev );
$ok( 'rows', preg_match( '/18:00 Doors in CF Event, 0.*20:00 Concert in CF Event, 1/s', $out ), $out );
$out = $html( $loop( 'post:pictures', '<!-- wp:snn/image ' . wp_json_encode( array( 'htmlId' => 'cfi', 'imageDynamic' => '{row:url}', 'altText' => '{row:alt}' ) ) . ' /-->' . $txt( '{row:caption}' ) ), $ev );
$ok( 'pictures in their order', preg_match( '/Caption 2.*Caption 1/s', $out ), $out );
$out = $html( $loop( 'post:people', $txt( '{post_title}' ) ), $ev );
$ok( 'related posts in the chosen order', preg_match( '/CF Bo.*CF Ada/s', $out ) && false === strpos( $out, 'CF Cy' ), $out );
wp_update_post( array( 'ID' => $who[1], 'post_status' => 'draft' ) );
$ok( 'drafts are not shown to visitors', false === strpos( $html( $loop( 'post:people', $txt( '{post_title}' ) ), $ev ), 'CF Bo' ) );
$ok( 'the way back: who chose this one', false !== strpos( $html( $loop( 'back:people', $txt( '{post_title}' ) ), $who[0] ), 'CF Event' ) && '' === trim( $html( $loop( 'back:people', $txt( '{post_title}' ) ), $who[2] ) ) );
$ok( 'options page', preg_match( '/Monday: 8 to 12.*Friday: 8 to 18/s', $html( $loop( 'option:hours', $txt( '{row:day}: {row:open}' ) ), $ev ) ) );
$ok( 'a field that does not exist shows nothing', '' === trim( $html( $loop( 'post:nope', $txt( 'x' ) ), $ev ) ) );
$parsed = parse_blocks( $loop( 'post:program', $txt( '{row:item}' ) ) )[0];
$GLOBALS['post'] = get_post( $ev );
$prev   = SNN_Block_Preview::loop_preview( $parsed );
$ok( 'the editor preview shows the other rows', 2 === $prev['found'] && 1 === count( $prev['items'] ) && false !== strpos( $prev['items'][0], 'Concert' ), $prev );
$ed = SNN_Dynamic_Data::for_editor();
$ok( 'the tag list has the fields by label', in_array( 'cf_start', array_column( $ed['tags'], 'key' ), true ) && in_array( 'post:program', array_column( $ed['loops'], 'value' ), true ) );

echo "# Renaming\n";
$ren = SNN_Fields::groups();
foreach ( $ren[0]['fields'] as &$x ) {
	if ( 'price' === $x['name'] ) { $x['name'] = 'cost'; $x['was'] = 'price'; }
	if ( 'program' === $x['name'] ) { $x['fields'][1]['name'] = 'what'; $x['fields'][1]['was'] = 'item'; }
}
unset( $x );
$ren[1]['fields'][0]['name'] = 'telephone';
$ren[1]['fields'][0]['was']  = 'phone';
SNN_Fields::save_groups( $ren );
$ok( 'values move along', '18.50' === $tag( '{cf_cost}', $ev ) && '' === get_post_meta( $ev, 'price', true ) );
$ok( 'inside rows too', 'Concert' === get_post_meta( $ev, 'program', true )[1]['what'] );
$ok( 'on options pages too', "030 'x'" === $tag( '{option:telephone}' ) && false === get_option( 'snn_opt_phone' ) );
SNN_Fields::save_groups( $new );
SNN_Fields::save( 'post', $ev, 'page', $all );

echo "# Revisions\n";
SNN_Fields::register();
$send = function ( $values, $content ) use ( $ev ) {
	$g = SNN_Fields::groups()[0]['id'];
	$_POST = wp_slash( array( 'post_ID' => $ev, 'snn_fields_nonce' => wp_create_nonce( 'snn_fields_save' ), 'snn_fields' => array( $g => wp_json_encode( $values ) ) ) );
	wp_update_post( array( 'ID' => $ev, 'post_content' => $content ) );
	$_POST = array();
};
$send( array( 't_text' => 'First "one"' ), 'r1' );
$ok( 'the form saves, quotes stay', 'First "one"' === get_post_meta( $ev, 't_text', true ), get_post_meta( $ev, 't_text', true ) );
$first = key( wp_get_post_revisions( $ev ) );
$send( array( 't_text' => 'Second' ), 'r1' ); // Only a field changes.
$last = current( wp_get_post_revisions( $ev ) );
$ok( 'a change of a field alone makes a revision with the new value', $last->ID !== $first && 'Second' === get_post_meta( $last->ID, 't_text', true ), array( $first, $last->ID, get_post_meta( $last->ID, 't_text', true ) ) );
wp_restore_post_revision( $first );
$ok( 'an older value comes back', 'First "one"' === get_post_meta( $ev, 't_text', true ), get_post_meta( $ev, 't_text', true ) );
$_POST = wp_slash( array( 'post_ID' => $ev, 'snn_fields' => array( SNN_Fields::groups()[0]['id'] => '{"t_text":"evil"}' ) ) );
wp_update_post( array( 'ID' => $ev, 'post_content' => 'r3' ) );
$_POST = array();
$ok( 'without the nonce nothing is saved', 'First "one"' === get_post_meta( $ev, 't_text', true ) );

echo "# Import and export\n";
$ask = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/snn/v1/fields' );
	$r->set_body_params( $body );
	return rest_do_request( $r );
};
update_option( 'snn_custom_post_types', array( array( 'name' => 'Trips', 'slug' => 'page', 'supports' => array( 'title' ) ) ) );
$file = $ask( array( 'do' => 'export', 'ids' => array_column( SNN_Fields::groups(), 'id' ), 'content' => true ) )->get_data();
$ok( 'the file has groups, post types and options', 2 === count( $file['groups'] ) && 'page' === $file['post_types'][0]['slug'] && 'Friday' === $file['options']['hours'][1]['day'], $file['options'] );
$in  = array_merge( SNN_Fields::groups(), array( array( 'title' => 'Recipe', 'places' => array( 'types' => array( 'cf_recipe' ) ), 'fields' => array( $f( 'Minutes', 'minutes', 'number' ) ) ) ) );
$res = $ask( array( 'do' => 'import', 'groups' => wp_json_encode( $in ), 'more' => wp_json_encode( array( 'post_types' => array( array( 'name' => 'Recipes', 'slug' => 'cf_recipe', 'supports' => array( 'title' ), 'show_ui' => 1 ) ), 'options' => array( 'hours' => array(), 'admin_email' => 'x@y.z' ) ) ) ) )->get_data();
$ok( 'import adds the group, its post type and options content', 3 === count( $res['groups'] ) && in_array( 'cf_recipe', array_column( get_option( 'snn_custom_post_types' ), 'slug' ), true ) && false === get_option( 'snn_opt_hours' ) && false === get_option( 'snn_opt_admin_email' ) );
$res = $ask( array( 'do' => 'undo' ) )->get_data();
$ok( 'undo brings everything back', 2 === count( $res['groups'] ) && ! in_array( 'cf_recipe', array_column( get_option( 'snn_custom_post_types' ), 'slug' ), true ) && 'Friday' === get_option( 'snn_opt_hours' )[1]['day'] && ! $res['undo'] );
wp_set_current_user( 0 );
$ok( 'only admins', 401 === $ask( array( 'do' => 'save', 'groups' => '[]' ) )->get_status() );
wp_set_current_user( $uid );
delete_option( 'snn_custom_post_types' );

echo "# Over MCP\n";
$mcp = fn( $name, $in = array() ) => wp_get_ability( $name )->execute( $in );
$got = $mcp( 'snn/get-fields' );
$ok( 'groups and forms of the values', 2 === count( $got['groups'] ) && isset( $got['types']['rows'] ) );
$got = $mcp( 'snn/save-field-group', array( 'group' => array( 'title' => 'Team', 'places' => array( 'types' => array( 'post' ) ), 'fields' => array( array( 'label' => 'Job title', 'type' => 'text' ), array( 'label' => 'Bad', 'type' => 'wysiwyg' ) ) ) ) );
$ok( 'an unknown type is named', is_wp_error( $got ) && false !== strpos( $got->get_error_message(), 'type is one of' ) );
$got = $mcp( 'snn/save-field-group', array( 'group' => array( 'title' => 'Team', 'places' => array( 'types' => array( 'post' ) ), 'fields' => array( array( 'label' => 'Job title', 'type' => 'text' ) ) ) ) );
$ok( 'a group is made, the name from the label', 'job_title' === ( $got['group']['fields'][0]['name'] ?? '' ), $got );
$got = $mcp( 'snn/save-field-group', array( 'group' => array( 'id' => 'team', 'icon' => 'groups' ) ) );
$ok( 'one key changes, the rest stays', 'groups' === $got['group']['icon'] && 1 === count( $got['group']['fields'] ), $got );
$got = $mcp( 'snn/set-field-values', array( 'post_id' => $ev, 'values' => array( 'start' => '20.02.2027', 'price' => '20' ) ) );
$ok( 'a wrong date is named with the right form', is_wp_error( $got ) && false !== strpos( $got->get_error_message(), '2027-02-20' ) && '18.50' === get_post_meta( $ev, 'price', true ) );
$got = $mcp( 'snn/set-field-values', array( 'post_id' => $ev, 'values' => array( 'price' => 20, 'program' => array( array( 'time' => '19:00', 'item' => 'Later' ) ) ) ) );
$ok( 'values are saved, a row keeps its ID', '20' === $got['values']->price && 'aa' === $got['values']->program[0]['_id'], $got );
$got = $mcp( 'snn/save-field-group', array( 'group' => array( 'id' => 'team' ), 'delete' => true ) );
$ok( 'deleted', 'team' === ( $got['deleted'] ?? '' ) && 2 === count( SNN_Fields::groups() ) );

echo "# Translation\n";
if ( class_exists( 'SNN_TR_Store' ) ) {
	add_filter( 'snn_translation_memory', '__return_false' );
	add_filter( 'snn_translation_publish_partial', '__return_true' );
	update_option( 'snn_translation', array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de' ), 'switcher' => 1 ) );
	SNN_Fields::save( 'post', $ev, 'page', array( 'program' => array( array( '_id' => 'aa', 'item' => 'Doors open' ), array( '_id' => 'bb', 'item' => 'Long concert' ) ), 'site' => array( 'url' => 'https://example.com/', 'text' => 'Our site' ) ), true );
	$tr = function ( $doc, $texts ) {
		foreach ( SNN_TR_Store::merged( (string) $doc, 'de' ) as $key => $seg ) {
			if ( isset( $texts[ $seg['shown'] ] ) ) {
				SNN_TR_Store::save( (string) $doc, 'de', $key, $texts[ $seg['shown'] ], $seg['hash'] );
			}
		}
		return SNN_TR_Store::publish( (string) $doc, 'de' );
	};
	$keys = array_keys( SNN_TR_Store::segments( (string) $ev ) );
	$ok( 'rows are known by their ID, times and pictures are left alone', in_array( 'field:program.aa.item', $keys, true ) && ! preg_grep( '/program\..*\.(time|photo)/', $keys ), $keys );
	$tr( $ev, array( 'Doors open' => 'Einlass', 'Long concert' => 'Langes Konzert', 'Our site' => 'Unsere Seite' ) );
	$tr( 'site', array( 'Monday' => 'Montag', 'Friday' => 'Freitag' ) );
	SNN_Fields::save( 'post', $ev, 'page', array( 'program' => array( array( '_id' => 'bb', 'item' => 'Long concert' ), array( '_id' => 'aa', 'item' => 'Doors open' ) ) ), true );
	$lang = new ReflectionProperty( 'SNN_TR_Front', 'lang' );
	$lang->setValue( null, 'de' );
	SNN_TR_Fields::front();
	$out = $html( $loop( 'post:program', $txt( '{row:item}' ) ), $ev );
	$ok( 'sorted rows keep their translations', preg_match( '/Langes Konzert.*Einlass/s', $out ), $out );
	$ok( 'the text of a link', 'Unsere Seite' === $tag( '{cf_site:text}', $ev ) );
	$ok( 'options pages', preg_match( '/Montag.*Freitag/s', $html( $loop( 'option:hours', $txt( '{row:day}' ) ), $ev ) ) );
	$lang->setValue( null, '' );
	delete_option( 'snn_translation' );
	delete_option( '_snn_tr_de_site' );
	delete_option( '_snn_trl_de_site' );
}
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
