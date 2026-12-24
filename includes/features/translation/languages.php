<?php
/**
 * The settings (option snn_translation) and the languages one can choose.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Languages {

	const OPTION = 'snn_translation';
	/** How the visitors' switcher looks: EN DE, English Deutsch, or a menu that opens. */
	const LOOKS = array( 'codes', 'names', 'menu' );

	/** code => array( own name, locale, right to left ). The code is the address prefix. */
	public static function catalog() {
		return array(
			'en' => array( 'English', 'en_US', false ),
			'de' => array( 'Deutsch', 'de_DE', false ),
			'fr' => array( 'Français', 'fr_FR', false ),
			'es' => array( 'Español', 'es_ES', false ),
			'it' => array( 'Italiano', 'it_IT', false ),
			'nl' => array( 'Nederlands', 'nl_NL', false ),
			'pt' => array( 'Português', 'pt_PT', false ),
			'tr' => array( 'Türkçe', 'tr_TR', false ),
			'pl' => array( 'Polski', 'pl_PL', false ),
			'sv' => array( 'Svenska', 'sv_SE', false ),
			'da' => array( 'Dansk', 'da_DK', false ),
			'cs' => array( 'Čeština', 'cs_CZ', false ),
			'ru' => array( 'Русский', 'ru_RU', false ),
			'uk' => array( 'Українська', 'uk', false ),
			'ar' => array( 'العربية', 'ar', true ),
			'he' => array( 'עברית', 'he_IL', true ),
			'th' => array( 'ไทย', 'th', false ),
			'zh' => array( '中文', 'zh_CN', false ),
			'ja' => array( '日本語', 'ja', false ),
			'ko' => array( '한국어', 'ko_KR', false ),
		);
	}

	/** Any stored or submitted value as valid settings. */
	public static function sanitize( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$all     = self::catalog();
		$default = isset( $raw['default'], $all[ $raw['default'] ] ) ? $raw['default'] : substr( (string) get_option( 'WPLANG' ), 0, 2 );
		$default = isset( $all[ $default ] ) ? $default : 'en';
		$list    = array_values( array_diff( array_intersect( array_keys( $all ), (array) ( $raw['languages'] ?? array() ) ), array( $default ) ) );
		$address = (string) ( $raw['address'] ?? '' );
		$notes   = is_string( $raw['notes'] ?? null ) ? trim( sanitize_textarea_field( $raw['notes'] ) ) : '';
		return array(
			'enabled'   => ! empty( $raw['enabled'] ),
			'default'   => $default,
			'languages' => $list,
			'switcher'  => ! empty( $raw['switcher'] ),
			'look'      => in_array( $raw['look'] ?? '', self::LOOKS, true ) ? $raw['look'] : 'codes',
			// What visitors see after a source text changed: the old translation, or (true) the source until it is checked.
			'fresh'     => ! empty( $raw['fresh'] ),
			// For the AI: how readers are addressed ('' = as the AI finds right) and the owner's notes.
			'address'   => in_array( $address, array( 'formal', 'informal' ), true ) ? $address : '',
			'notes'     => mb_substr( $notes, 0, 2000 ),
			// Sentences are remembered for other pages (on until it is switched off).
			'memory'    => ! isset( $raw['memory'] ) || ! empty( $raw['memory'] ),
			// A second person checks what translators write; where to write when a review is wanted.
			'review'    => ! empty( $raw['review'] ),
			'review_mail' => is_email( (string) ( $raw['review_mail'] ?? '' ) ) ? sanitize_email( $raw['review_mail'] ) : '',
		);
	}

	public static function settings() {
		return self::sanitize( get_option( self::OPTION ) );
	}

	/** The locales in use whose WordPress language pack is not installed: locale => own name. English needs none. */
	public static function missing_packs() {
		$out = array();
		foreach ( self::targets() as $l ) {
			if ( 'en_US' !== $l[1] && ! in_array( $l[1], get_available_languages(), true ) ) {
				$out[ $l[1] ] = $l[0];
			}
		}
		return $out;
	}

	/** The languages translated into; none while translation is off. */
	public static function targets() {
		$s = self::settings();
		return $s['enabled'] ? array_intersect_key( self::catalog(), array_flip( $s['languages'] ) ) : array();
	}

	/** The rule that picks a plural form, as in WordPress's language files. */
	public static function plurals( $lang ) {
		$slavic = '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)';
		$rules  = array(
			'fr' => 'nplurals=2; plural=(n > 1);',
			'tr' => 'nplurals=2; plural=(n > 1);',
			'pl' => 'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
			'cs' => 'nplurals=3; plural=((n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2);',
			'ru' => 'nplurals=3; plural=' . $slavic . ';',
			'uk' => 'nplurals=3; plural=' . $slavic . ';',
			'ar' => 'nplurals=6; plural=(n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 && n%100<=99 ? 4 : 5);',
		);
		foreach ( array( 'th', 'zh', 'ja', 'ko' ) as $one ) {
			$rules[ $one ] = 'nplurals=1; plural=0;';
		}
		return $rules[ $lang ] ?? 'nplurals=2; plural=(n != 1);';
	}

	/** For each plural form of a language, the first numbers it is used for: array( array( 1 ), array( 0, 2, 3, 4 ) ). */
	public static function forms( $lang ) {
		static $cache = array();
		if ( ! isset( $cache[ $lang ] ) ) {
			require_once ABSPATH . WPINC . '/pomo/plural-forms.php';
			preg_match( '/nplurals=(\d+); plural=(.+);$/', self::plurals( $lang ), $m );
			$rule = new Plural_Forms( $m[2] );
			$out  = array_fill( 0, (int) $m[1], array() );
			for ( $n = 0; $n <= 120; $n++ ) {
				$form = (int) $rule->get( $n );
				if ( count( $out[ $form ] ) < 4 ) {
					$out[ $form ][] = $n;
				}
			}
			$cache[ $lang ] = $out;
		}
		return $cache[ $lang ];
	}

	/**
	 * The languages plugins and themes can be translated into: those of the website and its own, also while translation of
	 * the website is off. The own language is for plugins that do not speak it, or to change their wording.
	 */
	public static function for_plugins() {
		$s = self::settings();
		$codes = array_flip( array_merge( $s['languages'], array( $s['default'] ) ) );
		return array_replace( $codes, array_intersect_key( self::catalog(), $codes ) ); // The own one last.
	}

	/** The WordPress locale of a language: the website's own as set in Settings → General, for example de_DE_formal. */
	public static function locale( $lang ) {
		$site = (string) get_option( 'WPLANG' );
		return '' !== $site && self::settings()['default'] === $lang && SNN_TR_Files::lang_of( $site ) === $lang ? $site : self::catalog()[ $lang ][1];
	}
}
