<?php
/**
 * Components and patterns inside a page: which of their texts it shows, and that they never stop its translation.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/translation/tests/shared-test.php
 * Every answer is compared with the page as WordPress renders it. Makes its own content and removes it.
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
add_filter( 'snn_translation_memory', '__return_false' ); // Test sentences stay out of it: review-test.php tests it.

$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $info = null ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || null === $info ? '' : "\n     -> " . wp_json_encode( $info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . "\n";
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$before = get_option( 'snn_translation' );
$paths  = get_option( 'snn_tr_paths' );
update_option( 'snn_translation', array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de' ), 'switcher' => 1 ) );

$made = array();
$make = function ( $type, $content, $title = 'Shared test' ) use ( &$made ) {
	return $made[] = wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) ) );
};
$props = function ( $id, array $list ) {
	update_post_meta( $id, SNN_Components::META_PROPS, wp_slash( wp_json_encode( $list ) ) );
};
$b    = fn( $name, $attrs, $in = null ) => null === $in ? "<!-- wp:$name " . serialize_block_attributes( $attrs ) . ' /-->' : "<!-- wp:$name " . serialize_block_attributes( $attrs ) . " -->$in<!-- /wp:$name -->";
$text = fn( $words, $id, $more = array() ) => $b( 'snn/text', array( 'content' => $words, 'htmlId' => $id, 'snnNodeId' => 'n_test' . $id ) + $more );
/** The texts of a master a page shows, sorted. */
$shows = function ( $page, $id ) {
	foreach ( SNN_TR_Shared::of( (string) $page, 'de' ) as $part ) {
		if ( (string) $id === $part['doc'] ) {
			$out = array();
			foreach ( $part['segments'] as $seg ) {
				if ( ! $seg['away'] ) {
					$out[] = $seg['shown'];
				}
			}
			sort( $out );
			return $out;
		}
	}
	return array();
};
/** The same, found in the rendered page. */
$really = function ( $page, $id ) {
	$GLOBALS['post'] = get_post( $page );
	setup_postdata( $GLOBALS['post'] );
	SNN_Components::reset_request();
	$html = apply_filters( 'the_content', get_post( $page )->post_content );
	$out  = array();
	foreach ( SNN_TR_Store::merged( (string) $id, 'de' ) as $seg ) {
		if ( ! SNN_TR_Text::is_address( $seg['type'] ) && false !== strpos( html_entity_decode( $html ), $seg['value'] ) ) {
			$out[] = $seg['shown'];
		}
	}
	sort( $out );
	return $out;
};
$same = function ( $label, $page, $id, array $want ) use ( $ok, $shows, $really ) {
	sort( $want );
	$ok( $label, $want === $shows( $page, $id ), $shows( $page, $id ) );
	$ok( $label . ' (as rendered)', $want === $really( $page, $id ), $really( $page, $id ) );
};

echo "# Which texts\n";
$card = $make( 'snn_component', $b( 'snn/div', array( 'htmlId' => 'sc' ), $text( 'M-title', 'sct' ) . $text( 'M-badge', 'scb' ) . $text( 'M-look', 'scl' ) . $b( 'snn/component-slot', array( 'name' => 'more' ), $text( 'M-slot', 'scs' ) ) . $text( 'M-fixed', 'scf' ) ), 'Shared card' );
$props( $card, array(
	array( 'id' => 'p_title', 'label' => 'Title', 'type' => 'value', 'bindings' => array( array( 'node' => 'n_testsct', 'path' => 'content' ) ) ),
	array( 'id' => 'p_badge', 'label' => 'Badge', 'type' => 'value', 'bindings' => array( array( 'node' => 'n_testscb', 'path' => '@visible' ) ) ),
	array( 'id' => 'p_look', 'label' => 'Look', 'type' => 'variant', 'default' => 'a', 'bindings' => array( array( 'node' => 'n_testscl', 'path' => 'content' ) ), 'options' => array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B', 'sets' => array( array( 'node' => 'n_testscl', 'path' => 'content', 'value' => 'M-variant' ) ) ) ) ),
) );
$use  = fn( $props, $slot = '' ) => $b( 'snn/component', array( 'componentId' => $card, 'props' => (object) $props ), $slot );
$own  = $b( 'snn/component-slot', array( 'name' => 'more' ), $text( 'Page words', 'pw' ) );
$same( 'nothing set: all but the variant', $make( 'page', $use( array() ) ), $card, array( 'M-title', 'M-badge', 'M-look', 'M-slot', 'M-fixed' ) );
$same( 'a text the page sets', $make( 'page', $use( array( 'p_title' => 'Own' ) ) ), $card, array( 'M-badge', 'M-look', 'M-slot', 'M-fixed' ) );
$ok( 'also when it sets the very same words', ! in_array( 'M-title', $shows( $make( 'page', $use( array( 'p_title' => 'M-title' ) ) ), $card ), true ) );
$same( 'a hidden part', $make( 'page', $use( array( 'p_badge' => false ) ) ), $card, array( 'M-title', 'M-look', 'M-slot', 'M-fixed' ) );
$same( 'a filled slot', $make( 'page', $use( array(), $own ) ), $card, array( 'M-title', 'M-badge', 'M-look', 'M-fixed' ) );
$same( 'the text of a variant', $make( 'page', $use( array( 'p_look' => 'b' ) ) ), $card, array( 'M-title', 'M-badge', 'M-variant', 'M-slot', 'M-fixed' ) );
$two = $make( 'page', $text( 'Top', 'tp' ) . $use( array( 'p_title' => 'One' ), $own ) . $text( 'Between', 'bt' ) . $use( array( 'p_badge' => false, 'p_look' => 'b' ), $own ), 'Two cards' );
$same( 'two copies: what either shows', $two, $card, array( 'M-title', 'M-badge', 'M-look', 'M-variant', 'M-fixed' ) );

$outer = $make( 'snn_component', $text( 'O-text', 'ot' ) . $b( 'snn/component', array( 'componentId' => $card, 'snnNodeId' => 'n_testoc', 'props' => array( 'p_title' => 'O-title' ) ) ), 'Shared outer' );
$props( $outer, array( array( 'id' => 'p_out', 'label' => 'Out', 'type' => 'value', 'bindings' => array( array( 'node' => 'n_testoc', 'path' => 'props.p_title' ) ) ) ) );
$nest = $make( 'page', $b( 'snn/component', array( 'componentId' => $outer ) ), 'Nested' );
$same( 'a component in a component: the outer one\'s texts', $nest, $outer, array( 'O-text', 'O-title' ) );
$same( 'and those of the inner one', $nest, $card, array( 'M-badge', 'M-look', 'M-slot', 'M-fixed' ) );
$deep = $make( 'page', $b( 'snn/component', array( 'componentId' => $outer, 'props' => array( 'p_out' => 'From the page' ) ) ), 'Nested own' );
$same( 'a text the page passes through to the inner one', $deep, $outer, array( 'O-text' ) );

$pattern = $make( 'wp_block', $text( 'P-words', 'pp' ) . '<!-- wp:paragraph --><p>P-core <strong>bold</strong></p><!-- /wp:paragraph -->' . $use( array( 'p_title' => 'P-title' ) ), 'Shared pattern' );
$pp      = $make( 'page', $text( 'Own words', 'ow' ) . '<!-- wp:block {"ref":' . $pattern . '} /-->', 'With pattern' );
$same( 'a synced pattern', $pp, $pattern, array( 'P-words', 'P-core <1>bold</1>', 'P-title' ) );
$ok( 'a component in it', array( 'M-badge', 'M-fixed', 'M-look', 'M-slot' ) === $shows( $pp, $card ), $shows( $pp, $card ) );
$self = $make( 'snn_component', $text( 'S-text', 'st' ), 'Shared self' );
wp_update_post( wp_slash( array( 'ID' => $self, 'post_content' => $text( 'S-text', 'st' ) . $b( 'snn/component', array( 'componentId' => $self ) ) ) ) );
$ok( 'a component inside itself ends', array( 'S-text' ) === $shows( $make( 'page', $b( 'snn/component', array( 'componentId' => $self ) ) ), $self ) );
$ok( 'a page without any', array() === SNN_TR_Shared::of( (string) $make( 'page', $text( 'Alone', 'al' ) ), 'de' ) );

echo "# Where they are used\n";
$ok( 'pages, also through components and patterns, each once', ! array_diff( array( $two, $nest, $deep, $pp ), SNN_TR_Shared::pages( $card ) ) && count( SNN_TR_Shared::pages( $card ) ) === count( array_unique( SNN_TR_Shared::pages( $card ) ) ) );
$ok( 'an ID that only begins alike is another one', ! in_array( $two, SNN_TR_Shared::pages( (int) substr( (string) $card, 0, -1 ) ), true ) );
$part = SNN_TR_Shared::of( (string) $two, 'de' )[0];
$ok( 'the section it is in first', 2 === $part['section'] );

echo "# Publishing\n";
$save = function ( $doc, array $only = array() ) {
	foreach ( SNN_TR_Store::merged( (string) $doc, 'de' ) as $key => $seg ) {
		if ( ! SNN_TR_Text::is_address( $seg['type'] ) && ( ! $only || in_array( $seg['shown'], $only, true ) ) ) {
			SNN_TR_Store::save( (string) $doc, 'de', $key, 'DE ' . $seg['shown'], $seg['hash'] );
		}
	}
};
$save( $two );
$ok( 'an open component does not stop the page', true === SNN_TR_Store::publish( (string) $two, 'de' ) );
$ok( 'and does not count in it', 100 === (int) floor( 100 * SNN_TR_Counts::of( (string) $two, 'de' )['done'] / SNN_TR_Counts::of( (string) $two, 'de' )['total'] ) );
$ok( 'the editor knows how many texts are still in the source language', 5 === SNN_TR_Shared::of( (string) $two, 'de' )[0]['open'] );
$save( $card, array( 'M-title', 'M-badge', 'M-look', 'M-variant', 'M-fixed' ) );
$now = SNN_TR_Shared::of( (string) $two, 'de' )[0];
$ok( 'what the page shows is done, the component is not complete', 0 === $now['open'] && is_wp_error( SNN_TR_Store::publish( (string) $card, 'de' ) ) );
$save( $card, array( 'M-slot' ) );
$ok( 'complete: it goes online', true === SNN_TR_Store::publish( (string) $card, 'de' ) && SNN_TR_Shared::of( (string) $two, 'de' )[0]['live'] );

echo "# Rights\n";
$editor = wp_insert_user( array( 'user_login' => 'snn_shared_test', 'user_pass' => wp_generate_password(), 'user_email' => 'snn-shared@example.com', 'role' => 'editor' ) );
wp_set_current_user( $editor );
$locked = SNN_TR_Shared::of( (string) $nest, 'de' );
$ok( 'an editor sees what is open, but gets no texts to change', $locked && ! $locked[0]['can'] && array() === $locked[0]['segments'] && $locked[0]['open'] > 0, $locked );
wp_set_current_user( $admin->ID );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );

foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
update_option( 'snn_translation', $before );
false === $paths ? delete_option( 'snn_tr_paths' ) : update_option( 'snn_tr_paths', $paths, false );
remove_all_actions( 'shutdown' );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
