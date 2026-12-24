<?php
/**
 * The translation memory, the role Translator and the review.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/translation/tests/review-test.php
 * Makes its own content and people and removes them. Its sentences are taken out of the memory again.
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $info = null ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || null === $info ? '' : "\n     -> " . wp_json_encode( $info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . "\n";
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $admin );
$keep = array();
foreach ( array( 'snn_translation', 'snn_tr_paths', 'snn_tr_reviews', 'snn_tr_memory_filled' ) as $o ) {
	$keep[ $o ] = get_option( $o );
}
$set = function ( $more = array() ) {
	update_option( 'snn_translation', $more + array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de', 'fr' ) ) );
};
$set();
update_option( 'snn_tr_memory_filled', 'done' );
$mails = array();
add_filter( 'pre_wp_mail', function ( $x, $mail ) use ( &$mails ) {
	$mails[] = $mail;
	return true;
}, 10, 2 );

$made = array();
$b    = fn( $words, $id ) => '<!-- wp:snn/text ' . serialize_block_attributes( array( 'content' => $words, 'htmlId' => $id ) ) . ' /-->';
$make = function ( $title, array $texts, $status = 'publish' ) use ( &$made, $b ) {
	$body = '';
	foreach ( $texts as $id => $words ) {
		$body .= $b( $words, $id );
	}
	return $made[] = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => $status, 'post_title' => $title, 'post_content' => $body ) ) );
};
$save = function ( $page, $key, $text, $lang = 'de' ) {
	$seg = SNN_TR_Store::merged( (string) $page, $lang )[ $key ];
	return SNN_TR_Store::save( (string) $page, $lang, $key, $text, $seg['hash'] );
};
$seg  = fn( $page, $key, $lang = 'de' ) => SNN_TR_Store::merged( (string) $page, $lang )[ $key ];
$rest = function ( $route, $page, $more = array(), $method = 'POST' ) {
	$r = new WP_REST_Request( $method, '/snn/v1/translation/' . $route );
	foreach ( $more + array( 'doc' => (string) $page, 'lang' => 'de' ) as $k => $v ) {
		$r->set_param( $k, $v );
	}
	return rest_do_request( $r );
};

echo "# Memory\n";
$one = $make( 'Zq one', array( 'a' => 'Zqfresh bread every single morning', 'b' => 'Zqread our <strong>opening</strong> hours', 'c' => 'Zqkept as a draft' ) );
$save( $one, 'a|content', 'Zqfrisches Brot jeden Morgen' );
$save( $one, 'b|content', 'Zqunsere <1>Öffnungszeiten</1> lesen' );
SNN_TR_Store::save( (string) $one, 'de', 'c|content', 'Zqentwurf', $seg( $one, 'c|content' )['hash'], 1 );
$two = $make( 'Zq two', array( 'x' => 'Zqfresh bread every single morning', 'y' => 'Zqread our <strong>opening</strong> hours', 'z' => 'Zqfresh bread every single evening', 'd' => 'Zqkept as a draft', 'e' => 'Something else entirely here' ) );
$known = SNN_TR_Memory::known( SNN_TR_Store::merged( (string) $two, 'de' ), 'de' );
$ok( 'the same sentences are known on another page, drafts are not', array( 'x|content', 'y|content' ) === array_keys( $known ), array_keys( $known ) );
$ok( 'not in another language', array() === SNN_TR_Memory::known( SNN_TR_Store::merged( (string) $two, 'fr' ), 'fr' ) );
$offers = $rest( 'memory', $two, array( 'key' => 'z|content' ) )->get_data()['offers'];
$ok( 'a similar sentence is offered with its percent', 1 === count( $offers ) && 80 === $offers[0]['percent'] && 'Zqfrisches Brot jeden Morgen' === $offers[0]['target'], $offers );
$ok( 'nothing is offered for a sentence unlike all others', array() === $rest( 'memory', $two, array( 'key' => 'e|content' ) )->get_data()['offers'] );
$filled = (array) $rest( 'memory', $two, array( 'keys' => array( 'x|content', 'y|content', 'z|content' ) ) )->get_data()['saved'];
$ok( 'filled in as drafts to check', 2 === count( $filled ) && 2 === $seg( $two, 'x|content' )['ai'] && 'Zqunsere <1>Öffnungszeiten</1> lesen' === $seg( $two, 'y|content' )['target'], $filled );
SNN_TR_Store::approve( (string) $two, 'de', array( 'x|content' ) );
$ok( 'confirmed with one click', 0 === $seg( $two, 'x|content' )['ai'] );
$save( $one, 'a|content', 'Zqfrisches Brot' );
$save( $one, 'a|content', 'Zqfrisches Brot, jeden Morgen' );
global $wpdb;
$rows = fn( $like ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . SNN_TR_Memory::table() . ' WHERE source LIKE %s AND doc = %s', $like, $one ) );
$ok( 'typing in steps leaves one sentence, not three', 1 === $rows( 'Zqfresh bread every single morning' ) );
$save( $one, 'a|content', '' );
$ok( 'an emptied translation is forgotten', 0 === $rows( 'Zqfresh bread every single morning' ) );
$ok( 'an address is never learned', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SNN_TR_Memory::table() . " WHERE source LIKE 'zq-%'" ) );
$ok( 'markup of the sentence decides: one with other tags is not filled in', array() === SNN_TR_Memory::known( array( 'k' => array( 'status' => 'new', 'type' => 'rich', 'value' => 'Zqread our opening hours', 'shown' => 'Zqread our opening hours', 'target' => '', 'hash' => 'h' ) ), 'de' ) );
$ok( 'and is offered without the tags it does not have', 'Zqunsere Öffnungszeiten lesen' === ( SNN_TR_Memory::offers( array( 'type' => 'rich', 'value' => 'Zqread our opening hours!', 'shown' => 'Zqread our opening hours!', 'target' => '', 'status' => 'new' ), 'de' )[0]['target'] ?? '' ) );
$set( array( 'memory' => '' ) );
$ok( 'switched off: nothing offered', array() === $rest( 'memory', $two, array( 'key' => 'z|content' ) )->get_data()['offers'] );
$set();
delete_option( 'snn_tr_memory_filled' );
$wpdb->query( 'DELETE FROM ' . SNN_TR_Memory::table() . " WHERE source LIKE 'Zq%'" );
for ( $i = 0; $i < 200 && 'done' !== get_option( 'snn_tr_memory_filled' ); $i++ ) {
	SNN_TR_Memory::fill();
}
$ok( 'older translations are taken over once', 2 === (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT hash) FROM ' . SNN_TR_Memory::table() . " WHERE source LIKE 'Zq%'" ), $wpdb->get_col( 'SELECT source FROM ' . SNN_TR_Memory::table() . " WHERE source LIKE 'Zq%'" ) );

echo "# The role Translator\n";
SNN_TR_Review::role();
$person = wp_insert_user( array( 'user_login' => 'snn_tr_test', 'user_pass' => wp_generate_password(), 'user_email' => 'snn-tr@example.com', 'role' => SNN_TR_Review::ROLE, 'display_name' => 'Tina' ) );
$three  = $make( 'Zq three', array( 'a' => 'Zqnew words', 'b' => 'Zqmore words' ) );
$secret = $make( 'Zq secret', array( 'a' => 'Zqsecret' ), 'private' );
wp_set_current_user( $person );
$status = fn( $route, $page, $more = array() ) => $rest( $route, $page, $more )->get_status();
$ok( 'translates a page, but cannot edit it', SNN_TR_Store::can( (string) $three ) && ! current_user_can( 'edit_post', $three ) && 200 === $status( 'save', $three, array( 'key' => 'a|content', 'target' => 'Zqneue Worte', 'hash' => $seg( $three, 'a|content' )['hash'] ) ) );
$ok( 'cannot publish, take offline, write notes or send back', array( 403, 403, 403, 403 ) === array( $status( 'publish', $three ), $status( 'unpublish', $three ), $status( 'note', $three, array( 'key' => 'a|content', 'text' => 'x' ) ), $status( 'back', $three ) ) );
$ok( 'nor private pages, plugins, or the memory as a whole', 403 === $status( 'save', $secret ) && ! SNN_TR_Store::can( 'plugin-woocommerce' ) && 403 === $status( 'forget', $three, array( 'all' => 1 ) ) );
$ok( 'site name, categories and texts seen on pages: yes', SNN_TR_Store::can( 'site' ) && SNN_TR_Store::can( 'terms' ) && SNN_TR_Store::can( 'strings' ) && ! SNN_TR_Store::can( 'terms', true ) );
update_user_meta( $person, SNN_TR_Review::LANGS, array( 'fr' ) );
$ok( 'only the own language', 403 === $status( 'memory', $three, array( 'key' => 'a|content' ) ) && 200 === $status( 'memory', $three, array( 'key' => 'a|content', 'lang' => 'fr' ) ) && array( 'fr' ) === array_keys( SNN_TR_Review::mine( SNN_TR_Languages::targets() ) ) );
delete_user_meta( $person, SNN_TR_Review::LANGS );
$ok( 'WooCommerce lets translators into the admin area', false === apply_filters( 'woocommerce_prevent_admin_access', true ) );
$ok( 'after the login: the Translation screen', false !== strpos( apply_filters( 'login_redirect', admin_url(), '', get_userdata( $person ) ), 'page=snn-translation' ) );

echo "# Review\n";
$ok( 'review off: a saved text is done', 0 === $seg( $three, 'a|content' )['ai'] );
$set( array( 'review' => 1, 'review_mail' => 'boss@example.com' ) );
$ok( 'too early: open texts', is_wp_error( SNN_TR_Review::ask( (string) $three, 'de' ) ) );
$save( $three, 'a|content', 'Zqneue Wörter' );
$save( $three, 'b|content', 'Zqmehr Wörter' );
$save( $three, 'post:title', 'Zq drei' );
$ok( 'what a translator saves waits', 3 === $seg( $three, 'a|content' )['ai'] );
$ok( 'nobody confirms the own text', array() === SNN_TR_Store::approve( (string) $three, 'de', array( 'a|content' ) ) );
$ok( 'and it is not in the memory yet', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SNN_TR_Memory::table() . " WHERE target = 'Zqneue Wörter'" ) );
SNN_TR_Store::save( (string) $three, 'de', 'b|content', 'Zqmehr KI', $seg( $three, 'b|content' )['hash'], 1 );
$ok( 'an AI draft must be read before it is sent', is_wp_error( SNN_TR_Review::ask( (string) $three, 'de' ) ) );
SNN_TR_Store::approve( (string) $three, 'de', array( 'b|content' ) );
$ok( 'then it waits like the own texts', 3 === $seg( $three, 'b|content' )['ai'] );
$sent = SNN_TR_Review::ask( (string) $three, 'de' );
$ok( 'sent, with an email and a link', 'asked' === $sent['state'] && 1 === count( $mails ) && 'boss@example.com' === $mails[0]['to'] && false !== strpos( $mails[0]['message'], 'doc=' . $three ) && false !== strpos( $mails[0]['message'], 'Tina' ), $mails );
wp_set_current_user( $admin );
$waits = SNN_TR_Review::waiting();
$ok( 'on the overview of the reviewer', in_array( (string) $three, array_column( $waits, 'doc' ), true ), $waits );
$no = SNN_TR_Store::publish( (string) $three, 'de' );
$ok( 'cannot be published unchecked', is_wp_error( $no ) && 'snn_tr_check' === $no->get_error_code() );
$ok( 'sending back needs a note', is_wp_error( SNN_TR_Review::back( (string) $three, 'de' ) ) );
$ok( 'a note', 200 === $status( 'note', $three, array( 'key' => 'a|content', 'text' => 'Please <b>shorter</b>' ) ) && 'Please shorter' === $seg( $three, 'a|content' )['ask']['text'] );
SNN_TR_Store::approve( (string) $three, 'de', array( 'b|content', 'post:title' ) );
$ok( 'sent back, with an email to the translator', 'back' === ( SNN_TR_Review::back( (string) $three, 'de' )['state'] ?? '' ) && 'snn-tr@example.com' === $mails[1]['to'] && false !== strpos( $mails[1]['message'], 'Please shorter' ) );
wp_set_current_user( $person );
$ok( 'on the overview of the translator', in_array( (string) $three, array_column( SNN_TR_Review::waiting(), 'doc' ), true ) );
$ok( 'cannot be sent again before the note is dealt with', is_wp_error( SNN_TR_Review::ask( (string) $three, 'de' ) ) );
$save( $three, 'a|content', 'Zqkurz' );
$ok( 'a new text takes the note away', ! isset( $seg( $three, 'a|content' )['ask'] ) && 'asked' === ( SNN_TR_Review::ask( (string) $three, 'de' )['state'] ?? '' ) );
wp_set_current_user( $admin );
SNN_TR_Store::approve( (string) $three, 'de', array( 'a|content' ) );
$ok( 'checked: it is remembered and goes online', 1 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SNN_TR_Memory::table() . " WHERE target = 'Zqkurz'" ) && true === SNN_TR_Store::publish( (string) $three, 'de' ) );
$ok( 'and off the list', ! in_array( (string) $three, array_column( SNN_TR_Review::waiting(), 'doc' ), true ) );
$save( $three, 'a|content', 'Zqkürzer' );
$ok( 'what a reviewer writes needs nobody else', 0 === $seg( $three, 'a|content' )['ai'] && true === SNN_TR_Store::publish( (string) $three, 'de' ) );

wp_delete_user( $person );
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
$wpdb->query( 'DELETE FROM ' . SNN_TR_Memory::table() . " WHERE source LIKE 'Zq%'" );
foreach ( $keep as $o => $value ) {
	false === $value ? delete_option( $o ) : update_option( $o, $value, 'snn_translation' === $o || 'snn_tr_memory_filled' === $o );
}
remove_all_actions( 'shutdown' );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
