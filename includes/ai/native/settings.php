<?php
/**
 * All settings pages over MCP: snn/get-settings and snn/save-settings. The areas, their cleaning and their limits are in
 * includes/features/settings/. Keys and passwords never leave the server and are never taken from an assistant.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function snn_native_settings_area( $id ) {
	$a = SNN_Settings::get( (string) $id );
	if ( ! $a || ! $a['mcp'] ) {
		return new WP_Error( 'snn_settings', 'Unknown area, or its feature is switched off. Known: ' . implode( ', ', array_keys( array_filter( SNN_Settings::all(), fn( $x ) => $x['mcp'] ) ) ) . '.', array( 'status' => 404 ) );
	}
	return current_user_can( $a['cap'] ) ? $a : new WP_Error( 'snn_settings', 'You may not change these settings.', array( 'status' => 403 ) );
}

/** The switch "Settings" of the MCP page, also for the history tools that older groups share. */
function snn_native_settings_allowed( $kind ) {
	return ! ( function_exists( 'snn_mcp_is_request' ) && snn_mcp_is_request() ) || snn_mcp_group_allows( 'settings', $kind );
}

function snn_native_settings_page( array $a ) {
	return admin_url( 'admin.php?page=' . ( (array) $a['page'] )[0] );
}

function snn_native_get_settings( array $input ) {
	if ( empty( $input['area'] ) ) {
		$out = array();
		foreach ( SNN_Settings::all() as $id => $a ) {
			if ( $a['mcp'] && current_user_can( $a['cap'] ) ) {
				$out[] = array( 'area' => $id, 'label' => $a['label'], 'about' => $a['about'], 'page' => snn_native_settings_page( $a ) );
			}
		}
		return array( 'areas' => $out, 'how' => 'Read an area with area, change it with snn/save-settings. Post types, taxonomies and fields: snn/get-content-types, snn/get-fields. Colors and fonts of the website: snn/get-global-styles.' );
	}
	$a = snn_native_settings_area( $input['area'] );
	if ( is_wp_error( $a ) ) {
		return $a;
	}
	$s    = SNN_Settings::load( $input['area'] );
	$more = array();
	$find = mb_strtolower( trim( (string) ( $input['find'] ?? '' ) ) );
	foreach ( array_keys( $a['records'] ) as $part ) {
		$rows = (array) $s[ $part ];
		if ( '' !== $find ) {
			$rows = array_filter( $rows, fn( $r, $k ) => str_contains( mb_strtolower( $k . ' ' . wp_json_encode( $r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ), $find ), ARRAY_FILTER_USE_BOTH );
		}
		if ( count( $rows ) > 200 ) {
			$more[] = $part . ': the first 200 of ' . count( $rows ) . '. Use find.';
		}
		$s[ $part ] = (object) array_slice( $rows, 0, 200, true );
	}
	return array( 'area' => $input['area'], 'settings' => (object) $s, 'about' => $a['about'], 'keys_saved' => (object) ( $a['keys'] ? call_user_func( $a['keys'] ) : array() ), 'only_by_a_person' => array_values( array_unique( array_filter( $a['locked'] ) ) ), 'page' => snn_native_settings_page( $a ), 'note' => implode( ' ', $more ) );
}

/** Every path a change names, objects included. */
function snn_native_settings_paths( $patch, $path = '' ) {
	$out = '' === $path ? array() : array( $path );
	foreach ( is_array( $patch ) ? $patch : array() as $k => $v ) {
		$out = array_merge( $out, snn_native_settings_paths( $v, '' === $path ? (string) $k : $path . '.' . $k ) );
	}
	return $out;
}

function snn_native_save_settings( array $input ) {
	$id = (string) ( $input['area'] ?? '' );
	$a  = snn_native_settings_area( $id );
	if ( is_wp_error( $a ) ) {
		return $a;
	}
	$fail  = fn( $text, $status = 400 ) => new WP_Error( 'snn_settings', $text . ' Nothing was saved.', array( 'status' => $status ) );
	$patch = json_decode( (string) wp_json_encode( $input['settings'] ?? null ), true );
	if ( ! is_array( $patch ) || ! $patch ) {
		return $fail( 'settings is missing: an object with the settings to change.' );
	}
	$paths = snn_native_settings_paths( $patch );
	foreach ( $a['locked'] as $pattern => $why ) {
		$hit = preg_grep( $pattern, $paths );
		if ( $hit ) {
			return $fail( reset( $hit ) . ': ' . $why . ' ' . snn_native_settings_page( $a ), 403 );
		}
	}
	$now  = SNN_Settings::load( $id );
	$want = SNN_Settings::merge( $now, $patch );
	$plan = SNN_Settings::plan( $id, $want );
	if ( is_wp_error( $plan ) ) {
		return $fail( $plan->get_error_message() );
	}
	// Nothing is dropped or bent without a word. Keys of rows may be written another way (/Old becomes /old).
	$sent = $patch;
	foreach ( array_keys( $a['records'] ) as $part ) {
		if ( 'rules' === $part ) {
			unset( $sent[ $part ] ); // Checked row by row in its cleaning.
		}
	}
	$wrong = array();
	foreach ( SNN_Settings::lost( $sent, $plan['to'], $a['loose'] ) as $path => $became ) {
		$why = 'is not possible; allowed would be ' . wp_json_encode( $became, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( null === $became ) {
			$why = preg_match( '~(key|pass|secret|token)~i', $path ) ? 'keys and passwords are entered by a person: ' . snn_native_settings_page( $a ) : 'there is no such setting';
		}
		foreach ( $a['notes'] as $pattern => $note ) {
			$why = preg_match( $pattern, $path ) ? $note : $why;
		}
		$wrong[] = $path . ': ' . mb_substr( $why, 0, 400 );
	}
	if ( $wrong ) {
		return $fail( implode( '. ', array_slice( $wrong, 0, 20 ) ) . '.' );
	}
	$say = array_map( fn( $c ) => SNN_Settings::text( $c, $id ), $plan['changes'] );
	if ( ! empty( $input['dry_run'] ) || ! $plan['changes'] ) {
		return array( 'area' => $id, 'saved' => false, 'changes' => $say, 'warnings' => $plan['warnings'], 'note' => $plan['changes'] ? '' : 'It is like this already.' );
	}
	if ( $plan['warnings'] && empty( $input['accept_warnings'] ) ) {
		return $fail( implode( ' ', $plan['warnings'] ) . ' Ask the user, then send accept_warnings: true.', 409 );
	}
	$done = SNN_Settings::store( $id, $plan['to'] );
	if ( is_wp_error( $done ) ) {
		SNN_Settings_History::record( $id );
		return $fail( $done->get_error_message() );
	}
	$undo = SNN_Settings_History::record( $id );
	return array( 'area' => $id, 'saved' => true, 'changes' => $say, 'warnings' => $plan['warnings'], 'undo_version' => $undo );
}
