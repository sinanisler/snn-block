<?php
/**
 * Image alt text (blocks/image/block.php alt()): run with SNN_WP_LOAD set, php includes/block/tests/image-alt-test.php.
 * Sets the alt text of one library picture for the test and puts the old one back.
 */
require getenv( 'SNN_WP_LOAD' );
$pass = 0;
$fail = 0;
$ok   = function ( $t, $v ) use ( &$pass, &$fail ) {
	$v ? $pass++ : $fail++;
	echo ( $v ? 'PASS ' : 'FAIL ' ) . $t . "\n";
};
$ids = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) );
$id  = (int) ( $ids[0] ?? 0 );
$old = $id ? get_post_meta( $id, '_wp_attachment_image_alt', true ) : '';
$r   = function ( $a ) {
	return SNN_Image_Block::render( SNN_Image_Block::clean( $a ), array() );
};
$url = 'https://example.com/a.jpg';

if ( $id ) {
	update_post_meta( $id, '_wp_attachment_image_alt', 'Library alt' );
	$ok( 'library picture: the library alt text', false !== strpos( $r( array( 'imageId' => $id ) ), 'alt="Library alt"' ) );
	$ok( 'library picture: own alt text wins', false !== strpos( $r( array( 'imageId' => $id, 'altText' => 'Mine' ) ), 'alt="Mine"' ) );
	$ok( 'library picture: decorative gives alt=""', false !== strpos( $r( array( 'imageId' => $id, 'altText' => 'Mine', 'altDecorative' => true ) ), 'alt=""' ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $old );
}
$ok( 'URL picture: own alt text', false !== strpos( $r( array( 'imageCustomUrl' => $url, 'altText' => 'Url alt' ) ), 'alt="Url alt"' ) );
$ok( 'URL picture: a dynamic tag in the alt text', false !== strpos( $r( array( 'imageCustomUrl' => $url, 'altText' => '{site_title}' ) ), 'alt="' . esc_attr( get_bloginfo( 'name' ) ) . '"' ) );
$ok( 'URL picture: alt kept from an import', false !== strpos( $r( array( 'imageCustomUrl' => $url, 'imageAlt' => 'Imported' ) ), 'alt="Imported"' ) );
$ok( 'URL picture: no alt text gives alt=""', false !== strpos( $r( array( 'imageCustomUrl' => $url ) ), 'alt=""' ) );
$ok( 'alt text is escaped', false === strpos( $r( array( 'imageCustomUrl' => $url, 'altText' => '"><script>x</script>' ) ), '<script>' ) );
$ok( 'clean(): decorative is a boolean', true === SNN_Image_Block::clean( array( 'altDecorative' => '1' ) )['altDecorative'] );
echo "\n$pass passed, $fail failed\n";
