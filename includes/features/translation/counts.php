<?php
/**
 * How many words the website has and how many are translated.
 *
 * Reading every page takes long on a large site, so the numbers of a post are kept in its meta _snn_tr_count until the
 * post, its translation or the languages change. The overview counts what is missing in short steps (rest.php: count).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Counts {

	const META     = '_snn_tr_count';
	const VERSION  = 1;
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	public static function init() {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		// The time of the last change is not enough: two saves can share a second.
		add_action( 'save_post', function ( $post_id ) {
			delete_post_meta( $post_id, self::META );
		}, 99 );
	}

	/** The post types with texts of the website. */
	public static function types() {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		return (array) apply_filters( 'snn_translation_post_types', array_merge( $types, SNN_TR_Document::PARTS ) );
	}

	public static function meta_changed( $meta_id, $post_id, $key ) {
		// Also custom fields and what a product keeps (fields.php).
		if ( self::META !== $key && preg_match( '/^(?:_snn_(?:tr_|trl_|trs_|seo_)|_product_attributes$|_button_text$|_purchase_note$|[^_])/', (string) $key ) ) {
			delete_post_meta( $post_id, self::META );
		}
	}

	private static function stamp( $post_id, $modified ) {
		return self::VERSION . '|' . $post_id . '|' . $modified . '|' . implode( ',', array_keys( SNN_TR_Languages::targets() ) );
	}

	/**
	 * The numbers of a document in a language: SNN_TR_Store::progress() plus 'live' and 'open' (work that is not
	 * published).
	 */
	public static function of( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::count( $doc, $lang );
		}
		$post = SNN_TR_Store::post( $doc );
		if ( ! $post ) {
			return self::fresh( $doc, $lang );
		}
		$stamp = self::stamp( $post->ID, $post->post_modified_gmt );
		$known = get_post_meta( $post->ID, self::META, true );
		if ( ! is_array( $known ) || $known['stamp'] !== $stamp ) {
			$known = array( 'stamp' => $stamp, 'langs' => array() );
			foreach ( array_keys( SNN_TR_Languages::targets() ) as $code ) {
				$known['langs'][ $code ] = self::fresh( $doc, $code );
			}
			update_post_meta( $post->ID, self::META, $known );
		}
		return $known['langs'][ $lang ] ?? self::fresh( $doc, $lang );
	}

	private static function fresh( $doc, $lang ) {
		$count = SNN_TR_Store::progress( SNN_TR_Store::merged( $doc, $lang ) );
		return $count + array( 'live' => SNN_TR_Store::is_live( $doc, $lang ), 'open' => SNN_TR_Store::unpublished( $doc, $lang ) );
	}

	/** Every post: array( id, type, title, counts by language or null when not counted yet ). */
	private static function posts() {
		global $wpdb;
		$types = self::types();
		if ( ! $types ) {
			return array();
		}
		$in = function ( array $values ) {
			return "'" . implode( "','", array_map( 'esc_sql', $values ) ) . "'";
		};
		// phpcs:ignore WordPress.DB.PreparedSQL -- escaped above.
		$rows = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_title, p.post_modified_gmt, m.meta_value FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '" . self::META . "' WHERE p.post_type IN (" . $in( $types ) . ') AND p.post_status IN (' . $in( self::STATUSES ) . ') ORDER BY p.post_modified DESC', ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$known             = maybe_unserialize( (string) $r['meta_value'] );
			$out[ $r['ID'] ] = array(
				'id'    => (string) $r['ID'],
				'type'  => $r['post_type'],
				'title' => $r['post_title'],
				'langs' => is_array( $known ) && self::stamp( $r['ID'], $r['post_modified_gmt'] ) === $known['stamp'] ? $known['langs'] : null,
			);
		}
		return $out;
	}

	/** Counts posts for about $seconds. Returns array( done, total ). */
	public static function step( $seconds = 5 ) {
		$posts = self::posts();
		$open  = array_filter( $posts, function ( $p ) { return null === $p['langs']; } );
		$left  = count( $open );
		$stop  = microtime( true ) + $seconds;
		$lang  = (string) key( SNN_TR_Languages::targets() );
		foreach ( array_keys( $open ) as $id ) {
			self::of( (string) $id, $lang );
			--$left;
			if ( microtime( true ) > $stop ) {
				break;
			}
		}
		return array( 'done' => count( $posts ) - $left, 'total' => count( $posts ) );
	}

	private static function add( array $sum, array $count ) {
		foreach ( $count as $k => $v ) {
			if ( is_int( $v ) ) {
				$sum[ $k ] = ( $sum[ $k ] ?? 0 ) + $v;
			}
		}
		if ( $count['total'] ) {
			$sum['items']  = ( $sum['items'] ?? 0 ) + 1;
			$sum['online'] = ( $sum['online'] ?? 0 ) + (int) $count['live'];
			$sum['open_items'] = ( $sum['open_items'] ?? 0 ) + (int) ( $count['open'] && $count['live'] );
		}
		return $sum;
	}

	/**
	 * Everything the overview shows: array( left: posts not counted yet, posts, languages: code => sums, types: code =>
	 * type => sums, next: code => documents with the most words to translate ).
	 */
	public static function overview() {
		$zero  = array_fill_keys( array( 'total', 'done', 'changed', 'new', 'ai', 'words', 'words_done', 'words_changed', 'words_ai', 'items', 'online', 'open_items' ), 0 );
		$codes = array_keys( SNN_TR_Languages::targets() );
		$posts = self::posts();
		$open  = array_filter( $posts, function ( $p ) { return null === $p['langs']; } );
		if ( $open && count( $open ) <= 15 ) {
			self::step( 3 ); // A few edited pages: at once.
			$posts = self::posts();
			$open  = array_filter( $posts, function ( $p ) { return null === $p['langs']; } );
		}
		$out = array( 'left' => count( $open ), 'posts' => count( $posts ), 'languages' => array(), 'types' => array(), 'next' => array() );
		foreach ( $codes as $code ) {
			$sum   = $zero;
			$types = array();
			$next  = array();
			$other = array();
			foreach ( array_filter( array( 'site', 'terms', 'menus', 'emails' ), array( 'SNN_TR_Store', 'can' ) ) as $doc ) {
				$other[ $doc ] = array( 'id' => $doc, 'type' => $doc, 'title' => '', 'langs' => array( $code => self::fresh( $doc, $code ) ) );
			}
			foreach ( $posts + $other as $p ) {
				$count = $p['langs'][ $code ] ?? null;
				if ( ! $count || ! $count['total'] ) {
					continue;
				}
				$sum                 = self::add( $sum, $count );
				$types[ $p['type'] ] = self::add( $types[ $p['type'] ] ?? $zero, $count );
				$todo                = $count['words'] - $count['words_done'];
				if ( $todo > 0 ) {
					$next[ $p['id'] ] = array( 'words' => $todo, 'changed' => $count['changed'], 'started' => $count['done'] > 0 );
				}
			}
			// What visitors see wrong comes first, then what is begun, then the longest.
			uasort( $next, function ( $a, $b ) {
				return array( (int) ( $b['changed'] > 0 ), (int) $b['started'], $b['words'] ) <=> array( (int) ( $a['changed'] > 0 ), (int) $a['started'], $a['words'] );
			} );
			uasort( $types, function ( $a, $b ) {
				return $b['words'] <=> $a['words'];
			} );
			$out['languages'][ $code ] = $sum;
			$out['types'][ $code ]     = $types;
			$out['next'][ $code ]      = array_slice( $next, 0, 6, true );
		}
		return $out;
	}
}
