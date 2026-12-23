<?php
/**
 * One look for the plain mails of WordPress and of forms (option snn_mail_customizer_settings, off by default).
 * It is put around the mail after WordPress has filled the mailer, so the plain text stays in the mail as its second
 * version. Mails that bring a design of their own (WooCommerce, newsletters) are left alone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Mail_Template {

	const OPTION = 'snn_mail_customizer_settings';
	const COLORS = array( 'body_bg_color' => '#f4f4f4', 'content_bg_color' => '#ffffff', 'text_color' => '#1e1e1e', 'link_color' => '#0073aa' );

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'dress' ), 20 );
	}

	public static function get() {
		$s = get_option( self::OPTION );
		return ( is_array( $s ) ? array_intersect_key( $s, self::COLORS + array( 'enabled' => 1, 'body_content' => 1 ) ) : array() ) + self::COLORS + array(
			'enabled'      => false,
			'body_content' => "<p>{content}</p>\n<p>{site_name}<br><a href=\"{site_url}\">{site_url}</a></p>",
		);
	}

	private static function clean( array $in ) {
		$s = self::get();
		if ( isset( $in['enabled'] ) ) {
			$s['enabled'] = rest_sanitize_boolean( $in['enabled'] );
		}
		if ( isset( $in['body_content'] ) ) {
			$s['body_content'] = wp_kses_post( (string) $in['body_content'] );
		}
		foreach ( self::COLORS as $k => $standard ) {
			if ( isset( $in[ $k ] ) ) {
				$s[ $k ] = sanitize_hex_color( $in[ $k ] ) ?: $standard;
			}
		}
		return $s;
	}

	public static function save( array $in ) {
		$s = self::clean( $in );
		if ( $s['enabled'] && ! str_contains( $s['body_content'], '{content}' ) ) {
			return new WP_Error( 'snn_mail_template', __( 'The template needs the tag {content}: there the text of each mail goes.', 'snn' ), array( 'status' => 400 ) );
		}
		update_option( self::OPTION, $s );
		return true;
	}

	public static function dress( $m ) {
		$s = self::get();
		if ( ! $s['enabled'] || ! SNN_Mail::can_connect() ) {
			return;
		}
		$plain = 'text/plain' === strtolower( $m->ContentType );
		if ( ! $plain && 'text/html' !== strtolower( $m->ContentType ) || preg_match( '/<(!doctype|html|body)\b/i', $m->Body ) ) {
			return;
		}
		if ( $plain ) {
			$m->AltBody = $m->Body;
		}
		$m->Body = self::wrap( $m->Body, $plain, $s );
		$m->isHTML( true );
	}

	private static function wrap( $text, $plain, array $s ) {
		if ( $plain ) {
			// WordPress writes addresses as <https://…>.
			$text = nl2br( make_clickable( esc_html( preg_replace( '~<(https?://[^>\s]+)>~', '$1', trim( $text ) ) ) ), false );
		}
		// Only our own paragraph around the text is taken off when the text brings blocks of its own.
		$inner = $s['body_content'];
		if ( preg_match( '/<(p|div|table|ul|ol|h[1-6])\b/i', $text ) ) {
			$inner = preg_replace( '~<p[^>]*>\s*\{content\}\s*</p>~', '{content}', $inner );
		}
		$inner = strtr( $inner, array( '{content}' => $text, '{site_name}' => esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), '{site_url}' => esc_url( home_url() ), '{current_year}' => wp_date( 'Y' ) ) );
		// Mail programs drop style sheets: the colour goes on every link that has none.
		$inner = preg_replace( '/<a (?![^>]*style=)/i', '<a style="color:' . $s['link_color'] . '" ', $inner );
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>'
			. '<body style="margin:0;padding:0;background:' . $s['body_bg_color'] . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $s['body_bg_color'] . '"><tr><td align="center" style="padding:30px 15px">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:' . $s['content_bg_color'] . '"><tr><td style="padding:36px;color:' . $s['text_color'] . ';font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.6;overflow-wrap:anywhere">'
			. $inner . '</td></tr></table></td></tr></table></body></html>';
	}

	/** How a mail of WordPress would look with these settings, saved or not. */
	public static function preview( array $in ) {
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$text = __( 'Someone has requested a password reset for the following account:', 'snn' ) . "\n\n" . $name . "\n\n" . __( 'If this was a mistake, ignore this email and nothing will happen.', 'snn' ) . "\n\n" . __( 'To reset your password, visit the following address:', 'snn' ) . "\n\n" . wp_login_url() . "?action=rp&key=EXAMPLE&login=anna";
		return self::wrap( $text, true, self::clean( $in ) );
	}
}
