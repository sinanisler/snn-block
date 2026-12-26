<?php
/**
 * Custom fields: groups of fields for posts, categories, users and own options pages. docs/custom-fields.md
 *
 *   fields.php    what fields there are, their types, reading and saving values, tags and loops
 *   forms.php     the fields where people fill them in (editor, categories, profile, options pages, lists)
 *   admin.php     SNN Settings → Custom Fields: groups, import and export
 *
 * Groups are one option (snn_field_groups). Values are normal WordPress meta under the field's name; options pages keep
 * them in snn_opt_<name>. The list of the older version (snn_custom_fields) is read until groups are saved once.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Fields {

	const OPTION = 'snn_field_groups';
	const OLD    = 'snn_custom_fields';
	const TYPES  = array( 'text', 'textarea', 'rich', 'number', 'email', 'choice', 'choices', 'toggle', 'date', 'time', 'datetime', 'image', 'gallery', 'file', 'link', 'related', 'map', 'rows', 'note', 'color' );
	/** Not inside a row. */
	const TOP_ONLY = array( 'rows', 'note', 'gallery', 'map' );
	/** Types a loop can run through. */
	const LOOPS  = array( 'rows', 'gallery', 'related' );
	/** Types that may have a column in the list of posts, with Quick Edit. */
	const LISTED = array( 'text', 'textarea', 'number', 'choice', 'date', 'email' );

	private static $raw   = null;
	private static $cache = array();
	/** The entries a loop is showing, the innermost last. */
	private static $rows  = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
		// Products keep the classic editor: WooCommerce's product data needs it.
		add_filter( 'use_block_editor_for_post_type', function ( $on, $type ) {
			return 'product' === $type ? false : $on;
		}, 10, 2 );
	}

	/* ------------------------------------------------------------------
	 * Groups
	 * ---------------------------------------------------------------- */

	/** All groups, clean. */
	public static function groups() {
		$raw = get_option( self::OPTION, null );
		$raw = is_array( $raw ) ? $raw : array( 'old' => get_option( self::OLD, array() ) );
		if ( $raw !== self::$raw ) {
			self::$raw   = $raw;
			self::$cache = array_key_exists( 'old', $raw ) ? self::from_old( (array) $raw['old'] ) : $raw;
		}
		return self::$cache;
	}

	/** The groups of one place: post (with a post type), term (with a taxonomy), user or option. */
	public static function groups_for( $kind, $sub = '' ) {
		return array_values( array_filter( self::groups(), function ( $g ) use ( $kind, $sub ) {
			switch ( $kind ) {
				case 'post':
					return in_array( $sub, $g['places']['types'], true );
				case 'term':
					return in_array( $sub, $g['places']['taxes'], true );
				case 'user':
					return $g['places']['users'];
			}
			return $g['places']['options'];
		} ) );
	}

	/** One field by name, or null. */
	public static function find( $kind, $name, $sub = '' ) {
		foreach ( self::groups_for( $kind, $sub ) as $g ) {
			foreach ( $g['fields'] as $f ) {
				if ( $f['name'] === $name && 'note' !== $f['type'] ) {
					return $f;
				}
			}
		}
		return null;
	}

	/** One group as it is stored. Unknown keys go. */
	public static function clean_group( $g ) {
		$g      = is_array( $g ) ? $g : array();
		$places = is_array( $g['places'] ?? null ) ? $g['places'] : array();
		$names  = fn( $list ) => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( (array) $list, 'is_string' ) ) ) ) );
		$title  = self::line( $g['title'] ?? '' );
		return array(
			'id'       => '' !== sanitize_key( $g['id'] ?? '' ) ? sanitize_key( $g['id'] ) : sanitize_key( str_replace( '-', '_', sanitize_title( $title ) ) ),
			'title'    => $title,
			'icon'     => preg_match( '/^[a-z0-9-]+$/', (string) ( $g['icon'] ?? '' ) ) ? $g['icon'] : 'admin-settings',
			'position' => 'side' === ( $g['position'] ?? '' ) ? 'side' : 'below',
			'places'   => array( 'types' => $names( $places['types'] ?? array() ), 'taxes' => $names( $places['taxes'] ?? array() ), 'users' => ! empty( $places['users'] ), 'options' => ! empty( $places['options'] ) ),
			'fields'   => array_values( array_filter( array_map( fn( $f ) => self::clean_field( $f ), is_array( $g['fields'] ?? null ) ? $g['fields'] : array() ) ) ),
		);
	}

	private static function line( $text ) {
		return is_scalar( $text ) ? mb_substr( sanitize_text_field( (string) $text ), 0, 200 ) : '';
	}

	private static function clean_field( $f, $in_row = false ) {
		if ( ! is_array( $f ) || ! in_array( $f['type'] ?? '', self::TYPES, true ) || ( $in_row && in_array( $f['type'], self::TOP_ONLY, true ) ) ) {
			return null;
		}
		$type = $f['type'];
		$out  = array( 'label' => self::line( $f['label'] ?? '' ), 'name' => is_scalar( $f['name'] ?? '' ) ? mb_substr( trim( (string) ( $f['name'] ?? '' ) ), 0, 64 ) : '', 'type' => $type );
		if ( ! empty( $f['help'] ) && is_string( $f['help'] ) ) {
			$out['help'] = wp_kses_post( $f['help'] );
		}
		if ( 'note' === $type ) {
			$out['name'] = '';
			return $out;
		}
		$out['width'] = in_array( (int) ( $f['width'] ?? 100 ), range( 10, 100 ), true ) ? (int) ( $f['width'] ?? 100 ) : 100;
		if ( ! empty( $f['required'] ) ) {
			$out['required'] = true;
		}
		if ( ! empty( $f['list'] ) && ! $in_row && in_array( $type, self::LISTED, true ) ) {
			$out['list'] = true;
		}
		$if = $f['showIf'] ?? null;
		if ( ! $in_row && is_array( $if ) && ! empty( $if['field'] ) && is_string( $if['field'] ) ) {
			$out['showIf'] = array( 'field' => $if['field'], 'op' => in_array( $if['op'] ?? '', array( 'is', 'not', 'filled', 'empty' ), true ) ? $if['op'] : 'is', 'value' => self::line( $if['value'] ?? '' ) );
		}
		if ( 'choice' === $type || 'choices' === $type ) {
			$out['choices'] = is_string( $f['choices'] ?? null ) ? sanitize_textarea_field( $f['choices'] ) : '';
			if ( 'choice' === $type && 'buttons' === ( $f['look'] ?? '' ) ) {
				$out['look'] = 'buttons';
			}
		}
		if ( in_array( $type, array( 'date', 'time', 'datetime' ), true ) ) {
			$out['format'] = self::line( $f['format'] ?? '' );
			if ( 'date' === $type && ! empty( $f['was_format'] ) && isset( self::OLD_DATES[ $f['was_format'] ] ) ) {
				$out['was_format'] = $f['was_format'];
			}
		}
		if ( 'number' === $type && ! empty( $f['unit'] ) ) {
			$out['unit'] = self::line( $f['unit'] );
		}
		if ( 'related' === $type ) {
			$out['target'] = '' !== sanitize_key( $f['target'] ?? '' ) ? sanitize_key( $f['target'] ) : 'post';
		}
		if ( 'rows' === $type ) {
			$out['button'] = self::line( $f['button'] ?? '' );
			$out['fields'] = array_values( array_filter( array_map( fn( $s ) => self::clean_field( $s, true ), is_array( $f['fields'] ?? null ) ? $f['fields'] : array() ) ) );
		}
		return $out;
	}

	/** What is wrong with a list of groups: "0" (group) or "0.2" or "0.2.1" (fields) => message. */
	public static function problems( array $groups ) {
		$bad  = array();
		$test = function ( array $fields, $base, $g, $gi ) use ( &$test, &$bad, $groups ) {
			$seen = array();
			foreach ( $fields as $i => $f ) {
				$at = $base . '.' . $i;
				if ( 'note' === $f['type'] ) {
					continue;
				}
				if ( '' === $f['label'] ) {
					$bad[ $at ] = __( 'Give the field a label.', 'snn' );
				} elseif ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $f['name'] ) ) {
					$bad[ $at ] = __( 'Use small letters, numbers and _ for the name.', 'snn' );
				} elseif ( isset( $seen[ $f['name'] ] ) ) {
					/* translators: %s: name of a field */
					$bad[ $at ] = sprintf( __( 'The name "%s" is used twice in this group.', 'snn' ), $f['name'] );
				} elseif ( $g['places']['users'] && preg_match( '/capabilities$|user_level$|session_tokens/', $f['name'] ) ) {
					$bad[ $at ] = __( 'WordPress needs this name for itself.', 'snn' );
				} elseif ( 1 === substr_count( $at, '.' ) ) {
					foreach ( array_slice( $groups, 0, $gi ) as $o ) {
						$same = array_intersect( $o['places']['types'], $g['places']['types'] ) || array_intersect( $o['places']['taxes'], $g['places']['taxes'] ) || ( $o['places']['users'] && $g['places']['users'] ) || ( $o['places']['options'] && $g['places']['options'] );
						if ( $same && in_array( $f['name'], array_column( $o['fields'], 'name' ), true ) ) {
							/* translators: 1: name of a group, 2: name of a field */
							$bad[ $at ] = sprintf( __( '"%1$s" already has a field with the name "%2$s" in the same place.', 'snn' ), $o['title'], $f['name'] );
						}
					}
				}
				$seen[ $f['name'] ] = 1;
				if ( 'rows' === $f['type'] ) {
					$test( $f['fields'], $at, $g, $gi );
				}
			}
		};
		foreach ( $groups as $gi => $g ) {
			if ( '' === $g['title'] ) {
				$bad[ (string) $gi ] = __( 'Give the group a name.', 'snn' );
			}
			$test( $g['fields'], (string) $gi, $g, $gi );
		}
		return $bad;
	}

	/**
	 * Stores all groups. A field may carry "was", the name it had: its values move along.
	 *
	 * @return true|WP_Error with data problems.
	 */
	public static function save_groups( array $input ) {
		$groups = array();
		$ids    = array();
		$moves  = array();
		foreach ( array_values( $input ) as $g ) {
			$clean = self::clean_group( $g );
			$base  = '' !== $clean['id'] ? $clean['id'] : 'group';
			for ( $n = 2, $clean['id'] = $base; isset( $ids[ $clean['id'] ] ); $n++ ) {
				$clean['id'] = $base . '_' . $n;
			}
			$ids[ $clean['id'] ] = 1;
			$groups[]            = $clean;
			foreach ( (array) ( $g['fields'] ?? array() ) as $f ) {
				if ( ! empty( $f['was'] ) && is_string( $f['was'] ) && $f['was'] !== ( $f['name'] ?? '' ) ) {
					$moves[] = array( $clean['places'], $f['was'], (string) $f['name'], array() );
				}
				$subs = array();
				foreach ( (array) ( $f['fields'] ?? array() ) as $s ) {
					if ( ! empty( $s['was'] ) && is_string( $s['was'] ) && $s['was'] !== ( $s['name'] ?? '' ) ) {
						$subs[ $s['was'] ] = (string) $s['name'];
					}
				}
				if ( $subs ) {
					$moves[] = array( $clean['places'], (string) $f['name'], (string) $f['name'], $subs );
				}
			}
		}
		$bad = self::problems( $groups );
		if ( $bad ) {
			return new WP_Error( 'snn_fields', reset( $bad ), array( 'status' => 400, 'problems' => $bad ) );
		}
		update_option( self::OPTION, $groups );
		foreach ( $moves as $move ) {
			self::move_values( ...$move );
		}
		return true;
	}

	/** Gives the values of a field its new name, or the parts of its rows theirs. A value that is there already stays. */
	public static function move_values( array $places, $from, $to, array $subs ) {
		global $wpdb;
		SNN_Settings_History::move( 'content', array( 'field', $from, $to, $places, $subs ) );
		$in    = fn( $list ) => implode( ',', array_map( fn( $x ) => $wpdb->prepare( '%s', $x ), $list ) );
		$found = array();
		if ( $places['types'] ) {
			$found['post'] = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type IN (", $from ) . $in( $places['types'] ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( $places['taxes'] ) {
			$found['term'] = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.term_id FROM $wpdb->termmeta m JOIN $wpdb->term_taxonomy t ON t.term_id = m.term_id WHERE m.meta_key = %s AND t.taxonomy IN (", $from ) . $in( $places['taxes'] ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( $places['users'] ) {
			$found['user'] = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key = %s", $from ) );
		}
		if ( $places['options'] ) {
			$found['option'] = array( 0 );
		}
		foreach ( $found as $kind => $ids ) {
			foreach ( $ids as $id ) {
				$value = self::raw( $kind, (int) $id, $from );
				if ( '' === $value ) {
					continue;
				}
				if ( $subs ) {
					$value = is_array( $value ) ? array_map( function ( $row ) use ( $subs ) {
						$out = array();
						foreach ( is_array( $row ) ? $row : array() as $k => $v ) {
							$out[ $subs[ $k ] ?? $k ] = $v;
						}
						return $out;
					}, $value ) : $value;
					self::write( $kind, (int) $id, $to, $value );
				} elseif ( '' === self::raw( $kind, (int) $id, $to ) ) {
					self::write( $kind, (int) $id, $to, $value );
					self::write( $kind, (int) $id, $from, '' );
				}
			}
		}
	}

	/* ------------------------------------------------------------------
	 * The older version
	 * ---------------------------------------------------------------- */

	const OLD_TYPES = array( 'text' => 'text', 'number' => 'number', 'textarea' => 'textarea', 'rich_text' => 'rich', 'basic_rich_text' => 'rich', 'media' => 'image', 'date' => 'date', 'time' => 'time', 'color' => 'color', 'select' => 'choice', 'radio' => 'choice', 'checkbox' => 'choices', 'true_false' => 'toggle', 'url' => 'link', 'email' => 'email', 'map' => 'map', 'note' => 'note' );
	const OLD_DATES = array( 'YYYY-MM-DD' => 'Y-m-d', 'DD-MM-YYYY' => 'd-m-Y', 'DD.MM.YYYY' => 'd.m.Y', 'MM.DD.YYYY' => 'm.d.Y' );

	/** The one flat list of the older version as groups. */
	public static function from_old( array $list ) {
		$groups = array();
		foreach ( $list as $o ) {
			if ( ! is_array( $o ) || empty( $o['name'] ) || empty( $o['type'] ) ) {
				continue;
			}
			$title = ! empty( $o['group_name'] ) ? $o['group_name'] : __( 'Custom Fields', 'snn' );
			// Fields of one old group could sit in different places: each set of places is a group of its own.
			$places = array( 'types' => array_values( (array) ( $o['post_type'] ?? array() ) ), 'taxes' => array_values( (array) ( $o['taxonomies'] ?? array() ) ), 'users' => ! empty( $o['author'] ), 'options' => ! empty( $o['options_page'] ) );
			$key    = $title . wp_json_encode( $places );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'id' => '', 'title' => $title, 'places' => $places, 'fields' => array() );
			}
			$label = ! empty( $o['label'] ) ? $o['label'] : ucwords( str_replace( '_', ' ', $o['name'] ) );
			$f     = array( 'label' => $label, 'name' => $o['name'], 'type' => self::OLD_TYPES[ $o['type'] ] ?? 'text', 'width' => ! empty( $o['column_width'] ) ? (int) $o['column_width'] : 100, 'help' => $o['description'] ?? '', 'required' => ! empty( $o['required'] ), 'list' => ! empty( $o['quick_edit'] ), 'choices' => implode( "\n", array_map( fn( $l ) => implode( ' : ', array_map( 'trim', explode( ':', $l, 2 ) ) ), explode( "\n", (string) ( $o['choices'] ?? '' ) ) ) ) );
			if ( 'radio' === $o['type'] ) {
				$f['look'] = 'buttons';
			}
			if ( 'date' === $o['type'] ) {
				$f['was_format'] = $o['date_format'] ?? 'YYYY-MM-DD';
				$f['format']     = self::OLD_DATES[ $f['was_format'] ] ?? '';
			}
			if ( 'double_text' === $o['type'] || 'double_textarea' === $o['type'] ) {
				$sub         = 'double_text' === $o['type'] ? 'text' : 'textarea';
				$f['type']   = 'rows';
				$f['fields'] = array( array( 'label' => __( 'First', 'snn' ), 'name' => 'first', 'type' => $sub, 'width' => 50 ), array( 'label' => __( 'Second', 'snn' ), 'name' => 'second', 'type' => $sub, 'width' => 50 ) );
			} elseif ( ! empty( $o['repeater'] ) && 'media' === $o['type'] ) {
				$f['type'] = 'gallery';
			} elseif ( ! empty( $o['repeater'] ) ) {
				$f['fields'] = array( array( 'name' => 'value', 'width' => 100 ) + $f );
				$f['type']   = 'rows';
			}
			$groups[ $key ]['fields'][] = $f;
		}
		$out = array();
		$ids = array();
		foreach ( $groups as $g ) {
			$g    = self::clean_group( $g );
			$base = '' !== $g['id'] ? $g['id'] : 'group';
			for ( $n = 2, $g['id'] = $base; isset( $ids[ $g['id'] ] ); $n++ ) {
				$g['id'] = $base . '_' . $n;
			}
			$ids[ $g['id'] ] = 1;
			$out[]           = $g;
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Values
	 * ---------------------------------------------------------------- */

	/** What is stored, '' when nothing is. */
	private static function raw( $kind, $id, $name ) {
		if ( 'option' === $kind ) {
			$v = get_option( 'snn_opt_' . $name, '' );
			return false === $v ? '' : apply_filters( 'snn_fields_option', $v, $name ); // SNN Translate puts the visitor's language in.
		}
		return $id ? get_metadata( $kind, $id, $name, true ) : '';
	}

	private static function write( $kind, $id, $name, $value ) {
		$empty = '' === $value || array() === $value;
		if ( 'option' === $kind ) {
			$empty ? delete_option( 'snn_opt_' . $name ) : update_option( 'snn_opt_' . $name, $value );
		} elseif ( $empty ) {
			delete_metadata( $kind, $id, $name );
		} else {
			update_metadata( $kind, $id, $name, wp_slash( $value ) );
		}
	}

	/** The value of a field in its shape of today, also when the older version saved it. */
	public static function get( $kind, $id, array $f ) {
		$v = self::raw( $kind, $id, $f['name'] );
		if ( 'map' === $f['type'] && ! is_array( $v ) ) {
			$lat = self::raw( $kind, $id, 'location_latitude' );
			$v   = '' !== $lat ? array( 'address' => '', 'lat' => $lat, 'lng' => self::raw( $kind, $id, 'location_longitude' ) ) : '';
		}
		return self::shape( $f, $v );
	}

	private static function shape( array $f, $v ) {
		if ( '' === $v || null === $v || array() === $v ) {
			return in_array( $f['type'], array( 'gallery', 'related', 'choices', 'rows' ), true ) ? array() : '';
		}
		$media = fn( $x ) => is_numeric( $x ) ? (int) $x : (int) attachment_url_to_postid( (string) $x );
		switch ( $f['type'] ) {
			case 'date':
				$v = is_array( $v ) ? (string) reset( $v ) : (string) $v;
				if ( preg_match( '/^\d{4}-\d\d-\d\d/', $v ) ) {
					return substr( $v, 0, 10 );
				}
				foreach ( array_unique( array_filter( array( self::OLD_DATES[ $f['was_format'] ?? '' ] ?? '', 'd.m.Y', 'd-m-Y', 'Ymd' ) ) ) as $format ) {
					$d = DateTimeImmutable::createFromFormat( '!' . $format, $v );
					if ( $d && $d->format( $format ) === $v ) {
						return $d->format( 'Y-m-d' );
					}
				}
				return '';
			case 'image':
			case 'file':
				return $media( is_array( $v ) ? reset( $v ) : $v ) ?: '';
			case 'gallery':
				return array_values( array_filter( array_map( $media, (array) $v ) ) );
			case 'related':
				return array_values( array_filter( array_map( 'absint', (array) $v ) ) );
			case 'choices':
				return array_values( array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) );
			case 'link':
				return is_array( $v ) ? $v + array( 'url' => '', 'text' => '', 'tab' => false ) : array( 'url' => (string) $v, 'text' => '', 'tab' => false );
			case 'map':
				return is_array( $v ) ? $v + array( 'address' => '', 'lat' => '', 'lng' => '' ) : '';
			case 'rows':
				$subs = $f['fields'] ?? array();
				$list = (array) $v;
				if ( 2 === count( $subs ) && 'first' === $subs[0]['name'] && isset( $list[0], $list[1] ) && is_scalar( $list[0] ) && is_scalar( $list[1] ) ) {
					$list = array( $list ); // One pair, not a list of pairs.
				}
				$out = array();
				foreach ( array_values( $list ) as $i => $row ) {
					if ( ! is_array( $row ) || isset( $row[0] ) ) { // A plain list or pairs without names, from the older version.
						$parts = array_values( (array) $row );
						$row   = array();
						foreach ( $subs as $n => $s ) {
							$row[ $s['name'] ] = $parts[ $n ] ?? '';
						}
					}
					$new = array( '_id' => (string) ( $row['_id'] ?? $i ) );
					foreach ( $subs as $s ) {
						$new[ $s['name'] ] = self::shape( $s, $row[ $s['name'] ] ?? '' );
					}
					$out[] = $new;
				}
				return $out;
		}
		return is_scalar( $v ) ? (string) $v : '';
	}

	/** The choices of a field: value => label. "a : b" stores a and shows b. */
	public static function choices( array $f ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) ( $f['choices'] ?? '' ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$at = strpos( $line, ' : ' );
			$k  = $at ? trim( substr( $line, 0, $at ) ) : $line;
			$out[ $k ] = $at ? trim( substr( $line, $at + 3 ) ) : $line;
		}
		return $out;
	}

	/**
	 * A value as it may be stored: '' or array() when empty, a WP_Error with the right form when it does not fit.
	 */
	public static function clean( array $f, $v ) {
		$bad = fn( $how ) => new WP_Error( 'snn_field_value', $f['name'] . ': ' . $how );
		if ( null === $v || '' === $v || array() === $v ) {
			return '';
		}
		$many = in_array( $f['type'], array( 'choices', 'gallery', 'related', 'rows', 'link', 'map' ), true );
		if ( ! $many && ! is_scalar( $v ) ) {
			return $bad( 'one value, not a list' );
		}
		switch ( $f['type'] ) {
			case 'textarea':
			case 'rich':
				$v = wp_kses_post( (string) $v );
				return '' === trim( str_replace( array( '&nbsp;', '<br>', '<p>', '</p>' ), '', $v ) ) ? '' : $v;
			case 'number':
				$v = str_replace( ' ', '', trim( (string) $v ) );
				return is_numeric( $v ) ? $v : $bad( 'a number such as 18 or 18.50' );
			case 'email':
				$mail = sanitize_email( (string) $v );
				return '' !== $mail ? $mail : $bad( 'an email address' );
			case 'toggle':
				return in_array( $v, array( true, 1, '1', 'true' ), true ) ? '1' : '0';
			case 'choice':
				$all = self::choices( $f );
				return isset( $all[ (string) $v ] ) ? (string) $v : $bad( 'one of: ' . implode( ', ', array_keys( $all ) ) );
			case 'choices':
				$all = self::choices( $f );
				$v   = array_values( array_unique( array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) ) );
				return array_diff( $v, array_map( 'strval', array_keys( $all ) ) ) ? $bad( 'a list of: ' . implode( ', ', array_keys( $all ) ) ) : $v;
			case 'date':
				return preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', (string) $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? (string) $v : $bad( 'a date such as 2027-02-20' );
			case 'time':
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d/', (string) $v, $m ) ? $m[0] : $bad( 'a time such as 18:30' );
			case 'datetime':
				return preg_match( '/^(\d{4})-(\d\d)-(\d\d)[T ](([01]\d|2[0-3]):[0-5]\d)/', (string) $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "$m[1]-$m[2]-$m[3] $m[4]" : $bad( 'date and time such as 2027-02-20 18:30' );
			case 'color':
				$hex = sanitize_hex_color( (string) $v );
				return $hex ? $hex : $bad( 'a colour such as #3858e9' );
			case 'image':
			case 'file':
				$ok = 'attachment' === get_post_type( (int) $v ) && ( 'file' === $f['type'] || wp_attachment_is_image( (int) $v ) );
				return $ok ? (int) $v : $bad( 'the id of a ' . ( 'file' === $f['type'] ? 'file' : 'picture' ) . ' in the media library' );
			case 'gallery':
				$v = array_values( array_map( 'absint', array_filter( (array) $v, 'is_scalar' ) ) );
				return count( array_filter( $v, 'wp_attachment_is_image' ) ) === count( $v ) ? $v : $bad( 'a list of ids of pictures in the media library' );
			case 'related':
				$v = array_values( array_unique( array_filter( array_map( 'absint', array_filter( (array) $v, 'is_scalar' ) ) ) ) );
				foreach ( $v as $id ) {
					if ( get_post_type( $id ) !== $f['target'] ) {
						return $bad( 'a list of ids of the post type ' . $f['target'] );
					}
				}
				return array_map( 'strval', $v ); // As text: "12" can be found in the stored list, for the way back.
			case 'link':
				$v   = is_array( $v ) ? $v : array( 'url' => $v );
				$url = esc_url_raw( trim( (string) ( is_scalar( $v['url'] ?? '' ) ? ( $v['url'] ?? '' ) : '' ) ) );
				return '' === $url ? '' : array( 'url' => $url, 'text' => self::line( $v['text'] ?? '' ), 'tab' => ! empty( $v['tab'] ) );
			case 'map':
				if ( ! is_array( $v ) ) {
					return $bad( '{"address": "...", "lat": 52.52, "lng": 13.4}' );
				}
				$lat = $v['lat'] ?? '';
				$lng = $v['lng'] ?? '';
				if ( '' === $lat && '' === $lng && '' === trim( (string) ( $v['address'] ?? '' ) ) ) {
					return '';
				}
				if ( ( '' !== $lat || '' !== $lng ) && ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( $lat ) > 90 || abs( $lng ) > 180 ) ) {
					return $bad( 'lat from -90 to 90 and lng from -180 to 180' );
				}
				return array( 'address' => self::line( $v['address'] ?? '' ), 'lat' => '' === $lat ? '' : (string) (float) $lat, 'lng' => '' === $lng ? '' : (string) (float) $lng );
			case 'rows':
				if ( ! is_array( $v ) ) {
					return $bad( 'a list of rows' );
				}
				$out = array();
				$ids = array();
				foreach ( array_values( $v ) as $n => $row ) {
					if ( ! is_array( $row ) ) {
						return $bad( 'each row is an object with ' . implode( ', ', array_column( $f['fields'], 'name' ) ) );
					}
					$new = array();
					foreach ( $f['fields'] as $s ) {
						$one = self::clean( $s, $row[ $s['name'] ] ?? '' );
						if ( is_wp_error( $one ) ) {
							return $bad( 'row ' . ( $n + 1 ) . ', ' . $one->get_error_message() );
						}
						if ( '' !== $one ) {
							$new[ $s['name'] ] = $one;
						}
					}
					if ( ! array_filter( $new, fn( $x ) => '0' !== $x ) ) {
						continue; // Nothing filled in.
					}
					$id = preg_match( '/^[a-z0-9]{1,16}$/', (string) ( is_scalar( $row['_id'] ?? '' ) ? ( $row['_id'] ?? '' ) : '' ) ) ? (string) $row['_id'] : '';
					while ( '' === $id || isset( $ids[ $id ] ) ) {
						$id = strtolower( wp_generate_password( 6, false ) );
					}
					$ids[ $id ] = 1;
					$out[]      = array( '_id' => $id ) + $new;
				}
				return $out;
		}
		return sanitize_text_field( (string) $v );
	}

	/**
	 * Saves values by field name. Only names that are sent change. With $strict a wrong value stops everything;
	 * else that field keeps what it had.
	 *
	 * @return array|WP_Error the names saved.
	 */
	public static function save( $kind, $id, $sub, array $values, $strict = false, $groups = null ) {
		$write = array();
		$wrong = array();
		foreach ( null === $groups ? self::groups_for( $kind, $sub ) : $groups as $g ) {
			foreach ( $g['fields'] as $f ) {
				if ( 'note' === $f['type'] || ! array_key_exists( $f['name'], $values ) ) {
					continue;
				}
				$v = self::clean( $f, $values[ $f['name'] ] );
				if ( is_wp_error( $v ) ) {
					$wrong[] = $v->get_error_message();
				} else {
					$write[ $f['name'] ] = $v;
				}
			}
		}
		if ( $strict ) {
			$unknown = array_diff( array_keys( $values ), array_keys( $write ) );
			$wrong   = $wrong ? $wrong : array_map( fn( $n ) => $n . ': there is no such field here', array_values( $unknown ) );
			if ( $wrong ) {
				return new WP_Error( 'snn_field_values', implode( '. ', $wrong ) . '. Nothing was saved.', array( 'status' => 400 ) );
			}
		}
		foreach ( $write as $name => $v ) {
			self::write( $kind, $id, $name, $v );
		}
		return array_keys( $write );
	}

	/** The fields belong to the revisions of their posts. They are not in the REST API: there everybody could read them. */
	public static function register() {
		foreach ( self::groups() as $g ) {
			foreach ( $g['places']['types'] as $type ) {
				if ( ! post_type_exists( $type ) || ! post_type_supports( $type, 'revisions' ) ) {
					continue;
				}
				foreach ( $g['fields'] as $f ) {
					if ( 'note' !== $f['type'] && ! registered_meta_key_exists( 'post', $f['name'], $type ) ) {
						$kind = in_array( $f['type'], array( 'choices', 'gallery', 'related', 'rows', 'link', 'map' ), true ) ? 'array' : 'string';
						register_post_meta( $type, $f['name'], array( 'type' => $kind, 'single' => true, 'show_in_rest' => false, 'revisions_enabled' => true ) );
					}
				}
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Showing values: {cf_name}, {option:name}, {term_meta:name}, {author_meta:name}, {row:name}
	 * ---------------------------------------------------------------- */

	/**
	 * A value as text: array( text, is_html ). $arg is what stands after the name: a date format, a picture size,
	 * or a part (alt, text, address, value ...).
	 */
	public static function show( array $f, $v, $arg = '' ) {
		$text = array( '', false );
		if ( '' === $v || array() === $v || null === $v ) {
			return $text;
		}
		switch ( $f['type'] ) {
			case 'rich':
				return array( wpautop( wp_kses_post( $v ) ), true );
			case 'textarea':
				return array( nl2br( wp_kses_post( $v ) ), true );
			case 'number':
				return array( 'unit' === $arg ? trim( $v . ' ' . ( $f['unit'] ?? '' ) ) : ( ctype_digit( $arg ) ? number_format_i18n( (float) $v, (int) $arg ) : $v ), false );
			case 'toggle':
				return array( '1' === $v ? __( 'Yes', 'snn' ) : '', false );
			case 'choice':
				return array( 'value' === $arg ? $v : ( self::choices( $f )[ $v ] ?? $v ), false );
			case 'choices':
				$all = self::choices( $f );
				return array( implode( ', ', array_map( fn( $x ) => 'value' === $arg ? $x : ( $all[ $x ] ?? $x ), $v ) ), false );
			case 'date':
			case 'time':
			case 'datetime':
				$d      = date_create_immutable( 'time' === $f['type'] ? '2027-01-01 ' . $v : $v, wp_timezone() );
				$format = '' !== $arg ? $arg : ( $f['format'] ?? '' );
				if ( '' === $format ) {
					$format = implode( ' ', array_filter( array( 'time' === $f['type'] ? '' : get_option( 'date_format' ), 'date' === $f['type'] ? '' : get_option( 'time_format' ) ) ) );
				}
				return array( $d ? wp_date( $format, $d->getTimestamp() ) : '', false );
			case 'image':
			case 'file':
				return array( self::media( (int) $v, $arg, 'image' === $f['type'] ), false );
			case 'link':
				if ( 'link' === $arg ) {
					return array( '<a href="' . esc_url( $v['url'] ) . '"' . ( $v['tab'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( '' !== $v['text'] ? $v['text'] : $v['url'] ) . '</a>', true );
				}
				return array( 'text' === $arg ? ( '' !== $v['text'] ? $v['text'] : $v['url'] ) : $v['url'], false );
			case 'map':
				return array( in_array( $arg, array( 'lat', 'lng' ), true ) ? $v[ $arg ] : $v['address'], false );
			case 'related':
				$posts = self::visible( $v );
				return array( 'count' === $arg ? (string) count( $posts ) : implode( ', ', array_map( 'get_the_title', $posts ) ), 'count' !== $arg );
			case 'gallery':
			case 'rows':
				return array( 'count' === $arg ? (string) count( $v ) : '', false );
		}
		return array( (string) $v, false );
	}

	private static function media( $id, $arg, $image ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		switch ( $arg ) {
			case 'id':
				return (string) $id;
			case 'alt':
				return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			case 'caption':
				return $post->post_excerpt;
			case 'title':
				return $post->post_title;
			case 'filename':
				return wp_basename( (string) get_attached_file( $id ) );
		}
		return (string) ( $image ? wp_get_attachment_image_url( $id, '' !== $arg ? $arg : 'full' ) : wp_get_attachment_url( $id ) );
	}

	/** The posts of a list that visitors may see, in its order. */
	private static function visible( array $ids ) {
		return array_values( array_filter( array_map( 'get_post', $ids ), fn( $p ) => $p && 'publish' === $p->post_status && is_post_type_viewable( $p->post_type ) ) );
	}

	/** The answer to a tag, or null when no field of that name is here. $rest: "name" or "name:part". */
	public static function tag( $kind, $rest, $id = 0, $sub = '' ) {
		list( $name, $arg ) = array_pad( explode( ':', (string) $rest, 2 ), 2, '' );
		$f = self::find( $kind, trim( $name ), $sub );
		return $f ? self::show( $f, self::get( $kind, $id, $f ), trim( $arg ) ) : null;
	}

	/** {row:name} and {row:name:part}: the entry the loop shows. */
	public static function row_tag( $rest ) {
		$row = end( self::$rows );
		if ( ! $row ) {
			return array( '', false );
		}
		list( $name, $arg ) = array_pad( explode( ':', (string) $rest, 2 ), 2, '' );
		if ( isset( $row['image'] ) ) {
			return array( self::media( $row['image'], 'url' === $name ? $arg : $name, true ), false );
		}
		foreach ( $row['fields'] as $f ) {
			if ( $f['name'] === $name ) {
				return self::show( $f, $row['values'][ $name ] ?? '', $arg );
			}
		}
		return array( '', false );
	}

	/** Runs a callback for one entry of a loop. */
	public static function with_row( array $row, callable $fn ) {
		self::$rows[] = $row;
		try {
			return $fn();
		} finally {
			array_pop( self::$rows );
		}
	}

	/**
	 * What a loop over a field shows: array( posts ) or array( rows ), and found. $key is "post:program",
	 * "option:opening_hours", "term:…", "author:…", or "back:speakers", the posts that chose this one.
	 */
	public static function loop( $key, $post_id, $term = null ) {
		$none = array( 'posts' => array(), 'found' => 0 );
		list( $kind, $name ) = array_pad( explode( ':', (string) $key, 2 ), 2, '' );
		$post = $post_id ? get_post( $post_id ) : null;
		if ( 'back' === $kind ) {
			$types = array();
			foreach ( self::groups() as $g ) {
				foreach ( $g['fields'] as $f ) {
					if ( $post && $f['name'] === $name && 'related' === $f['type'] && $f['target'] === $post->post_type ) {
						$types = array_merge( $types, $g['places']['types'] );
					}
				}
			}
			$types = array_values( array_filter( array_unique( $types ), array( 'SNN_Query_Loop', 'allowed_post_type' ) ) );
			$posts = $types ? get_posts( array( 'post_type' => $types, 'numberposts' => 100, 'meta_query' => array( array( 'key' => $name, 'value' => '"' . $post->ID . '"', 'compare' => 'LIKE' ) ) ) ) : array();
			return array( 'posts' => $posts, 'found' => count( $posts ) );
		}
		$where = array( 'post' => array( $post ? $post->ID : 0, $post ? $post->post_type : '' ), 'term' => array( $term ? $term->term_id : 0, $term ? $term->taxonomy : '' ), 'author' => array( $post ? (int) $post->post_author : 0, '' ), 'option' => array( 0, '' ) );
		if ( ! isset( $where[ $kind ] ) ) {
			return $none;
		}
		$at = 'author' === $kind ? 'user' : $kind;
		$f  = self::find( $at, $name, $where[ $kind ][1] );
		if ( ! $f || ! in_array( $f['type'], self::LOOPS, true ) ) {
			return $none;
		}
		$v = self::get( $at, $where[ $kind ][0], $f );
		if ( 'related' === $f['type'] ) {
			$posts = self::visible( $v );
			return array( 'posts' => $posts, 'found' => count( $posts ) );
		}
		$rows = 'gallery' === $f['type'] ? array_map( fn( $id ) => array( 'image' => $id ), array_values( array_filter( $v, 'wp_attachment_is_image' ) ) ) : array_map( fn( $r ) => array( 'fields' => $f['fields'], 'values' => $r ), $v );
		return array( 'rows' => $rows, 'found' => count( $rows ) );
	}

	/** The formats offered for dates and times: format => how it looks. */
	public static function formats( $type ) {
		$list = array( 'date' => array( 'j. F Y', 'd.m.Y', 'l, j. F', 'M j, Y', 'Y' ), 'time' => array( 'H:i', 'g:i a' ), 'datetime' => array( 'j. F Y, H:i', 'd.m.Y H:i', 'M j, Y g:i a' ) );
		$at   = date_create_immutable( '2027-02-20 18:30', wp_timezone() )->getTimestamp();
		$out  = array();
		foreach ( $list[ $type ] ?? array() as $format ) {
			$out[ $format ] = wp_date( $format, $at );
		}
		return $out;
	}

	/** For the block editor: the fields as tags, in groups, and the fields a loop can run through. */
	public static function for_editor() {
		$out = array( 'groups' => array(), 'tags' => array(), 'loops' => array() );
		$img = array( array( 'row:url', __( 'Image address', 'snn' ) ), array( 'row:alt', __( 'Alternative text', 'snn' ) ), array( 'row:caption', __( 'Caption', 'snn' ) ) );
		foreach ( self::groups() as $g ) {
			$ways = array_filter( array( 'post' => $g['places']['types'] ? 'cf_' : '', 'option' => $g['places']['options'] ? 'option:' : '', 'term' => $g['places']['taxes'] ? 'term_meta:' : '', 'author' => $g['places']['users'] ? 'author_meta:' : '' ) );
			$also = array( 'option' => __( 'options page', 'snn' ), 'term' => __( 'category', 'snn' ), 'author' => __( 'author', 'snn' ) );
			foreach ( $ways as $kind => $before ) {
				$key   = 'fields_' . $g['id'] . '_' . $kind;
				$title = $g['title'] . ( isset( $also[ $kind ] ) ? ' (' . $also[ $kind ] . ')' : '' );
				foreach ( $g['fields'] as $f ) {
					if ( in_array( $f['type'], self::LOOPS, true ) ) {
						$inner = 'gallery' === $f['type'] ? $img : ( 'rows' === $f['type'] ? array_map( fn( $s ) => array( 'row:' . $s['name'], $s['label'] ), $f['fields'] ) : array() );
						$out['loops'][] = array( 'value' => $kind . ':' . $f['name'], 'label' => $f['label'] . ' · ' . $title, 'type' => $f['type'], 'inner' => $inner );
						if ( 'related' === $f['type'] && 'post' === $kind ) {
							$from = implode( ', ', array_map( fn( $t ) => get_post_type_object( $t )->labels->name ?? $t, $g['places']['types'] ) );
							/* translators: 1: names of post types, 2: label of a field */
							$out['loops'][] = array( 'value' => 'back:' . $f['name'], 'label' => sprintf( __( '%1$s that chose this one (%2$s)', 'snn' ), $from, $f['label'] ), 'type' => 'related', 'inner' => array() );
						}
					} elseif ( 'note' !== $f['type'] && ! ( 'cf_' === $before && strpos( $f['name'], '-' ) ) ) {
						$out['groups'][ $key ] = $title;
						$parts = array( 'image' => 'alt', 'link' => 'text', 'number' => empty( $f['unit'] ) ? '' : 'unit' )[ $f['type'] ] ?? '';
						$tag   = $before . $f['name'];
						$more  = self::formats( $f['type'] );
						$out['tags'][] = array( 'key' => $tag, 'name' => $tag, 'group' => $key, 'label' => $f['label'], 'hint' => '', 'formats' => $more ? array_map( fn( $k, $l ) => array( $tag . ':' . $k, $l ), array_keys( $more ), $more ) : ( $parts ? array( array( $tag . ':' . $parts, array( 'alt' => __( 'Alternative text', 'snn' ), 'text' => __( 'Text of the link', 'snn' ), 'unit' => __( 'With unit', 'snn' ) )[ $parts ] ) ) : array() ) );
					}
				}
			}
		}
		return $out;
	}
}

SNN_Fields::init();
require_once __DIR__ . '/forms.php';
require_once __DIR__ . '/admin.php';
