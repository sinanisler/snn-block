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

$ok( 'a page called like an unused language keeps its address', SNN_TR_Front::url( $home . '/it/', 'de' ) === $home . '/de/it/' );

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

// A page with equal texts, and a service whose answers come one after another.
$twice = (string) wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Twins', 'post_content' => '<!-- wp:snn/text {"content":"Order now","htmlId":"w1"} /--><!-- wp:snn/text {"content":"Order now","htmlId":"w2"} /--><!-- wp:snn/text {"content":"Very <em>good</em>","htmlId":"w3"} /--><!-- wp:snn/text {"content":"Order now","htmlId":"w4"} /-->' ) ) );
$bodies = array();
$queue  = array();
$serve  = function ( $pre, $args ) use ( &$bodies, &$queue ) {
	$bodies[] = json_decode( $args['body'], true );
	list( $code, $content, $head ) = array_shift( $queue ) + array( 200, '', array() );
	$body = is_array( $content ) ? $content : array( 'choices' => array( array( 'finish_reason' => 'stop', 'message' => array( 'content' => $content ) ) ) );
	return array( 'response' => array( 'code' => $code ), 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $head ), 'body' => wp_json_encode( $body ) );
};
add_filter( 'pre_http_request', $serve, 10, 2 );
$user  = function ( $i ) use ( &$bodies ) {
	return json_decode( $bodies[ $i ]['messages'][1]['content'], true );
};
$queue = array( array( 200, '{"1":"Jetzt bestellen"}' ) );
$r     = SNN_TR_AI::translate( $twice, 'de', array( 'w1|content', 'w2|content' ), false );
$ok( 'equal texts are sent once and both saved', 1 === count( $user( 0 )['texts'] ) && array( 'w1|content', 'w2|content' ) === array_keys( $r['saved'] ) );
$bodies = array();
$r      = SNN_TR_AI::translate( $twice, 'de', array( 'w4|content' ), false );
$ok( 'a text translated elsewhere on the page needs no request', ! $bodies && 'Jetzt bestellen' === $r['saved']['w4|content']['target'] );
$queue = array( array( 200, '{"1":"Sehr gut"}' ), array( 200, '{"1":"Sehr <1>gut</1>"}' ) );
$r     = SNN_TR_AI::translate( $twice, 'de', array( 'w3|content' ), false );
$ok( 'a wrong answer goes back once with its problem', 2 === count( $bodies ) && 'Sehr gut' === $user( 1 )['texts'][0]['wrong_answer'] && 'Sehr <1>gut</1>' === $r['saved']['w3|content']['target'] && ! $r['errors'] );
$ok( 'finished translations are sent along', 'Jetzt bestellen' === ( $user( 0 )['already_translated']['Order now'] ?? '' ) );
$bodies = array();
$queue  = array( array( 200, '{"1":"Schlecht"}' ), array( 500, array( 'error' => 'down' ) ) );
$r      = SNN_TR_AI::translate( $twice, 'de', array( 'w3|content' ), true );
$ok( 'when that fails too, the old translation stays and the text has an error', ! $r['saved'] && isset( $r['errors']['w3|content'] ) && 'Sehr <1>gut</1>' === SNN_TR_Store::merged( $twice, 'de' )['w3|content']['target'] );
$problem = function ( array $answer ) use ( &$queue, $twice ) {
	$queue = array( $answer );
	$e     = SNN_TR_AI::translate( $twice, 'de', array( 'post:title' ), false );
	return is_wp_error( $e ) ? array( $e->get_error_code(), $e->get_error_data()['retry'], $e->get_error_data()['after'] ) : null;
};
$ok( 'busy: try again after the time it names', array( 'snn_tr_ai_http', true, 7 ) === $problem( array( 429, array( 'error' => array( 'message' => 'slow' ) ), array( 'retry-after' => '7' ) ) ) );
$ok( 'wrong key: no second try', array( 'snn_tr_ai_http', false, 0 ) === $problem( array( 401, array( 'error' => array( 'message' => 'no' ) ) ) ) );
$ok( 'an error inside a 200 answer is an error', array( 'snn_tr_ai_http', true, 0 ) === $problem( array( 200, array( 'error' => array( 'code' => 503, 'message' => 'x' ) ) ) ) );
$ok( 'a cut-off answer is named', array( 'snn_tr_ai_long', false, 0 ) === $problem( array( 200, array( 'choices' => array( array( 'finish_reason' => 'length', 'message' => array( 'content' => '{"1":"Zwil' ) ) ) ) ) ) );
remove_filter( 'pre_http_request', $serve, 10 );

$ok( 'answers: thinking first', array( 1 => 'a' ) === SNN_TR_AI::parse( '<think>{"1":"no"}</think>{"1":"a"}' ) );
$ok( 'answers: a brace in the sentence before', array( 1 => 'a' ) === SNN_TR_AI::parse( 'For {you}: {"1":"a"}' ) );
$ok( 'answers: one object deeper', array( 1 => 'a', 2 => 'b' ) === SNN_TR_AI::parse( '{"translations":{"1":"a","2":"b"}}' ) );
$ok( 'answers: a list', array( 3 => 'c' ) === SNN_TR_AI::parse( '[{"id":3,"text":"c"}]' ) );
$ok( 'answers: content in parts', array( 1 => 'a' ) === SNN_TR_AI::parse( array( array( 'type' => 'text', 'text' => '{"1":"a"}' ) ) ) );
$ok( 'answers: nothing usable', null === SNN_TR_AI::parse( 'Sorry {}' ) && null === SNN_TR_AI::parse( '' ) );

$s = SNN_TR_Languages::sanitize( array( 'address' => 'rude', 'notes' => " Keep <b>names</b> \n" ) );
$ok( 'the wishes for the AI are cleaned', '' === $s['address'] && 'Keep names' === $s['notes'] );
$opt = get_option( SNN_TR_Languages::OPTION );
update_option( SNN_TR_Languages::OPTION, array( 'address' => 'formal', 'notes' => 'Keep Twins.' ) + $opt );
$sys = SNN_TR_AI::messages( $twice, 'de', array_values( SNN_TR_Store::merged( $twice, 'de' ) ) )[0]['content'];
$ok( 'and reach the model', false !== strpos( $sys, 'formally' ) && false !== strpos( $sys, 'Keep Twins.' ) );
update_option( SNN_TR_Languages::OPTION, $opt );
update_option( 'snn_ai_provider', 'openrouter' );
$no_key = function () { return ''; };
add_filter( 'pre_option_snn_openrouter_api_key', $no_key );
$ok( 'a missing key is said before anything is sent', '' !== SNN_TR_AI::missing() && 'snn_tr_ai_setup' === SNN_TR_AI::translate( $twice, 'de', array( 'post:title' ), false )->get_error_code() );
remove_filter( 'pre_option_snn_openrouter_api_key', $no_key );

echo "# Confirming, taking offline, parts\n";
$ok( 'drafts are confirmed, others are left alone', array( 'w1|content' ) === SNN_TR_Store::approve( $twice, 'de', array( 'w1|content', 'post:title', 'nope' ) ) && ! SNN_TR_Store::merged( $twice, 'de' )['w1|content']['ai'] && SNN_TR_Store::merged( $twice, 'de' )['w2|content']['ai'] );
SNN_TR_Store::save( $twice, 'de', 'w1|content', 'Zurück', md5( 'Order now' ), true );
$ok( 'Undo can bring a draft back as a draft', SNN_TR_Store::merged( $twice, 'de' )['w1|content']['ai'] );
SNN_TR_Store::publish( $twice, 'de' );
SNN_TR_Store::unpublish( $twice, 'de' );
$ok( 'offline: nothing is live, the work is kept', ! SNN_TR_Store::is_live( $twice, 'de' ) && SNN_TR_Store::unpublished( $twice, 'de' ) && 'Zurück' === SNN_TR_Store::merged( $twice, 'de' )['w1|content']['target'] );
$inner = wp_insert_post( wp_slash( array( 'post_type' => 'snn_component', 'post_status' => 'publish', 'post_title' => 'Inner', 'post_content' => '<!-- wp:snn/text {"content":"In"} /-->' ) ) );
$outer = wp_insert_post( wp_slash( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Outer', 'post_content' => '<!-- wp:snn/component {"componentId":' . $inner . '} /-->' ) ) );
wp_update_post( wp_slash( array( 'ID' => (int) $twice, 'post_content' => '<!-- wp:block {"ref":' . $outer . '} /-->' ) ) );
$ok( 'parts: the pattern, the component inside it and the site', ! array_diff( array( (string) $outer, (string) $inner, 'site', 'strings' ), SNN_TR_Store::parts( $twice ) ) );
$rest = function ( $route, $doc ) {
	$q = new WP_REST_Request( 'POST', '/snn/v1/translation/' . $route );
	$q->set_body_params( array( 'doc' => $doc, 'lang' => 'de', 'keys' => array( 'w1|content' ) ) );
	return rest_do_request( $q )->get_status();
};
$who = array();
foreach ( array( 'contributor', 'editor' ) as $role ) {
	$who[ $role ] = wp_insert_user( array( 'user_login' => 'snn_tr_' . $role, 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
wp_set_current_user( $who['contributor'] );
$ok( 'a contributor can neither confirm, publish nor take offline', array( 403, 403, 403, 403 ) === array( $rest( 'approve', $twice ), $rest( 'publish', $twice ), $rest( 'unpublish', $twice ), $rest( 'ai', $twice ) ) );
wp_set_current_user( $who['editor'] );
$ok( 'an editor can', array( 200, 200, 200 ) === array( $rest( 'approve', $twice ), $rest( 'publish', $twice ), $rest( 'unpublish', $twice ) ) );
wp_set_current_user( $admin->ID );
require_once ABSPATH . 'wp-admin/includes/user.php';
array_map( 'wp_delete_user', $who );
foreach ( array( $twice, $inner, $outer ) as $p ) {
	wp_delete_post( (int) $p, true );
}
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
