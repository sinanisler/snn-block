<?php
/**
 * Languages where people already work:
 *   admin bar, on the website   the language one looks at, and a menu to see the same page in another one or to translate it
 *   admin bar, in the admin     the languages of the post, category or translation that is open
 *   lists of pages, posts …     one mark per language with its state, a click translates
 *   block editor                a panel with the same (assets/panel.js)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Bar {

	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar' ), 81 ); // After Edit.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'style' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'style' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'panel' ) );
	}

	/** What a document's translation is like: array( on|warn|draft|off, text ). */
	public static function state( $doc, $lang ) {
		$c = SNN_TR_Counts::of( $doc, $lang );
		if ( ! $c['total'] ) {
			return array( 'off', __( 'No text', 'snn' ) );
		}
		// Online, and the page was changed or got new texts since.
		$todo = $c['changed'] + $c['new'];
		if ( $c['live'] && $todo ) {
			/* translators: %d: number of texts */
			return array( 'warn', sprintf( _n( 'Online, %d text open', 'Online, %d texts open', $todo, 'snn' ), $todo ) );
		}
		if ( $c['live'] ) {
			return $c['open'] ? array( 'warn', __( 'Unpublished changes', 'snn' ) ) : array( 'on', __( 'Published', 'snn' ) );
		}
		/* translators: %d: percent */
		return $c['done'] ? array( 'draft', sprintf( __( 'Draft, %d%%', 'snn' ), (int) floor( 100 * $c['done'] / $c['total'] ) ) ) : array( 'off', __( 'Not translated', 'snn' ) );
	}

	/** The document one looks at, '' for none. */
	private static function doc() {
		$doc = '';
		if ( is_admin() ) {
			global $pagenow;
			if ( isset( $_GET['page'] ) && SNN_TR_Admin::PAGE === $_GET['page'] ) {
				$doc = isset( $_GET['doc'] ) ? sanitize_key( $_GET['doc'] ) : '';
			} elseif ( 'post.php' === $pagenow ) {
				$doc = (string) absint( $_GET['post'] ?? 0 );
			} elseif ( in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && isset( SNN_TR_Lists::taxonomies()[ sanitize_key( $_GET['taxonomy'] ?? 'post_tag' ) ] ) ) {
				$doc = 'terms';
			} elseif ( 'nav-menus.php' === $pagenow ) {
				$doc = 'menus';
			} elseif ( isset( $_GET['page'], $_GET['tab'] ) && 'wc-settings' === $_GET['page'] && 'email' === $_GET['tab'] ) {
				$doc = 'emails';
			}
		} elseif ( is_singular() || ( is_home() && ! is_front_page() ) ) {
			$doc = (string) get_queried_object_id();
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$doc = (string) wc_get_page_id( 'shop' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$doc = 'terms';
		}
		return '' !== $doc && SNN_TR_Store::exists( $doc ) && SNN_TR_Store::can( $doc ) ? $doc : '';
	}

	public static function bar( WP_Admin_Bar $bar ) {
		$targets = SNN_TR_Languages::targets();
		if ( ! $targets || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$admin   = is_admin();
		$all     = SNN_TR_Languages::catalog();
		$own     = SNN_TR_Languages::settings()['default'];
		$doc     = self::doc();
		$post    = SNN_TR_Store::post( $doc );
		$bundle  = SNN_TR_Bundles::is( $doc );
		$current = $admin ? ( '' !== $doc && isset( $_GET['lang'], $all[ $_GET['lang'] ] ) ? sanitize_key( $_GET['lang'] ) : '' ) : ( SNN_TR_Front::lang() ? SNN_TR_Front::lang() : $own );
		$public  = $admin && $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '';
		$first   = '' !== $current && $current !== $own ? $current : (string) key( $targets );
		$edit    = function ( $lang ) use ( $doc ) {
			return SNN_TR_Admin::link( '' !== $doc ? array( 'doc' => $doc, 'lang' => $lang ) : array( 'lang' => $lang ) );
		};

		$bar->add_node( array(
			'id'    => 'snn-translate',
			'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label"><span class="screen-reader-text">' . esc_html__( 'Language:', 'snn' ) . ' </span>' . esc_html( '' !== $current ? $all[ $current ][0] : __( 'Translation', 'snn' ) ) . '</span>',
			'href'  => $edit( $first ),
			'meta'  => array( 'menu_title' => __( 'Languages', 'snn' ) ),
		) );

		$row = function ( $code, $href, $state, $more = '' ) use ( $bar, $all, $current ) {
			$on = $code === $current;
			$bar->add_node( array(
				'parent' => 'snn-translate',
				'id'     => 'snn-lang-' . $code,
				'title'  => '<b class="snn-dot is-' . esc_attr( $state[0] ) . '" aria-hidden="true"></b><span class="snn-name" lang="' . esc_attr( $code ) . '">' . esc_html( $all[ $code ][0] ) . '</span>' . ( $on ? '<span class="screen-reader-text"> ' . esc_html__( '(shown now)', 'snn' ) . '</span>' : '' ) . '<span class="snn-state">' . esc_html( $state[1] ) . '</span>',
				'href'   => $href,
				// rel and lang tell front.php that this address is meant as it is.
				'meta'   => array( 'rel' => 'alternate', 'lang' => $code, 'class' => $on ? 'snn-now' : '', 'html' => $more ),
			) );
		};
		$link = function ( $url, $text, $name ) {
			return '<a class="snn-go" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $text . ': ' . $name ) . '">' . esc_html( $text ) . '</a>';
		};

		if ( ! $admin ) {
			$row( $own, SNN_TR_Front::address( '' ), array( 'on', __( 'Original', 'snn' ) ) );
		} elseif ( $post && ! isset( $_GET['page'] ) ) {
			$row( $own, (string) get_edit_post_link( $post->ID, 'raw' ), array( 'on', __( 'Original', 'snn' ) ), $public ? $link( $public, __( 'View', 'snn' ), $all[ $own ][0] ) : '' );
		} elseif ( $post ) {
			$row( $own, (string) get_edit_post_link( $post->ID, 'raw' ), array( 'on', __( 'Edit the original', 'snn' ) ) );
		}
		foreach ( $bundle ? SNN_TR_Languages::for_plugins() : $targets as $code => $l ) {
			$state = '' !== $doc ? self::state( $doc, $code ) : array( '', '' );
			if ( $admin ) {
				$row( $code, $edit( $code ), $state, $public ? $link( SNN_TR_Front::url( $public, $code ), __( 'View', 'snn' ), $l[0] ) : '' );
			} else {
				$row( $code, SNN_TR_Front::address( $code ), $state, '' !== $doc ? $link( $edit( $code ), __( 'Translate', 'snn' ), $l[0] ) : '' );
			}
		}

		$bar->add_group( array( 'parent' => 'snn-translate', 'id' => 'snn-translate-more', 'meta' => array( 'class' => 'ab-sub-secondary' ) ) );
		$more = array( 'content' => __( 'All translations', 'snn' ) );
		if ( SNN_TR_Bundles::can() ) {
			$more['plugins'] = __( 'Plugins and themes', 'snn' );
		}
		if ( current_user_can( 'manage_options' ) ) {
			$more['settings'] = __( 'Language settings', 'snn' );
		}
		foreach ( $more as $tab => $label ) {
			$bar->add_node( array( 'parent' => 'snn-translate-more', 'id' => 'snn-translate-' . $tab, 'title' => esc_html( $label ), 'href' => SNN_TR_Admin::link( array( 'tab' => $tab ) ) ) );
		}
	}

	public static function style() {
		if ( ! is_admin_bar_showing() || ! SNN_TR_Languages::targets() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-snn-translate>.ab-item .ab-icon:before{content:"\f326";top:2px}'
			. '#wpadminbar #wp-admin-bar-snn-translate-default li,#wpadminbar #wp-admin-bar-snn-translate-default li>.ab-item{display:flex;align-items:center}'
			. '#wpadminbar #wp-admin-bar-snn-translate-default li>.ab-item{flex:1;min-width:210px;gap:8px;box-sizing:border-box}'
			. '#wpadminbar .snn-dot{flex:none;width:8px;height:8px;border-radius:50%;box-sizing:border-box;border:1px solid #a7aaad}'
			. '#wpadminbar .snn-dot.is-{display:none}#wpadminbar .snn-dot.is-on{background:#68de7c;border-color:#68de7c}#wpadminbar .snn-dot.is-warn{background:#f0c33c;border-color:#f0c33c}#wpadminbar .snn-dot.is-draft{background:linear-gradient(90deg,#a7aaad 50%,transparent 50%)}'
			. '#wpadminbar .snn-name{line-height:inherit}#wpadminbar .snn-state{margin-inline-start:auto;padding-inline-start:16px;font-size:12px;line-height:inherit;opacity:.75}'
			. '#wpadminbar .snn-now .snn-name{font-weight:600}#wpadminbar .snn-now>.ab-item{box-shadow:inset 3px 0 var(--wp-admin-theme-color,#72aee6)}'
			. '#wpadminbar #wp-admin-bar-snn-translate-default li>.snn-go{flex:none;height:26px;line-height:26px;padding:0 12px;border-inline-start:1px solid rgba(255,255,255,.15);font-size:12px;text-decoration:none}'
			. '#wpadminbar #wp-admin-bar-snn-translate-default li>.snn-go:is(:hover,:focus){text-decoration:underline}'
			// WordPress hides added items on a phone.
			. '@media(max-width:782px){#wpadminbar li#wp-admin-bar-snn-translate{display:block;position:static}#wpadminbar #wp-admin-bar-snn-translate>.ab-sub-wrapper{left:0;right:0;top:46px;width:auto;box-sizing:border-box}#wpadminbar #wp-admin-bar-snn-translate-default li>.ab-item{min-width:0;height:44px;line-height:44px}#wpadminbar #wp-admin-bar-snn-translate-default li>.snn-go{height:44px;line-height:44px;padding:0 16px;font-size:14px}#wpadminbar .snn-state{font-size:13px}}'
			. '.fixed .column-snn_tr{width:9em}.snn-tr-mark{display:inline-flex;align-items:center;gap:4px;margin:0 8px 4px 0;font-size:12px;text-decoration:none}.snn-tr-mark:before{content:"";width:8px;height:8px;border-radius:50%;box-sizing:border-box;border:1px solid #8c8f94}.snn-tr-mark.is-on:before{background:#00a32a;border-color:#00a32a}.snn-tr-mark.is-warn:before{background:#dba617;border-color:#dba617}.snn-tr-mark.is-draft:before{background:linear-gradient(90deg,#8c8f94 50%,transparent 50%)}'
		);
	}

	/* Lists of pages, posts, products, components … */

	public static function columns() {
		if ( ! SNN_TR_Languages::targets() ) {
			return;
		}
		foreach ( SNN_TR_Counts::types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'column' ), 20 );
			add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		}
		foreach ( array_keys( SNN_TR_Lists::taxonomies() ) as $tax ) {
			add_filter( $tax . '_row_actions', array( __CLASS__, 'term_action' ), 10, 2 );
		}
	}

	public static function column( $columns ) {
		$new = array( 'snn_tr' => __( 'Translations', 'snn' ) );
		$at  = array_search( 'date', array_keys( $columns ), true );
		return false === $at ? $columns + $new : array_slice( $columns, 0, $at, true ) + $new + array_slice( $columns, $at, null, true );
	}

	public static function cell( $column, $id ) {
		if ( 'snn_tr' !== $column || ! SNN_TR_Store::exists( $id ) || ! SNN_TR_Store::can( $id ) ) {
			return;
		}
		foreach ( SNN_TR_Languages::targets() as $code => $l ) {
			$state = self::state( (string) $id, $code );
			$text  = $l[0] . ': ' . $state[1];
			printf( '<a class="snn-tr-mark is-%s" href="%s" title="%s" aria-label="%s">%s</a>', esc_attr( $state[0] ), esc_url( SNN_TR_Admin::link( array( 'doc' => $id, 'lang' => $code ) ) ), esc_attr( $text ), esc_attr( $text ), esc_html( strtoupper( $code ) ) );
		}
	}

	/** "Translate" in the lists of categories and tags. */
	public static function term_action( $actions, $term ) {
		if ( SNN_TR_Store::can( 'terms' ) ) {
			$actions['snn_translate'] = sprintf( '<a href="%s">%s</a>', esc_url( SNN_TR_Admin::link( array( 'doc' => 'terms', 'lang' => key( SNN_TR_Languages::targets() ), 'text' => 'term:' . $term->term_id . '|name' ) ) ), esc_html__( 'Translate', 'snn' ) );
		}
		return $actions;
	}

	/* Block editor */

	/** The languages of a post for the panel (route: translation/status). */
	public static function rows( $doc ) {
		$post = SNN_TR_Store::post( $doc );
		$view = $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '';
		$out  = array();
		foreach ( SNN_TR_Languages::targets() as $code => $l ) {
			$state = self::state( $doc, $code );
			$out[] = array( 'code' => $code, 'name' => $l[0], 'state' => $state[0], 'text' => $state[1], 'edit' => SNN_TR_Admin::link( array( 'doc' => $doc, 'lang' => $code ) ), 'view' => $view ? SNN_TR_Front::url( $view, $code ) : '' );
		}
		return $out;
	}

	public static function panel() {
		$post = get_post();
		if ( ! is_admin() || ! $post || ! SNN_TR_Languages::targets() || ! in_array( $post->post_type, SNN_TR_Counts::types(), true ) || 'post' !== ( get_current_screen()->base ?? '' ) ) {
			return;
		}
		$file = __DIR__ . '/assets/panel.js';
		wp_enqueue_script( 'snn-translation-panel', SNN_URL_ASSETS_TRANSLATION . 'panel.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-data', 'wp-api-fetch', 'wp-i18n' ), filemtime( $file ), true );
		wp_set_script_translations( 'snn-translation-panel', 'snn', get_template_directory() . '/languages' );
	}
}
