<?php
/**
 * The translation memory: every sentence a person translated or checked, with its translation. The same sentence on
 * another page is filled in from it, a similar one is offered in the editor, and the AI gets both as examples.
 *
 * Table <prefix>snn_tr_memory. Each document keeps one translation of a sentence, so typing never piles up half
 * sentences; a sentence outlives its page. Only checked texts are learned: no AI drafts, nothing that waits for a review.
 * Addresses, plugins, themes and the texts seen on pages stay out.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Memory {

	const VERSION = 1;
	/** From how many percent on a sentence counts as similar. */
	const LEAST = 60;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'fill' ), 20 );
	}

	public static function on() {
		return (bool) apply_filters( 'snn_translation_memory', SNN_TR_Languages::settings()['memory'] );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'snn_tr_memory';
	}

	private static function ready() {
		if ( (int) get_option( 'snn_tr_memory_db' ) >= self::VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pair varchar(10) NOT NULL,
			hash char(32) NOT NULL,
			doc varchar(40) NOT NULL,
			source text NOT NULL,
			target text NOT NULL,
			time int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY one (pair, hash, doc),
			FULLTEXT KEY words (source)
		) " . $wpdb->get_charset_collate() . ';' );
		update_option( 'snn_tr_memory_db', self::VERSION, true );
	}

	private static function pair( $lang ) {
		return SNN_TR_Languages::settings()['default'] . '>' . $lang;
	}

	/** Whether the texts of a document go in and come out. */
	public static function fits( $doc ) {
		return self::on() && 'strings' !== $doc && ! SNN_TR_Bundles::is( $doc );
	}

	/** $texts: a list of array( type, source as the translator sees it, translation ); an empty translation is forgotten. */
	public static function learn( $doc, $lang, array $texts ) {
		if ( ! self::fits( $doc ) || ! $texts ) {
			return;
		}
		global $wpdb;
		self::ready();
		foreach ( $texts as $t ) {
			list( $type, $source, $target ) = $t;
			if ( SNN_TR_Text::is_address( $type ) || ! SNN_TR_Text::has_words( $source ) || strlen( $source ) > 60000 ) {
				continue;
			}
			$key = array( 'pair' => self::pair( $lang ), 'hash' => md5( $source ), 'doc' => (string) $doc );
			if ( '' === $target ) {
				$wpdb->delete( self::table(), $key );
			} else {
				$wpdb->replace( self::table(), $key + array( 'source' => $source, 'target' => $target, 'time' => time() ) );
			}
		}
	}

	/** source hash => translation, for the sources given as they are shown: the one most pages use, then the newest. */
	public static function exact( array $sources, $lang ) {
		if ( ! $sources || ! self::on() ) {
			return array();
		}
		global $wpdb;
		self::ready();
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_map( 'md5', $sources ) ) ), 500 ) as $hashes ) {
			// phpcs:ignore WordPress.DB -- hashes only.
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT hash, target, COUNT(*) AS n, MAX(time) AS t FROM ' . self::table() . " WHERE pair = %s AND hash IN ('" . implode( "','", $hashes ) . "') GROUP BY hash, target ORDER BY n DESC, t DESC", self::pair( $lang ) ) ) as $row ) {
				$out[ $row->hash ] = $out[ $row->hash ] ?? $row->target;
			}
		}
		return $out;
	}

	/** The open texts of a document whose very sentence is known: key => array( translation, source hash ), for save_many(). */
	public static function known( array $merged, $lang ) {
		$open = array_filter( $merged, function ( $seg ) {
			return 'done' !== $seg['status'] && ! SNN_TR_Text::is_address( $seg['type'] );
		} );
		$found = self::exact( array_column( $open, 'shown' ), $lang );
		$out   = array();
		foreach ( $open as $key => $seg ) {
			$target = $found[ md5( $seg['shown'] ) ] ?? '';
			$tags   = 'rich' === $seg['type'] ? SNN_TR_Text::split( $seg['value'] )['tags'] : array();
			// The translation of a changed text can be the one it already has: that is for a person to say.
			if ( '' !== $target && $target !== $seg['target'] && ! is_wp_error( SNN_TR_Text::clean_target( $seg['type'], $target, $seg['shown'], false, $tags ) ) ) {
				$out[ $key ] = array( $target, $seg['hash'] );
			}
		}
		return $out;
	}

	private static function plain( $text ) {
		return trim( preg_replace( array( SNN_TR_Text::MARKER, '/\s+/u' ), array( '', ' ' ), $text ) );
	}

	/** How alike two sentences are, in percent: the words both have in the same order. */
	public static function alike( $a, $b ) {
		$a = self::plain( $a );
		$b = self::plain( $b );
		if ( $a === $b ) {
			return 100;
		}
		preg_match_all( '/[\p{L}\p{M}\p{N}]+/u', mb_strtolower( $a ), $x );
		preg_match_all( '/[\p{L}\p{M}\p{N}]+/u', mb_strtolower( $b ), $y );
		$x = array_slice( $x[0], 0, 200 );
		$y = array_slice( $y[0], 0, 200 );
		if ( ! $x || ! $y ) {
			return 0;
		}
		$last = array_fill( 0, count( $y ) + 1, 0 );
		foreach ( $x as $word ) {
			$row = array( 0 );
			foreach ( $y as $j => $other ) {
				$row[] = $word === $other ? $last[ $j ] + 1 : max( $last[ $j + 1 ], $row[ $j ] );
			}
			$last = $row;
		}
		return min( 99, (int) round( 200 * end( $last ) / ( count( $x ) + count( $y ) ) ) );
	}

	/** Up to $most translations of the same or a similar sentence: array( id, source, target, percent ), the best first. */
	public static function similar( $source, $lang, $most = 3 ) {
		if ( ! self::on() ) {
			return array();
		}
		global $wpdb;
		self::ready();
		$words = trim( preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', self::plain( $source ) ) );
		$t     = self::table();
		// phpcs:disable WordPress.DB
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, time FROM $t WHERE pair = %s AND hash = %s ORDER BY time DESC LIMIT 20", self::pair( $lang ), md5( $source ) ) );
		if ( '' !== $words ) {
			$rows = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, time FROM $t WHERE pair = %s AND MATCH (source) AGAINST (%s) ORDER BY MATCH (source) AGAINST (%s) DESC LIMIT 60", self::pair( $lang ), $words, $words ) ) );
		}
		// phpcs:enable
		$out = array();
		foreach ( $rows as $row ) {
			$percent = $row->source === $source ? 100 : min( 99, self::alike( $source, $row->source ) );
			if ( $percent >= self::LEAST && ( ! isset( $out[ $row->target ] ) || $percent > $out[ $row->target ]['percent'] ) ) {
				$out[ $row->target ] = array( 'id' => (int) $row->id, 'source' => $row->source, 'target' => $row->target, 'percent' => $percent );
			}
		}
		usort( $out, function ( $a, $b ) {
			return $b['percent'] <=> $a['percent'];
		} );
		return array_slice( $out, 0, $most );
	}

	/** For the editor: what is offered for one text. Markers this text does not have are taken out. */
	public static function offers( array $seg, $lang ) {
		$tags = 'rich' === $seg['type'] ? SNN_TR_Text::split( $seg['value'] )['tags'] : array();
		$out  = array();
		foreach ( SNN_TR_Text::is_address( $seg['type'] ) ? array() : self::similar( $seg['shown'], $lang ) as $offer ) {
			if ( $offer['percent'] < 100 && is_wp_error( SNN_TR_Text::clean_target( $seg['type'], $offer['target'], $seg['shown'], false, $tags ) ) ) {
				$offer['target'] = self::plain( $offer['target'] );
			}
			if ( $offer['target'] !== $seg['target'] ) {
				$offer['source'] = self::plain( $offer['source'] );
				$out[]           = $offer;
			}
		}
		return $out;
	}

	/** Similar sentences for the AI, so that it keeps the website's words: source => translation. */
	public static function examples( array $segments, $lang ) {
		$out = array();
		foreach ( $segments as $seg ) {
			foreach ( mb_strlen( $seg['shown'] ) < 400 ? self::similar( $seg['shown'], $lang, 1 ) : array() as $one ) {
				$out[ self::plain( $one['source'] ) ] = self::plain( $one['target'] );
			}
		}
		return $out;
	}

	public static function forget( $id ) {
		global $wpdb;
		self::ready();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pair, hash, target FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		return $row ? (int) $wpdb->delete( self::table(), array( 'pair' => $row->pair, 'hash' => $row->hash, 'target' => $row->target ) ) : 0;
	}

	public static function clear() {
		global $wpdb;
		self::ready();
		$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB
		update_option( 'snn_tr_memory_filled', 'done', true ); // Emptied is emptied: older pages do not come back in.
	}

	public static function size() {
		global $wpdb;
		self::ready();
		return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT pair, hash) FROM ' . self::table() ); // phpcs:ignore WordPress.DB
	}

	/** Once, a hundred pages at a time: the translations from before there was a memory. */
	public static function fill() {
		$at = get_option( 'snn_tr_memory_filled', 0 );
		if ( 'done' === $at || ! SNN_TR_Languages::targets() || ! self::on() ) {
			return;
		}
		global $wpdb;
		$take = function ( $doc, $lang ) {
			$texts = array();
			foreach ( SNN_TR_Store::read( $doc, $lang ) as $key => $row ) {
				if ( empty( $row['a'] ) && is_string( $row['s'] ?? null ) && is_string( $row['t'] ?? null ) && '' !== $row['t'] && ! preg_match( '/slug$|^base:|linkUrl$|\burl$/i', (string) $key ) ) {
					$texts[] = array( 'rich', $row['s'], $row['t'] );
				}
			}
			SNN_TR_Memory::learn( $doc, $lang, $texts );
		};
		if ( ! $at ) {
			foreach ( array_keys( SNN_TR_Languages::targets() ) as $lang ) {
				foreach ( array( 'site', 'terms', 'menus', 'emails' ) as $doc ) {
					$take( $doc, $lang );
				}
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_key <> '_snn_tr_count' AND meta_id > %d ORDER BY meta_id LIMIT 100", $wpdb->esc_like( '_snn_tr_' ) . '%', (int) $at ) );
		foreach ( $rows as $row ) {
			$take( (string) $row->post_id, substr( $row->meta_key, strlen( '_snn_tr_' ) ) );
			$at = $row->meta_id;
		}
		update_option( 'snn_tr_memory_filled', count( $rows ) < 100 ? 'done' : $at, true );
	}
}
