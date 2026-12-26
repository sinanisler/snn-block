<?php
/**
 * Options of dynamic tags: what can be done to a value, the same for every tag.
 *
 *   {the_title @words:6}   {cf_price @times:1.19 @decimals:2}   {cf_stock @is:0 @then:'Sold out' @else:'Available'}
 *
 * A value stands in single or double quotes when it has spaces, and may hold a tag itself: @fallback:'{the_title}'.
 * The order they work in does not depend on the order they are typed in, but for calculations: those go from left to right.
 * WordPress's functions do the work where there is one.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Tag_Options {

	const COMPARE = array( 'is' => '==', 'is_not' => '!=', 'has' => 'contains', 'more' => '>', 'less' => '<' );
	const MATH    = array( 'plus', 'minus', 'times', 'divided_by' );
	const TIME    = array( 'until', 'since', 'days', 'relative' );

	/** The options of every tag. */
	const ALL = array( 'fallback', 'before', 'after', 'id', 'then', 'else', 'decimals', 'words', 'chars', 'upper', 'lower', 'capitalize', 'replace', 'with', 'link', 'newtab', 'tel', 'mailto', 'plain' );

	/** The options only some tags read; the names of WordPress's own arguments. */
	const SOME = array( 'sep', 'limit', 'format', 'show', 'size', 'in_same_term', 'excluded_terms', 'taxonomy', 'from', 'to', 'start_at', 'pad', 'prev_text', 'next_text', 'mid_size', 'end_size', 'show_all', 'prev_next' );

	/** Older modifier names, kept working: old => core argument name. */
	const ALIASES = array( 'same_term' => 'in_same_term', 'prev' => 'prev_text', 'next' => 'next_text' );

	/** Every option there is. $more: the ones of a tag added by code. */
	public static function known( array $more = array() ) {
		return array_merge( self::ALL, array_keys( self::COMPARE ), self::MATH, self::TIME, self::SOME, $more );
	}

	/** @fallback:'text' @from:Y-m-d and so on, as key => value. */
	public static function parse( $string ) {
		$out = array();
		preg_match_all( '/@([a-z_-]+)(?::(?:\'([^\']*)\'|"([^"]*)"|([^\s{}]*)))?/', (string) $string, $all, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
		foreach ( $all as $m ) {
			$name = str_replace( '-', '_', $m[1] ); // @start-at and @start_at are the same.
			// Rich text keeps & and < as entities.
			$out[ self::ALIASES[ $name ] ?? $name ] = html_entity_decode( (string) ( $m[2] ?? $m[3] ?? $m[4] ?? '' ), ENT_QUOTES, 'UTF-8' );
		}
		return $out;
	}

	/** Whether a value passes the comparison in the options; null when there is none and nothing to choose between. */
	public static function holds( array $o, $plain ) {
		$asked = array_intersect_key( $o, self::COMPARE );
		if ( ! $asked ) {
			return isset( $o['then'] ) || isset( $o['else'] ) ? '' !== trim( $plain ) : null;
		}
		foreach ( $asked as $name => $other ) {
			// Nothing is not more or less than something.
			if ( in_array( $name, array( 'more', 'less' ), true ) && '' === trim( $plain ) ) {
				return false;
			}
			if ( ! SNN_Block_Tools::compare( trim( $plain ), self::COMPARE[ $name ], trim( $other ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** A point in time as asked for by @until, @since, @relative or @days. Empty when it does not fit: @until of a past day. */
	public static function time( array $o, $stamp ) {
		if ( ! $stamp ) {
			return '';
		}
		$now = time();
		if ( isset( $o['days'] ) ) {
			$day = fn( $t ) => date_create_immutable( wp_date( 'Y-m-d', $t ), new DateTimeZone( 'UTC' ) );
			return (string) (int) $day( $now )->diff( $day( $stamp ) )->format( '%r%a' );
		}
		$span = human_time_diff( $now, $stamp );
		if ( isset( $o['until'] ) ) {
			return $stamp > $now ? $span : '';
		}
		if ( isset( $o['since'] ) ) {
			return $stamp <= $now ? $span : '';
		}
		/* translators: %s: a time span such as "3 days" */
		return sprintf( $stamp > $now ? __( 'in %s', 'snn' ) : __( '%s ago', 'snn' ), $span );
	}

	/** Changes the words of a text or of HTML; its elements and entities stay as they are. */
	private static function words_of( $text, $is_html, callable $change ) {
		if ( ! $is_html ) {
			return $change( $text );
		}
		$text = str_replace( array( '&#8217;', '&rsquo;' ), '’', $text ); // One word: don’t.
		return preg_replace_callback( '/(<!--.*?-->|<(script|style)\b.*?<\/\2>|<[^>]*>|&#?\w+;)|[^<&]+/s', fn( $m ) => isset( $m[1] ) && '' !== $m[1] ? $m[0] : $change( $m[0] ), $text );
	}

	/** The value after its options: array( text, is_html ). $link: where @link leads. $html: for the page, else plain text. */
	public static function apply( $text, $is_html, array $o, $link, $html ) {
		$plain = fn() => $is_html ? html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) : $text;
		if ( isset( $o['plain'] ) ) {
			$text    = $plain();
			$is_html = false;
		}

		// Numbers. A value that is none stays as it is.
		$math = array_intersect_key( $o, array_flip( self::MATH ) );
		if ( $math || isset( $o['decimals'] ) ) {
			$number = trim( $plain() );
			if ( is_numeric( $number ) ) {
				$number = (float) $number;
				foreach ( $math as $name => $by ) {
					if ( ! is_numeric( $by ) || ( 'divided_by' === $name && 0.0 === (float) $by ) ) {
						continue;
					}
					$by     = (float) $by;
					$number = array( 'plus' => $number + $by, 'minus' => $number - $by, 'times' => $number * $by, 'divided_by' => 'divided_by' === $name ? $number / $by : 0 )[ $name ];
				}
				$text    = isset( $o['decimals'] ) ? number_format_i18n( $number, min( 10, absint( $o['decimals'] ) ) ) : (string) round( $number, 10 );
				$text    = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
				$is_html = false;
			}
		}

		// Length.
		if ( absint( $o['words'] ?? 0 ) ) {
			$text    = html_entity_decode( wp_trim_words( $is_html ? $text : esc_html( $text ), absint( $o['words'] ), '…' ), ENT_QUOTES, 'UTF-8' );
			$is_html = false;
		}
		if ( absint( $o['chars'] ?? 0 ) ) {
			$text    = trim( $plain() );
			$max     = absint( $o['chars'] );
			$text    = mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max ) ) . '…' : $text;
			$is_html = false;
		}

		// Words.
		foreach ( array( 'upper' => MB_CASE_UPPER, 'lower' => MB_CASE_LOWER, 'capitalize' => MB_CASE_TITLE ) as $name => $case ) {
			if ( isset( $o[ $name ] ) ) {
				$text = self::words_of( $text, $is_html, fn( $t ) => mb_convert_case( $t, $case, 'UTF-8' ) );
			}
		}
		if ( '' !== ( $o['replace'] ?? '' ) ) {
			$with = $o['with'] ?? '';
			$text = self::words_of( $text, $is_html, fn( $t ) => str_replace( $o['replace'], $is_html ? esc_html( $with ) : $with, $t ) );
		}

		// Links. In a link field or an attribute (plain) the phone and mail options give the address itself.
		if ( isset( $o['tel'] ) || isset( $o['mailto'] ) ) {
			$shown  = trim( $plain() );
			$mail   = isset( $o['mailto'] );
			$target = $mail ? sanitize_email( $shown ) : preg_replace( '/[^\d+*#]/', '', str_replace( '(0)', '', $shown ) );
			if ( '' === $target ) {
				return array( $text, $is_html );
			}
			if ( ! $html ) {
				return array( ( $mail ? 'mailto:' : 'tel:' ) . $target, false );
			}
			// antispambot() writes the address so that simple robots do not read it.
			$text = $mail ? '<a href="mailto:' . antispambot( $target, 1 ) . '">' . antispambot( $shown ) . '</a>' : '<a href="' . esc_url( 'tel:' . $target ) . '">' . esc_html( $shown ) . '</a>';
			return array( $text, true );
		}
		if ( ! $html ) {
			return array( $text, $is_html );
		}
		if ( isset( $o['link'] ) && ! ( $is_html && preg_match( '/<a\s/i', $text ) ) ) {
			$url = esc_url( '' !== $o['link'] ? $o['link'] : $link );
			if ( '' !== $url && '' !== trim( $text ) ) {
				$text    = '<a href="' . $url . '">' . ( $is_html ? $text : esc_html( $text ) ) . '</a>';
				$is_html = true;
			}
		}
		if ( isset( $o['newtab'] ) && $is_html ) {
			$tags = new WP_HTML_Tag_Processor( $text );
			while ( $tags->next_tag( 'a' ) ) {
				$tags->set_attribute( 'target', '_blank' );
				$rel = array_filter( explode( ' ', (string) $tags->get_attribute( 'rel' ) ) );
				$tags->set_attribute( 'rel', implode( ' ', array_unique( array_merge( $rel, array( 'noopener' ) ) ) ) );
			}
			$text = $tags->get_updated_html();
		}
		return array( $text, $is_html );
	}

	/** What is wrong with the tags of a text, for the field in the editor: tags and options there are not. */
	public static function notes( $text ) {
		$out = array();
		preg_match_all( SNN_Dynamic_Data::PATTERN, (string) $text, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$custom = SNN_Dynamic_Data::custom()[ $m[1] ] ?? null;
			if ( ! $custom && ! SNN_Dynamic_Data::is_tag( $m[1] ) ) {
				/* translators: %s: the name of a dynamic tag */
				$out[] = sprintf( __( 'There is no tag %s.', 'snn' ), '{' . $m[1] . '}' );
				continue;
			}
			$options = self::parse( $m[3] ?? '' );
			foreach ( array_diff( array_keys( $options ), self::known( $custom['options'] ?? array() ) ) as $name ) {
				/* translators: %s: the name of an option */
				$out[] = sprintf( __( 'There is no option %s.', 'snn' ), '@' . $name );
			}
			if ( 'do_shortcode' !== $m[1] && preg_match( '/\s@[a-z_-]+/', $m[2] ?? '', $lost ) ) {
				/* translators: %s: the name of an option */
				$out[] = sprintf( __( 'The value of %s is not closed: it needs the same quotation mark at both ends.', 'snn' ), trim( $lost[0] ) );
			}
			foreach ( $options as $value ) {
				$out = array_merge( $out, false !== strpos( $value, '{' ) ? self::notes( $value ) : array() );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** For assistants (the MCP guide): option => what it does. */
	public static function guide() {
		return array(
			'@fallback:\'text\'' => 'shown when the value is empty; may hold a tag: @fallback:\'{the_title}\'',
			'@before, @after'    => 'text around the value, only when there is one',
			'@id:42'             => 'read another post (for term tags: another term). Only what visitors may see',
			'@words:6, @chars:40' => 'shorten',
			'@upper, @lower, @capitalize' => 'case',
			'@replace:\'a\' @with:\'b\'' => 'replace; without @with it is removed',
			'@plus, @minus, @times, @divided_by' => 'calculate, from left to right',
			'@decimals:2'        => 'a number as people write it in the language of the site',
			'@is, @is_not, @has, @more, @less' => 'compare, with @then:\'text\' and @else:\'text\'. Only @then/@else: filled or empty',
			'@until, @since, @relative, @days' => 'for dates: "3 days" to go, "3 days" past, "3 days ago" or "in 3 days", the number of days',
			'@link, @newtab'     => 'link to the post, term, author or the address given: @link:\'https://…\'',
			'@tel, @mailto'      => 'phone and mail links; in a link field the address itself',
			'@plain'             => 'without HTML',
			'@limit:1 @format:ul @show:slug @sep:\', \'' => 'for lists of terms',
		);
	}
}
