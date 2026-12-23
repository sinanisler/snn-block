<?php
/**
 * The check against robots on login, registration, lost password and comments: Cloudflare Turnstile or a simple question.
 * Settings: snn_security_options (captcha_type, turnstile_*). render() draws it, check() is the ONE place that decides.
 *
 * Nobody is locked out by wrong keys: Turnstile starts to refuse only after the keys worked once (the Test button, or
 * any login). Until then, and when Cloudflare refuses the secret key, the screen says that nothing is protected.
 * Emergency: define( 'SNN_DISABLE_CAPTCHA', true ) in wp-config.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Login_Captcha {

	const VERIFY  = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
	const SCRIPT  = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
	const PROVEN  = 'snn_turnstile_ok';
	const PROBLEM = 'snn_turnstile_problem';
	/** How long a question can be answered: long enough for a page from a cache. */
	const MATH_AGE = 12 * HOUR_IN_SECONDS;

	/** Results of this request: a token counts once only, but several hooks may ask. */
	private static $seen = array();

	public static function init() {
		foreach ( array( 'login_form', 'register_form', 'lostpassword_form', 'woocommerce_login_form', 'woocommerce_register_form', 'woocommerce_lostpassword_form' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'render' ) );
		}
		add_filter( 'login_form_middle', array( __CLASS__, 'append' ) );
		add_filter( 'comment_form_field_comment', array( __CLASS__, 'append_guest' ) );

		add_filter( 'authenticate', array( __CLASS__, 'login' ), 90, 3 );
		add_filter( 'registration_errors', array( __CLASS__, 'errors' ) );
		add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'errors' ) );
		add_action( 'lostpassword_post', array( __CLASS__, 'lost_password' ) );
		add_filter( 'preprocess_comment', array( __CLASS__, 'comment' ) );
		add_filter( 'shake_error_codes', function ( $codes ) {
			return array_merge( $codes, array( 'snn_captcha', 'snn_blocked' ) );
		} );
		add_action( 'wp_ajax_snn_turnstile_test', array( __CLASS__, 'ajax_test' ) );
	}

	private static function options() {
		$o = get_option( 'snn_security_options' );
		return is_array( $o ) ? $o : array();
	}

	private static function key( $name ) {
		return trim( (string) ( self::options()[ 'turnstile_' . $name . '_key' ] ?? '' ) );
	}

	private static function pair( $site, $secret ) {
		return md5( $site . '|' . $secret );
	}

	/** none, math, on (Turnstile, checked), untested, incomplete (a key is missing), disabled (wp-config.php). */
	public static function state() {
		$type = self::options()['captcha_type'] ?? 'none';
		if ( 'math' !== $type && 'turnstile' !== $type ) {
			return 'none';
		}
		if ( defined( 'SNN_DISABLE_CAPTCHA' ) && SNN_DISABLE_CAPTCHA ) {
			return 'disabled';
		}
		if ( 'math' === $type ) {
			return 'math';
		}
		if ( '' === self::key( 'site' ) || '' === self::key( 'secret' ) ) {
			return 'incomplete';
		}
		return self::pair( self::key( 'site' ), self::key( 'secret' ) ) === get_option( self::PROVEN ) ? 'on' : 'untested';
	}

	/* What people see */

	public static function render() {
		// The picture on the Login Settings screen needs no answer from Cloudflare.
		$state = isset( $_GET['snn_login_preview'] ) ? 'none' : self::state(); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'math' === $state ) {
			self::render_math();
		} elseif ( 'on' === $state || 'untested' === $state ) {
			self::render_turnstile();
		}
	}

	public static function append( $html ) {
		ob_start();
		self::render();
		return $html . ob_get_clean();
	}

	public static function append_guest( $html ) {
		return is_user_logged_in() ? $html : self::append( $html );
	}

	private static function render_turnstile() {
		$o     = self::options();
		$theme = in_array( $o['turnstile_theme'] ?? '', array( 'light', 'dark' ), true ) ? $o['turnstile_theme'] : 'auto';
		$size  = 'compact' === ( $o['turnstile_size'] ?? '' ) ? 'compact' : 'normal';
		// Only here: no other page of the website contacts Cloudflare.
		wp_enqueue_script( 'cf-turnstile', self::SCRIPT, array(), null, array( 'strategy' => 'defer', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		printf( '<div class="snn-captcha"><div class="cf-turnstile" data-sitekey="%s" data-theme="%s" data-size="%s"></div><p class="snn-captcha-note" role="status"></p></div>', esc_attr( self::key( 'site' ) ), esc_attr( $theme ), esc_attr( $size ) );
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style>.snn-captcha{margin:0 0 16px}.snn-captcha-note:empty{display:none}.snn-captcha-note{margin:6px 0 0}#login .snn-captcha:has([data-size="normal"]){width:300px;margin-left:calc((100% - 300px)/2)}</style>
		<script>
		// Sent before Cloudflare has answered (a password manager is fast): wait for the answer, then send.
		document.addEventListener( 'submit', function ( e ) {
			var form = e.target, box = form.querySelector && form.querySelector( '.snn-captcha .cf-turnstile' );
			var done = function () { var t = form.querySelector( '[name="cf-turnstile-response"]' ); return t && t.value; };
			if ( ! box || done() ) { return; }
			e.preventDefault();
			if ( form.snnWaiting ) { return; }
			form.snnWaiting = true;
			var note = box.parentNode.querySelector( '.snn-captcha-note' ), button = e.submitter, left = 60;
			note.textContent = <?php echo wp_json_encode( __( 'One moment, checking that you are a person…', 'snn' ) ); ?>;
			var timer = setInterval( function () {
				if ( ! done() && --left ) { return; }
				clearInterval( timer );
				form.snnWaiting = false;
				if ( done() ) { note.textContent = ''; form.requestSubmit( button || undefined ); return; }
				note.textContent = <?php echo wp_json_encode( __( 'The check could not be done. Reload the page, or switch off your ad blocker for this page.', 'snn' ) ); ?>;
			}, 250 );
		}, true );
		</script>
		<?php
	}

	/** A plain question: works without JavaScript and with a screen reader. The answer itself is never in the page. */
	private static function render_math() {
		$a    = random_int( 1, 9 );
		$b    = random_int( 1, 9 );
		$base = time() . '.' . wp_generate_password( 16, false );
		$id   = wp_unique_id( 'snn-math-' );
		printf(
			'<p class="snn-captcha"><label for="%1$s">%2$s</label> <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="2" autocomplete="off" required class="input" name="snn_math" id="%1$s"><input type="hidden" name="snn_math_id" value="%3$s"></p><p style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="snn_hp" value="" tabindex="-1" autocomplete="off"></p>',
			esc_attr( $id ),
			/* translators: two numbers */
			esc_html( sprintf( __( 'What is %1$d + %2$d?', 'snn' ), $a, $b ) ),
			esc_attr( $base . '.' . self::sign( $base, $a + $b ) )
		);
	}

	private static function sign( $base, $answer ) {
		return wp_hash( 'snn_math|' . $base . '|' . (int) $answer, 'nonce' );
	}

	/* The decision */

	/** true, or a WP_Error that says what to do. $login: a login, where an outage of Cloudflare must not lock the owner out. */
	public static function check( $login = false ) {
		$state = self::state();
		if ( 'math' === $state ) {
			return self::check_math();
		}
		if ( 'on' !== $state && 'untested' !== $state ) {
			return true;
		}
		$token  = is_string( $_POST['cf-turnstile-response'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$answer = '' === $token ? 'missing' : self::ask( self::key( 'secret' ), $token );
		if ( 'ok' === $answer ) {
			if ( 'untested' === $state ) {
				self::proven( self::key( 'site' ), self::key( 'secret' ) );
			}
			return true;
		}
		if ( 'secret' === $answer ) {
			delete_option( self::PROVEN );
			update_option( self::PROBLEM, 'secret' );
			return true;
		}
		if ( 'untested' === $state || ( 'offline' === $answer && $login ) ) {
			return true;
		}
		return self::error( 'offline' === $answer ? __( 'The check against robots is not available right now. Please try again in a few minutes.', 'snn' ) : __( 'Please confirm that you are a person, then try again.', 'snn' ) );
	}

	private static function error( $text ) {
		return new WP_Error( 'snn_captcha', '<strong>' . esc_html__( 'Error:', 'snn' ) . '</strong> ' . esc_html( $text ) );
	}

	private static function check_math() {
		$get    = function ( $name ) {
			return is_string( $_POST[ $name ] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		};
		$id     = $get( 'snn_math_id' );
		$answer = $get( 'snn_math' );
		if ( isset( self::$seen[ $id . $answer ] ) ) {
			return true;
		}
		$p = explode( '.', $id );
		if ( 3 !== count( $p ) || '' !== $get( 'snn_hp' ) || ! ctype_digit( $answer ) || ! ctype_digit( $p[0] ) || strlen( $p[1] ) > 32 || ! hash_equals( self::sign( $p[0] . '.' . $p[1], $answer ), $p[2] ) ) {
			return self::error( __( 'The answer to the question is not right. Please try again.', 'snn' ) );
		}
		$used = 'snn_math_' . $p[1];
		if ( time() - (int) $p[0] > self::MATH_AGE || (int) $p[0] > time() + 60 || get_transient( $used ) ) {
			return self::error( __( 'This question is no longer valid. Please answer the new one.', 'snn' ) );
		}
		set_transient( $used, 1, self::MATH_AGE );
		self::$seen[ $id . $answer ] = 1;
		return true;
	}

	/** Asks Cloudflare: ok, invalid, secret (the secret key is wrong) or offline. */
	private static function ask( $secret, $token ) {
		$memo = md5( $secret . '|' . $token );
		if ( ! isset( self::$seen[ $memo ] ) ) {
			$r    = wp_remote_post( apply_filters( 'snn_turnstile_verify_url', self::VERIFY ), array( 'timeout' => 8, 'body' => array( 'secret' => $secret, 'response' => $token, 'remoteip' => SNN_Login_Limit::client_ip() ) ) );
			$body = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
			if ( ! is_array( $body ) || ! isset( $body['success'] ) ) {
				$answer = 'offline';
			} elseif ( true === $body['success'] ) {
				$answer = 'ok';
			} else {
				$codes  = (array) ( $body['error-codes'] ?? array() );
				$answer = array_intersect( $codes, array( 'invalid-input-secret', 'missing-input-secret' ) ) ? 'secret' : ( in_array( 'internal-error', $codes, true ) ? 'offline' : 'invalid' );
			}
			self::$seen[ $memo ] = $answer;
		}
		return self::$seen[ $memo ];
	}

	private static function proven( $site, $secret ) {
		update_option( self::PROVEN, self::pair( $site, $secret ) );
		delete_option( self::PROBLEM );
	}

	/* Where it is asked */

	/** Every login with a password, whatever form it comes from. */
	public static function login( $user, $username, $password ) {
		if ( '' === (string) $username || '' === (string) $password || did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}
		$ask = ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_cron();
		if ( ! apply_filters( 'snn_captcha_on_login', $ask, $username ) ) {
			return $user;
		}
		$ok = self::check( true );
		return is_wp_error( $ok ) ? $ok : $user;
	}

	public static function errors( $errors ) {
		$ok = self::check();
		if ( is_wp_error( $ok ) && is_wp_error( $errors ) ) {
			$errors->add( 'snn_captcha', $ok->get_error_message() );
		}
		return $errors;
	}

	public static function lost_password( $errors ) {
		// "Send password reset" in the user list has no form of its own.
		if ( ! current_user_can( 'edit_users' ) ) {
			self::errors( $errors );
		}
	}

	public static function comment( $data ) {
		if ( is_user_logged_in() || in_array( $data['comment_type'] ?? '', array( 'pingback', 'trackback' ), true ) ) {
			return $data;
		}
		$ok = self::check();
		if ( is_wp_error( $ok ) ) {
			wp_die( $ok->get_error_message(), esc_html__( 'Comment', 'snn' ), array( 'response' => 403, 'back_link' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		return $data;
	}

	/** The Test button: a token made with the keys in the form (an empty secret is the saved one). */
	public static function ajax_test() {
		check_ajax_referer( 'snn_turnstile_test', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( '', 403 );
		}
		$get    = function ( $name ) {
			return trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		};
		$site   = $get( 'site' );
		$secret = '' !== $get( 'secret' ) ? $get( 'secret' ) : self::key( 'secret' );
		if ( '' === $site || '' === $secret ) {
			wp_send_json_error( __( 'Enter both keys first.', 'snn' ) );
		}
		$answer = self::ask( $secret, $get( 'token' ) );
		if ( 'ok' === $answer ) {
			self::proven( $site, $secret );
			$saved = $site === self::key( 'site' ) && $secret === self::key( 'secret' ) && 'turnstile' === ( self::options()['captcha_type'] ?? '' );
			wp_send_json_success( $saved ? __( 'Both keys work. The forms are protected.', 'snn' ) : __( 'Both keys work. Save the changes to protect the forms.', 'snn' ) );
		}
		$text = array(
			'secret'  => __( 'Cloudflare does not know this secret key. Copy it again.', 'snn' ),
			'invalid' => __( 'The two keys do not belong together. Copy both from the same widget.', 'snn' ),
			'offline' => __( 'This server cannot reach Cloudflare. Ask your host if outgoing connections are blocked.', 'snn' ),
		);
		wp_send_json_error( $text[ $answer ] );
	}
}
