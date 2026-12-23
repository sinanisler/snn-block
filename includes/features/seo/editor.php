<?php
/**
 * SEO where people write: the panel of the block editor (its values are saved with the page), the same panel in the
 * classic editor (products) and on categories and tags (saved with their form), and one column in the lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Editor {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'meta' ), 99 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'form_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'lists' ) );
	}

	/** The fields, readable and writable in the editor by whoever may edit the post. */
	public static function meta() {
		if ( ! SNN_SEO::on() ) {
			return;
		}
		foreach ( SNN_SEO_Settings::post_types() as $type ) {
			add_post_type_support( $type, 'custom-fields' ); // Without it, the editor cannot save meta.
			foreach ( SNN_SEO_Page::FIELDS as $name => $kind ) {
				register_post_meta(
					$type,
					'_snn_seo_' . $name,
					array(
						'type'              => $kind,
						'single'            => true,
						'default'           => array( 'string' => '', 'boolean' => false, 'integer' => 0 )[ $kind ],
						'show_in_rest'      => true,
						'revisions_enabled' => post_type_supports( $type, 'revisions' ),
						'sanitize_callback' => function ( $value ) use ( $name ) {
							return self::clean( $name, $value );
						},
						'auth_callback'     => function ( $allowed, $key, $id ) {
							return current_user_can( 'edit_post', $id );
						},
					)
				);
			}
		}
	}

	public static function clean( $name, $value ) {
		switch ( SNN_SEO_Page::FIELDS[ $name ] ?? 'string' ) {
			case 'boolean':
				return rest_sanitize_boolean( $value ) ? '1' : '';
			case 'integer':
				return absint( $value );
		}
		$value = is_string( $value ) ? $value : '';
		if ( 'data' === $name ) {
			$data = json_decode( trim( $value ), true );
			return is_array( $data ) && $data ? (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) : '';
		}
		if ( 'canonical' === $name ) {
			return '' === trim( $value ) ? '' : esc_url_raw( trim( $value ), array( 'http', 'https' ) );
		}
		return 'type' === $name ? ( in_array( $value, SNN_SEO_Page::TYPES, true ) ? $value : '' ) : sanitize_text_field( $value );
	}

	/** Writes fields of a post or term; an empty value removes the field. */
	public static function store( $object, array $fields ) {
		$type = $object instanceof WP_Term ? 'term' : 'post';
		$id   = 'term' === $type ? $object->term_id : $object->ID;
		foreach ( $fields as $name => $value ) {
			if ( ! isset( SNN_SEO_Page::FIELDS[ $name ] ) ) {
				continue;
			}
			$value = self::clean( $name, $value );
			if ( '' === $value || 0 === $value ) {
				delete_metadata( $type, $id, '_snn_seo_' . $name );
			} else {
				update_metadata( $type, $id, '_snn_seo_' . $name, wp_slash( $value ) );
			}
		}
		SNN_SEO_Sitemap::bump();
	}

	public static function assets() {
		global $pagenow, $post;
		if ( ! SNN_SEO::on() || ! in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) || ! $post || ! in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			return;
		}
		self::enqueue( array( 'wp-plugins', 'wp-editor', 'wp-core-data', 'wp-block-editor' ), array( 'schema' => SNN_SEO_Settings::type( $post->post_type )['schema'] ) );
	}

	private static function enqueue( array $needs, array $data ) {
		wp_enqueue_media();
		wp_enqueue_style( 'snn-seo-editor', SNN_URL . 'includes/features/seo/assets/editor.css', array( 'wp-components' ), SNN_SEO::version( 'assets/editor.css' ) );
		wp_enqueue_script( 'snn-seo-shared', SNN_URL . 'includes/features/seo/assets/shared.js', array( 'wp-i18n' ), SNN_SEO::version( 'assets/shared.js' ), true );
		wp_enqueue_script( 'snn-seo-editor', SNN_URL . 'includes/features/seo/assets/editor.js', array_merge( array( 'snn-seo-shared', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ), $needs ), SNN_SEO::version( 'assets/editor.js' ), true );
		wp_set_script_translations( 'snn-seo-shared', 'snn', SNN_PATH . 'languages' );
		wp_set_script_translations( 'snn-seo-editor', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-seo-editor', 'window.snnSeoEditor = ' . wp_json_encode( $data + array( 'ai' => SNN_SEO_AI::available(), 'site' => get_bloginfo( 'name' ), 'icon' => (string) get_site_icon_url( 64 ), 'google' => (bool) SNN_SEO_Connect::google() && '' !== SNN_SEO_Connect::site( 'google' ), 'schema' => 'WebPage', 'form' => null ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/** The panel inside a form: the classic editor, a category or tag. Without JavaScript three plain fields remain. */
	public static function form_assets( $hook ) {
		global $post, $tag;
		if ( ! SNN_SEO::on() ) {
			return;
		}
		$object = null;
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $post instanceof WP_Post && ! get_current_screen()->is_block_editor() && in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			$object = $post;
		} elseif ( 'term.php' === $hook && in_array( get_current_screen()->taxonomy, SNN_SEO_Settings::taxonomies(), true ) ) {
			$object = get_term( (int) ( $_GET['tag_ID'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! $object instanceof WP_Post && ! $object instanceof WP_Term ) {
			return;
		}
		$values = array();
		foreach ( SNN_SEO_Page::FIELDS as $name => $kind ) {
			$value           = self::clean( $name, SNN_SEO_Page::field( $object, $name ) );
			$values[ $name ] = 'boolean' === $kind ? '1' === $value : $value;
		}
		$term = $object instanceof WP_Term;
		self::enqueue( array(), array( 'schema' => $term ? '' : SNN_SEO_Settings::type( $object->post_type )['schema'], 'form' => array( 'kind' => $term ? 'term' : 'post', 'id' => $term ? $object->term_id : $object->ID, 'values' => $values ) ) );
	}

	/* Classic editor, categories and tags: the same three fields. */

	public static function box( $type ) {
		if ( SNN_SEO::on() && in_array( $type, SNN_SEO_Settings::post_types(), true ) ) {
			// Hidden in the block editor, which has the panel.
			add_meta_box( 'snn-seo', __( 'SEO', 'snn' ), array( __CLASS__, 'box_html' ), $type, 'normal', 'low', array( '__back_compat_meta_box' => true ) );
		}
	}

	public static function box_html( $post ) {
		wp_nonce_field( 'snn_seo_box', 'snn_seo_nonce' );
		$p = SNN_SEO_Page::of_post( $post );
		?>
		<div id="snn-seo-form">
		<p><label for="snn-seo-own-title"><strong><?php esc_html_e( 'Title', 'snn' ); ?></strong></label>
		<input class="widefat" id="snn-seo-own-title" name="snn_seo[title]" value="<?php echo esc_attr( SNN_SEO_Page::field( $post, 'title' ) ); ?>" placeholder="<?php echo esc_attr( $p['title'] ); ?>"></p>
		<p><label for="snn-seo-own-description"><strong><?php esc_html_e( 'Description', 'snn' ); ?></strong></label>
		<textarea class="widefat" rows="2" id="snn-seo-own-description" name="snn_seo[description]" placeholder="<?php echo esc_attr( $p['description'] ); ?>"><?php echo esc_textarea( SNN_SEO_Page::field( $post, 'description' ) ); ?></textarea></p>
		<p><label><input type="checkbox" name="snn_seo[noindex]" value="1" <?php checked( (bool) SNN_SEO_Page::field( $post, 'noindex' ) ); ?>> <?php esc_html_e( 'Hide from search engines', 'snn' ); ?></label></p>
		</div>
		<?php
	}

	private static function posted( $nonce ) {
		if ( ! isset( $_POST['snn_seo_nonce'], $_POST['snn_seo'] ) || ! wp_verify_nonce( sanitize_key( $_POST['snn_seo_nonce'] ), $nonce ) || ! is_array( $_POST['snn_seo'] ) ) {
			return null;
		}
		$raw = wp_unslash( $_POST['snn_seo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- clean() per field.
		if ( ! empty( $raw['all'] ) ) { // The panel sends every field.
			return array_intersect_key( $raw, SNN_SEO_Page::FIELDS );
		}
		return array( 'title' => $raw['title'] ?? '', 'description' => $raw['description'] ?? '', 'noindex' => ! empty( $raw['noindex'] ) );
	}

	public static function save_box( $id, $post ) {
		$fields = self::posted( 'snn_seo_box' );
		// Only the post of the form: saving it may save others too.
		if ( ! $fields || (int) ( $_POST['post_ID'] ?? 0 ) !== (int) $id || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		self::store( $post, $fields );
	}

	public static function term_fields( $term ) {
		$p = SNN_SEO_Page::of_term( $term );
		wp_nonce_field( 'snn_seo_term', 'snn_seo_nonce' );
		?>
		<tr class="form-field" id="snn-seo-form-row" hidden><th scope="row"><?php esc_html_e( 'SEO', 'snn' ); ?></th><td><div id="snn-seo-form"></div></td></tr>
		<tr class="form-field snn-seo-plain"><th scope="row"><label for="snn-seo-own-title"><?php esc_html_e( 'SEO title', 'snn' ); ?></label></th><td><input id="snn-seo-own-title" name="snn_seo[title]" value="<?php echo esc_attr( SNN_SEO_Page::field( $term, 'title' ) ); ?>" placeholder="<?php echo esc_attr( $p['title'] ); ?>"></td></tr>
		<tr class="form-field snn-seo-plain"><th scope="row"><label for="snn-seo-own-description"><?php esc_html_e( 'SEO description', 'snn' ); ?></label></th><td><textarea id="snn-seo-own-description" rows="3" name="snn_seo[description]" placeholder="<?php echo esc_attr( $p['description'] ); ?>"><?php echo esc_textarea( SNN_SEO_Page::field( $term, 'description' ) ); ?></textarea></td></tr>
		<tr class="form-field snn-seo-plain"><th scope="row"><?php esc_html_e( 'Search engines', 'snn' ); ?></th><td><label><input type="checkbox" name="snn_seo[noindex]" value="1" <?php checked( (bool) SNN_SEO_Page::field( $term, 'noindex' ) ); ?>> <?php esc_html_e( 'Hide from search engines', 'snn' ); ?></label></td></tr>
		<?php
	}

	public static function save_term( $id ) {
		$term   = get_term( $id );
		$fields = self::posted( 'snn_seo_term' );
		if ( $fields && $term instanceof WP_Term && (int) ( $_POST['tag_ID'] ?? 0 ) === (int) $id && current_user_can( 'edit_term', $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::store( $term, $fields );
		}
	}

	/* Lists */

	public static function lists() {
		if ( ! SNN_SEO::on() ) {
			return;
		}
		foreach ( SNN_SEO_Settings::taxonomies() as $tax ) {
			add_action( $tax . '_edit_form_fields', array( __CLASS__, 'term_fields' ), 20 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'save_term' ) );
		}
		foreach ( SNN_SEO_Settings::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'cell' ), 10, 2 );
		}
	}

	public static function column( $columns ) {
		return $columns + array( 'snn_seo' => __( 'SEO', 'snn' ) );
	}

	/** One word and a dot; the numbers of the last check are the tooltip. */
	public static function cell( $column, $id ) {
		if ( 'snn_seo' !== $column ) {
			return;
		}
		$post = get_post( $id );
		$dot  = function ( $color, $text, $title = '' ) {
			printf( '<span title="%s" style="white-space:nowrap"><i style="display:inline-block;width:8px;height:8px;border-radius:50%%;margin-right:6px;background:%s"></i>%s</span>', esc_attr( $title ), esc_attr( $color ), esc_html( $text ) );
		};
		if ( '' !== SNN_SEO_Page::hidden( $post ) ) {
			$dot( '#a7aaad', __( 'Hidden', 'snn' ) );
			return;
		}
		$scan = SNN_SEO_Checks::stored( $post );
		if ( ! $scan ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		if ( ! $scan['current'] ) {
			$dot( '#dba617', __( 'Checked soon', 'snn' ), __( 'The page changed after the last check.', 'snn' ) );
			return;
		}
		$fix = array_filter( array_intersect_key( SNN_SEO_Checks::catalog(), $scan['issues'] ), function ( $c ) {
			return 'fix' === $c[0];
		} );
		if ( $fix ) {
			/* translators: %d: number of problems */
			$dot( '#d63638', sprintf( _n( '%d to fix', '%d to fix', count( $fix ), 'snn' ), count( $fix ) ), implode( ', ', array_column( $fix, 1 ) ) );
		} else {
			$dot( '#00a32a', __( 'Good', 'snn' ) );
		}
	}
}
