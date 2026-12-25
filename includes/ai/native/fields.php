<?php
/**
 * Custom fields over MCP: the groups (SNN Settings → Custom Fields) and their values. Values are checked by their type;
 * one wrong value and nothing is saved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What each type takes as a value, for the AI. */
function snn_native_field_types() {
	return array(
		'text' => 'one line', 'textarea' => 'several lines', 'rich' => 'HTML: p, strong, em, a, ul, ol', 'number' => '18.50 (setting unit)', 'email' => 'address',
		'choice' => 'one of choices (setting choices: one per line, "value : label" or just the label; look: buttons)', 'choices' => 'a list of them', 'toggle' => 'true or false',
		'date' => '2027-02-20 (setting format: PHP date format for showing)', 'time' => '18:30', 'datetime' => '2027-02-20 18:30',
		'image' => 'media id', 'gallery' => 'list of media ids', 'file' => 'media id', 'link' => '{url, text, tab}', 'related' => 'list of post ids (setting target: the post type)', 'map' => '{address, lat, lng}',
		'rows' => 'list of objects by the names in fields (setting fields: the fields of one row; not rows, note, gallery or map)', 'note' => 'no value: a heading with help as text', 'color' => '#3858e9',
	);
}

function snn_native_get_fields() {
	return array(
		'groups' => SNN_Fields::groups(),
		'types'  => snn_native_field_types(),
		'show'   => array(
			'post'         => '{cf_name}; a date in another form {cf_start:d.m.Y}; {cf_photo:alt}, {cf_photo:large}, {cf_site:text}, {cf_price:unit}, {cf_place:address}',
			'options page' => '{option:name}', 'taxonomy' => '{term_meta:name}', 'author' => '{author_meta:name}',
			'loop'         => 'rows, gallery and related posts: query {"source": "field", "field": "post:program"} on a section, container or div (option:, term:, author: for other places; back:speakers lists the posts that chose this one). Inside rows {row:name}, inside a gallery {row:url} and {row:alt}, inside related posts the tags of a post.',
			'sort'         => 'a query of posts: {"orderBy": "field", "orderField": "start", "order": "ASC"}; upcoming only: metaQuery [{"key": "start", "compare": ">=", "value": "{current_wp_date:Y-m-d}", "type": "DATE"}]',
		),
		'post_types' => array_column( SNN_Query_Loop::post_type_options(), 'value' ),
		'taxonomies' => array_column( SNN_Query_Loop::taxonomy_options(), 'value' ),
	);
}

function snn_native_save_field_group( array $input ) {
	$in     = is_array( $input['group'] ?? null ) ? $input['group'] : array();
	$groups = SNN_Fields::groups();
	$id     = sanitize_key( $in['id'] ?? '' );
	$at     = '' !== $id ? array_search( $id, array_column( $groups, 'id' ), true ) : false;
	if ( ! empty( $input['delete'] ) ) {
		if ( false === $at ) {
			return new WP_Error( 'snn_fields', 'There is no group with this id.', array( 'status' => 404 ) );
		}
		array_splice( $groups, $at, 1 );
		$done = SNN_Fields::save_groups( $groups );
		return is_wp_error( $done ) ? $done : array( 'deleted' => $id, 'note' => 'The values stay in the database.', 'undo_version' => SNN_Settings_History::record( 'content' ) );
	}
	// Nothing is dropped without a word: an unknown type or place is a mistake.
	$types = array_keys( snn_native_field_types() );
	$wrong = array();
	$check = function ( $fields, $in_row ) use ( &$check, &$wrong, $types ) {
		foreach ( (array) $fields as $f ) {
			$name = is_array( $f ) ? ( $f['name'] ?? $f['label'] ?? '?' ) : '?';
			if ( ! is_array( $f ) || ! in_array( $f['type'] ?? '', $types, true ) ) {
				$wrong[] = $name . ': type is one of ' . implode( ', ', $types );
			} elseif ( $in_row && in_array( $f['type'], SNN_Fields::TOP_ONLY, true ) ) {
				$wrong[] = $name . ': ' . $f['type'] . ' cannot be inside rows';
			} elseif ( 'related' === $f['type'] && ! post_type_exists( $f['target'] ?? '' ) ) {
				$wrong[] = $name . ': target is a post type of this site';
			} elseif ( in_array( $f['type'], array( 'choice', 'choices' ), true ) && empty( $f['choices'] ) ) {
				$wrong[] = $name . ': choices is missing, one per line';
			} elseif ( 'rows' === $f['type'] ) {
				if ( empty( $f['fields'] ) ) {
					$wrong[] = $name . ': fields is missing, the fields of one row';
				}
				$check( $f['fields'] ?? array(), true );
			}
		}
	};
	$check( $in['fields'] ?? array(), false );
	foreach ( (array) ( $in['places']['types'] ?? array() ) as $t ) {
		if ( ! post_type_exists( (string) $t ) ) {
			$wrong[] = 'places.types: there is no post type ' . $t;
		}
	}
	foreach ( (array) ( $in['places']['taxes'] ?? array() ) as $t ) {
		if ( ! taxonomy_exists( (string) $t ) ) {
			$wrong[] = 'places.taxes: there is no taxonomy ' . $t;
		}
	}
	if ( $wrong ) {
		return new WP_Error( 'snn_fields', implode( '. ', $wrong ) . '. Nothing was saved.', array( 'status' => 400 ) );
	}
	$name = function ( $f ) use ( &$name ) {
		$f['name'] = 'note' === $f['type'] ? '' : ( $f['name'] ?? str_replace( '-', '_', sanitize_title( $f['label'] ?? '' ) ) );
		if ( isset( $f['fields'] ) ) {
			$f['fields'] = array_map( $name, $f['fields'] );
		}
		return $f;
	};
	if ( isset( $in['fields'] ) ) {
		$in['fields'] = array_map( $name, array_values( $in['fields'] ) );
	}
	if ( false === $at ) {
		$groups[] = $in;
		$at       = count( $groups ) - 1;
	} else {
		$groups[ $at ] = $in + $groups[ $at ];
	}
	if ( ! empty( $input['dry_run'] ) ) {
		$bad = SNN_Fields::problems( array_map( array( 'SNN_Fields', 'clean_group' ), $groups ) );
		return $bad ? new WP_Error( 'snn_fields', implode( ' ', $bad ), array( 'status' => 400 ) ) : array( 'ok' => true, 'saved' => false );
	}
	$done = SNN_Fields::save_groups( $groups );
	return is_wp_error( $done ) ? $done : array( 'group' => SNN_Fields::groups()[ $at ], 'undo_version' => SNN_Settings_History::record( 'content' ) );
}

/** Where the values are: array( kind, id, sub ), or an error. */
function snn_native_fields_place( array $input, $write ) {
	if ( ! empty( $input['post_id'] ) ) {
		$post = get_post( (int) $input['post_id'] );
		return $post && current_user_can( 'edit_post', $post->ID ) ? array( 'post', $post->ID, $post->post_type ) : new WP_Error( 'snn_fields', 'No such post, or you may not edit it.', array( 'status' => 404 ) );
	}
	if ( ! empty( $input['term_id'] ) ) {
		$term = get_term( (int) $input['term_id'] );
		return $term instanceof WP_Term && current_user_can( 'edit_term', $term->term_id ) ? array( 'term', $term->term_id, $term->taxonomy ) : new WP_Error( 'snn_fields', 'No such term, or you may not edit it.', array( 'status' => 404 ) );
	}
	if ( ! empty( $input['user_id'] ) ) {
		return get_userdata( (int) $input['user_id'] ) && current_user_can( 'edit_user', (int) $input['user_id'] ) ? array( 'user', (int) $input['user_id'], '' ) : new WP_Error( 'snn_fields', 'No such user, or you may not edit it.', array( 'status' => 404 ) );
	}
	if ( ! empty( $input['options'] ) ) {
		return current_user_can( 'edit_pages' ) ? array( 'option', 0, '' ) : new WP_Error( 'snn_fields', 'You may not edit options pages.', array( 'status' => 403 ) );
	}
	return new WP_Error( 'snn_fields', 'Say where: post_id, term_id, user_id or options: true.', array( 'status' => 400 ) );
}

function snn_native_field_values( array $input ) {
	$at = snn_native_fields_place( $input, false );
	if ( is_wp_error( $at ) ) {
		return $at;
	}
	list( $kind, $id, $sub ) = $at;
	$out = array();
	foreach ( SNN_Fields::groups_for( $kind, $sub ) as $g ) {
		foreach ( $g['fields'] as $f ) {
			if ( 'note' !== $f['type'] ) {
				$out[ $f['name'] ] = SNN_Fields::get( $kind, $id, $f );
			}
		}
	}
	return array( 'values' => (object) $out, 'note' => $out ? '' : 'No field group is shown here. See snn/get-fields.' );
}

function snn_native_set_field_values( array $input ) {
	$at = snn_native_fields_place( $input, true );
	if ( is_wp_error( $at ) ) {
		return $at;
	}
	list( $kind, $id, $sub ) = $at;
	$values = (array) ( $input['values'] ?? array() );
	// A row that is sent again without its _id would lose its translations: rows keep the IDs of their places.
	foreach ( $values as $name => $v ) {
		$f = SNN_Fields::find( $kind, (string) $name, $sub );
		if ( $f && 'rows' === $f['type'] && is_array( $v ) ) {
			$used = array_column( array_filter( $v, 'is_array' ), '_id' );
			foreach ( SNN_Fields::get( $kind, $id, $f ) as $i => $row ) {
				if ( isset( $v[ $i ] ) && is_array( $v[ $i ] ) && ! isset( $v[ $i ]['_id'] ) && ! in_array( $row['_id'], $used, true ) ) {
					$values[ $name ][ $i ]['_id'] = $row['_id'];
				}
			}
		}
	}
	$done = SNN_Fields::save( $kind, $id, $sub, $values, true );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	if ( 'post' === $kind && wp_revisions_enabled( get_post( $id ) ) ) {
		wp_save_post_revision( $id );
	}
	return array( 'saved' => $done ) + snn_native_field_values( $input );
}
