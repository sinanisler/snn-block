<?php
/**
 * Components and synced patterns inside a page, for the page's editor. Their texts are translated once and shown on every
 * page that uses them, so they stay documents of their own; the editor lists them in the page, in the section they are in.
 *
 * Which of them a page really shows: every text of a master is replaced by a mark that names it, the instance's values
 * are written over it as for visitors (SNN_Components), and the marks that are left are the texts that come from the
 * master. So texts a page sets itself, hidden parts, filled slots, variants and components in components are all right.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Shared {

	/** SNNTR(12)(6162): the text with the key "ab" of document 12. Only letters no cleaning takes away. */
	const MARK = '/SNNTR\((\d+)\)\(([0-9a-f]+)\)/';

	private static $found;
	private static $stack;

	/** The components and patterns in a document: ID => array( section, keys: array of the texts it shows ). */
	public static function in( WP_Post $post ) {
		self::$found = array();
		self::$stack = array( $post->ID );
		$section     = 0;
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( ! empty( $block['blockName'] ) ) {
				self::walk( array( $block ), ++$section, array() );
			}
		}
		return self::$found;
	}

	private static function note( $value, $section ) {
		if ( is_string( $value ) && preg_match_all( self::MARK, $value, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$id = (int) $hit[1];
				self::add( $id, $section );
				self::$found[ $id ]['keys'][ hex2bin( $hit[2] ) ] = true;
			}
		}
	}

	private static function add( $id, $section ) {
		self::$found[ $id ] = self::$found[ $id ] ?? array( 'section' => $section, 'keys' => array() );
	}

	private static function marker( $id ) {
		return function ( $key ) use ( $id ) {
			return 'SNNTR(' . $id . ')(' . bin2hex( $key ) . ')';
		};
	}

	/** $fill: the slot contents of the component around these blocks: name => array( blocks, the fill around them ). */
	private static function walk( array $blocks, $section, array $fill ) {
		foreach ( $blocks as $block ) {
			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
			if ( SNN_Components::BLOCK !== $name ) { // The values of a component show in its own blocks, if at all.
				SNN_TR_Document::rewrite( array( array( 'innerBlocks' => array() ) + $block ), function ( $key, $type, $value ) use ( $section ) {
					self::note( $value, $section );
					return null;
				} );
			}
			if ( SNN_Components::BLOCK === $name ) {
				self::component( $attrs, $block['innerBlocks'], $section, $fill );
			} elseif ( SNN_Components::SLOT === $name && isset( $fill[ SNN_Components::slot_name( $attrs['name'] ?? '' ) ] ) ) {
				list( $inner, $outer ) = $fill[ SNN_Components::slot_name( $attrs['name'] ?? '' ) ];
				self::walk( $inner, $section, $outer );
			} else {
				if ( 'core/block' === $name && ! empty( $attrs['ref'] ) ) {
					self::pattern( (int) $attrs['ref'], $section );
				}
				self::walk( $block['innerBlocks'], $section, $fill );
			}
		}
	}

	private static function component( array $attrs, array $inner, $section, array $around ) {
		$id     = (int) ( $attrs['componentId'] ?? 0 );
		$master = $id && ! in_array( $id, self::$stack, true ) && count( self::$stack ) <= SNN_Components::MAX_DEPTH ? SNN_Components::master( $id ) : null;
		if ( ! $master ) {
			return;
		}
		self::add( $id, $section );
		$fill = array();
		foreach ( $inner as $slot ) {
			if ( SNN_Components::SLOT === $slot['blockName'] ) {
				$fill[ SNN_Components::slot_name( $slot['attrs']['name'] ?? '' ) ] = array( $slot['innerBlocks'], $around );
			}
		}
		$props  = SNN_TR_Document::rewrite_variants( SNN_Components::props( $id ), self::marker( $id ) );
		$values = SNN_Components::clean_instance_props( (array) ( $attrs['props'] ?? array() ), $props );
		$blocks = SNN_TR_Document::rewrite( parse_blocks( $master->post_content ), self::marker( $id ) );

		self::$stack[] = $id;
		self::walk( SNN_Components::apply( $blocks, SNN_Components::overrides( $props, $values ) ), $section, $fill );
		array_pop( self::$stack );
	}

	private static function pattern( $id, $section ) {
		$post = get_post( $id );
		if ( ! $post || 'wp_block' !== $post->post_type || 'publish' !== $post->post_status || in_array( $id, self::$stack, true ) ) {
			return;
		}
		self::add( $id, $section );
		self::$stack[] = $id;
		self::walk( SNN_TR_Document::rewrite( parse_blocks( $post->post_content ), self::marker( $id ) ), $section, array() );
		array_pop( self::$stack );
	}

	/** The pages a component or pattern is on, also through other components and patterns. IDs. */
	public static function pages( $id ) {
		global $wpdb;
		$out  = array();
		$seen = array( (int) $id => true );
		$todo = array( (int) $id );
		while ( $todo ) {
			$one  = array_shift( $todo );
			$name = 'wp_block' === get_post_type( $one ) ? 'ref' : 'componentId';
			// phpcs:ignore WordPress.DB.PreparedSQL -- a number.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_status NOT IN ('trash','auto-draft','inherit') AND post_type <> 'revision'", '%' . $wpdb->esc_like( '"' . $name . '":' . $one ) . '%' ) );
			foreach ( $rows as $row ) {
				if ( isset( $seen[ $row->ID ] ) || ! preg_match( '/"' . $name . '":' . $one . '\b/', $row->post_content ) ) {
					continue;
				}
				$seen[ $row->ID ] = true;
				if ( in_array( $row->post_type, SNN_TR_Document::PARTS, true ) ) {
					$todo[] = (int) $row->ID;
				} elseif ( is_post_type_viewable( $row->post_type ) ) {
					$out[] = (int) $row->ID;
				}
			}
		}
		return $out;
	}

	/**
	 * For the editor of a document: its components and patterns with their texts. A list of array( doc, title, section,
	 * used, live, pending, can, publish, url, segments ); a segment has 'away' when this page does not show it.
	 */
	public static function of( $doc, $lang ) {
		$post = SNN_TR_Store::post( $doc );
		$out  = array();
		foreach ( $post ? self::in( $post ) : array() as $id => $part ) {
			$id     = (string) $id;
			$merged = SNN_TR_Store::merged( $id, $lang );
			if ( ! SNN_TR_Store::progress( $merged )['total'] ) {
				continue; // Only a frame around other parts.
			}
			$can = SNN_TR_Store::can( $id );
			foreach ( $merged as $key => &$seg ) {
				$seg['away'] = ! isset( $part['keys'][ $key ] );
			}
			unset( $seg );
			$shown = array_filter( $merged, function ( $seg ) {
				return ! $seg['away'];
			} );
			if ( ! $shown ) {
				continue; // The page sets all of its texts itself: a link is enough (SNN_TR_Store::parts()).
			}
			$out[] = array(
				'doc'      => $id,
				'title'    => SNN_TR_Store::title( $id ),
				'section'  => $part['section'],
				'used'     => count( self::pages( $id ) ),
				'live'     => SNN_TR_Store::is_live( $id, $lang ),
				'pending'  => SNN_TR_Store::unpublished( $id, $lang ),
				'can'      => $can,
				'publish'  => SNN_TR_Store::can( $id, true ),
				'open'     => SNN_TR_Store::open_texts( $shown ),
				'url'      => SNN_TR_Admin::link( array( 'doc' => $id, 'lang' => $lang, 'from' => $doc ) ),
				'segments' => $can ? $merged : array(),
			);
		}
		return $out;
	}
}
