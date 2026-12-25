<?php
/**
 * The areas of the settings registry (settings.php): one for each page of SNN Settings whose feature is on. Cleaning and
 * saving are the ones of the page. Labels are read late, so the language of the user counts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Settings_Areas {

	/** Rights that make a role as strong as an administrator, or nearly. */
	const STRONG = array( 'manage_options', 'manage_snn_roles', 'edit_users', 'create_users', 'delete_users', 'promote_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'edit_files', 'unfiltered_html', 'unfiltered_upload', 'import', 'export' );
	const SECURITY = array( 'enable_limit_login', 'hide_user_names', 'disable_xmlrpc', 'disable_file_edit', 'security_headers', 'disable_bundled_theme_install', 'disable_gravatar', 'disable_wp_emojicons', 'remove_rss', 'enable_custom_login_url' );
	const EDITOR = array( 'disable_fullscreen', 'disable_welcome_guide', 'disable_spotlight_mode', 'enable_top_toolbar' );
	/** AI settings: name => array( option, standard, allowed values or array( least, most ) ). */
	const AI = array(
		'provider'             => array( 'snn_ai_provider', 'openrouter', 'openrouter|custom' ),
		'system_prompt'        => array( 'snn_system_prompt', '', null ),
		'model'                => array( 'snn_openrouter_model', '', null ),
		'model_provider'       => array( 'snn_openrouter_model_provider', '', null ),
		'image_model'          => array( 'snn_openrouter_image_model', '', null ),
		'image_model_provider' => array( 'snn_openrouter_image_model_provider', '', null ),
		'custom_endpoint'      => array( 'snn_custom_api_endpoint', '', null ),
		'custom_model'         => array( 'snn_custom_model', '', null ),
		'image_aspect_ratio'   => array( 'snn_ai_image_aspect_ratio', '16:9', '1:1|2:3|3:2|3:4|4:3|4:5|5:4|9:16|16:9|21:9' ),
		'image_size'           => array( 'snn_ai_image_size', '1K', '1K|2K|4K' ),
		'temperature'          => array( 'snn_ai_temperature', '0.7', array( 0, 2 ) ),
		'max_tokens'           => array( 'snn_ai_max_tokens', '16000', array( 1, 1000000 ) ),
		'top_p'                => array( 'snn_ai_top_p', '1', array( 0, 1 ) ),
		'frequency_penalty'    => array( 'snn_ai_frequency_penalty', '0', array( -2, 2 ) ),
		'presence_penalty'     => array( 'snn_ai_presence_penalty', '0', array( -2, 2 ) ),
	);

	private static function bool( $v ) {
		return rest_sanitize_boolean( $v );
	}

	private static function bad( $text ) {
		return new WP_Error( 'snn_settings', $text, array( 'status' => 400 ) );
	}

	/** Two lists of rows as one: what is only here stays, the same row (by name) comes from the file and keeps its $id. */
	private static function together( array $here, $file, callable $name, $id = '' ) {
		$at = array();
		foreach ( $here as $i => $row ) {
			$at[ $name( $row ) ] = $i;
		}
		foreach ( array_filter( (array) $file, 'is_array' ) as $row ) {
			$i = $at[ $name( $row ) ] ?? null;
			if ( null === $i ) {
				$here[] = $row;
			} else {
				$here[ $i ] = ( '' !== $id && isset( $here[ $i ][ $id ] ) ? array( $id => $here[ $i ][ $id ] ) : array() ) + $row;
			}
		}
		return array_values( $here );
	}

	private static function scalar( $v ) {
		return is_scalar( $v ) ? (string) $v : '';
	}

	public static function init() {
		self::content();
		self::design();
		self::editing();
		self::security();
		self::redirects();
		self::seo();
		self::mail();
		self::roles();
		self::cookies();
		self::snippets();
		self::simple();
		self::ai();
		self::logs();
	}

	/* ---------- one page each ---------- */

	/** Post types, taxonomies and field groups: for export and import. They have MCP tools and a history of their own. */
	private static function content() {
		$by = fn( $rows, $key ) => array_column( $rows, null, $key );
		SNN_Settings::add( 'content', array(
			'label'   => __( 'Post types, taxonomies and fields', 'snn' ),
			'names'   => array( 'types' => __( 'Post Types', 'snn' ) ),
			'page'    => 'snn-custom-post-types',
			'history' => false,
			'mcp'     => false,
			'load'    => fn() => array( 'types' => $by( SNN_Content_Model::types(), 'slug' ), 'taxes' => $by( SNN_Content_Model::taxes(), 'slug' ), 'fields' => class_exists( 'SNN_Fields' ) ? $by( SNN_Fields::groups(), 'id' ) : array() ),
			'clean'   => function ( $s ) use ( $by ) {
				$rows = fn( $k ) => array_values( array_filter( (array) ( $s[ $k ] ?? array() ), 'is_array' ) );
				$done = SNN_Content_Model::save( $rows( 'types' ), $rows( 'taxes' ), array( 'dry_run' => true ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$fields = class_exists( 'SNN_Fields' ) ? array_map( array( 'SNN_Fields', 'clean_group' ), $rows( 'fields' ) ) : array();
				$bad    = $fields ? SNN_Fields::problems( $fields ) : array();
				return $bad ? self::bad( implode( ' ', array_unique( $bad ) ) ) : array( 'types' => $by( $rows( 'types' ), 'slug' ), 'taxes' => $by( $rows( 'taxes' ), 'slug' ), 'fields' => $by( $fields, 'id' ) );
			},
			'store'   => function ( $s ) {
				$done = SNN_Content_Model::save( array_values( $s['types'] ), array_values( $s['taxes'] ) );
				return ! is_wp_error( $done ) && $s['fields'] && class_exists( 'SNN_Fields' ) ? SNN_Fields::save_groups( array_values( $s['fields'] ) ) : $done;
			},
			'records' => array( 'types' => fn( $r ) => $r['plural'], 'taxes' => fn( $r ) => $r['plural'], 'fields' => fn( $r ) => $r['title'] ),
			// A row of the file replaces the one here as a whole.
			'import'  => fn( $s, $now ) => array_map( fn( $rows ) => array_filter( (array) $rows, 'is_array' ), array_intersect_key( $s, $now ) ),
		) );
	}

	private static function design() {
		if ( ! class_exists( 'SNN_Admin_Design' ) ) {
			return;
		}
		$clean = fn( $s ) => SNN_Admin_Design::clean( array_filter( $s, 'is_array' ) ) + array( 'title' => sanitize_text_field( self::scalar( $s['title'] ?? '' ) ) );
		SNN_Settings::add( 'admin-design', array(
			'label'   => __( 'Admin Design', 'snn' ),
			'page'    => 'snn-admin-design',
			'options' => array( SNN_Admin_Design::OPTION, 'snn_menu_title' ),
			// As stored, not as shown: the cleaning on its own, without the memory of the class.
			'load'    => function () {
				$saved = (array) get_option( SNN_Admin_Design::OPTION, array() );
				$title = array( 'title' => (string) get_option( 'snn_menu_title', '' ) );
				return array_intersect_key( $saved, SNN_Admin_Design::defaults() ) ? self::over( SNN_Admin_Design::defaults(), $saved ) + $title : SNN_Admin_Design::defaults() + $title;
			},
			'clean'   => $clean,
			'store'   => function ( $s ) {
				$title = $s['title'];
				unset( $s['title'] );
				SNN_Admin_Design::save( $s );
				'' === $title ? delete_option( 'snn_menu_title' ) : update_option( 'snn_menu_title', $title );
			},
			'warn'    => function ( $now, $to ) {
				$new = array_diff( $to['bar']['no_admin'], $now['bar']['no_admin'] );
				/* translators: %s: names of roles */
				$out  = $new ? array( sprintf( __( 'These roles can no longer open the admin area: %s.', 'snn' ), implode( ', ', $new ) ) ) : array();
				$text = $to['dash']['text'];
				return $text !== $now['dash']['text'] && wp_kses_post( $text ) !== $text ? array_merge( $out, array( __( 'The text on the dashboard holds code that runs for everybody who opens it.', 'snn' ) ) ) : $out;
			},
			'local'   => array( 'brand.logo', 'login.image' ),
			'about'   => 'brand, menu (size in pixels; tree is the order: {k: key, s: [keys of its submenu]}; items: names, icons and who does not see an entry: hide: {role: hide or block}), bar, login page, dash (dashboard). title is the name of the menu SNN Settings.',
		) );
	}

	private static function editing() {
		if ( ! function_exists( 'snn_sanitize_other_settings' ) ) {
			return;
		}
		$flags = array( 'disable_comments_completely', 'disable_product_reviews', 'enable_thumbnail_column' );
		SNN_Settings::add( 'editing', array(
			'label'   => __( 'Editing', 'snn' ),
			'page'    => 'snn-other-settings',
			'options' => array( 'snn_other_settings', 'snn_revision_settings', 'comment_registration' ),
			'load'    => function () use ( $flags ) {
				$o = (array) get_option( 'snn_other_settings', array() );
				$d = (array) get_option( 'snn_revision_settings', array() );
				$s = array( 'revisions_limit' => (int) ( $o['revisions_limit'] ?? 0 ), 'enable_draft_revision' => ! empty( $d['enable_draft_revision'] ), 'comments_only_logged_in' => (bool) get_option( 'comment_registration' ) );
				foreach ( $flags as $f ) {
					$s[ $f ] = ! empty( $o[ $f ] );
				}
				return $s;
			},
			'clean'   => function ( $s ) use ( $flags ) {
				$out = array( 'revisions_limit' => max( 0, (int) self::scalar( $s['revisions_limit'] ?? 0 ) ) );
				foreach ( array_merge( array( 'enable_draft_revision', 'comments_only_logged_in' ), $flags ) as $f ) {
					$out[ $f ] = self::bool( $s[ $f ] ?? false );
				}
				return $out;
			},
			'store'   => function ( $s ) use ( $flags ) {
				$old = (array) get_option( 'snn_other_settings', array() );
				$new = snn_sanitize_other_settings( array( 'revisions_limit' => $s['revisions_limit'], 'disable_comments' => $s['comments_only_logged_in'] ) + array_intersect_key( $s, array_flip( $flags ) ) );
				update_option( 'snn_other_settings', $new + $old );
				update_option( 'snn_revision_settings', array( 'enable_draft_revision' => $s['enable_draft_revision'] ? 1 : 0 ) );
				update_option( 'comment_registration', $s['comments_only_logged_in'] ? 1 : 0 );
			},
			'about'   => 'revisions_limit: versions kept for each page, 0 is all.',
		) );
	}

	private static function security() {
		if ( ! class_exists( 'SNN_Login_Admin' ) ) {
			return;
		}
		$shape = function ( $o ) {
			$s = array();
			foreach ( self::SECURITY as $k ) {
				$s[ $k ] = ! empty( $o[ $k ] ) && 'false' !== $o[ $k ];
			}
			return $s + array(
				'max_login_attempts'      => (int) ( $o['max_login_attempts'] ?? 5 ),
				'login_reset_time'        => (int) ( $o['login_reset_time'] ?? 24 ),
				'custom_login_slug'       => (string) ( $o['custom_login_slug'] ?? 'snn' ),
				'captcha_type'            => (string) ( $o['captcha_type'] ?? 'none' ),
				'turnstile_site_key'      => (string) ( $o['turnstile_site_key'] ?? '' ),
				'turnstile_theme'         => (string) ( $o['turnstile_theme'] ?? 'auto' ),
				'turnstile_size'          => (string) ( $o['turnstile_size'] ?? 'normal' ),
				'disabled_rest_endpoints' => array_values( array_filter( (array) ( $o['disabled_rest_endpoints'] ?? array() ), 'is_string' ) ),
			);
		};
		SNN_Settings::add( 'security', array(
			'label'   => __( 'Security Settings', 'snn' ),
			'page'    => 'snn-security',
			'options' => array( 'snn_security_options', 'ls_login_redirect_url' ),
			'load'    => fn() => $shape( (array) get_option( 'snn_security_options', array() ) ) + array( 'login_redirect' => (string) get_option( 'ls_login_redirect_url', '' ) ),
			'clean'   => function ( $s ) use ( $shape ) {
				$in = $shape( $s );
				$now = (array) get_option( 'snn_security_options', array() );
				// The address of now is not judged here: the cleaning of the page says what becomes of it.
				if ( $in['enable_custom_login_url'] && ( empty( $now['enable_custom_login_url'] ) || ( $now['custom_login_slug'] ?? '' ) !== $in['custom_login_slug'] ) ) {
					$why = snn_custom_login_problem( $in['custom_login_slug'] );
					if ( '' !== $why ) {
						return self::bad( 'custom_login_slug: ' . $why );
					}
				}
				foreach ( self::SECURITY as $k ) {
					if ( ! $in[ $k ] ) {
						unset( $in[ $k ] );
					}
				}
				$in['disabled_rest_endpoints'] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $in['disabled_rest_endpoints'] ), fn( $r ) => str_starts_with( $r, '/' ) ) ) );
				return $shape( SNN_Login_Admin::sanitize( $in ) ) + array( 'login_redirect' => esc_url_raw( self::scalar( $s['login_redirect'] ?? '' ) ) );
			},
			'store'   => function ( $s ) {
				$old = (array) get_option( 'snn_security_options', array() );
				update_option( 'ls_login_redirect_url', $s['login_redirect'] );
				unset( $s['login_redirect'] );
				foreach ( self::SECURITY as $k ) {
					if ( $s[ $k ] ) {
						$s[ $k ] = '1';
					} else {
						unset( $s[ $k ], $old[ $k ] );
					}
				}
				$s['turnstile_secret_key'] = '';
				update_option( 'snn_security_options', SNN_Login_Admin::sanitize( $s + $old ) );
			},
			'warn'    => function ( $now, $to ) {
				$out = array();
				$at  = fn( $s ) => $s['enable_custom_login_url'] ? '/' . $s['custom_login_slug'] . '/' : '/wp-login.php';
				if ( $at( $now ) !== $at( $to ) ) {
					/* translators: %s: address */
					$out[] = sprintf( __( 'The login moves to %s. Write the address down.', 'snn' ), home_url( $at( $to ) ) );
				}
				if ( 'turnstile' === $to['captcha_type'] && ( '' === $to['turnstile_site_key'] || ! self::has( 'snn_security_options', 'turnstile_secret_key' ) ) ) {
					$out[] = __( 'Turnstile needs both keys. Enter them on Security Settings; until then it does nothing.', 'snn' );
				}
				return $out;
			},
			'keys'    => fn() => array( 'turnstile_secret_key' => self::has( 'snn_security_options', 'turnstile_secret_key' ) ),
			'about'   => 'captcha_type: none, math or turnstile. disabled_rest_endpoints: REST routes closed for visitors.',
		) );
	}

	private static function has( $option, $key = null ) {
		$v = get_option( $option, '' );
		return ! empty( null === $key ? $v : ( is_array( $v ) ? $v[ $key ] ?? '' : '' ) );
	}

	/** An old address as SNN_Redirects::save() stores it. */
	private static function from( $from ) {
		$from = trim( sanitize_text_field( rawurldecode( (string) $from ) ) );
		if ( '~' === ( $from[0] ?? '' ) || '' === $from ) {
			return $from;
		}
		$parts = explode( '?', $from, 2 );
		return '/*' === substr( $from, -2 ) ? rtrim( SNN_Redirects::path( substr( $from, 0, -2 ) ), '/' ) . '/*' : SNN_Redirects::path( $parts[0] ) . ( '' !== ( $parts[1] ?? '' ) ? '?' . $parts[1] : '' );
	}

	private static function redirects() {
		if ( ! class_exists( 'SNN_Redirects' ) ) {
			return;
		}
		self::watch( SNN_Redirects::RULE, 'redirects', array( 'redirect_from', 'redirect_to', 'redirect_code' ) );
		SNN_Settings::add( 'redirects', array(
			'label'   => __( 'Redirects', 'snn' ),
			'page'    => 'snn-301-redirects',
			'options' => array( SNN_Redirects::OPTION, SNN_Redirects::IGNORED ),
			'load'    => function () {
				$rules = array();
				foreach ( SNN_Redirects::all() as $r ) {
					$rules[ $r['from'] ] = array( 'to' => $r['to'], 'code' => $r['code'] );
				}
				ksort( $rules, SORT_STRING );
				return SNN_Redirects::settings() + array( 'rules' => $rules, 'ignored' => SNN_Redirects::ignored() );
			},
			'clean'   => function ( $s ) {
				$out = array();
				foreach ( array( 'auto', 'count', 'mail' ) as $k ) {
					$out[ $k ] = self::bool( $s[ $k ] ?? false );
				}
				$out['rules'] = array();
				$home         = home_url( '/' );
				$now          = SNN_Settings::load( 'redirects' )['rules'];
				foreach ( (array) ( $s['rules'] ?? array() ) as $from => $r ) {
					if ( isset( $now[ $from ] ) && $now[ $from ] === $r ) {
						$out['rules'][ $from ] = $r; // Untouched: also one of an older version that would not be taken today.
						continue;
					}
					$key = self::from( $from );
					if ( '' === $key || ! is_array( $r ) || array_diff( array_keys( $r ), array( 'to', 'code' ) ) ) {
						return self::bad( 'rules.' . $from . ': {"to": "/new/", "code": 301}, with the old address as the key.' );
					}
					$code = (int) ( $r['code'] ?? 301 );
					if ( ! in_array( $code, SNN_Redirects::CODES, true ) ) {
						return self::bad( 'rules.' . $from . '.code: ' . implode( ', ', SNN_Redirects::CODES ) );
					}
					$to = 410 === $code ? '' : trim( esc_url_raw( trim( self::scalar( $r['to'] ?? '' ) ) ) );
					if ( 410 !== $code && ! preg_match( '#^(https?://|/)#i', $to ) ) {
						return self::bad( 'rules.' . $from . '.to: ' . __( 'Enter the new address: a path such as /new/, or a full address.', 'snn' ) );
					}
					$out['rules'][ $key ] = array( 'to' => 0 === strpos( $to, $home ) ? '/' . substr( $to, strlen( $home ) ) : $to, 'code' => $code );
				}
				ksort( $out['rules'], SORT_STRING );
				$out['ignored'] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_filter( (array) ( $s['ignored'] ?? array() ), 'is_string' ) ) ) ) );
				return $out;
			},
			'store'   => function ( $s ) {
				SNN_Redirects::save_settings( $s );
				if ( SNN_Redirects::ignored() !== $s['ignored'] ) {
					update_option( SNN_Redirects::IGNORED, $s['ignored'], false );
				}
				$now = array_column( SNN_Redirects::all(), null, 'from' );
				foreach ( array_diff_key( $now, $s['rules'] ) as $r ) {
					SNN_Redirects::delete( $r['id'] );
				}
				foreach ( $s['rules'] as $from => $r ) {
					$old = $now[ $from ] ?? null;
					if ( ! $old || $old['to'] !== $r['to'] || $old['code'] !== $r['code'] ) {
						$done = SNN_Redirects::save( $from, $r['to'], $r['code'], $old['id'] ?? 0 );
						if ( is_wp_error( $done ) ) {
							return self::bad( $from . ': ' . $done->get_error_message() );
						}
					}
				}
			},
			'records' => array( 'rules' => fn( $r, $from ) => $from . ' → ' . ( 410 === $r['code'] ? '410' : $r['to'] ) ),
			'about'   => 'rules: {"/old/": {"to": "/new/", "code": 301}}. Codes 301, 302, 307, or 410 for gone. "/old/*" takes everything below, "~pattern" is a regular expression. null as the value removes a rule. auto: a page that moves redirects its old address. ignored: addresses not listed as missing any more.',
		) );
	}

	/** Notices changes of posts that are settings. */
	private static function watch( $type, $area, array $keys ) {
		$mine = fn( $id ) => get_post_type( $id ) === $type;
		add_filter( 'wp_insert_post_data', function ( $data ) use ( $type, $area ) {
			$type === $data['post_type'] && SNN_Settings_History::touch( $area );
			return $data;
		}, 1 );
		add_action( 'before_delete_post', fn( $id ) => $mine( $id ) && SNN_Settings_History::touch( $area ) );
		foreach ( array( 'add', 'update', 'delete' ) as $do ) {
			add_filter( $do . '_post_metadata', function ( $check, $id, $key ) use ( $keys, $mine, $area ) {
				in_array( $key, $keys, true ) && $mine( $id ) && SNN_Settings_History::touch( $area );
				return $check;
			}, 1, 3 );
		}
	}

	private static function seo() {
		if ( ! class_exists( 'SNN_SEO_Settings' ) ) {
			return;
		}
		SNN_Settings::add( 'seo', array(
			'label'   => __( 'SEO', 'snn' ),
			'names'   => array( 'types' => __( 'Post Types', 'snn' ) ),
			'page'    => 'snn-seo-settings',
			'options' => array( SNN_SEO_Settings::OPTION ),
			'load'    => function () {
				SNN_SEO_Settings::flush();
				return SNN_SEO_Settings::all();
			},
			'clean'   => fn( $s ) => SNN_SEO_Settings::clean( $s ),
			'store'   => function ( $s ) {
				SNN_SEO_Settings::update( $s );
			},
			'warn'    => function ( $now, $to ) {
				$out  = $now['enabled'] && ! $to['enabled'] ? array( __( 'SEO is switched off: titles, descriptions and the sitemap of the theme disappear.', 'snn' ) ) : array();
				$hide = array_keys( array_filter( $to['types'], fn( $t, $k ) => isset( $t['index'] ) && ! $t['index'] && ( $now['types'][ $k ]['index'] ?? true ), ARRAY_FILTER_USE_BOTH ) );
				/* translators: %s: names of post types */
				return $hide ? array_merge( $out, array( sprintf( __( 'Search engines are told to leave these out: %s.', 'snn' ), implode( ', ', $hide ) ) ) ) : $out;
			},
			'keys'    => fn() => array( 'google' => SNN_SEO_Connect::status()['google']['on'], 'bing' => SNN_SEO_Connect::status()['bing']['on'] ),
			'local'   => array( 'image', 'business.logo', 'indexnow_key', 'verify' ),
			'about'   => 'Titles and descriptions are templates with tags such as {the_title}, {site_title}, {the_excerpt}, {term_name}. types and taxes: {name: {title, desc, index, sitemap}}. For single pages use snn/update-seo.',
		) );
	}

	private static function mail() {
		if ( ! class_exists( 'SNN_Mail_Settings' ) ) {
			return;
		}
		$open = function ( $s ) {
			unset( $s['webhook'] );
			foreach ( array( 'main', 'backup' ) as $slot ) {
				$s[ $slot ]['f'] = SNN_Mail_Settings::open_fields( $s[ $slot ] );
			}
			return $s;
		};
		SNN_Settings::add( 'mail', array(
			'label'   => __( 'SMTP Mail', 'snn' ),
			'page'    => array( 'snn-smtp-settings', 'snn-mail-logs' ),
			'options' => array( SNN_Mail_Settings::OPTION, SNN_Mail_Template::OPTION ),
			'load'    => function () use ( $open ) {
				SNN_Mail_Settings::flush();
				return $open( SNN_Mail_Settings::get() ) + array( 'template' => SNN_Mail_Template::get() );
			},
			'clean'   => function ( $s ) use ( $open ) {
				unset( $s['webhook'] );
				$next = SNN_Mail_Settings::check_loose( $s );
				if ( is_wp_error( $next ) ) {
					return $next;
				}
				$template = SNN_Mail_Template::clean( (array) ( $s['template'] ?? array() ) );
				if ( $template['enabled'] && ! str_contains( $template['body_content'], '{content}' ) ) {
					return self::bad( __( 'The template needs the tag {content}: there the text of each mail goes.', 'snn' ) );
				}
				return $open( $next ) + array( 'template' => $template );
			},
			'store'   => function ( $s ) {
				$next = SNN_Mail_Settings::check_loose( $s );
				if ( is_wp_error( $next ) ) {
					return $next;
				}
				update_option( SNN_Mail_Settings::OPTION, $next );
				SNN_Mail_Settings::flush();
				SNN_Mail_Send::forget_faults();
				return SNN_Mail_Template::save( $s['template'] );
			},
			'warn'    => function ( $now, $to ) {
				$out = array();
				foreach ( array( 'main', 'backup' ) as $slot ) {
					if ( '' !== $to[ $slot ]['provider'] && array( $now[ $slot ]['provider'], $now[ $slot ]['f'] ) !== array( $to[ $slot ]['provider'], $to[ $slot ]['f'] ) ) {
						$out[] = __( 'The mail connection becomes another one. Its password is not part of this: enter it on SMTP Mail. Until then WordPress sends without it.', 'snn' );
					}
				}
				return $out;
			},
			'keys'    => fn() => array_map( fn( $slot ) => (bool) array_filter( (array) SNN_Mail_Settings::safe()[ $slot ]['has'] ), array( 'main' => 'main', 'backup' => 'backup' ) ),
			'locked'  => array( '~^(main|backup)\.(provider|f)(\.|$)~' => 'The connection says where the password goes. A person sets it up on SMTP Mail.' ),
			'local'   => array( 'template.logo' ),
			'notes'   => array( '~^webhook~' => 'The webhook is kept like a password. A person enters it on SMTP Mail.' ),
			'about'   => 'main and backup: the connection and its sender. retry, log, keep (mails in the log), days. template: the look of plain mails, body_content needs {content}.',
		) );
	}

	private static function roles() {
		if ( ! function_exists( 'snn_get_all_page_restrictions' ) ) {
			return;
		}
		global $wpdb;
		SNN_Settings::add( 'roles', array(
			'label'   => __( 'Role Manager', 'snn' ),
			'page'    => 'snn-role-management',
			'cap'     => 'manage_snn_roles',
			'options' => array( $wpdb->get_blog_prefix() . 'user_roles', SNN_ROLE_PAGE_RESTRICTIONS_OPTION ),
			// From the option: WordPress changes the roles in its memory before it saves them.
			'load'    => function () use ( $wpdb ) {
				$only = (array) snn_get_all_page_restrictions();
				$out  = array();
				foreach ( (array) get_option( $wpdb->get_blog_prefix() . 'user_roles', array() ) as $slug => $r ) {
					if ( 'administrator' !== $slug ) {
						$caps = array_map( 'strval', array_keys( array_filter( $r['capabilities'] ) ) );
						sort( $caps );
						$out[ $slug ] = array( 'name' => $r['name'], 'caps' => $caps, 'only_pages' => array_values( array_map( 'intval', (array) ( $only[ $slug ] ?? array() ) ) ) );
					}
				}
				ksort( $out );
				return array( 'roles' => $out );
			},
			'clean'   => function ( $s ) {
				$out = array();
				$now = SNN_Settings::load( 'roles' )['roles'];
				foreach ( (array) ( $s['roles'] ?? array() ) as $slug => $r ) {
					if ( isset( $now[ $slug ] ) && $now[ $slug ] === $r ) {
						$out[ $slug ] = $r; // Untouched: plugins spell roles and rights in their own way.
						continue;
					}
					if ( 'administrator' === $slug ) {
						return self::bad( __( 'The Administrator role cannot be modified here.', 'snn' ) );
					}
					if ( ! preg_match( '/^[a-z0-9_-]+$/', (string) $slug ) || ! is_array( $r ) || array_diff( array_keys( $r ), array( 'name', 'caps', 'only_pages' ) ) ) {
						return self::bad( 'roles.' . $slug . ': {"name": "Shop helper", "caps": ["read", "edit_posts"], "only_pages": []}, with a key of small letters, numbers and _.' );
					}
					$old  = wp_roles()->roles[ $slug ] ?? null;
					$name = $old ? $old['name'] : sanitize_text_field( self::scalar( $r['name'] ?? '' ) );
					if ( '' === $name ) {
						return self::bad( 'roles.' . $slug . ': ' . __( 'Role ID and Display Name are required.', 'snn' ) );
					}
					$has  = $now[ $slug ]['caps'] ?? array();
					$caps = array_filter( array_map( fn( $c ) => in_array( $c, $has, true ) ? $c : sanitize_key( $c ), array_filter( (array) ( $r['caps'] ?? array() ), 'is_string' ) ) );
					// As on the page: everybody but a WordPress role without it can read.
					if ( ! snn_is_core_role( $slug ) || ! empty( $old['capabilities']['read'] ) ) {
						$caps[] = 'read';
					}
					$caps = array_values( array_unique( $caps ) );
					sort( $caps );
					$out[ $slug ] = array( 'name' => $name, 'caps' => $caps, 'only_pages' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $r['only_pages'] ?? array() ) ) ) ) ) );
				}
				foreach ( array( 'editor', 'author', 'contributor', 'subscriber' ) as $core ) {
					if ( isset( wp_roles()->roles[ $core ] ) && ! isset( $out[ $core ] ) ) {
						return self::bad( $core . ': ' . __( 'Core WordPress roles cannot be deleted.', 'snn' ) );
					}
				}
				ksort( $out );
				return array( 'roles' => $out );
			},
			'store'   => function ( $s ) {
				$may = self::editable();
				foreach ( wp_roles()->roles as $slug => $r ) {
					if ( 'administrator' !== $slug && ! isset( $s['roles'][ $slug ] ) ) {
						if ( ! isset( $may[ $slug ] ) ) {
							return self::bad( $slug . ': ' . __( 'You do not have permission to delete this specific role.', 'snn' ) );
						}
						remove_role( $slug );
						snn_delete_role_page_restrictions( $slug );
					}
				}
				foreach ( $s['roles'] as $slug => $r ) {
					$role = get_role( $slug );
					if ( ! $role ) {
						add_role( $slug, $r['name'], array_fill_keys( $r['caps'], true ) );
					} else {
						$has = array_map( 'strval', array_keys( array_filter( $role->capabilities ) ) );
						if ( ( array_diff( $r['caps'], $has ) || array_diff( $has, $r['caps'] ) ) && ! isset( $may[ $slug ] ) ) {
							return self::bad( $slug . ': ' . __( 'You do not have permission to edit this specific role.', 'snn' ) );
						}
						array_map( fn( $c ) => $role->add_cap( $c, true ), array_diff( $r['caps'], $has ) );
						array_map( fn( $c ) => $role->remove_cap( $c ), array_diff( $has, $r['caps'] ) );
					}
					if ( array_values( (array) ( snn_get_all_page_restrictions()[ $slug ] ?? array() ) ) !== $r['only_pages'] ) {
						snn_update_role_page_restrictions( $slug, $r['only_pages'] );
					}
				}
			},
			'warn'    => function ( $now, $to ) {
				$out   = array();
				$users = count_users()['avail_roles'];
				foreach ( array_diff_key( $now['roles'], $to['roles'] ) as $slug => $r ) {
					if ( ! empty( $users[ $slug ] ) ) {
						/* translators: 1: name of a role, 2: number of people */
						$out[] = sprintf( _n( 'The role %1$s disappears. %2$d person has it and loses every right.', 'The role %1$s disappears. %2$d people have it and lose every right.', $users[ $slug ], 'snn' ), $r['name'], $users[ $slug ] );
					}
				}
				foreach ( $to['roles'] as $slug => $r ) {
					$new = array_intersect( array_diff( $r['caps'], $now['roles'][ $slug ]['caps'] ?? array() ), self::STRONG );
					if ( $new ) {
						/* translators: 1: name of a role, 2: names of rights */
						$out[] = sprintf( __( '%1$s gets strong rights: %2$s.', 'snn' ), $r['name'], implode( ', ', $new ) );
					}
					$gone = array_diff( $now['roles'][ $slug ]['caps'] ?? array(), $r['caps'] );
					if ( $gone ) {
						/* translators: 1: name of a role, 2: names of rights */
						$out[] = sprintf( __( '%1$s loses rights: %2$s.', 'snn' ), $r['name'], implode( ', ', array_slice( $gone, 0, 12 ) ) . ( count( $gone ) > 12 ? ' …' : '' ) );
					}
				}
				return $out;
			},
			'records' => array( 'roles' => fn( $r ) => $r['name'] ),
			// Page numbers of another website mean other pages. Without them a limited role would be free: it is left out.
			'import'  => function ( $s, $now ) {
				foreach ( (array) ( $s['roles'] ?? array() ) as $slug => $r ) {
					$pages = $now['roles'][ $slug ]['only_pages'] ?? array();
					if ( ! empty( $r['only_pages'] ) && ! $pages ) {
						unset( $s['roles'][ $slug ] );
					} else {
						$s['roles'][ $slug ]['only_pages'] = $pages;
					}
				}
				return $s;
			},
			'about'   => 'roles: {slug: {name, caps, only_pages}}. caps is the whole list. only_pages: post IDs the role may edit, empty is all. null removes a role. The administrator is not in it.',
		) );
	}

	private static function cookies() {
		if ( ! class_exists( 'SNN_Cookie_Settings' ) ) {
			return;
		}
		$open = fn( $s ) => array_diff_key( $s, array( 'v' => 1, 'rev' => 1 ) );
		SNN_Settings::add( 'cookies', array(
			'label'   => __( 'Cookie Settings', 'snn' ),
			'page'    => 'snn-cookie-settings',
			'options' => array( SNN_OPTIONS ),
			'load'    => fn() => $open( array_intersect_key( SNN_Cookie_Settings::raw(), SNN_Cookie_Settings::defaults() ) ),
			'clean'   => fn( $s ) => $open( SNN_Cookie_Settings::clean( $s, SNN_Cookie_Settings::raw() ) ),
			'store'   => function ( $s ) {
				SNN_Cookie_Settings::save( $s );
			},
			'warn'    => function ( $now, $to ) {
				$out  = $now['on'] && ! $to['on'] ? array( __( 'The cookie banner is switched off: visitors are no longer asked.', 'snn' ) ) : array();
				$code = fn( $s ) => array_filter( array_column( $s['services'], 'code' ) );
				if ( array_diff( $code( $to ), $code( $now ) ) ) {
					$out[] = __( 'This brings code of its own that runs for visitors after they agree.', 'snn' );
				}
				return $out;
			},
			'local'   => array( 'imprint', 'privacy' ),
			// The same service: the file wins, under the number it has here, so visitors are only asked again when they have to be.
			'import'  => fn( $s, $now ) => isset( $s['services'] ) ? array( 'services' => self::together( $now['services'], $s['services'], fn( $r ) => ! empty( $r['ready'] ) ? 'ready ' . self::scalar( $r['ready'] ) : 'own ' . self::scalar( $r['name'] ?? '' ), 'id' ) ) + $s : $s,
			'loose'   => '~^services\.\d+\.(id|name|text|provider|country|storage|policy|code)$~',
			'about'   => 'on, texts (empty: the standard text), services (the whole list: {ready: name of a ready service, ref: {its account}} or {name, kind, urls, code, text, provider, country, storage, policy}; send the id of an existing one), look, yes and no (months a choice is kept). kind: ' . implode( ', ', array_keys( SNN_Cookie_Settings::kinds() ) ) . '. ready: ' . implode( ', ', array_keys( SNN_Cookie_Services::all() ) ) . '.',
		) );
	}

	/* ---------- code snippets ---------- */

	private static function runs( array $r ) {
		return snn_snippet_type_runs_php( $r['type'] );
	}

	private static function snippets() {
		if ( ! function_exists( 'snn_snippets_get_modern_posts' ) ) {
			return;
		}
		self::watch( 'snn_code_snippet', 'snippets', array( SNN_SNIPPET_META_TYPE, SNN_SNIPPET_META_LOCATION, SNN_SNIPPET_META_PRIORITY, SNN_SNIPPET_META_CONDITIONS ) );
		SNN_Settings::add( 'snippets', array(
			'label'   => __( 'Code Snippets', 'snn' ),
			'page'    => 'snn-custom-codes-snippets',
			'options' => array( SNN_SNIPPET_ENABLED_OPTION, 'snn_codes_snippets_enabled' ),
			'load'    => function () {
				$out = array();
				foreach ( snn_snippets_get_modern_posts() as $p ) {
					$key         = snn_snippet_modern_key( $p->ID );
					$out[ $key ] = array( 'title' => $p->post_title ) + snn_snippet_get_settings( $p->ID ) + array( 'on' => snn_snippet_is_enabled( $key ), 'code' => (string) $p->post_content );
				}
				foreach ( snn_snippet_slugs() as $slug ) {
					$code = snn_get_code_snippet_content( $slug );
					if ( '' !== trim( $code ) ) {
						$out[ $slug ] = array( 'title' => $slug, 'type' => 'html_php', 'on' => snn_snippet_is_enabled( $slug ), 'code' => $code );
					}
				}
				return array( 'on' => (bool) get_option( 'snn_codes_snippets_enabled', 0 ), 'snippets' => $out );
			},
			'clean'   => function ( $s ) {
				$now = SNN_Settings::load( 'snippets' );
				$out = array( 'on' => $now['on'] && self::bool( $s['on'] ?? false ), 'snippets' => array() );
				foreach ( (array) ( $s['snippets'] ?? array() ) as $key => $r ) {
					$key  = (string) $key;
					$old  = $now['snippets'][ $key ] ?? null;
					$lone = snn_snippet_is_legacy( $key );
					if ( ! is_array( $r ) || ! ( $lone || preg_match( '/^(snn-code-\d+|new-[a-z0-9-]+)$/', $key ) ) ) {
						return self::bad( 'snippets.' . $key . ': the key is the one from snn/get-settings, or new-something for a new snippet.' );
					}
					if ( $lone ) {
						$row = array( 'title' => $key, 'type' => 'html_php' );
					} else {
						$row = array( 'title' => sanitize_text_field( self::scalar( $r['title'] ?? '' ) ) ) + snn_snippet_normalize_settings( $r );
					}
					$row += array( 'on' => self::bool( $r['on'] ?? false ), 'code' => str_replace( "\r\n", "\n", self::scalar( $r['code'] ?? '' ) ) );
					if ( 'php' === $row['type'] ) {
						$row['code'] = snn_snippet_strip_open_tag( $row['code'] );
					}
					$same = fn( $x ) => array_diff_key( (array) $x, array( 'title' => 1, 'on' => 1 ) );
					// PHP can take a website down: what is new or different waits for a person, who tests it on the page.
					if ( $row['on'] && self::runs( $row ) && ! ( $old && $old['on'] && $same( $old ) == $same( $row ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons
						$row['on'] = false;
					}
					$out['snippets'][ $key ] = $row;
				}
				return $out;
			},
			'store'   => function ( $s ) {
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return self::bad( __( 'Your account may not save code.', 'snn' ) );
				}
				if ( ! $s['on'] && get_option( 'snn_codes_snippets_enabled', 0 ) ) {
					update_option( 'snn_codes_snippets_enabled', 0 );
				}
				$now = SNN_Settings::load( 'snippets' )['snippets'];
				foreach ( array_diff_key( $now, $s['snippets'] ) as $key => $r ) {
					if ( snn_snippet_is_legacy( $key ) ) {
						snn_snippet_set_enabled( $key, false );
						snn_snippet_publish( array( 'slug' => $key, 'title' => snn_snippet_title( $key ) ), snn_get_code_snippet_id( $key ), '', false );
					} else {
						snn_snippets_delete( snn_snippet_modern_id( $key ) );
					}
				}
				foreach ( $s['snippets'] as $key => $r ) {
					if ( isset( $now[ $key ] ) && $now[ $key ] == $r ) { // phpcs:ignore Universal.Operators.StrictComparisons
						continue;
					}
					$lone = snn_snippet_is_legacy( $key );
					$def  = array( 'slug' => $key, 'title' => $lone ? snn_snippet_title( $key ) : $r['title'] );
					if ( $lone ) {
						$id = snn_snippet_ensure_post( $def );
					} else {
						$id = isset( $now[ $key ] ) ? snn_snippet_modern_id( $key ) : 0;
						if ( ! $id ) {
							// A deleted one comes back under its number, when that is still free.
							$id  = wp_insert_post( array( 'post_type' => 'snn_code_snippet', 'post_status' => 'private', 'post_title' => wp_slash( $r['title'] ), 'post_content' => '', 'import_id' => snn_snippet_modern_id( $key ) ), true );
							$def = array( 'slug' => is_wp_error( $id ) ? '' : snn_snippet_modern_key( $id ) ) + $def;
						}
					}
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					// Off before the code changes: nothing untested ever runs.
					if ( ! $r['on'] ) {
						snn_snippets_switch_off( $def['slug'] );
					}
					$done = snn_snippet_publish( $def, $id, $r['code'], $r['on'], $lone ? null : array_intersect_key( $r, array( 'type' => 1, 'location' => 1, 'priority' => 1, 'conditions' => 1 ) ) );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
				}
			},
			'warn'    => function ( $now, $to, $want ) {
				$out = array();
				foreach ( $to['snippets'] as $key => $r ) {
					$was = $now['snippets'][ $key ] ?? null;
					if ( ! $r['on'] && self::runs( $r ) && self::bool( $want['snippets'][ $key ]['on'] ?? false ) ) {
						/* translators: %s: title of a snippet */
						$out[] = sprintf( __( '“%s” holds PHP and is switched off. Switch it on under Code Snippets: there it is tested first.', 'snn' ), $r['title'] );
					} elseif ( $r['on'] && ( ! $was || ! $was['on'] || $was['code'] !== $r['code'] ) ) {
						/* translators: %s: title of a snippet */
						$out[] = sprintf( __( 'The code of “%s” runs on the website at once.', 'snn' ), $r['title'] );
					}
				}
				if ( ! $now['on'] && self::bool( $want['on'] ?? false ) ) {
					$out[] = __( 'Code Snippets stay switched off as a whole. Switch them on there.', 'snn' );
				}
				return $out;
			},
			'notes'   => array( '~^(on|snippets\.[^.]+\.on)$~' => 'PHP, and all snippets as a whole, are switched on by a person under Code Snippets, where the code is tested first. Save it with on: false.' ),
			'loose'   => '~^snippets\.[^.]+\.code$~', // Only the open tag of PHP is taken off.
			'records' => array( 'snippets' => fn( $r ) => '' !== $r['title'] ? $r['title'] : $r['type'] ),
			// The number of a snippet is another one on another website: its title says which one it is.
			'import'  => function ( $s, $now ) {
				$out    = array();
				$titles = array();
				foreach ( $now['snippets'] as $key => $r ) {
					$titles[ $r['title'] ][] = $key;
				}
				$n = 0;
				foreach ( (array) ( $s['snippets'] ?? array() ) as $key => $r ) {
					// Several of the same name are taken one after another.
					$title      = self::scalar( $r['title'] ?? '' );
					$mine       = empty( $titles[ $title ] ) ? '' : array_shift( $titles[ $title ] );
					$out[ '' !== $mine ? $mine : ( snn_snippet_is_legacy( $key ) ? $key : 'new-' . ++$n ) ] = $r;
				}
				return array( 'snippets' => $out );
			},
			'about'   => 'snippets: {key: {title, type: php, html_php, html, css or js, location: ' . implode( ', ', array_keys( snn_snippet_location_map() ) ) . ', priority, conditions, on, code}}. A new one gets a key like new-1. null removes one.',
		) );
	}

	/* ---------- pages with one option ---------- */

	private static function simple() {
		if ( function_exists( 'snn_sanitize_accessibility_settings' ) ) {
			SNN_Settings::add( 'accessibility', array(
				'label'   => __( 'Accessibility Settings', 'snn' ),
				'page'    => 'snn-accessibility-settings',
				'options' => array( 'snn_accessibility_settings' ),
				'load'    => fn() => snn_sanitize_accessibility_settings( (array) get_option( 'snn_accessibility_settings', array() ) ),
				'clean'   => fn( $s ) => snn_sanitize_accessibility_settings( $s ),
				'store'   => function ( $s ) {
					update_option( 'snn_accessibility_settings', $s );
				},
				'about'   => 'enqueue_accessibility switches the widget on. btn_alignment: left or right.',
			) );
		}
		if ( function_exists( 'snn_sanitize_interactions_settings' ) ) {
			$pick = array( 'lenis_orientation' => 'vertical|horizontal', 'lenis_gestureOrientation' => 'vertical|horizontal|both', 'page_transition_update_mode' => 'smart|full', 'page_transition_type' => 'wipe-down|wipe-down-soft|wipe-up|wipe-left|wipe-right|perspective-flip|mosaic-squares|halftone-dots|vertical-shutters|horizontal-shutters|diamond-grid|iris-circle|diagonal-slashes|fade|ink-spread|camera-aperture|broken-glass|pixel-dither|radial-wipe|hexagon-grid|zoom-scale|zoom-in-scale|slide-push|slide-over|random-mosaic-peel' );
			SNN_Settings::add( 'interactions', array(
				'label'   => __( 'Interactions', 'snn' ),
				'page'    => 'snn-interactions',
				'options' => array( 'snn_interactions_settings' ),
				'load'    => fn() => snn_sanitize_interactions_settings( (array) snn_get_interactions_settings() ),
				'clean'   => function ( $s ) use ( $pick ) {
					$out = snn_sanitize_interactions_settings( $s );
					$now = SNN_Settings::load( 'interactions' );
					foreach ( $pick as $k => $of ) {
						if ( $out[ $k ] !== $now[ $k ] && ! in_array( $out[ $k ], explode( '|', $of ), true ) ) {
							return self::bad( $k . ': ' . str_replace( '|', ', ', $of ) );
						}
					}
					return $out;
				},
				'store'   => function ( $s ) {
					update_option( 'snn_interactions_settings', $s );
				},
				'about'   => 'enqueue_gsap (animations), enable_lenis (smooth scroll) and its lenis_ values, enable_page_transitions. page_transition_type: ' . str_replace( '|', ', ', $pick['page_transition_type'] ) . '.',
			) );
		}
		if ( function_exists( 'snn_sanitize_media_settings' ) ) {
			SNN_Settings::add( 'media', array(
				'label'   => __( 'Media Settings', 'snn' ),
				'page'    => 'snn-media-settings',
				'options' => array( 'snn_media_settings' ),
				'load'    => fn() => snn_sanitize_media_settings( (array) get_option( 'snn_media_settings', array() ) ),
				'clean'   => fn( $s ) => snn_sanitize_media_settings( array( 'extra_formats' => array_filter( (array) ( $s['extra_formats'] ?? array() ), 'is_string' ) ) + $s ),
				'store'   => function ( $s ) {
					update_option( 'snn_media_settings', $s );
				},
				'warn'    => function ( $now, $to ) {
					$own = fn( $s ) => array_filter( explode( "\n", $s['custom_formats'] ) );
					$new = array_merge( array_intersect( array_diff( $to['extra_formats'], $now['extra_formats'] ), array( 'html', 'js' ) ), array_diff( $own( $to ), $own( $now ) ) );
					/* translators: %s: file formats */
					return $new ? array( sprintf( __( 'Administrators may then upload files that can be harmful: %s.', 'snn' ), implode( ', ', $new ) ) ) : array();
				},
				'about'   => 'extra_formats: a list of ' . implode( ', ', array_keys( snn_media_extra_format_choices() ) ) . '. custom_formats: one ext|mime a line.',
			) );
		}
		if ( function_exists( 'snn_disable_selected_blocks' ) ) {
			SNN_Settings::add( 'block-editor', array(
				'label'   => __( 'Block Editor Settings', 'snn' ),
				'page'    => 'snn-block-editor-settings',
				'options' => array( 'snn_block_editor_settings' ),
				'load'    => function () {
					$o   = (array) get_option( 'snn_block_editor_settings', array() );
					$out = array();
					foreach ( self::EDITOR as $k ) {
						$out[ $k ] = ! empty( $o[ $k ] );
					}
					return $out + array( 'disabled_blocks' => array_values( array_filter( array_keys( array_filter( $o ) ), fn( $k ) => str_contains( (string) $k, '/' ) ) ) );
				},
				'clean'   => function ( $s ) {
					$out = array();
					foreach ( self::EDITOR as $k ) {
						$out[ $k ] = self::bool( $s[ $k ] ?? false );
					}
					$list = array_values( array_unique( array_filter( (array) ( $s['disabled_blocks'] ?? array() ), fn( $b ) => is_string( $b ) && preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $b ) ) ) );
					return $out + array( 'disabled_blocks' => $list );
				},
				'store'   => function ( $s ) {
					$o = array_fill_keys( $s['disabled_blocks'], '1' );
					foreach ( self::EDITOR as $k ) {
						if ( $s[ $k ] ) {
							$o[ $k ] = '1';
						}
					}
					update_option( 'snn_block_editor_settings', $o );
				},
				'about'   => 'disabled_blocks: names such as core/verse.',
			) );
		}
		if ( class_exists( 'SNN_TR_Languages' ) ) {
			SNN_Settings::add( 'translation', array(
				'label'   => __( 'Translation', 'snn' ),
				'page'    => defined( 'SNN_TR_Admin::PAGE' ) ? SNN_TR_Admin::PAGE : 'snn-translation',
				'options' => array( SNN_TR_Languages::OPTION ),
				'load'    => fn() => SNN_TR_Languages::settings(),
				'clean'   => fn( $s ) => SNN_TR_Languages::sanitize( array( 'languages' => array_filter( (array) ( $s['languages'] ?? array() ), 'is_string' ) ) + $s ),
				'store'   => function ( $s ) {
					update_option( SNN_TR_Languages::OPTION, $s );
				},
				'warn'    => function ( $now, $to ) {
					$gone = $now['enabled'] ? ( $to['enabled'] ? array_diff( $now['languages'], $to['languages'] ) : $now['languages'] ) : array();
					$out  = $gone ? array( /* translators: %s: languages */ sprintf( __( 'Visitors can no longer reach these languages: %s. The translations stay.', 'snn' ), implode( ', ', $gone ) ) ) : array();
					if ( $now['default'] !== $to['default'] ) {
						$out[] = __( 'The language the website is written in changes. Existing translations then belong to another source.', 'snn' );
					}
					return $out;
				},
				'about'   => 'default: the language the website is written in. languages: codes of ' . implode( ', ', array_keys( SNN_TR_Languages::catalog() ) ) . '. look of the switcher: codes, names or menu. address: formal, informal or empty.',
			) );
		}
		if ( class_exists( 'SNN_Static_Deploy_Options' ) ) {
			$open = fn( $s ) => array_diff_key( $s, array( 'basic_auth_pass' => 1 ) );
			SNN_Settings::add( 'static-deploy', array(
				'label'   => __( 'Static Deploy', 'snn' ),
				'page'    => 'snn-static-deploy',
				'options' => array( SNN_Static_Deploy_Options::OPTION ),
				'load'    => fn() => $open( SNN_Static_Deploy_Options::get_all() ),
				'clean'   => fn( $s ) => $open( SNN_Static_Deploy_Options::sanitize( $s, SNN_Static_Deploy_Options::get_all() ) ),
				'store'   => function ( $s ) {
					$now                  = SNN_Static_Deploy_Options::get_all();
					$same                 = $now['origin_url'] === $s['origin_url'] && $now['basic_auth_user'] === $s['basic_auth_user'];
					$s['basic_auth_pass'] = $same ? $now['basic_auth_pass'] : '';
					update_option( SNN_Static_Deploy_Options::OPTION, $s, false );
				},
				'warn'    => fn( $now, $to ) => '' !== SNN_Static_Deploy_Options::get( 'basic_auth_pass' ) && ( $now['origin_url'] !== $to['origin_url'] || $now['basic_auth_user'] !== $to['basic_auth_user'] ) ? array( __( 'The address or its user changes: enter the password again on Static Deploy.', 'snn' ) ) : array(),
				'keys'    => fn() => array( 'basic_auth_pass' => '' !== SNN_Static_Deploy_Options::get( 'basic_auth_pass' ) ),
				'locked'  => array( '~^(origin_url|basic_auth_user)$~' => 'This says where a password goes. A person sets it on Static Deploy.', '~^(local_dir|clear_local_dir|additional_files)$~' => 'This reaches into the folders of the server. A person sets it on Static Deploy.' ),
				'local'   => array( 'origin_url', 'local_dir', 'clear_local_dir', 'additional_files', 'custom_404_page', 'basic_auth_user' ),
				'about'   => 'destination_type: relative, absolute or offline. delivery_method: zip or local. Text lists have one entry a line. The export itself is started on the page.',
			) );
		}
		if ( function_exists( 'snn_register_integrations_settings' ) ) {
			SNN_Settings::add( 'integrations', array(
				'label'   => __( 'Integrations', 'snn' ),
				'page'    => 'snn-integrations',
				'history' => false,
				'load'    => fn() => array(),
				'clean'   => fn( $s ) => array(),
				'store'   => fn( $s ) => true,
				'keys'    => fn() => array( 'pixabay' => self::has( 'snn_pixabay_api_key' ), 'unsplash' => self::has( 'snn_unsplash_api_key' ) ),
				'about'   => 'Only keys. A person enters them on Integrations.',
			) );
		}
		SNN_Settings::add( 'features', array(
			'label'   => __( 'Features', 'snn' ),
			'page'    => 'snn-settings',
			'options' => array( 'snn_disabled_features' ),
			'load'    => fn() => array( 'off' => array_values( (array) get_option( 'snn_disabled_features', array() ) ) ),
			'clean'   => fn( $s ) => array( 'off' => snn_sanitize_disabled_features( (array) ( $s['off'] ?? array() ) ) ),
			'store'   => function ( $s ) {
				update_option( 'snn_disabled_features', $s['off'] );
			},
			'warn'    => function ( $now, $to ) {
				$names = fn( $list ) => implode( ', ', array_map( fn( $f ) => snn_get_features()[ $f ]['label'] ?? $f, $list ) );
				$off   = array_diff( $to['off'], $now['off'] );
				/* translators: %s: names of features */
				return $off ? array( sprintf( __( 'These features stop working: %s. Their settings stay.', 'snn' ), $names( $off ) ) ) : array();
			},
			'locked'  => array( '~^off~' => 'Features are switched on and off by a person on the start page of SNN Settings.' ),
			'about'   => 'off: the features that are switched off.',
		) );
	}

	private static function ai() {
		if ( function_exists( 'snn_register_ai_settings' ) ) {
			SNN_Settings::add( 'ai', array(
				'label'   => __( 'AI Settings', 'snn' ),
				'page'    => 'snn-ai-settings',
				'options' => array_merge( array( 'snn_ai_enabled', 'snn_ai_action_presets' ), array_column( self::AI, 0 ) ),
				'load'    => function () {
					$out = array( 'enabled' => 'yes' === get_option( 'snn_ai_enabled', 'no' ) );
					foreach ( self::AI as $k => list( $option, $standard ) ) {
						$out[ $k ] = self::scalar( get_option( $option, $standard ) );
					}
					return $out + array( 'presets' => array_values( array_filter( (array) get_option( 'snn_ai_action_presets', array() ), 'is_array' ) ) );
				},
				'clean'   => function ( $s ) {
					$now = SNN_Settings::load( 'ai' );
					$out = array( 'enabled' => self::bool( $s['enabled'] ?? false ) );
					foreach ( self::AI as $k => list( , $standard, $of ) ) {
						$v = trim( self::scalar( $s[ $k ] ?? $standard ) );
						$v = '' === $v && null !== $of ? $standard : $v;
						if ( $v === $now[ $k ] ) {
							$out[ $k ] = $v; // Older values stay, also when they would not be taken today.
							continue;
						}
						if ( is_array( $of ) && ( ! is_numeric( $v ) || $v < $of[0] || $v > $of[1] ) ) {
							return self::bad( $k . ': ' . $of[0] . ' – ' . $of[1] );
						}
						if ( is_string( $of ) && ! in_array( $v, explode( '|', $of ), true ) ) {
							return self::bad( $k . ': ' . str_replace( '|', ', ', $of ) );
						}
						$out[ $k ] = 'system_prompt' === $k ? sanitize_textarea_field( $v ) : ( 'custom_endpoint' === $k ? esc_url_raw( $v, array( 'https', 'http' ) ) : sanitize_text_field( $v ) );
					}
					$out['presets'] = array();
					foreach ( (array) ( $s['presets'] ?? array() ) as $p ) {
						if ( is_array( $p ) && '' !== trim( self::scalar( $p['name'] ?? '' ) ) ) {
							$out['presets'][] = array( 'name' => sanitize_text_field( $p['name'] ), 'prompt' => sanitize_textarea_field( self::scalar( $p['prompt'] ?? '' ) ) );
						}
					}
					return $out;
				},
				'store'   => function ( $s ) {
					// The key of one address never goes to another.
					if ( (string) get_option( 'snn_custom_api_endpoint', '' ) !== $s['custom_endpoint'] && self::has( 'snn_custom_api_key' ) ) {
						update_option( 'snn_custom_api_key', '' );
					}
					update_option( 'snn_ai_enabled', $s['enabled'] ? 'yes' : 'no' );
					foreach ( self::AI as $k => list( $option ) ) {
						update_option( $option, $s[ $k ] );
					}
					update_option( 'snn_ai_action_presets', $s['presets'] );
				},
				'warn'    => fn( $now, $to ) => $now['custom_endpoint'] !== $to['custom_endpoint'] && self::has( 'snn_custom_api_key' ) ? array( __( 'The address of the AI changes: its key is removed. Enter the one that belongs to it on AI Settings.', 'snn' ) ) : array(),
				'keys'    => fn() => array( 'openrouter' => self::has( 'snn_openrouter_api_key' ), 'custom' => self::has( 'snn_custom_api_key' ) ),
				'locked'  => array( '~^custom_endpoint$~' => 'The address says where the key goes. A person sets it on AI Settings.' ),
				'import'  => fn( $s, $now ) => isset( $s['presets'] ) ? array( 'presets' => self::together( $now['presets'], $s['presets'], fn( $p ) => (string) ( $p['name'] ?? '' ) ) ) + $s : $s,
				'about'   => 'provider: openrouter or custom. presets: the whole list of {name, prompt}.',
			) );
		}
		if ( class_exists( 'SNN_Chat_Overlay' ) || function_exists( 'snn_mcp_ability_groups' ) ) {
			$numbers = array( 'token_count' => array( 20000, 100, 1000000 ), 'max_retries' => array( 3, 0, 20 ), 'max_history' => array( 20, 1, 500 ), 'chat_width' => array( 400, 200, 1200 ) );
			SNN_Settings::add( 'ai-agent', array(
				'label'   => __( 'AI Agent and Chat', 'snn' ),
				'page'    => 'snn-ai-agent-settings',
				'options' => array( 'snn_ai_agent_enabled', 'snn_ai_agent_debug_mode', 'snn_ai_agent_system_prompt', 'snn_ai_agent_disabled_abilities', 'snn_ai_agent_token_count', 'snn_ai_agent_max_retries', 'snn_ai_agent_max_history', 'snn_ai_agent_chat_width' ),
				'load'    => function () use ( $numbers ) {
					$out = array( 'enabled' => (bool) get_option( 'snn_ai_agent_enabled', false ), 'debug_mode' => (bool) get_option( 'snn_ai_agent_debug_mode', false ), 'system_prompt' => self::scalar( get_option( 'snn_ai_agent_system_prompt', '' ) ) );
					foreach ( $numbers as $k => list( $standard ) ) {
						$out[ $k ] = absint( get_option( 'snn_ai_agent_' . $k, $standard ) );
					}
					return $out + array( 'disabled_abilities' => array_values( array_filter( (array) get_option( 'snn_ai_agent_disabled_abilities', array() ), 'is_string' ) ) );
				},
				'clean'   => function ( $s ) use ( $numbers ) {
					$out = array( 'enabled' => self::bool( $s['enabled'] ?? false ), 'debug_mode' => self::bool( $s['debug_mode'] ?? false ), 'system_prompt' => sanitize_textarea_field( self::scalar( $s['system_prompt'] ?? '' ) ) );
					foreach ( $numbers as $k => list( $standard, $min, $max ) ) {
						$out[ $k ] = min( $max, max( $min, (int) self::scalar( $s[ $k ] ?? $standard ) ) );
					}
					return $out + array( 'disabled_abilities' => array_values( array_unique( array_map( 'sanitize_text_field', array_filter( (array) ( $s['disabled_abilities'] ?? array() ), 'is_string' ) ) ) ) );
				},
				'store'   => function ( $s ) {
					foreach ( $s as $k => $v ) {
						// An empty instruction means the standard one.
						if ( 'system_prompt' === $k && '' === $v ) {
							delete_option( 'snn_ai_agent_system_prompt' );
						} else {
							update_option( 'snn_ai_agent_' . $k, is_bool( $v ) ? ( $v ? 1 : 0 ) : $v );
						}
					}
				},
				'about'   => 'The chat in the editor and in wp-admin. disabled_abilities: the whole list of tools it may not use. The switches for assistants like you (MCP) are not here.',
			) );
		}
	}

	private static function logs() {
		if ( class_exists( 'SNN_Activity' ) && snn_feature_enabled( 'snn-activity-log' ) ) { // Search Logs loads the class too.
			$types = array_merge( ...array_values( array_map( 'array_keys', snn_get_logging_options() ) ) );
			SNN_Settings::add( 'activity-logs', array(
				'label'   => __( 'Activity Logs', 'snn' ),
				'names'   => array( 'types' => __( 'What is written down', 'snn' ), 'days' => __( 'Days', 'snn' ), 'most' => __( 'Entries', 'snn' ) ),
				'page'    => SNN_Activity::PAGE,
				'options' => array_merge( array( 'snn_activity_log_enable', 'snn_activity_log_days', 'snn_activity_log_limit' ), array_map( fn( $t ) => 'snn_log_' . $t, $types ) ),
				'load'    => fn() => array( 'on' => (bool) get_option( 'snn_activity_log_enable', 1 ), 'days' => (int) SNN_Activity::days(), 'most' => (int) SNN_Activity::most(), 'types' => array_values( array_filter( $types, 'snn_is_log_type_enabled' ) ) ),
				'clean'   => fn( $s ) => array( 'on' => self::bool( $s['on'] ?? false ), 'days' => min( 3650, max( 1, (int) self::scalar( $s['days'] ?? 1 ) ) ), 'most' => min( 100000, max( 10, (int) self::scalar( $s['most'] ?? 10 ) ) ), 'types' => array_values( array_intersect( $types, (array) ( $s['types'] ?? array() ) ) ) ),
				'store'   => function ( $s ) use ( $types ) {
					update_option( 'snn_activity_log_enable', $s['on'] ? 1 : 0 );
					update_option( 'snn_activity_log_days', $s['days'] );
					update_option( 'snn_activity_log_limit', $s['most'] );
					foreach ( $types as $t ) {
						if ( snn_is_log_type_enabled( $t ) !== in_array( $t, $s['types'], true ) ) {
							update_option( 'snn_log_' . $t, in_array( $t, $s['types'], true ) ? 1 : 0 );
						}
					}
					SNN_Activity::ready();
					SNN_Activity::trim();
				},
				'warn'    => function ( $now, $to ) {
					$out = $now['on'] && ! $to['on'] ? array( __( 'Nothing is written to the activity log any more.', 'snn' ) ) : array();
					return $to['days'] < $now['days'] || $to['most'] < $now['most'] ? array_merge( $out, array( __( 'Older entries of the activity log are deleted for good.', 'snn' ) ) ) : $out;
				},
				'about'   => 'days and most: how long and how many entries stay. types: the whole list of ' . implode( ', ', $types ) . '.',
			) );
		}
		if ( class_exists( 'SNN_Searches' ) && snn_feature_enabled( 'snn-search-logs' ) ) {
			SNN_Settings::add( 'search-logs', array(
				'label'   => __( 'Search Logs', 'snn' ),
				'page'    => SNN_Searches::PAGE,
				'options' => array( 'snn_search_logging_enabled', SNN_Searches::LEADS ),
				'load'    => fn() => array( 'on' => SNN_Searches::on(), 'leads' => (array) get_option( SNN_Searches::LEADS, array() ) ),
				'clean'   => function ( $s ) {
					$out = array();
					foreach ( (array) ( $s['leads'] ?? array() ) as $word => $to ) {
						$word = SNN_Searches::key( sanitize_text_field( (string) $word ) );
						if ( '' === $word || ! is_string( $to ) || ! preg_match( '#^/(?!/)#', $to ) ) {
							return self::bad( 'leads.' . $word . ': ' . __( 'Enter a page of this website, such as /contact/.', 'snn' ) );
						}
						$out[ $word ] = esc_url_raw( $to );
					}
					return array( 'on' => self::bool( $s['on'] ?? false ), 'leads' => $out );
				},
				'store'   => function ( $s ) {
					update_option( 'snn_search_logging_enabled', $s['on'] ? '1' : '0' );
					update_option( SNN_Searches::LEADS, $s['leads'], true );
				},
				'about'   => 'leads: {"opening hours": "/contact/"}: this search goes straight to that page.',
			) );
		}
	}

	/** Saved values over the standard ones, two levels deep: lists are taken as they are. */
	private static function over( array $standard, array $saved ) {
		foreach ( $standard as $k => $v ) {
			if ( isset( $saved[ $k ] ) && is_array( $saved[ $k ] ) ) {
				$standard[ $k ] = array_merge( $v, $saved[ $k ] );
				if ( isset( $v['size'] ) ) {
					$standard[ $k ]['size'] = array_merge( $v['size'], (array) $standard[ $k ]['size'] );
				}
			}
		}
		return $standard;
	}

	/** The roles this user may change; the function of WordPress is only loaded in the admin area. */
	private static function editable() {
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		return get_editable_roles();
	}
}

// Late enough for translations and post types, early enough for every change of a request.
// A visitor who only reads a page changes no setting: nothing is loaded for him.
add_action( 'init', function () {
	$rest = str_contains( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), rest_get_url_prefix() . '/' ) || isset( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security
	if ( is_admin() || $rest || wp_doing_cron() || 'cli' === PHP_SAPI || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		SNN_Settings_Areas::init();
	}
}, 1 );
