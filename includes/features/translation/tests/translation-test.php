<?php
/**
 * SNN Translate. Run: SNN_WP_LOAD=/path/to/wp-load.php php translation-test.php
 * Creates its own posts and removes them; the settings are put back at the end.
 */

require getenv( 'SNN_WP_LOAD' );
add_filter( 'snn_translation_memory', '__return_false' ); // Test sentences stay out of it: review-test.php tests it.
// Here single texts are published. The rule itself is tested in addresses-test.php.
add_filter( 'snn_translation_publish_partial', '__return_true' );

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
$tags = SNN_TR_Text::split( $html )['tags']; // 1 strong, 2 a link, 3 a line break.
$rich = function ( $target, $code = false, $all = false ) use ( $shown, $tags ) {
	return SNN_TR_Text::clean_target( 'rich', $target, $shown, $code, $tags, $all );
};
$ok( 'bold and a line break may be left out', 'Schneller und <2>sicher</2>' === $rich( 'Schneller und <2>sicher</2>' ) );
$ok( 'but not by the first answer of an AI', is_wp_error( $rich( 'Schneller und <2>sicher</2>', false, true ) ) );
$ok( 'a link may not', is_wp_error( $rich( '<1>Schneller</1> und sicher' ) ) );
$ok( 'bold can be used twice, and a link', ! is_wp_error( $rich( '<1>a</1> <1>b</1> <2>c</2> <2>d</2>' ) ) );
$ok( 'bold, italic and a break can be added on the website', '<strong>a</strong> <em>b</em><br> <a href="/about/">c</a>' === SNN_TR_Text::join( $rich( '<b>a</b> <i>b</i><br/> <2>c</2>' ), $html ) );
$ok( 'but not in a plugin', is_wp_error( $rich( '<b>a</b> <2>c</2>', true ) ) );
$ok( 'an unknown marker refused', is_wp_error( $rich( '<2>c</2> <7>x</7>' ) ) );
$ok( 'an open marker refused', is_wp_error( $rich( '<1>a <2>c</2>' ) ) );
$ok( 'crossed markers refused', is_wp_error( $rich( '<1>a<2></1>b</2><3/>' ) ) );
$one = '<strong class="%s">Price</strong> <em>now</em> <Link>here</Link>';
$own = SNN_TR_Text::split( $one );
$ok( 'a tag with a placeholder, or one the code fills, exactly once', is_wp_error( SNN_TR_Text::clean_target( 'rich', 'Preis <3>hier</3>', $own['text'], true, $own['tags'] ) ) && is_wp_error( SNN_TR_Text::clean_target( 'rich', '<1>a</1> <1>b</1> <3>hier</3>', $own['text'], true, $own['tags'] ) ) && is_wp_error( SNN_TR_Text::clean_target( 'rich', '<1>Preis</1>', $own['text'], true, $own['tags'] ) ) && '<strong class="%s">Preis</strong> <Link>hier</Link>' === SNN_TR_Text::code( SNN_TR_Text::clean_target( 'rich', '<1>Preis</1> <3>hier</3>', $own['text'], true, $own['tags'] ), $one ) );
$ok( 'written tags stay text', 'Press &lt;b&gt; and &lt;1&gt;' === SNN_TR_Text::join( SNN_TR_Text::split( 'Press &lt;b&gt; and &lt;1&gt;' )['text'], 'Press &lt;b&gt; and &lt;1&gt;' ) && false === strpos( SNN_TR_Text::code( '&lt;b&gt;x', 'Hello' ), '<b>' ) );
$ok( 'added dynamic tag refused', is_wp_error( SNN_TR_Text::clean_target( 'text', 'Hallo {wp_user_email}', 'Hello' ) ) );
$ok( 'lost placeholder refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', 'Artikel', '%d items' ) ) );
$ok( 'extra percent refused', is_wp_error( SNN_TR_Text::clean_target( 'rich', '%d % Artikel', '%d items' ) ) );
$ok( 'script link refused', is_wp_error( SNN_TR_Text::clean_target( 'url', 'javascript:alert(1)', '/a/' ) ) );

$ok( 'a written <1> is text, not a marker', 'Press &lt;1&gt; now' === SNN_TR_Text::join( SNN_TR_Text::split( 'Press &lt;1&gt; now' )['text'], 'Press &lt;1&gt; now' ) );
$ok( 'a smaller-than sign stays', 'under &lt; 5 and &gt; 3' === SNN_TR_Text::join( SNN_TR_Text::split( 'under < 5 and > 3' )['text'], 'under < 5 and > 3' ) );
$ok( 'a percent sign in a page text is no placeholder', '50 % Rabatt' === SNN_TR_Text::clean_target( 'text', '50 % Rabatt', '50%discount', false ) );
$ok( 'the words in a dynamic tag can be translated', SNN_TR_Text::has_words( "{post_meta:x @fallback:'No price'}" ) && ! SNN_TR_Text::has_words( '{post_title}' ) && ! is_wp_error( SNN_TR_Text::clean_target( 'rich', "Ab {post_meta:x @fallback:'Kein Preis'}", "From {post_meta:x @fallback:'No price'}" ) ) );
$ok( 'but not the tag itself', is_wp_error( SNN_TR_Text::clean_target( 'rich', "Ab {post_meta:y @fallback:'Kein Preis'}", "From {post_meta:x @fallback:'No price'}" ) ) );
$ok( 'a link without a start is explained, not made a website', is_wp_error( SNN_TR_Text::clean_target( 'url', 'kontakt/', '/contact/' ) ) && 'https://example.com/a' === SNN_TR_Text::clean_target( 'url', 'example.com/a', '/a/' ) && '/kontakt/' === SNN_TR_Text::clean_target( 'url', '/kontakt/', '/contact/' ) );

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
$ok( 'finds title, text, default button text and link', array( 'post:title', 'post:slug', 't1|content', 'b1|text', 'b1|linkUrl' ) === array_keys( $m ) );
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
	// The keys of texts without an ID are made from the text, so only its spelling (&#8217; or ’) may change them.
	if ( array_values( $norm( $again ) ) !== array_values( $norm( $orig ) ) ) {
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
$test_id = $id; // setup_postdata() below writes the globals $id, $page, $pages and $more.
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
$front      = $make( 'page', '<!-- wp:snn/text {"content":"Page text","htmlId":"pg1"} /--><!-- wp:block {"ref":' . $pattern . '} /--><!-- wp:snn/component {"componentId":' . $component . '} /-->', 'Front title' );
update_post_meta( $front, '_snn_seo_title', 'Search title' );
$translate( $front, array( 'Page text' => 'Seitentext', 'Front title' => 'Titel vorne', 'Search title' => 'Suchtitel' ) );
$translate( $pattern, array( 'Pattern text' => 'Mustertext' ) );
$translate( $component, array( 'Master text' => 'Vorlagentext' ) );
update_option( SNN_TR_Store::FOUND, array_merge( (array) get_option( SNN_TR_Store::FOUND, array() ), array( SNN_TR_Store::string_key( 'snn-test', '', '%d items' ) => array( 'snn-test', '', '%d items' ) ) ), false );
// Texts of variants and of components inside components, a template, a header, other blocks and split pages.
$json = function ( $post_id, $props ) {
	update_post_meta( $post_id, SNN_Components::META_PROPS, wp_slash( wp_json_encode( $props ) ) );
};
$card  = $make( 'snn_component', '<!-- wp:snn/text {"content":"Card","htmlId":"cd1","snnNodeId":"n_test01"} /-->' );
$json( $card, array(
	array( 'id' => 'p_text', 'label' => 'Text', 'type' => 'value', 'bindings' => array( array( 'node' => 'n_test01', 'path' => 'content' ) ) ),
	array( 'id' => 'p_look', 'label' => 'Look', 'type' => 'variant', 'default' => 'a', 'bindings' => array( array( 'node' => 'n_test01', 'path' => 'content' ) ), 'options' => array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B', 'sets' => array( array( 'node' => 'n_test01', 'path' => 'content', 'value' => 'Variant text' ) ) ) ) ),
) );
$outer = $make( 'snn_component', '<!-- wp:snn/component {"componentId":' . $card . ',"snnNodeId":"n_test02"} /-->' );
$json( $outer, array( array( 'id' => 'p_out', 'label' => 'Out', 'type' => 'value', 'bindings' => array( array( 'node' => 'n_test02', 'path' => 'props.p_text' ) ) ) ) );
$mixed = $make( 'page', '<!-- wp:snn/component {"componentId":' . $outer . ',"props":{"p_out":"Nested text"}} /--><!-- wp:snn/component {"componentId":' . $card . ',"props":{"p_look":"b"}} /-->'
	. '<!-- wp:paragraph --><p class="x">Core <strong>text</strong></p><!-- /wp:paragraph --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="/a/" title="Tip">Core button</a></div><!-- /wp:button --></div><!-- /wp:buttons -->', 'More' );
$old  = $make( 'page', "First words\n\nSecond [gallery] <em>words</em>\n<!--nextpage-->\nThird words", 'Classic' );
$tpl  = $make( 'wp_template', '<!-- wp:snn/text {"content":"Template text","htmlId":"tp1"} /-->' );
$head = $make( 'wp_template_part', '<!-- wp:snn/text {"content":"Header text","htmlId":"hd1"} /--><!-- wp:shortcode -->[snn_languages]<!-- /wp:shortcode -->' );
wp_update_post( array( 'ID' => $head, 'post_name' => 'snn-test-header' ) );
wp_update_post( array( 'ID' => $tpl, 'post_name' => 'snn-test-template' ) );
foreach ( array( $head, $tpl ) as $p ) {
	wp_set_post_terms( $p, get_stylesheet(), 'wp_theme' );
}
wp_set_post_terms( $head, 'header', 'wp_template_part_area' );
$keys = array_column( SNN_TR_Store::merged( (string) $mixed, 'de' ), 'shown' );
$ok( 'other blocks: whole texts without the tags around them, and labels', ! array_diff( array( 'Core <1>text</1>', 'Core button', 'Tip', 'Nested text' ), $keys ) );
$translate( $mixed, array( 'Nested text' => 'Innentext', 'Core <strong>text</strong>' => 'Kern <1>Text</1>', 'Core button' => 'Kernknopf', 'Tip' => 'Tipp', 'More' => 'Mehr' ) );
$translate( $card, array( 'Variant text' => 'Variantentext' ) );
$translate( $old, array( 'First words' => 'Erste Worte', 'Second [gallery] <em>words</em>' => 'Zweite [gallery] <1>Worte</1>', 'Third words' => 'Dritte Worte' ) );
$translate( $tpl, array( 'Template text' => 'Vorlagenworte' ) );
$translate( $head, array( 'Header text' => 'Kopftext' ) );
$plain_core = $GLOBALS['wp_locale']->get_month( 3 );

// A block that gets a new ID keeps its live translation; an outdated text can be hidden.
$copy = $make( 'page', '<!-- wp:snn/text {"content":"Moving","htmlId":"mv1"} /--><!-- wp:snn/text {"content":"Price 10","htmlId":"mv2"} /-->' );
$translate( $copy, array( 'Moving' => 'Umzug', 'Price 10' => 'Preis 10' ) );
wp_update_post( wp_slash( array( 'ID' => $copy, 'post_content' => '<!-- wp:snn/text {"content":"Moving","htmlId":"mv9"} /--><!-- wp:snn/text {"content":"Price 20","htmlId":"mv2"} /-->' ) ) );
$live = SNN_TR_Store::live( (string) $copy, 'de' );
$ok( 'a renamed block stays translated for visitors', 'Umzug' === ( $live['mv9|content'] ?? '' ) );
$ok( 'an outdated translation stays by default', 'Preis 10' === ( $live['mv2|content'] ?? '' ) );
update_option( SNN_TR_Languages::OPTION, array( 'fresh' => 1 ) + get_option( SNN_TR_Languages::OPTION ) );
$live = SNN_TR_Store::live( (string) $copy, 'de' );
$ok( 'and is hidden when asked', ! isset( $live['mv2|content'] ) && isset( $live['mv9|content'] ) );
$ok( 'components keep their ID in the editor', isset( WP_Block_Type_Registry::get_instance()->get_registered( 'snn/component' )->attributes['htmlId'] ) );
$banner_before = get_option( SNN_OPTIONS );
update_option( SNN_OPTIONS, array( 'snn_cookie_settings_enable_cookie_banner' => 'yes', 'snn_cookie_settings_banner_description' => '<p>We use <a href="/privacy/">cookies</a>.</p>', 'snn_cookie_settings_accept_button' => 'Yes please', 'snn_cookie_settings_services' => array( array( 'name' => 'Maps', 'description' => 'Shows a map', 'script' => '<script>1</script>' ) ) ) );
$old_site = array( get_option( '_snn_tr_de_site' ), get_option( '_snn_trl_de_site' ), get_option( '_snn_trs_de_site' ) );
foreach ( SNN_TR_Store::merged( 'site', 'de' ) as $k => $seg ) {
	$to = array( 'Yes please' => 'Annehmen', 'Shows a map' => 'Zeigt eine Karte', '<1>We use <2>cookies</2>.</1>' => '<1>Wir nutzen <2>Cookies</2>.</1>' )[ $seg['shown'] ] ?? null;
	null !== $to && SNN_TR_Store::save( 'site', 'de', $k, $to, $seg['hash'] );
}
SNN_TR_Store::publish( 'site', 'de' );

$old_strings = array( SNN_TR_Store::read( 'strings', 'de' ), SNN_TR_Store::read( 'strings', 'de', true ) );
$old_from    = get_option( '_snn_trs_de_strings' );
$key         = SNN_TR_Store::string_key( 'snn-test', '', '%d items' );
SNN_TR_Store::save( 'strings', 'de', $key, '%d Artikel', md5( '%d items' ) );
SNN_TR_Store::publish( 'strings', 'de' );

SNN_TR_Front::activate( 'de' );
$GLOBALS['post'] = get_post( $front );
$html            = apply_filters( 'the_content', get_post( $front )->post_content );
$ok( 'page text', false !== strpos( $html, 'Seitentext' ) );
$ok( 'synced pattern', false !== strpos( $html, 'Mustertext' ) );
$ok( 'component master', false !== strpos( $html, 'Vorlagentext' ) );
$ok( 'title', 'Titel vorne' === get_the_title( $front ) );
$ok( 'SEO title', 'Suchtitel' === get_post_meta( $front, '_snn_seo_title', true ) );
$ok( 'plugin text with placeholder', '7 Artikel' === sprintf( __( '%d items', 'snn-test' ), 7 ) );
$ok( 'German locale', 'de_DE' === determine_locale() );

$GLOBALS['post'] = get_post( $mixed );
$html            = apply_filters( 'the_content', get_post( $mixed )->post_content );
$ok( 'a text passed into an inner component', false !== strpos( $html, 'Innentext' ) );
$ok( 'a text of a variant', false !== strpos( $html, 'Variantentext' ) );
$ok( 'core paragraph and button', false !== strpos( $html, 'Kern <strong>Text</strong></p>' ) && preg_match( '#<a class="wp-block-button__link[^>]*title="Tipp"[^>]*>Kernknopf</a>#', $html ) );
setup_postdata( $GLOBALS['post'] = get_post( $old ) );
$first = get_the_content();
$ok( 'classic content and a page break', false !== strpos( $first, 'Erste Worte' ) && false !== strpos( $first, 'Zweite [gallery] <em>Worte</em>' ) && false === strpos( $first, 'Dritte' ) && false !== strpos( $GLOBALS['pages'][1], 'Dritte Worte' ) );
$ok( 'an automatic excerpt', 0 === strpos( get_the_excerpt( $old ), 'Erste Worte' ) );
$html = do_blocks( '<!-- wp:template-part {"slug":"snn-test-header"} /-->' );
$ok( 'a header keeps its element and its shortcodes', 0 === strpos( trim( $html ), '<header' ) && false !== strpos( $html, 'Kopftext' ) && false === strpos( $html, '[snn_languages]' ) );
$ok( 'a saved template', false !== strpos( get_block_template( get_stylesheet() . '//snn-test-template' )->content, 'Vorlagenworte' ) );
$ok( 'and the post cache keeps the source', false !== strpos( get_post( $tpl )->post_content, 'Template text' ) );
$banner = get_option( SNN_OPTIONS );
$ok( 'cookie banner', 'Annehmen' === $banner['texts']['accept'] && 'Zeigt eine Karte' === $banner['services'][0]['text'] && '<p>Wir nutzen <a href="/privacy/">Cookies</a>.</p>' === $banner['texts']['text'] );
wp_update_post( array( 'ID' => $front, 'post_password' => 'x' ) );
$ok( 'a protected title keeps its prefix', (bool) preg_match( '/.+: Titel vorne$/u', get_the_title( $front ) ) );
if ( in_array( 'de_DE', get_available_languages(), true ) ) {
	$ok( "WordPress's own texts and dates", 'Suchen' === __( 'Search' ) && 'März' === $GLOBALS['wp_locale']->get_month( 3 ) && 'März' !== $plain_core );
}
wp_set_current_user( $admin->ID );
update_option( SNN_OPTIONS, $banner_before );
foreach ( array( '_snn_tr_de_site', '_snn_trl_de_site', '_snn_trs_de_site' ) as $i => $name ) {
	false === $old_site[ $i ] ? delete_option( $name ) : update_option( $name, $old_site[ $i ], false );
}
foreach ( array( $card, $outer, $mixed, $old, $tpl, $head, $copy ) as $p ) {
	wp_delete_post( $p, true );
}

// Preview mode reads the drafts, and reading them reads the SEO meta: this once recursed until memory ran out.
$preview = new ReflectionProperty( 'SNN_TR_Front', 'preview' );
$preview->setValue( null, true );
$ok( 'preview reads drafts without recursion', 'Suchtitel' === get_post_meta( $front, '_snn_seo_title', true ) );

foreach ( array( $front, $pattern, $component ) as $p ) {
	wp_delete_post( $p, true );
}
update_option( '_snn_tr_de_strings', $old_strings[0], false );
update_option( '_snn_trl_de_strings', $old_strings[1], false );
false === $old_from ? delete_option( '_snn_trs_de_strings' ) : update_option( '_snn_trs_de_strings', $old_from, false );
$found = (array) get_option( SNN_TR_Store::FOUND, array() );
unset( $found[ $key ] );
update_option( SNN_TR_Store::FOUND, $found, false );

wp_delete_post( $test_id, true );
false === $before ? delete_option( SNN_TR_Languages::OPTION ) : update_option( SNN_TR_Languages::OPTION, $before );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
