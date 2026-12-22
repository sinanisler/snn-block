<?php
/**
 * Emails of WooCommerce in the language of the customer.
 *
 * An order remembers the language it was made in (_snn_lang), a customer the one they signed up in. While WooCommerce
 * writes an email to them, the request is in that language, whoever caused it: the customer, a payment service or an
 * admin. Emails to the shop are always in the website's own language.
 *
 * The own texts of WooCommerce → Settings → Emails are a document, 'emails'. Keys: email:<id>|subject.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Emails {

	const LANG   = '_snn_lang';
	const FIELDS = array( 'subject', 'heading', 'additional_content', 'subject_paid', 'heading_paid', 'subject_full', 'heading_full', 'subject_partial', 'heading_partial' );

	/** The email being written. */
	private static $email = null;
	private static $in    = false;

	public static function init() {
		if ( ! SNN_TR_Languages::targets() ) {
			return;
		}
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'order' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'order' ) );
		add_action( 'user_register', array( __CLASS__, 'customer' ) );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'watch' ), 999 );
		add_filter( 'woocommerce_allow_switching_email_locale', array( __CLASS__, 'start' ), 10, 2 );
		add_filter( 'woocommerce_allow_restoring_email_locale', array( __CLASS__, 'stop' ), 10, 2 );
		add_filter( 'woocommerce_email_get_option', array( __CLASS__, 'text' ), 10, 5 );
		add_filter( 'option_woocommerce_email_footer_text', array( __CLASS__, 'footer' ) );
	}

	private static function now() {
		return '' !== SNN_TR_Front::lang() ? SNN_TR_Front::lang() : SNN_TR_Languages::settings()['default'];
	}

	/** Saved with the order by WooCommerce. */
	public static function order( $order ) {
		if ( ! is_admin() || wp_doing_ajax() ) {
			$order->update_meta_data( self::LANG, self::now() );
			if ( $order->get_customer_id() ) {
				update_user_meta( $order->get_customer_id(), self::LANG, self::now() );
			}
		}
	}

	public static function customer( $user_id ) {
		if ( ! is_admin() || wp_doing_ajax() ) {
			update_user_meta( $user_id, self::LANG, self::now() );
		}
	}

	/** The first thing an email asks for when it knows its order is whom it goes to. */
	public static function watch( $emails ) {
		foreach ( is_array( $emails ) ? $emails : array() as $email ) {
			if ( is_object( $email ) && ! empty( $email->id ) ) {
				add_filter( 'woocommerce_email_recipient_' . $email->id, array( __CLASS__, 'enter' ), 1, 3 );
			}
		}
		return $emails;
	}

	public static function start( $allow, $email = null ) {
		self::$email = $email;
		return $allow;
	}

	/** The language an email is written in, null when nothing is known. */
	private static function lang_of( $object, $email ) {
		if ( ! $email->is_customer_email() ) {
			return '';
		}
		$user = $object instanceof WP_User ? $object->ID : 0;
		$code = is_object( $object ) && is_callable( array( $object, 'get_meta' ) ) ? (string) $object->get_meta( self::LANG ) : '';
		if ( '' === $code && $object instanceof WC_Order_Refund ) {
			$parent = wc_get_order( $object->get_parent_id() );
			$code   = $parent ? (string) $parent->get_meta( self::LANG ) : '';
		}
		if ( '' === $code && ! $user && is_object( $object ) && is_callable( array( $object, 'get_customer_id' ) ) ) {
			$user = (int) $object->get_customer_id();
		}
		$code = '' === $code && $user ? (string) get_user_meta( $user, self::LANG, true ) : $code;
		if ( '' === $code ) {
			return null;
		}
		return isset( SNN_TR_Languages::targets()[ $code ] ) ? $code : '';
	}

	public static function enter( $recipient, $object = null, $email = null ) {
		if ( ! self::$in && $email && $email === self::$email && $object ) {
			$lang = self::lang_of( $object, $email );
			if ( null !== $lang ) {
				self::$in = true;
				SNN_TR_Front::enter( $lang );
				self::forget( $email );
			}
		}
		return $recipient;
	}

	/** WooCommerce keeps the first subject it made for all later emails of a request: several orders completed at once. */
	private static function forget( $email ) {
		if ( is_callable( array( $email, 'init_settings' ) ) ) {
			$email->init_settings();
		}
	}

	public static function stop( $allow, $email = null ) {
		if ( self::$in && $email === self::$email ) {
			self::$in = false;
			SNN_TR_Front::leave();
			self::forget( $email );
		}
		self::$email = null;
		return $allow;
	}

	/* The shop's own texts */

	/** Only what the shop owner has written: WooCommerce's own texts come from its language pack. */
	public static function segments() {
		$out = array();
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return $out;
		}
		$names = array( 'subject' => __( 'Subject', 'snn' ), 'heading' => __( 'Heading', 'snn' ), 'additional_content' => __( 'Additional content', 'snn' ) );
		foreach ( WC()->mailer()->get_emails() as $email ) {
			$saved = get_option( 'woocommerce_' . $email->id . '_settings' );
			foreach ( is_array( $saved ) && $email->is_customer_email() ? self::FIELDS : array() as $field ) {
				$value = (string) ( $saved[ $field ] ?? '' );
				$own   = $email->form_fields[ $field ]['default'] ?? '';
				if ( $value !== $own && SNN_TR_Text::has_words( $value ) ) {
					$out[ 'email:' . $email->id . '|' . $field ] = array( 'type' => 'additional_content' === $field ? 'rich' : 'text', 'value' => $value, 'label' => $names[ strtok( $field, '_' ) ] ?? $names[ $field ] ?? $field, 'group' => $email->get_title() );
				}
			}
		}
		$footer = (string) get_option( 'woocommerce_email_footer_text' );
		if ( SNN_TR_Text::has_words( preg_replace( '/\{[a-z_]+\}/', '', $footer ) ) ) {
			$out['email:all|footer'] = array( 'type' => 'rich', 'value' => $footer, 'label' => __( 'Footer', 'snn' ), 'group' => __( 'All emails', 'snn' ) );
		}
		return $out;
	}

	public static function text( $value, $email, $same = null, $key = '', $empty = null ) {
		if ( '' === SNN_TR_Front::lang() || ! in_array( $key, self::FIELDS, true ) || ! is_string( $value ) ) {
			return $value;
		}
		$new = SNN_TR_Front::map( 'emails' )[ 'email:' . $email->id . '|' . $key ] ?? '';
		if ( '' !== $new ) {
			return 'additional_content' === $key ? ( SNN_TR_Text::join( $new, $value ) ?? $value ) : $new;
		}
		// The saved form can hold WooCommerce's default in the website's language: that is translated by WooCommerce.
		$default = is_callable( array( $email, 'get_default_' . $key ) ) ? $email->{'get_default_' . $key}() : '';
		return '' !== $default && isset( $email->form_fields[ $key ]['default'] ) && $value === $email->form_fields[ $key ]['default'] ? $default : $value;
	}

	public static function footer( $value ) {
		$new = '' !== SNN_TR_Front::lang() ? ( SNN_TR_Front::map( 'emails' )['email:all|footer'] ?? '' ) : '';
		return '' !== $new ? ( SNN_TR_Text::join( $new, $value ) ?? $value ) : $value;
	}
}
