<?php
/**
 * Finds the texts of a plugin or theme in its files: the calls of WordPress's translation functions in PHP and
 * JavaScript (also built, minified files), the titles in block.json and the plugin's own name and description. Nothing
 * of the plugin is run.
 *
 * A text is array( domain, context, single, plural, note, ref, js, area ). Texts of WordPress itself (no text domain)
 * are left out: they come with its language packs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Scan {

	/** Function => what its arguments are: t text, p plural, c context, d domain, - something else. */
	const PHP = array(
		'__'           => 'td',
		'_e'           => 'td',
		'esc_html__'   => 'td',
		'esc_html_e'   => 'td',
		'esc_attr__'   => 'td',
		'esc_attr_e'   => 'td',
		'_x'           => 'tcd',
		'_ex'          => 'tcd',
		'esc_html_x'   => 'tcd',
		'esc_attr_x'   => 'tcd',
		'_n'           => 'tp-d',
		'_nx'          => 'tp-cd',
		'_n_noop'      => 'tpd',
		'_nx_noop'     => 'tpcd',
	);
	const JS   = array( '__' => 'td', '_x' => 'tcd', '_n' => 'tp-d', '_nx' => 'tp-cd' );

	const SKIP = array( 'node_modules', '.git', '.github', 'tests', 'test', 'languages', 'bin' );
	/** Larger files are skipped: reading them would need too much memory. */
	const MAX_PHP = 3000000;
	const MAX_JS  = 12000000;

	/** Where people meet a text, judged by its file. */
	const WEBSITE = 0;
	const BOTH    = 1;
	const ADMIN   = 2;

	/** The files with texts below a folder (or the one file of a small plugin), relative to it, sorted. */
	public static function files( $dir, $only = '' ) {
		if ( '' !== $only ) {
			return array( $only );
		}
		$out  = array();
		$tree = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
				function ( $f ) {
					return $f->isDir() ? ! in_array( $f->getFilename(), self::SKIP, true ) : (bool) preg_match( '/\.(php|js)$|^block\.json$/', $f->getFilename() );
				}
			),
			RecursiveIteratorIterator::LEAVES_ONLY,
			RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $tree as $f ) {
			$out[ str_replace( '\\', '/', substr( $f->getPathname(), strlen( rtrim( $dir, '/\\' ) ) + 1 ) ) ] = 1;
		}
		foreach ( array_keys( $out ) as $path ) {
			// The same script twice: the readable one is enough.
			if ( '.min.js' === substr( $path, -7 ) && isset( $out[ substr( $path, 0, -7 ) . '.js' ] ) ) {
				unset( $out[ $path ] );
			}
		}
		$out = array_map( 'strval', array_keys( $out ) );
		sort( $out );
		return $out;
	}

	/** The texts of one file. $domain: the plugin's own, for calls that name it by a constant. */
	public static function file( $dir, $path, $domain, $theme = false ) {
		$full = rtrim( $dir, '/\\' ) . '/' . $path;
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$size = is_readable( $full ) ? (int) filesize( $full ) : 0;
		if ( ! $size || $size > ( 'php' === $ext ? self::MAX_PHP : self::MAX_JS ) ) {
			return array();
		}
		$code = (string) file_get_contents( $full );
		if ( 'json' === $ext ) {
			return self::block_json( $code, $path, $domain );
		}
		$out = $theme && 0 === strpos( $path, 'patterns/' ) ? self::pattern( $code, $path, $domain ) : array();
		if ( ! preg_match( '/_(?:_|e|x|ex|n|nx|n_noop|nx_noop)\)?\s*\(/', $code ) ) {
			return $out;
		}
		$area = self::area( $path );
		foreach ( 'php' === $ext ? self::php( $code, $domain ) : self::js( $code, $domain ) as $row ) {
			$row['ref']  = $path . ( $row['line'] ? ':' . $row['line'] : '' );
			$row['js']   = 'js' === $ext ? self::script( $path, $code ) : '';
			$row['area'] = $area;
			unset( $row['line'] );
			$out[] = $row;
		}
		return $out;
	}

	/** A script as WordPress looks its translations up; one that another script loads later is marked with "*". */
	private static function script( $path, $code ) {
		$path = preg_replace( '/\.min\.js$/', '.js', $path );
		return ( preg_match( '/webpackChunk|webpackJsonp/', substr( $code, 0, 600 ) ) ? '*' : '' ) . $path;
	}

	public static function area( $path ) {
		if ( preg_match( '#(^|[/_-])(wp-?)?(admin|dashboard|settings|onboarding|setup|wizard|upgrades?|updates?|cli|privacy|reports?|editor|importers?|exporters?|options)([/_.-]|$)#i', $path ) ) {
			return self::ADMIN;
		}
		return preg_match( '#(^|/)(templates?|public|front-?end|shortcodes?|themes|patterns|parts)(/|$)|(^|[/_.-])(front-?end|public|cart|checkout|widgets?|shortcodes?|comments|search|404)[_.-]#i', $path ) ? self::WEBSITE : self::BOTH;
	}

	private static function row( array $values, $domain, $line = 0, $note = '' ) {
		$text = $values['t'] ?? null;
		if ( ! is_string( $text ) || '' === $text || 'default' === $domain || ! SNN_TR_Text::has_words( preg_replace( SNN_TR_Text::PRINTF, ' ', $text ) ) ) {
			return null;
		}
		return array(
			'domain'  => $domain,
			'context' => (string) ( $values['c'] ?? '' ),
			'single'  => $text,
			'plural'  => (string) ( $values['p'] ?? '' ),
			'note'    => $note,
			'line'    => $line,
		);
	}

	/* PHP */

	public static function php( $code, $own ) {
		$tokens = token_get_all( $code );
		$count  = count( $tokens );
		$out    = array();
		$note   = '';
		$until  = 0; // The last line the note is for.
		$before = null;
		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			if ( ! is_array( $t ) ) {
				$before = $t;
				continue;
			}
			if ( T_WHITESPACE === $t[0] ) {
				continue;
			}
			if ( T_COMMENT === $t[0] || T_DOC_COMMENT === $t[0] ) {
				if ( preg_match( '/translators:\s*(.*?)\s*(?:\*\/|$)/is', $t[1], $m ) ) {
					$note  = trim( preg_replace( '/\s*\n\s*\*?\s*/', ' ', $m[1] ) );
					$until = $t[2] + substr_count( $t[1], "\n" ) + 3;
				}
				continue;
			}
			$name = ltrim( $t[1], '\\' );
			$last = $before;
			$before = $t[0];
			if ( ! isset( self::PHP[ $name ] ) || in_array( $last, array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
				continue;
			}
			list( $args, $given ) = self::php_args( $tokens, $i + 1, $count );
			if ( null === $args ) {
				continue;
			}
			$values = self::named( self::PHP[ $name ], $args );
			$at     = strpos( self::PHP[ $name ], 'd' );
			if ( $given <= $at ) {
				continue; // No text domain: a text of WordPress.
			}
			if ( isset( $values['c'] ) || false === strpos( self::PHP[ $name ], 'c' ) ) {
				$row = self::row( $values, $values['d'] ?? $own, $t[2], $t[2] <= $until ? $note : '' );
				if ( $row ) {
					$out[] = $row;
				}
			}
		}
		return $out;
	}

	private static function named( $kinds, array $args ) {
		$out = array();
		foreach ( str_split( $kinds ) as $i => $kind ) {
			if ( '-' !== $kind && isset( $args[ $i ] ) ) {
				$out[ $kind ] = $args[ $i ];
			}
		}
		return $out;
	}

	/** The arguments of a call: a string, or null for anything that is not a plain string; and how many there are. */
	private static function php_args( array $tokens, $i, $count ) {
		while ( $i < $count && is_array( $tokens[ $i ] ) && T_WHITESPACE === $tokens[ $i ][0] ) {
			++$i;
		}
		if ( $i >= $count || '(' !== $tokens[ $i ] ) {
			return array( null, 0 );
		}
		$args  = array();
		$value = '';
		$plain = true;
		$any   = false;
		$depth = 0;
		for ( ++$i; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			if ( is_array( $t ) ) {
				if ( in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					continue;
				}
				$any = true;
				if ( T_CONSTANT_ENCAPSED_STRING === $t[0] && 0 === $depth ) {
					$value .= self::php_string( $t[1] );
				} else {
					$plain = false;
					$depth += T_CURLY_OPEN === $t[0] || T_DOLLAR_OPEN_CURLY_BRACES === $t[0] ? 1 : 0;
				}
				continue;
			}
			if ( 0 === $depth && ( ',' === $t || ')' === $t ) ) {
				if ( $any ) {
					$args[] = $plain ? $value : null;
				}
				if ( ')' === $t ) {
					return array( $args, count( $args ) );
				}
				$value = '';
				$plain = true;
				$any   = false;
				continue;
			}
			$any = true;
			if ( '.' !== $t ) {
				$plain = false;
			}
			$depth += in_array( $t, array( '(', '[', '{' ), true ) ? 1 : ( in_array( $t, array( ')', ']', '}' ), true ) ? -1 : 0 );
		}
		return array( null, 0 );
	}

	private static function php_string( $literal ) {
		$inner = substr( $literal, 1, -1 );
		if ( "'" === $literal[0] ) {
			return preg_replace( "/\\\\([\\\\'])/", '$1', $inner );
		}
		return preg_replace_callback(
			'/\\\\(?:([nrtvef\\\\$"])|u\{([0-9a-f]+)\}|x([0-9a-f]{1,2})|([0-7]{1,3}))/i',
			function ( $m ) {
				if ( '' !== ( $m[1] ?? '' ) ) {
					return array( 'n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f" )[ $m[1] ] ?? $m[1];
				}
				if ( '' !== ( $m[2] ?? '' ) ) {
					return (string) mb_chr( hexdec( $m[2] ), 'UTF-8' );
				}
				return chr( '' !== ( $m[3] ?? '' ) ? hexdec( $m[3] ) : octdec( $m[4] ) & 255 );
			},
			$inner
		);
	}

	/* JavaScript: __( "…", "domain" ), also as (0,i.__)("…","domain") in built files. */

	public static function js( $code, $own ) {
		$out = array();
		preg_match_all( '/(?<![\w$])(__|_x|_n|_nx)\)?\s*\(\s*(?=["\'`])/', $code, $calls, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( $calls as $m ) {
			$kinds = self::JS[ $m[1][0] ];
			$args  = self::js_args( $code, $m[0][1] + strlen( $m[0][0] ), strlen( $kinds ) );
			$at    = strlen( $kinds ) - 1;
			if ( ! array_key_exists( $at, $args ) ) {
				continue;
			}
			$raw    = $args[ $at ];
			$values = self::named( $kinds, array_map( function ( $a ) { return $a[0]; }, $args ) );
			// Any other function may be called _n in a built file: a domain that is not a text must at least be named so.
			if ( null === $raw[0] && ! preg_match( '/domain/i', $raw[1] ) ) {
				continue;
			}
			if ( false !== strpos( $kinds, 'c' ) && ! isset( $values['c'] ) ) {
				continue;
			}
			$row = self::row( $values, $raw[0] ?? $own );
			if ( $row && preg_match( '//u', $row['single'] . $row['plural'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/** The arguments from an offset on: list of array( text or null, code ). */
	private static function js_args( $code, $i, $max ) {
		$args  = array();
		$start = $i;
		$value = '';
		$plain = true;
		$depth = 0;
		$end   = min( strlen( $code ), $i + 20000 );
		while ( $i < $end ) {
			$c = $code[ $i ];
			if ( '"' === $c || "'" === $c || '`' === $c ) {
				if ( ! preg_match( '/\G' . $c . '((?:[^' . $c . '\\\\]|\\\\.)*+)' . $c . '/s', $code, $m, 0, $i ) ) {
					return $args;
				}
				if ( 0 === $depth ) {
					if ( '`' === $c && false !== strpos( $m[1], '${' ) ) {
						$plain = false;
					}
					$value .= self::js_string( $m[1] );
				}
				$i += strlen( $m[0] );
				continue;
			}
			if ( '/' === $c && '*' === ( $code[ $i + 1 ] ?? '' ) ) {
				$close = strpos( $code, '*/', $i );
				$i     = false === $close ? $end : $close + 2;
				continue;
			}
			if ( 0 === $depth && ( ',' === $c || ')' === $c ) ) {
				$raw = trim( substr( $code, $start, $i - $start ) );
				if ( '' !== $raw ) {
					$args[] = array( $plain ? $value : null, $raw );
				}
				if ( ')' === $c || count( $args ) >= $max ) {
					return $args;
				}
				$value = '';
				$plain = true;
				$start = ++$i;
				continue;
			}
			if ( ! ctype_space( $c ) && '+' !== $c ) {
				$plain = $plain && 0 !== $depth;
				if ( false !== strpos( '([{', $c ) ) {
					++$depth;
				} elseif ( false !== strpos( ')]}', $c ) ) {
					--$depth;
				}
			}
			++$i;
		}
		return $args;
	}

	private static function js_string( $inner ) {
		return false === strpos( $inner, '\\' ) ? $inner : preg_replace_callback(
			'/\\\\(?:u(d[89ab][0-9a-f]{2})\\\\u(d[c-f][0-9a-f]{2})|u([0-9a-f]{4})|u\{([0-9a-f]+)\}|x([0-9a-f]{2})|(\r?\n)|(.))/is',
			function ( $m ) {
				if ( '' !== ( $m[1] ?? '' ) ) {
					return (string) json_decode( '"\u' . $m[1] . '\u' . $m[2] . '"' );
				}
				foreach ( array( 3, 4, 5 ) as $k ) {
					if ( '' !== ( $m[ $k ] ?? '' ) ) {
						return (string) mb_chr( hexdec( $m[ $k ] ), 'UTF-8' );
					}
				}
				$c = $m[7] ?? '';
				return array( 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", 'v' => "\v", '0' => '' )[ $c ] ?? $c;
			},
			$inner
		);
	}

	/* Texts that are data */

	private static function data( $text, $context, $path, $domain, $area, $note = '' ) {
		$row = self::row( array( 't' => $text, 'c' => $context ), $domain, 0, $note );
		if ( ! $row ) {
			return array();
		}
		unset( $row['line'] );
		return array( $row + array( 'ref' => $path, 'js' => '', 'area' => $area ) );
	}

	/** Titles, descriptions and keywords in the block inserter, with the contexts WordPress gives them. */
	private static function block_json( $code, $path, $own ) {
		$data = json_decode( $code, true );
		if ( ! is_array( $data ) || empty( $data['name'] ) ) {
			return array();
		}
		$domain = is_string( $data['textdomain'] ?? null ) ? $data['textdomain'] : $own;
		$out    = array();
		$add    = function ( $text, $context ) use ( &$out, $path, $domain ) {
			$out = array_merge( $out, self::data( $text, $context, $path, $domain, self::ADMIN ) );
		};
		$add( $data['title'] ?? '', 'block title' );
		$add( $data['description'] ?? '', 'block description' );
		foreach ( (array) ( $data['keywords'] ?? array() ) as $word ) {
			$add( $word, 'block keyword' );
		}
		foreach ( (array) ( $data['styles'] ?? array() ) as $style ) {
			$add( $style['label'] ?? '', 'block style label' );
		}
		foreach ( is_array( $data['variations'] ?? null ) ? $data['variations'] : array() as $v ) {
			$add( $v['title'] ?? '', 'block variation title' );
			$add( $v['description'] ?? '', 'block variation description' );
		}
		return $out;
	}

	private static function pattern( $code, $path, $domain ) {
		$out  = array();
		$head = substr( $code, 0, 8192 );
		foreach ( array( 'Title' => 'Pattern title', 'Description' => 'Pattern description' ) as $field => $context ) {
			if ( preg_match( '/^[ \t\/*#@]*' . $field . ':(.*)$/mi', $head, $m ) ) {
				$out = array_merge( $out, self::data( trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ), $context, $path, $domain, self::ADMIN ) );
			}
		}
		return $out;
	}

	/** The name and description in the list of plugins or themes. */
	public static function header( array $bundle ) {
		return array_merge(
			self::data( $bundle['name'], '', $bundle['main'], $bundle['domain'], self::ADMIN, __( 'Name in the list of plugins or themes', 'snn' ) ),
			self::data( $bundle['description'], '', $bundle['main'], $bundle['domain'], self::ADMIN, __( 'Description in the list of plugins or themes', 'snn' ) )
		);
	}
}
