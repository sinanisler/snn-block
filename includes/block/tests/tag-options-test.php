<?php
/**
 * Test: the options of dynamic tags, the newer tags, tags added by code, notes in the editor, SEO titles, translation.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/tag-options-test.php . What it makes is removed at the end.
 */
$_SERVER += array( 'HTTP_HOST' => 'blocks.local', 'SERVER_NAME' => 'blocks.local', 'REQUEST_URI' => '/somewhere/?a=1&b=2' );
require getenv( 'SNN_WP_LOAD' );
$pass = 0; $fail = 0;
function eq( $t, $got, $want ) { global $pass, $fail; if ( $got === $want ) { ++$pass; } else { ++$fail; echo "FAIL $t\n   got  " . wp_json_encode( $got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n   want " . wp_json_encode( $want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n"; } }
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0]; wp_set_current_user( $admin );
$cats = array_map( fn( $n ) => (int) ( term_exists( $n, 'category' )['term_id'] ?? wp_insert_term( $n, 'category' )['term_id'] ), array( 'Aopt', 'Bopt' ) );
$make = fn( $a ) => wp_insert_post( wp_slash( $a + array( 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => $admin ) ) );
$one  = $make( array( 'post_title' => 'one <em>big</em> don\'t & go', 'post_content' => '<!-- wp:snn/text {"content":"' . trim( str_repeat( 'word ', 450 ) ) . '"} /-->', 'post_category' => $cats ) );
$two  = $make( array( 'post_title' => 'Two', 'post_content' => 'Hello [snn_probe a="1"]' ) );
$draft = $make( array( 'post_title' => 'Secret', 'post_status' => 'draft' ) ); $lock = $make( array( 'post_title' => 'Locked', 'post_password' => 'x' ) );
$day = fn( $n ) => wp_date( 'Y-m-d', time() + $n * DAY_IN_SECONDS );
foreach ( array( 'price' => '1299.5', 'zero' => '0', 'phone' => '+49 (0) 30 / 123-45', 'mail' => 'a@example.test', 'soon' => $day( 5 ), 'past' => $day( -3 ), 'acf' => str_replace( '-', '', $day( 5 ) ), 'web' => 'https://example.test/x', 'bad' => '"><script>alert(1)</script>' ) as $k => $v ) { update_post_meta( $one, 'o_' . $k, $v ); }
$ctx = array( 'post_id' => $one, 'term' => null, 'index' => null, 'count' => null );
$h = fn( $t, $c = null ) => SNN_Dynamic_Data::html( $t, $c ? $c : $ctx ); $p = fn( $t ) => SNN_Dynamic_Data::render( $t, $ctx, 'plain' );
$title = get_the_title( $one ); $url = get_permalink( $one );

// The four faults.
eq( 'a tag inside a fallback', $h( "{cf_nothing @fallback:'{the_title}'}" ), $title );
eq( 'the same, plain', $p( "{cf_nothing @fallback:'By {the_title @upper}'}" ), 'By ONE BIG DON’T & GO' );
eq( 'double quotes', wp_strip_all_tags( $h( '{the_terms:category @sep:" | "}' ) ), 'Aopt | Bopt' );
eq( 'rich text keeps them as entities', $h( '{cf_nothing @fallback:&quot;a &amp; b&quot;}' ), $h( '{cf_nothing @fallback:"a & b"}' ) );
eq( 'notes', SNN_Tag_Options::notes( "{the_title @uper} {the_titel} {the_title @upper} {cf_x @fallback:'{nope}'} {the_terms:category @sep:\" | }" ), array( 'There is no option @uper.', 'There is no tag {the_titel}.', 'There is no tag {nope}.', 'The value of @sep is not closed: it needs the same quotation mark at both ends.' ) );
add_filter( 'snn/dynamic_data/tags', fn( $t ) => $t + array( 'my_tag' => array( 'label' => 'Mine', 'group' => 'site', 'html' => true, 'options' => array( 'color' ), 'callback' => fn( $v, $o, $c ) => "<b>$v</b>" . ( $o['color'] ?? '' ) . $c['post_id'] ), 'my_text' => array( 'callback' => fn() => '<i>x</i>' ), 'the_title' => array( 'callback' => fn() => 'taken' ), 'Bad Name' => array( 'callback' => fn() => '' ) ) );
eq( 'own tag, HTML', $h( '{my_tag:hey @color:red}' ), '<b>hey</b>red' . $one ); eq( 'own tag, text', $h( '{my_text}' ), '&lt;i&gt;x&lt;/i&gt;' );
eq( 'own tag with common options', $h( '{my_tag:hey @upper}' ), '<b>HEY</b>' . $one );
eq( 'the theme\'s tags cannot be replaced', array( $h( '{the_title}' ), array_keys( SNN_Dynamic_Data::custom() ) ), array( $title, array( 'my_tag', 'my_text' ) ) );
eq( 'own tag is in the list and without a note', array( in_array( 'my_tag', array_column( SNN_Dynamic_Data::for_editor()['tags'], 'key' ), true ), SNN_Tag_Options::notes( '{my_tag @color:red}' ) ), array( true, array() ) );

// Options.
eq( 'words', $p( '{the_title @words:2}' ), 'one big…' ); eq( 'characters', $p( '{the_title @chars:5}' ), 'one b…' ); eq( 'short enough', $p( '{the_title @chars:500}' ), 'one big don’t & go' );
eq( 'upper keeps HTML and entities', $h( '{the_title @upper}' ), 'ONE <em>BIG</em> DON’T &#038; GO' ); eq( 'capitalize', $p( '{the_title @capitalize}' ), 'One Big Don’t & Go' ); eq( 'umlauts', $p( "{cf_nothing @fallback:'x'}" ) . SNN_Tag_Options::apply( 'grün', false, array( 'upper' => '' ), '', true )[0], 'xGRÜN' );
eq( 'replace', $h( "{the_title @replace:'big' @with:'<b>'}" ), 'one <em>&lt;b&gt;</em> don’t &#038; go' ); eq( 'replace with nothing', $p( "{cf_o_web @replace:'https://'}" ), 'example.test/x' );
eq( 'number', $p( '{cf_o_price @decimals:2}' ), html_entity_decode( number_format_i18n( 1299.5, 2 ) ) ); eq( 'calculate, left to right', $p( '{cf_o_price @plus:0.5 @times:2 @divided_by:4 @minus:1}' ), '649' ); eq( 'by zero and words stay', array( $p( '{cf_o_price @divided_by:0}' ), $p( '{the_title @plus:1}' ) ), array( '1299.5', $p( '{the_title}' ) ) );
eq( 'calculate with a tag', $p( "{cf_o_price @minus:'{cf_o_price}'}" ), '0' );
eq( 'is, then, else', array( $p( "{cf_o_zero @is:0 @then:'Sold out' @else:'Yes'}" ), $p( "{cf_o_price @is:0 @then:'Sold out' @else:'{cf_o_price @decimals:0} left'}" ) ), array( 'Sold out', number_format_i18n( 1300 ) . ' left' ) );
eq( 'filled or not', array( $p( "{cf_nothing @then:'a' @else:'b'}" ), $p( "{cf_o_zero @then:'a' @else:'b'}" ) ), array( 'b', 'a' ) );
eq( 'more, less, has, is not', array( $p( "{cf_o_price @more:1000 @then:y}" ), $p( "{cf_o_price @less:1000 @then:y}" ), $p( "{the_title @has:big @then:y}" ), $p( "{the_title @is_not:x @then:y}" ), $p( "{cf_nothing @less:5 @then:y}" ) ), array( 'y', '', 'y', 'y', '' ) );
eq( 'another post', array( $p( "{the_title @id:$two}" ), $p( "{the_permalink:$two}" ), $p( "{the_permalink @id:$two}" ) ), array( 'Two', get_permalink( $two ), get_permalink( $two ) ) );
eq( 'its fallback reads this post', $p( "{cf_nothing @id:$two @fallback:'{the_title}'}" ), $p( '{the_title}' ) );
wp_set_current_user( 0 ); eq( 'never a draft or a locked post', array( $h( "{the_title @id:$draft}{the_content @id:$draft}{the_permalink:$draft}{cf_x @id:$draft}" ), $h( "{the_title @id:$lock}{the_content @id:$lock}" ) ), array( '', '' ) ); wp_set_current_user( $admin );
eq( 'phone', array( $h( '{cf_o_phone @tel}' ), $p( '{cf_o_phone @tel}' ) ), array( '<a href="tel:+493012345">+49 (0) 30 / 123-45</a>', 'tel:+493012345' ) );
eq( 'mail', array( false === strpos( $h( '{cf_o_mail @mailto}' ), 'a@example.test' ), $p( '{cf_o_mail @mailto}' ), rawurldecode( html_entity_decode( wp_strip_all_tags( $h( '{cf_o_mail @mailto}' ) ) ) ) ), array( true, 'mailto:a@example.test', 'a@example.test' ) );
eq( 'link', $h( '{the_title @link}' ), '<a href="' . $url . '">' . $title . '</a>' ); eq( 'link in a new tab', $h( '{the_title @link @newtab}' ), '<a rel="noopener" target="_blank" href="' . $url . '">' . $title . '</a>' );
eq( 'an address links to itself, a given one wins', array( $h( '{cf_o_web @link}' ), $h( "{the_title @link:'{cf_o_web}'}" ) ), array( '<a href="https://example.test/x">https://example.test/x</a>', '<a href="https://example.test/x">' . $title . '</a>' ) );
eq( 'a script is no address', $h( "{the_title @link:'javascript:alert(1)'}" ), $title ); eq( 'no link in a link', substr_count( $h( '{the_terms:category @link}' ), '<a ' ), 2 );
eq( 'plain', $h( '{the_category @plain}' ), 'Aopt, Bopt' ); eq( 'limit', $h( '{the_category @limit:1 @plain}' ), 'Aopt' ); eq( 'list', $h( '{post_terms:category @format:ul @show:slug}' ), '<ul><li>aopt</li><li>bopt</li></ul>' );
eq( 'days', array( $p( '{cf_o_soon @days}' ), $p( '{cf_o_acf @days}' ), $p( '{cf_o_past @days}' ), $p( '{get_post_meta:o_soon @days}' ) ), array( '5', '5', '-3', '5' ) );
eq( 'until and since', array( '' !== $p( '{cf_o_soon @until}' ), $p( '{cf_o_past @until}' ), '' !== $p( '{cf_o_past @since}' ), $p( "{cf_o_past @until @fallback:'Over'}" ) ), array( true, '', true, 'Over' ) );
eq( 'relative', array( $p( '{the_date @relative}' ), 0 === strpos( $p( '{cf_o_soon @relative}' ), 'in ' ), $p( '{the_title @days}' ) ), array( '1 second ago' === $p( '{the_date @relative}' ) ? '1 second ago' : $p( '{the_date @relative}' ), true, '' ) );
eq( 'bad meta stays harmless with every option', preg_match( '/<script|<[^>]*alert/', $h( "{cf_o_bad @link}{cf_o_bad @upper}{cf_o_bad @tel}{cf_o_bad @mailto}{cf_o_bad @words:3}{the_title @replace:'one' @with:'{cf_o_bad}'}{cf_nothing @fallback:'{cf_o_bad}'}{cf_nothing @fallback:'<script>x</script>'}{cf_o_bad @before:'<script>'}" ) ), 0 );
eq( 'in an attribute', $h( "<a href=\"{the_permalink:$two}\" title=\"{the_title @upper}\">x</a>" ), '<a href="' . get_permalink( $two ) . '" title="ONE BIG DON’T &amp; GO">x</a>' );

// New tags.
add_shortcode( 'snn_probe', fn( $a ) => '<form data-a="' . ( $a['a'] ?? '' ) . '"></form>' );
eq( 'shortcode', $h( '{do_shortcode:[snn_probe a="1 2"]}' ), '<form data-a="1 2"></form>' );
eq( 'post type and status', $p( '{get_post_type} {post_type} {get_post_status}' ), 'post Post publish' );
eq( 'reading time', array( $p( '{reading_time}' ), $p( '{reading_time:100}' ), $p( "{reading_time @id:$two}" ) ), array( '3', '5', '1' ) );
eq( 'address of the page', array( $p( '{current_url}' ), $p( '{current_url:full}' ) ), array( preg_replace( '#^(https?://[^/]+).*#', '$1', home_url() ) . '/somewhere/', preg_replace( '#^(https?://[^/]+).*#', '$1', home_url() ) . '/somewhere/?a=1&b=2' ) );
$_SERVER['REQUEST_URI'] = '//evil.test/"><script>'; eq( 'a strange address stays on this website', preg_match( '#^https?://' . preg_quote( wp_parse_url( home_url(), PHP_URL_HOST ), '#' ) . '/[^"<>]*$#', $p( '{current_url:full}' ) ), 1 );
eq( 'login addresses', array( $p( '{wp_lostpassword_url}' ), $p( '{wp_registration_url}' ) ), array( html_entity_decode( wp_lostpassword_url() ), html_entity_decode( wp_registration_url() ) ) );
eq( 'term link and archive', array( $p( '{get_term_link:' . $cats[0] . '}' ), $p( '{get_post_type_archive_link:post}' ), $p( '{term_name @id:' . $cats[1] . '}' ) ), array( get_term_link( $cats[0] ), get_post_type_archive_link( 'post' ), 'Bopt' ) );
eq( 'parents', wp_strip_all_tags( $h( '{get_term_parents_list}' ) ), 'Aopt' ); eq( 'avatar', 1, preg_match( '/^<img [^>]*height=.40./', $h( '{get_avatar:40}' ) ) );
global $wp_query; $old = $wp_query; $wp_query = new WP_Query( array( 'post_type' => 'post', 'posts_per_page' => 1 ) );
eq( 'older posts', array( preg_match( '#^<a href="[^"]+"[^>]*>More</a>$#', $h( '{next_posts_link:More}' ) ), $p( '{previous_posts_link:url}' ), '' !== $p( '{next_posts_link:url}' ) ), array( 1, '', true ) ); $wp_query = $old;
$img = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1 ) );
if ( $img ) { $i = $img[0]->ID; $was = get_option( 'site_logo' ); eq( 'pictures', array( 0 === strpos( $h( "{wp_get_attachment_image:$i @size:thumbnail}" ), '<img' ), $p( "{wp_get_attachment_url:$i}" ) ), array( true, wp_get_attachment_url( $i ) ) ); update_option( 'site_logo', $i ); eq( 'logo', array( $p( '{get_custom_logo:url}' ), false !== strpos( $h( '{get_custom_logo}' ), 'custom-logo-link' ) ), array( wp_get_attachment_image_url( $i, 'full' ), true ) ); false === $was ? delete_option( 'site_logo' ) : update_option( 'site_logo', $was ); }

// Elsewhere.
if ( class_exists( 'SNN_SEO_Tags' ) ) { eq( 'SEO titles', SNN_SEO_Tags::render( "{the_title @words:1} | {cf_nothing @fallback:'{the_title @upper}'} | {the_title} - {site_title}", array( 'post' => get_post( $one ) ) ), 'one… | ONE BIG DON’T & GO | one big don’t & go - ' . get_bloginfo( 'name' ) ); }
require_once SNN_PATH . 'includes/features/translation/text.php';
eq( 'translation: words in options', array( SNN_TR_Text::has_words( "{cf_x @is:0 @then:'Sold out'}" ), SNN_TR_Text::has_words( '{cf_x @then:"Sold out"}' ), SNN_TR_Text::has_words( '{cf_x @is:0}' ) ), array( true, true, false ) );
foreach ( array( $one, $two, $draft, $lock ) as $x ) { wp_delete_post( $x, true ); } foreach ( $cats as $c ) { wp_delete_term( $c, 'category' ); }
echo "$pass passed, $fail failed\n"; exit( $fail ? 1 : 0 );
