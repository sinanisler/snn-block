<?php
/**
 * SNN Settings → Editing: revisions, drafts, comments, the picture column. The option is still called snn_other_settings.
 * What was here before about the dashboard, the top bar and roles is in Admin Design (../admin-design/).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/comments-off.php';

add_action( 'admin_menu', function () {
	add_submenu_page( 'snn-settings', __( 'Editing', 'snn' ), __( 'Editing', 'snn' ), 'manage_options', 'snn-other-settings', 'snn_render_other_settings' );
} );

add_action( 'admin_init', function () {
	register_setting( 'snn_other_settings_group', 'snn_other_settings', 'snn_sanitize_other_settings' );
	register_setting( 'snn_other_settings_group', 'snn_revision_settings', fn( $in ) => array( 'enable_draft_revision' => empty( $in['enable_draft_revision'] ) ? 0 : 1 ) );
} );

add_action( 'admin_enqueue_scripts', function () {
	if ( 'snn-other-settings' === ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_enqueue_style( 'snn-editing', SNN_URL . 'includes/features/seo/assets/admin.css', array(), (string) filemtime( SNN_PATH . 'includes/features/seo/assets/admin.css' ) );
	}
} );

function snn_sanitize_other_settings( $input ) {
	$limit = $input['revisions_limit'] ?? '';
	$out   = array( 'revisions_limit' => is_numeric( $limit ) && $limit > 0 ? (int) $limit : '' );
	foreach ( array( 'disable_comments', 'disable_comments_completely', 'disable_product_reviews', 'enable_thumbnail_column' ) as $k ) {
		$out[ $k ] = empty( $input[ $k ] ) ? 0 : 1;
	}
	// "Require login" is WordPress's own setting: written only when this page is saved, and only what its box says.
	if ( 'snn_other_settings_group' === ( $_POST['option_page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- options.php checked it.
		update_option( 'comment_registration', $out['disable_comments'] );
	}
	return $out;
}

function snn_render_other_settings() {
	$o      = (array) get_option( 'snn_other_settings', array() );
	$switch = function ( $name, $label, $note, $on ) {
		printf( '<label class="snn-seo-switch"><input type="checkbox" class="snn-seo-toggle" name="%s" value="1"%s><span><b>%s</b><em>%s</em></span></label>', esc_attr( $name ), checked( $on, true, false ), esc_html( $label ), esc_html( $note ) );
	};
	?>
	<div class="wrap snn-seo">
		<h1><?php esc_html_e( 'Editing', 'snn' ); ?></h1>
		<hr class="wp-header-end">
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'snn_other_settings_group' ); ?>
			<section class="snn-seo-card">
				<h2><?php esc_html_e( 'Versions', 'snn' ); ?></h2>
				<div class="snn-seo-field"><label for="snn-revisions"><?php esc_html_e( 'Versions to keep for each page', 'snn' ); ?></label><input type="number" min="1" id="snn-revisions" style="max-width:120px" name="snn_other_settings[revisions_limit]" value="<?php echo esc_attr( $o['revisions_limit'] ?? '' ); ?>"><small><?php esc_html_e( 'Empty: all of them, as in WordPress.', 'snn' ); ?></small></div>
				<?php $switch( 'snn_revision_settings[enable_draft_revision]', __( 'Prepare changes in a copy', 'snn' ), __( 'Adds “Create Revision” to the lists. You change the copy in peace; “Sync with Original” then puts it on the live page.', 'snn' ), ! empty( ( (array) get_option( 'snn_revision_settings' ) )['enable_draft_revision'] ) ); ?>
			</section>
			<section class="snn-seo-card">
				<h2><?php esc_html_e( 'Comments', 'snn' ); ?></h2>
				<?php
				$switch( 'snn_other_settings[disable_comments]', __( 'Only for logged-in people', 'snn' ), __( 'The same setting as in Settings > Discussion.', 'snn' ), (bool) get_option( 'comment_registration' ) );
				$switch( 'snn_other_settings[disable_comments_completely]', __( 'No comments at all', 'snn' ), __( 'Nobody can comment, logged-in users included, and existing comments are hidden. They are not deleted.', 'snn' ), ! empty( $o['disable_comments_completely'] ) );
				if ( class_exists( 'WooCommerce' ) || ! empty( $o['disable_product_reviews'] ) ) {
					$switch( 'snn_other_settings[disable_product_reviews]', __( 'No product reviews either', 'snn' ), __( 'Without this, reviews stay when comments are off.', 'snn' ), ! empty( $o['disable_product_reviews'] ) );
				}
				?>
			</section>
			<section class="snn-seo-card">
				<h2><?php esc_html_e( 'Lists', 'snn' ); ?></h2>
				<?php $switch( 'snn_other_settings[enable_thumbnail_column]', __( 'Show pictures in the lists', 'snn' ), __( 'A column with the featured image of each post and page.', 'snn' ), ! empty( $o['enable_thumbnail_column'] ) ); ?>
			</section>
			<div class="snn-seo-save"><span class="snn-seo-soft"><?php
				if ( snn_feature_enabled( 'snn-admin-design' ) ) {
					echo wp_kses( sprintf( /* translators: %s: link */ __( 'Dashboard, top bar and roles are now in %s.', 'snn' ), '<a href="' . esc_url( admin_url( 'admin.php?page=snn-admin-design' ) ) . '">' . esc_html__( 'Admin Design', 'snn' ) . '</a>' ), array( 'a' => array( 'href' => array() ) ) );
				}
			?></span><?php submit_button( __( 'Save Changes', 'snn' ), 'primary', 'submit', false ); ?></div>
		</form>
	</div>
	<?php
}

function snn_limit_post_revisions($num, $post) {
    $options = get_option('snn_other_settings');
    if (isset($options['revisions_limit']) && intval($options['revisions_limit']) > 0) {
        return intval($options['revisions_limit']);
    }
    return $num;
}
add_filter('wp_revisions_to_keep', 'snn_limit_post_revisions', 10, 2);

function snn_add_thumbnail_column() {
    $options = get_option('snn_other_settings');
    if (isset($options['enable_thumbnail_column']) && $options['enable_thumbnail_column']) {
        add_filter('manage_posts_columns', 'snn_add_thumbnail_column_header');
        add_action('manage_posts_custom_column', 'snn_display_thumbnail_column', 10, 2);

        $post_types = get_post_types(array('public' => true), 'names');
        foreach ($post_types as $post_type) {
            if ($post_type === 'post' || $post_type === 'product') {
                continue;
            }
            if (!post_type_supports($post_type, 'thumbnail')) {
                continue;
            }
            add_filter("manage_edit-{$post_type}_columns", 'snn_add_thumbnail_column_header');
            add_action("manage_{$post_type}_posts_custom_column", 'snn_display_thumbnail_column', 10, 2);
        }
    }
}
add_action('admin_init', 'snn_add_thumbnail_column');

function snn_add_thumbnail_column_style() {
    $options = get_option('snn_other_settings');
    if (isset($options['enable_thumbnail_column'])) {
        echo '<style>.post_thumbnail img:nth-child(2) { display: none; }</style>';
    }
}
add_action('admin_head', 'snn_add_thumbnail_column_style');

function snn_add_thumbnail_column_header($columns) {
    $new_columns = array();
    foreach ($columns as $key => $value) {
        $new_columns[$key] = $value;
        if ($key === 'title') {
            $new_columns['post_thumbnail'] = __('Thumbnail', 'snn');
        }
    }
    return $new_columns;
}

function snn_display_thumbnail_column($column, $post_id) {
    if ($column === 'post_thumbnail') {
        $post_thumbnail_id = get_post_thumbnail_id($post_id);
        if ($post_thumbnail_id) {
            $post_thumbnail_img = wp_get_attachment_image_src($post_thumbnail_id, 'thumbnail');
            echo '<img src="' . esc_url($post_thumbnail_img[0]) . '" width="80" />';
        } else {
            echo esc_html__('--', 'snn');
        }
    }
}

function snn_remove_thumbnail_column_for_product($columns) {
    if (isset($columns['post_thumbnail'])) {
        unset($columns['post_thumbnail']);
    }
    return $columns;
}
add_filter('manage_edit-product_columns', 'snn_remove_thumbnail_column_for_product', 20);
