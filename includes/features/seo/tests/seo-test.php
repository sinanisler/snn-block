<?php
/**
 * SNN SEO. Run: SNN_WP_LOAD=/path/to/wp-load.php php seo-test.php
 * Creates its own posts, terms and user and removes them; the settings are put back at the end.
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
$ok = function ( $label, $cond, $show = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond || null === $show ? '' : ' => ' . ( is_string( $show ) ? $show : wp_json_encode( $show, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ) . "\n";
};

require_once ABSPATH . 'wp-admin/includes/user.php';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$keep = array();
foreach ( array( 'snn_seo', 'blog_public', 'show_on_front', 'page_on_front', 'page_for_posts', 'blogdescription', 'snn_translation', 'posts_per_page', 'snn_seo_connect', 'snn_seo_results', 'snn_seo_indexnow_log', 'snn_seo_templates_v' ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
$made  = array();
$terms = array();
$user  = 0;
register_shutdown_function( function () use ( &$keep, &$made, &$terms, &$user, &$pass, &$fail ) {
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $terms as $t ) {
		wp_delete_term( $t[0], $t[1] );
	}
	if ( $user ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user );
	}
	foreach ( $keep as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v );
	}
	wp_clear_scheduled_hook( 'snn_seo_check' );
	SNN_SEO_Sitemap::bump();
	echo "\n$pass passed, $fail failed\n";
} );

$add_post = function ( array $a ) use ( &$made ) {
	$id     = wp_insert_post( wp_slash( $a + array( 'post_status' => 'publish', 'post_type' => 'page' ) ), true );
	$made[] = $id;
	return $id;
};
$block = function ( $name, array $attrs = array(), $inner = '' ) {
	return '<!-- wp:snn/' . $name . ' ' . serialize_block_attributes( $attrs ) . ( '' === $inner ? ' /-->' : ' -->' . $inner . '<!-- /wp:snn/' . $name . ' -->' );
};

update_option( 'blog_public', 1 );
update_option( 'blogdescription', 'Tagline of the test' );
update_option( 'show_on_front', 'posts' );
delete_option( 'snn_seo' );
SNN_SEO_Settings::flush();
SNN_SEO_Settings::update( array( 'enabled' => true ) );
SNN_SEO_Editor::meta();
$site = get_bloginfo( 'name' );

/** Runs the main query for a path and returns the head. */
$visit = function ( $path ) {
	global $wp, $wp_query, $wp_the_query, $wp_scripts;
	$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	$_GET = array();
	$q    = (string) wp_parse_url( $path, PHP_URL_QUERY );
	parse_str( $q, $_GET );
	$_REQUEST                = $_GET;
	$_SERVER['REQUEST_URI']  = $base . $path;
	$_SERVER['QUERY_STRING'] = $q;
	$_SERVER['PHP_SELF']     = $base . '/index.php';
	unset( $_SERVER['PATH_INFO'] );
	$wp_query     = new WP_Query();
	$wp_the_query = $wp_query;
	$wp->query_vars = array();
	SNN_SEO_Page::reset();
	@$wp->main(); // phpcs:ignore
	return SNN_SEO_Page::current();
};
$head = function () {
	ob_start();
	echo '<title>' . wp_get_document_title() . '</title>' . "\n";
	wp_robots();
	SNN_SEO_Head::tags();
	rel_canonical();
	SNN_SEO_Head::schema();
	return ob_get_clean();
};
$graph = function ( $html ) {
	preg_match( '#ld\+json">(.*?)</script>#s', $html, $m );
	$list = array();
	foreach ( json_decode( $m[1] ?? '', true )['@graph'] ?? array() as $node ) {
		$list[ $node['@type'] ] = $node;
	}
	return $list;
};

echo "# Text of SNN blocks\n";
$body = $block( 'section', array(), $block( 'text', array( 'tagName' => 'h1', 'content' => 'Fresh bread' ) ) . $block( 'text', array( 'tagName' => 'p', 'content' => 'We mix, fold and bake by <strong>hand</strong> &amp; with care, every single morning.' ) ) . $block( 'button', array( 'text' => 'Order now' ) ) . $block( 'text', array( 'tagName' => 'p', 'content' => 'Our sourdough rests for 36 hours before it ever meets the oven.' ) ) );
$one  = $add_post( array( 'post_title' => 'SEO test page', 'post_content' => $body ) );
$p    = SNN_SEO_Page::of_post( get_post( $one ) );
$ok( 'description from the blocks', 0 === strpos( $p['description'], 'We mix, fold and bake by hand & with care' ), $p['description'] );
$ok( 'no heading or button in it', false === strpos( $p['description'], 'Fresh bread' ) && false === strpos( $p['description'], 'Order now' ), $p['description'] );
$ok( 'at most 155 letters', mb_strlen( $p['description'] ) <= 155 );
$ok( 'text for the AI has the heading', 0 === strpos( SNN_SEO_Text::outline( get_post( $one ) ), '# Fresh bread' ) );
$loop = $add_post( array( 'post_title' => 'Loop', 'post_content' => $block( 'container', array( 'query' => array( 'enabled' => true ) ), $block( 'text', array( 'content' => 'Text of another post that is repeated here for each one' ) ) ) ) );
$ok( 'texts of a query loop are left out', '' === SNN_SEO_Page::of_post( get_post( $loop ) )['description'] );
$classic = $add_post( array( 'post_title' => 'Classic', 'post_type' => 'post', 'post_content' => "<h2>Head</h2>\n<p>A classic paragraph with enough words to be a description.</p>" ) );
$ok( 'classic content', 'A classic paragraph with enough words to be a description.' === SNN_SEO_Page::of_post( get_post( $classic ) )['description'], SNN_SEO_Page::of_post( get_post( $classic ) )['description'] );
$ok( 'umlauts are one letter', 5 === mb_strlen( SNN_SEO_Text::cut( 'Größe', 60 ) ) && 2 === SNN_SEO_Text::words( 'Größe wählen' ) );
wp_update_post( array( 'ID' => $loop, 'post_excerpt' => 'Own <em>excerpt</em>.' ) );
$ok( 'the excerpt wins', 'Own excerpt.' === SNN_SEO_Page::of_post( get_post( $loop ) )['description'] );

echo "# Tags\n";
$t = function ( $x ) use ( $one ) {
	return SNN_SEO_Tags::render( $x, array( 'post' => get_post( $one ) ) );
};
$ok( 'tags of the blocks', "SEO test page - $site" === $t( '{the_title} - {site_title}' ), $t( '{the_title} - {site_title}' ) );
$ok( 'names of the older module', "SEO test page - $site" === $t( '{post_title} - {site_title}' ) );
$ok( 'an empty tag takes its separator along', $site === $t( '{the_category} - {site_title}' ), $t( '{the_category} - {site_title}' ) );
$ok( 'an unknown tag prints nothing', 'A B' === $t( 'A {nonsense_tag} B' ), $t( 'A {nonsense_tag} B' ) );
update_post_meta( $one, '_secret', 'geheim' );
$ok( 'protected fields stay private', false === strpos( $t( 'x {post_customfield__secret}{get_post_meta:_secret}' ), 'geheim' ) );

echo "# A page\n";
$p = $visit( '/seo-test-page/' );
$h = $head();
$ok( 'kind', 'post' === $p['kind'] && $one === $p['object']->ID, $p['kind'] );
$ok( 'title', false !== strpos( $h, '<title>SEO test page - ' . esc_html( $site ) . '</title>' ), $h );
$ok( 'one robots tag', 1 === preg_match_all( '/name=.robots/', $h ) );
$ok( 'one canonical', 1 === substr_count( $h, 'rel="canonical"' ) );
$ok( 'a page is a website, not an article', false !== strpos( $h, 'og:type" content="website"' ) );
$ok( 'language', false !== strpos( $h, 'og:locale" content="' . get_locale() ) );
$ok( 'no empty tags', false === strpos( $h, 'content=""' ), $h );
$g = $graph( $h );
$ok( 'structured data', isset( $g['WebSite'], $g['WebPage'], $g['BreadcrumbList'], $g['Organization'] ), array_keys( $g ) );
$ok( 'breadcrumb ends at the page', 'SEO test page' === end( $g['BreadcrumbList']['itemListElement'] )['name'] );

wp_update_post( array( 'ID' => $one, 'post_title' => 'Bread <em>fresh</em> & hot' ) );
$visit( '/seo-test-page/' );
$ok( 'HTML in a title is taken out and escaped once', false !== strpos( $head(), '<title>Bread fresh &amp; hot - ' ), substr( $head(), 0, 120 ) );
wp_update_post( array( 'ID' => $one, 'post_title' => 'SEO test page' ) );

SNN_SEO_Editor::store( get_post( $one ), array( 'title' => 'Own title', 'description' => 'Own text', 'noindex' => true, 'canonical' => 'https://example.org/original/', 'social_title' => 'Shared title' ) );
$visit( '/seo-test-page/' );
$h = $head();
$ok( 'own values', false !== strpos( $h, '<title>Own title</title>' ) && false !== strpos( $h, 'name="description" content="Own text"' ) );
$ok( 'noindex, once, links still followed', 1 === preg_match_all( '/name=.robots/', $h ) && false !== strpos( $h, 'noindex, follow' ), $h );
$ok( 'own canonical', 1 === substr_count( $h, 'rel="canonical"' ) && false !== strpos( $h, 'https://example.org/original/' ) );
$ok( 'own title when shared', false !== strpos( $h, 'og:title" content="Shared title"' ) );
$map = SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' );
$ok( 'a hidden page is not in the sitemap', false === strpos( $map, '/seo-test-page/' ) );
SNN_SEO_Editor::store( get_post( $one ), array( 'title' => '', 'description' => '', 'noindex' => false, 'canonical' => '', 'social_title' => '' ) );
$ok( 'emptied fields are removed', ! metadata_exists( 'post', $one, '_snn_seo_title' ) );
$ok( 'and it is back in the sitemap', false !== strpos( SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' ), '/seo-test-page/' ) );

echo "# A post\n";
$p = $visit( '/classic/' );
$h = $head();
$g = $graph( $h );
$ok( 'article with dates', false !== strpos( $h, 'og:type" content="article"' ) && false !== strpos( $h, 'article:published_time' ) );
$ok( 'author and publisher', ! empty( $g['Article']['author']['name'] ) && home_url( '/#publisher' ) === $g['Article']['publisher']['@id'] );

echo "# Home\n";
$visit( '/' );
$h = $head();
$ok( 'latest posts: title, text, canonical', false !== strpos( $h, esc_html( "$site - Tagline of the test" ) ) && false !== strpos( $h, 'rel="canonical" href="' . home_url( '/' ) . '"' ), $h );
update_option( 'blogdescription', '' );
$visit( '/' );
$ok( 'without a tagline no loose hyphen', false !== strpos( $head(), 'og:title" content="' . esc_attr( $site ) . '"' ) );
update_option( 'blogdescription', 'Tagline of the test' );
$blog = $add_post( array( 'post_title' => 'Journal' ) );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $one );
update_option( 'page_for_posts', $blog );
$visit( '/' );
$h = $head();
$ok( 'static home page', false !== strpos( $h, 'og:type" content="website"' ) && 1 === substr_count( $h, 'rel="canonical"' ) );
$p = $visit( '/journal/' );
$ok( 'posts page', 'archive' === $p['kind'] && "Journal - $site" === $p['title'], $p['title'] );
$ok( 'posts page has a canonical', false !== strpos( $head(), 'rel="canonical" href="' . get_permalink( $blog ) ) );
$visit( '/classic/' );
$ok( 'trail through the posts page', array( 'Home', 'Journal' ) === array_slice( array_column( SNN_SEO_Breadcrumbs::trail(), 0 ), 0, 2 ), SNN_SEO_Breadcrumbs::trail() );
for ( $i = 0; $i < 2; $i++ ) {
	$add_post( array( 'post_title' => "Filler $i", 'post_type' => 'post' ) );
}
update_option( 'posts_per_page', 1 );
$p = $visit( '/journal/page/2/' );
$ok( 'page 2 has its own title and address', false !== strpos( $p['title'], 'Page 2' ) && false !== strpos( $p['url'], '/journal/page/2/' ), $p );
update_option( 'posts_per_page', $keep['posts_per_page'] );
update_option( 'show_on_front', 'posts' );

echo "# Categories, authors, dates, search, 404\n";
$cat_a     = wp_insert_term( 'Seo Test Cat', 'category', array( 'description' => 'About the <b>cat</b>.' ) );
$cat_b   = wp_insert_term( 'Seo Empty Cat', 'category' );
$terms[] = array( $cat_a['term_id'], 'category' );
$terms[] = array( $cat_b['term_id'], 'category' );
wp_set_post_terms( $classic, array( $cat_a['term_id'] ), 'category' );
$link = str_replace( untrailingslashit( home_url() ), '', get_term_link( $cat_a['term_id'] ) );
$p    = $visit( $link );
$h    = $head();
$ok( 'term', "Seo Test Cat - $site" === $p['title'] && 'About the cat.' === $p['description'], $p );
$ok( 'term has a canonical', 1 === substr_count( $h, 'rel="canonical"' ) );
$ok( 'term can be found', false === strpos( $h, 'noindex' ) );
SNN_SEO_Editor::store( get_term( $cat_a['term_id'] ), array( 'noindex' => true ) );
$visit( $link );
$ok( 'noindex on a term works', false !== strpos( $head(), 'noindex, follow' ) );
$ok( 'and it leaves the sitemap', false === strpos( (string) SNN_SEO_Sitemap::file( 'sitemap-category-1.xml' ), 'seo-test-cat' ) );
SNN_SEO_Editor::store( get_term( $cat_a['term_id'] ), array( 'noindex' => false ) );
$ok( 'real date of a term', false !== strpos( SNN_SEO_Sitemap::file( 'sitemap-category-1.xml' ), 'seo-test-cat/</loc><lastmod>' . gmdate( 'Y-m-d', strtotime( get_post( $classic )->post_modified_gmt ) ) ), SNN_SEO_Sitemap::file( 'sitemap-category-1.xml' ) );
$ok( 'an empty term is not listed', false === strpos( SNN_SEO_Sitemap::file( 'sitemap-category-1.xml' ), 'seo-empty-cat' ) );
$ok( 'and is hidden', SNN_SEO_Page::term_hidden( get_term( $cat_b['term_id'] ) ) );
$user = wp_insert_user( array( 'user_login' => 'seo-test-user', 'user_pass' => wp_generate_password(), 'display_name' => 'Ada Test', 'role' => 'author' ) );
wp_update_post( array( 'ID' => $classic, 'post_author' => $user ) );
$p = $visit( '/author/seo-test-user/' );
$ok( 'author by display name', "Ada Test - $site" === $p['title'], $p['title'] );
$p = $visit( '/' . gmdate( 'Y' ) . '/' );
$ok( 'date archive is hidden', 'date' === $p['kind'] && $p['noindex'] && 0 === strpos( $p['title'], gmdate( 'Y' ) ), $p );
$p = $visit( '/?s=%22big%22+sale' );
$h = $head();
$ok( 'search: quotes escaped once', false !== strpos( $h, '&quot;&quot;big&quot; sale&quot;' ) && false === strpos( $h, '&amp;quot;' ), substr( $h, 0, 200 ) );
$ok( 'search is hidden and says nothing else', false !== strpos( $h, 'noindex' ) && false === strpos( $h, 'og:' ) && false === strpos( $h, 'canonical' ) );
$p = $visit( '/this-is-not-here-seo/' );
$ok( '404', '404' === $p['kind'] && 0 === strpos( $p['title'], 'Page not found' ), $p );

echo "# Sitemap and robots.txt\n";
$index = SNN_SEO_Sitemap::file( 'sitemap.xml' );
$ok( 'index is XML', false !== simplexml_load_string( $index ) );
foreach ( array( 'page', 'post', 'category', 'main', 'author' ) as $part ) {
	$xml = SNN_SEO_Sitemap::file( "sitemap-$part-1.xml" );
	$ok( "sitemap-$part-1.xml is XML and in the index", $xml && false !== simplexml_load_string( $xml ) && false !== strpos( $index, "sitemap-$part-1.xml" ) );
}
$ok( 'an unknown file is none', null === SNN_SEO_Sitemap::file( 'sitemap-nonsense-1.xml' ) && null === SNN_SEO_Sitemap::file( 'sitemap-page-99.xml' ) );
$secret = $add_post( array( 'post_title' => 'Seo secret', 'post_password' => 'x' ) );
$ok( 'a page with a password is not listed', false === strpos( SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' ), 'seo-secret' ) );
$ok( 'WordPress\' own sitemap is off', false === apply_filters( 'wp_sitemaps_enabled', true ) );
$ok( 'no priority or change frequency', false === strpos( SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' ), 'priority' ) );
$robots = SNN_SEO_Crawlers::robots_now();
$ok( 'robots.txt names this sitemap, once', 1 === substr_count( $robots, 'Sitemap:' ) && false !== strpos( $robots, '/sitemap.xml' ), $robots );
SNN_SEO_Settings::update( array( 'bots_train' => false ) );
$robots = SNN_SEO_Crawlers::robots_now();
$ok( 'training off, search stays', false !== strpos( $robots, 'User-agent: GPTBot' ) && false === strpos( $robots, 'OAI-SearchBot' ) );
SNN_SEO_Settings::update( array( 'bots_train' => true, 'robots_own' => "User-agent: *\nDisallow: /x/" ) );
$ok( 'own robots.txt', "User-agent: *\nDisallow: /x/\n" === SNN_SEO_Crawlers::robots_now() );
SNN_SEO_Settings::update( array( 'robots_own' => '' ) );
$ok( 'llms.txt with descriptions', false !== strpos( SNN_SEO_Crawlers::llms(), 'We mix, fold and bake' ) );

if ( class_exists( 'WooCommerce' ) ) {
	echo "# WooCommerce\n";
	$map = SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' );
	$ok( 'cart, checkout, account and shop page are not listed as pages', ! preg_match( '#/(cart|checkout|my-account|shop)/<#', $map ) );
	$ok( 'the shop is listed as archive', false !== strpos( SNN_SEO_Sitemap::file( 'sitemap-main-1.xml' ), get_post_type_archive_link( 'product' ) ) );
	$p = $visit( '/shop/' );
	$ok( 'shop', 'archive' === $p['kind'] && 0 === strpos( $p['title'], get_the_title( wc_get_page_id( 'shop' ) ) ) && 1 === substr_count( $head(), 'rel="canonical"' ), $p );
	$ok( 'its breadcrumb data is not doubled', array() === apply_filters( 'woocommerce_structured_data_breadcrumblist', array( '@type' => 'BreadcrumbList' ) ) );
}

if ( class_exists( 'SNN_TR_Front' ) ) {
	echo "# Languages\n";
	update_option( 'snn_translation', array( 'enabled' => 1, 'default' => 'en', 'languages' => array( 'de' ) ) );
	foreach ( SNN_TR_Store::segments( $one ) as $key => $seg ) { // All of them: only a complete translation can be published.
		$text = 'post:title' === $key ? 'Testseite' : ( false !== strpos( $seg['value'], 'We mix' ) ? 'Wir mischen, falten und backen jeden Morgen von <1>Hand</1> und mit viel Liebe.' : 'Text auf Deutsch' );
		SNN_TR_Store::save( $one, 'de', $key, $text, md5( $seg['value'] ) );
	}
	SNN_TR_Store::publish( $one, 'de' );
	SNN_SEO_Sitemap::bump();
	$map = SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' );
	$ok( 'sitemap has both languages', false !== strpos( $map, '<loc>' . SNN_TR_Front::url( get_permalink( $one ), 'de' ) . '</loc>' ) && false !== strpos( $map, 'hreflang="de"' ) );
	SNN_TR_Front::activate( 'de' );
	$p = $visit( '/seo-test-page/' );
	$h = $head();
	$ok( 'title in German', 0 === strpos( $p['title'], 'Testseite' ), $p['title'] );
	$ok( 'automatic description in German', 0 === strpos( $p['description'], 'Wir mischen' ), $p['description'] );
	$ok( 'og:url in German', false !== strpos( $h, 'og:url" content="' . SNN_TR_Front::url( get_permalink( $one ), 'de' ) ), $h );
	$ok( 'og:locale in German', false !== strpos( $h, 'og:locale" content="de_DE"' ) );
	// Back to the source language for the rest.
	$lang = new ReflectionProperty( 'SNN_TR_Front', 'lang' );
	$lang->setValue( null, '' );
	remove_all_filters( 'locale' );
	remove_all_filters( 'determine_locale' );
}

echo "# Business\n";
list( $hours, $wrong ) = SNN_SEO_Schema::hours( 'Mo–Fr 08:00-12:00, 13:00-18:00; Sa 9-13, Di 25:00-26:00, quatsch' );
$ok( 'opening hours', 3 === count( $hours ) && 5 === count( $hours[0]['dayOfWeek'] ) && $hours[0]['dayOfWeek'] === $hours[1]['dayOfWeek'] && '09:00' === $hours[2]['opens'], $hours );
$ok( 'what cannot be read is named', array( 'Di 25:00-26:00', 'quatsch' ) === $wrong, $wrong );
SNN_SEO_Settings::update( array( 'business' => array( 'kind' => 'local', 'type' => 'Bakery', 'name' => 'Bäckerei', 'city' => 'Berlin', 'country' => 'de', 'hours' => 'Mo-Fr 6-18', 'profiles' => "https://a.example/x\njavascript:alert(1)" ) ) );
$b = SNN_SEO_Schema::publisher();
$ok( 'local business', 'Bakery' === $b['@type'] && 'DE' === $b['address']['addressCountry'] && array( 'https://a.example/x' ) === $b['sameAs'], $b );
$visit( '/seo-test-page/' );
SNN_SEO_Settings::update( array( 'business' => array( 'name' => '</script><script>alert(1)</script>x' ) ) );
$ok( 'no way out of the script', 1 === substr_count( $head(), '</script>' ) );
SNN_SEO_Settings::update( array( 'verify' => array( 'google' => '<meta name="google-site-verification" content="abc-123_X" />' ) ) );
$ok( 'a pasted meta tag becomes its code', 'abc-123_X' === SNN_SEO_Settings::get( 'verify' )['google'] );

echo "# Older settings\n";
$old = array( 'snn_seo_enabled' => 1, 'snn_seo_post_types_enabled' => array( 'post' => '1', 'page' => '1', 'page_noindex' => '1' ), 'snn_seo_post_type_titles' => array( 'post' => '{post_title} | {site_title}' ), 'snn_seo_sitemap_post_types' => array( 'post' => '1' ), 'snn_seo_sitemap_enabled' => 1, 'snn_seo_author_title' => 'By {author_name}' );
$now = SNN_SEO_Settings::all();
delete_option( 'snn_seo' );
foreach ( $old as $k => $v ) {
	update_option( $k, $v );
}
SNN_SEO_Settings::flush();
$s = SNN_SEO_Settings::all();
$ok( 'are read until the first save', true === $s['enabled'] && 'By {author_name}' === $s['author_title'] && '{post_title} | {site_title}' === SNN_SEO_Settings::type( 'post' )['title'], $s );
$ok( 'hidden and unlisted types', false === SNN_SEO_Settings::type( 'page' )['index'] && false === SNN_SEO_Settings::type( 'page' )['sitemap'] && true === SNN_SEO_Settings::type( 'post' )['sitemap'], $s['types'] );
foreach ( array_keys( $old ) as $k ) {
	delete_option( $k );
}
SNN_SEO_Settings::update( $now );
$ok( 'defaults count without a save of the form', true === SNN_SEO_Settings::clean( array( 'enabled' => 1 ) )['sitemap'] );

echo "# Checks\n";
$r = SNN_SEO_Checks::read( get_post( $one ) );
$ok( 'reads the rendered page', $r['words'] > 20 && ! isset( $r['issues']['h1_none'] ), $r );
$bad = $add_post( array( 'post_title' => 'Seo bad', 'post_content' => $block( 'section', array(), $block( 'text', array( 'tagName' => 'h2', 'content' => 'Two' ) ) . $block( 'text', array( 'tagName' => 'h4', 'content' => 'Four' ) ) . $block( 'image', array( 'imageUrl' => 'https://example.org/a.jpg' ) ) . $block( 'image', array( 'imageUrl' => 'https://example.org/b.jpg', 'altDecorative' => true ) ) ) ) );
$r   = SNN_SEO_Checks::read( get_post( $bad ) );
$ok( 'finds H1, alt text, heading order, no text', isset( $r['issues']['h1_none'], $r['issues']['order'], $r['issues']['desc_none'], $r['issues']['links_none'] ) && 1 === ( $r['issues']['alt'] ?? 0 ), $r['issues'] );
SNN_SEO_Checks::scan( $bad );
$o = SNN_SEO_Checks::overview();
$ok( 'overview lists the page', in_array( $bad, array_column( current( array_filter( $o['groups'], function ( $g ) {
	return 'h1_none' === $g['id'];
} ) )['pages'], 'id' ), true ) && ! in_array( $bad, $o['stale'], true ) );
SNN_SEO_Editor::store( get_post( $bad ), array( 'title' => 'Changed' ) );
$ok( 'a change makes it due again', in_array( $bad, SNN_SEO_Checks::overview()['stale'], true ) );

echo "# Bugs of the audit of 23 Dec 2026\n";
$to   = $add_post( array( 'post_title' => 'Seo target' ) );
$from = $add_post( array( 'post_title' => 'Seo source', 'post_content' => $block( 'text', array( 'content' => '<a href="' . get_permalink( $to ) . '">Go</a>' ) ) ) );
SNN_SEO_Checks::scan( $from );
$due = function ( $id ) {
	return in_array( $id, SNN_SEO_Checks::overview()['stale'], true );
};
$ok( '1 a checked page is not due', ! $due( $from ) && array( $to ) === SNN_SEO_Checks::stored( get_post( $from ) )['to'], SNN_SEO_Checks::stored( get_post( $from ) ) );
wp_delete_post( $to, true );
$ok( '1 it is due when the page it links to is deleted', $due( $from ) );
$c_id = $add_post( array( 'post_title' => 'Seo comp', 'post_type' => 'snn_component', 'post_content' => $block( 'text', array( 'content' => 'One' ) ) ) );
$uses = $add_post( array( 'post_title' => 'Seo uses', 'post_content' => $block( 'component', array( 'componentId' => $c_id ) ) ) );
SNN_SEO_Checks::scan( $uses );
$was = $due( $uses );
wp_update_post( array( 'ID' => $c_id, 'post_content' => $block( 'text', array( 'content' => 'Two' ) ) ) );
$ok( '1 and when a component changes', ! $was && $due( $uses ) );
if ( class_exists( 'WooCommerce' ) ) {
	SNN_SEO_Settings::update( array( 'types' => array( 'product' => array( 'index' => false ) ) ) );
	$p = $visit( '/shop/' );
	$ok( '2 products hidden: the shop too', $p['noindex'] && 'type' === SNN_SEO_Page::hidden( get_post( wc_get_page_id( 'shop' ) ) ), $p );
	SNN_SEO_Settings::update( array( 'types' => array() ) );
	$p = $visit( '/shop/' );
	$ok( '2 and back again', ! $p['noindex'] && false === strpos( $p['description'], 'browse products in this store' ), $p );
}
$none = wp_insert_user( array( 'user_login' => 'seo-test-none', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$p    = $visit( '/author/seo-test-none/' );
$ok( '3 an author without posts is hidden', 'author' === $p['kind'] && $p['noindex'], $p );
$p = $visit( '/author/seo-test-user/' );
$ok( '3 one with posts is not', ! $p['noindex'] );
wp_delete_user( $none );
$png = imagecreatetruecolor( 1000, 600 );
ob_start();
imagepng( $png );
$file = wp_upload_bits( 'seo-test-big.png', null, ob_get_clean() );
$pic  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Seo big' ), $file['file'] );
wp_update_attachment_metadata( $pic, array( 'width' => 1000, 'height' => 600, 'file' => _wp_relative_upload_path( $file['file'] ) ) );
$made[] = $pic;
$image  = $block( 'image', array( 'imageId' => $pic, 'altDecorative' => true ) );
$with   = $add_post( array( 'post_title' => 'Seo with picture', 'post_content' => $image ) );
$ok( '4 the first large picture is shared', $pic === SNN_SEO_Page::of_post( get_post( $with ) )['image'] );
wp_update_post( array( 'ID' => $c_id, 'post_content' => $image ) );
$ok( '4 also one in a component', $pic === SNN_SEO_Page::of_post( get_post( $uses ) )['image'] );
update_option( 'blog_public', 0 );
$ids = array_column( SNN_SEO_Checks::report( get_post( $one ) )['checks'], 'id' );
$ok( '5 a blocked website is not "can be found"', in_array( 'hidden', $ids, true ) && ! in_array( 'ok_index', $ids, true ) && 0 === SNN_SEO_Checks::overview()['found'], $ids );
update_option( 'blog_public', 1 );
$c = SNN_SEO_Settings::clean( array( 'robots_own' => "User-agent: *\r\nDisallow: /%C3%BCber-uns/\n<script>x</script>" ) );
$ok( '7 encoded letters stay, tags go', "User-agent: *\nDisallow: /%C3%BCber-uns/" === $c['robots_own'], $c['robots_own'] );
$ok( '8 decoration in a component is no missing alt text', ! isset( SNN_SEO_Checks::read( get_post( $uses ) )['issues']['alt'] ) );
wp_update_post( array( 'ID' => $c_id, 'post_content' => $block( 'image', array( 'imageId' => $pic ) ) ) );
$r = SNN_SEO_Checks::read( get_post( $uses ) );
$ok( '8 a real one is, with its picture', 1 === ( $r['issues']['alt'] ?? 0 ) && array( $pic ) === $r['bare'], $r );
ob_start();
SNN_SEO_Editor::cell( 'snn_seo', $from );
$ok( '9 the list does not say "Good" about an old result', false === strpos( ob_get_clean(), 'Good' ) );
SNN_SEO_Settings::update( array( 'llms_woo' => false ) );
$ok( '10 WooCommerce\'s llms.txt can be switched off', false === apply_filters( 'woocommerce_enable_llms_txt', true ) );
SNN_SEO_Settings::update( array( 'llms_woo' => true ) );
$formal = function () {
	return 'de_DE_formal';
};
$visit( '/seo-test-page/' );
add_filter( 'locale', $formal );
$ok( '11 formal German is de_DE', false !== strpos( $head(), 'og:locale" content="de_DE"' ) );
remove_filter( 'locale', $formal );
SNN_SEO_Editor::store( get_post( $one ), array( 'type' => 'ContactPage' ) );
$visit( '/seo-test-page/' );
$ok( '12 a contact page has no article dates', false === strpos( $head(), 'article:' ) );

echo "# AI switches\n";
SNN_SEO_Settings::update( array( 'bots_train' => false, 'bing_answers' => 'own' ) );
$robots = SNN_SEO_Crawlers::robots_now();
$visit( '/seo-test-page/' );
$h = $head();
$ok( 'the shared line', false !== strpos( $robots, "User-agent: __usage_ai-training\nDisallow: /\n" ) && false !== strpos( $robots, 'User-agent: Amazonbot' ), $robots );
$ok( 'the tags for Bing', false !== strpos( $h, '<meta name="Bingbot" content="ai-training:disallow">' ) && false !== strpos( $h, '<meta name="Bingbot" content="ai-grounding:disallowextended">' ), $h );
SNN_SEO_Settings::update( array( 'bots_train' => true, 'bing_answers' => 'nonsense' ) );
$visit( '/seo-test-page/' );
$ok( 'allowed says nothing', false === strpos( $head(), 'Bingbot' ) && false === strpos( SNN_SEO_Crawlers::robots_now(), '__usage' ) );
$ok( 'a block can stay unquoted', false !== strpos( do_blocks( $block( 'section', array( 'noSnippet' => true ), $block( 'text', array( 'content' => 'x' ) ) ) ), 'data-nosnippet' ) && false === strpos( do_blocks( $block( 'section', array(), '' ) ), 'nosnippet' ) );

echo "# Sharing, data, titles\n";
SNN_SEO_Settings::update( array( 'share_auto' => true, 'share_color' => '#7c5cff' ) );
$im = SNN_SEO_Page::image( SNN_SEO_Page::of_post( get_post( $from ) ) );
$at = $im ? wp_upload_dir()['basedir'] . '/snn-share/' . basename( $im['url'] ) : '';
$ok( 'a picture is drawn', $im && 1200 === $im['width'] && file_exists( $at ) && array( 1200, 630 ) === array_slice( getimagesize( $at ), 0, 2 ), $im );
$ok( 'not for letters the font lacks', '' === SNN_SEO_Share::file( 'パン屋' ) );
$ok( 'an own picture comes first', false !== strpos( SNN_SEO_Page::image( SNN_SEO_Page::of_post( get_post( $with ) ) )['url'], 'seo-test-big' ) );
if ( $at ) {
	unlink( $at );
}
SNN_SEO_Settings::update( array( 'share_auto' => false, 'sep' => '|' ) );
$ok( 'the character in titles', "Seo source | $site" === SNN_SEO_Page::of_post( get_post( $from ) )['title'], SNN_SEO_Page::of_post( get_post( $from ) )['title'] );
SNN_SEO_Settings::update( array( 'sep' => '-' ) );
SNN_SEO_Editor::store( get_post( $one ), array( 'type' => 'Service', 'data' => '{"@context":"https://schema.org","@type":"Event","name":"{the_title}","x":"</script>"}' ) );
$visit( '/seo-test-page/' );
$h = $head();
$g = $graph( $h );
$ok( 'service and own data', isset( $g['Service'], $g['Event'], $g['WebPage'] ) && 'SEO test page' === $g['Event']['name'] && 1 === substr_count( $h, '</script>' ), array_keys( $g ) );
SNN_SEO_Editor::store( get_post( $one ), array( 'type' => '', 'data' => '{broken' ) );
$ok( 'unreadable data is not kept', ! metadata_exists( 'post', $one, '_snn_seo_data' ) );
$b = SNN_SEO_Settings::clean( array( 'business' => array( 'kind' => 'local', 'geo' => '52.52, 13.405', 'special' => "2026-12-24 10:00-14:00\n2026-12-25 closed\nquatsch", 'places' => array( array( 'name' => 'Nord', 'hours' => 'Mo 9-12' ), array() ) ) ) )['business'];
$n = SNN_SEO_Schema::publisher( $b );
$ok( 'map, holidays, locations', 52.52 === $n['geo']['latitude'] && 2 === count( $n['specialOpeningHoursSpecification'] ) && array( 'quatsch' ) === SNN_SEO_Schema::special( $b['special'] )[1] && 1 === count( $b['places'] ), $n );
$ok( 'width of a title', SNN_SEO_Checks::width( 'WWWWWWWWWW' ) > 2 * SNN_SEO_Checks::width( 'iiiiiiiiii' ) );

echo "# Google and Bing\n";
$pair = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
openssl_pkey_export( $pair, $pem );
$sent = array();
$home = home_url( '/' );
$fake = function ( $pre, $args, $url ) use ( &$sent, $pair, $home, $one ) {
	$say = function ( $data, $code = 200 ) {
		return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	if ( 'https://oauth2.googleapis.com/token' === $url ) {
		list( $a, $b, $c ) = explode( '.', $args['body']['assertion'] );
		$good              = 1 === openssl_verify( "$a.$b", base64_decode( strtr( $c, '-_', '+/' ) ), openssl_pkey_get_details( $pair )['key'], OPENSSL_ALGO_SHA256 );
		$sent['claim']     = json_decode( base64_decode( strtr( $b, '-_', '+/' ) ), true );
		return $say( $good ? array( 'access_token' => 'tok' ) : array( 'error' => 'invalid_grant' ), $good ? 200 : 400 );
	}
	if ( false !== strpos( $url, 'googleapis.com' ) ) {
		$sent['auth'] = $args['headers']['Authorization'];
		if ( str_ends_with( $url, '/sites' ) ) {
			return $say( array( 'siteEntry' => array( array( 'siteUrl' => 'https://other.example/', 'permissionLevel' => 'siteOwner' ), array( 'siteUrl' => $home, 'permissionLevel' => 'siteRestrictedUser' ), array( 'siteUrl' => 'https://unverified.example/', 'permissionLevel' => 'siteUnverifiedUser' ) ) ) );
		}
		if ( false !== strpos( $url, 'inspect' ) ) {
			return $say( array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'PASS', 'coverageState' => 'Submitted and indexed' ) ) ) );
		}
		if ( 'PUT' === $args['method'] ) {
			return $say( array( 'error' => array( 'message' => 'no' ) ), 403 );
		}
		$q   = json_decode( (string) $args['body'], true );
		$dim = implode( ',', $q['dimensions'] ?? array() );
		$new = strtotime( $q['endDate'] ) > time() - 10 * DAY_IN_SECONDS;
		$row = function ( $keys, $c, $i, $p = 5 ) {
			return array( 'keys' => $keys, 'clicks' => $c, 'impressions' => $i, 'ctr' => $c / $i, 'position' => $p );
		};
		$url = get_permalink( $one );
		if ( 'generativeAi' === ( $q['scope'] ?? '' ) ) {
			return $say( array( 'rows' => array( $row( 'page' === $dim ? array( $url ) : array(), 7, 90 ) ) ) );
		}
		$rows = array(
			''           => array( $row( array(), $new ? 100 : 80, 2000 ) ),
			'page'       => $new ? array( $row( array( $home ), 95, 1000 ), $row( array( $url ), 5, 1000, 6.4 ) ) : array( $row( array( $home ), 20, 900 ), $row( array( $url ), 60, 1000 ) ),
			'page,query' => array( $row( array( $url, 'sourdough' ), 5, 400 ) ),
			'date'       => array( $row( array( $q['startDate'] ), 3, 50 ) ),
			'query'      => array( $row( array( 'sourdough' ), 5, 400 ) ),
		);
		return $say( array( 'rows' => $rows[ $dim ] ) );
	}
	if ( false !== strpos( $url, 'ssl.bing.com' ) ) {
		if ( false === strpos( $url, 'apikey=abcdefabcdefabcdef12' ) ) {
			return $say( array( 'ErrorCode' => 3, 'Message' => 'InvalidApiKey' ), 400 );
		}
		$day = '/Date(' . ( ( time() - DAY_IN_SECONDS ) * 1000 ) . '-0700)/';
		return $say( array( 'd' => false !== strpos( $url, 'GetUserSites' ) ? array( array( 'Url' => $home, 'IsVerified' => true ) ) : array( array( 'Query' => 'bread', 'Clicks' => 2, 'Impressions' => 10, 'AvgImpressionPosition' => 4, 'Date' => $day ), array( 'Query' => 'bread', 'Clicks' => 9, 'Impressions' => 10, 'Date' => '/Date(1399100400000)/' ) ) ) );
	}
	return $pre;
};
add_filter( 'pre_http_request', $fake, 10, 3 );
do_action( 'rest_api_init' );
$rest = function ( $route, array $body ) {
	$q = new WP_REST_Request( 'POST', '/snn/v1/seo/' . $route );
	foreach ( $body as $k => $v ) {
		$q->set_param( $k, $v );
	}
	return rest_do_request( $q );
};
delete_option( 'snn_seo_connect' );
delete_option( 'snn_seo_results' );
$key = wp_json_encode( array( 'type' => 'service_account', 'client_email' => 'seo@test.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://evil.example/token' ) );
$ok( 'something else is no key', 400 === $rest( 'connect', array( 'service' => 'google', 'key' => '{"type":"authorized_user"}' ) )->get_status() );
$a = $rest( 'connect', array( 'service' => 'google', 'key' => $key ) );
$d = $a->get_data();
$ok( 'Google: connected to this website', 200 === $a->get_status() && $home === $d['connect']['google']['site'] && 2 === count( $d['sites'] ), $d );
$ok( 'read-only, signed, to Google only', 'https://www.googleapis.com/auth/webmasters.readonly' === $sent['claim']['scope'] && 'https://oauth2.googleapis.com/token' === $sent['claim']['aud'] && 'Bearer tok' === $sent['auth'], $sent );
$ok( 'the key is encrypted and never sent out', false === strpos( maybe_serialize( get_option( 'snn_seo_connect' ) ), 'PRIVATE KEY' ) && false === strpos( wp_json_encode( $d ), 'PRIVATE' ) );
$ok( 'numbers', 100 === $d['google']['now']['clicks'] && 80 === $d['google']['before']['clicks'] && 7 === $d['google']['ai']['clicks'], $d['google'] );
$ok( 'chances and losses', array( get_permalink( $one ) ) === array_column( $d['google']['chances'], 'key' ) && 45 === $d['google']['chances'][0]['missed'] && array( 'sourdough' ) === $d['google']['chances'][0]['words'] && array( get_permalink( $one ) ) === array_column( $d['google']['losing'], 'key' ), $d['google']['chances'] );
$ok( 'a page in Google', true === $rest( 'inspect', array( 'id' => $one ) )->get_data()['found'] );
$ok( 'handing in without the right explains it', false !== strpos( $rest( 'handin', array() )->get_data()['google'], 'Full' ) );
$ok( 'Bing: a wrong key is named and not kept', 400 === $rest( 'connect', array( 'service' => 'bing', 'key' => 'wrongwrongwrongwrong' ) )->get_status() && '' === SNN_SEO_Connect::bing() );
$d = $rest( 'connect', array( 'service' => 'bing', 'key' => 'abcdefabcdefabcdef12' ) )->get_data();
$ok( 'Bing: only the last 28 days', 2 === $d['bing']['clicks'] && 1 === count( $d['bing']['words'] ) && 2 === $d['bing']['words'][0]['clicks'], $d['bing'] );
$a = wp_get_ability( 'snn/get-seo-chances' )->execute( array() );
$ok( 'chances for an assistant', ! is_wp_error( $a ) && $one === $a['chances'][0]['post_id'], $a );
$a = wp_get_ability( 'snn/get-search-results' )->execute( array() );
$ok( 'results for an assistant', ! is_wp_error( $a ) && ! isset( $a['connect'] ) && 100 === $a['google']['now']['clicks'], $a );
$d = $rest( 'connect', array( 'service' => 'google', 'off' => true ) )->get_data();
$ok( 'disconnected, numbers gone', ! $d['connect']['google']['on'] && null === $d['google'] && null !== $d['bing'] );
remove_filter( 'pre_http_request', $fake, 10 );

echo "# Import\n";
$ok( 'variables', '{the_title} - {site_title}' === SNN_SEO_Import::tags( '%%title%% %%page%% %%sep%% %%sitename%%' ) && '{the_title} - {site_title}' === SNN_SEO_Import::tags( '%title% %sep% %sitename%' ), SNN_SEO_Import::tags( '%%title%% %%page%% %%sep%% %%sitename%%' ) );
update_post_meta( $bad, '_yoast_wpseo_title', 'Theirs' );
update_post_meta( $bad, '_yoast_wpseo_metadesc', 'Their text 100% %%title%%' );
update_post_meta( $bad, '_yoast_wpseo_meta-robots-noindex', '2' );
update_post_meta( $loop, 'rank_math_robots', array( 'noindex', 'nofollow' ) );
$ok( 'found', isset( SNN_SEO_Import::found()['yoast'], SNN_SEO_Import::found()['rankmath'] ) );
SNN_SEO_Import::run( 'yoast' );
SNN_SEO_Import::run( 'rankmath' );
$ok( 'own title stays, empty description is filled', 'Changed' === get_post_meta( $bad, '_snn_seo_title', true ) && 'Their text 100% {the_title}' === get_post_meta( $bad, '_snn_seo_description', true ), get_post_meta( $bad, '_snn_seo_description', true ) );
$ok( 'index stays index, noindex comes over', ! get_post_meta( $bad, '_snn_seo_noindex', true ) && get_post_meta( $loop, '_snn_seo_noindex', true ) );

$plan = SNN_SEO_Import::run( 'yoast', true );
$ok( 'a look changes nothing', isset( $plan['sample'] ) && 0 === $plan['posts'], $plan );
global $wpdb;
$wpdb->suppress_errors( true );
$had = $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}aioseo_posts'" );
if ( ! $had ) {
	$wpdb->query( "CREATE TABLE {$wpdb->prefix}aioseo_posts (post_id bigint, title text, description text, robots_default tinyint, robots_noindex tinyint, robots_nofollow tinyint, canonical_url text, og_title text, og_description text)" );
	$wpdb->insert( $wpdb->prefix . 'aioseo_posts', array( 'post_id' => $from, 'title' => '#post_title #separator_sa #site_title', 'description' => 'Theirs #1', 'robots_default' => 0, 'robots_noindex' => 1 ) );
	update_option( 'aioseo_options_dynamic', wp_json_encode( array( 'searchAppearance' => array( 'postTypes' => array( 'post' => array( 'title' => '#post_title | #site_title' ) ) ) ) ) );
	$found = SNN_SEO_Import::found();
	$plan  = SNN_SEO_Import::run( 'aioseo', true );
	$ok( 'All in One SEO: found, a look changes nothing', isset( $found['aioseo'] ) && 1 === $plan['posts'] && 1 === $plan['patterns'] && '' === get_post_meta( $from, '_snn_seo_title', true ), $plan );
	SNN_SEO_Import::run( 'aioseo' );
	$ok( 'and taken over with its pattern', '{the_title} - {site_title}' === get_post_meta( $from, '_snn_seo_title', true ) && 'Theirs #1' === get_post_meta( $from, '_snn_seo_description', true ) && '1' === get_post_meta( $from, '_snn_seo_noindex', true ) && '{the_title} | {site_title}' === SNN_SEO_Settings::type( 'post' )['title'], array( get_post_meta( $from ), SNN_SEO_Settings::type( 'post' ) ) );
	$wpdb->query( "DROP TABLE {$wpdb->prefix}aioseo_posts" );
	delete_option( 'aioseo_options_dynamic' );
}

echo "# AI and abilities\n";
$ok( 'answer in a code fence', array( 'title' => 'A', 'description' => 'B x' ) === SNN_SEO_AI::parse( "<think>{\"title\":\"no\"}</think>```json\n{\"title\":\"A\",\"description\":\"B {x}\"}\n```" ) );
$ok( 'nonsense is no answer', null === SNN_SEO_AI::parse( 'Sorry.' ) );
$a = wp_get_ability( 'snn/update-seo' )->execute( array( 'post_id' => $bad, 'title' => 'By ability', 'noindex' => true ) );
$ok( 'update-seo', ! is_wp_error( $a ) && 'By ability' === $a['title'] && false === $a['visible_to_search_engines'], $a );
$a = wp_get_ability( 'snn/get-seo' )->execute( array( 'term_id' => $cat_a['term_id'] ) );
$ok( 'get-seo of a term', ! is_wp_error( $a ) && "Seo Test Cat - $site" === $a['title'], $a );
$a = wp_get_ability( 'snn/analyze-post-seo' )->execute( array( 'post_id' => $one ) );
$ok( 'analyze-post-seo counts the words', ! is_wp_error( $a ) && $a['words'] > 20, $a );
$a = wp_get_ability( 'snn/check-seo-quality-title-and-content' )->execute( array( 'limit' => 1 ) );
$ok( 'site check', ! is_wp_error( $a ) && $a['pages'] > 0, $a );
wp_set_current_user( 0 );
$ok( 'visitors may not', is_wp_error( wp_get_ability( 'snn/update-seo' )->execute( array( 'post_id' => $bad, 'title' => 'X' ) ) ) );

echo "# Routes\n";
do_action( 'rest_api_init' );
$call = function ( $method, $route, array $body = array() ) {
	$q = new WP_REST_Request( $method, '/snn/v1/seo/' . $route );
	foreach ( $body as $k => $v ) {
		$q->set_param( $k, $v );
	}
	return rest_do_request( $q );
};
$ok( 'closed to visitors', 401 === $call( 'POST', 'settings' )->get_status() && 401 === $call( 'POST', 'preview', array( 'id' => $one ) )->get_status() );
wp_set_current_user( $user );
$ok( 'an author: not the settings, not another\'s page', 403 === $call( 'POST', 'settings' )->get_status() && 403 === $call( 'POST', 'save', array( 'id' => $one, 'fields' => array( 'title' => 'X' ) ) )->get_status() );
wp_set_current_user( $admin->ID );
$d = $call( 'POST', 'preview', array( 'id' => $one, 'title' => 'Unsaved', 'content' => $block( 'text', array( 'content' => 'Unsaved words, long enough to become the description here.' ) ), 'fields' => array( 'social_title' => 'x' ), 'checks' => true ) )->get_data();
$ok( 'the page can be linked to where it is mentioned', in_array( get_permalink( $one ), array_column( $call( 'POST', 'links', array( 'id' => $with, 'content' => $block( 'text', array( 'content' => 'About the test page here.' ) ) ) )->get_data(), 'url' ), true ) );
$ok( 'preview of a category', 'New name - ' . $site === $call( 'POST', 'preview', array( 'kind' => 'term', 'id' => $cat_a['term_id'], 'title' => 'New name', 'fields' => array() ) )->get_data()['title'] );
$ok( 'preview of unsaved work', 0 === strpos( $d['title'], 'Unsaved' ) && 0 === strpos( $d['description'], 'Unsaved words' ) && $d['report'], $d );
$ok( 'nothing was saved by it', 'SEO test page' === get_post( $one )->post_title && ! metadata_exists( 'post', $one, '_snn_seo_social_title' ) );
$d = $call( 'GET', 'pages', array( 'of' => 'page', 'search' => 'Seo bad' ) )->get_data();
$ok( 'list of pages', 1 === $d['total'] && 'Seo bad' === $d['rows'][0]['name'], $d );
$q = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $one );
$q->set_param( 'meta', array( '_snn_seo_title' => 'From the editor', '_snn_seo_noindex' => true ) );
$ok( 'the editor saves meta', 200 === rest_do_request( $q )->get_status() && 'From the editor' === get_post_meta( $one, '_snn_seo_title', true ) && '1' === get_post_meta( $one, '_snn_seo_noindex', true ) );
