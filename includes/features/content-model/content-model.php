<?php
/**
 * Post types and taxonomies made on this site. docs/post-types.md
 *
 *   names.php          reserved names; what moves along with a new slug
 *   content-model.php  reading, checking and saving (the page, MCP and the import of custom fields all come through here), registering
 *   history.php        what the settings history needs to know: differences, and taking changes back
 *   admin.php          SNN Settings → Post Types & Taxonomies
 *
 * Stored in two options, snn_custom_post_types and snn_taxonomies, in the form older versions use (name, slug, private,
 * dashicon …) with new keys beside them: singular, rewrite, active. A list without the new keys works as before.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/names.php';

class SNN_Content_Model {

	const TYPES = 'snn_custom_post_types';
	const TAXES = 'snn_taxonomies';

	const SUPPORTS = array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'comments', 'notes', 'revisions', 'custom-fields', 'page-attributes' );

	/** Arguments: name => array( for a new one, for a stored row of an older version that does not say ). public is stored turned round, as private. */
	const TYPE_ARGS = array(
		'public'            => array( true, true ),
		'has_archive'       => array( true, true ),
		'hierarchical'      => array( false, true ),
		'show_ui'           => array( true, true ),
		'show_in_menu'      => array( true, true ),
		'show_in_nav_menus' => array( true, true ),
		'show_in_rest'      => array( true, true ),
		'show_order'        => array( false, false ),
	);
	const TAX_ARGS  = array(
		'hierarchical'      => array( true, false ),
		'public'            => array( true, true ),
		'show_admin_column' => array( true, false ),
		'show_in_rest'      => array( true, true ),
	);
	const NEW_SUPPORTS = array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/* ------------------------------------------------------------------
	 * Reading
	 * ---------------------------------------------------------------- */

	/** The post types: list of array( slug, plural, singular, icon, rewrite, active, supports, args ). */
	public static function types() {
		return array_map( array( __CLASS__, 'read_type' ), self::rows( self::TYPES ) );
	}

	/** The taxonomies: list of array( slug, plural, singular, rewrite, active, post_types, args ). */
	public static function taxes() {
		return array_map( array( __CLASS__, 'read_tax' ), self::rows( self::TAXES ) );
	}

	public static function rows( $option ) {
		return array_values( array_filter( (array) get_option( $option, array() ), fn( $r ) => is_array( $r ) && '' !== (string) ( $r['slug'] ?? '' ) ) );
	}

	private static function flag( array $row, $key, $default ) {
		return isset( $row[ $key ] ) && '' !== $row[ $key ] ? (bool) $row[ $key ] : $default;
	}

	public static function read_type( array $row ) {
		$name = (string) ( $row['name'] ?? $row['slug'] );
		$slug = substr( (string) $row['slug'], 0, 20 );
		$args = array();
		foreach ( self::TYPE_ARGS as $key => $default ) {
			$args[ $key ] = 'public' === $key ? empty( $row['private'] ) : self::flag( $row, $key, $default[1] );
		}
		return array(
			'slug'     => $slug,
			'plural'   => $name,
			'singular' => '' !== (string) ( $row['singular'] ?? '' ) ? (string) $row['singular'] : $name,
			'icon'     => preg_replace( '/^dashicons-/', '', (string) ( $row['dashicon'] ?? '' ) ) ?: 'admin-page',
			'rewrite'  => '' !== (string) ( $row['rewrite'] ?? '' ) ? (string) $row['rewrite'] : $slug,
			'active'   => self::flag( $row, 'active', true ),
			'supports' => is_array( $row['supports'] ?? null ) ? array_values( array_intersect( self::SUPPORTS, $row['supports'] ) ) : array_values( array_diff( self::SUPPORTS, array( 'notes' ) ) ),
			'args'     => $args,
		);
	}

	public static function read_tax( array $row ) {
		$name = (string) ( $row['name'] ?? $row['slug'] );
		$args = array();
		foreach ( self::TAX_ARGS as $key => $default ) {
			$args[ $key ] = self::flag( $row, 'show_admin_column' === $key ? 'add_columns' : $key, $default[1] );
		}
		return array(
			'slug'       => (string) $row['slug'],
			'plural'     => $name,
			'singular'   => '' !== (string) ( $row['singular'] ?? '' ) ? (string) $row['singular'] : $name,
			'rewrite'    => '' !== (string) ( $row['rewrite'] ?? '' ) ? (string) $row['rewrite'] : (string) $row['slug'],
			'active'     => self::flag( $row, 'active', true ),
			'post_types' => array_values( array_filter( (array) ( $row['post_types'] ?? array() ), 'is_string' ) ),
			'args'       => $args,
		);
	}

	private static function store( array $r, $tax ) {
		$out = array( 'name' => $r['plural'], 'singular' => $r['singular'], 'slug' => $r['slug'], 'rewrite' => $r['rewrite'], 'active' => (int) $r['active'] );
		if ( $tax ) {
			$out['post_types']  = $r['post_types'];
			$out['add_columns'] = (int) $r['args']['show_admin_column'];
			unset( $r['args']['show_admin_column'] );
		} else {
			$out['dashicon'] = 'dashicons-' . $r['icon'];
			$out['supports'] = $r['supports'];
			$out['private']  = $r['args']['public'] ? 0 : 1;
			unset( $r['args']['public'] );
		}
		return $out + array_map( 'intval', $r['args'] );
	}

	/** Changes with every change of the two lists: a page that was open meanwhile notices. */
	public static function digest() {
		return substr( sha1( (string) wp_json_encode( array( get_option( self::TYPES, array() ), get_option( self::TAXES, array() ) ) ) ), 0, 16 );
	}

	/** How many posts or terms there are, also of types that are not registered: slug => number. */
	public static function counts( $kind ) {
		global $wpdb;
		$rows = 'types' === $kind
			? $wpdb->get_results( "SELECT post_type AS s, COUNT(*) AS n FROM $wpdb->posts WHERE post_status NOT IN ('auto-draft', 'trash') GROUP BY post_type" ) // phpcs:ignore WordPress.DB
			: $wpdb->get_results( "SELECT taxonomy AS s, COUNT(*) AS n FROM $wpdb->term_taxonomy GROUP BY taxonomy" ); // phpcs:ignore WordPress.DB
		return array_map( 'intval', array_column( $rows, 'n', 's' ) );
	}

	/** Ready starts: a post type with its taxonomy and fields. */
	public static function presets() {
		$own = array( 'supports' => array_merge( self::NEW_SUPPORTS, array( 'page-attributes' ) ), 'args' => array( 'show_order' => true ) );
		$f   = fn( $label, $name, $type, $more = array() ) => array( 'label' => $label, 'name' => $name, 'type' => $type ) + $more;
		return array(
			'events'       => array(
				'type'   => array( 'slug' => 'event', 'plural' => __( 'Events', 'snn' ), 'singular' => __( 'Event', 'snn' ), 'icon' => 'calendar-alt' ),
				'tax'    => array( 'slug' => 'event-type', 'plural' => __( 'Event Types', 'snn' ), 'singular' => __( 'Event Type', 'snn' ), 'terms' => array( __( 'Concert', 'snn' ), __( 'Workshop', 'snn' ), __( 'Talk', 'snn' ) ) ),
				'fields' => array( $f( __( 'Start', 'snn' ), 'start', 'datetime', array( 'width' => 50 ) ), $f( __( 'End', 'snn' ), 'end', 'datetime', array( 'width' => 50 ) ), $f( __( 'Place', 'snn' ), 'place', 'map' ), $f( __( 'Price', 'snn' ), 'price', 'number', array( 'width' => 50 ) ), $f( __( 'Ticket link', 'snn' ), 'ticket_link', 'link' ) ),
			),
			'team'         => array(
				'type'   => array( 'slug' => 'team-member', 'plural' => __( 'Team', 'snn' ), 'singular' => __( 'Team Member', 'snn' ), 'icon' => 'groups' ) + $own,
				'tax'    => array( 'slug' => 'department', 'plural' => __( 'Departments', 'snn' ), 'singular' => __( 'Department', 'snn' ), 'terms' => array( __( 'Management', 'snn' ), __( 'Sales', 'snn' ), __( 'Support', 'snn' ) ) ),
				'fields' => array( $f( __( 'Job title', 'snn' ), 'job_title', 'text' ), $f( __( 'Email', 'snn' ), 'email', 'email', array( 'width' => 50 ) ), $f( __( 'Phone', 'snn' ), 'phone', 'text', array( 'width' => 50 ) ), $f( __( 'Social links', 'snn' ), 'social_links', 'rows', array( 'fields' => array( $f( __( 'Link', 'snn' ), 'link', 'link' ) ) ) ) ),
			),
			'projects'     => array(
				'type'   => array( 'slug' => 'project', 'plural' => __( 'Projects', 'snn' ), 'singular' => __( 'Project', 'snn' ), 'icon' => 'portfolio' ) + $own,
				'tax'    => array( 'slug' => 'service', 'plural' => __( 'Services', 'snn' ), 'singular' => __( 'Service', 'snn' ), 'terms' => array( __( 'Web design', 'snn' ), __( 'Branding', 'snn' ), __( 'Photography', 'snn' ) ) ),
				'fields' => array( $f( __( 'Client', 'snn' ), 'client', 'text', array( 'width' => 50 ) ), $f( __( 'Year', 'snn' ), 'year', 'number', array( 'width' => 50 ) ), $f( __( 'Website', 'snn' ), 'website', 'link' ), $f( __( 'Gallery', 'snn' ), 'gallery', 'gallery' ) ),
			),
			'testimonials' => array(
				'type'   => array( 'slug' => 'testimonial', 'plural' => __( 'Testimonials', 'snn' ), 'singular' => __( 'Testimonial', 'snn' ), 'icon' => 'format-quote', 'supports' => $own['supports'], 'args' => array( 'show_order' => true, 'public' => false, 'has_archive' => false, 'show_in_nav_menus' => false ) ),
				'fields' => array( $f( __( 'Company', 'snn' ), 'company', 'text', array( 'width' => 50 ) ), $f( __( 'Position', 'snn' ), 'position', 'text', array( 'width' => 50 ) ), $f( __( 'Stars', 'snn' ), 'stars', 'number', array( 'width' => 50 ) ) ),
			),
		);
	}

	/* ------------------------------------------------------------------
	 * Checking
	 * ---------------------------------------------------------------- */

	public static function slug( $text ) {
		return sanitize_key( sanitize_title( remove_accents( (string) $text ) ) );
	}

	private static function path( $text ) {
		return implode( '/', array_filter( array_map( 'sanitize_title', explode( '/', (string) $text ) ), 'strlen' ) );
	}

	/** A row from outside in its clean form. Keys that are missing get the values of a new one. */
	public static function clean( $r, $tax ) {
		$r    = is_array( $r ) ? $r : array();
		$text = fn( $v ) => is_scalar( $v ) ? mb_substr( sanitize_text_field( (string) $v ), 0, 100 ) : '';
		$slug = self::slug( is_scalar( $r['slug'] ?? '' ) ? $r['slug'] ?? '' : '' );
		$path = self::path( is_scalar( $r['rewrite'] ?? '' ) ? $r['rewrite'] ?? '' : '' );
		$args = array();
		foreach ( $tax ? self::TAX_ARGS : self::TYPE_ARGS as $key => $default ) {
			$args[ $key ] = isset( $r['args'][ $key ] ) ? rest_sanitize_boolean( $r['args'][ $key ] ) : $default[0];
		}
		$out = array(
			'slug'     => $slug,
			'plural'   => $text( $r['plural'] ?? '' ),
			'singular' => $text( $r['singular'] ?? '' ),
			'rewrite'  => '' !== $path ? $path : $slug,
			'active'   => isset( $r['active'] ) ? rest_sanitize_boolean( $r['active'] ) : true,
			'args'     => $args,
		);
		if ( $tax ) {
			return $out + array( 'post_types' => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( (array) ( $r['post_types'] ?? array() ), 'is_string' ) ) ) ) ) );
		}
		$icon = preg_replace( '/^dashicons-/', '', (string) ( is_string( $r['icon'] ?? '' ) ? $r['icon'] ?? '' : '' ) );
		return $out + array(
			'icon'     => preg_match( '/^[a-z0-9-]+$/', $icon ) ? $icon : 'admin-post',
			'supports' => array_values( array_intersect( self::SUPPORTS, isset( $r['supports'] ) && is_array( $r['supports'] ) ? $r['supports'] : self::NEW_SUPPORTS ) ),
		);
	}

	/** The addresses post types and taxonomies of WordPress and plugins use: rewrite slug => slug. */
	private static function foreign_paths() {
		$own = array( array_column( self::rows( self::TYPES ), 'slug' ), array_column( self::rows( self::TAXES ), 'slug' ) );
		$out = array();
		foreach ( array( get_post_types( array( 'public' => true ), 'objects' ), get_taxonomies( array( 'public' => true ), 'objects' ) ) as $i => $list ) {
			foreach ( $list as $name => $o ) {
				if ( ! in_array( $name, $own[ $i ], true ) && ! empty( $o->rewrite['slug'] ) ) {
					$out[ trim( $o->rewrite['slug'], '/' ) ] = $name;
				}
			}
		}
		return $out;
	}

	/** What is wrong: "types.0.slug" => message. Rows are clean; was: the slugs they had. */
	private static function problems( array $types, array $taxes, array $was ) {
		$bad    = array();
		$before = array( 'types' => array_column( self::types(), null, 'slug' ), 'taxes' => array_column( self::taxes(), null, 'slug' ) );
		$paths  = array();
		$other  = self::foreign_paths();
		foreach ( array( 'types' => $types, 'taxes' => $taxes ) as $kind => $rows ) {
			$own  = array_map( 'strval', array_keys( $before[ $kind ] ) );
			$seen = array();
			foreach ( $rows as $i => $r ) {
				$at  = "$kind.$i.";
				$old = $before[ $kind ][ $was[ $kind ][ $i ] ] ?? null;
				if ( '' === $r['plural'] ) {
					$bad[ $at . 'plural' ] = __( 'Plural Label is required.', 'snn' );
				}
				if ( '' === $r['singular'] ) {
					$bad[ $at . 'singular' ] = __( 'Singular Label is required.', 'snn' );
				}
				$same = $old && $old['slug'] === $r['slug'];
				$text = $same && ! in_array( $r['slug'], $seen, true ) ? '' : snn_name_problem( $r['slug'], 'types' === $kind ? 20 : 32, $seen, array(), fn( $s ) => in_array( $s, $own, true ) || ( 'types' === $kind ? post_type_exists( $s ) : taxonomy_exists( $s ) ) );
				if ( '' !== $text ) {
					$bad[ $at . 'slug' ] = $text;
				}
				$seen[] = $r['slug'];
				if ( $r['active'] && $r['args']['public'] ) {
					$new = ! $old || $old['rewrite'] !== $r['rewrite'] || ! $old['active'] || ! $old['args']['public'];
					if ( $new && ( isset( $paths[ $r['rewrite'] ] ) || isset( $other[ $r['rewrite'] ] ) ) ) {
						/* translators: 1: address, 2: slug of a post type or taxonomy */
						$bad[ $at . 'rewrite' ] = sprintf( __( '/%1$s/ is already used by “%2$s”.', 'snn' ), $r['rewrite'], $paths[ $r['rewrite'] ] ?? $other[ $r['rewrite'] ] );
					}
					$paths[ $r['rewrite'] ] = $r['slug'];
				}
				if ( 'taxes' === $kind ) {
					$known = array_merge( array_column( $types, 'slug' ), $old['post_types'] ?? array() );
					$gone  = array_diff( array_map( 'strval', array_keys( $before['types'] ) ), array_column( $types, 'slug' ) );
					$wrong = array_filter( $r['post_types'], fn( $t ) => in_array( $t, $gone, true ) || ( ! in_array( $t, $known, true ) && ! post_type_exists( $t ) ) );
					if ( ! $r['post_types'] ) {
						$bad[ $at . 'post_types' ] = __( 'Select at least one post type.', 'snn' );
					} elseif ( $wrong ) {
						/* translators: %s: slugs */
						$bad[ $at . 'post_types' ] = sprintf( __( 'There is no post type “%s”.', 'snn' ), implode( ', ', $wrong ) );
					}
				}
			}
		}
		return $bad;
	}

	/* ------------------------------------------------------------------
	 * Saving
	 * ---------------------------------------------------------------- */

	/**
	 * Saves both lists. All or nothing.
	 *
	 * @param array $types Rows as types() gives them. was: the slug it had (its posts move along).
	 * @param array $taxes The same for taxonomies. terms: names of terms to add.
	 * @param array $more  convert: slug of a removed type => post type its posts get. presets: slug => array( preset, title )
	 *                     for a new type that takes the fields of a preset. dry_run: only check.
	 * @return true|WP_Error with data problems.
	 */
	public static function save( array $types, array $taxes, array $more = array() ) {
		global $wpdb;
		$old   = array( 'types' => self::types(), 'taxes' => self::taxes() );
		$clean = array();
		$was   = array();
		$terms = array();
		foreach ( array( 'types' => $types, 'taxes' => $taxes ) as $kind => $rows ) {
			$own            = array_column( $old[ $kind ], 'slug' );
			$clean[ $kind ] = array();
			$was[ $kind ]   = array();
			foreach ( array_values( $rows ) as $r ) {
				$c                = self::clean( $r, 'taxes' === $kind );
				$clean[ $kind ][] = $c;
				$from             = (string) ( $r['was'] ?? $c['slug'] );
				$was[ $kind ][]   = in_array( $from, $own, true ) ? $from : '';
				if ( 'taxes' === $kind && ! empty( $r['terms'] ) ) {
					$terms[ $c['slug'] ] = array_filter( array_map( fn( $t ) => is_scalar( $t ) ? sanitize_text_field( (string) $t ) : '', (array) $r['terms'] ), 'strlen' );
				}
			}
		}
		// A type that got another slug is still the same one for its taxonomies.
		$moved = array( 'types' => array(), 'taxes' => array() );
		foreach ( $was as $kind => $list ) {
			foreach ( $list as $i => $from ) {
				if ( '' !== $from && $from !== $clean[ $kind ][ $i ]['slug'] ) {
					$moved[ $kind ][ $from ] = $clean[ $kind ][ $i ]['slug'];
				}
			}
		}
		foreach ( $clean['taxes'] as $i => $t ) {
			$clean['taxes'][ $i ]['post_types'] = array_values( array_unique( array_map( fn( $s ) => $moved['types'][ $s ] ?? $s, $t['post_types'] ) ) );
		}
		$bad     = self::problems( $clean['types'], $clean['taxes'], $was );
		$convert = array();
		foreach ( (array) ( $more['convert'] ?? array() ) as $from => $to ) {
			$from = (string) $from;
			$to   = $moved['types'][ $to ] ?? sanitize_key( (string) $to );
			$gone = in_array( $from, array_column( $old['types'], 'slug' ), true ) && ! in_array( $from, $was['types'], true );
			$good = in_array( $to, array_column( $clean['types'], 'slug' ), true ) || ( post_type_exists( $to ) && ! in_array( $to, array_column( $old['types'], 'slug' ), true ) );
			if ( ! $gone || ! $good ) {
				$bad['convert'] = __( 'The posts cannot be converted to this post type.', 'snn' );
			}
			$convert[ $from ] = $to;
		}
		$groups  = array();
		$presets = self::presets();
		foreach ( class_exists( 'SNN_Fields' ) ? (array) ( $more['presets'] ?? array() ) : array() as $slug => $p ) {
			if ( ! empty( $presets[ $p['preset'] ?? '' ]['fields'] ) && in_array( (string) $slug, array_column( $clean['types'], 'slug' ), true ) ) {
				$i        = array_search( (string) $slug, array_column( $clean['types'], 'slug' ), true );
				$groups[] = array( 'title' => $clean['types'][ $i ]['singular'], 'icon' => $clean['types'][ $i ]['icon'], 'places' => array( 'types' => array( (string) $slug ) ), 'fields' => $presets[ $p['preset'] ]['fields'] );
			}
		}
		if ( $bad ) {
			return new WP_Error( 'snn_content_model', reset( $bad ), array( 'status' => 400, 'problems' => $bad ) );
		}
		if ( ! empty( $more['dry_run'] ) ) {
			return true;
		}

		foreach ( $moved['types'] as $from => $to ) {
			snn_rename_post_type( (string) $from, $to );
		}
		foreach ( $moved['taxes'] as $from => $to ) {
			snn_rename_taxonomy( (string) $from, $to );
		}
		foreach ( $convert as $from => $to ) {
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s", $from ) ) );
			self::convert( $ids, $from, $to );
		}
		update_option( self::TYPES, array_map( fn( $r ) => self::store( $r, false ), $clean['types'] ) );
		update_option( self::TAXES, array_map( fn( $r ) => self::store( $r, true ), $clean['taxes'] ) );
		if ( $groups ) {
			SNN_Fields::save_groups( array_merge( SNN_Fields::groups(), $groups ) );
		}
		self::forward( $old, $moved );
		self::register();
		foreach ( $terms as $tax => $names ) {
			foreach ( taxonomy_exists( $tax ) ? $names : array() as $name ) {
				if ( ! term_exists( $name, $tax ) ) {
					wp_insert_term( wp_slash( $name ), $tax );
				}
			}
		}
		return true;
	}

	/** Gives posts another post type, and writes it down for the history. */
	public static function convert( array $ids, $from, $to ) {
		global $wpdb;
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $some ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_type = %s WHERE post_type = %s AND ID IN (" . implode( ',', $some ) . ')', $to, $from ) ); // phpcs:ignore WordPress.DB
		}
		if ( $ids ) {
			SNN_Settings_History::move( 'content', array( 'convert', $from, $to, $ids ) );
			wp_cache_flush();
		}
	}

	/** Addresses that changed lead to the new ones, when Redirects is on. $old: the lists before; $moved: kind => old slug => new slug. */
	public static function forward( array $old, array $moved = array() ) {
		if ( ! class_exists( 'SNN_Redirects' ) || ! SNN_Redirects::settings()['auto'] ) {
			return;
		}
		$live  = fn( $r ) => $r && $r['active'] && $r['args']['public'];
		$now   = array( 'types' => array_column( self::types(), null, 'slug' ), 'taxes' => array_column( self::taxes(), null, 'slug' ) );
		$steps = array();
		foreach ( $old as $kind => $rows ) {
			foreach ( $rows as $r ) {
				$new = $now[ $kind ][ $moved[ $kind ][ $r['slug'] ] ?? $r['slug'] ] ?? null;
				if ( $live( $r ) && $live( $new ) && $new['rewrite'] !== $r['rewrite'] ) {
					$steps[ '/' . $r['rewrite'] ] = '/' . $new['rewrite'];
				}
			}
		}
		$used = array();
		foreach ( $now as $rows ) {
			foreach ( $rows as $r ) {
				if ( $live( $r ) ) {
					$used[ '/' . $r['rewrite'] . '/*' ] = 1;
				}
			}
		}
		if ( ! $steps ) {
			return;
		}
		foreach ( SNN_Redirects::all() as $rule ) {
			if ( isset( $used[ $rule['from'] ] ) ) {
				SNN_Redirects::delete( $rule['id'] ); // The address is in use again.
			} elseif ( isset( $steps[ preg_replace( '#/\*$#', '', $rule['to'] ) ] ) && '/*' === substr( $rule['to'], -2 ) ) {
				update_post_meta( $rule['id'], 'redirect_to', wp_slash( $steps[ substr( $rule['to'], 0, -2 ) ] . '/*' ) ); // No chain of redirects.
			}
		}
		SNN_Redirects::flush();
		foreach ( $steps as $from => $to ) {
			if ( ! isset( $used[ $from . '/*' ] ) ) {
				SNN_Redirects::save( $from . '/*', $to . '/*' );
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Registering
	 * ---------------------------------------------------------------- */

	public static function register() {
		foreach ( self::types() as $t ) {
			if ( $t['active'] ) {
				self::register_type( $t );
			} elseif ( post_type_exists( $t['slug'] ) ) {
				unregister_post_type( $t['slug'] );
			}
		}
		foreach ( self::taxes() as $t ) {
			$types = array_filter( $t['post_types'], 'post_type_exists' );
			if ( $t['active'] && $types ) {
				self::register_tax( $t, $types );
			}
		}
	}

	/** The names go through gettext with a context, so translation plugins find them and "Event" never meets a text of the theme. */
	private static function names( array $r, $context ) {
		// phpcs:disable WordPress.WP.I18n
		return array( _x( $r['plural'], $context, 'snn' ), _x( $r['singular'], $context, 'snn' ) );
		// phpcs:enable
	}

	private static function register_type( array $t ) {
		list( $many, $one ) = self::names( $t, 'SNN custom post type label' );
		$has                = array_fill_keys( array_diff( $t['supports'], array( 'notes' ) ), true );
		if ( isset( $has['editor'] ) && in_array( 'notes', $t['supports'], true ) ) {
			$has['editor'] = array( 'notes' => true );
		}
		$args = array_diff_key( $t['args'], array( 'show_order' => 1 ) );
		// A type with everything off would get title and editor back from WordPress: false says none.
		$supports = array();
		foreach ( $has as $name => $more ) {
			true === $more ? $supports[] = $name : $supports[ $name ] = $more;
		}
		register_post_type( $t['slug'], array(
			'labels'        => self::type_labels( $many, $one ),
			'has_archive'   => $args['public'] && $args['has_archive'],
			'show_in_menu'  => $args['show_ui'] && $args['show_in_menu'],
			'supports'      => $supports ? $supports : false,
			'menu_position' => 20,
			'menu_icon'     => 'dashicons-' . $t['icon'],
			'rewrite'       => array( 'slug' => $t['rewrite'] ),
		) + $args );
		if ( $t['args']['show_order'] ) {
			self::order_column( $t['slug'] );
		}
	}

	private static function type_labels( $many, $one ) {
		/* translators: %s: name of a post type, singular or plural */
		$l = fn( $text, $name ) => sprintf( $text, $name );
		return array(
			'name'                     => $many,
			'singular_name'            => $one,
			'menu_name'                => $many,
			'name_admin_bar'           => $one,
			/* translators: %s: name of a post type */
			'add_new'                  => $l( __( 'Add %s', 'snn' ), $one ),
			/* translators: %s: name of a post type */
			'add_new_item'             => $l( __( 'Add %s', 'snn' ), $one ),
			/* translators: %s: name */
			'edit_item'                => $l( __( 'Edit %s', 'snn' ), $one ),
			/* translators: %s: name of a post type */
			'new_item'                 => $l( __( 'New %s', 'snn' ), $one ),
			/* translators: %s: name of a post type */
			'view_item'                => $l( __( 'View %s', 'snn' ), $one ),
			/* translators: %s: name of a post type */
			'view_items'               => $l( __( 'View %s', 'snn' ), $many ),
			/* translators: %s: Taxonomy name. */
			'search_items'             => $l( __( 'Search %s', 'snn' ), $many ),
			/* translators: %s: name of a post type, plural */
			'not_found'                => $l( __( 'No %s found.', 'snn' ), $many ),
			/* translators: %s: name of a post type, plural */
			'not_found_in_trash'       => $l( __( 'No %s found in Trash.', 'snn' ), $many ),
			/* translators: %s: Taxonomy name. */
			'parent_item_colon'        => $l( __( 'Parent %s:', 'snn' ), $one ),
			/* translators: %s: Taxonomy name. */
			'all_items'                => $l( __( 'All %s', 'snn' ), $many ),
			'archives'                 => $many,
			/* translators: %s: name of a post type, plural */
			'items_list'               => $l( __( '%s list', 'snn' ), $many ),
			/* translators: %s: name of a post type */
			'item_published'           => $l( __( '%s published.', 'snn' ), $one ),
			/* translators: %s: name of a post type */
			'item_updated'             => $l( __( '%s updated.', 'snn' ), $one ),
		);
	}

	private static function register_tax( array $t, array $types ) {
		list( $many, $one ) = self::names( $t, 'SNN custom taxonomy label' );
		$l                  = 'sprintf';
		register_taxonomy( $t['slug'], array_values( $types ), array(
			'labels'  => array(
				'name'              => $many,
				'singular_name'     => $one,
				'menu_name'         => $many,
				/* translators: %s: Taxonomy name. */
				'search_items'      => $l( __( 'Search %s', 'snn' ), $many ),
				/* translators: %s: Taxonomy name. */
				'all_items'         => $l( __( 'All %s', 'snn' ), $many ),
				/* translators: %s: Taxonomy name. */
				'parent_item'       => $l( __( 'Parent %s', 'snn' ), $one ),
				/* translators: %s: Taxonomy name. */
				'parent_item_colon' => $l( __( 'Parent %s:', 'snn' ), $one ),
				/* translators: %s: Taxonomy name. */
				'edit_item'         => $l( __( 'Edit %s', 'snn' ), $one ),
				/* translators: %s: name */
				'view_item'         => $l( __( 'View %s', 'snn' ), $one ),
				/* translators: %s: Taxonomy name. */
				'update_item'       => $l( __( 'Update %s', 'snn' ), $one ),
				/* translators: %s: Taxonomy name. */
				'add_new_item'      => $l( __( 'Add %s', 'snn' ), $one ),
				/* translators: %s: Taxonomy name. */
				'new_item_name'     => $l( __( 'New %s Name', 'snn' ), $one ),
				/* translators: %s: name of a post type, plural */
				'not_found'         => $l( __( 'No %s found.', 'snn' ), $many ),
				/* translators: %s: name of a taxonomy, plural */
				'back_to_items'     => $l( __( '← Go to %s', 'snn' ), $many ),
			),
			'show_ui' => true,
			'rewrite' => array( 'slug' => $t['rewrite'] ),
		) + $t['args'] );
	}

	/** The column "Order" in the list of posts. */
	private static function order_column( $type ) {
		static $done = array();
		if ( isset( $done[ $type ] ) ) {
			return;
		}
		$done[ $type ] = 1;
		add_filter( "manage_{$type}_posts_columns", function ( $columns ) {
			$at = array_search( 'title', array_keys( $columns ), true );
			return false === $at ? $columns + array( 'menu_order' => __( 'Order', 'snn' ) ) : array_slice( $columns, 0, $at + 1, true ) + array( 'menu_order' => __( 'Order', 'snn' ) ) + $columns;
		} );
		add_action( "manage_{$type}_posts_custom_column", function ( $column, $id ) {
			if ( 'menu_order' === $column ) {
				echo (int) get_post_field( 'menu_order', $id );
			}
		}, 10, 2 );
		add_filter( "manage_edit-{$type}_sortable_columns", fn( $columns ) => $columns + array( 'menu_order' => 'menu_order' ) );
	}
}

/** Post types and taxonomies were two features. Once: what was switched off on its own stays off, now with its Active switch. */
( function () {
	if ( get_option( 'snn_content_model_merged' ) ) {
		return;
	}
	$off = (array) get_option( 'snn_disabled_features', array() );
	$no  = array( SNN_Content_Model::TYPES => in_array( 'snn-custom-post-types', $off, true ), SNN_Content_Model::TAXES => in_array( 'snn-taxonomies', $off, true ) );
	if ( 1 === count( array_filter( $no ) ) ) {
		$option = array_search( true, $no, true );
		$rows   = SNN_Content_Model::rows( $option );
		$rows && update_option( $option, array_map( fn( $r ) => array( 'active' => 0 ) + $r, $rows ) );
		$off = array_diff( $off, array( 'snn-custom-post-types' ) );
	}
	if ( array_filter( $no ) ) {
		update_option( 'snn_disabled_features', array_values( array_diff( $off, array( 'snn-taxonomies' ) ) ) );
	}
	update_option( 'snn_content_model_merged', 1, true );
} )();

require_once SNN_PATH . 'includes/features/history/history.php';
require_once __DIR__ . '/history.php';
