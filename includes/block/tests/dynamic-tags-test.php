<?php
/**
 * Test: a tag prints what its WordPress function prints, and what WordPress does not check stays harmless.
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/dynamic-tags-test.php . What it makes is removed at the end.
 */
$_SERVER += array( 'HTTP_HOST' => 'blocks.local', 'SERVER_NAME' => 'blocks.local', 'REQUEST_URI' => '/' );
require getenv( 'SNN_WP_LOAD' );
$pass = 0; $fail = 0;
function ok( $t, $v, $x = '' ) { global $pass, $fail; $v ? ++$pass : ++$fail; if ( ! $v ) { echo "FAIL $t [" . ( is_scalar( $x ) ? $x : wp_json_encode( $x ) ) . "]\n"; } }
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] );
$make = fn( $a ) => wp_insert_post( wp_slash( $a + array( 'post_type' => 'post', 'post_status' => 'publish' ) ) );
$body = '<!-- wp:html --><style>.x{color:red}</style><iframe src="https://example.test/v"></iframe><svg viewBox="0 0 1 1"><path d="M0 0"/></svg><script>var a=1</script><form action="/x"><input name="a"></form><!-- /wp:html -->';
$pid = $make( array( 'post_title' => 'A <em>real</em> "title" & more', 'post_content' => $body, 'post_excerpt' => 'An <strong>excerpt</strong>' ) );
$lock = $make( array( 'post_title' => 'Locked', 'post_content' => 'secret text', 'post_password' => 'pw' ) );
$ctx = fn( $post ) => array( 'post_id' => $post, 'term' => null, 'index' => null, 'count' => null );
$html = fn( $t, $post = 0 ) => SNN_Dynamic_Data::html( $t, $ctx( $post ? $post : $pid ) );
$plain = fn( $t ) => SNN_Dynamic_Data::render( $t, $ctx( $pid ), 'plain' );
$as = fn( $post, $fn ) => SNN_Dynamic_Data::with_post( get_post( $post ), $fn );

// As WordPress prints it.
$x = $html( '{the_content}' ); foreach ( array( '<style>', '<iframe', '<svg', '<script>', '<form', '<input' ) as $tag ) { ok( "the content keeps $tag", false !== strpos( $x, $tag ), $x ); }
ok( 'the content is the_content()', $x === $as( $pid, function () { ob_start(); the_content(); return ob_get_clean(); } ) );
ok( 'the old name still works', $x === $html( '{post_content}' ) );
ok( 'locked: the password form, not the text', false !== strpos( $html( '{the_content}', $lock ), 'post-password-form' ) && false === strpos( $html( '{the_content}', $lock ), 'secret' ) );
ok( 'the title', get_the_title( $pid ) === $html( '{the_title}' ), $html( '{the_title}' ) );
ok( 'the excerpt', $html( '{the_excerpt}' ) === get_the_excerpt( $pid ), $html( '{the_excerpt}' ) );
ok( 'bloginfo', $html( '{bloginfo:rss2_url}' ) === esc_html( get_bloginfo( 'rss2_url', 'display' ) ) );
ok( 'fallback only when nothing is there', $html( "{the_content @fallback:'none'}" ) === $x && 'none' === $html( "{get_post_meta:nothing @fallback:'none'}" ) );
ok( 'plain text has no HTML and no entities', false === strpos( $plain( '{the_title}' ), '<' ) && false === strpos( $plain( '{the_title}' ), '&amp;' ) && false === strpos( $plain( '{the_title}' ), '&#' ), $plain( '{the_title}' ) );
$block = fn( $tag, $t ) => $as( $pid, fn() => do_blocks( '<!-- wp:snn/text ' . wp_json_encode( array( 'tagName' => $tag, 'content' => $t ) ) . ' /-->' ) );
ok( 'a paragraph with the content is a div', 1 === preg_match( '/<div[^>]*wp-block-snn-text/', $block( 'p', '{the_content}' ) ) && 1 === preg_match( '/<p[^>]*wp-block-snn-text/', $block( 'p', '{the_title}' ) ) );
ok( 'and the block keeps the iframe', false !== strpos( $block( 'p', '{the_content}' ), '<iframe' ) );

// What WordPress does not check.
update_post_meta( $pid, 'snn_t', '<b>12</b><script>alert(1)</script><img src=x onerror=alert(1)>' ); $x = $html( '{get_post_meta:snn_t}' );
ok( 'meta: formats stay, scripts do not', false !== strpos( $x, '<b>12</b>' ) && false === stripos( $x, '<script' ) && false === strpos( $x, 'onerror' ), $x );
update_post_meta( $pid, 'snn_t', 'javascript:alert(1)' ); $x = $html( '<a href="{get_post_meta:snn_t}">x</a>' ); ok( 'meta in a link', false === strpos( $x, 'javascript:' ), $x );
update_post_meta( $pid, 'snn_t', '" onmouseover="alert(1)' ); $x = $html( '<a href="/" title="{get_post_meta:snn_t}">x</a>' ); ok( 'meta in an attribute stays inside it', false === strpos( $x, '" onmouseover="' ), $x );
$x = $html( '<a href="{the_permalink}" title="{the_title}">x</a>' ); ok( 'tags in attributes: address and plain title', false !== strpos( $x, 'href="' . esc_url( get_permalink( $pid ) ) . '"' ) && false === strpos( $x, '<em>' ), $x );
$bad = $make( array( 'post_title' => 'x" onmouseover="alert(1)" y' ) ); foreach ( array( '<a title="{the_title}">x</a>', '<a title="{the_title}', '<a title="{the_title} <b>x</b>' ) as $t ) { $x = $html( $t, $bad ); ok( "a title with quotes: $t", ! preg_match( '/<[^<>]*\sonmouseover="/', html_entity_decode( $x, ENT_NOQUOTES ) ) || false === strpos( $x, '" onmouseover="alert(1)"' ), $x ); }
$_GET['q'] = '<script>alert(1)</script>"x'; $x = $html( '{url_parameter:q}' ); ok( 'the address of the page', false === strpos( $x, '<' ), $x );
$x = $html( 'a<script>alert(1)</script> {the_id}' ); ok( 'typed scripts are removed', false === strpos( $x, '<script' ), $x );
$x = $html( "{the_id @before:'<img src=x onerror=alert(1)>'}" ); ok( 'typed @before', false === strpos( $x, '<img src=x onerror' ), $x );
ok( 'private meta, keys and the admin address stay closed', '' === $html( '{get_post_meta:_edit_lock}{get_option:auth_key}{get_option:admin_email}{bloginfo:admin_email}{the_author_meta:session_tokens}' ) );
foreach ( array( $pid, $lock, $bad ) as $p ) { wp_delete_post( $p, true ); }
echo "$pass passed, $fail failed\n"; exit( $fail ? 1 : 0 );
