<?php
/**
 * Translating with several people: the role Translator, who may do what in which language, and the review.
 *
 * With "review" on in the settings, a text saved by somebody who cannot publish it waits (mark a = 3) until somebody who
 * can says it is right; so does an AI or memory draft. Publish refuses while a text waits. A reviewer can leave a note on
 * a text (m), which goes away when the text is saved again. Who asked for a review of what: option snn_tr_reviews,
 * "doc|language" => array( s: asked or back, u: translator, by: reviewer, d: time ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Review {

	const ROLE   = 'snn_translator';
	const CAP    = 'snn_translate';
	const LANGS  = 'snn_tr_languages'; // User meta: languages somebody translates into; none = all.
	const OPTION = 'snn_tr_reviews';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'role' ) );
		add_action( 'snn_translation_published', array( __CLASS__, 'close' ), 10, 2 );
		foreach ( array( 'show_user_profile', 'edit_user_profile' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'fields' ) );
		}
		add_action( 'personal_options_update', array( __CLASS__, 'save_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_fields' ) );
		// WooCommerce sends everybody who cannot write posts away from the admin area.
		foreach ( array( 'woocommerce_prevent_admin_access', 'woocommerce_disable_admin_bar' ) as $filter ) {
			add_filter( $filter, function ( $off ) {
				return current_user_can( SNN_TR_Review::CAP ) ? false : $off;
			} );
		}
		add_filter( 'login_redirect', function ( $to, $asked, $user ) {
			$plain = '' === (string) $asked || untrailingslashit( admin_url() ) === untrailingslashit( (string) $asked );
			return $plain && $user instanceof WP_User && $user->has_cap( SNN_TR_Review::CAP ) && ! $user->has_cap( 'edit_posts' ) && SNN_TR_Languages::targets() ? SNN_TR_Admin::link() : $to;
		}, 20, 3 );
	}

	public static function role() {
		if ( SNN_TR_Languages::targets() && ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, __( 'Translator', 'snn' ), array( 'read' => true, self::CAP => true ) );
		}
	}

	/** Whether somebody sees the Translation screen and the languages in the admin bar. */
	public static function may() {
		return current_user_can( 'edit_posts' ) || current_user_can( self::CAP );
	}

	/** Whether the role lets somebody translate a document. Private content and plugins need more rights. */
	public static function translates( $doc ) {
		if ( ! current_user_can( self::CAP ) || SNN_TR_Bundles::is( $doc ) ) {
			return false;
		}
		$post = SNN_TR_Store::post( $doc );
		return ! $post || ( in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future' ), true ) && in_array( $post->post_type, SNN_TR_Counts::types(), true ) );
	}

	/** Of these languages (code => …) those the current user translates into. */
	public static function mine( array $languages ) {
		$own = current_user_can( self::CAP ) && ! current_user_can( 'edit_others_posts' ) ? get_user_meta( get_current_user_id(), self::LANGS, true ) : array();
		return is_array( $own ) && $own ? array_intersect_key( $languages, array_flip( $own ) ) : $languages;
	}

	public static function on( $doc = '' ) {
		return SNN_TR_Languages::settings()['review'] && ( '' === $doc || SNN_TR_Store::needs_all( $doc ) );
	}

	/** True when what the current user saves waits for somebody else. */
	public static function waits( $doc ) {
		return self::on( $doc ) && ! SNN_TR_Store::can( $doc, true );
	}

	private static function all() {
		$all = get_option( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/** For the editor: state (asked, back or ''), who and when. */
	public static function state( $doc, $lang ) {
		$row  = self::all()[ $doc . '|' . $lang ] ?? null;
		$user = $row ? get_userdata( 'back' === $row['s'] ? $row['by'] : $row['u'] ) : null;
		return array(
			'on'    => self::on( $doc ),
			'state' => $row['s'] ?? '',
			'who'   => $user ? $user->display_name : '',
			'when'  => $row ? wp_date( get_option( 'date_format' ), $row['d'] ) : '',
		);
	}

	private static function set( $doc, $lang, $row ) {
		$all = self::all();
		if ( $row ) {
			$all[ $doc . '|' . $lang ] = $row;
		} else {
			unset( $all[ $doc . '|' . $lang ] );
		}
		update_option( self::OPTION, $all, false );
	}

	/** A translator is done. */
	public static function ask( $doc, $lang ) {
		$merged = SNN_TR_Store::merged( $doc, $lang );
		$open   = SNN_TR_Store::open_texts( $merged );
		$check  = count( array_filter( $merged, function ( $seg ) {
			return $seg['ai'] && 3 !== $seg['ai'];
		} ) );
		$notes  = count( array_filter( array_column( $merged, 'ask' ) ) );
		if ( $open || $check || $notes ) {
			return new WP_Error( 'snn_tr_open', $open
				/* translators: %d: number of texts */
				? sprintf( _n( '%d text is still open.', '%d texts are still open.', $open, 'snn' ), $open )
				/* translators: %d: number of texts */
				: sprintf( _n( '%d text still needs your check.', '%d texts still need your check.', max( $check, $notes ), 'snn' ), max( $check, $notes ) ), array( 'status' => 409 ) );
		}
		self::set( $doc, $lang, array( 's' => 'asked', 'u' => get_current_user_id(), 'by' => 0, 'd' => time() ) );
		$to = SNN_TR_Languages::settings()['review_mail'];
		if ( '' !== $to ) {
			/* translators: 1: person, 2: page, 3: language */
			self::mail( $to, $doc, $lang, __( 'Please check: %1$s', 'snn' ), sprintf( __( '%1$s has translated "%2$s" into %3$s and asks you to check it.', 'snn' ), wp_get_current_user()->display_name, SNN_TR_Store::title( $doc ), SNN_TR_Languages::catalog()[ $lang ][0] ) );
		}
		return self::state( $doc, $lang );
	}

	/** A reviewer sends it back with notes. */
	public static function back( $doc, $lang ) {
		$notes = array_filter( array_column( SNN_TR_Store::merged( $doc, $lang ), 'ask' ) );
		$row   = self::all()[ $doc . '|' . $lang ] ?? null;
		if ( ! $notes ) {
			return new WP_Error( 'snn_tr_notes', __( 'Write a note on at least one text first.', 'snn' ), array( 'status' => 409 ) );
		}
		$user = $row ? get_userdata( $row['u'] ) : null;
		self::set( $doc, $lang, array( 's' => 'back', 'u' => $row['u'] ?? 0, 'by' => get_current_user_id(), 'd' => time() ) );
		if ( $user && get_current_user_id() !== $user->ID ) {
			$text = array();
			foreach ( $notes as $note ) {
				$text[] = '- ' . $note['text'];
			}
			/* translators: 1: person, 2: page, 3: language */
			self::mail( $user->user_email, $doc, $lang, __( 'Changes wanted: %1$s', 'snn' ), sprintf( __( '%1$s has looked at "%2$s" in %3$s and left notes:', 'snn' ), wp_get_current_user()->display_name, SNN_TR_Store::title( $doc ), SNN_TR_Languages::catalog()[ $lang ][0] ) . "\n\n" . implode( "\n", $text ) );
		}
		return self::state( $doc, $lang );
	}

	private static function mail( $to, $doc, $lang, $subject, $text ) {
		wp_mail( $to, sprintf( $subject, SNN_TR_Store::title( $doc ) ), $text . "\n\n" . SNN_TR_Admin::link( array( 'doc' => $doc, 'lang' => $lang ) ) );
	}

	public static function close( $doc, $lang ) {
		self::set( $doc, $lang, null );
	}

	/** For the overview: what waits for the current user. A list of array( doc, lang, state, who, when ). */
	public static function waiting() {
		$out = array();
		foreach ( self::all() as $key => $row ) {
			list( $doc, $lang ) = array_pad( explode( '|', $key ), 2, '' );
			if ( ! isset( self::mine( SNN_TR_Languages::targets() )[ $lang ] ) || ! SNN_TR_Store::exists( $doc ) || ! SNN_TR_Store::can( $doc, 'asked' === $row['s'] ) ) {
				continue;
			}
			if ( 'back' === $row['s'] && get_current_user_id() !== (int) $row['u'] ) {
				continue;
			}
			$out[] = array( 'doc' => $doc, 'lang' => $lang ) + self::state( $doc, $lang );
		}
		return $out;
	}

	/* The languages of a translator, on the user's page */

	public static function fields( $user ) {
		if ( ! current_user_can( 'edit_users' ) || ! user_can( $user, self::CAP ) || user_can( $user, 'edit_others_posts' ) ) {
			return;
		}
		$own = (array) get_user_meta( $user->ID, self::LANGS, true );
		echo '<h2>' . esc_html__( 'Translation', 'snn' ) . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Translates into', 'snn' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Translates into', 'snn' ) . '</legend><input type="hidden" name="snn_tr_languages[]" value="">';
		foreach ( SNN_TR_Languages::targets() as $code => $l ) {
			printf( '<label style="margin-right:16px"><input type="checkbox" name="snn_tr_languages[]" value="%s"%s> %s</label>', esc_attr( $code ), checked( in_array( $code, $own, true ), true, false ), esc_html( $l[0] ) );
		}
		echo '<p class="description">' . esc_html__( 'Choose none to allow all languages.', 'snn' ) . '</p></fieldset></td></tr></table>';
	}

	public static function save_fields( $user_id ) {
		// WordPress has checked the nonce of the user's page before this hook.
		if ( isset( $_POST['snn_tr_languages'] ) && current_user_can( 'edit_users' ) && current_user_can( 'edit_user', $user_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			update_user_meta( $user_id, self::LANGS, array_values( array_intersect( array_keys( SNN_TR_Languages::catalog() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['snn_tr_languages'] ) ) ) ) ); // phpcs:ignore WordPress.Security
		}
	}

	/** People with the role: array( name, address of the user's page, languages ). */
	public static function people() {
		return array_map( function ( $user ) {
			$own = array_intersect_key( SNN_TR_Languages::catalog(), array_flip( array_filter( (array) get_user_meta( $user->ID, SNN_TR_Review::LANGS, true ) ) ) );
			return array( $user->display_name, get_edit_user_link( $user->ID ), $own ? implode( ', ', array_column( $own, 0 ) ) : __( 'All languages', 'snn' ) );
		}, get_users( array( 'role' => self::ROLE, 'number' => 50 ) ) );
	}
}
