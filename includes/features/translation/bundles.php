<?php
/**
 * Plugins and themes as documents of the editor: "plugin-<folder>" and "theme-<folder>".
 *
 * Two tables, because a large plugin has more than ten thousand texts:
 *   snn_tr_texts   what a scan found: the texts of each plugin and theme
 *   snn_tr_words   our translations of them, by text and not by plugin: a rescan, an update or a second plugin with the
 *                  same text domain keeps them. target = the work, live = what is published.
 *
 * A text without a translation of ours shows the one of the language pack ("pack"), as WordPress does. publish() writes
 * the files WordPress loads (files.php). A plural is one row for each form of the language; its key ends in ":<form>".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Bundles {

	/** Option: document => array( version, time, texts, words, counts ). */
	const SCANS   = 'snn_tr_scans';
	const VERSION = '2';

	private static $merged = array();

	public static function is( $doc ) {
		return (bool) preg_match( '/^(plugin|theme)-/', (string) $doc );
	}

	/** Changing the wording of a plugin changes the admin area of everyone, so it is for administrators. */
	public static function can() {
		return current_user_can( 'manage_options' );
	}

	private static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'snn_tr_' . $name;
	}

	public static function install() {
		if ( self::VERSION === get_option( 'snn_tr_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table( 'texts' ) . " (
			bundle varchar(120) NOT NULL,
			skey char(32) NOT NULL,
			domain varchar(120) NOT NULL,
			context text NOT NULL,
			single text NOT NULL,
			plural text NOT NULL,
			note text NOT NULL,
			refs text NOT NULL,
			js text NOT NULL,
			area tinyint NOT NULL,
			words smallint unsigned NOT NULL,
			pos int unsigned NOT NULL,
			scan int unsigned NOT NULL,
			PRIMARY KEY  (bundle,skey),
			KEY skey (skey),
			KEY domain (domain)
			) $charset;"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'words' ) . " (
			skey char(32) NOT NULL,
			lang varchar(10) NOT NULL,
			form tinyint unsigned NOT NULL,
			target text NOT NULL,
			live text NULL,
			ai tinyint NOT NULL,
			user_id bigint unsigned NOT NULL,
			time int unsigned NOT NULL,
			PRIMARY KEY  (skey,lang,form)
			) $charset;"
		);
		update_option( 'snn_tr_db', self::VERSION, true );
	}

	/* The plugins and themes */

	/** document => array( kind, slug, name, description, domain, version, dir, main, only, folder, active ). */
	public static function all() {
		static $all = null;
		if ( null !== $all ) {
			return $all;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all = array();
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			$t = wp_get_theme( $slug );
			$all[ 'theme-' . sanitize_key( $slug ) ] = array(
				'kind'        => 'theme',
				'slug'        => $slug,
				'name'        => (string) $t->display( 'Name', false, false ),
				'description' => (string) $t->display( 'Description', false, false ),
				'domain'      => $t->get( 'TextDomain' ) ? $t->get( 'TextDomain' ) : $slug,
				'version'     => (string) $t->get( 'Version' ),
				'dir'         => $t->get_stylesheet_directory(),
				'main'        => 'style.css',
				'only'        => '',
				'folder'      => trim( (string) $t->get( 'DomainPath' ), '/' ),
				'active'      => true,
			);
		}
		$plugins = array();
		foreach ( get_plugins() as $file => $p ) {
			$folder = dirname( $file );
			$slug   = '.' === $folder ? basename( $file, '.php' ) : $folder;
			$id     = 'plugin-' . sanitize_key( $slug );
			if ( isset( $plugins[ $id ] ) && ! is_plugin_active( $file ) ) {
				continue; // A second plugin file in one folder.
			}
			$plugins[ $id ] = array(
				'kind'        => 'plugin',
				'slug'        => $slug,
				'name'        => $p['Name'],
				'description' => $p['Description'],
				'domain'      => $p['TextDomain'] ? $p['TextDomain'] : $slug,
				'version'     => $p['Version'],
				'dir'         => WP_PLUGIN_DIR . ( '.' === $folder ? '' : '/' . $folder ),
				'main'        => basename( $file ),
				'only'        => '.' === $folder ? $file : '',
				'folder'      => trim( $p['DomainPath'], '/' ),
				'active'      => is_plugin_active( $file ),
			);
		}
		uasort(
			$plugins,
			function ( $a, $b ) {
				return $b['active'] <=> $a['active'] ? $b['active'] <=> $a['active'] : strcasecmp( $a['name'], $b['name'] );
			}
		);
		$all += $plugins;
		return $all;
	}

	public static function get( $doc ) {
		return self::is( $doc ) ? ( self::all()[ $doc ] ?? null ) : null;
	}

	/* Scanning */

	/** The scan of a document, or null. 'old': the plugin was updated since. */
	public static function scan_of( $doc ) {
		$scan = get_option( self::SCANS, array() )[ $doc ] ?? null;
		if ( ! $scan || ! empty( $scan['running'] ) ) {
			return null;
		}
		$bundle = self::get( $doc );
		return $scan + array( 'old' => $bundle && $bundle['version'] !== $scan['version'] );
	}

	private static function set_scan( $doc, $scan ) {
		$all = (array) get_option( self::SCANS, array() );
		if ( null === $scan ) {
			unset( $all[ $doc ] );
		} else {
			$all[ $doc ] = $scan;
		}
		update_option( self::SCANS, $all, false );
	}

	/**
	 * One step of a scan: files from $from on, for about $seconds. Returns array( done, total, id, finished ). $id names
	 * the scan from its first step to its last; what it did not find again is removed at the end.
	 */
	public static function scan( $doc, $from = 0, $id = 0, $seconds = 6 ) {
		global $wpdb;
		self::install();
		$bundle = self::get( $doc );
		if ( ! $bundle ) {
			return new WP_Error( 'snn_tr_bundle', __( 'This plugin or theme is not installed any more.', 'snn' ), array( 'status' => 404 ) );
		}
		wp_raise_memory_limit( 'admin' );
		$files = SNN_TR_Scan::files( $bundle['dir'], $bundle['only'] );
		$stop  = microtime( true ) + $seconds;
		$total = count( $files );
		$at    = max( 0, (int) $from );
		$found = array();
		if ( ! $at || ! $id ) {
			$at = 0;
			$id = max( time(), 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(scan) FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s', $doc ) ) );
			self::collect( $found, SNN_TR_Scan::header( $bundle ), 0 );
		}
		// At least one file, however slow the server is.
		for ( $first = true; $at < $total && ( $first || microtime( true ) < $stop ); $first = false ) {
			self::collect( $found, SNN_TR_Scan::file( $bundle['dir'], $files[ $at ], $bundle['domain'], 'theme' === $bundle['kind'] ), $at + 1 );
			++$at;
			if ( count( $found ) > 3000 ) {
				$ok = self::keep( $doc, $found, $id );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$found = array();
			}
		}
		$ok = self::keep( $doc, $found, $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( $at >= $total ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s AND scan <> %d', $doc, $id ) );
			$sum = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS texts, COALESCE( SUM(words), 0 ) AS words FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s', $doc ), ARRAY_A );
			self::set_scan( $doc, array( 'version' => $bundle['version'], 'time' => time(), 'texts' => (int) $sum['texts'], 'words' => (int) $sum['words'], 'counts' => array() ) );
			self::$merged = array();
			// An update may have moved published texts to another script, or dropped them.
			foreach ( self::domains( $doc ) as $domain ) {
				foreach ( SNN_TR_Files::index() as $lang => $domains ) {
					if ( isset( $domains[ $domain ] ) ) {
						self::compile( $domain, $lang );
					}
				}
			}
		}
		return array( 'done' => $at, 'total' => $total, 'id' => $id, 'finished' => $at >= $total );
	}

	/** Adds rows to key => row; the same text in several files is one row with several places. */
	private static function collect( array &$found, array $rows, $pos ) {
		foreach ( $rows as $i => $row ) {
			$key = SNN_TR_Store::string_key( $row['domain'], $row['context'], $row['single'] );
			if ( ! isset( $found[ $key ] ) ) {
				$row['refs']   = array( $row['ref'] );
				$row['js']     = array_filter( array( $row['js'] ) );
				$row['pos']    = $pos * 5000 + min( $i, 4999 );
				$found[ $key ] = $row;
				continue;
			}
			$old             = &$found[ $key ];
			$old['refs'][]   = $row['ref'];
			$old['js']       = array_filter( array_merge( $old['js'], array( $row['js'] ) ) );
			$old['plural']   = '' !== $old['plural'] ? $old['plural'] : $row['plural'];
			$old['note']     = '' !== $old['note'] ? $old['note'] : $row['note'];
			$old['area']     = min( $old['area'], $row['area'] );
			unset( $old );
		}
	}

	private static function keep( $doc, array $found, $id ) {
		global $wpdb;
		foreach ( array_chunk( $found, 200, true ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $key => $r ) {
				// The places a visitor meets first.
				$refs = array_values( array_unique( $r['refs'] ) );
				$near = array_map( array( 'SNN_TR_Scan', 'area' ), $refs );
				array_multisort( $near, array_keys( $refs ), $refs );
				$values[] = $wpdb->prepare(
					'(%s,%s,%s,%s,%s,%s,%s,%s,%s,%d,%d,%d,%d)',
					$doc,
					$key,
					mb_substr( $r['domain'], 0, 120 ),
					$r['context'],
					$r['single'],
					$r['plural'],
					$r['note'],
					implode( "\n", array_slice( $refs, 0, 5 ) ),
					implode( "\n", array_unique( $r['js'] ) ),
					$r['area'],
					min( 65535, SNN_TR_Text::words( $r['single'] ) ),
					$r['pos'],
					$id
				);
			}
			// A text found in an earlier step of this scan gets one more place; one of the last scan is replaced.
			$again = array();
			foreach ( array( 'refs', 'js' ) as $c ) {
				$again[] = "$c = IF( scan = VALUES(scan), TRIM( BOTH '\n' FROM CONCAT( LEFT( $c, 30000 ), '\n', VALUES($c) ) ), VALUES($c) )";
			}
			foreach ( array( 'plural', 'note' ) as $c ) {
				$again[] = "$c = IF( scan = VALUES(scan) AND $c <> '', $c, VALUES($c) )";
			}
			$again[] = 'area = IF( scan = VALUES(scan), LEAST( area, VALUES(area) ), VALUES(area) )';
			$again[] = 'pos = IF( scan = VALUES(scan), pos, VALUES(pos) )';
			$again[] = 'scan = VALUES(scan)'; // Last: the lines above compare with the old one.
			// phpcs:ignore WordPress.DB.PreparedSQL -- every value is prepared above.
			$done = $wpdb->query( 'INSERT INTO ' . self::table( 'texts' ) . ' (bundle,skey,domain,context,single,plural,note,refs,js,area,words,pos,scan) VALUES ' . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE ' . implode( ', ', $again ) );
			if ( false === $done ) {
				return new WP_Error( 'snn_tr_db', __( 'The texts could not be stored in the database.', 'snn' ) . ' ' . $wpdb->last_error, array( 'status' => 500 ) );
			}
		}
		return true;
	}

	private static function domains( $doc ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT domain FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s', $doc ) );
	}

	/** The text domain most of its texts have; others are of libraries inside it. A .po file is always for one domain. */
	private static function main_domain( $doc ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT domain FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s GROUP BY domain ORDER BY COUNT(*) DESC LIMIT 1', $doc ) );
	}

	/* Language packs */

	/** The files a language pack or the plugin itself has for a domain, the one WordPress prefers first. */
	private static function pack_files( $domain, $lang ) {
		$locale = SNN_TR_Languages::locale( $lang );
		$bases  = array( WP_LANG_DIR . "/plugins/$domain-$locale", WP_LANG_DIR . "/themes/$domain-$locale" );
		foreach ( self::all() as $b ) {
			if ( $b['domain'] === $domain ) {
				foreach ( array_unique( array( $b['folder'], 'languages', 'lang', 'i18n/languages' ) ) as $folder ) {
					$bases[] = rtrim( $b['dir'] . '/' . $folder, '/' ) . '/' . ( 'theme' === $b['kind'] ? $locale : "$domain-$locale" );
				}
			}
		}
		foreach ( $bases as $base ) {
			foreach ( array( '.l10n.php', '.mo' ) as $ext ) {
				if ( is_readable( $base . $ext ) ) {
					return array( $base . $ext );
				}
			}
		}
		return array();
	}

	/** The entries of a language pack: key => forms joined with a zero byte. */
	private static function pack( $domain, $lang ) {
		static $cache = array();
		$id = $domain . '|' . $lang;
		if ( ! isset( $cache[ $id ] ) ) {
			$cache[ $id ] = array();
			foreach ( self::pack_files( $domain, $lang ) as $path ) {
				$file = WP_Translation_File::create( $path );
				foreach ( $file ? $file->entries() : array() as $key => $text ) {
					// A plural's key is "one\0many" in .mo files.
					$cache[ $id ][ (string) strtok( (string) $key, "\0" ) ] = $text;
				}
				// Texts that only scripts use are not in it, but in a file for each script.
				foreach ( (array) glob( addcslashes( dirname( $path ) . "/$domain-" . SNN_TR_Languages::locale( $lang ), '*?[' ) . '-*.json' ) as $json ) {
					$data = json_decode( (string) file_get_contents( $json ), true );
					foreach ( (array) ( current( (array) ( $data['locale_data'] ?? array() ) ) ?: array() ) as $key => $texts ) {
						// A plural of a script may be in the other file as a single text.
						if ( '' !== $key && is_array( $texts ) && ( ! isset( $cache[ $id ][ $key ] ) || ( count( $texts ) > 1 && false === strpos( $cache[ $id ][ $key ], "\0" ) ) ) ) {
							$cache[ $id ][ $key ] = implode( "\0", array_map( 'strval', $texts ) );
						}
					}
				}
			}
		}
		return $cache[ $id ];
	}

	/** What a form shows without a translation of ours: the pack's text, or the source where the source is that language. */
	private static function given( array $row, $lang, $form ) {
		$pack  = self::pack( $row['domain'], $lang );
		$texts = $pack[ ( '' !== $row['context'] ? $row['context'] . "\4" : '' ) . $row['single'] ] ?? null;
		if ( is_string( $texts ) && '' !== $texts ) {
			$texts = explode( "\0", $texts );
			if ( '' === $row['plural'] || count( $texts ) === count( SNN_TR_Languages::forms( $lang ) ) ) {
				return $texts[ $form ] ?? '';
			}
		}
		return 'en' === $lang ? ( $form && '' !== $row['plural'] ? $row['plural'] : $row['single'] ) : '';
	}

	/** Gets the waiting language packs of all plugins and themes, as Dashboard → Updates does. Returns how many. */
	public static function get_packs() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( ! wp_can_install_language_pack() ) {
			return new WP_Error( 'snn_tr_packs', __( 'This website may not install language packs itself. Get them under Dashboard → Updates.', 'snn' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}
		SNN_TR_Admin::install_packs( true );
		wp_clean_update_cache();
		wp_update_plugins();
		wp_update_themes();
		$waiting = wp_get_translation_updates();
		if ( ! $waiting ) {
			return 0;
		}
		$upgrader = new Language_Pack_Upgrader( new Automatic_Upgrader_Skin() );
		$done     = $upgrader->bulk_upgrade( $waiting, array( 'clear_update_cache' => false ) );
		wp_clean_update_cache();
		return count( array_filter( (array) $done, function ( $r ) { return $r && ! is_wp_error( $r ); } ) );
	}

	/** How many language packs WordPress knows of that are not installed. */
	public static function waiting_packs() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$locales = array_map( array( 'SNN_TR_Languages', 'locale' ), array_keys( SNN_TR_Languages::for_plugins() ) );
		return count( array_filter( wp_get_translation_updates(), function ( $u ) use ( $locales ) {
			return in_array( $u->language, $locales, true );
		} ) );
	}

	/* The document */

	/**
	 * The texts with their translations, in the shape SNN_TR_Store::merged() gives. $only: keys to limit it to. Besides:
	 * pack (the text is the language pack's), area, note.
	 */
	public static function merged( $doc, $lang, ?array $only = null ) {
		global $wpdb;
		$id = $doc . '|' . $lang;
		if ( null === $only && isset( self::$merged[ $id ] ) ) {
			return self::$merged[ $id ];
		}
		self::install();
		$where = '';
		if ( null !== $only ) {
			$keys = array();
			foreach ( $only as $key ) {
				$keys[ (string) strtok( (string) $key, ':' ) ] = 1;
			}
			if ( ! $keys ) {
				return array();
			}
			$where = " AND t.skey IN ('" . implode( "','", array_map( 'esc_sql', array_keys( $keys ) ) ) . "')";
		}
		// phpcs:disable WordPress.DB.PreparedSQL -- $where is escaped above.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT t.skey,t.domain,t.context,t.single,t.plural,t.note,t.refs,t.area FROM ' . self::table( 'texts' ) . " t WHERE t.bundle = %s $where ORDER BY t.area, t.pos", $doc ), ARRAY_A );
		$own  = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT w.skey,w.form,w.target,w.live,w.ai FROM ' . self::table( 'words' ) . ' w JOIN ' . self::table( 'texts' ) . " t ON t.skey = w.skey WHERE w.lang = %s AND t.bundle = %s $where", $lang, $doc ), ARRAY_A ) as $w ) {
			$own[ $w['skey'] ][ (int) $w['form'] ] = $w;
		}
		// phpcs:enable
		$groups = array(
			SNN_TR_Scan::WEBSITE => __( 'Website', 'snn' ),
			SNN_TR_Scan::BOTH    => __( 'Website or admin area', 'snn' ),
			SNN_TR_Scan::ADMIN   => __( 'Admin area', 'snn' ),
		);
		$forms  = SNN_TR_Languages::forms( $lang );
		$out    = array();
		foreach ( $rows as $row ) {
			$place = '';
			foreach ( explode( "\n", $row['refs'] ) as $ref ) {
				$place = '' === $place || SNN_TR_Scan::area( strtok( $ref . ':', ':' ) ) < SNN_TR_Scan::area( strtok( $place, ':' ) ) ? $ref : $place;
			}
			foreach ( '' !== $row['plural'] ? $forms : array( null ) as $form => $numbers ) {
				$source = $row['single'];
				$label  = array_filter( array( $row['context'], $place ) );
				$tag    = $row['context'];
				if ( null !== $numbers ) {
					$source = self::source_of( $row, $numbers );
					/* translators: %s: numbers, for example "2, 3, 4 …" */
					array_unshift( $label, sprintf( __( 'For %s', 'snn' ), implode( ', ', $numbers ) . ( count( $numbers ) > 3 ? ' …' : '' ) ) );
					$tag = implode( ' · ', array_filter( array( $label[0], $row['context'] ) ) );
				}
				$key    = $row['skey'] . ( $form ? ':' . $form : '' );
				$raw    = self::given( $row, $lang, $form );
				$given  = '' !== $raw ? SNN_TR_Text::shown_as( $raw, $source ) : '';
				$mine   = $own[ $row['skey'] ][ $form ] ?? null;
				$has    = $mine && '' !== $mine['target'];
				$target = $has ? $mine['target'] : $given;
				if ( null !== $only && ! in_array( $key, $only, true ) ) {
					continue;
				}
				$out[ $key ] = array(
					'type'   => 'rich',
					'value'  => $source,
					'label'  => implode( ' · ', $label ),
					'tag'    => $tag,
					'group'  => $groups[ $row['area'] ],
					'key'    => $key,
					'hash'   => md5( $source ),
					'shown'  => SNN_TR_Text::split( $source )['text'],
					'target' => $target,
					'status' => '' !== $target ? 'done' : 'new',
					'from'   => '',
					'before' => '',
					'ai'     => $has && $mine['ai'],
					'pack'   => ! $has && '' !== $given,
					'given'  => $given,
					'raw'    => $raw,
					'note'   => $row['note'],
					'area'   => (int) $row['area'],
					'live'   => $mine ? (string) $mine['live'] : '',
					'mine'   => $has,
				);
			}
		}
		if ( null === $only ) {
			self::$merged[ $id ] = $out;
		}
		return $out;
	}

	/** The source a translator sees for a plural form: "One item" fits only 1, "%d item" also 21 and 31. */
	private static function source_of( array $row, array $numbers ) {
		preg_match_all( SNN_TR_Text::PRINTF, $row['single'], $a );
		preg_match_all( SNN_TR_Text::PRINTF, $row['plural'], $b );
		$one = in_array( 1, $numbers, true ) && ( $a[0] === $b[0] || ! array_diff( $numbers, array( 0, 1 ) ) );
		return $one ? $row['single'] : $row['plural'];
	}

	/** See SNN_TR_Store::save_many(). A text that is the same as the language pack's is not stored. */
	public static function save_many( $doc, $lang, array $items, $ai = false, $replace = true ) {
		global $wpdb;
		$segments = self::merged( $doc, $lang, array_map( 'strval', array_keys( $items ) ) );
		$saved    = array();
		$errors   = array();
		$table    = self::table( 'words' );
		foreach ( $items as $key => $item ) {
			list( $target, $hash ) = $item;
			$seg = $segments[ $key ] ?? null;
			if ( ! $seg || $seg['hash'] !== $hash ) {
				$errors[ $key ] = new WP_Error( 'snn_tr_changed', __( 'The source text has changed. Reload the page to see it.', 'snn' ), array( 'status' => 409 ) );
				continue;
			}
			if ( ! $replace && 'done' === $seg['status'] ) {
				continue;
			}
			$clean = SNN_TR_Text::clean_target( 'rich', $target, $seg['shown'], true, SNN_TR_Text::split( $seg['value'] )['tags'] );
			if ( is_wp_error( $clean ) ) {
				$clean->add_data( array( 'status' => 400 ) );
				$errors[ $key ] = $clean;
				continue;
			}
			$clean = $clean === $seg['given'] ? '' : $clean;
			$parts = explode( ':', (string) $key );
			$where = array( $parts[0], $lang, (int) ( $parts[1] ?? 0 ) );
			if ( '' === $clean && '' === $seg['live'] ) {
				$ok = $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE skey = %s AND lang = %s AND form = %d", $where ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			} else {
				$ok = $wpdb->query( $wpdb->prepare( "INSERT INTO $table (skey,lang,form,target,ai,user_id,time) VALUES (%s,%s,%d,%s,%d,%d,%d) ON DUPLICATE KEY UPDATE target = VALUES(target), ai = VALUES(ai), user_id = VALUES(user_id), time = VALUES(time)", array_merge( $where, array( $clean, $ai && '' !== $clean ? 1 : 0, get_current_user_id(), time() ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			}
			if ( false === $ok ) {
				$errors[ $key ] = new WP_Error( 'snn_tr_db', __( 'This translation could not be stored in the database.', 'snn' ), array( 'status' => 500 ) );
				continue;
			}
			$shown         = '' !== $clean ? $clean : $seg['given'];
			$saved[ $key ] = array( 'target' => $shown, 'status' => '' === $shown ? 'new' : 'done', 'ai' => $ai && '' !== $clean, 'pack' => '' === $clean && '' !== $shown, 'mine' => '' !== $clean );
		}
		self::touched( $doc, $lang );
		return array( 'saved' => $saved, 'errors' => $errors );
	}

	public static function approve( $doc, $lang, array $keys ) {
		global $wpdb;
		$done = array();
		foreach ( self::merged( $doc, $lang, $keys ) as $key => $seg ) {
			if ( $seg['ai'] ) {
				$parts = explode( ':', (string) $key );
				$wpdb->update( self::table( 'words' ), array( 'ai' => 0, 'user_id' => get_current_user_id() ), array( 'skey' => $parts[0], 'lang' => $lang, 'form' => (int) ( $parts[1] ?? 0 ) ) );
				$done[] = (string) $key;
			}
		}
		self::touched( $doc, $lang );
		return $done;
	}

	public static function publish( $doc, $lang ) {
		return self::put_live( $doc, $lang, "NULLIF( w.target, '' )" );
	}

	public static function unpublish( $doc, $lang ) {
		return self::put_live( $doc, $lang, 'NULL' );
	}

	private static function put_live( $doc, $lang, $what ) {
		global $wpdb;
		$words = self::table( 'words' );
		$texts = self::table( 'texts' );
		// phpcs:disable WordPress.DB.PreparedSQL -- table names and the two values above.
		$wpdb->query( $wpdb->prepare( "UPDATE $words w JOIN $texts t ON t.skey = w.skey SET w.live = $what WHERE t.bundle = %s AND w.lang = %s", $doc, $lang ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $words WHERE lang = %s AND target = '' AND live IS NULL", $lang ) );
		// phpcs:enable
		self::touched( $doc, $lang );
		foreach ( self::domains( $doc ) as $domain ) {
			$done = self::compile( $domain, $lang );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return true;
	}

	/** Writes the published translations of a text domain, of all plugins that use it, to its files. */
	public static function compile( $domain, $lang ) {
		global $wpdb;
		if ( ! isset( SNN_TR_Languages::catalog()[ $lang ] ) ) {
			return true;
		}
		self::install();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT t.skey,t.domain,t.context,t.single,t.plural,t.js,w.form,w.live FROM ' . self::table( 'texts' ) . ' t JOIN ' . self::table( 'words' ) . " w ON w.skey = t.skey WHERE t.domain = %s AND w.lang = %s AND w.live IS NOT NULL AND w.live <> ''", $domain, $lang ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$texts = array();
		foreach ( $rows as $r ) {
			$old                 = $texts[ $r['skey'] ] ?? $r + array( 'forms' => array(), 'scripts' => array() );
			$old['plural']       = '' !== $old['plural'] ? $old['plural'] : $r['plural'];
			$old['scripts']      = array_merge( $old['scripts'], array_filter( explode( "\n", $r['js'] ) ) );
			$old['forms'][ (int) $r['form'] ] = $r['live'];
			$texts[ $r['skey'] ] = $old;
		}
		$messages = array();
		$scripts  = array();
		$forms    = SNN_TR_Languages::forms( $lang );
		foreach ( $texts as $row ) {
			$all = array();
			foreach ( '' !== $row['plural'] ? $forms : array( array( 1 ) ) as $form => $numbers ) {
				$source = '' !== $row['plural'] ? self::source_of( $row, $numbers ) : $row['single'];
				$all[]  = isset( $row['forms'][ $form ] ) ? (string) SNN_TR_Text::code( $row['forms'][ $form ], $source ) : self::given( $row, $lang, $form );
			}
			if ( in_array( '', $all, true ) ) {
				continue; // A plural with a missing form would show nothing for some numbers.
			}
			$key              = ( '' !== $row['context'] ? $row['context'] . "\4" : '' ) . $row['single'];
			$messages[ $key ] = implode( "\0", $all );
			foreach ( array_unique( $row['scripts'] ) as $script ) {
				$scripts[ $script ][] = $key;
			}
		}
		return SNN_TR_Files::write( $domain, $lang, $messages, $scripts );
	}

	public static function unpublished( $doc, $lang ) {
		return self::exists_row( $doc, $lang, "w.target <> COALESCE( w.live, '' ) COLLATE utf8mb4_bin" );
	}

	public static function is_live( $doc, $lang ) {
		return self::exists_row( $doc, $lang, 'w.live IS NOT NULL' );
	}

	private static function exists_row( $doc, $lang, $what ) {
		global $wpdb;
		self::install();
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table( 'words' ) . ' w JOIN ' . self::table( 'texts' ) . " t ON t.skey = w.skey WHERE t.bundle = %s AND w.lang = %s AND $what LIMIT 1", $doc, $lang ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* Numbers and search */

	private static function touched( $doc, $lang ) {
		self::$merged = array();
		$scan         = get_option( self::SCANS, array() )[ $doc ] ?? null;
		if ( isset( $scan['counts'][ $lang ] ) ) {
			unset( $scan['counts'][ $lang ] );
			self::set_scan( $doc, $scan );
		}
	}

	/** SNN_TR_Store::progress() of a scanned document, plus 'mine', 'live' and 'open' (work not published). Kept until something changes. */
	public static function count( $doc, $lang ) {
		$scan = self::scan_of( $doc );
		if ( ! $scan ) {
			return null;
		}
		$packs = array();
		foreach ( self::domains( $doc ) as $domain ) {
			foreach ( self::pack_files( $domain, $lang ) as $path ) {
				$packs[] = $path . filemtime( $path );
			}
		}
		$state = md5( self::VERSION . implode( '|', $packs ) . SNN_TR_Languages::locale( $lang ) );
		$known = $scan['counts'][ $lang ] ?? null;
		if ( $known && $known['state'] === $state ) {
			return $known;
		}
		$merged = self::merged( $doc, $lang );
		$count  = SNN_TR_Store::progress( $merged ) + array(
			'state' => $state,
			'mine'  => count( array_filter( array_column( $merged, 'mine' ) ) ),
			'live'  => self::is_live( $doc, $lang ),
			'open'  => self::unpublished( $doc, $lang ),
		);
		unset( $scan['old'] );
		$scan['counts'][ $lang ] = $count;
		self::set_scan( $doc, $scan );
		return $count;
	}

	/**
	 * Finds a text in every scanned plugin and theme: in the source, in our translations and in the language packs.
	 * Returns at most $limit rows: array( doc, lang, key, shown, target, pack, label, note ).
	 */
	public static function search( $needle, $lang, $limit = 60 ) {
		$needle = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', $needle ) ) );
		$out    = array( array(), array(), array() );
		if ( '' === $needle ) {
			return array();
		}
		foreach ( self::all() as $doc => $bundle ) {
			if ( ! self::scan_of( $doc ) ) {
				continue;
			}
			foreach ( self::merged( $doc, $lang ) as $seg ) {
				$best = 3;
				foreach ( array( $seg['shown'], $seg['target'] ) as $text ) {
					$text = mb_strtolower( trim( preg_replace( array( SNN_TR_Text::MARKER, '/\s+/u' ), array( '', ' ' ), $text ) ) );
					$at   = '' === $text ? false : mb_strpos( $text, $needle );
					// The very text first, then those that begin with it.
					$best = false === $at ? $best : min( $best, $text === $needle ? 0 : ( 0 === $at ? 1 : 2 ) );
				}
				if ( $best < 3 && count( $out[ $best ] ) < $limit ) {
					$out[ $best ][] = array( 'doc' => $doc, 'name' => $bundle['name'] ) + $seg;
				}
			}
			unset( self::$merged[ $doc . '|' . $lang ] ); // One plugin in memory at a time.
		}
		return array_slice( array_merge( ...$out ), 0, $limit );
	}

	/* .po files */

	/** The document as a .po file, readable by Loco Translate, Poedit and translation agencies. */
	public static function export( $doc, $lang ) {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$po = new PO();
		$po->set_header( 'Project-Id-Version', self::get( $doc )['name'] . ' ' . self::get( $doc )['version'] );
		$po->set_header( 'Language', SNN_TR_Languages::locale( $lang ) );
		$po->set_header( 'MIME-Version', '1.0' );
		$po->set_header( 'Content-Type', 'text/plain; charset=UTF-8' );
		$po->set_header( 'Content-Transfer-Encoding', '8bit' );
		$po->set_header( 'Plural-Forms', SNN_TR_Languages::plurals( $lang ) );
		$po->set_header( 'X-Generator', 'SNN Translate' );
		global $wpdb;
		$merged = self::merged( $doc, $lang );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'texts' ) . ' WHERE bundle = %s AND domain = %s ORDER BY area, pos', $doc, self::main_domain( $doc ) ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$forms = array();
			$fuzzy = false;
			foreach ( '' !== $row['plural'] ? array_keys( SNN_TR_Languages::forms( $lang ) ) : array( 0 ) as $form ) {
				$seg     = $merged[ $row['skey'] . ( $form ? ':' . $form : '' ) ];
				$forms[] = $seg['mine'] ? (string) SNN_TR_Text::code( $seg['target'], $seg['value'] ) : $seg['raw'];
				$fuzzy   = $fuzzy || $seg['ai'];
			}
			$po->add_entry(
				new Translation_Entry(
					array(
						'singular'           => $row['single'],
						'plural'             => '' !== $row['plural'] ? $row['plural'] : null,
						'context'            => '' !== $row['context'] ? $row['context'] : null,
						'translations'       => implode( '', $forms ) === '' ? array() : $forms,
						'extracted_comments' => '' !== $row['note'] ? 'translators: ' . $row['note'] : '',
						'references'         => array_filter( explode( "\n", $row['refs'] ) ),
						'flags'              => $fuzzy ? array( 'fuzzy' ) : array(),
					)
				)
			);
		}
		return str_replace( "\r", '\r', $po->export() ); // WordPress leaves this one unescaped, and then cannot read the file.
	}

	/** Takes the translations of a .po file over as work, to be published. Returns array( taken, same, unknown, errors ). */
	public static function import( $doc, $lang, $path ) {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$po = new PO();
		if ( ! $po->import_from_file( $path ) || ! $po->entries ) {
			return new WP_Error( 'snn_tr_po', __( 'This is not a .po file with translations.', 'snn' ), array( 'status' => 400 ) );
		}
		$said = $po->headers['Language'] ?? '';
		if ( '' !== trim( $said ) && SNN_TR_Files::lang_of( str_replace( '-', '_', trim( $said ) ) ) !== $lang ) {
			/* translators: 1: language in the file, 2: chosen language */
			return new WP_Error( 'snn_tr_po_lang', sprintf( __( 'This file is for the language "%1$s", not for %2$s.', 'snn' ), $said, SNN_TR_Languages::catalog()[ $lang ][0] ), array( 'status' => 400 ) );
		}
		$merged  = self::merged( $doc, $lang );
		$by      = array();
		$domain  = self::main_domain( $doc );
		foreach ( $po->entries as $e ) {
			$by[ SNN_TR_Store::string_key( $domain, (string) $e->context, $e->singular ) ] = $e;
		}
		$items  = array();
		$result = array( 'taken' => 0, 'same' => 0, 'unknown' => 0, 'errors' => 0 );
		$used   = array();
		$forms  = count( SNN_TR_Languages::forms( $lang ) );
		foreach ( $merged as $key => $seg ) {
			$parts = explode( ':', (string) $key );
			$e     = $by[ $parts[0] ] ?? null;
			if ( ! $e ) {
				continue;
			}
			$used[ spl_object_id( $e ) ] = 1;
			$text = $e->translations[ (int) ( $parts[1] ?? 0 ) ] ?? '';
			if ( '' === $text || ( $e->is_plural && count( $e->translations ) !== $forms ) ) {
				continue;
			}
			$text = SNN_TR_Text::shown_as( $text, $seg['value'] );
			if ( $text === $seg['target'] ) {
				++$result['same'];
			} else {
				$items[ $key ] = array( $text, $seg['hash'], in_array( 'fuzzy', $e->flags, true ) );
			}
		}
		$result['unknown'] = count( $po->entries ) - count( $used );
		foreach ( array( false, true ) as $draft ) {
			$some = array_filter( $items, function ( $i ) use ( $draft ) { return $i[2] === $draft; } );
			foreach ( array_chunk( $some, 500, true ) as $chunk ) {
				$done              = self::save_many( $doc, $lang, $chunk, $draft );
				$result['taken']  += count( $done['saved'] );
				$result['errors'] += count( $done['errors'] );
			}
		}
		return $result;
	}
}
