<?php
/**
 * SNN Translate: plugins and themes, and the word counts. Run: SNN_WP_LOAD=/path/to/wp-load.php php plugins-test.php
 * Makes a small plugin and a page of its own and removes them; the settings are put back at the end.
 */

require getenv( 'SNN_WP_LOAD' );
add_filter( 'snn_translation_memory', '__return_false' ); // Test sentences stay out of it: review-test.php tests it.
add_filter( 'snn_translation_publish_partial', '__return_true' ); // One text of a page goes online here.

$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond, $more = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond || null === $more ? '' : '  ' . wp_json_encode( $more ) ) . "\n";
};

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$before = get_option( SNN_TR_Languages::OPTION );
$scans  = get_option( SNN_TR_Bundles::SCANS );
$index  = get_option( SNN_TR_Files::INDEX );
update_option( SNN_TR_Languages::OPTION, array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de', 'pl', 'ja' ) ) );

$dir = WP_PLUGIN_DIR . '/snn-test-texts';
$doc = 'plugin-snn-test-texts';
wp_mkdir_p( $dir . '/templates' );
wp_mkdir_p( $dir . '/admin' );
wp_mkdir_p( $dir . '/build/chunks' );
wp_mkdir_p( $dir . '/card' );
wp_mkdir_p( $dir . '/node_modules/x' );
// Everything back, also when the test ends early.
$back = function () use ( $doc, $dir, $scans, $index, $before ) {
	global $wpdb;
	SNN_TR_Store::unpublish( $doc, 'en' );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}snn_tr_words WHERE target = 'Keep settings'" ); // Its text left the plugin in the update.
	$wpdb->query( "DELETE w FROM {$wpdb->prefix}snn_tr_words w JOIN {$wpdb->prefix}snn_tr_texts t ON t.skey = w.skey WHERE t.bundle = '$doc'" );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}snn_tr_texts WHERE bundle = '$doc'" );
	foreach ( glob( WP_LANG_DIR . '/{snn,plugins}/snn-test-texts-*', GLOB_BRACE ) as $left ) {
		unlink( $left );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	$GLOBALS['wp_filesystem']->delete( $dir, true );
	wp_clean_plugins_cache();
	false === $scans ? delete_option( SNN_TR_Bundles::SCANS ) : update_option( SNN_TR_Bundles::SCANS, $scans, false );
	false === $index ? delete_option( SNN_TR_Files::INDEX ) : update_option( SNN_TR_Files::INDEX, $index, true );
	false === $before ? delete_option( SNN_TR_Languages::OPTION ) : update_option( SNN_TR_Languages::OPTION, $before );
};
register_shutdown_function( $back );

$put = function ( $path, $code ) use ( $dir ) {
	file_put_contents( $dir . '/' . $path, $code );
};
$put( 'snn-test-texts.php', "<?php\n/*\nPlugin Name: SNN Test Texts\nDescription: Made by a test\nVersion: 1.0\nText Domain: snn-test-texts\n*/\n" );
$put(
	'templates/cart.php',
	<<<'PHP'
<?php
namespace Test;
// translators: %s: name of a shop
echo sprintf( \__( 'Welcome to %s', 'snn-test-texts' ), 'x' );
esc_html_e( "It's \"new\"\u{2026}", 'snn-test-texts' );
_n( 'One item', '%d items', count( $a[1] ), 'snn-test-texts' );
_n( '%d day', '%d days', foo( 1, 2 ), "snn-test-texts" );
_x( 'Order', 'verb', 'snn-test-texts' );
_x( 'Order', 'noun', 'snn-test-texts' );
__( 'Read the <a href="%s">terms</a> & <strong>rules</strong>', 'snn-test-texts' );
__( 'Terms & Conditions', 'snn-test-texts' );
__( 'Long ' . 'text', 'snn-test-texts' );
__( 'By constant', Plugin::DOMAIN );
__( 'Core text' );
__( $variable, 'snn-test-texts' );
__( 'Other' . $x, 'snn-test-texts' );
$object->__( 'A method', 'snn-test-texts' );
function __( $a, $b ) {}
__( '%s: %s', 'snn-test-texts' );
__( '%1$s of %2$s', 'snn-test-texts' );
__( 'From %s to %s', 'snn-test-texts' );
PHP
);
$put( 'admin/screen.php', "<?php __( 'Save settings', 'snn-test-texts' ); __( 'Terms & Conditions', 'snn-test-texts' );" );
$put( 'build/app.js', 'const a=(0,i.__)("Pay \u201cnow\u201d","snn-test-texts"),b=Object(i._n)("%d coin","%d coins",n(1,"x"),"snn-test-texts");e._n("junk","more",x);(0,i.__)("No domain");(0,i._x)(`Close`,\'button\',"snn-test-texts")' );
$put( 'build/app.min.js', 'x((0,i.__)("Only in the small copy","snn-test-texts"))' );
$put( 'build/chunks/late.js', '"use strict";(globalThis.webpackChunktest=globalThis.webpackChunktest||[]).push([[1],{1:()=>{(0,i.__)("Loaded late","snn-test-texts")}}]);' );
$put( 'card/block.json', '{"name":"test/card","title":"Card","description":"Shows a card","textdomain":"snn-test-texts"}' );
$put( 'node_modules/x/x.php', "<?php __( 'Never', 'snn-test-texts' );" );
wp_clean_plugins_cache();

$scan = function () use ( $doc ) {
	$step = array( 'done' => 0, 'id' => 0 );
	do {
		$step = SNN_TR_Bundles::scan( $doc, $step['done'], $step['id'], 0.0001 ); // Many short steps, as on a slow host.
	} while ( ! is_wp_error( $step ) && ! $step['finished'] );
	return $step;
};
$texts = function ( $lang ) use ( $doc ) {
	$out = array();
	foreach ( SNN_TR_Bundles::merged( $doc, $lang ) as $seg ) {
		$out[ $seg['value'] . ( strpos( $seg['label'], 'verb' ) === 0 ? '|verb' : '' ) ] = $seg;
	}
	return $out;
};
$save = function ( $lang, array $map, $ai = false ) use ( $doc, $texts ) {
	$all   = $texts( $lang );
	$items = array();
	foreach ( $map as $source => $target ) {
		$items[ $all[ $source ]['key'] ] = array( $target, $all[ $source ]['hash'] );
	}
	return SNN_TR_Store::save_many( $doc, $lang, $items, $ai );
};

echo "# Scan\n";
$step = $scan();
$ok( 'finishes in short steps', ! is_wp_error( $step ) && $step['finished'], $step );
$de = $texts( 'de' );
foreach ( array( 'Welcome to %s', "It's \"new\"…", 'One item', '%d items', '%d day', 'Order', 'Order|verb', 'Terms & Conditions', 'Long text', 'By constant', 'Save settings', 'Pay “now”', '%d coins', 'Close', 'Loaded late', 'Card', 'Shows a card', 'SNN Test Texts', 'Made by a test', '%1$s of %2$s' ) as $text ) {
	$ok( 'finds ' . $text, isset( $de[ $text ] ) );
}
foreach ( array( 'Core text', 'Other', 'A method', 'junk', 'No domain', 'Never', '%s: %s', 'Only in the small copy' ) as $text ) {
	$ok( 'leaves out ' . $text, ! isset( $de[ $text ] ) );
}
$ok( 'the note for translators', 'name of a shop' === substr( $de['Welcome to %s']['note'], -14 ) );
$ok( 'website and admin area', 0 === $de['Welcome to %s']['area'] && 2 === $de['Save settings']['area'] && 0 === $de['Terms & Conditions']['area'] );
$ok( 'plural forms: German 2, Polish 3, Japanese 1', 3 === count( array_filter( array_keys( $texts( 'pl' ) ), function ( $t ) { return false !== strpos( $t, 'day' ); } ) ) + 1 && isset( $texts( 'ja' )['%d items'] ) && ! isset( $texts( 'ja' )['One item'] ), array_keys( $texts( 'pl' ) ) );

echo "# Checks\n";
$r = $save( 'de', array( 'From %s to %s' => 'Bis %s', 'Welcome to %s' => 'Willkommen', '%1$s of %2$s' => '%2$s von %1$s' ) );
$ok( 'a lost placeholder is refused, a changed order of numbered ones is fine', 2 === count( $r['errors'] ) && 1 === count( $r['saved'] ) );
$ok( 'placeholders may be numbered', ! is_wp_error( SNN_TR_Text::clean_target( 'rich', 'Bis %2$s ab %1$s', 'From %s to %s' ) ) && is_wp_error( SNN_TR_Text::clean_target( 'rich', '%d von %s', '%s of %d' ) ) );
$ok( 'the same text as the original is not stored', 0 === count( array_filter( array_column( $save( 'en', array( 'Order' => 'Order' ) )['saved'], 'mine' ) ) ) );

echo "# Publishing\n";
$save(
	'de',
	array(
		'Welcome to %s'      => 'Willkommen bei %s',
		'Terms & Conditions' => 'AGB & "Mehr" <script>x</script>',
		'Read the <a href="%s">terms</a> & <strong>rules</strong>' => '<2>Regeln</2> & <1>AGB</1> lesen',
		'Order|verb'         => 'Bestellen',
		'Order'              => 'Bestellung',
		'One item'           => 'Ein Artikel',
		'%d items'           => '%d Artikel',
		'%d day'             => '%d Tag',
		'Pay “now”'          => 'Jetzt „zahlen“',
		'%d coin'            => '%d Münze',
		'%d coins'           => '%d Münzen',
		'Loaded late'        => 'Spät geladen',
	)
);
$ok( 'saved work is not live yet', SNN_TR_Store::unpublished( $doc, 'de' ) && ! SNN_TR_Store::is_live( $doc, 'de' ) );
$count = SNN_TR_Bundles::count( $doc, 'de' );
$ok( 'progress in words and own texts', 13 === $count['mine'] && $count['words_done'] > 10 && $count['words'] > $count['words_done'], $count );
$ok( 'publishes', true === SNN_TR_Store::publish( $doc, 'de' ) && SNN_TR_Store::is_live( $doc, 'de' ) && ! SNN_TR_Store::unpublished( $doc, 'de' ) );
$save( 'en', array( 'Save settings' => 'Keep settings' ) );
SNN_TR_Store::publish( $doc, 'en' );
SNN_TR_Files::boot();

$d = 'snn-test-texts';
$ok( 'the original language can be reworded', 'Keep settings' === __( 'Save settings', $d ) && 'Long text' === __( 'Long text', $d ) );
switch_to_locale( 'de_DE' );
$ok( 'a plugin without any language pack', 'Willkommen bei %s' === __( 'Welcome to %s', $d ) );
$ok( 'context', 'Bestellen' === _x( 'Order', 'verb', $d ) && 'Bestellung' === _x( 'Order', 'noun', $d ) );
$ok( 'plural', 'Ein Artikel' === _n( 'One item', '%d items', 1, $d ) && '%d Artikel' === _n( 'One item', '%d items', 0, $d ) );
$ok( 'a plural with a missing form stays as it is', '%d days' === _n( '%d day', '%d days', 3, $d ) );
$ok( 'markup keeps its address, in another order', '<strong>Regeln</strong> & <a href="%s">AGB</a> lesen' === __( 'Read the <a href="%s">terms</a> & <strong>rules</strong>', $d ), __( 'Read the <a href="%s">terms</a> & <strong>rules</strong>', $d ) );
$ok( '& and quotes stay, a typed tag does not work', 'AGB & "Mehr" &lt;script>x&lt;/script>' === __( 'Terms & Conditions', $d ), __( 'Terms & Conditions', $d ) );
$ok( 'an untranslated text', 'Long text' === __( 'Long text', $d ) );

echo "# Scripts\n";
wp_register_script( 'snn-test-app', plugins_url( 'snn-test-texts/build/app.min.js' ), array( 'wp-i18n' ), '1', true );
wp_register_script( 'snn-test-other', plugins_url( 'snn-test-texts/other/x.js' ), array( 'wp-i18n' ), '1', true );
$data = json_decode( (string) load_script_textdomain( 'snn-test-app', $d ), true )['locale_data']['messages'] ?? array();
$ok( 'a script gets its texts', array( 'Jetzt „zahlen“' ) === ( $data['Pay “now”'] ?? null ) && array( '%d Münze', '%d Münzen' ) === ( $data['%d coin'] ?? null ), $data );
$ok( 'and those of the parts it loads later', array( 'Spät geladen' ) === ( $data['Loaded late'] ?? null ) );
$ok( 'but not those of PHP', ! isset( $data['Welcome to %s'] ) );
$ok( 'another script gets none', ! load_script_textdomain( 'snn-test-other', $d ) );
restore_previous_locale();
$ok( 'back in English', 'Welcome to %s' === __( 'Welcome to %s', $d ) );

echo "# With a language pack\n";
wp_mkdir_p( WP_LANG_DIR . '/plugins' );
$pack = WP_LANG_DIR . '/plugins/snn-test-texts-de_DE.l10n.php';
file_put_contents( $pack, '<?php return ' . var_export( array( 'plural-forms' => 'nplurals=2; plural=(n != 1);', 'messages' => array( 'Welcome to %s' => 'Paket %s', 'Long text' => 'Langer Text', '%d day' => "%d Tag\0%d Tage" ) ), true ) . ';' );
$json = WP_LANG_DIR . '/plugins/snn-test-texts-de_DE-' . md5( 'build/app.js' ) . '.json';
file_put_contents( $json, '{"domain":"messages","locale_data":{"messages":{"":{"domain":"messages","plural-forms":"nplurals=2; plural=(n != 1);","lang":"de"},"button\u0004Close":["Schließen"],"Pay \u201cnow\u201d":["Paket zahlen"]}}}' );
wp_cache_delete( md5( WP_LANG_DIR . '/plugins/' ), 'translation_files' );
// The class keeps language packs in memory for a request, so this part runs in one of its own.
$run = function ( $code ) {
	$file = wp_tempnam( 'snn-test' );
	file_put_contents( $file, '<?php require getenv( "SNN_WP_LOAD" ); wp_set_current_user( ' . get_current_user_id() . ' ); $doc = "plugin-snn-test-texts"; $d = "snn-test-texts"; ' . $code );
	$out = shell_exec( 'SNN_WP_LOAD=' . escapeshellarg( getenv( 'SNN_WP_LOAD' ) ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1' );
	unlink( $file );
	return json_decode( (string) $out, true ) ?? $out;
};
$r = $run( 'switch_to_locale( "de_DE" ); wp_register_script( "snn-test-app", plugins_url( "snn-test-texts/build/app.js" ), array(), "1", true ); $js = json_decode( (string) load_script_textdomain( "snn-test-app", $d ), true )["locale_data"]["messages"]; $m = array(); foreach ( SNN_TR_Bundles::merged( $doc, "de" ) as $s ) { $m[ $s["value"] ] = array( $s["target"], $s["pack"], $s["mine"] ); } echo wp_json_encode( array( __( "Welcome to %s", $d ), __( "Long text", $d ), _n( "%d day", "%d days", 3, $d ), $js, $m, SNN_TR_Bundles::search( "langer text", "de" )[0]["shown"] ?? "" ) );' );
$ok( 'ours wins, the pack fills the rest', 'Willkommen bei %s' === $r[0] && 'Langer Text' === $r[1] && '%d Tage' === $r[2], $r );
$ok( 'in scripts too', array( 'Jetzt „zahlen“' ) === $r[3]['Pay “now”'] && array( 'Schließen' ) === $r[3]["button\4Close"] );
$ok( 'the editor shows the pack', array( 'Langer Text', true, false ) === $r[4]['Long text'] && array( 'Willkommen bei %s', false, true ) === $r[4]['Welcome to %s'] && array( 'Schließen', true, false ) === $r[4]['Close'] );
$ok( 'the search finds a text by what the pack says', 'Long text' === $r[5] );
$r = $run( '$s = null; foreach ( SNN_TR_Bundles::merged( $doc, "de" ) as $x ) { if ( "Welcome to %s" === $x["value"] ) { $s = $x; } } $a = SNN_TR_Store::save( $doc, "de", $s["key"], "", $s["hash"] ); $un = SNN_TR_Store::unpublished( $doc, "de" ); SNN_TR_Store::publish( $doc, "de" ); switch_to_locale( "de_DE" ); echo wp_json_encode( array( $a["target"], $a["mine"], $un, SNN_TR_Files::has( $d, "", "Welcome to %s", "de" ), __( "Welcome to %s", $d ) ) );' );
$ok( 'removing ours brings the pack back', array( 'Paket %s', false, true, false, 'Paket %s' ) === $r, $r );
unlink( $pack );
unlink( $json );
wp_cache_delete( md5( WP_LANG_DIR . '/plugins/' ), 'translation_files' );

echo "# An update of the plugin\n";
$put( 'admin/screen.php', "<?php __( 'A new text', 'snn-test-texts' );" );
$put( 'snn-test-texts.php', str_replace( 'Version: 1.0', 'Version: 1.1', file_get_contents( $dir . '/snn-test-texts.php' ) ) );
wp_clean_plugins_cache();
$r = $run( '$old = SNN_TR_Bundles::scan_of( $doc )["old"]; $s = array( "done" => 0, "id" => 0 ); do { $s = SNN_TR_Bundles::scan( $doc, $s["done"], $s["id"] ); } while ( ! $s["finished"] ); $m = array_column( SNN_TR_Bundles::merged( $doc, "de" ), "target", "value" ); echo wp_json_encode( array( $old, SNN_TR_Bundles::scan_of( $doc )["old"], isset( $m["A new text"] ), isset( $m["Save settings"] ), $m["Order"], SNN_TR_Files::has( $d, "", "Terms & Conditions", "de" ) ) );' );
$ok( 'is noticed, and a new scan keeps the translations', array( true, false, true, false, 'Bestellung', true ) === $r, $r );

echo "# .po files\n";
$po = SNN_TR_Bundles::export( $doc, 'de' );
$ok( 'export', false !== strpos( $po, 'msgctxt "verb"' ) && false !== strpos( $po, 'msgstr[1] "%d Artikel"' ) && false !== strpos( $po, 'nplurals=2' ) );
$file = wp_tempnam( 'snn-test' );
file_put_contents( $file, str_replace( array( 'Bestellung', 'msgid "Long text"' . "\n" . 'msgstr ""' ), array( 'Auftrag', 'msgid "Long text"' . "\n" . 'msgstr "Aus der Datei"' ), $po ) . "\nmsgid \"Not here\"\nmsgstr \"Nicht da\"\n" );
$r = SNN_TR_Bundles::import( $doc, 'de', $file );
$m = array_column( SNN_TR_Bundles::merged( $doc, 'de' ), 'target', 'value' );
$ok( 'import takes over what differs', ! is_wp_error( $r ) && 2 === $r['taken'] && 1 === $r['unknown'] && 0 === $r['errors'] && 'Aus der Datei' === $m['Long text'], $r );
$ok( 'a file for another language is refused', is_wp_error( SNN_TR_Bundles::import( $doc, 'pl', $file ) ) );
unlink( $file );

$ok( 'no raw carriage return in the file', false === strpos( SNN_TR_Bundles::export( $doc, 'de' ), "\r" ) );

echo "# Drafts, taking offline, rights\n";
$r = $save( 'de', array( 'By constant' => 'Per Konstante' ), true );
$ok( 'an AI draft is marked and can be confirmed', reset( $r['saved'] )['ai'] && 1 === count( SNN_TR_Store::approve( $doc, 'de', array_keys( $r['saved'] ) ) ) );
SNN_TR_Store::unpublish( $doc, 'de' );
$ok( 'offline: the files are gone, the work stays', ! SNN_TR_Store::is_live( $doc, 'de' ) && ! isset( SNN_TR_Files::index()['de'][ $d ] ) && SNN_TR_Store::unpublished( $doc, 'de' ) && ! glob( SNN_TR_Files::dir() . 'snn-test-texts-de.*' ) );
$editor = wp_insert_user( array( 'user_login' => 'snn-test-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $editor );
$status = function ( $method, $route, $body = array() ) {
	$q = new WP_REST_Request( $method, '/snn/v1/translation/' . $route );
	$q->set_body_params( $body );
	$q->set_query_params( $body );
	return rest_do_request( $q )->get_status();
};
$ok( 'an editor cannot change, scan or search plugins', 403 === $status( 'POST', 'publish', array( 'doc' => $doc, 'lang' => 'de' ) ) && 403 === $status( 'POST', 'scan', array( 'doc' => $doc ) ) && 403 === $status( 'GET', 'search', array( 's' => 'x', 'lang' => 'de' ) ) );
wp_set_current_user( $admin->ID );
$ok( 'an administrator can', 200 === $status( 'GET', 'search', array( 's' => 'x', 'lang' => 'de' ) ) );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );

echo "# Words\n";
foreach ( array( 'Add 2 items' => 3, '%s of %d' => 1, '<p>Don\'t <b>stop</b></p><p>now</p>' => 3, '{post_title} by us' => 2, '日本語' => 3, 'Hello&nbsp;world' => 2 ) as $text => $words ) {
	$ok( $text . ' = ' . $words, $words === SNN_TR_Text::words( $text ), SNN_TR_Text::words( $text ) );
}
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Three short words', 'post_content' => '<!-- wp:paragraph --><p>Two words</p><!-- /wp:paragraph -->' ) );
$c    = SNN_TR_Counts::of( (string) $page, 'de' );
$ok( 'a page: 5 words, nothing done', 5 === $c['words'] && 0 === $c['words_done'], $c );
$seg = SNN_TR_Store::merged( (string) $page, 'de' )['post:title'];
SNN_TR_Store::save( (string) $page, 'de', 'post:title', 'Drei kurze Wörter', $seg['hash'] );
$c = SNN_TR_Counts::of( (string) $page, 'de' );
$ok( 'counted again after a translation', 3 === $c['words_done'] && ! $c['live'], $c );
SNN_TR_Store::publish( (string) $page, 'de' );
wp_update_post( array( 'ID' => $page, 'post_title' => 'Four quite short words', 'post_modified_gmt' => '2020-01-01 00:00:00' ) );
SNN_TR_Counts::step( 60 );
$all = SNN_TR_Counts::overview();
$c   = SNN_TR_Counts::of( (string) $page, 'de' );
$ok( 'and after the page was changed', 6 === $c['words'] && 1 === $c['changed'] && 4 === $c['words_changed'] && $c['live'], $c );
$sum = 0;
foreach ( $all['types']['de'] as $t ) {
	$sum += $t['words'];
}
$ok( 'the overview adds up', 0 === $all['left'] && $sum === $all['languages']['de']['words'] && (string) $page === (string) key( $all['next']['de'] ), $all['languages']['de'] );
wp_delete_post( $page, true );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
