<?php
/**
 * The settings history of post types, taxonomies and field groups: one history, because they name each other.
 * A move is a change outside the options: array( type | tax | convert | field, from, to, … ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Content_History {

	const GROUPS = 'snn_field_groups';

	public static function init() {
		SNN_Settings_History::add( 'content', array(
			'options' => array( 'post_types' => SNN_Content_Model::TYPES, 'taxonomies' => SNN_Content_Model::TAXES, 'field_groups' => self::GROUPS ),
			'diff'    => array( __CLASS__, 'diff' ),
			'text'    => array( __CLASS__, 'text' ),
			'invert'  => array( __CLASS__, 'invert' ),
			'fit'     => array( __CLASS__, 'fit' ),
			'undo'    => array( __CLASS__, 'undo' ),
			'warn'    => array( __CLASS__, 'warn' ),
			'done'    => array( __CLASS__, 'done' ),
		) );
	}

	public static function labels() {
		return array( 'post_types' => __( 'Post Types', 'snn' ), 'taxonomies' => __( 'Taxonomies', 'snn' ), 'field_groups' => __( 'Field Groups', 'snn' ) );
	}

	/** The part of the settings a move belongs to. */
	private static function part( array $move ) {
		return array( 'type' => 'post_types', 'convert' => 'post_types', 'tax' => 'taxonomies', 'field' => 'field_groups' )[ $move[0] ] ?? '';
	}

	public static function invert( array $m ) {
		if ( 'field' === $m[0] ) {
			return array( 'field', $m[2], $m[1], $m[3], array_flip( $m[4] ) );
		}
		$out    = $m;
		$out[1] = $m[2];
		$out[2] = $m[1];
		return $out;
	}

	private static function rows( $value ) {
		return array_values( array_filter( (array) $value, fn( $r ) => is_array( $r ) && ! empty( $r['slug'] ) ) );
	}

	/** Every group of a state; null when groups were never saved (the list of the older version). */
	private static function groups( $value ) {
		return is_array( $value ) ? array_values( $value ) : array();
	}

	/* What is different */

	/** Changes from one state to another: list of array( part, op, label, slug, more: list of array( key, from, to ) ). */
	public static function diff( array $a, array $b, array $moves = array() ) {
		$now = function ( $kind, $slug ) use ( $moves ) {
			foreach ( $moves as $m ) {
				if ( $m[0] === $kind && $m[1] === $slug ) {
					$slug = $m[2];
				}
			}
			return $slug;
		};
		$out = array();
		foreach ( array( 'post_types' => array( 'type', 'read_type' ), 'taxonomies' => array( 'tax', 'read_tax' ) ) as $part => list( $kind, $read ) ) {
			$from = array_map( array( 'SNN_Content_Model', $read ), self::rows( $a[ $part ] ) );
			$to   = array_column( array_map( array( 'SNN_Content_Model', $read ), self::rows( $b[ $part ] ) ), null, 'slug' );
			$left = $to;
			$kept = array();
			foreach ( $from as $r ) {
				$slug = $now( $kind, $r['slug'] );
				$new  = $to[ $slug ] ?? $to[ $r['slug'] ] ?? null;
				if ( ! $new ) {
					$out[] = array( 'part' => $part, 'op' => 'remove', 'label' => $r['plural'], 'slug' => $r['slug'], 'more' => array() );
					continue;
				}
				unset( $left[ $new['slug'] ] );
				$kept[] = $new['slug'];
				$more   = array();
				foreach ( array( 'plural', 'singular', 'slug', 'rewrite', 'icon', 'active' ) as $key ) {
					if ( isset( $r[ $key ] ) && $r[ $key ] !== $new[ $key ] ) {
						$more[] = array( $key, $r[ $key ], $new[ $key ] );
					}
				}
				foreach ( $r['args'] as $key => $v ) {
					if ( $v !== $new['args'][ $key ] ) {
						$more[] = array( $key, $v, $new['args'][ $key ] );
					}
				}
				foreach ( array( 'supports', 'post_types' ) as $key ) {
					$one = array_map( fn( $s ) => 'post_types' === $key ? $now( 'type', $s ) : $s, $r[ $key ] ?? array() );
					$two = $new[ $key ] ?? array();
					if ( array_diff( $one, $two ) || array_diff( $two, $one ) ) {
						$more[] = array( $key, array_values( array_diff( $one, $two ) ), array_values( array_diff( $two, $one ) ) );
					}
				}
				if ( $more ) {
					$out[] = array( 'part' => $part, 'op' => 'change', 'label' => $new['plural'], 'slug' => $new['slug'], 'more' => $more );
				}
			}
			foreach ( $left as $r ) {
				$out[] = array( 'part' => $part, 'op' => 'add', 'label' => $r['plural'], 'slug' => $r['slug'], 'more' => array() );
			}
			$order = array_values( array_intersect( array_keys( $to ), $kept ) );
			if ( $order !== $kept ) {
				$out[] = array( 'part' => $part, 'op' => 'order', 'label' => '', 'slug' => '', 'more' => array() );
			}
		}
		$from = array_column( self::groups( $a['field_groups'] ), null, 'id' );
		$to   = array_column( self::groups( $b['field_groups'] ), null, 'id' );
		foreach ( $from as $id => $g ) {
			// A new slug of a post type or taxonomy is told there, not again for every group that names it.
			foreach ( $moves as $m ) {
				if ( 'type' === $m[0] || 'tax' === $m[0] ) {
					$g = self::swap( array( 'taxonomies' => array(), 'field_groups' => array( $g ) ), $m[0], $m[1], $m[2] )['field_groups'][0];
				}
			}
			if ( ! isset( $to[ $id ] ) ) {
				$out[] = array( 'part' => 'field_groups', 'op' => 'remove', 'label' => $g['title'], 'slug' => (string) $id, 'more' => array() );
			} elseif ( $g != $to[ $id ] ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order of keys does not matter.
				$one  = array_column( $g['fields'], null, 'name' );
				$two  = array_column( $to[ $id ]['fields'], null, 'name' );
				$more = array();
				if ( $g['title'] !== $to[ $id ]['title'] ) {
					$more[] = array( 'title', $g['title'], $to[ $id ]['title'] );
				}
				if ( array_diff_key( $one, $two ) || array_diff_key( $two, $one ) ) {
					$more[] = array( 'fields', array_values( array_column( array_diff_key( $one, $two ), 'label' ) ), array_values( array_column( array_diff_key( $two, $one ), 'label' ) ) );
				}
				$edit = array_keys( array_filter( array_intersect_key( $one, $two ), fn( $f ) => $f != $two[ $f['name'] ] ) ); // phpcs:ignore Universal.Operators.StrictComparisons
				if ( $edit ) {
					$more[] = array( 'settings', '', implode( ', ', array_map( fn( $n ) => $two[ $n ]['label'], $edit ) ) );
				}
				foreach ( array( 'types' => 'post_types', 'taxes' => 'taxonomies' ) as $key => $say ) {
					$one = $g['places'][ $key ];
					$two = $to[ $id ]['places'][ $key ];
					if ( array_diff( $one, $two ) || array_diff( $two, $one ) ) {
						$more[] = array( $say, array_values( array_diff( $one, $two ) ), array_values( array_diff( $two, $one ) ) );
					}
				}
				$out[] = array( 'part' => 'field_groups', 'op' => 'change', 'label' => $to[ $id ]['title'], 'slug' => (string) $id, 'more' => $more );
			}
		}
		foreach ( array_diff_key( $to, $from ) as $id => $g ) {
			$out[] = array( 'part' => 'field_groups', 'op' => 'add', 'label' => $g['title'], 'slug' => (string) $id, 'more' => array() );
		}
		return $out;
	}

	/** One change in words. */
	public static function text( array $c ) {
		$names = array( 'plural' => __( 'Plural Label', 'snn' ), 'singular' => __( 'Singular Label', 'snn' ), 'slug' => __( 'Slug', 'snn' ), 'rewrite' => __( 'Rewrite Slug', 'snn' ), 'icon' => __( 'Icon', 'snn' ), 'active' => __( 'Active', 'snn' ), 'supports' => __( 'Supports', 'snn' ), 'post_types' => __( 'Post Types', 'snn' ), 'taxonomies' => __( 'Taxonomies', 'snn' ), 'title' => __( 'Name', 'snn' ), 'fields' => __( 'Fields', 'snn' ), 'settings' => __( 'Settings changed', 'snn' ), 'public' => 'Public', 'has_archive' => 'Has Archive', 'hierarchical' => 'Hierarchical', 'show_ui' => 'Show UI', 'show_in_menu' => 'Show in Menu', 'show_in_nav_menus' => 'Show in Nav Menus', 'show_in_rest' => 'Show in REST', 'show_order' => 'Show Order', 'show_admin_column' => 'Show Admin Column' );
		if ( 'order' === $c['op'] ) {
			return __( 'Order changed', 'snn' );
		}
		$name = $c['label'] . ' (' . $c['slug'] . ')';
		if ( 'change' !== $c['op'] ) {
			/* translators: %s: name of a post type, taxonomy or field group */
			return sprintf( 'add' === $c['op'] ? __( '%s added', 'snn' ) : __( '%s deleted', 'snn' ), $name );
		}
		$say = array();
		foreach ( $c['more'] as list( $key, $from, $to ) ) {
			$label = $names[ $key ] ?? $key;
			if ( 'settings' === $key ) {
				$say[] = $label . ': ' . $to;
			} elseif ( is_array( $to ) || is_array( $from ) ) {
				$say[] = $label . ': ' . implode( ', ', array_merge( array_map( fn( $x ) => '+' . $x, (array) $to ), array_map( fn( $x ) => '−' . $x, (array) $from ) ) );
			} elseif ( is_bool( $to ) ) {
				$say[] = $label . ': ' . ( $to ? __( 'on', 'snn' ) : __( 'off', 'snn' ) );
			} else {
				$say[] = $label . ': ' . $from . ' → ' . $to;
			}
		}
		return $name . ( $say ? ': ' . implode( '; ', $say ) : ' ' . __( 'changed', 'snn' ) );
	}

	/* Going back */

	/**
	 * An earlier state with the names of now, where they are not put back: a field group of then may name a post type that
	 * has another slug today.
	 */
	public static function fit( array $state, array $moves, array $parts ) {
		foreach ( $moves as $m ) {
			if ( in_array( $m[0], array( 'type', 'tax' ), true ) && ! in_array( self::part( $m ), $parts, true ) ) {
				$state = self::swap( $state, $m[0], $m[1], $m[2] );
			}
		}
		return $state;
	}

	private static function swap( array $state, $kind, $from, $to ) {
		$swap = fn( $list ) => array_map( fn( $x ) => $x === $from ? $to : $x, (array) $list );
		if ( 'type' === $kind ) {
			foreach ( is_array( $state['taxonomies'] ) ? $state['taxonomies'] : array() as $i => $t ) {
				$state['taxonomies'][ $i ]['post_types'] = $swap( $t['post_types'] ?? array() );
			}
		}
		if ( is_array( $state['field_groups'] ) ) {
			foreach ( $state['field_groups'] as $i => $g ) {
				$key = 'type' === $kind ? 'types' : 'taxes';
				$state['field_groups'][ $i ]['places'][ $key ] = $swap( $g['places'][ $key ] ?? array() );
			}
			if ( 'type' === $kind ) {
				array_walk_recursive( $state['field_groups'], function ( &$v, $k ) use ( $from, $to ) {
					if ( 'target' === $k && $v === $from ) {
						$v = $to;
					}
				} );
			}
		}
		return $state;
	}

	/** Takes the moves back, the newest first. The functions that do it write their own moves down: going back can be undone. */
	public static function undo( array $moves, array $parts ) {
		$kept = array(); // Renames that stay: a field move finds its place under the name of today.
		foreach ( array_reverse( $moves ) as $m ) {
			if ( ! in_array( self::part( $m ), $parts, true ) ) {
				if ( 'type' === $m[0] || 'tax' === $m[0] ) {
					array_unshift( $kept, $m );
				}
				continue;
			}
			switch ( $m[0] ) {
				case 'type':
					snn_rename_post_type( $m[2], $m[1] );
					break;
				case 'tax':
					snn_rename_taxonomy( $m[2], $m[1] );
					break;
				case 'convert':
					SNN_Content_Model::convert( $m[3], $m[2], $m[1] );
					break;
				case 'field':
					$places = $m[3];
					foreach ( $kept as $k ) {
						$key            = 'type' === $k[0] ? 'types' : 'taxes';
						$places[ $key ] = array_map( fn( $x ) => $x === $k[1] ? $k[2] : $x, $places[ $key ] );
					}
					class_exists( 'SNN_Fields' ) && SNN_Fields::move_values( $places, $m[2], $m[1], array_flip( $m[4] ) );
			}
		}
	}

	/** What a restore takes out of sight. */
	public static function warn( array $now, array $to, array $back ) {
		$out = array();
		foreach ( self::diff( $now, $to, $back ) as $c ) {
			if ( 'post_types' !== $c['part'] || 'remove' !== $c['op'] ) {
				continue;
			}
			$n = SNN_Content_Model::counts( 'types' )[ $c['slug'] ] ?? 0;
			foreach ( $back as $m ) {
				$n -= 'convert' === $m[0] && $m[1] === $c['slug'] ? count( $m[3] ) : 0;
			}
			if ( $n > 0 ) {
				/* translators: 1: name of a post type, 2: number of posts */
				$out[] = sprintf( _n( '%1$s has %2$d post. It stays in the database, but nobody can reach it.', '%1$s has %2$d posts. They stay in the database, but nobody can reach them.', $n, 'snn' ), $c['label'], $n );
			}
		}
		return $out;
	}

	/** Addresses follow. $before: the options before the restore; $back: the moves it made. */
	public static function done( array $before, array $back ) {
		$moved = array( 'types' => array(), 'taxes' => array() );
		foreach ( $back as $m ) {
			if ( 'type' === $m[0] || 'tax' === $m[0] ) {
				$kind = 'type' === $m[0] ? 'types' : 'taxes';
				$from = array_search( $m[1], $moved[ $kind ], true );
				$moved[ $kind ][ false === $from ? $m[1] : $from ] = $m[2];
			}
		}
		SNN_Content_Model::forward( array(
			'types' => array_map( array( 'SNN_Content_Model', 'read_type' ), self::rows( $before['post_types'] ) ),
			'taxes' => array_map( array( 'SNN_Content_Model', 'read_tax' ), self::rows( $before['taxonomies'] ) ),
		), $moved );
	}
}

SNN_Content_History::init();
