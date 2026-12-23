<?php
/**
 * SNN SEO: titles, descriptions, social tags, structured data, sitemap.
 *
 * One request has one answer: SNN_SEO_Page::current() decides title, description, canonical, robots and image, and
 * the head, the structured data and the breadcrumbs only print it. Texts of SNN blocks come from SNN_SEO_Text.
 * All settings are one option, snn_seo (settings.php). Docs: docs/seo.md. Test: tests/seo-test.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO {

	/** The SEO part: its feature is on, it is switched on, and no other SEO plugin prints the same tags. */
	public static function on() {
		return snn_feature_enabled( 'snn-seo-settings' ) && SNN_SEO_Settings::get( 'enabled' ) && '' === self::other_plugin();
	}

	/** The name of an active SEO plugin, or ''. */
	public static function other_plugin() {
		$names = array(
			'WPSEO_VERSION'     => 'Yoast SEO',
			'RANK_MATH_VERSION' => 'Rank Math',
			'SEOPRESS_VERSION'  => 'SEOPress',
			'AIOSEO_VERSION'    => 'All in One SEO',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
			'SLIM_SEO_VER'      => 'Slim SEO',
		);
		foreach ( $names as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		return '';
	}

	/** An address in the language of this request (SNN Translate). */
	public static function localize( $url ) {
		return class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ? SNN_TR_Front::url( $url, SNN_TR_Front::lang() ) : $url;
	}

	public static function version( $file ) {
		return (string) filemtime( __DIR__ . '/' . $file );
	}
}

foreach ( array( 'settings', 'text', 'tags', 'page', 'share', 'breadcrumbs', 'schema', 'head', 'sitemap', 'crawlers', 'checks', 'connect', 'google', 'bing', 'results', 'ai', 'import', 'editor', 'rest', 'admin', 'abilities' ) as $snn_seo_part ) {
	require_once __DIR__ . '/' . $snn_seo_part . '.php';
}
unset( $snn_seo_part );

SNN_SEO_Head::init();
SNN_SEO_Breadcrumbs::init();
SNN_SEO_Sitemap::init();
SNN_SEO_Crawlers::init();
SNN_SEO_Share::init();
SNN_SEO_Checks::init();
SNN_SEO_Results::init();
SNN_SEO_Editor::init();
SNN_SEO_Rest::init();
SNN_SEO_Admin::init();
