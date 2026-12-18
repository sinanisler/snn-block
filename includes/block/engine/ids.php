<?php
/**
 * Block IDs: every SNN block keeps one CSS ID (htmlId) for its whole life. A block with none gets one, and a second
 * block with an ID that an earlier block on the same page already holds (a copy) gets a new one, the moment the content
 * is written, whatever writes it (the editor, the AI tools, WP-CLI, a build script). An ID that is set is never changed.
 * The editor does the same on its side (editor/register.js), so a block has its ID before the first save too.
 */
defined( 'ABSPATH' ) || exit;

class SNN_Block_Ids {

	public static function init() {
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'on_insert' ), 20, 2 );
	}

	/** A new CSS ID: 'snn-' and eight lowercase letters or digits (the same shape as newBlockId() in the editor). */
	public static function new_id( array $taken = array() ) {
		do {
			$id = 'snn-';
			for ( $i = 0; $i < 8; $i++ ) {
				$id .= 'abcdefghijklmnopqrstuvwxyz0123456789'[ random_int( 0, 35 ) ];
			}
		} while ( isset( $taken[ $id ] ) );
		return $id;
	}

	/** The content with an ID on every SNN block, and $changed true when one was added. Other text stays as it was. */
	public static function fill( $content, &$changed = false ) {
		$changed = false;
		if ( ! is_string( $content ) || false === strpos( $content, '<!-- wp:snn/' ) ) {
			return $content;
		}
		$blocks = parse_blocks( $content );
		$taken  = array();
		self::collect( $blocks, $taken );
		$seen   = array();
		$blocks = self::walk( $blocks, $taken, $seen, $changed );
		return $changed ? serialize_blocks( $blocks ) : $content;
	}

	public static function on_insert( $data, $postarr ) {
		if ( empty( $data['post_content'] ) || in_array( $data['post_type'] ?? '', array( 'revision' ), true ) ) {
			return $data;
		}
		$changed = false;
		$out     = self::fill( wp_unslash( $data['post_content'] ), $changed );
		if ( $changed ) {
			$data['post_content'] = wp_slash( $out );
		}
		return $data;
	}

	private static function collect( array $blocks, array &$taken ) {
		foreach ( $blocks as $b ) {
			if ( isset( $b['attrs']['htmlId'] ) && is_string( $b['attrs']['htmlId'] ) && '' !== $b['attrs']['htmlId'] ) {
				$taken[ $b['attrs']['htmlId'] ] = true;
			}
			self::collect( $b['innerBlocks'] ?? array(), $taken );
		}
	}

	private static function walk( array $blocks, array &$taken, array &$seen, &$changed ) {
		foreach ( $blocks as &$b ) {
			if ( is_string( $b['blockName'] ?? null ) && 0 === strpos( $b['blockName'], 'snn/' ) ) {
				$id = isset( $b['attrs']['htmlId'] ) && is_string( $b['attrs']['htmlId'] ) ? $b['attrs']['htmlId'] : '';
				// An ID with a dynamic tag ({post_id} and so on) is the author's: it is never replaced.
				if ( '' === $id || ( isset( $seen[ $id ] ) && false === strpos( $id, '{' ) ) ) {
					$id                    = self::new_id( $taken );
					$taken[ $id ]          = true;
					$b['attrs']['htmlId']  = $id;
					$changed               = true;
				}
				$seen[ $id ] = true;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$b['innerBlocks'] = self::walk( $b['innerBlocks'], $taken, $seen, $changed );
			}
		}
		return $blocks;
	}
}
SNN_Block_Ids::init();
