<?php
/** Closes XML-RPC, an old way in that robots use to try passwords. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'xmlrpc_enabled', fn( $on ) => snn_security_on( 'disable_xmlrpc' ) ? false : $on );
// Pingbacks do not ask xmlrpc_enabled: robots use them to send requests to others.
add_filter( 'xmlrpc_methods', fn( $methods ) => snn_security_on( 'disable_xmlrpc' ) ? array() : $methods );
add_filter( 'wp_headers', function ( $headers ) {
	if ( snn_security_on( 'disable_xmlrpc' ) ) {
		unset( $headers['X-Pingback'] );
	}
	return $headers;
} );
