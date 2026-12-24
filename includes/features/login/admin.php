<?php
/**
 * The part "Login" of SNN Settings → Security Settings (../security-page.php), and the cleaning of the option snn_security_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Login_Admin {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'migrate' ), 4 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** Older settings and lists. The old blocks may hold addresses of a proxy, so they are dropped. */
	public static function migrate() {
		foreach ( array( 'snn_blocked_ips', 'snn_failed_login_attempts' ) as $old ) {
			if ( false !== get_option( $old ) ) {
				delete_option( $old );
			}
		}
		$o = get_option( 'snn_security_options', array() );
		if ( is_array( $o ) && ! isset( $o['captcha_type'] ) ) {
			$o['captcha_type'] = empty( $o['enable_math_captcha'] ) ? 'none' : 'math';
			update_option( 'snn_security_options', $o );
		}
	}

	/** Runs on every save of the option; giving it its own result changes nothing. */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$old = get_option( 'snn_security_options' );
		$old = is_array( $old ) ? $old : array();
		$one = function ( $key, array $allowed ) use ( &$in ) {
			$in[ $key ] = in_array( $in[ $key ] ?? '', $allowed, true ) ? $in[ $key ] : $allowed[0];
		};
		$one( 'captcha_type', array( 'none', 'math', 'turnstile' ) );
		$one( 'turnstile_theme', array( 'auto', 'light', 'dark' ) );
		$one( 'turnstile_size', array( 'normal', 'compact' ) );
		$in['turnstile_site_key']   = trim( sanitize_text_field( $in['turnstile_site_key'] ?? '' ) );
		$secret                     = trim( sanitize_text_field( $in['turnstile_secret_key'] ?? '' ) );
		// The saved secret is never shown: an empty field keeps it.
		$in['turnstile_secret_key'] = '' === $secret && '' !== $in['turnstile_site_key'] ? (string) ( $old['turnstile_secret_key'] ?? '' ) : $secret;
		$in['max_login_attempts']   = min( 100, max( 1, (int) ( $in['max_login_attempts'] ?? 5 ) ) );
		$in['login_reset_time']     = min( 720, max( 1, (int) ( $in['login_reset_time'] ?? 24 ) ) );

		if ( isset( $in['custom_login_slug'] ) ) {
			$slug = trim( preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $in['custom_login_slug'] ) ), '-' );
			$why  = empty( $in['enable_custom_login_url'] ) || ! function_exists( 'snn_custom_login_problem' ) ? '' : snn_custom_login_problem( $slug );
			if ( '' !== $why ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( 'snn_security_options', 'snn_login_slug', $why );
				}
				$slug = (string) ( $old['custom_login_slug'] ?? '' );
				if ( '' === $slug || '' !== snn_custom_login_problem( $slug ) ) {
					unset( $in['enable_custom_login_url'] );
				}
			}
			$in['custom_login_slug'] = '' !== $slug ? $slug : 'snn';
		}
		return $in;
	}

	/** Says so when the check is chosen but does nothing. */
	public static function notice() {
		$screen = get_current_screen();
		$here   = $screen && false !== strpos( $screen->id, 'snn-security' );
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ( 'dashboard' !== $screen->id && ! $here ) ) {
			return;
		}
		$text = self::problem();
		if ( '' !== $text ) {
			printf( '<div class="notice notice-warning"><p><strong>%s</strong> %s%s</p></div>', esc_html__( 'Turnstile does not protect your forms yet.', 'snn' ), esc_html( $text ), $here ? '' : ' <a href="' . esc_url( admin_url( 'admin.php?page=snn-security' ) ) . '">' . esc_html__( 'Security Settings', 'snn' ) . '</a>' );
		}
	}

	private static function problem() {
		$state = SNN_Login_Captcha::state();
		if ( 'incomplete' === $state ) {
			return __( 'Enter both keys.', 'snn' );
		}
		if ( 'untested' === $state ) {
			return 'secret' === get_option( SNN_Login_Captcha::PROBLEM ) ? __( 'Cloudflare refuses the secret key. Copy it again, then press Test the keys.', 'snn' ) : __( 'Press Test the keys once. Until then nobody is refused, so wrong keys cannot lock you out.', 'snn' );
		}
		return '';
	}

	public static function captcha() {
		$o     = get_option( 'snn_security_options', array() );
		$type  = $o['captcha_type'] ?? 'none';
		$js    = 'includes/features/login/assets/admin.js';
		$pick  = function ( $name, $label, array $choices ) use ( $o ) {
			$id = 'snn_turnstile_' . $name;
			echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $id ) . '" name="snn_security_options[turnstile_' . esc_attr( $name ) . ']">';
			foreach ( $choices as $value => $text ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $o[ 'turnstile_' . $name ] ?? '', $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select></p>';
		};
		wp_enqueue_script( 'snn-login-admin', SNN_URL . $js, array( 'jquery' ), (string) filemtime( SNN_PATH . $js ), true );
		wp_localize_script( 'snn-login-admin', 'snnLogin', array(
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'snn_turnstile_test' ),
			'script' => SNN_Login_Captcha::SCRIPT,
			'both'   => __( 'Enter both keys first.', 'snn' ),
			'wait'   => __( 'Asking Cloudflare…', 'snn' ),
			'site'   => __( 'Cloudflare does not accept the site key for this address. Check the key, and that this domain is in the list of the widget.', 'snn' ),
			'load'   => __( 'Cloudflare could not be loaded. Switch off your ad blocker for this page and try again.', 'snn' ),
		) );
		?>
		<select name="snn_security_options[captcha_type]" id="snn_captcha_type">
			<option value="none" <?php selected( $type, 'none' ); ?>><?php esc_html_e( 'Off', 'snn' ); ?></option>
			<option value="turnstile" <?php selected( $type, 'turnstile' ); ?>><?php esc_html_e( 'Cloudflare Turnstile (recommended)', 'snn' ); ?></option>
			<option value="math" <?php selected( $type, 'math' ); ?>><?php esc_html_e( 'Simple question (4 + 7)', 'snn' ); ?></option>
		</select>
		<p class="description" data-captcha="math"><?php esc_html_e( 'Needs no service. It stops simple robots only; combine it with the limit below.', 'snn' ); ?></p>
		<div class="snn-login-group" data-captcha="turnstile">
			<p><label for="snn_turnstile_site_key"><?php esc_html_e( 'Site key', 'snn' ); ?></label>
				<input type="text" class="regular-text code" id="snn_turnstile_site_key" name="snn_security_options[turnstile_site_key]" value="<?php echo esc_attr( $o['turnstile_site_key'] ?? '' ); ?>" autocomplete="off" spellcheck="false"></p>
			<p><label for="snn_turnstile_secret_key"><?php esc_html_e( 'Secret key', 'snn' ); ?></label>
				<input type="password" class="regular-text code" id="snn_turnstile_secret_key" name="snn_security_options[turnstile_secret_key]" value="" autocomplete="new-password" data-saved="<?php echo empty( $o['turnstile_secret_key'] ) ? '' : '1'; ?>" placeholder="<?php echo empty( $o['turnstile_secret_key'] ) ? '' : esc_attr__( 'Saved. Enter a new one to replace it.', 'snn' ); ?>"></p>
			<?php
			$pick( 'theme', __( 'Colours', 'snn' ), array( 'auto' => __( 'As the visitor has set', 'snn' ), 'light' => __( 'Light', 'snn' ), 'dark' => __( 'Dark', 'snn' ) ) );
			$pick( 'size', __( 'Size', 'snn' ), array( 'normal' => __( 'Normal', 'snn' ), 'compact' => __( 'Compact', 'snn' ) ) );
			?>
			<p><button type="button" class="button" id="snn-turnstile-test"><?php esc_html_e( 'Test the keys', 'snn' ); ?></button>
				<span id="snn-turnstile-result" role="status"><?php echo 'on' === SNN_Login_Captcha::state() ? '<span class="is-good">' . esc_html__( 'Working. The forms are protected.', 'snn' ) . '</span>' : esc_html( self::problem() ); ?></span></p>
			<div id="snn-turnstile-box"></div>
			<p class="description"><?php
				/* translators: %s: link */
				printf( esc_html__( 'Make a widget at %s, add your domain and copy its two keys. Only pages with such a form contact Cloudflare; mention it in your privacy policy.', 'snn' ), '<a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener">dash.cloudflare.com</a>' );
			?></p>
		</div>
		<?php if ( defined( 'SNN_DISABLE_CAPTCHA' ) && SNN_DISABLE_CAPTCHA ) : ?>
			<p><strong><?php esc_html_e( 'Switched off by SNN_DISABLE_CAPTCHA in wp-config.php.', 'snn' ); ?></strong></p>
		<?php else : ?>
			<p class="description" data-captcha="turnstile math"><?php esc_html_e( 'Locked out? Add this line to wp-config.php:', 'snn' ); ?> <code>define( 'SNN_DISABLE_CAPTCHA', true );</code></p>
		<?php
		endif;
	}

	public static function limit() {
		$o       = get_option( 'snn_security_options', array() );
		$blocked = SNN_Login_Limit::blocked();
		$url     = wp_nonce_url( admin_url( 'admin-post.php?action=snn_unblock' ), 'snn_unblock' );
		$number  = function ( $key, $value, $max, $label ) {
			return sprintf( '<input type="number" name="snn_security_options[%s]" value="%d" min="1" max="%d" aria-label="%s">', esc_attr( $key ), $value, $max, esc_attr( $label ) );
		};
		?>
		<label class="snn-seo-switch"><input type="checkbox" class="snn-seo-toggle" id="snn_enable_limit_login" name="snn_security_options[enable_limit_login]" value="1" <?php checked( ! empty( $o['enable_limit_login'] ) ); ?>><span><b><?php esc_html_e( 'Limit wrong passwords', 'snn' ); ?></b><em><?php esc_html_e( 'Stops an address after too many tries, in every login form.', 'snn' ); ?></em></span></label>
		<div class="snn-login-group" data-limit>
			<p><?php
				// phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $number.
				printf( esc_html__( 'After %1$s wrong passwords, for %2$s hours', 'snn' ), $number( 'max_login_attempts', SNN_Login_Limit::tries(), 100, __( 'Wrong passwords', 'snn' ) ), $number( 'login_reset_time', SNN_Login_Limit::hours(), 720, __( 'Hours', 'snn' ) ) );
			?></p>
			<p class="description"><?php
				/* translators: %s: an IP address */
				printf( esc_html__( 'Your address is seen as %s. Addresses are deleted when this time is over.', 'snn' ), '<code>' . esc_html( SNN_Login_Limit::client_ip() ) . '</code>' );
			?></p>
			<?php if ( $blocked ) : ?>
				<table class="snn-login-blocked"><thead><tr><th><?php esc_html_e( 'Blocked address', 'snn' ); ?></th><th><?php esc_html_e( 'Wrong passwords', 'snn' ); ?></th><th><?php esc_html_e( 'Last try', 'snn' ); ?></th><th><?php esc_html_e( 'Free again in', 'snn' ); ?></th><th><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Unblock all', 'snn' ); ?></a></th></tr></thead><tbody>
				<?php foreach ( array_slice( $blocked, 0, 100, true ) as $id => $row ) : ?>
					<tr><td><code><?php echo esc_html( $id ); ?></code></td><td><?php echo (int) $row['n']; ?></td><td><?php
						/* translators: %s: a time such as "3 hours" */
						echo esc_html( sprintf( __( '%s ago', 'snn' ), human_time_diff( $row['t'] ) ) );
					?></td><td><?php echo esc_html( human_time_diff( time(), $row['b'] ) ); ?></td><td><a href="<?php echo esc_url( add_query_arg( 'address', rawurlencode( $id ), $url ) ); ?>"><?php esc_html_e( 'Unblock', 'snn' ); ?></a></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<?php if ( count( $blocked ) > 100 ) : ?>
					<p class="description"><?php printf( esc_html__( 'The first 100 of %d.', 'snn' ), count( $blocked ) ); ?></p>
				<?php endif; ?>
			<?php elseif ( SNN_Login_Limit::on() ) : ?>
				<p><?php esc_html_e( 'Nobody is blocked.', 'snn' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The hidden login address (../login-url-security.php). */
	public static function address() {
		$on   = snn_custom_login_is_enabled();
		$slug = snn_custom_login_get_slug();
		$home = trailingslashit( home_url() );
		?>
		<label class="snn-seo-switch"><input type="checkbox" class="snn-seo-toggle" id="snn_enable_custom_login_url" name="snn_security_options[enable_custom_login_url]" value="1" <?php checked( $on ); ?>><span><b><?php esc_html_e( 'Hidden login address', 'snn' ); ?></b><em><?php esc_html_e( 'The login moves to an address of your own. /wp-login.php and /wp-admin then lead visitors to the home page.', 'snn' ); ?></em></span></label>
		<div class="snn-login-group" id="snn_custom_login_slug_wrap" data-address>
			<p class="snn-sec-slug"><label for="snn_custom_login_slug"><?php esc_html_e( 'Address', 'snn' ); ?></label><span><?php echo esc_html( $home ); ?></span><input type="text" id="snn_custom_login_slug" name="snn_security_options[custom_login_slug]" value="<?php echo esc_attr( $slug ); ?>" placeholder="snn" autocomplete="off" spellcheck="false"></p>
			<p class="snn-seo-soft"><?php esc_html_e( 'Small letters, numbers and dashes. Choose something nobody guesses, and bookmark it.', 'snn' ); ?></p>
			<?php if ( $on ) : ?>
				<p><?php
					/* translators: %s: link */
					printf( esc_html__( 'Your login is at %s', 'snn' ), '<a href="' . esc_url( $home . $slug . '/' ) . '" target="_blank" rel="noopener">' . esc_html( $home . $slug . '/' ) . '</a>' );
				?></p>
			<?php endif; ?>
			<p class="snn-seo-soft"><?php esc_html_e( 'Locked out? Add this line to wp-config.php:', 'snn' ); ?> <code>define( 'SNN_DISABLE_CUSTOM_LOGIN', true );</code></p>
		</div>
		<?php
	}
}
