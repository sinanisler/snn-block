<?php
/**
 * The text of a page. SNN blocks keep their text in attributes, so reading the saved HTML finds nothing: this walks
 * the blocks (components included) and returns what a visitor reads, without rendering the page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Text {

	/** Plain text: no tags, entities decoded, single spaces. */
	public static function plain( $html ) {
		$html = preg_replace( '#<(script|style)\b.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<(?:br|/p|/div|/li|/h[1-6]|/td)\b[^>]*>#i', ' ', $html );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** Shortens at a word. */
	public static function cut( $text, $max = 155 ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$short = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $short, ' ' );
		return rtrim( $space > $max / 2 ? mb_substr( $short, 0, $space ) : $short, " ,.;:–-" ) . '…';
	}

	/** The content of a post in the language of the request. */
	private static function content( WP_Post $post ) {
		if ( class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ) {
			return (string) SNN_Dynamic_Data::with_post( $post, function () use ( $post ) {
				return SNN_TR_Front::content( $post->post_content );
			} );
		}
		return $post->post_content;
	}

	/** The texts of a post in order: list of array( tag, text ). Tag: h1-h6, p, button, html. */
	public static function parts( WP_Post $post ) {
		static $cache = array();
		$lang = class_exists( 'SNN_TR_Front' ) ? SNN_TR_Front::lang() : '';
		$key  = $post->ID . '|' . $lang . '|' . md5( $post->post_content );
		if ( ! isset( $cache[ $key ] ) ) {
			$out = array();
			self::walk( parse_blocks( self::content( $post ) ), $post, $out, 0 );
			$cache = array_slice( $cache, -50, null, true );
			$cache[ $key ] = $out;
		}
		return $cache[ $key ];
	}

	private static function walk( array $blocks, WP_Post $post, array &$out, $depth ) {
		if ( $depth > 40 ) {
			return;
		}
		foreach ( $blocks as $b ) {
			$name  = (string) $b['blockName'];
			$attrs = is_array( $b['attrs'] ) ? $b['attrs'] : array();
			if ( ! empty( $attrs['query']['enabled'] ) ) {
				continue; // The texts in a loop are other posts'.
			}
			if ( SNN_Components::BLOCK === $name ) {
				$master = SNN_Components::master( $attrs['componentId'] ?? 0 );
				if ( $master ) {
					$props = SNN_Components::props( $master->ID );
					$inner = (array) apply_filters( 'snn_component_blocks', parse_blocks( $master->post_content ), $master->ID );
					$inner = SNN_Components::apply( $inner, SNN_Components::overrides( $props, SNN_Components::clean_instance_props( $attrs['props'] ?? array(), $props ) ) );
					self::walk( $inner, $post, $out, $depth + 10 );
				}
			} elseif ( 0 === strpos( $name, 'snn/' ) ) {
				$text = '';
				$tag  = strtolower( (string) ( $attrs['tagName'] ?? 'p' ) );
				if ( 'snn/code' === $name ) {
					$text = $attrs['code'] ?? '';
					$tag  = 'html';
				} else {
					foreach ( array( 'dynamicSource', 'content', 'text' ) as $field ) {
						if ( isset( $attrs[ $field ] ) && is_string( $attrs[ $field ] ) && '' !== $attrs[ $field ] ) {
							$text = $attrs[ $field ];
							break;
						}
					}
					$tag = 'snn/button' === $name ? 'button' : ( preg_match( '/^h[1-6]$/', $tag ) ? $tag : 'p' );
				}
				if ( is_string( $text ) && '' !== $text ) {
					$text = false !== strpos( $text, '{' ) && 'html' !== $tag ? SNN_Dynamic_Data::render( $text, array( 'post_id' => $post->ID ), 'plain' ) : $text;
					self::add( $out, $tag, $text );
				}
			} elseif ( '' === $name || ! $b['innerBlocks'] ) {
				$html = strip_shortcodes( (string) $b['innerHTML'] );
				if ( preg_match_all( '#<(h[1-6]|p|li)\b[^>]*>(.*?)</\1>#is', $html, $m, PREG_SET_ORDER ) ) {
					foreach ( $m as $hit ) {
						self::add( $out, 'li' === strtolower( $hit[1] ) ? 'p' : strtolower( $hit[1] ), $hit[2] );
					}
				} else {
					foreach ( preg_split( '/\n\s*\n/', $html ) as $piece ) {
						self::add( $out, 'p', $piece );
					}
				}
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				self::walk( $b['innerBlocks'], $post, $out, $depth + 1 );
			}
		}
	}

	/** The library pictures of a page in order: list of attachment IDs. */
	public static function pictures( WP_Post $post ) {
		$out  = array();
		$walk = function ( array $blocks, $depth ) use ( &$walk, &$out ) {
			foreach ( $depth > 40 ? array() : $blocks as $b ) {
				$attrs = is_array( $b['attrs'] ) ? $b['attrs'] : array();
				if ( ! empty( $attrs['query']['enabled'] ) ) {
					continue; // Pictures of other posts.
				}
				if ( SNN_Components::BLOCK === $b['blockName'] ) {
					$master = SNN_Components::master( $attrs['componentId'] ?? 0 );
					if ( $master ) {
						$props = SNN_Components::props( $master->ID );
						$walk( SNN_Components::apply( parse_blocks( $master->post_content ), SNN_Components::overrides( $props, SNN_Components::clean_instance_props( $attrs['props'] ?? array(), $props ) ) ), $depth + 10 );
					}
				} elseif ( ! empty( $attrs['imageId'] ) ) {
					$out[] = (int) $attrs['imageId'];
				} elseif ( preg_match_all( '/wp-image-(\d+)/', (string) $b['innerHTML'], $m ) ) {
					$out = array_merge( $out, array_map( 'intval', $m[1] ) );
				}
				$walk( $b['innerBlocks'] ?? array(), $depth + 1 );
			}
		};
		$walk( parse_blocks( $post->post_content ), 0 );
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/** The components a page uses, also inside each other: list of IDs. */
	public static function components( $content, $depth = 0 ) {
		$out = array();
		if ( $depth < 10 && preg_match_all( '/"componentId":\s*"?(\d+)/', (string) $content, $m ) ) {
			foreach ( array_unique( array_map( 'intval', $m[1] ) ) as $id ) {
				$master = get_post( $id );
				$out    = array_merge( $out, array( $id ), $master ? self::components( $master->post_content, $depth + 1 ) : array() );
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function add( array &$out, $tag, $html ) {
		$text = self::plain( $html );
		if ( '' !== $text ) {
			$out[] = array( $tag, $text );
		}
	}

	/** A description: the excerpt when there is one, else the first sentences of the page. */
	public static function excerpt( WP_Post $post, $max = 155 ) {
		if ( '' !== $post->post_password ) {
			return '';
		}
		if ( '' !== trim( $post->post_excerpt ) ) {
			return self::cut( self::plain( apply_filters( 'get_the_excerpt', $post->post_excerpt, $post ) ), $max );
		}
		$parts = self::parts( $post );
		$out   = '';
		foreach ( array( 40, 1 ) as $least ) { // Real sentences first, then anything that is not a heading or a button.
			foreach ( $parts as $part ) {
				if ( in_array( $part[0], array( 'p', 'html' ), true ) && mb_strlen( $part[1] ) >= $least ) {
					$out .= ( '' === $out ? '' : ( preg_match( '/[.!?…:]$/u', $out ) ? ' ' : '. ' ) ) . $part[1];
					if ( mb_strlen( $out ) >= 110 ) {
						break;
					}
				}
			}
			if ( '' !== $out ) {
				break;
			}
		}
		return self::cut( $out, $max );
	}

	/** The page as text for an AI: headings marked with #. */
	public static function outline( WP_Post $post, $max = 6000 ) {
		$lines = array();
		foreach ( self::parts( $post ) as $part ) {
			$lines[] = ( 'h' === $part[0][0] && 'html' !== $part[0] ? str_repeat( '#', (int) $part[0][1] ) . ' ' : '' ) . $part[1];
		}
		return mb_substr( implode( "\n", $lines ), 0, $max );
	}

	public static function words( $text ) {
		return preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', $text );
	}
}
