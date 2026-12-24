<?php
/**
 * The WordPress version is never written into pages and feeds. It was already so with the old switch on or off; the
 * switch had no effect and is gone (settings audit, 23 Dec 2026).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'the_generator', '__return_empty_string' );
