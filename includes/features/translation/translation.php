<?php
/**
 * SNN Translate: the theme's own translation system. Design: docs/translation.md.
 *
 * A page stays ONE post. Its translations are stored beside it and written into its blocks while /de/… is shown, so
 * the layout is always the source's and no post content is ever copied or overwritten.
 *
 *   languages.php  the settings and the list of languages
 *   text.php       formatting as <1>…</1> markers, checks on what a translator may save
 *   document.php   which texts a page holds, and writing translations back into its blocks
 *   store.php      documents (a post, the site's name, theme and plugin texts), saving and publishing
 *   lists.php      categories, tags, attributes and classic menus as documents
 *   fields.php     custom fields and what WooCommerce keeps with a product
 *   paths.php      translated addresses: /about/ is /de/ueber-uns/
 *   emails.php     WooCommerce's emails in the customer's language
 *   shared.php     components and patterns inside a page: which of their texts it shows
 *   scan.php       finds the texts in the files of a plugin or theme
 *   bundles.php    plugins and themes as documents: their texts, language packs, .po files
 *   files.php      their published translations as files WordPress loads, on the website and in the admin area
 *   counts.php     words and progress of the whole website
 *   ai.php         AI translation with the theme's AI settings
 *   front.php      /de/ addresses, showing the translation, links, language switcher
 *   memory.php     sentences translated before, for other pages
 *   review.php     the role Translator, languages of a person, checking by a second person
 *   rest.php       the routes of the editor and the screens
 *   admin.php      SNN Settings → Translation (assets/editor.js, assets/admin.css)
 *   views.php      its overview and its list of plugins and themes (assets/admin.js)
 *   bar.php        languages in the admin bar, in the lists of pages and in the block editor (assets/panel.js)
 *
 * Nothing changes on the site until translation is switched on there. Tests: tests/translation-test.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'languages', 'text', 'document', 'store', 'lists', 'fields', 'paths', 'emails', 'shared', 'scan', 'bundles', 'files', 'counts', 'ai', 'memory', 'review', 'front', 'rest', 'admin', 'views', 'bar' ) as $snn_tr_file ) {
	require_once __DIR__ . '/' . $snn_tr_file . '.php';
}
unset( $snn_tr_file );

SNN_TR_Files::boot(); // Before the language of the page is chosen, which loads all texts again.
SNN_TR_Front::boot(); // Now, not on a hook: the address must be read before WordPress routes it.
SNN_TR_Rest::init();
SNN_TR_Admin::init();
SNN_TR_Counts::init();
SNN_TR_Bar::init();
SNN_TR_Paths::init();
SNN_TR_Emails::init();
SNN_TR_Memory::init();
SNN_TR_Review::init();
add_action( 'save_post', array( 'SNN_TR_Store', 'follow' ), 20 );
add_action( 'admin_init', array( 'SNN_TR_Store', 'index_all' ) );
