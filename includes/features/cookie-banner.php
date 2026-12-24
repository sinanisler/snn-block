<?php
/**
 * The cookie banner. Loads its parts from cookie/. Docs: docs/cookies.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option with all settings. SNN Translate translates its texts by this name. */
define( 'SNN_OPTIONS', 'snn_cookie_settings_options' );

foreach ( array( 'settings', 'services', 'covers', 'scan', 'count', 'look', 'front', 'admin' ) as $snn_part ) {
	require_once __DIR__ . '/cookie/' . $snn_part . '.php';
}
unset( $snn_part );

function snn_is_cookie_banner_enabled() {
	$saved = get_option( SNN_OPTIONS );
	return is_array( $saved ) && ( ( $saved['v'] ?? 0 ) >= SNN_Cookie_Settings::V ? ! empty( $saved['on'] ) : 'yes' === ( $saved['snn_cookie_settings_enable_cookie_banner'] ?? '' ) );
}
