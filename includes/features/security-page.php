<?php
/**
 * SNN Settings → Security Settings. This file draws the page: what is on, what is open, and four groups of switches. What
 * each switch does is in the small files loaded here and in login/. All of them share the option snn_security_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function snn_security_on( $name ) {
	$o = get_option( 'snn_security_options' );
	return is_array( $o ) && ! empty( $o[ $name ] );
}

foreach ( array( 'login/login', 'login/redirect', 'disable-xmlrpc', 'disable-wp-json-if-not-logged-in', 'disable-file-editing', 'remove-rss', 'remove-wp-version', 'disable-bundled-theme-install', 'security-headers', 'login-url-security' ) as $snn_file ) {
	require_once SNN_PATH . 'includes/features/' . $snn_file . '.php';
}
unset( $snn_file );

class SNN_Security_Page {

	const PAGE = 'snn-security';
	/** What suits every website: "Switch on what is recommended". */
	const GOOD = array( 'enable_limit_login', 'hide_user_names', 'disable_xmlrpc', 'disable_file_edit' );

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Security Settings', 'snn' ), __( 'Security Settings', 'snn' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
		} );
		add_action( 'admin_init', function () {
			register_setting( 'snn_security_settings_group', 'snn_security_options', array( 'type' => 'array', 'sanitize_callback' => array( 'SNN_Login_Admin', 'sanitize' ) ) );
		}, 6 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_snn_rest_addresses', array( __CLASS__, 'addresses' ) );
	}

	public static function assets() {
		if ( self::PAGE !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$url = fn( $file ) => array( SNN_URL . 'includes/features/' . $file, (string) filemtime( SNN_PATH . 'includes/features/' . $file ) );
		$css = $url( 'seo/assets/admin.css' );
		$own = $url( 'login/assets/security.css' );
		$js  = $url( 'login/assets/security.js' );
		wp_enqueue_style( 'snn-security-shared', $css[0], array(), $css[1] );
		wp_enqueue_style( 'snn-security', $own[0], array( 'snn-security-shared' ), $own[1] );
		wp_enqueue_script( 'snn-security', $js[0], array(), $js[1], true );
		wp_localize_script( 'snn-security', 'snnSecurity', array(
			'ajax'  => admin_url( 'admin-ajax.php?action=snn_rest_addresses&_wpnonce=' . wp_create_nonce( 'snn_rest_addresses' ) ),
			'good'  => self::GOOD,
			'none'  => __( 'Nothing found.', 'snn' ),
			/* translators: %d: number of addresses */
			'more'  => __( 'and %d more: type more to narrow it down', 'snn' ),
			'block' => __( 'Block', 'snn' ),
			'free'  => __( 'Open again', 'snn' ),
			'dirty' => __( 'Not saved yet', 'snn' ),
		) );
	}

	/** All REST addresses, for the search. */
	public static function addresses() {
		check_ajax_referer( 'snn_rest_addresses' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( '', 403 );
		}
		wp_send_json_success( array_values( array_filter( array_keys( rest_get_server()->get_routes() ), fn( $r ) => '/' !== $r ) ) );
	}

	/**
	 * The state of things, worst first: array( good, bad or soft; text; where to go ). Only what is known for sure.
	 */
	public static function checks() {
		$out     = array();
		$add     = function ( $state, $text, $to = '', $label = '' ) use ( &$out ) {
			$out[] = array( $state, $text, $to, $label );
		};
		$captcha = SNN_Login_Captcha::state();
		$blocked = count( SNN_Login_Limit::blocked() );
		if ( SNN_Login_Limit::on() ) {
			$add( 'good', $blocked ? sprintf( /* translators: %d: number */ _n( 'Wrong passwords are limited. %d address is blocked now.', 'Wrong passwords are limited. %d addresses are blocked now.', $blocked, 'snn' ), $blocked ) : __( 'Wrong passwords are limited.', 'snn' ), $blocked ? '#snn-limit' : '', __( 'Show', 'snn' ) );
		} else {
			$add( 'bad', __( 'Passwords can be tried without end.', 'snn' ), '#snn-limit' );
		}
		if ( 'on' === $captcha || 'math' === $captcha ) {
			$add( 'good', 'on' === $captcha ? __( 'Turnstile checks logins and forms.', 'snn' ) : __( 'A simple question checks logins and forms.', 'snn' ) );
		} elseif ( in_array( $captcha, array( 'untested', 'incomplete' ), true ) ) {
			$add( 'bad', __( 'Turnstile is chosen, but does nothing yet.', 'snn' ), '#snn_captcha_type' );
		} else {
			$add( 'soft', __( 'Nothing checks logins and forms for robots.', 'snn' ), '#snn_captcha_type' );
		}
		snn_security_on( 'hide_user_names' ) ? $add( 'good', __( 'User names are hidden.', 'snn' ) ) : $add( 'bad', __( 'Visitors can look up user names. That is half of a login.', 'snn' ), '#snn-hide_user_names' );
		snn_security_on( 'disable_xmlrpc' ) ? $add( 'good', __( 'XML-RPC is closed.', 'snn' ) ) : $add( 'bad', __( 'XML-RPC is open. Robots use it to try passwords.', 'snn' ), '#snn-disable_xmlrpc' );
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$add( 'bad', __( 'Theme and plugin files can be edited in the admin area.', 'snn' ), '#snn-disable_file_edit' );
		}
		if ( function_exists( 'snn_custom_login_is_enabled' ) && snn_custom_login_is_enabled() ) {
			$add( 'good', sprintf( /* translators: %s: address */ __( 'The login is hidden at %s.', 'snn' ), '/' . snn_custom_login_get_slug() . '/' ) );
		}
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			$add( 'bad', __( 'The website does not use https. Passwords travel in readable form.', 'snn' ), admin_url( 'options-general.php' ), __( 'Settings', 'snn' ) );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			$add( 'bad', __( 'PHP errors are shown to visitors (WP_DEBUG_DISPLAY in wp-config.php).', 'snn' ) );
		}
		if ( username_exists( 'admin' ) ) {
			$add( 'soft', __( 'There is a user called “admin”, the first name robots try.', 'snn' ), admin_url( 'users.php?s=admin' ), __( 'Users', 'snn' ) );
		}
		$updates = wp_get_update_data()['counts']['total'] ?? 0;
		if ( $updates && current_user_can( 'update_core' ) ) {
			$add( 'soft', sprintf( /* translators: %d: number */ _n( '%d update is waiting.', '%d updates are waiting.', $updates, 'snn' ), $updates ), admin_url( 'update-core.php' ), __( 'Updates', 'snn' ) );
		}
		$order = array( 'bad' => 0, 'soft' => 1, 'good' => 2 );
		usort( $out, fn( $a, $b ) => $order[ $a[0] ] <=> $order[ $b[0] ] );
		return $out;
	}

	private static function toggle( $name, $label, $note ) {
		printf(
			'<label class="snn-seo-switch" id="snn-%1$s"><input type="checkbox" class="snn-seo-toggle" name="snn_security_options[%1$s]" value="1"%2$s><span><b>%3$s</b><em>%4$s</em></span></label>',
			esc_attr( $name ),
			checked( snn_security_on( $name ), true, false ),
			esc_html( $label ),
			esc_html( $note )
		);
	}

	public static function page() {
		$checks = self::checks();
		$open   = count( array_filter( $checks, fn( $c ) => 'bad' === $c[0] ) );
		$lacks  = array_filter( self::GOOD, fn( $name ) => ! snn_security_on( $name ) );
		$o      = (array) get_option( 'snn_security_options', array() );
		?>
		<div class="wrap snn-seo snn-security">
			<h1><?php esc_html_e( 'Security Settings', 'snn' ); ?></h1>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>
			<section class="snn-seo-card snn-sec-state">
				<h2><?php echo esc_html( $open ? sprintf( /* translators: %d: number */ _n( '%d thing is open', '%d things are open', $open, 'snn' ), $open ) : __( 'Nothing important is open', 'snn' ) ); ?></h2>
				<ul>
					<?php foreach ( $checks as $c ) : ?>
						<li class="is-<?php echo esc_attr( $c[0] ); ?>"><span class="screen-reader-text"><?php echo esc_html( 'good' === $c[0] ? __( 'Good:', 'snn' ) : ( 'bad' === $c[0] ? __( 'Open:', 'snn' ) : __( 'Hint:', 'snn' ) ) ); ?></span><span><?php echo esc_html( $c[1] ); ?></span><?php echo $c[2] ? '<a href="' . esc_url( $c[2] ) . '">' . esc_html( $c[3] ? $c[3] : __( 'Go there', 'snn' ) ) . '</a>' : ''; ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $lacks ) : ?>
					<p><button type="button" class="button button-primary" id="snn-sec-good"><?php esc_html_e( 'Switch on what is recommended', 'snn' ); ?></button> <span class="snn-seo-soft"><?php esc_html_e( 'Limit, user names, XML-RPC, file editing. Then save.', 'snn' ); ?></span></p>
				<?php endif; ?>
			</section>
			<form method="post" action="options.php" id="snn-sec-form">
				<?php settings_fields( 'snn_security_settings_group' ); ?>
				<h2 class="snn-sec-group"><?php esc_html_e( 'Login', 'snn' ); ?></h2>
				<section class="snn-seo-card"><h2><label for="snn_captcha_type"><?php esc_html_e( 'Check against robots', 'snn' ); ?></label></h2><p><?php esc_html_e( 'For login, registration, lost password and comments, also in WooCommerce.', 'snn' ); ?></p><?php SNN_Login_Admin::captcha(); ?></section>
				<section class="snn-seo-card" id="snn-limit"><?php SNN_Login_Admin::limit(); ?></section>
				<?php if ( function_exists( 'snn_custom_login_is_enabled' ) ) : ?>
					<section class="snn-seo-card"><?php SNN_Login_Admin::address(); ?></section>
				<?php endif; ?>
				<section class="snn-seo-card"><?php snn_login_redirect_field(); ?></section>
				<?php if ( snn_feature_enabled( 'snn-admin-design' ) ) : ?>
					<p class="snn-seo-soft"><a href="<?php echo esc_url( admin_url( 'admin.php?page=snn-admin-design#login' ) ); ?>"><?php esc_html_e( 'Logo, colours and picture of the login page: Admin Design', 'snn' ); ?></a></p>
				<?php endif; ?>
				<h2 class="snn-sec-group"><?php esc_html_e( 'Visitors and robots', 'snn' ); ?></h2>
				<section class="snn-seo-card">
					<?php
					self::toggle( 'hide_user_names', __( 'Hide user names', 'snn' ), __( 'Closes the user list, ?author=1, the author in link previews and in feeds. An author page your website links to still shows its author.', 'snn' ) );
					self::toggle( 'disable_xmlrpc', __( 'Close XML-RPC', 'snn' ), __( 'An old way in for apps. Jetpack needs it; the block editor and the REST API do not.', 'snn' ) );
					self::rest( (array) ( $o['disabled_rest_endpoints'] ?? array() ) );
					?>
				</section>
				<h2 class="snn-sec-group"><?php esc_html_e( 'Website', 'snn' ); ?></h2>
				<section class="snn-seo-card">
					<?php
					self::toggle( 'disable_file_edit', __( 'Block file editing in the admin area', 'snn' ), __( 'Somebody who gets in cannot change theme and plugin files there.', 'snn' ) );
					self::toggle( 'security_headers', __( 'Send security headers', 'snn' ), __( 'With them other websites cannot show yours in a frame, files are not misread, and camera and microphone stay off. Leave it off if your pages are embedded elsewhere.', 'snn' ) );
					self::toggle( 'disable_bundled_theme_install', __( 'Skip new default themes with updates', 'snn' ), __( 'Less to keep up to date.', 'snn' ) );
					?>
				</section>
				<h2 class="snn-sec-group"><?php esc_html_e( 'Privacy and speed', 'snn' ); ?></h2>
				<section class="snn-seo-card">
					<?php
					self::toggle( 'disable_gravatar', __( 'Block pictures from Gravatar', 'snn' ), __( 'Gravatar (USA) would get the visitor’s IP address and a code made from the mail address.', 'snn' ) );
					self::toggle( 'disable_wp_emojicons', __( 'Remove the emoji script', 'snn' ), __( 'Browsers draw emojis themselves. One script less on every page.', 'snn' ) );
					self::toggle( 'remove_rss', __( 'Remove feed links from the page', 'snn' ), __( 'The feeds themselves still work.', 'snn' ) );
					?>
				</section>
				<div class="snn-seo-save"><span></span><?php submit_button( __( 'Save Changes', 'snn' ), 'primary', 'submit', false ); ?></div>
			</form>
		</div>
		<?php
	}

	/** Single REST addresses, for experts. The blocked ones are in the form; the search finds the others. */
	private static function rest( array $blocked ) {
		$blocked = array_values( array_filter( $blocked, 'is_string' ) );
		?>
		<details class="snn-sec-rest"><summary><?php
			/* translators: %d: number */
			echo esc_html( sprintf( __( 'For experts: close single REST addresses (%d closed)', 'snn' ), count( $blocked ) ) );
		?></summary>
			<p class="snn-seo-soft"><?php esc_html_e( 'Only for visitors; logged-in people keep their access. Forms, the shop and other plugins may need these addresses.', 'snn' ); ?></p>
			<ul id="snn-sec-closed"><?php foreach ( $blocked as $route ) : ?><li><code><?php echo esc_html( $route ); ?></code><input type="hidden" name="snn_security_options[disabled_rest_endpoints][]" value="<?php echo esc_attr( $route ); ?>"><button type="button" class="button-link"><?php esc_html_e( 'Open again', 'snn' ); ?></button></li><?php endforeach; ?></ul>
			<input type="search" id="snn-endpoint-search" placeholder="<?php esc_attr_e( 'Search, for example wc/store', 'snn' ); ?>" aria-label="<?php esc_attr_e( 'Search addresses', 'snn' ); ?>">
			<ul id="snn-sec-found" aria-live="polite"></ul>
		</details>
		<?php
	}
}

SNN_Security_Page::init();
