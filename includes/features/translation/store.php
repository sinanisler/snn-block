<?php
/**
 * Documents and their translations. A document is a post ID, 'site' (name and tagline) or 'strings' (texts of the
 * theme and plugins found on translated pages).
 *
 * For each document and language there are two maps:
 *   work  key => array( h: hash of the source it translates, s: that source, t: translation, u: user, d: time )
 *   live  key => translation: what visitors see, written by publish()
 * A translation is outdated when the source's hash differs, so nothing has to run when a page is saved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Store {

	/** Option: the theme and plugin texts seen so far: key => array( domain, context, text ). */
	const FOUND     = 'snn_tr_found';
	const MAX_FOUND = 2000;

	public static function string_key( $domain, $context, $text ) {
		return md5( $domain . "\x04" . $context . "\x04" . $text );
	}

	/** The post of a document, or null for 'site', 'strings' and unknown posts. */
	public static function post( $doc ) {
		$post = is_numeric( $doc ) ? get_post( (int) $doc ) : null;
		return $post && ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ? $post : null;
	}

	public static function exists( $doc ) {
		return 'site' === $doc || 'strings' === $doc || (bool) self::post( $doc );
	}

	public static function title( $doc ) {
		if ( 'site' === $doc ) {
			return __( 'Site name and tagline', 'snn' );
		}
		if ( 'strings' === $doc ) {
			return __( 'Theme and plugin texts', 'snn' );
		}
		$post = self::post( $doc );
		return $post ? ( $post->post_title ? $post->post_title : '#' . $post->ID ) : '';
	}

	/** Who may translate (and, with $publish, put it live). */
	public static function can( $doc, $publish = false ) {
		$post = self::post( $doc );
		if ( $post ) {
			$can = current_user_can( 'edit_post', $post->ID );
			if ( $publish && 'publish' === $post->post_status ) {
				$type = get_post_type_object( $post->post_type );
				$can  = $can && $type && current_user_can( $type->cap->publish_posts );
			}
		} else {
			$can = current_user_can( 'edit_others_posts' );
		}
		return (bool) apply_filters( 'snn_translation_can', $can, $doc, $publish );
	}

	public static function segments( $doc ) {
		if ( 'site' === $doc ) {
			return array(
				'blogname'        => array( 'type' => 'text', 'value' => (string) get_option( 'blogname' ), 'label' => __( 'Site name', 'snn' ), 'group' => __( 'Site', 'snn' ) ),
				'blogdescription' => array( 'type' => 'text', 'value' => (string) get_option( 'blogdescription' ), 'label' => __( 'Tagline', 'snn' ), 'group' => __( 'Site', 'snn' ) ),
			);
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

	private static function name( $doc, $lang, $live ) {
		return ( $live ? '_snn_trl_' : '_snn_tr_' ) . sanitize_key( $lang ) . ( is_numeric( $doc ) ? '' : '_' . $doc );
	}

	public static function read( $doc, $lang, $live = false ) {
		$data = is_numeric( $doc ) ? get_post_meta( (int) $doc, self::name( $doc, $lang, $live ), true ) : get_option( self::name( $doc, $lang, $live ) );
		return is_array( $data ) ? $data : array();
	}

	private static function write( $doc, $lang, $live, array $data ) {
		$name = self::name( $doc, $lang, $live );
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
			$seg['before'] = 'changed' === $seg['status'] ? $row['s'] : '';
			$seg['ai']     = 'done' === $seg['status'] && ! empty( $row['a'] );
		}
		unset( $seg );
		return $segments;
	}

	/** How much is translated. Links are optional (they stay right without a translation), so they do not count. */
	public static function progress( array $merged ) {
		$count = array( 'total' => 0, 'done' => 0, 'changed' => 0, 'new' => 0, 'ai' => 0 );
		foreach ( $merged as $seg ) {
			if ( 'url' !== $seg['type'] ) {
				++$count['total'];
				++$count[ $seg['status'] ];
				$count['ai'] += (int) $seg['ai'];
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
	 * $draft: it is an AI draft nobody has confirmed (Undo brings one back). Returns array( 'target', 'status', 'ai' ) or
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
	 * Saves several segments: key => array( target, hash ). $ai marks them as AI drafts; with $replace false a segment
	 * that already has a current translation keeps it. Returns array( 'saved' => key => ..., 'errors' => key => WP_Error ).
	 */
	public static function save_many( $doc, $lang, array $items, $ai = false, $replace = true ) {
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
			$shown = 'rich' === $seg['type'] ? SNN_TR_Text::split( $seg['value'] )['text'] : $seg['value'];
			$clean = SNN_TR_Text::clean_target( $seg['type'], $target, $shown );
			if ( is_wp_error( $clean ) ) {
				$clean->add_data( array( 'status' => 400 ) );
				$errors[ $key ] = $clean;
				continue;
			}
			if ( '' === $clean ) {
				unset( $work[ $key ] );
			} else {
				$work[ $key ] = array( 'h' => $hash, 's' => $shown, 't' => $clean, 'u' => get_current_user_id(), 'd' => time() ) + ( $ai ? array( 'a' => 1 ) : array() );
			}
			$saved[ $key ] = array( 'target' => $clean, 'status' => '' === $clean ? 'new' : 'done', 'ai' => $ai && '' !== $clean );
		}
		if ( $saved ) {
			self::write( $doc, $lang, false, $work );
		}
		self::unlock( $doc, $lang );
		return array( 'saved' => $saved, 'errors' => $errors );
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

	/** Takes the AI mark off drafts a person has checked. Returns their keys or a WP_Error. */
	public static function approve( $doc, $lang, array $keys ) {
		$drafts = array_filter( array_intersect_key( self::merged( $doc, $lang ), array_flip( $keys ) ), function ( $seg ) {
			return $seg['ai'];
		} );
		$work   = self::lock( $doc, $lang );
		if ( is_wp_error( $work ) ) {
			return $work;
		}
		$done = array();
		foreach ( $drafts as $key => $seg ) {
			if ( isset( $work[ $key ] ) && $work[ $key ]['t'] === $seg['target'] ) {
				unset( $work[ $key ]['a'] );
				$work[ $key ]['u'] = get_current_user_id();
				$done[]            = $key;
			}
		}
		if ( $done ) {
			self::write( $doc, $lang, false, $work );
		}
		self::unlock( $doc, $lang );
		return $done;
	}

	/** Puts the current translations live. */
	public static function publish( $doc, $lang ) {
		self::write( $doc, $lang, true, self::targets( $doc, $lang ) );
		if ( is_numeric( $doc ) ) {
			clean_post_cache( (int) $doc ); // Cache plugins drop the page.
		}
		do_action( 'snn_translation_published', $doc, $lang );
	}

	/** Takes a translation off the site; the work stays, so Publish brings it back. */
	public static function unpublish( $doc, $lang ) {
		if ( is_numeric( $doc ) ) {
			delete_post_meta( (int) $doc, self::name( $doc, $lang, true ) );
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
				} elseif ( 'core/block' === $b['blockName'] ) {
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
			$out['site']    = 'site';
			$out['strings'] = 'strings';
		}
		return array_values( array_filter( $out, array( __CLASS__, 'can' ) ) );
	}

	/** True when visitors see something else than the latest work. */
	public static function unpublished( $doc, $lang ) {
		$work = self::targets( $doc, $lang );
		$live = self::read( $doc, $lang, true );
		ksort( $work );
		ksort( $live );
		return $work !== $live;
	}

	public static function is_live( $doc, $lang ) {
		return (bool) self::read( $doc, $lang, true );
	}
}
