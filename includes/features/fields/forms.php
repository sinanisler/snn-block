<?php
/**
 * The fields where people fill them in: the post editor, categories, user profiles, options pages and the lists of posts.
 * One screen part (assets/form.js) draws them all. Each group sends its values as one text (JSON), so a long form never
 * loses values to PHP's limit of 1000.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Fields_Forms {

	const NONCE = 'snn_fields_save';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_post' ) );
		add_action( 'edit_attachment', array( __CLASS__, 'save_post' ) );
		add_action( 'admin_init', array( __CLASS__, 'terms' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user' ) );
		add_action( 'admin_menu', array( __CLASS__, 'options_menu' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'lists' ) );
	}

	/* ---------- the form ---------- */

	public static function assets() {
		$file = fn( $f ) => array( SNN_URL . 'includes/features/fields/assets/' . $f, (string) filemtime( __DIR__ . '/assets/' . $f ) );
		wp_enqueue_media();
		wp_enqueue_style( 'leaflet-css', SNN_URL_ASSETS . 'css/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'leaflet-js', SNN_URL_ASSETS . 'js/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_style( 'snn-fields-form', $file( 'form.css' )[0], array( 'dashicons' ), $file( 'form.css' )[1] );
		wp_enqueue_script( 'snn-fields-form', $file( 'form.js' )[0], array( 'wp-i18n', 'wp-api-fetch', 'leaflet-js', 'snn-rich-text-editor' ), $file( 'form.js' )[1], true );
		wp_set_script_translations( 'snn-fields-form', 'snn', SNN_PATH . 'languages' );
	}

	/** One group, ready to be filled in. */
	public static function form( array $g, $kind, $id ) {
		self::assets();
		$values = array();
		$media  = array();
		$posts  = array();
		$note   = function ( array $f, $v ) use ( &$note, &$media, &$posts ) {
			if ( in_array( $f['type'], array( 'image', 'file', 'gallery' ), true ) ) {
				foreach ( array_filter( (array) $v ) as $m ) {
					$media[ $m ] = array( 'thumb' => (string) wp_get_attachment_image_url( $m, 'thumbnail' ), 'title' => wp_basename( (string) get_attached_file( $m ) ), 'alt' => (string) get_post_meta( $m, '_wp_attachment_image_alt', true ) );
				}
			} elseif ( 'related' === $f['type'] ) {
				foreach ( (array) $v as $p ) {
					$posts[ $p ] = self::post_name( $p );
				}
			} elseif ( 'rows' === $f['type'] ) {
				foreach ( $v as $row ) {
					foreach ( $f['fields'] as $s ) {
						$note( $s, $row[ $s['name'] ] ?? '' );
					}
				}
			}
		};
		foreach ( $g['fields'] as &$f ) {
			if ( 'note' === $f['type'] ) {
				continue;
			}
			$values[ $f['name'] ] = SNN_Fields::get( $kind, $id, $f );
			if ( 'rich' === $f['type'] && ! preg_match( '/<(p|div|ul|ol|h[1-6]|blockquote)\b/i', $values[ $f['name'] ] ) ) {
				$values[ $f['name'] ] = wpautop( $values[ $f['name'] ] );
			}
			$note( $f, $values[ $f['name'] ] );
			foreach ( isset( $f['fields'] ) ? array_keys( $f['fields'] ) : array() as $n ) {
				$f['fields'][ $n ] = self::for_form( $f['fields'][ $n ] );
			}
			$f = self::for_form( $f );
		}
		unset( $f );
		wp_nonce_field( self::NONCE, 'snn_fields_nonce', false );
		printf( '<div class="snn-fields" data-group="%s"><input type="hidden" name="snn_fields[%s]" value=""></div>', esc_attr( wp_json_encode( array( 'fields' => $g['fields'], 'values' => (object) $values, 'media' => (object) $media, 'posts' => (object) $posts ) ) ), esc_attr( $g['id'] ) );
	}

	private static function for_form( array $f ) {
		if ( isset( $f['choices'] ) ) {
			$all          = SNN_Fields::choices( $f );
			$f['options'] = array_map( fn( $k, $l ) => array( (string) $k, $l ), array_keys( $all ), $all );
		}
		if ( 'related' === $f['type'] ) {
			$f['many'] = get_post_type_object( $f['target'] )->labels->name ?? $f['target'];
		}
		return $f;
	}

	private static function post_name( $id ) {
		$p = get_post( $id );
		if ( ! $p ) {
			/* translators: %d: number of a post */
			return sprintf( __( 'Deleted (%d)', 'snn' ), $id );
		}
		$title = '' !== $p->post_title ? $p->post_title : '#' . $p->ID;
		return 'publish' === $p->post_status ? $title : $title . ' (' . ( get_post_status_object( $p->post_status )->label ?? $p->post_status ) . ')';
	}

	/** The values of the form that was sent, by group, or null when it is not ours. */
	private static function sent() {
		if ( empty( $_POST['snn_fields'] ) || ! is_array( $_POST['snn_fields'] ) || ! wp_verify_nonce( sanitize_key( $_POST['snn_fields_nonce'] ?? '' ), self::NONCE ) ) {
			return null;
		}
		return array_filter( array_map( fn( $json ) => is_string( $json ) ? json_decode( wp_unslash( $json ), true ) : null, $_POST['snn_fields'] ), 'is_array' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- SNN_Fields::clean() checks each value by its type.
	}

	private static function store( $kind, $id, $sub ) {
		$sent = self::sent();
		foreach ( $sent ? SNN_Fields::groups_for( $kind, $sub ) : array() as $g ) {
			if ( isset( $sent[ $g['id'] ] ) ) {
				SNN_Fields::save( $kind, $id, $sub, $sent[ $g['id'] ], false, array( $g ) );
			}
		}
		return null !== $sent;
	}

	/* ---------- posts ---------- */

	public static function boxes( $type ) {
		foreach ( SNN_Fields::groups_for( 'post', $type ) as $g ) {
			if ( $g['fields'] ) {
				add_meta_box( 'snn_fields_' . $g['id'], esc_html( $g['title'] ), fn( $post ) => self::form( $g, 'post', $post->ID ), $type, 'side' === $g['position'] ? 'side' : 'normal' );
			}
		}
	}

	public static function save_post( $id ) {
		// Only the post of the form, not another one that a plugin saves on the way.
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || (int) ( $_POST['post_ID'] ?? 0 ) !== (int) $id || ! current_user_can( 'edit_post', $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- sent() checks it.
			return;
		}
		self::store( 'post', $id, get_post_type( $id ) );
	}

	/* ---------- categories and other taxonomies ---------- */

	public static function terms() {
		$taxes = array_unique( array_merge( array(), ...array_map( fn( $g ) => $g['places']['taxes'], SNN_Fields::groups() ) ) );
		foreach ( $taxes as $tax ) {
			add_action( $tax . '_add_form_fields', function () use ( $tax ) {
				foreach ( SNN_Fields::groups_for( 'term', $tax ) as $g ) {
					echo '<div class="form-field snn-fields-term"><h3>' . esc_html( $g['title'] ) . '</h3>';
					self::form( $g, 'term', 0 );
					echo '</div>';
				}
			} );
			add_action( $tax . '_edit_form_fields', function ( $term ) use ( $tax ) {
				foreach ( SNN_Fields::groups_for( 'term', $tax ) as $g ) {
					echo '<tr class="form-field"><th scope="row">' . esc_html( $g['title'] ) . '</th><td>';
					self::form( $g, 'term', $term->term_id );
					echo '</td></tr>';
				}
			} );
			$save = function ( $id ) use ( $tax ) {
				if ( current_user_can( 'edit_term', $id ) ) {
					self::store( 'term', $id, $tax );
				}
			};
			add_action( 'created_' . $tax, $save );
			add_action( 'edited_' . $tax, $save );
		}
	}

	/* ---------- users ---------- */

	public static function user( $user ) {
		foreach ( SNN_Fields::groups_for( 'user' ) as $g ) {
			echo '<h2>' . esc_html( $g['title'] ) . '</h2><div class="snn-fields-user">';
			self::form( $g, 'user', $user->ID );
			echo '</div>';
		}
	}

	public static function save_user( $id ) {
		if ( current_user_can( 'edit_user', $id ) ) {
			self::store( 'user', $id, '' );
		}
	}

	/* ---------- options pages ---------- */

	public static function options_menu() {
		$pages = array();
		foreach ( SNN_Fields::groups_for( 'option' ) as $g ) {
			// The address of the older version, so bookmarks and role settings stay right. Groups with one name share a page.
			$pages[ 'snn_options_' . sanitize_title( $g['title'] ) ][] = $g;
		}
		foreach ( array_keys( $pages ) as $i => $slug ) {
			$groups = $pages[ $slug ];
			$g      = $groups[0];
			add_menu_page( $g['title'], esc_html( $g['title'] ), 'edit_pages', $slug, function () use ( $g, $groups ) {
				$saved = false;
				if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && current_user_can( 'edit_pages' ) ) {
					$saved = self::store( 'option', 0, '' );
				}
				echo '<div class="wrap snn-fields-options"><h1>' . esc_html( $g['title'] ) . '</h1>';
				if ( $saved ) {
					echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'snn' ) . '</p></div>';
				}
				echo '<form method="post">';
				foreach ( $groups as $one ) {
					echo '<div class="snn-fields-card">';
					self::form( $one, 'option', 0 );
					echo '</div>';
				}
				submit_button();
				echo '</form></div>';
			}, 'dashicons-' . $g['icon'], 81 + $i );
		}
	}

	/* ---------- a column in the list of posts, with Quick Edit ---------- */

	public static function lists() {
		$types = array_unique( array_merge( array(), ...array_map( fn( $g ) => $g['places']['types'], SNN_Fields::groups() ) ) );
		foreach ( $types as $type ) {
			$fields = array();
			foreach ( SNN_Fields::groups_for( 'post', $type ) as $g ) {
				foreach ( $g['fields'] as $f ) {
					if ( ! empty( $f['list'] ) ) {
						$fields[ 'snn_f_' . $f['name'] ] = $f;
					}
				}
			}
			if ( ! $fields ) {
				continue;
			}
			add_filter( "manage_{$type}_posts_columns", fn( $c ) => $c + array_map( fn( $f ) => esc_html( $f['label'] ), $fields ) );
			add_action( "manage_{$type}_posts_custom_column", function ( $col, $id ) use ( $fields ) {
				if ( isset( $fields[ $col ] ) ) {
					$v = SNN_Fields::get( 'post', $id, $fields[ $col ] );
					list( $text ) = SNN_Fields::show( $fields[ $col ], $v );
					printf( '<span class="snn-quick" data-name="%s" data-value="%s">%s</span>', esc_attr( $fields[ $col ]['name'] ), esc_attr( $v ), esc_html( wp_trim_words( wp_strip_all_tags( $text ), 12 ) ) );
				}
			}, 10, 2 );
			add_action( 'quick_edit_custom_box', function ( $col, $at ) use ( $fields, $type ) {
				if ( $at !== $type || ! isset( $fields[ $col ] ) ) {
					return;
				}
				$f    = $fields[ $col ];
				$name = 'name="snn_quick[' . esc_attr( $f['name'] ) . ']" data-snn-quick="' . esc_attr( $f['name'] ) . '"';
				echo '<fieldset class="inline-edit-col-left"><div class="inline-edit-col"><label><span class="title">' . esc_html( $f['label'] ) . '</span><span class="input-text-wrap">';
				if ( 'choice' === $f['type'] ) {
					echo "<select $name><option value=\"\">" . esc_html__( 'Please choose', 'snn' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
					foreach ( SNN_Fields::choices( $f ) as $k => $l ) {
						echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
					}
					echo '</select>';
				} elseif ( 'textarea' === $f['type'] ) {
					echo "<textarea rows=\"3\" $name></textarea>"; // phpcs:ignore WordPress.Security.EscapeOutput
				} else {
					$kind = array( 'date' => 'date', 'email' => 'email' )[ $f['type'] ] ?? 'text';
					echo "<input type=\"$kind\" $name value=\"\">"; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</span></label></div></fieldset>';
			}, 10, 2 );
		}
		add_action( 'save_post', function ( $id ) {
			if ( ! isset( $_POST['snn_quick'], $_POST['_inline_edit'] ) || ! is_array( $_POST['snn_quick'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_inline_edit'] ), 'inlineeditnonce' ) || (int) ( $_POST['post_ID'] ?? 0 ) !== (int) $id || ! current_user_can( 'edit_post', $id ) ) {
				return;
			}
			SNN_Fields::save( 'post', $id, get_post_type( $id ), wp_unslash( $_POST['snn_quick'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by type.
		} );
		add_action( 'admin_footer-edit.php', function () {
			echo '<script>if(window.inlineEditPost){(function(){var old=inlineEditPost.edit;inlineEditPost.edit=function(id){old.apply(this,arguments);id=typeof id==="object"?this.getId(id):id;document.querySelectorAll("#edit-"+id+" [data-snn-quick]").forEach(function(el){var s=document.querySelector("#post-"+id+" .snn-quick[data-name=\'"+el.dataset.snnQuick+"\']");el.value=s?s.dataset.value:""})}})()}</script>';
		} );
	}

	/* ---------- choosing related posts ---------- */

	public static function routes() {
		register_rest_route( 'snn/v1', '/fields/posts', array(
			'methods'             => 'GET',
			'permission_callback' => fn() => current_user_can( 'edit_posts' ),
			'args'                => array( 'type' => array( 'type' => 'string', 'required' => true ), 'search' => array( 'type' => 'string', 'default' => '' ) ),
			'callback'            => function ( WP_REST_Request $r ) {
				$type = sanitize_key( $r['type'] );
				// Only types some field connects to.
				$asked = false;
				foreach ( SNN_Fields::groups() as $g ) {
					foreach ( $g['fields'] as $f ) {
						$asked = $asked || in_array( $type, array_column( array_merge( array( $f ), $f['fields'] ?? array() ), 'target' ), true );
					}
				}
				if ( ! $asked || ! post_type_exists( $type ) ) {
					return array();
				}
				$search = sanitize_text_field( $r['search'] );
				$posts  = get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 's' => $search, 'search_columns' => array( 'post_title' ), 'numberposts' => 20, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => false ) );
				$posts  = array_filter( $posts, fn( $p ) => current_user_can( 'read_post', $p->ID ) );
				return array_values( array_map( fn( $p ) => array( 'id' => $p->ID, 'title' => self::post_name( $p->ID ) ), $posts ) );
			},
		) );
	}
}

SNN_Fields_Forms::init();
