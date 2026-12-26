<?php
/**
 * Categories, menus, custom fields, the search, requests without a language and the state shown in the admin bar.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/translation/tests/lists-test.php
 * Makes its own content and removes it. Over real HTTP, with a shop: .build/translation-audit/situations.php (dev site).
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
add_filter( 'snn_translation_memory', '__return_false' ); // Test sentences stay out of it: review-test.php tests it.
// Here single texts are published. The rule itself is tested in addresses-test.php.
add_filter( 'snn_translation_publish_partial', '__return_true' );

$pass = 0;
$fail = 0;
$ok   = function ( $label, $good ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . "\n";
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );

$options = array();
foreach ( array( 'snn_translation', 'snn_custom_fields', '_snn_tr_de_terms', '_snn_trl_de_terms', '_snn_trs_de_terms', '_snn_tr_de_menus', '_snn_trl_de_menus', '_snn_trs_de_menus' ) as $o ) {
	$options[ $o ] = get_option( $o );
}
$made = array();
$make = function ( $type, $content, $title, $more = array() ) use ( &$made ) {
	return $made[] = wp_insert_post( wp_slash( $more + array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) ) );
};
$translate = function ( $doc, array $texts ) {
	foreach ( SNN_TR_Store::merged( (string) $doc, 'de' ) as $key => $seg ) {
		if ( isset( $texts[ $seg['shown'] ] ) ) {
			$done = SNN_TR_Store::save( (string) $doc, 'de', $key, $texts[ $seg['shown'] ], $seg['hash'] );
			if ( is_wp_error( $done ) ) {
				echo 'FAIL saving ' . $key . ': ' . $done->get_error_message() . "\n";
			}
		}
	}
	SNN_TR_Store::publish( (string) $doc, 'de' );
};
update_option( 'snn_translation', array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de' ), 'switcher' => 1 ) );
delete_option( 'snn_field_groups' ); // Left by fields-test.php: while it is there, the older option below is not read.
update_option( 'snn_custom_fields', array(
	array( 'group_name' => 'T', 'name' => 'tr_line', 'type' => 'text', 'post_type' => array( 'page' ) ),
	array( 'group_name' => 'T', 'name' => 'tr_list', 'type' => 'text', 'repeater' => 1, 'post_type' => array( 'page' ) ),
	array( 'group_name' => 'T', 'name' => 'tr_rich', 'type' => 'rich_text', 'post_type' => array( 'page' ) ),
	array( 'group_name' => 'T', 'name' => 'tr_pick', 'type' => 'select', 'post_type' => array( 'page' ) ),
) );

$page = $make( 'page', '<!-- wp:snn/text {"content":"Quince jam","htmlId":"q1"} /-->', 'Lists test' );
update_post_meta( $page, 'tr_line', 'One line' );
update_post_meta( $page, 'tr_list', array( 'First', 'Second' ) );
update_post_meta( $page, 'tr_rich', '<p>Some <em>rich</em> text</p>' );
update_post_meta( $page, 'tr_pick', 'red' );
$nav  = $make( 'wp_navigation', '<!-- wp:navigation-link {"label":"Our \u003cstrong\u003ejam\u003c/strong\u003e","url":"/jam/"} /-->', 'Test nav' );
$lock = $make( 'page', '<!-- wp:snn/text {"content":"Locked words","htmlId":"q2"} /-->', 'Lists locked', array( 'post_password' => 'x' ) );
$cat  = wp_insert_term( 'Tea & jam', 'category', array( 'description' => 'All <em>jams</em>' ) )['term_id'];
$menu = wp_create_nav_menu( 'SNN lists test' );
wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Own label', 'menu-item-url' => home_url( '/x/' ), 'menu-item-status' => 'publish' ) );
wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );

echo "# Found\n";
$keys = array_column( SNN_TR_Store::segments( (string) $page ), 'value' );
$ok( 'custom fields: text, each one of a list, rich text without its paragraph', ! array_diff( array( 'One line', 'First', 'Second', 'Some <em>rich</em> text' ), $keys ) );
$ok( 'a choice is left alone', ! in_array( 'red', $keys, true ) );
$terms = SNN_TR_Store::segments( 'terms' );
$ok( 'a category, its & as people read it', 'Tea & jam' === ( $terms[ 'term:' . $cat . '|name' ]['value'] ?? '' ) );
$ok( 'its description with formatting', 'rich' === ( $terms[ 'term:' . $cat . '|description' ]['type'] ?? '' ) );
$ok( 'an entry of a menu with a label of its own, and not the one that takes its page\'s title', array( 'Own label' ) === array_values( array_intersect( array( 'Own label', 'Lists test' ), array_column( SNN_TR_Store::segments( 'menus' ), 'value' ) ) ) );
$ok( 'an entry of the Navigation block', in_array( 'Our <strong>jam</strong>', array_column( SNN_TR_Store::segments( (string) $nav ), 'value' ), true ) );

echo "# States\n";
$ok( 'nothing done', 'off' === SNN_TR_Bar::state( (string) $page, 'de' )[0] );
$seg = SNN_TR_Store::merged( (string) $page, 'de' )['q1|content'];
SNN_TR_Store::save( (string) $page, 'de', 'q1|content', 'Quittenmarmelade', $seg['hash'] );
$ok( 'a draft', 'draft' === SNN_TR_Bar::state( (string) $page, 'de' )[0] );
$translate( $page, array( 'Lists test' => 'Listentest', 'Quince jam' => 'Quittenmarmelade', 'One line' => 'Eine Zeile', 'First' => 'Erstens', 'Some <1>rich</1> text' => 'Etwas <1>reicher</1> Text' ) );
$ok( 'online with open texts', 'warn' === SNN_TR_Bar::state( (string) $page, 'de' )[0] );
$translate( $nav, array( 'Our <1>jam</1>' => 'Unsere <1>Marmelade</1>' ) );
$ok( 'published', 'on' === SNN_TR_Bar::state( (string) $nav, 'de' )[0] );
wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => '<!-- wp:snn/text {"content":"Quince jam 2","htmlId":"q1"} /-->' ) ) );
$ok( 'a changed source', 'warn' === SNN_TR_Bar::state( (string) $page, 'de' )[0] );
$translate( $page, array( 'Quince jam 2' => 'Quittenmarmelade' ) );
update_post_meta( $page, 'tr_line', 'One line 2' );
$ok( 'a changed custom field', 'warn' === SNN_TR_Bar::state( (string) $page, 'de' )[0] );
update_post_meta( $page, 'tr_line', 'One line' );
$translate( $lock, array( 'Locked words' => 'Gesperrte Worte' ) );
$translate( $nav, array( 'Our <1>jam</1>' => 'Unsere <1>Marmelade</1>' ) );
$translate( 'terms', array( 'Tea & jam' => 'Tee & Marmelade', 'All <1>jams</1>' => 'Alle <1>Marmeladen</1>' ) );
$translate( 'menus', array( 'Own label' => 'Eigener Text' ) );
$ok( 'the words for the search, without markers', false !== strpos( (string) get_post_meta( $page, SNN_TR_Store::INDEX . 'de', true ), 'Etwas reicher Text' ) );

echo "# Which language a request without one belongs to\n";
$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
$ask  = function ( $uri, $from ) use ( $home ) {
	$_SERVER['HTTP_REFERER'] = $from;
	return SNN_TR_Front::background( $home . $uri, $home, array( 'de' ) );
};
$ok( 'REST from a German page', 'de' === $ask( '/wp-json/wc/store/v1/cart', home_url( '/de/cart/' ) ) );
$ok( 'a comment from a German page', 'de' === $ask( '/wp-comments-post.php', home_url( '/de/post/?a=1' ) ) );
$ok( 'REST from an English page', '' === $ask( '/wp-json/wc/store/v1/cart', home_url( '/cart/' ) ) );
$ok( 'REST from the editor', '' === $ask( '/wp-json/wp/v2/pages/1', admin_url( 'post.php?post=1' ) ) );
$ok( 'REST from another website', '' === $ask( '/wp-json/wp/v2/pages', 'https://other.example' . $home . '/de/' ) );
$ok( 'a page is not such a request', '' === $ask( '/about/', home_url( '/de/' ) ) );
$_GET['context'] = 'edit';
$ok( 'never data to edit', '' === $ask( '/wp-json/wp/v2/pages/1', home_url( '/de/' ) ) );
unset( $_GET['context'], $_SERVER['HTTP_REFERER'] );

echo "# On a German page\n";
wp_set_current_user( 0 );
SNN_TR_Front::activate( 'de' );
$ok( 'a category', 'Tee &amp; Marmelade' === get_term( $cat )->name && 'Alle <em>Marmeladen</em>' === get_term( $cat )->description );
$ok( 'also in a list', in_array( 'Tee &amp; Marmelade', wp_list_pluck( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) ), 'name' ), true ) );
$labels = wp_list_pluck( wp_get_nav_menu_items( $menu ), 'title' );
$ok( 'a menu: its own label and that of its page', array( 'Eigener Text', 'Listentest' ) === array_values( $labels ) );
$html = do_blocks( '<!-- wp:navigation {"ref":' . $nav . '} /-->' );
$ok( 'the Navigation block, with its name for screen readers', false !== strpos( $html, 'Unsere <strong>Marmelade</strong>' ) && false !== strpos( $html, 'aria-label="Test nav"' ) );
$ok( 'a custom field', 'Eine Zeile' === get_post_meta( $page, 'tr_line', true ) && array( 'Eine Zeile' ) === get_post_meta( $page, 'tr_line' ) );
$ok( 'a list: the translated ones, the others in the source', array( 'Erstens', 'Second' ) === get_post_meta( $page, 'tr_list', true ) );
$ok( 'rich text keeps its paragraph', '<p>Etwas <em>reicher</em> Text</p>' === get_post_meta( $page, 'tr_rich', true ) );
$ok( 'a choice stays', 'red' === get_post_meta( $page, 'tr_pick', true ) );
$find = function ( $words ) {
	return ( new WP_Query( array( 's' => $words, 'post_type' => 'page', 'fields' => 'ids', 'posts_per_page' => 50 ) ) )->posts;
};
$ok( 'the search finds German words', in_array( $page, $find( 'Quittenmarmelade' ), true ) );
$ok( 'all of the words, not any', ! in_array( $page, $find( 'Quittenmarmelade Xylophon' ), true ) );
$ok( 'a word left out with a minus', ! in_array( $page, $find( 'Quittenmarmelade -Eine' ), true ) );
$ok( 'the source is still found', in_array( $page, $find( 'Quince' ), true ) );
$ok( 'nothing of a protected page', ! in_array( $lock, $find( 'Gesperrte' ), true ) );
$ok( 'a redirect stays in the language', home_url( '/de/x/' ) === apply_filters( 'wp_redirect', home_url( '/x/' ), 302 ) );
$ok( 'one to another website is not touched', 'https://other.example/x/' === apply_filters( 'wp_redirect', 'https://other.example/x/', 302 ) );
$ok( 'one to the admin neither', admin_url( 'index.php' ) === apply_filters( 'wp_redirect', admin_url( 'index.php' ), 302 ) );
SNN_TR_Front::pause();
$ok( 'the admin bar has the language of the person', 0 !== strpos( get_locale(), 'de' ) || 0 === strpos( (string) get_option( 'WPLANG' ), 'de' ) );
SNN_TR_Front::resume();
$ok( 'and the page goes on in German', 'de_DE' === get_locale() );
$link = '<a rel="alternate" lang="en" href="' . home_url( '/a/' ) . '">EN</a><a href="' . home_url( '/a/' ) . '">A</a>';
$ok( 'a link to another language is left alone, others stay in German', str_replace( home_url( '/a/' ) . '">A', home_url( '/de/a/' ) . '">A', $link ) === SNN_TR_Front::links( $link ) );

wp_set_current_user( $admin->ID );
array_map( function ( $id ) { wp_delete_post( $id, true ); }, $made );
wp_delete_term( $cat, 'category' );
wp_delete_nav_menu( $menu );
foreach ( $options as $o => $v ) {
	false === $v ? delete_option( $o ) : update_option( $o, $v );
}
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
