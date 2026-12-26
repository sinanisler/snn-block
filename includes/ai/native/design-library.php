<?php
/**
 * Design presets and patterns over MCP. The same code as Website Setup and the block inserter.
 *
 *   snn/list-patterns   read    the patterns, palettes, backgrounds, font pairs, sizes
 *   snn/insert-pattern  write   one pattern on a page, with the caller's content
 *   snn/apply-design    write   a palette, fonts, sizes and corners for the whole website
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function snn_native_list_patterns( array $input ) {
	$find = mb_strtolower( trim( (string) ( $input['find'] ?? '' ) ) );
	$out  = array();
	foreach ( SNN_Patterns::all() as $id => $p ) {
		$text = mb_strtolower( $id . ' ' . $p[0] . ' ' . $p[2] . ' ' . SNN_Patterns::categories()[ $p[1] ] );
		if ( '' !== $find && array_filter( preg_split( '/\s+/', $find ), fn( $w ) => false === mb_strpos( $text, $w ) ) ) {
			continue;
		}
		$example = SNN_Patterns_Content::example( $p[3] );
		$out[]   = array( 'pattern' => $id, 'name' => $p[0], 'category' => $p[1], 'for' => $p[2], 'content' => array_keys( $example ), 'item' => isset( $example['items'][0] ) ? $example['items'][0] : null );
	}
	return array(
		'patterns' => $out,
		'tones'    => SNN_Patterns::TONES,
		'design'   => array(
			'palettes'    => array_map( fn( $p ) => array( 'primary' => $p[1], 'accent' => $p[2] ), SNN_Design_Kit::palettes() ),
			'ground'      => array_map( fn( $g ) => $g[1], SNN_Design_Kit::grounds() ),
			'pair'        => array_map( fn( $p ) => $p[1] . ' + ' . $p[2], SNN_Design_Kit::pairs() ),
			'text'        => array_keys( SNN_Design_Kit::TEXT ),
			'space'       => array_keys( SNN_Design_Kit::SPACE ),
			'shape'       => array_keys( SNN_Design_Kit::SHAPE ),
		),
		'ready'    => SNN_Design_Kit::ready(),
		'how'      => 'content of snn/insert-pattern: title, text, eyebrow, buttons [["label","address"]], picture (media id or address), items (a list in the form of "item" above). Every pattern takes the same content, so another layout is only another pattern. Patterns use the colors, sizes and classes of snn/apply-design; when ready is false, insert-pattern adds the missing names and changes nothing else. Afterwards everything is a normal block for snn/edit-page.',
	);
}

function snn_native_insert_pattern( array $input ) {
	$id = (string) ( $input['pattern'] ?? '' );
	if ( ! isset( SNN_Patterns::all()[ $id ] ) ) {
		return new WP_Error( 'snn_pattern', 'Unknown pattern. Known: ' . implode( ', ', array_keys( SNN_Patterns::all() ) ) . '.', array( 'status' => 404 ) );
	}
	$content = is_array( $input['content'] ?? null ) ? $input['content'] : array();
	$bad     = array_diff( array_keys( $content ), array( 'eyebrow', 'title', 'text', 'buttons', 'picture', 'items', 'contact' ) );
	foreach ( array( 'eyebrow', 'title', 'text' ) as $key ) {
		if ( isset( $content[ $key ] ) && ! is_string( $content[ $key ] ) ) {
			$bad[] = $key . ' (must be a text)';
		}
	}
	foreach ( array( 'buttons', 'items', 'contact' ) as $key ) {
		if ( isset( $content[ $key ] ) && ( ! is_array( $content[ $key ] ) || array_filter( $content[ $key ], fn( $i ) => ! is_array( $i ) ) ) ) {
			$bad[] = $key . ' (must be a list of lists)';
		}
	}
	if ( $bad ) {
		return new WP_Error( 'snn_pattern', 'Wrong content: ' . implode( ', ', $bad ) . '. See snn/list-patterns. Nothing was saved.', array( 'status' => 400 ) );
	}
	// Every entry has to have the form of the example, or the layout would be filled with nothing.
	$form = function ( $entry, $like ) use ( &$form ) {
		if ( ! is_array( $like ) ) {
			return is_scalar( $entry ) || null === $entry ? (string) $entry : null;
		}
		if ( ! is_array( $entry ) || ! array_is_list( $entry ) || ! $entry ) {
			return null;
		}
		$out = array();
		foreach ( $entry as $i => $value ) {
			$out[ $i ] = $form( $value, $like[ $i ] ?? ( $like && is_array( $like[0] ) ? $like[0] : '' ) );
			if ( null === $out[ $i ] ) {
				return null;
			}
		}
		return $out;
	};
	$example = SNN_Patterns_Content::example( SNN_Patterns::all()[ $id ][3] );
	foreach ( array( 'buttons' => array( 'label', 'address' ), 'items' => $example['items'][0] ?? array( '', '', '' ), 'contact' => array( 'label', 'text', 'address' ) ) as $key => $like ) {
		foreach ( $content[ $key ] ?? array() as $n => $entry ) {
			$content[ $key ][ $n ] = $form( $entry, $like );
			if ( null === $content[ $key ][ $n ] ) {
				return new WP_Error( 'snn_pattern', sprintf( 'Entry %s of %s has another form than expected. Expected a list like %s. Nothing was saved.', (string) $n, $key, wp_json_encode( $like, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), array( 'status' => 400 ) );
			}
		}
	}
	if ( isset( $content['picture'] ) && ! is_scalar( $content['picture'] ) ) {
		$content['picture'] = '';
	}
	if ( ! SNN_Design_Kit::ready() ) {
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'saved' => false, 'dry_run' => true, 'note' => 'The names the patterns use are not on the website yet. Without dry_run they are added first; nothing that is there changes.' );
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'snn_pattern', 'The website does not have the colors and classes of the patterns yet. An administrator has to add them with snn/apply-design.', array( 'status' => 403 ) );
		}
		$ok = SNN_Design_Kit::save( array(), true );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
	}
	$op = array( 'op' => 'insert', 'blocks' => SNN_Patterns::nodes( $id, $content, (string) ( $input['tone'] ?? 'light' ) ) );
	foreach ( array( 'into', 'before', 'after', 'position' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$op[ $key ] = $input[ $key ];
		}
	}
	return snn_native_edit_page( array( 'operations' => array( $op ) ) + array_intersect_key( $input, array_flip( array( 'post_id', 'dry_run', 'expected_digest', 'force' ) ) ) );
}

function snn_native_apply_design( array $input ) {
	$choice = array_intersect_key( $input, SNN_Design_Kit::START );
	if ( ! empty( $input['palette'] ) ) {
		$p = SNN_Design_Kit::palettes()[ $input['palette'] ] ?? null;
		if ( ! $p ) {
			return new WP_Error( 'snn_design', 'Unknown palette. Known: ' . implode( ', ', array_keys( SNN_Design_Kit::palettes() ) ) . '. Nothing was saved.', array( 'status' => 400 ) );
		}
		$choice += array( 'primary' => $p[1], 'accent' => $p[2] );
	}
	$clean = SNN_Design_Kit::clean( $choice );
	$wrong = array_filter( array_keys( $choice ), fn( $k ) => strtolower( (string) $choice[ $k ] ) !== $clean[ $k ] );
	if ( $wrong || ! $choice ) {
		return new WP_Error( 'snn_design', ( $wrong ? 'Not known: ' . implode( ', ', $wrong ) : 'Send palette, or some of: ' . implode( ', ', array_keys( SNN_Design_Kit::START ) ) ) . '. See design in snn/list-patterns. Nothing was saved.', array( 'status' => 400 ) );
	}
	// What is not sent stays as it was chosen last.
	$last  = get_option( SNN_Setup::OPTION );
	$last  = is_array( $last ) && isset( $last['kit'] ) ? $last['kit'] : ( $last['choices']['kit'] ?? array() );
	$clean = SNN_Design_Kit::clean( $choice + (array) $last );
	if ( ! empty( $input['dry_run'] ) ) {
		return array( 'saved' => false, 'dry_run' => true, 'design' => $clean, 'colors' => SNN_Design_Kit::colors( $clean ) );
	}
	$before = SNN_Design_History::newest(); // Fonts and styles are saved one after the other: this is the version before all of it.
	$ok     = SNN_Design_Kit::save( $clean );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$log        = get_option( SNN_Setup::OPTION );
	$log        = is_array( $log ) ? $log : array( 'state' => 'offered' );
	$log['kit'] = $clean;
	update_option( SNN_Setup::OPTION, $log, false );
	return array( 'saved' => true, 'design' => $clean, 'colors' => SNN_Design_Kit::colors( $clean ), 'undo_version' => $before );
}
