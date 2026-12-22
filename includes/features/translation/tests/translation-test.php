<?php
/**
 * SNN Translate. Run: SNN_WP_LOAD=/path/to/wp-load.php php translation-test.php
 * Creates its own posts and removes them; the settings are put back at the end.
 */

require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n";
};

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$before = get_option( SNN_TR_Languages::OPTION );
update_option( SNN_TR_Languages::OPTION, array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de' ) ) );

echo "# Contract\n";
foreach ( SNN_Blocks::definitions() as $name => $def ) {
	$class = SNN_Blocks::class_of( $name );
	$own   = call_user_func( array( $class, 'attributes' ) );
	$types = call_user_func( array( $class, 'translatable' ) );
	$miss  = array();
	foreach ( $own as $attr => $schema ) {
		if ( 'string' === ( $schema['type'] ?? '' ) && ! isset( $types[ $attr ] ) ) {
			$miss[] = $attr;
		}
	}
	$ok( $name . ' declares every string attribute ' . implode( ',', $miss ), ! $miss );
}

echo "# Markers\n";
$html  = 'Ship <strong>faster</strong> &amp; <a href="/about/">safer</a><br>now';
$shown = SNN_TR_Text::split( $html )['text'];
$ok( 'tags become markers', 'Ship <1>faster</1> & <2>safer</2><3/>now' === $shown );
$ok( 'source round trip', SNN_TR_Text::join( $shown, $html ) === $html );
$ok( 'typed HTML is escaped', false === strpos( SNN_TR_Text::join( '<script>x</script> <1>a</1> <2>b</2><3/>', $html ), '<script' ) );
$ok( 'missing marker refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', 'ohne', $shown ) ) );
$ok( 'crossed markers refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', '<1>a<2></1>b</2><3/>', $shown ) ) );
$ok( 'added dynamic tag refused', is_wp_error( SNN_TR_Text::clean_target( 'text', 'Hallo {wp_user_email}', 'Hello' ) ) );
$ok( 'lost placeholder refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', 'Artikel', '%d items' ) ) );
$ok( 'extra percent refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', '%d % Artikel', '%d items' ) ) );
$ok( 'script link refused', is_wp_error( SNN_TR_Text::clean_target( 'url', 'javascript:alert(1)', '/a/' ) ) );

echo "# Addresses\n";
$p = SNN_TR_Front::parse( '/blog/de/about/?x=1', '/blog', array( 'de' ) );
$ok( 'prefix read and removed', array( 'de', '/blog/about/?x=1' ) === $p );
$ok( 'front page', array( 'de', '/blog/' ) === SNN_TR_Front::parse( '/blog/de', '/blog', array( 'de' ) ) );
$ok( 'a slug starting with de is not a language', '' === SNN_TR_Front::parse( '/blog/design/', '/blog', array( 'de' ) )[0] );
$home = untrailingslashit( get_option( 'home' ) );
$ok( 'link gets the prefix', SNN_TR_Front::url( $home . '/about/', 'de' ) === $home . '/de/about/' );
$ok( 'prefix not doubled', SNN_TR_Front::url( $home . '/de/about/', 'de' ) === $home . '/de/about/' );
$ok( 'back to the source', SNN_TR_Front::url( $home . '/de/about/', '' ) === $home . '/about/' );
$ok( 'files stay', SNN_TR_Front::url( $home . '/wp-content/a.jpg', 'de' ) === $home . '/wp-content/a.jpg' );
$ok( 'other sites stay', 'https://example.com/a/' === SNN_TR_Front::url( 'https://example.com/a/', 'de' ) );

$rows = array( 'a' => array( 'x', '', 'Add to cart' ), 'b' => array( 'x', '', 'Text color' ), 'c' => array( 'x', '', '%d items left' ), 'd' => array( 'x', '', 'Search' ) );
$seen = array_keys( SNN_TR_Front::printed( $rows, '<button>Add to cart</button><p>Choose a Text color here</p><b>3 items left</b><input placeholder="Search"><script>"Text color"</script>' ) );
$ok( 'only texts the page shows are listed', array( 'a', 'c', 'd' ) === $seen );

echo "# Store\n";
$content = '<!-- wp:snn/text {"content":"Hello <strong>world</strong>","htmlId":"t1"} /-->'
	. '<!-- wp:snn/button {"htmlId":"b1","linkUrl":"https://example.com/en"} /-->'
	. '<!-- wp:snn/code {"htmlId":"c1","code":"<p>Code stays</p>"} /-->';
$id      = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Translation test', 'post_content' => $content ) ) );
$doc     = (string) $id;
$m       = SNN_TR_Store::merged( $doc, 'de' );
$ok( 'finds title, text, default button text and link', array( 'post:title', 't1|content', 'b1|text', 'b1|linkUrl' ) === array_keys( $m ) );
$r = SNN_TR_Store::save( $doc, 'de', 't1|content', 'Hallo <1>Welt</1>', $m['t1|content']['hash'] );
$ok( 'saves', ! is_wp_error( $r ) && 'done' === $r['status'] );
$ok( 'refuses a stale source', is_wp_error( SNN_TR_Store::save( $doc, 'de', 't1|content', 'x', 'old' ) ) );
$ok( 'nothing live before publishing', ! SNN_TR_Store::is_live( $doc, 'de' ) && SNN_TR_Store::unpublished( $doc, 'de' ) );
SNN_TR_Store::publish( $doc, 'de' );
$ok( 'live after publishing', SNN_TR_Store::is_live( $doc, 'de' ) && ! SNN_TR_Store::unpublished( $doc, 'de' ) );
$out = do_blocks( serialize_blocks( SNN_TR_Document::apply( parse_blocks( get_post( $id )->post_content ), SNN_TR_Store::read( $doc, 'de', true ) ) ) );
$ok( 'translation is rendered with its formatting', false !== strpos( $out, 'Hallo <strong>Welt</strong>' ) );
$ok( 'code block untouched', false !== strpos( $out, 'Code stays' ) );
$ok( 'source post untouched', false !== strpos( get_post( $id )->post_content, 'Hello' ) );
wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => str_replace( 'world', 'moon', get_post( $id )->post_content ) ) ) );
$m = SNN_TR_Store::merged( $doc, 'de' );
$ok( 'a changed source is flagged', 'changed' === $m['t1|content']['status'] );

echo "# Every page: writing the source back changes nothing\n";
$bad = array();
foreach ( get_posts( array( 'post_type' => array( 'page', 'post', 'snn_component', 'wp_block' ), 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
	$same = array();
	foreach ( SNN_TR_Document::segments( $p ) as $key => $s ) {
		$same[ $key ] = 'rich' === $s['type'] ? SNN_TR_Text::split( $s['value'] )['text'] : $s['value'];
	}
	$again = SNN_TR_Document::segments_of( parse_blocks( serialize_blocks( SNN_TR_Document::apply( parse_blocks( $p->post_content ), $same ) ) ) );
	$orig  = SNN_TR_Document::segments_of( parse_blocks( $p->post_content ) );
	$norm  = function ( $list ) {
		return array_map(
			function ( $v ) {
				return preg_replace( '/\s+/u', ' ', html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			},
			$list
		);
	};
	if ( $norm( $again ) !== $norm( $orig ) ) {
		$bad[] = $p->ID;
	}
}
$ok( 'texts identical after a round trip ' . implode( ',', $bad ), ! $bad );

echo "# AI (the service is mocked)\n";
$ai_options = array( 'snn_ai_enabled', 'snn_ai_provider', 'snn_custom_api_endpoint', 'snn_custom_api_key', 'snn_custom_model' );
$ai_before  = array();
foreach ( $ai_options as $o ) {
	$ai_before[ $o ] = get_option( $o );
}
update_option( 'snn_ai_enabled', 'no' );
$ok( 'off while AI is switched off', ! SNN_TR_AI::available() && is_wp_error( SNN_TR_AI::translate( $doc, 'de', array( 'b1|text' ), false ) ) );
update_option( 'snn_ai_enabled', 'yes' );
update_option( 'snn_ai_provider', 'custom' );
update_option( 'snn_custom_api_endpoint', 'https://ai.invalid/v1/chat/completions' );
update_option( 'snn_custom_api_key', 'test-key' );
update_option( 'snn_custom_model', 'test-model' );
$sent  = array();
$reply = '';
$mock  = function ( $pre, $args, $url ) use ( &$sent, &$reply ) {
	$sent = array( 'url' => $url, 'args' => $args );
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => $reply ) ) ) ) ) );
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$reply = "```json\n{\"1\":\"Titel\",\"2\":\"Hallo <1>Mond</1>\"}\n```";
$r     = SNN_TR_AI::translate( $doc, 'de', array( 'post:title', 't1|content' ), false );
$ok( 'saves fenced JSON as AI drafts', ! is_wp_error( $r ) && array( 'post:title', 't1|content' ) === array_keys( $r['saved'] ) && SNN_TR_Store::merged( $doc, 'de' )['post:title']['ai'] );
$ok( 'uses the AI settings', 'https://ai.invalid/v1/chat/completions' === $sent['url'] && 'Bearer test-key' === $sent['args']['headers']['Authorization'] && 'test-model' === json_decode( $sent['args']['body'], true )['model'] );
$sent = array();
SNN_TR_AI::translate( $doc, 'de', array( 'post:title' ), false );
$ok( 'a finished text is not sent again', array() === $sent );
$reply = '{"1":"Knopf {wp_user_email}"}';
$r     = SNN_TR_AI::translate( $doc, 'de', array( 'b1|text' ), false );
$ok( 'an unsafe answer is refused', ! $r['saved'] && isset( $r['errors']['b1|text'] ) );
$reply = 'Sorry, no.';
$ok( 'an unreadable answer is an error', is_wp_error( SNN_TR_AI::translate( $doc, 'de', array( 'b1|text' ), false ) ) );
SNN_TR_Store::save( $doc, 'de', 'post:title', 'Mein Titel', SNN_TR_Store::merged( $doc, 'de' )['post:title']['hash'] );
$ok( 'a person saving clears the AI mark', ! SNN_TR_Store::merged( $doc, 'de' )['post:title']['ai'] );
$r = SNN_TR_Store::save_many( $doc, 'de', array( 'post:title' => array( 'Maschine', SNN_TR_Store::merged( $doc, 'de' )['post:title']['hash'] ) ), true, false );
$ok( 'AI never replaces a finished translation in a batch', ! $r['saved'] );
remove_filter( 'pre_http_request', $mock, 10 );
foreach ( $ai_before as $o => $v ) {
	false === $v ? delete_option( $o ) : update_option( $o, $v );
}

echo "# A translated request\n";
$make = function ( $type, $content, $title = 'T' ) {
	return wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) ) );
};
$translate = function ( $post_id, array $by_source, $publish = true ) {
	foreach ( SNN_TR_Store::merged( (string) $post_id, 'de' ) as $key => $seg ) {
		if ( isset( $by_source[ $seg['value'] ] ) ) {
			SNN_TR_Store::save( (string) $post_id, 'de', $key, $by_source[ $seg['value'] ], $seg['hash'] );
		}
	}
	if ( $publish ) {
		SNN_TR_Store::publish( (string) $post_id, 'de' );
	}
};
$pattern   = $make( 'wp_block', '<!-- wp:snn/text {"content":"Pattern text","htmlId":"pt1"} /-->' );
$component = $make( 'snn_component', '<!-- wp:snn/text {"content":"Master text","htmlId":"mt1"} /-->' );
$page      = $make( 'page', '<!-- wp:snn/text {"content":"Page text","htmlId":"pg1"} /--><!-- wp:block {"ref":' . $pattern . '} /--><!-- wp:snn/component {"componentId":' . $component . '} /-->', 'Front title' );
update_post_meta( $page, '_snn_seo_title', 'Search title' );
$translate( $page, array( 'Page text' => 'Seitentext', 'Front title' => 'Titel vorne', 'Search title' => 'Suchtitel' ) );
$translate( $pattern, array( 'Pattern text' => 'Mustertext' ) );
$translate( $component, array( 'Master text' => 'Vorlagentext' ) );
update_option( SNN_TR_Store::FOUND, array_merge( (array) get_option( SNN_TR_Store::FOUND, array() ), array( SNN_TR_Store::string_key( 'snn-test', '', '%d items' ) => array( 'snn-test', '', '%d items' ) ) ), false );
$old_strings = array( SNN_TR_Store::read( 'strings', 'de' ), SNN_TR_Store::read( 'strings', 'de', true ) );
$key         = SNN_TR_Store::string_key( 'snn-test', '', '%d items' );
SNN_TR_Store::save( 'strings', 'de', $key, '%d Artikel', md5( '%d items' ) );
SNN_TR_Store::publish( 'strings', 'de' );

SNN_TR_Front::activate( 'de' );
$GLOBALS['post'] = get_post( $page );
$html            = apply_filters( 'the_content', get_post( $page )->post_content );
$ok( 'page text', false !== strpos( $html, 'Seitentext' ) );
$ok( 'synced pattern', false !== strpos( $html, 'Mustertext' ) );
$ok( 'component master', false !== strpos( $html, 'Vorlagentext' ) );
$ok( 'title', 'Titel vorne' === get_the_title( $page ) );
$ok( 'SEO title', 'Suchtitel' === get_post_meta( $page, '_snn_seo_title', true ) );
$ok( 'plugin text with placeholder', '7 Artikel' === sprintf( __( '%d items', 'snn-test' ), 7 ) );
$ok( 'German locale', 'de_DE' === determine_locale() );

// Preview mode reads the drafts, and reading them reads the SEO meta: this once recursed until memory ran out.
$preview = new ReflectionProperty( 'SNN_TR_Front', 'preview' );
$preview->setValue( null, true );
$ok( 'preview reads drafts without recursion', 'Suchtitel' === get_post_meta( $page, '_snn_seo_title', true ) );

foreach ( array( $page, $pattern, $component ) as $p ) {
	wp_delete_post( $p, true );
}
update_option( '_snn_tr_de_strings', $old_strings[0], false );
update_option( '_snn_trl_de_strings', $old_strings[1], false );
$found = (array) get_option( SNN_TR_Store::FOUND, array() );
unset( $found[ $key ] );
update_option( SNN_TR_Store::FOUND, $found, false );

wp_delete_post( $id, true );
false === $before ? delete_option( SNN_TR_Languages::OPTION ) : update_option( SNN_TR_Languages::OPTION, $before );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
