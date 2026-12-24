<?php
/** An update of WordPress brings no new default theme. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	if ( snn_security_on( 'disable_bundled_theme_install' ) && ! defined( 'CORE_UPGRADE_SKIP_NEW_BUNDLED' ) ) {
		define( 'CORE_UPGRADE_SKIP_NEW_BUNDLED', true );
	}
} );
