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
		add_action( 'add_option_' . SNN_TR_Languages::OPTION, array( __CLASS__, 'install_packs' ) );
		add_action( 'update_option_' . SNN_TR_Languages::OPTION, array( __CLASS__, 'install_packs' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar' ), 81 ); // After Edit.
	}

	/** "Translate" in the lists of pages, posts, components and patterns. */
	public static function row_action( $actions, $post ) {
		$lang = key( SNN_TR_Languages::targets() );
		if ( $lang && ( is_post_type_viewable( $post->post_type ) || in_array( $post->post_type, SNN_TR_Document::PARTS, true ) ) && SNN_TR_Store::exists( $post->ID ) && SNN_TR_Store::can( $post->ID ) ) {
			$actions['snn_translate'] = sprintf( '<a href="%s">%s</a>', esc_url( self::link( array( 'doc' => $post->ID, 'lang' => $lang ) ) ), esc_html__( 'Translate', 'snn' ) );
		}
		return $actions;
	}

	/** "Translate" in the admin bar of a page, with its languages. */
	public static function bar( WP_Admin_Bar $bar ) {
		$languages = SNN_TR_Languages::targets();
		$id        = is_admin() || ! is_singular() ? 0 : get_queried_object_id();
		if ( ! $id || ! $languages || ! SNN_TR_Store::can( $id ) ) {
			return;
		}
		$now = SNN_TR_Front::lang();
		$bar->add_node( array( 'id' => 'snn-translate', 'title' => esc_html__( 'Translate', 'snn' ), 'href' => self::link( array( 'doc' => $id, 'lang' => '' !== $now ? $now : key( $languages ) ) ) ) );
		foreach ( count( $languages ) > 1 ? $languages : array() as $code => $l ) {
			$bar->add_node( array( 'parent' => 'snn-translate', 'id' => 'snn-translate-' . $code, 'title' => esc_html( $l[0] ), 'href' => self::link( array( 'doc' => $id, 'lang' => $code ) ) ) );
		}
	}

	public static function menu() {
		$title = __( 'Translation', 'snn' );
		if ( current_user_can( 'manage_options' ) ) {
			add_submenu_page( 'snn-settings', $title, $title, 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
		} elseif ( SNN_TR_Languages::targets() ) {
			add_menu_page( $title, $title, 'edit_posts', self::PAGE, array( __CLASS__, 'page' ), 'dashicons-translation', 98 );
		}
	}

	public static function register() {
		register_setting( 'snn_translation', SNN_TR_Languages::OPTION, array( 'sanitize_callback' => array( 'SNN_TR_Languages', 'sanitize' ) ) );
	}

	/** Saving the settings gets WordPress's own texts for the chosen languages, as choosing a site language does. */
	public static function install_packs() {
		if ( ! is_admin() || ! current_user_can( 'install_languages' ) ) {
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

	private static function link( array $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/** The document and language of the editor, or null. */
	private static function editing() {
		$doc  = isset( $_GET['doc'] ) ? sanitize_key( $_GET['doc'] ) : '';
		$lang = isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : '';
		if ( '' === $doc || ! isset( SNN_TR_Languages::targets()[ $lang ] ) || ! SNN_TR_Store::exists( $doc ) || ! SNN_TR_Store::can( $doc ) ) {
			return null;
		}
		return array( $doc, $lang );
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
			return;
		}
		list( $doc, $lang ) = $editing;
		wp_enqueue_script( 'snn-translation', $url . 'editor.js', array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ), filemtime( $dir . 'editor.js' ), true );
		wp_set_script_translations( 'snn-translation', 'snn', get_template_directory() . '/languages' );

		$post    = SNN_TR_Store::post( $doc );
		$preview = '';
		$view    = '';
		if ( $post && is_post_type_viewable( $post->post_type ) ) {
			$view    = SNN_TR_Front::url( get_permalink( $post ), $lang );
			$preview = add_query_arg( 'snn_tr_preview', wp_create_nonce( 'snn_tr_preview' ), $view );
			$view    = 'publish' === $post->post_status ? $view : '';
		}
		$languages = array();
		foreach ( SNN_TR_Languages::targets() as $code => $l ) {
			$languages[] = array( 'code' => $code, 'name' => $l[0], 'url' => self::link( array( 'doc' => $doc, 'lang' => $code ) ) );
		}
		$parts = array();
		foreach ( SNN_TR_Store::parts( $doc ) as $part ) {
			$p = SNN_TR_Store::progress( SNN_TR_Store::merged( $part, $lang ) );
			if ( $p['total'] ) {
				$parts[] = array(
					'title' => SNN_TR_Store::title( $part ),
					'url'   => self::link( array( 'doc' => $part, 'lang' => $lang ) ),
					'done'  => $p['done'],
					'total' => $p['total'],
					'live'  => ! SNN_TR_Store::unpublished( $part, $lang ),
				);
			}
		}
		$catalog = SNN_TR_Languages::catalog();
		wp_add_inline_script(
			'snn-translation',
			'window.snnTranslation = ' . wp_json_encode(
				array(
					'doc'         => (string) $doc,
					'lang'        => $lang,
					'rtl'         => $catalog[ $lang ][2],
					'source'      => $catalog[ SNN_TR_Languages::settings()['default'] ][0],
					'title'       => SNN_TR_Store::title( $doc ),
					'segments'    => array_values( SNN_TR_Store::merged( $doc, $lang ) ),
					'languages'   => $languages,
					'preview'     => $preview,
					'back'        => self::link(),
					'canPublish'  => SNN_TR_Store::can( $doc, true ),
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
		$tab   = $admin && ( 'settings' === $tab || ! $on ) ? 'settings' : 'content';

		echo '<h1>' . esc_html__( 'Translation', 'snn' ) . '</h1>';
		if ( $admin ) {
			echo '<nav class="nav-tab-wrapper">';
			foreach ( array( 'content' => __( 'Content', 'snn' ), 'settings' => __( 'Settings', 'snn' ) ) as $id => $label ) {
				printf( '<a class="nav-tab%s" href="%s">%s</a>', $id === $tab ? ' nav-tab-active' : '', esc_url( self::link( array( 'tab' => $id ) ) ), esc_html( $label ) );
			}
			echo '</nav>';
		}
		settings_errors();
		if ( 'settings' === $tab ) {
			self::settings_tab();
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
			</section>

			<section class="snn-tr-card">
				<label class="snn-tr-switch">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[fresh]" value="1" <?php checked( $s['fresh'] ); ?>>
					<span><strong><?php esc_html_e( 'Hide outdated translations', 'snn' ); ?></strong>
					<em><?php esc_html_e( 'When you change a text, visitors see it in the source language until its translation is updated and published. Off: they see the old translation, which may name an old price.', 'snn' ); ?></em></span>
				</label>
			</section>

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

	private static function content_tab() {
		$languages = SNN_TR_Languages::targets();
		if ( ! $languages ) {
			echo '<p>' . esc_html__( 'Translation is off. An administrator can switch it on under Settings.', 'snn' ) . '</p>';
			return;
		}
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$types = array_merge( $types, SNN_TR_Document::PARTS );
		$types = apply_filters( 'snn_translation_post_types', $types );

		$page   = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$type   = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$query  = new WP_Query(
			array(
				'post_type'      => in_array( $type, $types, true ) ? $type : $types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 20,
				'paged'          => $page,
				's'              => $search,
				'orderby'        => 'modified',
			)
		);

		echo '<form method="get" class="snn-tr-filter"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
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
			$docs = array( 'site' => __( 'Everywhere', 'snn' ), 'strings' => __( 'Everywhere', 'snn' ) );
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
			echo '<tr><td><strong>' . esc_html( SNN_TR_Store::title( $doc ) ) . '</strong><span>' . esc_html( $kind ) . '</span></td>';
			foreach ( $languages as $code => $l ) {
				$p    = SNN_TR_Store::progress( SNN_TR_Store::merged( $doc, $code ) );
				$url  = self::link( array( 'doc' => $doc, 'lang' => $code ) );
				$done = $p['total'] ? (int) floor( 100 * $p['done'] / $p['total'] ) : 0;
				if ( ! $p['total'] ) {
					$state = 'strings' === $doc ? __( 'Visit a translated page to list them', 'snn' ) : __( 'No text', 'snn' );
				} elseif ( $p['changed'] ) {
					/* translators: %d: number of texts */
					$state = sprintf( __( '%d changed', 'snn' ), $p['changed'] );
				} elseif ( SNN_TR_Store::is_live( $doc, $code ) ) {
					$state = SNN_TR_Store::unpublished( $doc, $code ) ? __( 'Unpublished changes', 'snn' ) : __( 'Published', 'snn' );
				} else {
					$state = $p['done'] ? __( 'Not published', 'snn' ) : __( 'Not started', 'snn' );
				}
				if ( $p['ai'] ) {
					/* translators: %d: number of AI drafts */
					$state .= ' · ' . sprintf( _n( '%d AI draft', '%d AI drafts', $p['ai'], 'snn' ), $p['ai'] );
				}
				printf(
					'<td data-label="%s"><a href="%s"><i class="snn-tr-bar"><b style="width:%d%%"></b></i>%d / %d<span class="%s">%s</span></a></td>',
					esc_attr( $l[0] ),
					esc_url( $url ),
					(int) $done,
					(int) $p['done'],
					(int) $p['total'],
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
