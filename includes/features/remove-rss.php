<?php
/** No feed links in the head of the pages. The feeds themselves stay. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	if ( snn_security_on( 'remove_rss' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'wlwmanifest_link' );
	}
} );
