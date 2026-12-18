<?php
/**
 * Autoloader for the bundled svg-sanitizer (enshrined/svg-sanitizer 1.1.1, GPL-2.0, see LICENSE).
 * Used by includes/features/media-settings.php to clean SVG uploads.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
spl_autoload_register( function ( $class ) {
	$prefix = 'enshrined\\svgSanitize\\';
	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}
	$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
	if ( is_file( $file ) ) {
		require $file;
	}
} );
