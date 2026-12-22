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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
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
		if ( $post && is_post_type_viewable( $post->post_type ) ) {
			$preview = add_query_arg( 'snn_tr_preview', wp_create_nonce( 'snn_tr_preview' ), SNN_TR_Front::url( get_permalink( $post ), $lang ) );
		}
		$languages = array();
		foreach ( SNN_TR_Languages::targets() as $code => $l ) {
			$languages[] = array( 'code' => $code, 'name' => $l[0], 'url' => self::link( array( 'doc' => $doc, 'lang' => $code ) ) );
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
					'ai'          => SNN_TR_AI::available() ? array( 'batch' => SNN_TR_AI::BATCH ) : null,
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
