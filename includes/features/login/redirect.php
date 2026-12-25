<?php
/**
 * Where people go after logging in. Someone who opened a link and had to log in goes on to that page; without one,
 * WordPress asks for the dashboard, and only then this address holds. Option ls_login_redirect_url, field on the Security
 * page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', fn() => register_setting( 'snn_security_settings_group', 'ls_login_redirect_url', array( 'sanitize_callback' => 'esc_url_raw' ) ) );
add_filter( 'login_redirect', 'ls_login_redirect', 10, 3 );

function ls_login_redirect( $redirect_to, $request_redirect_to, $user ) {
	$url    = get_option( 'ls_login_redirect_url' );
	$wanted = untrailingslashit( (string) $request_redirect_to );
	if ( ! $url || is_wp_error( $user ) || ( '' !== $wanted && untrailingslashit( admin_url() ) !== $wanted && 'wp-admin' !== trim( $wanted, '/' ) ) ) {
		return $redirect_to;
	}
	return esc_url_raw( $url );
}

function snn_login_redirect_field() {
	?>
	<h2><label for="ls_login_redirect_url"><?php esc_html_e( 'After logging in', 'snn' ); ?></label></h2>
	<p><?php esc_html_e( 'An address on this website. People who opened a link to a certain page still get there. Leave empty for the dashboard.', 'snn' ); ?></p>
	<div class="snn-seo-field"><input type="text" id="ls_login_redirect_url" name="ls_login_redirect_url" value="<?php echo esc_attr( (string) get_option( 'ls_login_redirect_url', '' ) ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"></div>
	<?php
}
