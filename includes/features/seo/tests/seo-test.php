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

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$keep = array();
foreach ( array( 'snn_seo', 'blog_public', 'show_on_front', 'page_on_front', 'page_for_posts', 'blogdescription', 'snn_translation', 'posts_per_page' ) as $o ) {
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
	foreach ( SNN_TR_Store::segments( $one ) as $key => $seg ) {
		if ( 'post:title' === $key || false !== strpos( $seg['value'], 'We mix' ) ) {
			SNN_TR_Store::save( $one, 'de', $key, 'post:title' === $key ? 'Testseite' : 'Wir mischen, falten und backen jeden Morgen von <1>Hand</1> und mit viel Liebe.', md5( $seg['value'] ) );
		}
	}
	SNN_TR_Store::publish( $one, 'de' );
	SNN_SEO_Sitemap::bump();
	$map = SNN_SEO_Sitemap::file( 'sitemap-page-1.xml' );
	$ok( 'sitemap has both languages', false !== strpos( $map, '<loc>' . home_url( '/de/seo-test-page/' ) . '</loc>' ) && false !== strpos( $map, 'hreflang="de"' ) );
	SNN_TR_Front::activate( 'de' );
	$p = $visit( '/seo-test-page/' );
	$h = $head();
	$ok( 'title in German', 0 === strpos( $p['title'], 'Testseite' ), $p['title'] );
	$ok( 'automatic description in German', 0 === strpos( $p['description'], 'Wir mischen' ), $p['description'] );
	$ok( 'og:url in German', false !== strpos( $h, 'og:url" content="' . home_url( '/de/seo-test-page/' ) ), $h );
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

echo "# Redirects\n";
$R    = 'SNN_SEO_Redirects';
$rule = function ( $from, $to, $code = 301 ) use ( $R, &$made ) {
	$id = $R::save( $from, $to, $code );
	if ( ! is_wp_error( $id ) ) {
		$made[] = $id;
	}
	return $id;
};
$rule( '/Seo-Alt/', '/seo-neu/' );
$rule( home_url( '/seo-ordner/*' ), '/seo-ziel/*' );
$rule( '~^/seo-news/(\d+)', '/seo-blog/$1/' );
$rule( '/seo-weg', '', 410 );
$rule( '/seo-kurz', 'https://example.org/x', 302 );
$ok( 'exact, any case, with query', '/seo-neu/?a=1' === $R::match( '/seo-ALT?a=1' )[1], $R::match( '/seo-ALT?a=1' ) );
$folder = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
$ok( 'also with the folder of the site', 301 === ( $R::match( $folder . '/seo-alt/' )[2] ?? 0 ) );
$ok( 'folder', '/seo-ziel/a/b' === $R::match( '/seo-ordner/a/b/' )[1], $R::match( '/seo-ordner/a/b/' ) );
$ok( 'a similar folder is another one', null === $R::match( '/seo-ordnerei/a/' ) );
$ok( 'pattern', '/seo-blog/42/' === $R::match( '/seo-news/42/' )[1] );
$ok( 'gone', 410 === $R::match( '/seo-weg/' )[2] );
$ok( 'other code and site', array( 'https://example.org/x', 302 ) === array_slice( $R::match( '/seo-kurz/' ), 1 ) );
$ok( 'umlauts', ! is_wp_error( $rule( '/seo-%C3%BCber/', '/seo-neu/' ) ) && null !== $R::match( '/seo-%c3%bcber/' ) );
$ok( 'twice is refused', is_wp_error( $rule( '/seo-alt', '/x/' ) ) );
$ok( 'a circle is refused', is_wp_error( $rule( '/seo-neu/', '/seo-alt/' ) ) && is_wp_error( $rule( '/seo-self/', '/seo-self' ) ) && is_wp_error( $rule( '/seo-f/*', '/seo-f/new/' ) ) );
$ok( 'a broken pattern and an empty target are refused', is_wp_error( $rule( '~(', '/x/' ) ) && is_wp_error( $rule( '/seo-a', '' ) ) && is_wp_error( $rule( '/seo-a', 'javascript:alert(1)' ) ) );
$ok( 'the home page is safe', is_wp_error( $rule( '/', '/x/' ) ) && is_wp_error( $rule( '/*', '/x/' ) ) );
$child = $add_post( array( 'post_title' => 'Seo child', 'post_parent' => $one ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-moved-page' ) );
$ok( 'a moved page redirects', '/seo-moved-page/' === ( $R::match( '/seo-test-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
$ok( 'and the pages below it', '/seo-moved-page/seo-child' === ( $R::match( '/seo-test-page/seo-child/' )[1] ?? '' ), $R::match( '/seo-test-page/seo-child/' ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-moved-twice' ) );
$ok( 'moved twice: no chain', '/seo-moved-twice/' === ( $R::match( '/seo-test-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
wp_update_post( array( 'ID' => $one, 'post_name' => 'seo-test-page' ) );
$ok( 'moved back: no rule in the way', null === $R::match( '/seo-test-page/' ) && '/seo-test-page/' === ( $R::match( '/seo-moved-page/' )[1] ?? '' ), $R::match( '/seo-test-page/' ) );
foreach ( $R::all() as $r ) {
	if ( false !== strpos( $r['from'], 'seo-' ) ) {
		$R::delete( $r['id'] );
	}
}

echo "# Not found\n";
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['HTTP_REFERER']    = 'https://example.org/list?token=1';
$_SERVER['REMOTE_ADDR']     = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'TestBrowser';
foreach ( array( '/seo-tset-page/?x=1', '/seo-tset-page/', '/wp-login-old.php', '/.env' ) as $u ) {
	$visit( $u );
	$R::note_missing();
}
$row = current( array_filter( $R::missing(), function ( $m ) {
	return '/seo-tset-page' === $m['path'];
} ) );
$ok( 'counted per address', $row && 2 === $row['hits'], $row );
$ok( 'with the page it probably meant', '/seo-test-page/' === $row['suggest'], $row );
$ok( 'the source without its query', 'https://example.org/list' === $row['referrer'] );
$ok( 'probes are ignored', ! array_filter( $R::missing(), function ( $m ) {
	return false !== strpos( $m['path'], 'env' ) || false !== strpos( $m['path'], 'php' );
} ) );
$id = $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'snn_404_logs' AND post_title = '/seo-tset-page'" );
$ok( 'no IP address, no browser', false === strpos( wp_json_encode( get_post_meta( $id ) ), '203.0.113.9' ) && false === strpos( wp_json_encode( get_post_meta( $id ) ), 'TestBrowser' ) );
$R::forget( '/seo-tset-page/' );
$ok( 'can be removed', ! array_filter( $R::missing(), function ( $m ) {
	return '/seo-tset-page' === $m['path'];
} ) );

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
$ok( 'preview of unsaved work', 0 === strpos( $d['title'], 'Unsaved' ) && 0 === strpos( $d['description'], 'Unsaved words' ) && $d['report'], $d );
$ok( 'nothing was saved by it', 'SEO test page' === get_post( $one )->post_title && ! metadata_exists( 'post', $one, '_snn_seo_social_title' ) );
$d = $call( 'GET', 'pages', array( 'of' => 'page', 'search' => 'Seo bad' ) )->get_data();
$ok( 'list of pages', 1 === $d['total'] && 'Seo bad' === $d['rows'][0]['name'], $d );
$q = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $one );
$q->set_param( 'meta', array( '_snn_seo_title' => 'From the editor', '_snn_seo_noindex' => true ) );
$ok( 'the editor saves meta', 200 === rest_do_request( $q )->get_status() && 'From the editor' === get_post_meta( $one, '_snn_seo_title', true ) && '1' === get_post_meta( $one, '_snn_seo_noindex', true ) );
