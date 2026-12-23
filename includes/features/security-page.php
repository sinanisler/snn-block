<?php
/**
 * SNN Settings → Security Settings. "Login and forms" comes from login/, "Website" from the small files required here:
 * each adds its own field to snn_security_main_section. All of them share the option snn_security_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SNN_PATH . 'includes/features/login/login.php';
require_once SNN_PATH . 'includes/features/disable-xmlrpc.php';
require_once SNN_PATH . 'includes/features/disable-wp-json-if-not-logged-in.php';
require_once SNN_PATH . 'includes/features/disable-file-editing.php';
require_once SNN_PATH . 'includes/features/remove-rss.php';
require_once SNN_PATH . 'includes/features/remove-wp-version.php';
require_once SNN_PATH . 'includes/features/disable-bundled-theme-install.php';
require_once SNN_PATH . 'includes/features/login-url-security.php';

add_action( 'admin_menu', function () {
	add_submenu_page( 'snn-settings', __( 'Security Settings', 'snn' ), __( 'Security Settings', 'snn' ), 'manage_options', 'snn-security', 'snn_security_page_callback' );
} );

function snn_security_page_callback() {
	?>
	<div class="wrap snn-security">
		<h1><?php esc_html_e( 'Security Settings', 'snn' ); ?></h1>
		<?php settings_errors(); ?>
		<style>
			.snn-security [type="checkbox"] { width: 18px; height: 18px; margin: 0 10px 0 0; float: left; }
			.snn-security [type="number"] { width: 70px; }
			.snn-security [hidden] { display: none !important; }
			.snn-login-group { margin-top: 12px; padding: 4px 16px 12px; background: #fff; border: 1px solid #e0e0e0; max-width: 720px; }
			.snn-login-group > p { margin: 10px 0 0 !important; }
			.snn-login-group label { display: inline-block; min-width: 110px; font-weight: 600; }
			.snn-login-group .regular-text { max-width: 100%; }
			.snn-login-blocked { margin-top: 12px; }
			.snn-security .is-good { color: #00700f; }
			.snn-security .is-bad { color: #b32d2e; }
			#snn-turnstile-result { margin-left: 8px; line-height: 30px; }
			#snn-turnstile-box:not(:empty) { margin-top: 10px; }
		</style>
		<form method="post" action="options.php">
			<?php
			settings_fields( 'snn_security_settings_group' );
			do_settings_sections( 'snn-security' );
			submit_button();
			?>
		</form>
	</div>
	<?php
}

add_action( 'admin_init', function () {
	register_setting( 'snn_security_settings_group', 'snn_security_options', array( 'type' => 'array', 'sanitize_callback' => array( 'SNN_Login_Admin', 'sanitize' ) ) );
	add_settings_section( 'snn_security_main_section', __( 'Website', 'snn' ), '__return_null', 'snn-security' );
}, 6 );
