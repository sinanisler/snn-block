<?php
/**
 * The text of a segment.
 *
 * A sentence stays whole and its HTML stays in it. Between the browser, the AI and the database each tag is a numbered
 * marker, as in the XLIFF format of translation agencies:
 *   'Ship <strong>faster</strong><br>now'  is  'Ship <1>faster</1><2/>now'
 * The editor shows the markers as what they are: bold, a link, a line break. On the way back they become the source's
 * own tags with all their attributes, and everything else is escaped, so a translation can never add script or a tag of
 * its own. What a translator may do with a marker (rules()):
 *   formatting (bold, italic, a span, a line break)   may be left out, moved and used more than once
 *   a link                                            must be there, may be moved and used more than once
 *   a tag with a placeholder in it, any other tag     must be there exactly once: the code around it counts on it
 * In texts of the website (not of plugins) <b>, <i> and <br/> add bold, italic and a line break the source does not have.
 *
 * Dynamic tags ({post_title}) and printf placeholders (%s) must be the same as in the source: a translation can never
 * read data the source does not show, nor break the code that fills the placeholders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Text {

	const MARKER = '#(</?\d+/?>|</?[bi]>|<br/>)#';
	/** The markers a translator can add, and what they become. */
	const ADDED = array( '<b>' => '<strong>', '</b>' => '</strong>', '<i>' => '<em>', '</i>' => '</em>', '<br/>' => '<br>' );
	/** Tags that only change how words look. */
	const FORMATS = array( 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'ins', 'small', 'big', 'sub', 'sup', 'mark', 'code', 'kbd', 'samp', 'var', 'tt', 'abbr', 'cite', 'dfn', 'q', 'span', 'font', 'bdi', 'bdo', 'time', 'data', 'br', 'wbr' );
	const PRINTF = '/%(?:\d+\$)?[-+0\']*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]/';
	const VOIDS  = array( 'br', 'img', 'wbr', 'hr', 'input' );
	const MAX    = 20000;
	/** The words inside a dynamic tag that people read: {post_title @fallback:'No title'}. */
	const TAG_WORDS = "/@(fallback|before|after|then|else|with|prev[-_]text|next[-_]text|prev|next):(?:'([^']*)'|\"([^\"]*)\"|([^\\s{}]*))/";

	/** Links and addresses stay right without a translation: they do not count as open. */
	public static function is_address( $type ) {
		return 'url' === $type || 'slug' === $type;
	}

	/** True when there is something to translate: a letter outside tags and dynamic tags, or in the words of a tag. */
	public static function has_words( $value ) {
		$text = preg_replace_callback(
			SNN_Dynamic_Data::PATTERN,
			function ( $m ) {
				preg_match_all( self::TAG_WORDS, $m[0], $words );
				return ' ' . implode( ' ', array_merge( $words[2], $words[3], $words[4] ) ) . ' ';
			},
			wp_strip_all_tags( (string) $value )
		);
		return 1 === preg_match( '/\p{L}/u', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Text that merely looks like a marker ("Press <1>") is shown as &lt;1&gt;, so it is never taken for one. */
	private static function literal( $text ) {
		return preg_replace( '#<(/?\d+/?|/?[bi]|br/)>#', '&lt;$1&gt;', $text );
	}

	/** HTML as markers: array( 'text' => shown, 'tags' => array( marker => original tag ) ). */
	public static function split( $html ) {
		$text = '';
		$tags = array();
		$open = array();
		$n    = 0;
		foreach ( wp_html_split( (string) $html ) as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$text .= self::literal( html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				continue;
			}
			if ( ! preg_match( '#^<[/!?a-z]#i', $part ) || preg_match( '#^</?\d#', $part ) ) {
				$text .= self::literal( $part ); // Not a tag: "a < b" or a written <1>.
				continue;
			}
			if ( preg_match( '#^</\s*([a-z0-9-]+)#i', $part, $m ) ) {
				$name = strtolower( $m[1] );
				for ( $k = count( $open ) - 1; $k >= 0; $k-- ) {
					if ( $open[ $k ][0] === $name ) {
						$marker          = '</' . $open[ $k ][1] . '>';
						$tags[ $marker ] = $part;
						$text           .= $marker;
						array_splice( $open, $k, 1 );
						break;
					}
				}
				continue;
			}
			if ( ! preg_match( '#^<([a-z][a-z0-9-]*)#i', $part, $m ) ) {
				continue; // A comment or a stray declaration is left out of the translation.
			}
			$name = strtolower( $m[1] );
			++$n;
			if ( in_array( $name, self::VOIDS, true ) || '/>' === substr( $part, -2 ) ) {
				$marker = '<' . $n . '/>';
			} else {
				$marker = '<' . $n . '>';
				$open[] = array( $name, $n );
			}
			$tags[ $marker ] = $part;
			$text           .= $marker;
		}
		return array( 'text' => $text, 'tags' => $tags );
	}

	/** Markers back to HTML. Null when they no longer fit the source (the caller keeps the source text). */
	public static function join( $target, $source_html ) {
		$source = self::split( $source_html );
		if ( is_wp_error( self::check_markers( $target, $source['text'], $source['tags'], true ) ) ) {
			return null;
		}
		$out = '';
		foreach ( preg_split( self::MARKER, $target, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
			$out .= 0 === $i % 2
				? preg_replace( '#&amp;lt;(/?\d+/?|/?[bi]|br/)&amp;gt;#', '&lt;$1&gt;', str_replace( "\xc2\xa0", '&nbsp;', htmlspecialchars( $part, ENT_NOQUOTES, 'UTF-8' ) ) )
				: ( $source['tags'][ $part ] ?? ( self::ADDED[ $part ] ?? '' ) );
		}
		return $out;
	}

	/**
	 * What each marker of a source stands for: number => array( tag, name, need: it must be in the translation, once: not
	 * more than once ).
	 */
	public static function rules( array $tags ) {
		$out = array();
		foreach ( $tags as $marker => $tag ) {
			if ( '/' === $marker[1] ) {
				continue;
			}
			$name   = preg_match( '#^<([a-z][a-z0-9-]*)#i', $tag, $m ) ? strtolower( $m[1] ) : '';
			$filled = preg_match( self::PRINTF, $tag ) || preg_match( SNN_Dynamic_Data::PATTERN, $tag );
			$format = in_array( $name, self::FORMATS, true );

			$out[ preg_replace( '/\D/', '', $marker ) ] = array(
				'tag'  => $tag,
				'name' => $name,
				'need' => $filled || ! $format,
				'once' => $filled || ! ( $format || 'a' === $name ),
			);
		}
		return $out;
	}

	/**
	 * The markers of a translation: every one the source needs, none it does not have, pairs properly nested. $tags: the
	 * tags of the source, from split(). $add: bold, italic and line breaks may be added. $all: formatting that may be
	 * left out counts too (a first answer of the AI).
	 */
	public static function check_markers( $target, $source_shown, array $tags, $add = false, $all = false ) {
		preg_match_all( self::MARKER, $source_shown, $want );
		preg_match_all( self::MARKER, $target, $have );
		$rules = self::rules( $tags );
		$count = array_count_values( $have[0] );
		foreach ( $rules as $n => $rule ) {
			$open  = isset( $tags[ '<' . $n . '>' ] ) ? '<' . $n . '>' : '<' . $n . '/>';
			$times = $count[ $open ] ?? 0;
			if ( ! $times && ( $rule['need'] || $all ) ) {
				/* translators: %s: an HTML tag */
				return new WP_Error( 'snn_tr_markers', sprintf( __( 'This formatting of the source is missing in the translation: %s', 'snn' ), $rule['tag'] ) );
			}
			if ( $times > 1 && $rule['once'] ) {
				/* translators: %s: an HTML tag */
				return new WP_Error( 'snn_tr_markers', sprintf( __( 'This part of the source may be in the translation only once: %s', 'snn' ), $rule['tag'] ) );
			}
		}
		$stack = array();
		foreach ( $have[0] as $marker ) {
			$n = trim( $marker, '</>' );
			if ( ! ctype_digit( $n ) ? ! $add : ! in_array( $marker, $want[0], true ) ) {
				return new WP_Error( 'snn_tr_markers', __( 'The translation has formatting that this text cannot have.', 'snn' ) );
			}
			if ( '/' === substr( $marker, -2, 1 ) ) {
				continue;
			}
			if ( '/' !== $marker[1] ) {
				// A tag the source never closes does not have to be closed here either.
				if ( ! ctype_digit( $n ) || in_array( '</' . $n . '>', $want[0], true ) ) {
					$stack[] = $n;
				}
			} elseif ( array_pop( $stack ) !== $n ) {
				return new WP_Error( 'snn_tr_nesting', __( 'A formatting marker is closed in the wrong order.', 'snn' ) );
			}
		}
		return $stack ? new WP_Error( 'snn_tr_nesting', __( 'A formatting marker is not closed.', 'snn' ) ) : true;
	}

	/** The dynamic tags of a text without the words a translator may change in them, sorted. */
	private static function tags( $value ) {
		$tags = preg_replace( self::TAG_WORDS, "@$1:''", self::found( SNN_Dynamic_Data::PATTERN, $value ) );
		sort( $tags );
		return $tags;
	}

	/** The placeholders of a text with their numbers, sorted: "%s of %d" is %1$s, %2$d. So a changed order is noticed. */
	private static function placeholders( $value ) {
		preg_match_all( self::PRINTF, (string) $value, $m );
		$n   = 0;
		$out = array();
		foreach ( $m[0] as $p ) {
			$out[] = '%%' === $p || preg_match( '/^%\d+\$/', $p ) ? $p : '%' . ( ++$n ) . '$' . substr( $p, 1 );
		}
		sort( $out );
		return $out;
	}

	/**
	 * Markers back to the text of a plugin or theme. Unlike join() it keeps & and quotes as the source writes them,
	 * because such a text is also printed in emails and by JavaScript. A translation can still not add a tag.
	 */
	public static function code( $target, $source ) {
		$split = self::split( $source );
		if ( is_wp_error( self::check_markers( $target, $split['text'], $split['tags'] ) ) ) {
			return null;
		}
		$entities = (bool) preg_match( '/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i', $source );
		$out      = '';
		foreach ( preg_split( self::MARKER, $target, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
			if ( $i % 2 ) {
				$out .= $split['tags'][ $part ] ?? '';
				continue;
			}
			$part = preg_replace( '#<(?=[a-z/!?])#i', '&lt;', $entities ? str_replace( array( '&', "\xc2\xa0" ), array( '&amp;', '&nbsp;' ), $part ) : $part );
			// A written <1> or <b> in the text.
			$part = preg_replace( '#&amp;lt;(/?\d+/?|/?[bi]|br/)&amp;gt;#', '&lt;$1&gt;', $part );
			$out .= $entities ? $part : preg_replace( '#&lt;(/?\d+/?)&gt;#', '<$1>', $part );
		}
		return $out;
	}

	/** A finished translation as a translator sees it, with the marker numbers of its source: its tags may stand in another order. */
	public static function shown_as( $translation, $source ) {
		$have = self::split( $translation );
		$want = self::split( $source )['tags'];
		if ( ! $have['tags'] ) {
			return $have['text'];
		}
		$map  = array();
		$used = array();
		foreach ( $have['tags'] as $marker => $tag ) {
			if ( '/' === $marker[1] ) {
				continue;
			}
			foreach ( $want as $to => $same ) {
				if ( $same === $tag && '/' !== $to[1] && ! isset( $used[ $to ] ) ) {
					$used[ $to ]                                 = 1;
					$map[ preg_replace( '/\D/', '', $marker ) ] = preg_replace( '/\D/', '', $to );
					break;
				}
			}
		}
		if ( count( $map ) !== count( array_unique( preg_replace( '/\D/', '', array_keys( $have['tags'] ) ) ) ) ) {
			return $have['text']; // Other tags than the source's.
		}
		return preg_replace_callback( '#<(/?)(\d+)(/?)>#', function ( $m ) use ( $map ) {
			return '<' . $m[1] . $map[ $m[2] ] . $m[3] . '>';
		}, $have['text'] );
	}

	/** The number of words people read in a text. Languages written without spaces are counted by their characters. */
	public static function words( $value ) {
		$text = preg_replace( array( SNN_Dynamic_Data::PATTERN, self::PRINTF ), ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', (string) $value ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$dense = preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text );
		$thai  = preg_match_all( '/[\p{Thai}\p{Lao}\p{Khmer}]/u', $text );
		$text  = preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}]+/u', ' ', $text );
		// About five characters make a Thai word.
		return (int) $dense + (int) ceil( $thai / 5 ) + (int) preg_match_all( "/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:['’\-.][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*/u", $text );
	}

	/** Every match of a pattern, sorted. */
	private static function found( $pattern, $value ) {
		preg_match_all( $pattern, (string) $value, $m );
		sort( $m[0] );
		return $m[0];
	}

	/**
	 * What a translator typed, cleaned and checked. $type: rich, text or url. $source: the text as the translator sees
	 * it. $code: a text of the theme or a plugin, whose %s placeholders must stay. $tags, $all: see check_markers(). Returns the string to store ('' means not translated) or a WP_Error to show.
	 */
	public static function clean_target( $type, $target, $source, $code = true, array $tags = array(), $all = false ) {
		$target = wp_check_invalid_utf8( (string) $target );
		if ( '' === trim( $target ) ) {
			return '';
		}
		if ( mb_strlen( $target ) > self::MAX ) {
			return new WP_Error( 'snn_tr_long', __( 'This translation is too long.', 'snn' ) );
		}
		if ( 'url' === $type ) {
			$target = trim( $target );
			if ( $target === $source ) {
				return $target;
			}
			if ( self::found( SNN_Dynamic_Data::PATTERN, $source . ' ' . $target ) ) {
				return new WP_Error( 'snn_tr_url_tags', __( 'A link with a dynamic tag cannot be changed.', 'snn' ) );
			}
			if ( ! preg_match( '#^(?:[/\#?]|[a-z][a-z0-9+.-]*:)#i', $target ) ) {
				// esc_url_raw() would turn "contact/" into the website http://contact/.
				if ( ! preg_match( '#^[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?:[/?\#:]|$)#i', $target ) ) {
					return new WP_Error( 'snn_tr_url_start', __( 'Start a link to a page of this website with /, for example /contact/, and any other with https://.', 'snn' ) );
				}
				$target = 'https://' . $target;
			}
			$url = esc_url_raw( $target );
			return '' === $url ? new WP_Error( 'snn_tr_url', __( 'This is not a usable link address.', 'snn' ) ) : $url;
		}
		$target = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', str_replace( array( "\r\n", "\r" ), "\n", $target ) );
		if ( self::tags( $target ) !== self::tags( $source ) ) {
			return new WP_Error( 'snn_tr_tags', __( 'Keep the dynamic tags {…} of the source as they are. Only words in quotes after @fallback, @before and @after may change.', 'snn' ) );
		}
		$placeholders = $code ? self::placeholders( $source ) : array();
		if ( $placeholders && ( self::placeholders( $target ) !== $placeholders || substr_count( $target, '%' ) !== substr_count( $source, '%' ) ) ) {
			return new WP_Error( 'snn_tr_printf', __( 'Keep the placeholders like %s or %d of the source, in the same order. To change the order, number them: %1$s, %2$s.', 'snn' ) );
		}
		if ( 'rich' === $type ) {
			$ok = self::check_markers( $target, $source, $tags, ! $code, $all );
			return is_wp_error( $ok ) ? $ok : $target;
		}
		return SNN_Block::plain_text( $target );
	}
}
