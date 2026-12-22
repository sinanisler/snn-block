<?php
/**
 * The published translations of plugins and themes, as files WordPress reads: wp-content/languages/snn/
 *
 *   <domain>-<language>.l10n.php   every text, in WordPress's own format
 *   <domain>-<language>.js.php     script => the keys of its texts, for texts printed by JavaScript
 *
 * They are loaded before the plugin's language pack, so a text found here wins and all others come from the pack. This
 * works wherever the language is used: the website, the admin area, emails. Plugin updates never touch them. The option
 * snn_tr_files lists them, so a page without any costs nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Files {

	/** Option: language => domain => time. */
	const INDEX = 'snn_tr_files';

	private static $scripts = array();
	/** Script folders whose later-loaded scripts have their texts on this page already. */
	private static $chunks = array();

	public static function dir() {
		return WP_LANG_DIR . '/snn/';
	}

	public static function index() {
		$index = get_option( self::INDEX, array() );
		return is_array( $index ) ? $index : array();
	}

	private static function path( $domain, $lang, $kind = 'l10n' ) {
		$safe = preg_replace( '/[^A-Za-z0-9_.-]/', '', $domain );
		$safe = $safe === $domain ? $safe : $safe . '-' . md5( $domain );
		return self::dir() . $safe . '-' . $lang . '.' . $kind . '.php';
	}

	/** The language code of a WordPress locale: de_AT and de_DE_formal use de. '' for none. */
	public static function lang_of( $locale ) {
		foreach ( SNN_TR_Languages::catalog() as $code => $l ) {
			if ( $l[1] === $locale ) {
				return $code;
			}
		}
		$code = strtolower( (string) strtok( (string) $locale, '_' ) );
		return isset( SNN_TR_Languages::catalog()[ $code ] ) ? $code : '';
	}

	/** The file for a domain in a locale, or ''. */
	private static function find( $domain, $locale ) {
		static $langs = array();
		$lang = $langs[ $locale ] ?? ( $langs[ $locale ] = self::lang_of( $locale ) );
		return '' !== $lang && isset( self::index()[ $lang ][ $domain ] ) ? self::path( $domain, $lang ) : '';
	}

	public static function boot() {
		if ( ! self::index() ) {
			return;
		}
		add_filter( 'lang_dir_for_domain', array( __CLASS__, 'folder' ), 10, 3 );
		add_filter( 'load_translation_file', array( __CLASS__, 'load' ), 10, 3 );
		add_filter( 'pre_load_script_translations', array( __CLASS__, 'script' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'heal' ) );
		// What plugins loaded before the theme is loaded again, with these files first.
		$locale = determine_locale();
		foreach ( array_keys( self::index()[ self::lang_of( $locale ) ] ?? array() ) as $domain ) {
			if ( isset( $GLOBALS['l10n'][ $domain ] ) ) {
				WP_Translation_Controller::get_instance()->unload_textdomain( $domain, $locale );
				unset( $GLOBALS['l10n'][ $domain ] );
			}
		}
	}

	/** Without a language pack WordPress would not look any further. */
	public static function folder( $path, $domain, $locale ) {
		return ! $path && '' !== self::find( $domain, $locale ) ? self::dir() : $path;
	}

	/** Just before WordPress loads a domain's file. */
	public static function load( $file, $domain, $locale ) {
		$own = is_string( $locale ) ? self::find( $domain, $locale ) : '';
		if ( '' === $own || $file === $own || ! WP_Translation_Controller::get_instance()->load_file( $own, $domain, $locale ) ) {
			return $file;
		}
		$base = preg_replace( '/(\.l10n\.php|\.mo)$/', '', $file );
		return is_readable( $base . '.l10n.php' ) || is_readable( $base . '.mo' ) ? $file : $own;
	}

	/** The published entries of a domain: key => forms joined with a zero byte. */
	private static function messages( $domain, $lang ) {
		static $cache = array();
		$path = self::path( $domain, $lang );
		if ( ! isset( $cache[ $path ] ) ) {
			$data           = is_readable( $path ) ? include $path : array();
			$cache[ $path ] = is_array( $data ) ? (array) ( $data['messages'] ?? array() ) : array();
		}
		return $cache[ $path ];
	}

	/** True when the plugin's own document has a published translation of a text. */
	public static function has( $domain, $context, $text, $lang ) {
		return isset( self::index()[ $lang ][ $domain ], self::messages( $domain, $lang )[ ( '' !== $context ? $context . "\4" : '' ) . $text ] );
	}

	/* Scripts */

	/** A script's address below its plugin or theme, as WordPress names its translation files. */
	private static function script_path( $handle ) {
		$item = wp_scripts()->registered[ $handle ] ?? null;
		$src  = $item ? (string) $item->src : '';
		if ( ! $item && function_exists( 'wp_script_modules' ) && method_exists( wp_script_modules(), 'get_registered' ) ) {
			$module = wp_script_modules()->get_registered( $handle );
			$src    = is_array( $module ) ? (string) ( $module['src'] ?? '' ) : '';
		}
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		$root = (string) wp_parse_url( content_url(), PHP_URL_PATH );
		if ( '' === $path || 0 !== strpos( $path, $root . '/' ) ) {
			return '';
		}
		$path = implode( '/', array_slice( explode( '/', trim( substr( $path, strlen( $root ) ), '/' ) ), 2 ) );
		return (string) preg_replace( '/\.min\.js$/', '.js', $path );
	}

	/** The texts of a script: WordPress asks for one file after the other, and with false when there is none. */
	public static function script( $json, $file, $handle, $domain ) {
		$locale = determine_locale();
		if ( null !== $json || '' === self::find( $domain, $locale ) || ( $file && ! is_readable( $file ) ) ) {
			return $json;
		}
		$lang = self::lang_of( $locale );
		$own  = self::script_texts( $handle, $domain, $lang );
		if ( ! $own ) {
			return $json;
		}
		$data = $file ? json_decode( (string) file_get_contents( $file ), true ) : null;
		$key  = is_array( $data['locale_data'] ?? null ) ? key( $data['locale_data'] ) : null;
		if ( null === $key || ! is_array( $data['locale_data'][ $key ] ) ) {
			$key  = 'messages';
			$data = array( 'domain' => 'messages', 'locale_data' => array( 'messages' => array( '' => array( 'domain' => 'messages', 'lang' => $lang, 'plural-forms' => SNN_TR_Languages::plurals( $lang ) ) ) ) );
		}
		$data['locale_data'][ $key ] = $own + $data['locale_data'][ $key ];
		return wp_json_encode( $data );
	}

	private static function script_texts( $handle, $domain, $lang ) {
		$path = self::path( $domain, $lang, 'js' );
		if ( ! isset( self::$scripts[ $path ] ) ) {
			$map                    = is_readable( $path ) ? include $path : array();
			self::$scripts[ $path ] = is_array( $map ) ? $map : array();
		}
		$map  = self::$scripts[ $path ];
		$here = $map ? self::script_path( $handle ) : '';
		if ( '' === $here ) {
			return array();
		}
		$keys = $map[ $here ] ?? array();
		// Parts of an app that it loads when they are needed: their texts come with its first script on the page.
		foreach ( $map as $name => $more ) {
			$folder = '*' === $name[0] ? preg_replace( '#(^|/)chunks?$#', '', dirname( substr( $name, 1 ) ) ) : null;
			if ( null !== $folder && 0 === strpos( $here, '' === $folder || '.' === $folder ? '' : $folder . '/' ) && ! isset( self::$chunks[ $domain . $name ] ) ) {
				self::$chunks[ $domain . $name ] = true;
				$keys                            = array_merge( $keys, $more );
			}
		}
		$messages = self::messages( $domain, $lang );
		$out      = array();
		foreach ( $keys as $key ) {
			if ( isset( $messages[ $key ] ) ) {
				$out[ $key ] = explode( "\0", $messages[ $key ] );
			}
		}
		return $out;
	}

	/* Writing */

	/**
	 * Writes the files of a domain and language, or removes them when there is nothing to say. $messages: key => forms;
	 * $scripts: script => keys. Returns true or a WP_Error.
	 */
	public static function write( $domain, $lang, array $messages, array $scripts ) {
		$index = self::index();
		$paths = array( self::path( $domain, $lang ), self::path( $domain, $lang, 'js' ) );
		if ( $messages ) {
			$data = array(
				'domain'       => $domain,
				'language'     => $lang,
				'plural-forms' => SNN_TR_Languages::plurals( $lang ),
				'x-generator'  => 'SNN Translate',
				'messages'     => $messages,
			);
			if ( ! wp_mkdir_p( self::dir() ) || ! self::put( $paths[0], $data ) || ! self::put( $paths[1], $scripts ) ) {
				/* translators: %s: folder */
				return new WP_Error( 'snn_tr_files', sprintf( __( 'The translation could not be written to %s. Ask your host to make this folder writable.', 'snn' ), str_replace( ABSPATH, '', self::dir() ) ), array( 'status' => 500 ) );
			}
			$index[ $lang ][ $domain ] = time();
		} else {
			foreach ( $paths as $path ) {
				if ( file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}
			unset( $index[ $lang ][ $domain ] );
		}
		update_option( self::INDEX, array_filter( $index ), true );
		return true;
	}

	/** In one move, so that no visitor reads half a file. */
	private static function put( $path, array $data ) {
		$temp = $path . '.' . wp_generate_password( 8, false ) . '.tmp';
		if ( false === file_put_contents( $temp, "<?php\nreturn " . var_export( $data, true ) . ";\n" ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- data as PHP, like WordPress's own language files.
			return false;
		}
		chmod( $temp, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
		if ( ! rename( $temp, $path ) ) {
			wp_delete_file( $temp );
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		wp_opcache_invalidate( $path, true );
		return true;
	}

	/** After a move to another server the files may be missing: they are written again from the database. */
	public static function heal() {
		if ( get_transient( 'snn_tr_healed' ) ) {
			return;
		}
		set_transient( 'snn_tr_healed', 1, HOUR_IN_SECONDS );
		foreach ( self::index() as $lang => $domains ) {
			foreach ( array_keys( $domains ) as $domain ) {
				if ( ! file_exists( self::path( $domain, $lang ) ) ) {
					SNN_TR_Bundles::compile( (string) $domain, $lang );
				}
			}
		}
	}
}
