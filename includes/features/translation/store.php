<?php
/**
 * Documents and their translations. A document is a post ID, 'site' (name and tagline), 'terms' and 'menus' (lists.php), 'strings' (texts of the theme
 * and plugins found on translated pages) or a whole plugin or theme ('plugin-…', 'theme-…'), which bundles.php keeps.
 *
 * For each document and language there are two maps:
 *   work  key => array( h: hash of the source it translates, s: that source, t: translation, u: user, d: time,
 *         a: nobody has checked it (1 from AI, 2 from the memory, 3 by a translator, waits for a review),
 *         m: note of a reviewer, array( t: text, u: user, d: time ) )
 *   live  key => translation: what visitors see, written by publish()
 *   from  key => hash of the source each live translation was made from
 * A translation is outdated when the source's hash differs. Saving a page runs follow(): a block that got a new ID (a
 * copy placed before its original) keeps its live translation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Store {

	/** Option: the theme and plugin texts seen so far: key => array( domain, context, text ). */
	const FOUND     = 'snn_tr_found';
	const MAX_FOUND = 2000;
	/** Post meta: the words of a published translation, for searching. */
	const INDEX     = '_snn_trx_';

	public static function string_key( $domain, $context, $text ) {
		return md5( $domain . "\x04" . $context . "\x04" . $text );
	}

	/** The post of a document, or null for 'site', 'strings' and unknown posts. */
	public static function post( $doc ) {
		$post = is_numeric( $doc ) ? get_post( (int) $doc ) : null;
		return $post && ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ? $post : null;
	}

	public static function exists( $doc ) {
		return 'site' === $doc || 'strings' === $doc || SNN_TR_Lists::is( $doc ) || (bool) self::post( $doc ) || (bool) SNN_TR_Bundles::get( $doc );
	}

	public static function title( $doc ) {
		if ( 'site' === $doc ) {
			return __( 'Site name and tagline', 'snn' );
		}
		if ( 'strings' === $doc ) {
			return __( 'Texts seen on your pages', 'snn' );
		}
		if ( SNN_TR_Lists::is( $doc ) ) {
			return SNN_TR_Lists::title( $doc );
		}
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::get( $doc )['name'] ?? '';
		}
		$post = self::post( $doc );
		return $post ? ( $post->post_title ? $post->post_title : '#' . $post->ID ) : '';
	}

	/** Who may translate (and, with $publish, put it live). */
	public static function can( $doc, $publish = false ) {
		$post = self::post( $doc );
		if ( SNN_TR_Bundles::is( $doc ) ) {
			$can = SNN_TR_Bundles::can();
		} elseif ( SNN_TR_Lists::is( $doc ) ) {
			$can = SNN_TR_Lists::can( $doc );
		} elseif ( $post ) {
			$can = current_user_can( 'edit_post', $post->ID );
			if ( $publish && 'publish' === $post->post_status ) {
				$type = get_post_type_object( $post->post_type );
				$can  = $can && $type && current_user_can( $type->cap->publish_posts );
			}
		} else {
			$can = current_user_can( 'edit_others_posts' );
		}
		$can = $can || ( ! $publish && SNN_TR_Review::translates( $doc ) );
		return (bool) apply_filters( 'snn_translation_can', $can, $doc, $publish );
	}

	public static function segments( $doc ) {
		if ( SNN_TR_Lists::is( $doc ) ) {
			return SNN_TR_Lists::segments( $doc );
		}
		if ( 'site' === $doc ) {
			$site = array(
				'blogname'        => array( 'type' => 'text', 'value' => (string) get_option( 'blogname' ), 'label' => __( 'Site name', 'snn' ), 'group' => __( 'Site', 'snn' ) ),
				'blogdescription' => array( 'type' => 'text', 'value' => (string) get_option( 'blogdescription' ), 'label' => __( 'Tagline', 'snn' ), 'group' => __( 'Site', 'snn' ) ),
			);
			$banner = defined( 'SNN_OPTIONS' ) ? get_option( SNN_OPTIONS ) : array();
			if ( is_array( $banner ) && snn_is_cookie_banner_enabled() ) {
				self::cookie_banner(
					$banner,
					function ( $key, $type, $value, $label ) use ( &$site ) {
						$site[ $key ] = array( 'type' => $type, 'value' => $value, 'label' => $label, 'group' => __( 'Cookie banner', 'snn' ) );
						return null;
					}
				);
			}
			SNN_TR_Fields::page_texts( function ( $key, $type, $value, $label ) use ( &$site ) {
				if ( SNN_TR_Text::has_words( $value ) ) {
					$site[ $key ] = array( 'type' => $type, 'value' => $value, 'label' => $label, 'group' => __( 'Options pages', 'snn' ) );
				}
				return null;
			} );
			return $site;
		}
		if ( 'strings' === $doc ) {
			$out = array();
			foreach ( (array) get_option( self::FOUND, array() ) as $key => $row ) {
				$out[ $key ] = array( 'type' => 'rich', 'value' => $row[2], 'label' => '' !== $row[1] ? $row[1] : $row[0], 'group' => $row[0] );
			}
			uasort(
				$out,
				function ( $a, $b ) {
					return strcmp( $a['group'], $b['group'] );
				}
			);
			return $out;
		}
		$post = self::post( $doc );
		return $post ? SNN_TR_Document::segments( $post ) : array();
	}

	/**
	 * Calls $fn( key, type, value, label ) for every text the owner wrote for the cookie banner; returns the settings with
	 * its answers. Default texts and those of ready services come in the language by themselves. A service's texts are known
	 * by what they say, not by their place in the list. Keys are those of the first version, so its translations stay.
	 */
	public static function cookie_banner( array $options, callable $fn ) {
		if ( ( $options['v'] ?? 0 ) < SNN_Cookie_Settings::V ) {
			$options = array( 'v' => SNN_Cookie_Settings::V ) + SNN_Cookie_Settings::from_first( $options );
		}
		$texts = array(
			'title'  => array( 'preferences_title', 'text', __( 'Title', 'snn' ) ),
			'text'   => array( 'banner_description', 'rich', __( 'Text', 'snn' ) ),
			'accept' => array( 'accept_button', 'text', __( 'Accept button', 'snn' ) ),
			'deny'   => array( 'deny_button', 'text', __( 'Deny button', 'snn' ) ),
			'choose' => array( 'preferences_button', 'text', __( 'Choose button', 'snn' ) ),
			'save'   => array( 'save_button', 'text', __( 'Save button', 'snn' ) ),
			'link'   => array( 'link_text', 'text', __( 'Cookie settings button', 'snn' ) ),
			'cover'  => array( 'iframe_block_text', 'text', __( 'Text over blocked content', 'snn' ) ),
			'legal'  => array( 'additional_description', 'rich', __( 'Legal text', 'snn' ) ),
		);
		foreach ( $texts as $name => $t ) {
			$value = $options['texts'][ $name ] ?? '';
			if ( is_string( $value ) && SNN_TR_Text::has_words( $value ) ) {
				$options['texts'][ $name ] = $fn( 'cookie:' . $t[0], $t[1], $value, $t[2] ) ?? $value;
			}
		}
		$parts = array( 'name' => __( 'Service', 'snn' ), 'text' => __( 'Service description', 'snn' ), 'storage' => __( 'Storage time of a service', 'snn' ), 'country' => __( 'Country of a service', 'snn' ) );
		foreach ( (array) ( $options['services'] ?? array() ) as $i => $row ) {
			foreach ( $parts as $part => $label ) {
				$value = $row[ $part ] ?? '';
				if ( is_string( $value ) && SNN_TR_Text::has_words( $value ) ) {
					$options['services'][ $i ][ $part ] = $fn( 'cookie:' . md5( $value ), 'text', $value, $label ) ?? $value;
				}
			}
		}
		return $options;
	}

	private static function name( $doc, $lang, $live ) {
		return ( $live ? '_snn_trl_' : '_snn_tr_' ) . sanitize_key( $lang ) . ( is_numeric( $doc ) ? '' : '_' . $doc );
	}

	public static function read( $doc, $lang, $live = false ) {
		$data = is_numeric( $doc ) ? get_post_meta( (int) $doc, self::name( $doc, $lang, $live ), true ) : get_option( self::name( $doc, $lang, $live ) );
		return is_array( $data ) ? $data : array();
	}

	/** The name under which the sources of the live translations are kept. */
	private static function from_name( $doc, $lang ) {
		return '_snn_trs_' . sanitize_key( $lang ) . ( is_numeric( $doc ) ? '' : '_' . $doc );
	}

	private static function from( $doc, $lang ) {
		$data = is_numeric( $doc ) ? get_post_meta( (int) $doc, self::from_name( $doc, $lang ), true ) : get_option( self::from_name( $doc, $lang ) );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * key => translation, as visitors see it. With "fresh" on in the settings, a text whose source changed since it was
	 * translated is left out, so the source is shown. Translations published before the sources were kept stay.
	 */
	public static function live( $doc, $lang ) {
		$live = self::read( $doc, $lang, true );
		if ( ! $live || 'strings' === $doc || ! SNN_TR_Languages::settings()['fresh'] ) {
			return $live;
		}
		$from     = self::from( $doc, $lang );
		$segments = self::segments( $doc );
		return array_filter(
			$live,
			function ( $key ) use ( $from, $segments ) {
				return 'post:slug' === $key || ! isset( $from[ $key ], $segments[ $key ] ) || md5( $segments[ $key ]['value'] ) === $from[ $key ];
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/** After a post was saved: a text without a live translation takes the one of the same source text, if there is one. */
	public static function follow( $post_id ) {
		$doc  = (string) $post_id;
		$post = wp_is_post_revision( $post_id ) ? null : self::post( $doc );
		foreach ( $post ? array_keys( SNN_TR_Languages::targets() ) : array() as $lang ) {
			$live = self::read( $doc, $lang, true );
			$from = $live ? self::from( $doc, $lang ) : array();
			if ( ! $from ) {
				continue;
			}
			$known = array(); // Source hash => translation, of block texts.
			foreach ( $from as $key => $hash ) {
				if ( isset( $live[ $key ] ) && strpos( $key, '|' ) ) {
					$known[ $hash ] = $live[ $key ];
				}
			}
			$new = 0;
			foreach ( self::segments( $doc ) as $key => $seg ) {
				$hash = md5( $seg['value'] );
				if ( ! isset( $live[ $key ] ) && strpos( $key, '|' ) && isset( $known[ $hash ] ) ) {
					$live[ $key ] = $known[ $hash ];
					$from[ $key ] = $hash;
					++$new;
				}
			}
			if ( $new ) {
				self::write( $doc, $lang, true, $live );
				self::store( $doc, self::from_name( $doc, $lang ), $from );
			}
		}
	}

	private static function write( $doc, $lang, $live, array $data ) {
		self::store( $doc, self::name( $doc, $lang, $live ), $data );
		if ( $live && is_numeric( $doc ) ) {
			self::index( (int) $doc, $lang, $data );
		}
	}

	/** The words of a published translation as plain text, for the search of the website (front.php: search()). */
	private static function index( $post_id, $lang, array $live ) {
		$words = array();
		foreach ( $live as $key => $text ) {
			if ( is_string( $text ) && ! preg_match( '/^post:slug$|linkUrl$|\\burl$/', (string) $key ) ) {
				$words[] = preg_replace( SNN_TR_Text::MARKER, '', $text );
			}
		}
		update_post_meta( $post_id, self::INDEX . sanitize_key( $lang ), wp_slash( implode( "\n", array_unique( $words ) ) ) );
	}

	/** Once: translations published before there was a search get their words too. */
	public static function index_all() {
		global $wpdb;
		if ( '1' === get_option( 'snn_tr_index' ) ) {
			return;
		}
		update_option( 'snn_tr_index', '1', true );
		foreach ( $wpdb->get_results( "SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_snn\\_trl\\_%'" ) as $row ) {
			$lang = substr( $row->meta_key, strlen( '_snn_trl_' ) );
			self::index( (int) $row->post_id, $lang, self::read( (string) $row->post_id, $lang, true ) );
		}
	}

	private static function store( $doc, $name, array $data ) {
		if ( is_numeric( $doc ) ) {
			update_post_meta( (int) $doc, $name, wp_slash( $data ) );
		} else {
			update_option( $name, $data, false );
		}
	}

	/**
	 * The segments with their translations: each gets key, shown (source with markers), target, before (the old source
	 * of a changed one) and status: new, done or changed. A translation whose block ID was renamed is found again by its
	 * identical source.
	 */
	public static function merged( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::merged( $doc, $lang );
		}
		$segments = self::segments( $doc );
		$work     = self::read( $doc, $lang );
		$orphans  = array();
		foreach ( array_diff_key( $work, $segments ) as $row ) {
			$orphans[ $row['h'] ] = $row;
		}
		foreach ( $segments as $key => &$seg ) {
			$hash          = md5( $seg['value'] );
			$row           = $work[ $key ] ?? ( $orphans[ $hash ] ?? null );
			$seg['key']    = $key;
			$seg['hash']   = $hash;
			$seg['shown']  = 'rich' === $seg['type'] ? SNN_TR_Text::split( $seg['value'] )['text'] : $seg['value'];
			$seg['target'] = $row ? $row['t'] : '';
			$seg['status'] = ! $row ? 'new' : ( $row['h'] === $hash ? 'done' : 'changed' );
			$seg['from']   = $row ? $row['h'] : '';
			$seg['before'] = 'changed' === $seg['status'] ? $row['s'] : '';
			$seg['ai']     = 'done' === $seg['status'] ? (int) ( $row['a'] ?? 0 ) : 0;
			if ( ! empty( $row['m'] ) ) {
				$seg['ask'] = array( 'text' => $row['m']['t'], 'who' => get_the_author_meta( 'display_name', $row['m']['u'] ) );
			}
		}
		unset( $seg );
		if ( 'strings' === $doc ) {
			// What the plugin's own document says is settled there.
			foreach ( (array) get_option( self::FOUND, array() ) as $key => $row ) {
				if ( SNN_TR_Files::has( $row[0], $row[1], $row[2], $lang ) ) {
					unset( $segments[ $key ] );
				}
			}
		}
		return $segments;
	}

	/** How much is translated, in texts and in words of the source. Links are optional (they stay right without a translation), so they do not count. */
	public static function progress( array $merged ) {
		$count = array( 'total' => 0, 'done' => 0, 'changed' => 0, 'new' => 0, 'ai' => 0, 'words' => 0, 'words_done' => 0, 'words_changed' => 0, 'words_ai' => 0 );
		foreach ( $merged as $seg ) {
			if ( ! SNN_TR_Text::is_address( $seg['type'] ) ) {
				++$count['total'];
				++$count[ $seg['status'] ];
				$count['ai'] += $seg['ai'] ? 1 : 0;
				$words        = SNN_TR_Text::words( $seg['value'] );
				$count['words'] += $words;
				if ( 'new' !== $seg['status'] ) {
					$count[ 'words_' . $seg['status'] ] += $words;
				}
				$count['words_ai'] += $seg['ai'] ? $words : 0;
			}
		}
		return $count;
	}

	/** key => translation from the work map (what publish() puts live and the preview shows). */
	public static function targets( $doc, $lang ) {
		$out = array();
		foreach ( self::merged( $doc, $lang ) as $key => $seg ) {
			if ( '' !== $seg['target'] ) {
				$out[ $key ] = $seg['target'];
			}
		}
		return $out;
	}

	/**
	 * Saves one segment. $hash is the source the translator saw: if the source changed meanwhile, nothing is saved.
	 * $draft: the mark of a draft nobody has confirmed (Undo brings one back). Returns array( 'target', 'status', 'ai' ) or
	 * a WP_Error.
	 */
	public static function save( $doc, $lang, $key, $target, $hash, $draft = false ) {
		$result = self::save_many( $doc, $lang, array( $key => array( $target, $hash ) ), $draft );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result['saved'][ $key ] ?? $result['errors'][ $key ];
	}

	/**
	 * Saves several segments: key => array( target, hash ). $ai marks them as drafts (1 AI, 2 memory); with $replace false a segment
	 * that already has a current translation keeps it. Returns array( 'saved' => key => ..., 'errors' => key => WP_Error ).
	 */
	public static function save_many( $doc, $lang, array $items, $ai = false, $replace = true ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::save_many( $doc, $lang, $items, (bool) $ai, $replace );
		}
		$ai       = $ai ? (int) $ai : ( SNN_TR_Review::waits( $doc ) ? 3 : 0 );
		$learn    = array();
		$segments = self::segments( $doc );
		$saved    = array();
		$errors   = array();
		$work     = self::lock( $doc, $lang );
		if ( is_wp_error( $work ) ) {
			return $work;
		}
		foreach ( $items as $key => $item ) {
			list( $target, $hash ) = $item;
			if ( ! isset( $segments[ $key ] ) || md5( $segments[ $key ]['value'] ) !== $hash ) {
				$errors[ $key ] = new WP_Error( 'snn_tr_changed', __( 'The source text has changed. Reload the page to see it.', 'snn' ), array( 'status' => 409 ) );
				continue;
			}
			if ( ! $replace && isset( $work[ $key ] ) && $work[ $key ]['h'] === $hash ) {
				continue;
			}
			$seg   = $segments[ $key ];
			$split = 'rich' === $seg['type'] ? SNN_TR_Text::split( $seg['value'] ) : array( 'text' => $seg['value'], 'tags' => array() );
			$shown = $split['text'];
			$clean = 'slug' === $seg['type'] ? SNN_TR_Paths::clean( $doc, $key, $target, $lang ) : SNN_TR_Text::clean_target( $seg['type'], $target, $shown, 'strings' === $doc, $split['tags'] );
			if ( is_wp_error( $clean ) ) {
				$clean->add_data( array( 'status' => 400 ) );
				$errors[ $key ] = $clean;
				continue;
			}
			if ( '' === $clean ) {
				unset( $work[ $key ] );
			} else {
				$work[ $key ] = array( 'h' => $hash, 's' => $shown, 't' => $clean, 'u' => get_current_user_id(), 'd' => time() ) + ( $ai ? array( 'a' => $ai ) : array() );
			}
			if ( ! $ai ) {
				$learn[] = array( $seg['type'], $shown, $clean );
			}
			$saved[ $key ] = array( 'target' => $clean, 'status' => '' === $clean ? 'new' : 'done', 'ai' => '' !== $clean ? $ai : 0 );
		}
		if ( $saved ) {
			self::write( $doc, $lang, false, $work );
		}
		self::unlock( $doc, $lang );
		SNN_TR_Memory::learn( $doc, $lang, $learn );
		return array( 'saved' => $saved, 'errors' => $errors );
	}

	/** A reviewer's note on a translation, which then waits again; an empty one is taken away. Returns true or a WP_Error. */
	public static function note( $doc, $lang, $key, $text ) {
		$seg  = self::merged( $doc, $lang )[ $key ] ?? null;
		$work = self::lock( $doc, $lang );
		if ( is_wp_error( $work ) ) {
			return $work;
		}
		$text = mb_substr( trim( sanitize_textarea_field( $text ) ), 0, 1000 );
		if ( ! $seg || '' === $seg['target'] || ! isset( $work[ $key ] ) ) {
			self::unlock( $doc, $lang );
			return new WP_Error( 'snn_tr_note', __( 'There is no translation to write a note on.', 'snn' ), array( 'status' => 409 ) );
		}
		unset( $work[ $key ]['m'] );
		if ( '' !== $text ) {
			$work[ $key ]['m'] = array( 't' => $text, 'u' => get_current_user_id(), 'd' => time() );
			$work[ $key ]['a'] = 3;
		}
		self::write( $doc, $lang, false, $work );
		self::unlock( $doc, $lang );
		return true;
	}

	private static function lock_name( $doc, $lang ) {
		global $wpdb;
		return 'snn_tr_' . md5( $wpdb->prefix . $doc . '|' . $lang );
	}

	/**
	 * Two people saving at once must not overwrite each other's segments: the map is read, changed and written by one at
	 * a time. Returns the newest work map, or a WP_Error. unlock() after writing.
	 */
	private static function lock( $doc, $lang ) {
		global $wpdb;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', self::lock_name( $doc, $lang ) ) ) ) {
			return new WP_Error( 'snn_tr_busy', __( 'Saving is busy, please try again.', 'snn' ), array( 'status' => 503 ) );
		}
		if ( is_numeric( $doc ) ) {
			wp_cache_delete( (int) $doc, 'post_meta' );
		} else {
			wp_cache_delete( self::name( $doc, $lang, false ), 'options' );
		}
		return self::read( $doc, $lang );
	}

	private static function unlock( $doc, $lang ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $doc, $lang ) ) );
	}

	/** Takes the mark off drafts a person has checked; those of a translator wait for the review then. Returns their keys or a WP_Error. */
	public static function approve( $doc, $lang, array $keys ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::approve( $doc, $lang, $keys );
		}
		$wait   = SNN_TR_Review::waits( $doc );
		$learn  = array();
		$drafts = array_filter( array_intersect_key( self::merged( $doc, $lang ), array_flip( $keys ) ), function ( $seg ) use ( $wait ) {
			return $seg['ai'] && ! ( $wait && 3 === $seg['ai'] );
		} );
		$work   = self::lock( $doc, $lang );
		if ( is_wp_error( $work ) ) {
			return $work;
		}
		$done = array();
		foreach ( $drafts as $key => $seg ) {
			if ( ! isset( $work[ $key ] ) ) {
				// A draft found again by its source after its block got a new ID: it is kept under the new one.
				$work[ $key ] = array( 'h' => $seg['hash'], 's' => $seg['shown'], 't' => $seg['target'], 'u' => 0, 'd' => time(), 'a' => 1 );
			}
			if ( isset( $work[ $key ] ) && $work[ $key ]['t'] === $seg['target'] ) {
				unset( $work[ $key ]['a'], $work[ $key ]['m'] );
				$work[ $key ]['u'] = get_current_user_id();
				if ( $wait ) {
					$work[ $key ]['a'] = 3;
				} else {
					$learn[] = array( $seg['type'], $seg['shown'], $seg['target'] );
				}
				$done[]            = $key;
			}
		}
		if ( $done ) {
			self::write( $doc, $lang, false, $work );
		}
		self::unlock( $doc, $lang );
		SNN_TR_Memory::learn( $doc, $lang, $learn );
		return $done;
	}

	/**
	 * True for documents that go live only when they are complete (owner, 23 Dec 2026): visitors never get a page in two
	 * languages. Not for plugins, themes and the texts seen on pages: there one changes single texts, and the others come
	 * from language packs.
	 */
	public static function needs_all( $doc, $lang = '' ) {
		return 'strings' !== $doc && ! SNN_TR_Bundles::is( $doc ) && ! apply_filters( 'snn_translation_publish_partial', false, $doc, $lang );
	}

	/** Texts without a translation or with one of an older source. */
	public static function open_texts( array $merged ) {
		return count( array_filter( $merged, function ( $seg ) {
			return 'done' !== $seg['status'] && ! SNN_TR_Text::is_address( $seg['type'] );
		} ) );
	}

	/** Puts the current translations live. Returns true or a WP_Error. */
	public static function publish( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			$done = SNN_TR_Bundles::publish( $doc, $lang );
			if ( ! is_wp_error( $done ) ) {
				do_action( 'snn_translation_published', $doc, $lang );
			}
			return $done;
		}
		$merged = self::merged( $doc, $lang );
		$left   = self::needs_all( $doc, $lang ) ? self::open_texts( $merged ) : 0;
		if ( $left ) {
			/* translators: %d: number of texts */
			return new WP_Error( 'snn_tr_open', sprintf( _n( '%d text is still open. A translation goes online when all of it is done.', '%d texts are still open. A translation goes online when all of it is done.', $left, 'snn' ), $left ), array( 'status' => 409, 'open' => $left ) );
		}
		$wait = SNN_TR_Review::on( $doc ) ? count( array_filter( array_column( $merged, 'ai' ) ) ) : 0;
		if ( $wait ) {
			/* translators: %d: number of texts */
			return new WP_Error( 'snn_tr_check', sprintf( _n( '%d text still has to be checked.', '%d texts still have to be checked.', $wait, 'snn' ), $wait ), array( 'status' => 409, 'check' => $wait ) );
		}
		$words = SNN_TR_Paths::auto( $doc, $lang, $merged );
		$work   = $words ? self::lock( $doc, $lang ) : null;
		if ( is_array( $work ) ) {
			foreach ( $words as $key => $word ) {
				$work[ $key ]             = array( 'h' => $merged[ $key ]['hash'], 's' => $merged[ $key ]['shown'], 't' => $word, 'u' => get_current_user_id(), 'd' => time() );
				$merged[ $key ]['target'] = $word;
				$merged[ $key ]['from']   = $merged[ $key ]['hash'];
			}
			self::write( $doc, $lang, false, $work );
			self::unlock( $doc, $lang );
		}
		$merged = array_filter( $merged, function ( $seg ) {
			return '' !== $seg['target'];
		} );
		self::write( $doc, $lang, true, wp_list_pluck( $merged, 'target' ) );
		self::store( $doc, self::from_name( $doc, $lang ), wp_list_pluck( $merged, 'from' ) );
		if ( is_numeric( $doc ) ) {
			clean_post_cache( (int) $doc ); // Cache plugins drop the page.
		}
		do_action( 'snn_translation_published', $doc, $lang );
		return true;
	}

	/** Takes a translation off the site; the work stays, so Publish brings it back. */
	public static function unpublish( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			SNN_TR_Bundles::unpublish( $doc, $lang );
		} elseif ( is_numeric( $doc ) ) {
			delete_post_meta( (int) $doc, self::name( $doc, $lang, true ) );
			delete_post_meta( (int) $doc, self::INDEX . sanitize_key( $lang ) );
			clean_post_cache( (int) $doc );
		} else {
			delete_option( self::name( $doc, $lang, true ) );
		}
		do_action( 'snn_translation_unpublished', $doc, $lang );
	}

	/**
	 * The other documents a page shows, whose texts are translated there: the components and patterns in it, the saved
	 * header and footer, the site's name, theme and plugin texts. A list of documents.
	 */
	public static function parts( $doc ) {
		$post = self::post( $doc );
		if ( ! $post ) {
			return array();
		}
		$out  = array();
		$walk = function ( array $blocks ) use ( &$walk, &$out, $doc ) {
			foreach ( $blocks as $b ) {
				$id = 0;
				if ( SNN_Components::BLOCK === $b['blockName'] ) {
					$id = (int) ( $b['attrs']['componentId'] ?? 0 );
				} elseif ( 'core/block' === $b['blockName'] || 'core/navigation' === $b['blockName'] ) {
					$id = (int) ( $b['attrs']['ref'] ?? 0 );
				}
				$post = $id && (string) $id !== (string) $doc && ! isset( $out[ $id ] ) ? self::post( $id ) : null;
				if ( $post ) {
					$out[ $id ] = (string) $id;
					$walk( parse_blocks( $post->post_content ) );
				}
				$walk( $b['innerBlocks'] );
			}
		};
		$walk( parse_blocks( $post->post_content ) );
		if ( is_post_type_viewable( $post->post_type ) ) {
			foreach ( get_block_templates( array(), 'wp_template_part' ) as $template ) {
				if ( $template->wp_id && in_array( $template->area, array( 'header', 'footer' ), true ) ) {
					$out[ $template->wp_id ] = (string) $template->wp_id;
					$walk( parse_blocks( $template->content ) );
				}
			}
			$template = self::template( $post );
			if ( $template ) {
				$out[ $template->wp_id ] = (string) $template->wp_id;
				$walk( parse_blocks( $template->content ) );
			}
			if ( wp_get_object_terms( $post->ID, array_keys( SNN_TR_Lists::taxonomies() ), array( 'fields' => 'ids', 'number' => 1 ) ) ) {
				$out['terms'] = 'terms';
			}
			$out['site']    = 'site';
			$out['strings'] = 'strings';
		}
		return array_values( array_filter( $out, array( __CLASS__, 'can' ) ) );
	}

	/** The saved template a post is shown with, or null when it comes from the theme's files. */
	private static function template( WP_Post $post ) {
		$own   = (string) get_page_template_slug( $post );
		$slugs = 'page' === $post->post_type
			? array( $own, 'page-' . $post->post_name, 'page-' . $post->ID, 'page', 'singular', 'index' )
			: array( $own, 'single-' . $post->post_type . '-' . $post->post_name, 'single-' . $post->post_type, 'single', 'singular', 'index' );
		if ( (int) get_option( 'page_on_front' ) === $post->ID && 'page' === get_option( 'show_on_front' ) ) {
			array_unshift( $slugs, 'front-page' );
		}
		$slugs = array_values( array_unique( array_filter( $slugs ) ) );
		$found = array_column( get_block_templates( array( 'slug__in' => $slugs ) ), null, 'slug' );
		foreach ( $slugs as $slug ) {
			if ( isset( $found[ $slug ] ) ) {
				return $found[ $slug ]->wp_id ? $found[ $slug ] : null;
			}
		}
		return null;
	}

	/** True when visitors see something else than the latest work. */
	public static function unpublished( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::unpublished( $doc, $lang );
		}
		$merged = self::merged( $doc, $lang );
		if ( SNN_TR_Paths::waits( $merged ) ) {
			return true;
		}
		$work = array_filter( wp_list_pluck( $merged, 'target' ), 'strlen' );
		$live = self::read( $doc, $lang, true );
		ksort( $work );
		ksort( $live );
		return $work !== $live;
	}

	public static function is_live( $doc, $lang ) {
		if ( SNN_TR_Bundles::is( $doc ) ) {
			return SNN_TR_Bundles::is_live( $doc, $lang );
		}
		return (bool) self::read( $doc, $lang, true );
	}
}
