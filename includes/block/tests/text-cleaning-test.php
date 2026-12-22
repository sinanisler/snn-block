<?php
/**
 * Text and URL cleaning: run with SNN_WP_LOAD set, php includes/block/tests/text-cleaning-test.php. Writes nothing.
 * Percent-encoded addresses keep their characters, long multibyte texts are cut between characters, and a button's
 * accessible label reads dynamic tags with and without a link.
 */
require getenv( 'SNN_WP_LOAD' );
$pass = 0;
$fail = 0;
$ok   = function ( $t, $v ) use ( &$pass, &$fail ) {
	$v ? $pass++ : $fail++;
	echo ( $v ? 'PASS ' : 'FAIL ' ) . $t . "\n";
};
$url   = 'https://example.com/%C3%BCber-uns/?q=a%20b';
$image = SNN_Blocks::clean( array( 'linkUrl' => $url, 'imageCustomUrl' => 'https://example.com/my%20photo.jpg', 'altText' => '100%ab' ), 'snn/image' );
$ok( 'image link URL keeps its encoded characters', $url === $image['linkUrl'] );
$ok( 'image custom URL keeps %20', 'https://example.com/my%20photo.jpg' === $image['imageCustomUrl'] );
$ok( 'image alt text keeps a percent sign', '100%ab' === $image['altText'] );

$thai = str_repeat( 'ภาษาไทย ', 60 ); // 480 characters, more than the 300 limit.
$btn  = SNN_Blocks::clean( array( 'linkAriaLabel' => $thai, 'customAttributes' => array( array( 'name' => 'title', 'value' => $thai ) ) ), 'snn/button' );
$ok( 'aria label: 300 characters, valid UTF-8', 300 === mb_strlen( $btn['linkAriaLabel'] ) && mb_check_encoding( $btn['linkAriaLabel'], 'UTF-8' ) );
$ok( 'custom attribute: 300 characters, valid UTF-8', 300 === mb_strlen( $btn['customAttributes'][0]['value'] ) && mb_check_encoding( $btn['customAttributes'][0]['value'], 'UTF-8' ) );

$clean = SNN_Block::plain_text( "  a < b <script>x()</script><b>bold</b>\nnext  " );
$ok( 'plain_text drops tags and script, joins lines', false === strpos( $clean, '<script' ) && false === strpos( $clean, '<b>' ) && false === strpos( $clean, 'x()' ) && false === strpos( $clean, "\n" ) );
$ok( 'plain_text: not a scalar gives an empty string', '' === SNN_Block::plain_text( array( 'a' ) ) );

$name = esc_attr( get_bloginfo( 'name' ) );
$html = do_blocks( '<!-- wp:snn/button {"text":"a","linkAriaLabel":"{site_title}"} /-->' );
$ok( 'button without a link: the aria label reads dynamic tags', false !== strpos( $html, 'aria-label="' . $name . '"' ) );
$html = do_blocks( '<!-- wp:snn/button {"text":"a","linkUrl":"/x/","linkAriaLabel":"{site_title}"} /-->' );
$ok( 'button with a link: the aria label reads dynamic tags', false !== strpos( $html, 'aria-label="' . $name . '"' ) );
echo "\n$pass passed, $fail failed\n";
