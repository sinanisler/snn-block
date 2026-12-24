<?php
/**
 * SNN Settings → Search Logs: what visitors look for, and what they do not find. Each word is counted, with the number of
 * results and the last day; nothing about the visitor (owner, 24 Dec 2026). A word can lead straight to a page. Words are
 * terms of the taxonomy snn_search_count, as in the first version. Docs: docs/logs.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/logs/activity.php';

class SNN_Searches {

	const PAGE = 'snn-search-logs';
	const TAX  = 'snn_search_count';
	const MOST = 1000;
	/** Option: word (small letters) => address. */
	const LEADS = 'snn_search_leads';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'types' ) );
		add_action( 'template_redirect', array( __CLASS__, 'seen' ), 5 );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Search Logs', 'snn' ), __( 'Search Logs', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div class="wrap snn-seo snn-logs"><h1>' . esc_html__( 'Search Logs', 'snn' ) . '</h1><hr class="wp-header-end"><div id="snn-searches"><p class="snn-seo-soft">' . esc_html__( 'Loading…', 'snn' ) . '</p></div></div>';
			} );
		} );
		add_action( 'admin_enqueue_scripts', function () {
			if ( self::PAGE === ( $_GET['page'] ?? '' ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				self::forget_old();
				snn_logs_assets( 'snnSearches', self::state() );
			}
		} );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/searches', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	/** snn_search_logs and the two old taxonomies exist only so that what the first version stored can be removed. */
	public static function types() {
		register_post_type( 'snn_search_logs', array( 'public' => false, 'show_ui' => false, 'rewrite' => false ) );
		foreach ( array( self::TAX, 'snn_ip_address', 'snn_user_agent' ) as $tax ) {
			register_taxonomy( $tax, 'snn_search_logs', array( 'public' => false, 'show_ui' => false, 'rewrite' => false, 'hierarchical' => false, 'update_count_callback' => '_update_generic_term_count' ) ); // The entries were private.
		}
	}

	/** Single entries, IP addresses and browsers of the first version: gone, the counts of the words stay. */
	public static function forget_old() {
		if ( get_option( 'snn_searches_moved' ) ) {
			return;
		}
		foreach ( get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) ) as $term ) {
			update_term_meta( $term->term_id, 'searches', self::count( $term ) );
		}
		foreach ( get_posts( array( 'post_type' => 'snn_search_logs', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( get_terms( array( 'taxonomy' => array( 'snn_ip_address', 'snn_user_agent' ), 'hide_empty' => false ) ) as $term ) {
			wp_delete_term( $term->term_id, $term->taxonomy );
		}
		update_option( 'snn_searches_moved', 1, true );
	}

	public static function on() {
		return '1' === get_option( 'snn_search_logging_enabled' );
	}

	/** How often a word was searched. Older words only have the number of their entries. */
	public static function count( $term ) {
		return max( (int) get_term_meta( $term->term_id, 'searches', true ), (int) $term->count );
	}

	private static function key( $word ) {
		return mb_strtolower( trim( preg_replace( '/\s+/u', ' ', (string) $word ) ), 'UTF-8' );
	}

	/** A visitor searched. Page 2, feeds, robots and people who write on this website do not count. */
	public static function seen() {
		global $wp_query;
		if ( ! is_search() || is_feed() ) {
			return;
		}
		$word = self::key( get_search_query( false ) );
		$lead = ( (array) get_option( self::LEADS, array() ) )[ $word ] ?? '';
		if ( self::on() && ! is_paged() && ! current_user_can( 'edit_posts' ) && ! ( class_exists( 'SNN_Redirects' ) && SNN_Redirects::is_robot( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			self::add( $word, (int) $wp_query->found_posts );
		}
		if ( '' !== $lead && ! is_paged() ) {
			nocache_headers();
			wp_safe_redirect( class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ? SNN_TR_Front::url( home_url( $lead ), SNN_TR_Front::lang() ) : home_url( $lead ), 302, 'SNN' );
			exit;
		}
	}

	public static function add( $word, $found ) {
		$word = mb_substr( sanitize_text_field( self::key( $word ) ), 0, 190 );
		// Nobody searches for a mail address or a long number: that is personal data in the wrong field, or a robot.
		if ( '' === $word || is_email( $word ) || preg_match( '/@|https?:|\d{7,}/', $word ) ) {
			return;
		}
		$term = get_term_by( 'name', $word, self::TAX );
		if ( ! $term ) {
			$new  = wp_insert_term( wp_slash( $word ), self::TAX );
			$term = is_wp_error( $new ) ? null : get_term( $new['term_id'], self::TAX );
			self::trim();
		}
		if ( ! $term ) {
			return;
		}
		$months             = (array) get_term_meta( $term->term_id, 'months', true );
		$month              = wp_date( 'Y-m' );
		$months[ $month ]   = (int) ( $months[ $month ] ?? 0 ) + 1;
		$months             = array_filter( $months, 'is_int' );
		krsort( $months );
		update_term_meta( $term->term_id, 'searches', self::count( $term ) + 1 );
		update_term_meta( $term->term_id, 'months', array_slice( $months, 0, 13, true ) );
		update_term_meta( $term->term_id, 'last', wp_date( 'Y-m-d' ) );
		update_term_meta( $term->term_id, 'found', $found );
	}

	/** At most MOST words: the rarest and oldest go. */
	private static function trim() {
		if ( (int) wp_count_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) ) <= self::MOST ) {
			return;
		}
		$words = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'orderby' => 'term_id', 'order' => 'ASC' ) );
		usort( $words, fn( $a, $b ) => self::count( $a ) <=> self::count( $b ) );
		foreach ( array_slice( $words, 0, count( $words ) - self::MOST ) as $word ) {
			wp_delete_term( $word->term_id, self::TAX );
		}
	}

	public static function state() {
		$since = array( 'month' => array( wp_date( 'Y-m' ) ), 'three' => array_map( fn( $n ) => wp_date( 'Y-m', strtotime( wp_date( 'Y-m-15' ) . " -$n months" ) ), array( 0, 1, 2 ) ) );
		$words = array();
		$leads = (array) get_option( self::LEADS, array() );
		$terms = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'update_term_meta_cache' => true ) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$months  = (array) get_term_meta( $term->term_id, 'months', true );
			$found   = get_term_meta( $term->term_id, 'found', true );
			$sum     = fn( $list ) => array_sum( array_intersect_key( $months, array_flip( $list ) ) );
			$words[] = array(
				'id'    => $term->term_id,
				'word'  => html_entity_decode( $term->name, ENT_QUOTES ),
				'all'   => self::count( $term ),
				'month' => $sum( $since['month'] ),
				'three' => $sum( $since['three'] ),
				'last'  => (string) get_term_meta( $term->term_id, 'last', true ),
				'found' => '' === $found ? null : (int) $found,
				'lead'  => $leads[ self::key( $term->name ) ] ?? '',
			);
		}
		return array( 'on' => self::on(), 'words' => $words, 'home' => untrailingslashit( home_url() ), 'make' => admin_url( 'post-new.php?post_type=page&post_title=' ) );
	}

	public static function route( WP_REST_Request $r ) {
		switch ( (string) $r['do'] ) {
			case 'on':
				update_option( 'snn_search_logging_enabled', rest_sanitize_boolean( $r['on'] ) ? '1' : '0' );
				break;
			case 'remove':
				foreach ( (array) $r['ids'] as $id ) {
					wp_delete_term( (int) $id, self::TAX );
				}
				break;
			case 'clear':
				foreach ( get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
					wp_delete_term( $id, self::TAX );
				}
				break;
			case 'lead':
				$leads = (array) get_option( self::LEADS, array() );
				$word  = self::key( sanitize_text_field( (string) $r['word'] ) );
				$to    = trim( (string) $r['to'] );
				$to    = 0 === strpos( $to, home_url( '/' ) ) ? substr( $to, strlen( untrailingslashit( home_url() ) ) ) : $to;
				if ( '' === $to ) {
					unset( $leads[ $word ] );
				} elseif ( '' !== $word && preg_match( '#^/(?!/)#', $to ) ) {
					$leads[ $word ] = esc_url_raw( $to );
				} else {
					return new WP_Error( 'snn_lead', __( 'Enter a page of this website, such as /contact/.', 'snn' ), array( 'status' => 400 ) );
				}
				update_option( self::LEADS, $leads, true );
		}
		return self::state();
	}
}

SNN_Searches::init();
