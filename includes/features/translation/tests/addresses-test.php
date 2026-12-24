<?php
/**
 * Translated addresses, emails in the customer's language, automatic excerpts. Asks the website over HTTP.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/translation/tests/addresses-test.php
 * Makes its own content and removes it. Emails are caught, none is sent.
 */

require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
add_filter( 'snn_translation_memory', '__return_false' ); // Test sentences stay out of it: review-test.php tests it.
// Here single texts are published. The rule itself is tested in addresses-test.php.
add_filter( 'snn_translation_publish_partial', '__return_true' );

$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $info = '' ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || '' === $info ? '' : "\n     -> " . substr( $info, 0, 300 ) ) . "\n";
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );

$names = array( 'snn_translation', 'snn_tr_paths', 'woocommerce_customer_processing_order_settings' );
foreach ( array( 'terms', 'emails' ) as $doc ) {
	foreach ( array( 'de', 'ru' ) as $l ) {
		array_push( $names, "_snn_tr_{$l}_$doc", "_snn_trl_{$l}_$doc", "_snn_trs_{$l}_$doc" );
	}
}
$options = array_combine( $names, array_map( 'get_option', $names ) );
$made    = array();
$undo    = array();
register_shutdown_function( function () use ( &$made, &$undo, $options ) {
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	// The redirects feature notes that a page got another address, and pages that were not found.
	foreach ( get_posts( array( 'post_type' => array( 'snn_301_redirects', 'snn_404_logs' ), 'post_status' => 'any', 'numberposts' => 50, 's' => 'zz-' ) ) as $r ) {
		0 === strpos( $r->post_title, '/zz-' ) && wp_delete_post( $r->ID, true );
	}
	foreach ( $undo as $fn ) {
		$fn();
	}
	foreach ( $options as $o => $v ) {
		false === $v ? delete_option( $o ) : update_option( $o, $v );
	}
	remove_all_actions( 'shutdown' );
	// The maps of the website as it was.
	SNN_TR_Paths::rebuild();
} );

$make = function ( $type, $title, $more = array(), $text = '' ) use ( &$made ) {
	return $made[] = wp_insert_post( wp_slash( $more + array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '' !== $text ? $text : '<!-- wp:snn/text {"content":"Text of ' . $title . '","htmlId":"t1"} /-->' ) ) );
};
$set = function ( $doc, $key, $value, $lang = 'de' ) {
	$seg = SNN_TR_Store::merged( (string) $doc, $lang )[ $key ] ?? null;
	return $seg ? SNN_TR_Store::save( (string) $doc, $lang, $key, $value, $seg['hash'] ) : new WP_Error( 'none', "no $key" );
};
$go = function ( $path, $method = 'GET' ) {
	$r = wp_remote_request( home_url( $path ), array( 'method' => $method, 'redirection' => 0, 'timeout' => 40, 'sslverify' => false ) );
	return array( wp_remote_retrieve_response_code( $r ), str_replace( array( home_url(), (string) wp_parse_url( home_url(), PHP_URL_PATH ) ), '', (string) wp_remote_retrieve_header( $r, 'location' ) ), wp_remote_retrieve_body( $r ) );
};
update_option( 'snn_translation', array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de', 'ru' ), 'switcher' => 1 ) );
SNN_TR_Paths::rebuild( true );

echo "# Addresses\n";
$about = $make( 'page', 'Zz about us' );
$team  = $make( 'page', 'Zz team', array( 'post_parent' => $about ) );
$deep  = $make( 'page', 'Zz jobs', array( 'post_parent' => $team ) );
$other = $make( 'page', 'Zz kontakt' );
$post  = $make( 'post', 'Zz first post' );
$ok( 'a page has an address to translate', 'zz-about-us' === ( SNN_TR_Store::segments( (string) $about )['post:slug']['value'] ?? '' ) );
$ok( 'which does not count as open', 2 === SNN_TR_Counts::of( (string) $about, 'de' )['total'] );
$r = $set( $about, 'post:slug', 'Über uns / Größe' );
$ok( 'typed as people write, kept as an address', ! is_wp_error( $r ) && 'ueber-uns-groesse' === $r['target'], wp_json_encode( $r ) );
$ok( 'only signs are refused', is_wp_error( $set( $about, 'post:slug', '!!!' ) ) );
$r = $set( $about, 'post:slug', 'zz-kontakt' );
$ok( 'the address of another page is refused, by name', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Zz kontakt' ), wp_json_encode( $r ) );
$auto = $make( 'page', 'Zz opening hours' );
$twin = $make( 'page', 'Zz hours too' );
$kid  = $make( 'page', 'Zz brand' );
$set( $auto, 'post:title', 'Zz Öffnungszeiten' );
$set( $twin, 'post:title', 'Zz Öffnungszeiten' );
$set( $kid, 'post:title', 'Zz brand' );
foreach ( array( $auto, $twin, $kid ) as $p ) {
	SNN_TR_Store::publish( (string) $p, 'de' );
}
$ok( 'made from the title by itself', 200 === $go( '/de/zz-oeffnungszeiten/' )[0] && 301 === $go( '/de/zz-opening-hours/' )[0] );
$ok( 'a second one gets a number', '/de/zz-oeffnungszeiten-2/' === str_replace( home_url(), '', SNN_TR_Front::url( get_permalink( $twin ), 'de' ) ), SNN_TR_Front::url( get_permalink( $twin ), 'de' ) );
$ok( 'the same title keeps its address', get_permalink( $kid ) === str_replace( '/de/', '/', SNN_TR_Front::url( get_permalink( $kid ), 'de' ) ) );
$ok( 'nothing is left unpublished', ! SNN_TR_Store::unpublished( (string) $auto, 'de' ) );
$set( $auto, 'post:title', 'Zz Wann wir offen haben' );
SNN_TR_Store::publish( (string) $auto, 'de' );
$ok( 'another title later does not change the address', 200 === $go( '/de/zz-oeffnungszeiten/' )[0] );
$set( $auto, 'post:slug', 'zz-opening-hours' );
SNN_TR_Store::publish( (string) $auto, 'de' );
$ok( 'the English word on purpose', 200 === $go( '/de/zz-opening-hours/' )[0], $go( '/de/zz-opening-hours/' )[1] );
$ok( 'a draft changes nothing yet', 200 === $go( '/de/zz-about-us/' )[0] );
$set( $about, 'post:slug', 'zz-ueber-uns' );
$set( $about, 'post:title', 'Zz Über uns' );
SNN_TR_Store::publish( (string) $about, 'de' );
$a = $go( '/de/zz-ueber-uns/' );
$ok( 'the page is there in German', 200 === $a[0] && false !== strpos( $a[2], 'Zz Über uns' ), $a[0] . ' ' . $a[1] );
$ok( 'canonical and hreflang say so', false !== strpos( $a[2], 'hreflang="de" href="' . home_url( '/de/zz-ueber-uns/' ) ) && false !== strpos( $a[2], 'hreflang="en" href="' . home_url( '/zz-about-us/' ) ) );
$ok( 'the switcher leads back to English', (bool) preg_match( '#data-snn-lang="en"[^>]*href="' . preg_quote( home_url( '/zz-about-us/' ), '#' ) . '"#', $a[2] ) );
$e = $go( '/zz-about-us/' );
$ok( 'and from English to it', 200 === $e[0] && false !== strpos( $e[2], home_url( '/de/zz-ueber-uns/' ) ) );
$x = $go( '/de/zz-about-us/?utm=1' );
$ok( 'the English word in German leads to it', 301 === $x[0] && '/de/zz-ueber-uns/?utm=1' === $x[1], $x[0] . ' ' . $x[1] );
$x = $go( '/zz-ueber-uns/' );
$ok( 'the German word is no English page', in_array( $x[0], array( 301, 404 ), true ), (string) $x[0] );
$x = $go( '/de/zz-ueber-uns/zz-team/' );
$ok( 'a page below it follows', 200 === $x[0] && false !== strpos( $x[2], 'Zz team' ), $x[0] . ' ' . $x[1] );
$set( $team, 'post:slug', 'mannschaft' );
SNN_TR_Store::publish( (string) $team, 'de' );
$x = $go( '/de/zz-ueber-uns/mannschaft/zz-jobs/' );
$ok( 'three levels', 200 === $x[0] && false !== strpos( $x[2], 'Zz jobs' ), $x[0] . ' ' . $x[1] );
$x = $go( '/de/zz-about-us/zz-team/zz-jobs/' );
$ok( 'also from the English ones', 301 === $x[0] && '/de/zz-ueber-uns/mannschaft/zz-jobs/' === $x[1], $x[1] );
$ok( 'without the last slash', '/de/zz-ueber-uns/' === $go( '/de/zz-ueber-uns' )[1], $go( '/de/zz-ueber-uns' )[1] );
$ok( 'a page that does not exist is still 404', 404 === $go( '/de/zz-ueber-uns/nichts/' )[0], (string) $go( '/de/zz-ueber-uns/nichts/' )[0] );
$set( $about, 'post:slug', 'zz-wir' );
SNN_TR_Store::publish( (string) $about, 'de' );
$x = $go( '/de/zz-ueber-uns/' );
$ok( 'a changed word: the old address leads to the new one', 301 === $x[0] && '/de/zz-wir/' === $x[1], $x[0] . ' ' . $x[1] );
$x = $go( '/de/zz-ueber-uns/mannschaft/' );
$ok( 'also for the page below', 301 === $x[0] && '/de/zz-wir/mannschaft/' === $x[1], $x[0] . ' ' . $x[1] );
$late = $make( 'page', 'Zz wir' );
SNN_TR_Paths::rebuild();
$x = $go( '/de/zz-wir/' );
$ok( 'an English page with the same word made later is not lost', false !== strpos( $x[2], 'Text of Zz wir' ), $x[0] . ' ' . $x[1] );
$ok( 'and the translated one is still there', in_array( $go( '/de/zz-about-us/' )[0], array( 200, 301 ), true ) );
wp_delete_post( $late, true );
SNN_TR_Paths::rebuild();
wp_update_post( array( 'ID' => $about, 'post_name' => 'zz-who' ) );
SNN_TR_Paths::rebuild();
$ok( 'the English address changes: the German one stays', 200 === $go( '/de/zz-wir/' )[0], $go( '/de/zz-wir/' )[1] );
$set( $about, 'post:slug', 'О нас', 'ru' );
SNN_TR_Store::publish( (string) $about, 'ru' );
$ru = SNN_TR_Front::url( get_permalink( $about ), 'ru' );
$x  = $go( str_replace( home_url(), '', $ru ) );
$ok( 'other letters', 200 === $x[0] && false !== strpos( rawurldecode( $ru ), '/ru/о-нас/' ), rawurldecode( $ru ) . ' ' . $x[0] . ' ' . $x[1] );
$ok( 'there and back', get_permalink( $about ) === SNN_TR_Front::url( $ru, '' ) && $ru === SNN_TR_Front::url( SNN_TR_Front::url( get_permalink( $about ), 'de' ), 'ru' ) );
$ok( 'with # and ?', home_url( '/de/zz-wir/?a=1#b' ) === SNN_TR_Front::url( home_url( '/zz-who/?a=1#b' ), 'de' ) );
$cat = wp_insert_term( 'Zz breads', 'category' )['term_id'];
$sub = wp_insert_term( 'Zz dark', 'category', array( 'parent' => $cat ) )['term_id'];
$undo[] = function () use ( $cat, $sub ) {
	wp_delete_term( $sub, 'category' );
	wp_delete_term( $cat, 'category' );
};
wp_set_post_categories( $post, array( $sub ) );
$set( 'terms', "term:$cat|slug", 'zz-brote' );
$set( 'terms', 'base:category|slug', 'kategorie' );
SNN_TR_Store::publish( 'terms', 'de' );
$x = $go( '/de/kategorie/zz-brote/zz-dark/' );
$ok( 'a category, its parent and the first part', 200 === $x[0] && false !== strpos( $x[2], 'Zz first post' ), $x[0] . ' ' . $x[1] );
$x = $go( '/de/category/zz-breads/' );
$ok( 'its English address leads to it', 301 === $x[0] && '/de/kategorie/zz-brote/' === $x[1], $x[1] );
$ok( 'the feed below it', 200 === $go( '/de/kategorie/zz-brote/feed/' )[0], (string) $go( '/de/kategorie/zz-brote/feed/' )[0] );
if ( class_exists( 'SNN_SEO_Sitemap' ) && SNN_SEO_Sitemap::active() ) {
	$map = SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' );
	$ok( 'the sitemap has the new address at once', false !== strpos( (string) $map, home_url( '/de/zz-wir/' ) ) && false === strpos( (string) $map, home_url( '/de/zz-who/' ) ) );
}
SNN_TR_Store::unpublish( (string) $about, 'de' );
$x = $go( '/de/zz-wir/' );
$ok( 'taken offline: its address leads to the source\'s', 301 === $x[0] && '/de/zz-who/' === $x[1], $x[0] . ' ' . $x[1] );

echo "# Only a complete translation goes online\n";
remove_filter( 'snn_translation_publish_partial', '__return_true' );
$half = $make( 'page', 'Zz half', array(), '<!-- wp:snn/text {"content":"First words","htmlId":"h1"} /--><!-- wp:snn/button {"text":"Go","htmlId":"h2","linkUrl":"https://example.com/"} /-->' );
$set( $half, 'post:title', 'Zz halb' );
$set( $half, 'h1|content', 'Erste Worte' );
$r = SNN_TR_Store::publish( (string) $half, 'de' );
$ok( 'one text missing: refused, with the number', is_wp_error( $r ) && 1 === $r->get_error_data()['open'] );
$ok( 'and nothing is online', ! SNN_TR_Store::is_live( (string) $half, 'de' ) && '' === (string) get_post_meta( $half, SNN_TR_Paths::META . 'de', true ) );
$q = new WP_REST_Request( 'POST', '/snn/v1/translation/publish' );
$q->set_body_params( array( 'doc' => (string) $half, 'lang' => 'de' ) );
$ok( 'also when asked directly', 409 === rest_do_request( $q )->get_status() );
SNN_TR_Store::save_many( (string) $half, 'de', array( 'h2|text' => array( 'Los', SNN_TR_Store::merged( (string) $half, 'de' )['h2|text']['hash'] ) ), true );
$ok( 'complete (an AI draft counts, a link does not): online', true === SNN_TR_Store::publish( (string) $half, 'de' ) && SNN_TR_Store::is_live( (string) $half, 'de' ) );
wp_update_post( wp_slash( array( 'ID' => $half, 'post_content' => get_post( $half )->post_content . '<!-- wp:snn/text {"content":"New words","htmlId":"h3"} /-->' ) ) );
$ok( 'a new text on the page: it stays online and says so', SNN_TR_Store::is_live( (string) $half, 'de' ) && 'warn' === SNN_TR_Bar::state( (string) $half, 'de' )[0] );
$set( $half, 'post:title', 'Zz halbe' );
$ok( 'and waits for the new text', is_wp_error( SNN_TR_Store::publish( (string) $half, 'de' ) ) && 'Zz halb' === SNN_TR_Store::live( (string) $half, 'de' )['post:title'] );
$ok( 'single texts of plugins can go online', ! SNN_TR_Store::needs_all( 'strings' ) && ! SNN_TR_Store::needs_all( 'plugin-woocommerce' ) && SNN_TR_Store::needs_all( 'terms' ) );
add_filter( 'snn_translation_publish_partial', '__return_true' );

echo "# Automatic excerpts\n";
$snn = $make( 'post', 'Zz excerpt', array(), '<!-- wp:snn/section {} --><!-- wp:snn/text {"tagName":"h1","content":"Big heading","htmlId":"x1"} /--><!-- wp:snn/text {"content":"The \u003cstrong\u003efirst\u003c/strong\u003e words of this post.","htmlId":"x2"} /--><!-- wp:snn/button {"text":"Click","htmlId":"x3"} /--><!-- wp:snn/text {"content":"{post_excerpt}","htmlId":"x4"} /--><!-- /wp:snn/section -->' );
$ok( 'made of what a visitor reads, no headings and buttons', 'The first words of this post.' === get_the_excerpt( $snn ), get_the_excerpt( $snn ) );
$ok( 'a dynamic tag with a number of words', 0 === strpos( SNN_Dynamic_Data::render( '{post_excerpt:3}', array( 'post_id' => $snn ), 'plain' ), 'The first words' ) );
$ok( 'only headings: those', 'Zz only' === get_the_excerpt( $make( 'post', 'Zz h', array(), '<!-- wp:snn/text {"tagName":"h2","content":"Zz only","htmlId":"x9"} /-->' ) ) );
$own = $make( 'post', 'Zz own', array( 'post_excerpt' => 'Written by hand' ) );
$ok( 'a written one stays', 'Written by hand' === get_the_excerpt( $own ) );
$ok( 'classic content as before', 'Plain words' === get_the_excerpt( $make( 'post', 'Zz classic', array(), 'Plain words' ) ) );
$lock = $make( 'post', 'Zz lock', array( 'post_password' => 'x' ) );
$ok( 'nothing of a protected post', false === strpos( get_the_excerpt( $lock ), 'Text of' ) );
$set( $snn, 'x2|content', 'Die <1>ersten</1> Worte.' );
SNN_TR_Store::publish( (string) $snn, 'de' );
SNN_TR_Front::enter( 'de' );
$ok( 'in German', 'Die ersten Worte.' === get_the_excerpt( $snn ), get_the_excerpt( $snn ) );
SNN_TR_Front::leave();
$ok( 'and in English again', 'The first words of this post.' === get_the_excerpt( $snn ) );

if ( function_exists( 'WC' ) ) {
	echo "# Emails\n";
	$mails = array();
	add_filter( 'pre_wp_mail', function ( $null, $mail ) use ( &$mails ) {
		$mails[] = $mail;
		return true;
	}, 10, 2 );
	update_option( 'woocommerce_customer_processing_order_settings', array( 'enabled' => 'yes', 'subject' => 'Thanks from {site_title}', 'heading' => '', 'additional_content' => 'See you <em>soon</em>', 'email_type' => 'html' ) );
	WC()->mailer()->init();
	$own = SNN_TR_Store::segments( 'emails' );
	$ok( 'own texts of the emails are found, not WooCommerce\'s', isset( $own['email:customer_processing_order|subject'], $own['email:customer_processing_order|additional_content'] ) && ! isset( $own['email:customer_processing_order|heading'] ), wp_json_encode( array_keys( $own ) ) );
	$set( 'emails', 'email:customer_processing_order|subject', 'Danke von {site_title}' );
	$set( 'emails', 'email:customer_processing_order|additional_content', 'Bis <1>bald</1>' );
	SNN_TR_Store::publish( 'emails', 'de' );
	$order = function ( $lang ) use ( &$undo ) {
		$o = wc_create_order();
		$o->set_billing_email( 'zz@example.com' );
		$o->add_product( wc_get_products( array( 'limit' => 1, 'type' => 'simple' ) )[0] );
		null !== $lang && $o->update_meta_data( SNN_TR_Emails::LANG, $lang );
		$o->save();
		$undo[] = function () use ( $o ) {
			$o->delete( true );
		};
		return $o;
	};
	$send = function ( $id, $o ) use ( &$mails ) {
		$mails = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $id === $email->id ) {
				$email->trigger( $o->get_id(), $o );
			}
		}
		return ( $mails[0] ?? array() ) + array( 'subject' => '', 'message' => '' );
	};
	$before = determine_locale();
	$m      = $send( 'customer_processing_order', $order( 'de' ) );
	$ok( 'a German order: own subject in German', 'Danke von ' . get_option( 'blogname' ) === $m['subject'], $m['subject'] );
	$ok( 'own text with formatting', false !== strpos( $m['message'], 'Bis <em>bald</em>' ) );
	if ( in_array( 'de_DE', get_available_languages(), true ) && file_exists( WP_LANG_DIR . '/plugins/woocommerce-de_DE.mo' ) ) {
		$ok( "WooCommerce's texts in German", (bool) preg_match( '/Bestellung|Zwischensumme|Gesamt/', $m['message'] ) && false === strpos( $m['message'], 'Subtotal' ), wp_strip_all_tags( $m['message'] ) );
		$m = $send( 'customer_completed_order', $order( 'de' ) );
		$ok( "an email without own texts: WooCommerce's German subject", '' !== $m['subject'] && false === stripos( $m['subject'], 'order' ), $m['subject'] );
	}
	$one = $send( 'customer_completed_order', $order( 'en' ) )['subject'];
	$two = $send( 'customer_completed_order', $order( 'de' ) )['subject'];
	$ok( 'several orders in one go: each subject in its language', false !== stripos( $one, 'order' ) && $one !== $two && $one === $send( 'customer_completed_order', $order( 'en' ) )['subject'], $one . ' / ' . $two );
	$ok( 'afterwards everything is as before', '' === SNN_TR_Front::lang() && determine_locale() === $before && 'Subtotal:' === __( 'Subtotal:', 'woocommerce' ), SNN_TR_Front::lang() . ' ' . determine_locale() . ' ' . __( 'Subtotal:', 'woocommerce' ) );
	$m = $send( 'customer_processing_order', $order( 'en' ) );
	$ok( 'an English order after it is English', 0 === strpos( $m['subject'], 'Thanks from' ) && false !== strpos( $m['message'], 'Subtotal' ), $m['subject'] );
	$m = $send( 'customer_processing_order', $order( null ) );
	$ok( 'an older order without a language: as before', 0 === strpos( $m['subject'], 'Thanks from' ) );
	$m = $send( 'new_order', $order( 'de' ) );
	$ok( 'the email to the shop is in the language of the website', false !== strpos( $m['message'], 'Subtotal' ), wp_strip_all_tags( $m['message'] ) );

	// While a German page is asked for (the last test: the request stays German).
	SNN_TR_Front::activate( 'de' );
	$m = $send( 'new_order', $order( 'de' ) );
	$ok( 'also when a customer orders on a German page', false !== strpos( $m['message'], 'Subtotal' ) && false === strpos( $m['message'], 'Zwischensumme' ), wp_strip_all_tags( $m['message'] ) );
	$ok( 'and the page goes on in German', 'de' === SNN_TR_Front::lang() && 'de_DE' === determine_locale() );
	$m = $send( 'customer_processing_order', $order( 'de' ) );
	$ok( 'the customer gets German', 0 === strpos( $m['subject'], 'Danke von' ), $m['subject'] );
	$o = wc_create_order();
	SNN_TR_Emails::order( $o );
	$ok( 'an order remembers its language', 'de' === $o->get_meta( SNN_TR_Emails::LANG ) );
	$o->delete( true );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
