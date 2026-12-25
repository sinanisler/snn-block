<?php
/**
 * Post types, taxonomies and the settings history over MCP. The same class as the settings page saves and checks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function snn_native_get_content_types() {
	$posts  = SNN_Content_Model::counts( 'types' );
	$terms  = SNN_Content_Model::counts( 'taxes' );
	$own    = array_column( SNN_Content_Model::types(), 'slug' );
	$mine   = array_column( SNN_Content_Model::taxes(), 'slug' );
	$others = array();
	foreach ( array_diff( array_keys( get_post_types( array( 'public' => true ) ) ), $own ) as $name ) {
		$others[] = array( 'slug' => $name, 'plural' => get_post_type_object( $name )->labels->name, 'posts' => $posts[ $name ] ?? 0, 'taxonomies' => array_values( get_object_taxonomies( $name ) ) );
	}
	$presets = array();
	foreach ( SNN_Content_Model::presets() as $name => $p ) {
		$presets[ $name ] = array( 'post_type' => $p['type']['slug'], 'taxonomy' => $p['tax']['slug'] ?? '', 'fields' => array_column( $p['fields'], 'name' ) );
	}
	return array(
		'post_types'       => array_map( fn( $t ) => $t + array( 'posts' => $posts[ $t['slug'] ] ?? 0 ), SNN_Content_Model::types() ),
		'taxonomies'       => array_map( fn( $t ) => $t + array( 'terms' => $terms[ $t['slug'] ] ?? 0 ), SNN_Content_Model::taxes() ),
		'other_post_types' => $others,
		'other_taxonomies' => array_values( array_diff( array_keys( get_taxonomies( array( 'public' => true ) ) ), $mine ) ),
		'supports'         => SNN_Content_Model::SUPPORTS,
		'post_type_args'   => array_keys( SNN_Content_Model::TYPE_ARGS ),
		'taxonomy_args'    => array_keys( SNN_Content_Model::TAX_ARGS ),
		'presets'          => $presets,
		'how'              => 'snn/save-post-type and snn/save-taxonomy make and change them, snn/save-field-group gives them fields. Own templates: single-{slug} and archive-{slug} with snn/open-template. Nothing is deleted here: active: false switches one off and keeps its posts.',
	);
}

/** The keys of $in that nobody knows. */
function snn_native_model_unknown( array $in, array $known, array $args ) {
	$bad = array_diff( array_keys( $in ), $known );
	foreach ( array_diff( array_keys( (array) ( $in['args'] ?? array() ) ), $args ) as $key ) {
		$bad[] = 'args.' . $key;
	}
	return $bad ? new WP_Error( 'snn_content_model', 'Unknown: ' . implode( ', ', $bad ) . '. Known: ' . implode( ', ', $known ) . '; args: ' . implode( ', ', $args ) . '. Nothing was saved.', array( 'status' => 400 ) ) : null;
}

function snn_native_model_save( $kind, array $in, array $more ) {
	$rows = array( 'types' => SNN_Content_Model::types(), 'taxes' => SNN_Content_Model::taxes() );
	$slug = SNN_Content_Model::slug( $in['slug'] ?? '' );
	$at   = '' === $slug ? false : array_search( $slug, array_column( $rows[ $kind ], 'slug' ), true );
	$new  = false === $at;
	if ( $new && ! empty( $in['new_slug'] ) ) {
		return new WP_Error( 'snn_content_model', 'There is nothing with the slug “' . $slug . '” to rename.', array( 'status' => 404 ) );
	}
	if ( ! $new ) {
		$old        = $rows[ $kind ][ $at ];
		$in['args'] = (array) ( $in['args'] ?? array() ) + $old['args'];
		$in['was']  = $slug;
		if ( ! empty( $in['new_slug'] ) ) {
			$in['slug'] = $in['new_slug'];
		}
		$in += $old;
	} else {
		$in['singular'] = $in['singular'] ?? '';
		$in['slug']     = '' !== $slug ? $in['slug'] : ( $in['singular'] ?: ( $in['plural'] ?? '' ) );
		$in['rewrite']  = $in['rewrite'] ?? ( 'types' === $kind ? ( $in['plural'] ?? '' ) : $in['slug'] );
		$at             = count( $rows[ $kind ] );
	}
	$rows[ $kind ][ $at ] = $in;
	if ( isset( $more['tax'] ) ) {
		$rows['taxes'][] = $more['tax'];
	}
	$done = SNN_Content_Model::save( $rows['types'], $rows['taxes'], $more );
	if ( is_wp_error( $done ) ) {
		$list = $done->get_error_data()['problems'] ?? array();
		return new WP_Error( 'snn_content_model', implode( ' ', array_unique( $list ? $list : array( $done->get_error_message() ) ) ) . ' Nothing was saved.', array( 'status' => 400 ) );
	}
	if ( ! empty( $more['dry_run'] ) ) {
		return array( 'ok' => true, 'saved' => false );
	}
	$undo = SNN_Settings_History::record( 'content' );
	$now  = 'types' === $kind ? SNN_Content_Model::types() : SNN_Content_Model::taxes();
	return array( 'created' => $new, 'types' === $kind ? 'post_type' : 'taxonomy' => $now[ $at ], 'undo_version' => $undo );
}

function snn_native_save_post_type( array $input ) {
	$in  = is_array( $input['post_type'] ?? null ) ? $input['post_type'] : array();
	$bad = snn_native_model_unknown( $in, array( 'slug', 'new_slug', 'plural', 'singular', 'icon', 'rewrite', 'active', 'supports', 'args' ), array_keys( SNN_Content_Model::TYPE_ARGS ) );
	if ( $bad ) {
		return $bad;
	}
	$wrong = array_diff( (array) ( $in['supports'] ?? array() ), SNN_Content_Model::SUPPORTS );
	if ( $wrong ) {
		return new WP_Error( 'snn_content_model', 'Unknown supports: ' . implode( ', ', $wrong ) . '. Known: ' . implode( ', ', SNN_Content_Model::SUPPORTS ) . '. Nothing was saved.', array( 'status' => 400 ) );
	}
	$more = array( 'dry_run' => ! empty( $input['dry_run'] ) );
	if ( ! empty( $input['preset'] ) ) {
		$p = SNN_Content_Model::presets()[ $input['preset'] ] ?? null;
		if ( ! $p ) {
			return new WP_Error( 'snn_content_model', 'Unknown preset. Known: ' . implode( ', ', array_keys( SNN_Content_Model::presets() ) ) . '.', array( 'status' => 400 ) );
		}
		$in   += $p['type'];
		$slug  = SNN_Content_Model::slug( $in['slug'] );
		if ( in_array( $slug, array_column( SNN_Content_Model::types(), 'slug' ), true ) ) {
			return new WP_Error( 'snn_content_model', 'A preset is only for a new post type, and “' . $slug . '” exists. Nothing was saved.', array( 'status' => 409 ) );
		}
		$more['presets'] = array( $slug => array( 'preset' => $input['preset'] ) );
		if ( isset( $p['tax'] ) && ! taxonomy_exists( $p['tax']['slug'] ) ) {
			$more['tax'] = array( 'post_types' => array( $slug ), 'rewrite' => $p['tax']['singular'] ) + $p['tax'];
		}
	}
	return snn_native_model_save( 'types', $in, $more );
}

function snn_native_save_taxonomy( array $input ) {
	$in  = is_array( $input['taxonomy'] ?? null ) ? $input['taxonomy'] : array();
	$bad = snn_native_model_unknown( $in, array( 'slug', 'new_slug', 'plural', 'singular', 'rewrite', 'active', 'post_types', 'terms', 'args' ), array_keys( SNN_Content_Model::TAX_ARGS ) );
	return $bad ? $bad : snn_native_model_save( 'taxes', $in, array( 'dry_run' => ! empty( $input['dry_run'] ) ) );
}

/** The area a history tool is asked for, or an error. */
function snn_native_history_area( array $input, $kind ) {
	$area = (string) ( $input['area'] ?? 'content' );
	if ( ! SNN_Settings_History::has( $area ) ) {
		return new WP_Error( 'snn_history', 'Unknown area. Known: content, ' . implode( ', ', array_keys( array_filter( SNN_Settings::all(), fn( $a ) => $a['history'] ) ) ) . '.', array( 'status' => 404 ) );
	}
	return 'content' === $area || snn_native_settings_allowed( $kind ) ? $area : new WP_Error( 'snn_history', 'This is switched off on the MCP page of the website, group Settings.', array( 'status' => 403 ) );
}

function snn_native_settings_history( array $input ) {
	$area = snn_native_history_area( $input, 'read' );
	if ( is_wp_error( $area ) ) {
		return $area;
	}
	$say   = fn( $list ) => SNN_Settings_History::say( $area, $list );
	$parts = (array) ( $input['parts'] ?? array() );
	if ( ! empty( $input['version'] ) ) {
		$plan = SNN_Settings_History::preview( $area, (int) $input['version'], $parts );
		return is_wp_error( $plan ) ? $plan : array( 'area' => $area, 'version' => (int) $input['version'], 'restore_would_change' => $say( $plan['changes'] ), 'warnings' => $plan['warnings'] );
	}
	return array( 'area' => $area, 'versions' => array_map( fn( $v ) => array( 'changes' => $say( $v['changes'] ) ) + $v, SNN_Settings_History::versions( $area, max( 1, min( 100, (int) ( $input['limit'] ?? 20 ) ) ) ) ) );
}

function snn_native_restore_settings( array $input ) {
	$area = snn_native_history_area( $input, 'write' );
	if ( is_wp_error( $area ) ) {
		return $area;
	}
	$look = snn_native_settings_history( array( 'version' => (int) ( $input['version'] ?? 0 ) ?: -1 ) + $input );
	if ( is_wp_error( $look ) || ! empty( $input['dry_run'] ) ) {
		return is_wp_error( $look ) ? $look : $look + array( 'saved' => false );
	}
	if ( $look['warnings'] && empty( $input['accept_warnings'] ) ) {
		return new WP_Error( 'snn_history', implode( ' ', $look['warnings'] ) . ' Nothing was changed. Ask the user, then send accept_warnings: true.', array( 'status' => 409 ) );
	}
	$undo = SNN_Settings_History::restore( $area, (int) $input['version'], (array) ( $input['parts'] ?? array() ) );
	return is_wp_error( $undo ) ? $undo : array( 'area' => $area, 'restored' => (int) $input['version'], 'changed' => $look['restore_would_change'], 'undo_version' => $undo );
}
