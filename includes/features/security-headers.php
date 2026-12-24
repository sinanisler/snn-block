<?php
/** Headers that tell the browser to be careful. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_headers', function ( $headers ) {
	if ( ! snn_security_on( 'security_headers' ) ) {
		return $headers;
	}
	// What the server or another plugin sets stays.
	return $headers + array(
		'X-Content-Type-Options' => 'nosniff',
		'X-Frame-Options'        => 'SAMEORIGIN',
		'Referrer-Policy'        => 'strict-origin-when-cross-origin',
		'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(self)',
	);
}, 20 );
