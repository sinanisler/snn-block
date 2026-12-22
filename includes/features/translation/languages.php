<?php
/**
 * The settings (option snn_translation) and the languages one can choose.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Languages {

	const OPTION = 'snn_translation';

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
			// What visitors see after a source text changed: the old translation, or (true) the source until it is checked.
			'fresh'     => ! empty( $raw['fresh'] ),
			// For the AI: how readers are addressed ('' = as the AI finds right) and the owner's notes.
			'address'   => in_array( $address, array( 'formal', 'informal' ), true ) ? $address : '',
			'notes'     => mb_substr( $notes, 0, 2000 ),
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
}
