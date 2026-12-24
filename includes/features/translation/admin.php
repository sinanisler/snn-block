<?php
/**
 * SNN Settings → Translation: the overview, the settings and the editor. People who translate but cannot open the
 * theme's settings get the same screen as a menu of their own.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Admin {

	const PAGE = 'snn-translation';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_snn_tr_export', array( __CLASS__, 'export' ) );
		add_action( 'add_option_' . SNN_TR_Languages::OPTION, array( __CLASS__, 'install_packs' ) );
		add_action( 'update_option_' . SNN_TR_Languages::OPTION, array( __CLASS__, 'install_packs' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'plugin_action_links', array( __CLASS__, 'plugin_action' ), 10, 2 );
	}

	/** "Translate" in the lists of pages, posts, components and patterns. */
	public static function row_action( $actions, $post ) {
		$lang = key( SNN_TR_Review::mine( SNN_TR_Languages::targets() ) );
		if ( $lang && ( is_post_type_viewable( $post->post_type ) || in_array( $post->post_type, SNN_TR_Document::PARTS, true ) ) && SNN_TR_Store::exists( $post->ID ) && SNN_TR_Store::can( $post->ID ) ) {
			$actions['snn_translate'] = sprintf( '<a href="%s">%s</a>', esc_url( self::link( array( 'doc' => $post->ID, 'lang' => $lang ) ) ), esc_html__( 'Translate', 'snn' ) );
		}
		return $actions;
	}

	/** "Translate" in the list of plugins. */
	public static function plugin_action( $actions, $file ) {
		$doc = 'plugin-' . sanitize_key( '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file ) );
		if ( SNN_TR_Bundles::can() ) {
			$lang = SNN_TR_Languages::targets() ? key( SNN_TR_Languages::targets() ) : SNN_TR_Languages::settings()['default'];
			$args = SNN_TR_Bundles::scan_of( $doc ) ? array( 'doc' => $doc, 'lang' => $lang ) : array( 'tab' => 'plugins' );
			$actions['snn_translate'] = sprintf( '<a href="%s">%s</a>', esc_url( self::link( $args ) ), esc_html__( 'Translate', 'snn' ) );
		}
		return $actions;
	}

	public static function menu() {
		$title = __( 'Translation', 'snn' );
		if ( current_user_can( 'manage_options' ) ) {
			add_submenu_page( 'snn-settings', $title, $title, 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
		} elseif ( SNN_TR_Languages::targets() ) {
			add_menu_page( $title, $title, current_user_can( 'edit_posts' ) ? 'edit_posts' : SNN_TR_Review::CAP, self::PAGE, array( __CLASS__, 'page' ), 'dashicons-translation', 98 );
		}
	}

	public static function register() {
		register_setting( 'snn_translation', SNN_TR_Languages::OPTION, array( 'sanitize_callback' => array( 'SNN_TR_Languages', 'sanitize' ) ) );
	}

	/** Saving the settings gets WordPress's own texts for the chosen languages, as choosing a site language does. $now: from our own route, not the hook. */
	public static function install_packs( $now = false ) {
		if ( ( true !== $now && ! is_admin() ) || ! current_user_can( 'install_languages' ) ) {
			return;
		}
		$missing = SNN_TR_Languages::missing_packs();
		if ( ! $missing ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( wp_can_install_language_pack() ) {
			array_map( 'wp_download_language_pack', array_keys( $missing ) );
		}
	}

	public static function link( array $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/** Downloads a plugin's or theme's translation as a .po file. */
	public static function export() {
		check_admin_referer( 'snn_tr_export' );
		$editing = self::editing();
		if ( ! $editing || ! SNN_TR_Bundles::is( $editing[0] ) ) {
			wp_die( esc_html__( 'This translation cannot be exported.', 'snn' ), '', array( 'response' => 403 ) );
		}
		$bundle = SNN_TR_Bundles::get( $editing[0] );
		nocache_headers();
		header( 'Content-Type: text/x-gettext-translation; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $bundle['domain'] . '-' . SNN_TR_Languages::locale( $editing[1] ) ) . '.po"' );
		echo SNN_TR_Bundles::export( $editing[0], $editing[1] ); // phpcs:ignore WordPress.Security.EscapeOutput -- a file, not a page.
		exit;
	}

	/** The editor fills the window, without the menu and the notices of the admin area. */
	public static function body_class( $classes ) {
		return isset( $_GET['page'] ) && self::PAGE === $_GET['page'] && self::editing() ? $classes . ' snn-tr-app ' : $classes;
	}

	/** The document and language of the editor, or null. */
	private static function editing() {
		$doc  = isset( $_GET['doc'] ) ? sanitize_key( $_GET['doc'] ) : '';
		$lang = isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : '';
		if ( '' === $doc || ! isset( SNN_TR_Rest::languages( $doc )[ $lang ] ) || ! SNN_TR_Store::exists( $doc ) || ! SNN_TR_Store::can( $doc ) ) {
			return null;
		}
		return array( $doc, $lang );
	}

	/** The page's texts with those of its components and patterns, at the end of the section each is in. */
	private static function with_shared( array $segments, array $shared, callable $for_js ) {
		foreach ( array_reverse( $shared ) as $part ) {
			$at = 0;
			foreach ( $segments as $i => $seg ) {
				$own = isset( $seg['part'] ) ? 0 : self::section_of( $seg['group'] );
				if ( ! isset( $seg['part'] ) && $own <= $part['section'] ) {
					$at = $i + 1;
				}
			}
			$new = array_map( function ( $seg ) use ( $part ) {
				return array( 'key' => $part['doc'] . '~' . $seg['key'], 'part' => $part['doc'], 'group' => 'shared:' . $part['doc'] ) + $seg;
			}, $for_js( $part['segments'] ) );
			array_splice( $segments, $at, 0, $new );
		}
		return $segments;
	}

	/** "Section 3" => 3; 0 for the page's own fields. */
	private static function section_of( $group ) {
		static $names = array();
		if ( ! $names ) {
			for ( $i = 1; $i <= 500; $i++ ) {
				/* translators: %d: number of a top-level part of the page */
				$names[ sprintf( __( 'Section %d', 'snn' ), $i ) ] = $i;
			}
		}
		return $names[ $group ] ?? 0;
	}

	public static function assets() {
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		$dir = __DIR__ . '/assets/';
		$url = SNN_URL_ASSETS_TRANSLATION;
		wp_enqueue_style( 'snn-translation', $url . 'admin.css', array(), filemtime( $dir . 'admin.css' ) );
		$editing = self::editing();
		if ( ! $editing ) {
			wp_enqueue_script( 'snn-translation-admin', $url . 'admin.js', array( 'wp-api-fetch', 'wp-i18n' ), filemtime( $dir . 'admin.js' ), true );
			wp_set_script_translations( 'snn-translation-admin', 'snn', get_template_directory() . '/languages' );
			return;
		}
		list( $doc, $lang ) = $editing;
		wp_enqueue_script( 'snn-translation-rich', $url . 'rich.js', array( 'wp-element' ), filemtime( $dir . 'rich.js' ), true );
		wp_enqueue_script( 'snn-translation', $url . 'editor.js', array( 'snn-translation-rich', 'wp-element', 'wp-api-fetch', 'wp-i18n' ), filemtime( $dir . 'editor.js' ), true );
		wp_set_script_translations( 'snn-translation', 'snn', get_template_directory() . '/languages' );

		$post    = SNN_TR_Store::post( $doc );
		$preview = '';
		$view    = '';
		if ( $post && is_post_type_viewable( $post->post_type ) && ( 'publish' === $post->post_status || current_user_can( 'edit_post', $post->ID ) ) ) {
			$view    = SNN_TR_Front::url( get_permalink( $post ), $lang );
			$preview = add_query_arg( 'snn_tr_preview', wp_create_nonce( 'snn_tr_preview' ), $view );
			$view    = 'publish' === $post->post_status ? $view : '';
		}
		$bundle    = SNN_TR_Bundles::get( $doc );
		$languages = array();
		foreach ( SNN_TR_Rest::languages( $doc ) as $code => $l ) {
			$languages[] = array( 'code' => $code, 'name' => $l[0], 'url' => self::link( array( 'doc' => $doc, 'lang' => $code ) + ( isset( $_GET['from'] ) ? array( 'from' => absint( $_GET['from'] ) ) : array() ) ) );
		}
		$shared = SNN_TR_Shared::of( $doc, $lang );
		$parts  = array();
		foreach ( array_diff( SNN_TR_Store::parts( $doc ), array_column( $shared, 'doc' ) ) as $part ) {
			$p = SNN_TR_Store::progress( SNN_TR_Store::merged( $part, $lang ) );
			if ( $p['total'] ) {
				$parts[] = array(
					'title' => SNN_TR_Store::title( $part ),
					'url'   => self::link( array( 'doc' => $part, 'lang' => $lang ) ),
					'done'  => $p['done'],
					'total' => $p['total'],
					'live'  => ! SNN_TR_Store::unpublished( $part, $lang ),
					'own'   => is_numeric( $part ), // A component, pattern, header: always seen with the page.
				);
			}
		}
		$catalog  = SNN_TR_Languages::catalog();
		$for_js   = function ( array $merged ) {
			return array_map(
			function ( $seg ) {
				$tags = 'rich' === $seg['type'] && preg_match( SNN_TR_Text::MARKER, $seg['shown'] ) ? SNN_TR_Text::rules( SNN_TR_Text::split( $seg['value'] )['tags'] ) : array();
				if ( $tags ) {
					$seg['tags'] = $tags;
				}
				unset( $seg['value'], $seg['from'], $seg['given'], $seg['raw'], $seg['live'] );
				return $seg;
			},
			array_values( $merged )
			);
		};
		// Open texts whose very sentence the memory knows.
		$known = 0;
		foreach ( array_merge( array( array( 'doc' => $doc, 'segments' => SNN_TR_Store::merged( $doc, $lang ) ) ), $shared ) as $part ) {
			$known += SNN_TR_Memory::fits( $part['doc'] ) ? count( SNN_TR_Memory::known( $part['segments'], $lang ) ) : 0;
		}
		$segments = self::with_shared( $for_js( SNN_TR_Store::merged( $doc, $lang ) ), $shared, $for_js );
		// The preview of a component is a page that shows it.
		$from = '';
		if ( $post && '' === $preview && in_array( $post->post_type, array( SNN_Components::POST_TYPE, 'wp_block' ), true ) ) {
			$pages = SNN_TR_Shared::pages( $post->ID );
			$from  = isset( $_GET['from'] ) ? absint( $_GET['from'] ) : 0;
			$at    = in_array( $from, $pages, true ) ? $from : ( $pages[0] ?? 0 );
			$from  = in_array( $from, $pages, true ) && SNN_TR_Store::can( $from ) ? (string) $from : '';
			$used  = count( $pages );
			if ( $at && ( current_user_can( 'edit_post', $at ) || ( 'publish' === get_post_status( $at ) && SNN_TR_Store::can( $at ) ) ) ) {
				$preview = add_query_arg( 'snn_tr_preview', wp_create_nonce( 'snn_tr_preview' ), SNN_TR_Front::url( get_permalink( $at ), $lang ) );
			}
		}
		wp_add_inline_script(
			'snn-translation-rich',
			'window.snnTranslation = ' . wp_json_encode(
				array(
					'doc'         => (string) $doc,
					'lang'        => $lang,
					'rtl'         => $catalog[ $lang ][2],
					'source'      => $bundle ? __( 'Original', 'snn' ) : $catalog[ SNN_TR_Languages::settings()['default'] ][0],
					'title'       => SNN_TR_Store::title( $doc ),
					'segments'    => $segments,
					'languages'   => $languages,
					'preview'     => $preview,
					'back'        => self::link( '' !== $from ? array( 'doc' => $from, 'lang' => $lang ) : array( 'tab' => $bundle ? 'plugins' : 'content' ) ),
					'backTo'      => '' !== $from ? SNN_TR_Store::title( $from ) : '',
					'used'        => $used ?? null,
					'shared'      => array_map( function ( $part ) {
						unset( $part['segments'] );
						return $part;
					}, $shared ),
					// Bold, italic and line breaks may be added in texts of the website; a plugin's text allows only its own tags.
					'adds'        => ! $bundle && 'strings' !== $doc,
					'bundle'      => $bundle ? array(
						'old'    => (bool) ( SNN_TR_Bundles::scan_of( $doc )['old'] ?? false ),
						'export' => add_query_arg( array( 'action' => 'snn_tr_export', 'doc' => $doc, 'lang' => $lang, '_wpnonce' => wp_create_nonce( 'snn_tr_export' ) ), admin_url( 'admin-post.php' ) ),
					) : null,
					'text'        => isset( $_GET['text'] ) ? sanitize_text_field( wp_unslash( $_GET['text'] ) ) : '',
					'canPublish'  => SNN_TR_Store::can( $doc, true ),
					'whole'       => SNN_TR_Store::needs_all( $doc, $lang ),
					'memory'      => SNN_TR_Memory::fits( $doc ),
					'known'       => $known,
					'canForget'   => current_user_can( 'manage_options' ),
					'waits'       => SNN_TR_Review::waits( $doc ),
					'review'      => SNN_TR_Review::state( $doc, $lang ),
					'show'        => isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : '',
					'view'        => $view,
					'live'        => SNN_TR_Store::is_live( $doc, $lang ),
					'parts'       => $parts,
					'ai'          => SNN_TR_AI::available() ? array(
						'batch'    => SNN_TR_AI::BATCH,
						'chars'    => SNN_TR_AI::CHARS,
						'missing'  => SNN_TR_AI::missing(),
						'settings' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=snn-ai-settings' ) : '',
					) : null,
					'unpublished' => SNN_TR_Store::unpublished( $doc, $lang ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	public static function page() {
		echo '<div class="wrap snn-tr">';
		if ( self::editing() ) {
			echo '<div id="snn-tr-editor"></div></div>';
			return;
		}
		$admin = current_user_can( 'manage_options' );
		$on    = (bool) SNN_TR_Languages::targets();
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
		$tabs  = $on ? array( 'overview' => __( 'Overview', 'snn' ), 'content' => __( 'Content', 'snn' ) ) : array();
		if ( SNN_TR_Bundles::can() ) {
			$tabs['plugins'] = __( 'Plugins and themes', 'snn' );
		}
		if ( $admin ) {
			$tabs['settings'] = __( 'Settings', 'snn' );
		}
		$tab = isset( $tabs[ $tab ] ) ? $tab : ( $on ? 'overview' : ( $admin ? 'settings' : 'content' ) );

		echo '<h1>' . esc_html__( 'Translation', 'snn' ) . '</h1>';
		if ( $tabs ) {
			echo '<nav class="nav-tab-wrapper">';
			foreach ( $tabs as $id => $label ) {
				printf( '<a class="nav-tab%s" href="%s">%s</a>', $id === $tab ? ' nav-tab-active' : '', esc_url( self::link( array( 'tab' => $id ) ) ), esc_html( $label ) );
			}
			echo '</nav>';
		}
		settings_errors();
		if ( 'settings' === $tab ) {
			self::settings_tab();
		} elseif ( 'plugins' === $tab ) {
			SNN_TR_Views::plugins();
		} elseif ( 'overview' === $tab ) {
			SNN_TR_Views::overview();
		} else {
			self::content_tab();
		}
		echo '</div>';
	}

	private static function settings_tab() {
		$s       = SNN_TR_Languages::settings();
		$catalog = SNN_TR_Languages::catalog();
		$name    = SNN_TR_Languages::OPTION;
		?>
		<form method="post" action="options.php" class="snn-tr-settings">
			<?php settings_fields( 'snn_translation' ); ?>

			<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Choose a permalink structure other than "Plain" (Settings → Permalinks): language addresses need it.', 'snn' ); ?></p></div>
			<?php endif; ?>
			<?php if ( defined( 'POLYLANG_VERSION' ) || defined( 'ICL_SITEPRESS_VERSION' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Another translation plugin is active. Deactivate it, or the two will work against each other.', 'snn' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $s['enabled'] && ! $s['languages'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Choose at least one language under "Translate into": nothing is translated until then.', 'snn' ); ?></p></div>
			<?php endif; ?>
			<?php $packs = SNN_TR_Languages::missing_packs(); ?>
			<?php if ( $packs ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: %s: languages */
					echo esc_html( sprintf( __( 'WordPress\'s own texts are not installed for: %s. Save the settings to try again.', 'snn' ), implode( ', ', $packs ) ) );
					?>
				</p></div>
			<?php endif; ?>

			<section class="snn-tr-card">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>>
					<span><strong><?php esc_html_e( 'Translate this website', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'Each language gets its own address, for example /de/. Turning this off hides the translations without deleting them.', 'snn' ); ?></em></span>
				</label>
			</section>

			<section class="snn-tr-card">
				<h2><?php esc_html_e( 'Language you write in', 'snn' ); ?></h2>
				<select name="<?php echo esc_attr( $name ); ?>[default]">
					<?php foreach ( $catalog as $code => $l ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['default'], $code ); ?>><?php echo esc_html( $l[0] ); ?></option>
					<?php endforeach; ?>
				</select>
			</section>

			<section class="snn-tr-card">
				<h2><?php esc_html_e( 'Translate into', 'snn' ); ?></h2>
				<div class="snn-tr-languages">
					<?php foreach ( $catalog as $code => $l ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[languages][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $s['languages'], true ) ); ?>>
							<span><?php echo esc_html( $l[0] ); ?> <code>/<?php echo esc_html( $code ); ?>/</code></span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="snn-tr-card">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[switcher]" value="1" <?php checked( $s['switcher'] ); ?>>
					<span><strong><?php esc_html_e( 'Show a language switcher', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'A small switcher in the lower left corner. To place it yourself, leave this off and use the shortcode [snn_languages].', 'snn' ); ?></em></span>
				</label>
				<div class="snn-tr-fields">
					<label for="snn-tr-look"><?php esc_html_e( 'How it looks', 'snn' ); ?></label>
					<select id="snn-tr-look" name="<?php echo esc_attr( $name ); ?>[look]">
						<option value="codes" <?php selected( $s['look'], 'codes' ); ?>><?php esc_html_e( 'Short: EN DE', 'snn' ); ?></option>
						<option value="names" <?php selected( $s['look'], 'names' ); ?>><?php esc_html_e( 'Names: English Deutsch', 'snn' ); ?></option>
						<option value="menu" <?php selected( $s['look'], 'menu' ); ?>><?php esc_html_e( 'Drop-down menu', 'snn' ); ?></option>
					</select>
				</div>
			</section>

			<section class="snn-tr-card">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[fresh]" value="1" <?php checked( $s['fresh'] ); ?>>
					<span><strong><?php esc_html_e( 'Hide outdated translations', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'When you change a text, visitors see it in the source language until its translation is updated and published. Off: they see the old translation, which may name an old price.', 'snn' ); ?></em></span>
				</label>
			</section>

			<section class="snn-tr-card">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[memory]" value="">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[memory]" value="1" <?php checked( $s['memory'] ); ?>>
					<span><strong><?php esc_html_e( 'Remember translations', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'A sentence you translated once is filled in on other pages, similar ones are offered while you translate, and the AI keeps your words.', 'snn' ); ?></em></span>
				</label>
				<?php $size = SNN_TR_Memory::size(); ?>
				<?php if ( $size ) : ?>
					<p class="snn-tr-memory">
						<?php
						/* translators: %s: number of sentences */
						echo esc_html( sprintf( _n( '%s sentence is remembered.', '%s sentences are remembered.', $size, 'snn' ), number_format_i18n( $size ) ) );
						?>
						<button type="button" class="button-link button-link-delete" data-tr-forget="<?php esc_attr_e( 'Forget all sentences? Your translations stay. This cannot be undone.', 'snn' ); ?>"><?php esc_html_e( 'Forget all', 'snn' ); ?></button>
					</p>
				<?php endif; ?>
			</section>

			<section class="snn-tr-card">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[review]" value="1" <?php checked( $s['review'] ); ?>>
					<span><strong><?php esc_html_e( 'A second person checks translations', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'What a translator writes, and every AI draft, waits until somebody who may publish has checked it.', 'snn' ); ?></em></span>
				</label>
				<div class="snn-tr-fields">
					<label for="snn-tr-review-mail"><?php esc_html_e( 'Send an email when a check is wanted to', 'snn' ); ?></label>
					<input type="email" id="snn-tr-review-mail" class="regular-text" name="<?php echo esc_attr( $name ); ?>[review_mail]" value="<?php echo esc_attr( $s['review_mail'] ); ?>" placeholder="<?php esc_attr_e( 'Empty: no email', 'snn' ); ?>">
				</div>
			</section>

			<?php if ( $s['enabled'] ) : ?>
			<section class="snn-tr-card snn-tr-waiting">
				<h2><?php esc_html_e( 'Translators', 'snn' ); ?></h2>
				<p><?php esc_html_e( 'People with the role Translator see only the Translation screen. They translate, but cannot change pages or publish.', 'snn' ); ?></p>
				<?php $people = SNN_TR_Review::people(); ?>
				<?php if ( $people ) : ?>
					<ul>
						<?php foreach ( $people as $p ) : ?>
							<li><a href="<?php echo esc_url( $p[1] ); ?>"><strong><?php echo esc_html( $p[0] ); ?></strong></a><span><?php echo esc_html( $p[2] ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( current_user_can( 'create_users' ) ) : ?>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add a person', 'snn' ); ?></a> <?php esc_html_e( 'Choose the role Translator there. The languages are on the person\'s own page.', 'snn' ); ?></p>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<section class="snn-tr-card">
				<h2><?php esc_html_e( 'AI translation', 'snn' ); ?></h2>
				<?php
				$ai      = SNN_TR_AI::available();
				$missing = $ai ? SNN_TR_AI::missing() : __( 'AI is off. Switch it on to let AI write the first draft of your translations.', 'snn' );
				if ( '' !== $missing ) :
					?>
					<p><?php echo esc_html( $missing ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=snn-ai-settings' ) ); ?>"><?php esc_html_e( 'Open AI Settings', 'snn' ); ?></a></p>
				<?php endif; ?>
				<div class="snn-tr-fields"<?php echo $ai ? '' : ' hidden'; ?>>
					<label for="snn-tr-address"><?php esc_html_e( 'How to address your readers', 'snn' ); ?></label>
					<select id="snn-tr-address" name="<?php echo esc_attr( $name ); ?>[address]">
						<option value=""><?php esc_html_e( 'Let the AI decide', 'snn' ); ?></option>
						<option value="formal" <?php selected( $s['address'], 'formal' ); ?>><?php esc_html_e( 'Formal (Sie, siz, vous)', 'snn' ); ?></option>
						<option value="informal" <?php selected( $s['address'], 'informal' ); ?>><?php esc_html_e( 'Informal (du, sen, tu)', 'snn' ); ?></option>
					</select>
					<label for="snn-tr-notes"><?php esc_html_e( 'Notes for the AI', 'snn' ); ?></label>
					<textarea id="snn-tr-notes" name="<?php echo esc_attr( $name ); ?>[notes]" rows="4" maxlength="2000" placeholder="<?php esc_attr_e( 'For example: Never translate "Morning Loaf". Friendly and short. "Loaf" is "somun" in Turkish.', 'snn' ); ?>"><?php echo esc_textarea( $s['notes'] ); ?></textarea>
				</div>
			</section>

			<?php submit_button(); ?>
		</form>
		<?php
	}

	/** " · 12 texts" after the kind of a document. */
	private static function size( $doc, $lang ) {
		$n = SNN_TR_Counts::of( $doc, $lang )['total'];
		/* translators: %s: number of texts */
		return $n ? ' · ' . sprintf( _n( '%s text', '%s texts', $n, 'snn' ), number_format_i18n( $n ) ) : '';
	}

	private static function content_tab() {
		$languages = SNN_TR_Review::mine( SNN_TR_Languages::targets() );
		if ( ! $languages ) {
			echo '<p>' . esc_html__( 'Translation is off. An administrator can switch it on under Settings.', 'snn' ) . '</p>';
			return;
		}
		$types  = SNN_TR_Counts::types();
		$page   = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$type   = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$query  = new WP_Query(
			array(
				'post_type'      => in_array( $type, $types, true ) ? $type : $types,
				'post_status'    => SNN_TR_Counts::STATUSES,
				'posts_per_page' => 20,
				'paged'          => $page,
				's'              => $search,
				'orderby'        => 'modified',
			)
		);

		echo '<form method="get" class="snn-tr-filter"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="content">';
		echo '<select name="type"><option value="">' . esc_html__( 'All content', 'snn' ) . '</option>';
		foreach ( $types as $t ) {
			$object = get_post_type_object( $t );
			if ( $object ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $t ), selected( $type, $t, false ), esc_html( $object->labels->name ) );
			}
		}
		echo '</select><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search…', 'snn' ) . '">';
		echo '<button class="button">' . esc_html__( 'Filter', 'snn' ) . '</button></form>';

		echo '<table class="widefat snn-tr-list"><thead><tr><th>' . esc_html__( 'Content', 'snn' ) . '</th>';
		foreach ( $languages as $l ) {
			echo '<th>' . esc_html( $l[0] ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		$docs = array();
		if ( 1 === $page && '' === $type && '' === $search ) {
			$docs = array( 'site' => __( 'Everywhere', 'snn' ), 'terms' => __( 'Everywhere', 'snn' ) );
			if ( wp_get_nav_menus() ) {
				$docs['menus'] = __( 'Everywhere', 'snn' );
			}
			if ( function_exists( 'WC' ) ) {
				$docs['emails'] = __( 'Emails to customers', 'snn' );
			}
			$docs['strings'] = __( 'Everywhere', 'snn' );
		}
		foreach ( $query->posts as $post ) {
			$object              = get_post_type_object( $post->post_type );
			$docs[ $post->ID ] = $object ? $object->labels->singular_name : $post->post_type;
		}
		foreach ( $docs as $doc => $kind ) {
			$doc = (string) $doc;
			if ( ! SNN_TR_Store::can( $doc ) ) {
				continue;
			}
			echo '<tr><td><strong>' . esc_html( SNN_TR_Store::title( $doc ) ) . '</strong><span>' . esc_html( $kind . self::size( $doc, (string) key( $languages ) ) ) . '</span></td>';
			foreach ( $languages as $code => $l ) {
				$p    = SNN_TR_Counts::of( $doc, $code );
				$url  = self::link( array( 'doc' => $doc, 'lang' => $code ) );
				if ( ! $p['total'] ) {
					$state = 'strings' === $doc ? __( 'Visit a translated page to list them', 'snn' ) : __( 'No text', 'snn' );
				} elseif ( $p['changed'] ) {
					/* translators: %d: number of texts */
					$state = sprintf( __( '%d changed', 'snn' ), $p['changed'] );
				} elseif ( $p['live'] && $p['new'] && SNN_TR_Store::needs_all( $doc, $code ) ) {
					/* translators: %d: number of texts */
					$state = sprintf( _n( 'Online, %d text open', 'Online, %d texts open', $p['new'], 'snn' ), $p['new'] );
				} elseif ( $p['live'] ) {
					$state = $p['open'] ? __( 'Unpublished changes', 'snn' ) : __( 'Published', 'snn' );
				} else {
					$state = $p['done'] ? __( 'Not published', 'snn' ) : __( 'Not started', 'snn' );
				}
				if ( $p['ai'] ) {
					/* translators: %d: number of drafts */
					$state .= ' · ' . sprintf( __( '%d to check', 'snn' ), $p['ai'] );
				}
				printf(
					'<td data-label="%s"><a href="%s">%s%s<span class="%s">%s</span></a></td>',
					esc_attr( $l[0] ),
					esc_url( $url ),
					SNN_TR_Views::bar( $p, 'is-thin' ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
					/* translators: 1: translated words, 2: all words */
					esc_html( sprintf( __( '%1$s / %2$s words', 'snn' ), number_format_i18n( $p['words_done'] ), number_format_i18n( $p['words'] ) ) ),
					$p['changed'] ? 'is-changed' : '',
					esc_html( $state )
				);
			}
			echo '</tr>';
		}
		if ( ! $docs ) {
			echo '<tr><td colspan="' . ( count( $languages ) + 1 ) . '">' . esc_html__( 'Nothing found.', 'snn' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $query->max_num_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				(string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => $query->max_num_pages ) )
			) . '</div></div>';
		}
	}
}

define( 'SNN_URL_ASSETS_TRANSLATION', get_template_directory_uri() . '/includes/features/translation/assets/' );
