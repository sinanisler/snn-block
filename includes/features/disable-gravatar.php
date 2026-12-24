<?php
/** No profile pictures from Gravatar: it would get the mail address (as a hash) and the visitor's IP address. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	if ( snn_security_on( 'disable_gravatar' ) ) {
		add_filter( 'get_avatar', '__return_empty_string' );
	}
} );
