<?php
/**
 * Checks for the native MCP tools: is every value an agent sends one that the block really keeps?
 *
 * The engine cleans what it reads: a wrong value is dropped without a word when the page renders. An agent would not
 * notice. So here the same cleaning runs first, and whatever it would drop or change is an error with the path of the
 * value and, where there is a list, the allowed values. Nothing is saved then.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Native_Check {

	/** Style values that are lists, not one value: the engine reads them as JSON text. */
	const LIST_TYPES = array( 'stops', 'layers' );

	/** padding: "24px 32px" and margin: "0 auto" may be written short, as in CSS. key => the four settings (top, right, bottom, left). */
	const BOXES = array(
		'padding' => array( 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ),
		'margin'  => array( 'marginTop', 'marginRight', 'marginBottom', 'marginLeft' ),
	);

	/** The values of one level (base, a view, a state) as the engine stores them: text, with the short forms written out. */
	public static function style_values( array $values ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			if ( isset( self::BOXES[ $key ] ) && ( is_scalar( $value ) || null === $value ) ) {
				$parts = null === $value ? array( null ) : self::split( (string) $value );
				$count = count( $parts );
				if ( $count >= 1 && $count <= 4 ) {
					$four = array( $parts[0], $parts[1] ?? $parts[0], $parts[2] ?? $parts[0], $parts[3] ?? ( $parts[1] ?? $parts[0] ) );
					foreach ( self::BOXES[ $key ] as $i => $side ) {
						$out[ $side ] = $four[ $i ];
					}
					continue;
				}
			}
			if ( isset( SNN_Style_Props::TABLE[ $key ] ) && 'gridDense' !== $key ) {
				if ( is_array( $value ) && in_array( SNN_Style_Props::TABLE[ $key ][1], self::LIST_TYPES, true ) ) {
					$value = (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				} elseif ( is_bool( $value ) ) {
					$value = $value ? '1' : '0';
				} elseif ( is_int( $value ) || is_float( $value ) ) {
					$value = (string) $value;
				}
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/** The parts of a short value, split at spaces outside brackets: "calc(1px + 2px) auto" has two. */
	private static function split( $value ) {
		$parts = preg_split( '/\s+(?![^()]*(?:\([^()]*\)[^()]*)*\))/', trim( $value ) );
		return is_array( $parts ) ? $parts : array( $value );
	}

	/** Errors in the style values of one level. Null removes a value, so it is fine. */
	public static function style_errors( array $values, $path ) {
		$errors = array();
		foreach ( $values as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			if ( ! isset( SNN_Style_Props::TABLE[ $key ] ) ) {
				$errors[] = $path . '.' . $key . ': no such style setting' . self::nearest( $key, array_merge( SNN_Style_Props::keys(), array_keys( self::BOXES ) ) );
				continue;
			}
			if ( 'gridDense' === $key ) {
				continue;
			}
			$row = SNN_Style_Props::TABLE[ $key ];
			if ( ! is_scalar( $value ) ) {
				$errors[] = $path . '.' . $key . ': must be one text value';
				continue;
			}
			$value = (string) $value;
			if ( mb_strlen( $value ) > SNN_Style_Props::max_length( $key ) ) {
				$errors[] = $path . '.' . $key . ': longer than ' . SNN_Style_Props::max_length( $key ) . ' characters';
				continue;
			}
			if ( false !== strpos( $value, '{' ) && ! in_array( $row[1], self::LIST_TYPES, true ) ) {
				continue; // A dynamic tag: read when the page renders.
			}
			if ( in_array( $row[1], self::LIST_TYPES, true ) ) {
				if ( ! is_array( json_decode( $value, true ) ) ) {
					$errors[] = $path . '.' . $key . ': must be a list of objects';
				}
				continue;
			}
			if ( '' === SNN_Style_Props::check( $row[1], $value, $row[2] ?? array() ) ) {
				$errors[] = $path . '.' . $key . ': "' . mb_substr( $value, 0, 60 ) . '" is not allowed (' . self::describe( $row ) . ')';
			}
		}
		return $errors;
	}

	/** What a style setting takes, in words. */
	public static function describe( array $row ) {
		if ( ! empty( $row[2] ) ) {
			return 'one of: ' . implode( ', ', array_slice( $row[2], 0, 40 ) );
		}
		$words = array(
			'length'        => 'a CSS length, negative too: 16px, -1rem, 50%, calc(), clamp(), var(--name)',
			'size'          => 'a CSS length: 16px, 1.5rem, 50%, calc(), clamp(), var(--name)',
			'sizenone'      => 'a CSS length or none',
			'width'         => 'a CSS length, auto, fit-content, min-content or max-content',
			'margin'        => 'a CSS length or auto',
			'lengthauto'    => 'a CSS length or auto',
			'lengthnormal'  => 'a CSS length or normal',
			'lineheight'    => 'a number such as 1.5, a length or normal',
			'color'         => 'any CSS color or var(--name)',
			'opacity'       => 'a whole number, 0 to 100 (percent)',
			'percentnumber' => 'a number, 100 is unchanged',
			'time'          => '0.3s or 300ms',
			'ratio'         => '16/9 or auto',
			'url'           => 'url("https://...") or url("/path")',
			'columns'       => '1 to 12 equal columns, or tracks: 1fr 2fr, repeat(auto-fit, minmax(240px, 1fr))',
			'template'      => 'grid tracks: 1fr 2fr',
			'areas'         => '"a a" "b c"',
			'family'        => 'a font stack or var(--font-name)',
			'span'          => '1 to 12',
			'line'          => '1 to 99',
			'integer'       => 'a whole number',
			'order'         => 'a whole number',
			'flexnumber'    => 'a number from 0',
			'number'        => 'a number',
			'onoff'         => '1 or 0',
			'flag'          => '1',
			'ident'         => 'a name',
			'clip'          => 'none, circle(), ellipse(), inset() or polygon()',
			'stops'         => 'a list: [{"color":"#fff","stop":"0"},{"color":"var(--ink)","stop":"100"}]',
			'layers'        => 'a list of background layers',
			'fvs'           => '"wght" 450, "wdth" 90',
			'text'          => 'a short CSS value',
		);
		return $words[ $row[1] ] ?? $row[1];
	}

	/** Errors of a style layer: { base, <view>, css, states } as a global class and a block state keep it. */
	public static function layer_errors( array $layer, $path, $with_states, $custom_states = false ) {
		$errors = array();
		$levels = SNN_Style::state_levels();
		foreach ( $layer as $key => $value ) {
			if ( in_array( $key, $levels, true ) ) {
				$errors = array_merge( $errors, is_array( $value ) ? self::style_errors( $value, $path . '.' . $key ) : array( $path . '.' . $key . ': must be an object of style settings' ) );
			} elseif ( 'css' === $key ) {
				if ( ! is_string( $value ) || trim( SNN_Style::clean_css( $value ) ) !== trim( $value ) ) {
					$errors[] = $path . '.css: not clean CSS (no < or style tags, at most ' . SNN_Style::CSS_MAX . ' characters)';
				}
			} elseif ( 'states' === $key && $with_states ) {
				$errors = array_merge( $errors, self::states_errors( is_array( $value ) ? $value : array(), $path . '.states', $custom_states ) );
			} elseif ( ! in_array( $key, array( 'on', 'label', 'content' ), true ) ) {
				$errors[] = $path . '.' . $key . ': not a screen size of this site (' . implode( ', ', $levels ) . ')';
			}
		}
		return $errors;
	}

	/** Errors of the states: hover, focus ..., and on a block also class:name and sel:selector. */
	public static function states_errors( array $states, $path, $custom ) {
		$errors = array();
		foreach ( $states as $id => $state ) {
			if ( null === $state ) {
				continue;
			}
			$known = isset( SNN_Style::STATES[ $id ] );
			if ( ! $known && $custom && SNN_Style::is_class_state( $id ) ) {
				$known = '' !== SNN_Style::class_state_name( substr( $id, strlen( SNN_Style::CLASS_STATE_PREFIX ) ) );
			}
			if ( ! $known && $custom && SNN_Style::is_sel_state( $id ) ) {
				$known = '' !== SNN_Style::sel_state_text( substr( $id, strlen( SNN_Style::SEL_STATE_PREFIX ) ) );
			}
			if ( ! $known ) {
				$errors[] = $path . '.' . $id . ': not a state (' . implode( ', ', array_keys( SNN_Style::STATES ) ) . ( $custom ? ', class:<name>, sel:<selector with &>' : '; class: and sel: states belong on a block' ) . ')';
				continue;
			}
			if ( ! is_array( $state ) ) {
				$errors[] = $path . '.' . $id . ': must be an object';
				continue;
			}
			$errors = array_merge( $errors, self::layer_errors( $state, $path . '.' . $id, false ) );
		}
		return $errors;
	}

	/**
	 * What cleaning changed: every value of $given that $clean no longer has, or has differently. Used for the settings
	 * that are not style values (tag, link, icon, query, conditions, interactions, animations, the block's own settings).
	 */
	public static function lost( $given, $clean, $path ) {
		if ( is_array( $given ) ) {
			if ( ! is_array( $clean ) ) {
				return $given ? array( $path . ': not valid' ) : array();
			}
			if ( array_is_list( $given ) && count( $given ) !== count( $clean ) ) {
				return array( $path . ': ' . ( count( $given ) - count( $clean ) ) . ' of ' . count( $given ) . ' items are not valid and would be dropped' );
			}
			$out = array();
			foreach ( $given as $key => $value ) {
				if ( ! array_key_exists( $key, $clean ) ) {
					if ( null !== $value && '' !== $value && array() !== $value && false !== $value ) {
						$out[] = $path . '.' . $key . ': ' . ( preg_match( '/interactions\.\d+$/', $path ) && 'state' === $key
							? 'only for trigger click with action toggleClass (' . implode( ', ', SNN_Block_Tools::TOGGLE_STATES ) . '). show, hide and toggle tell screen readers by themselves: leave it out'
							: 'not kept (unknown here, or the value is not allowed)' );
					}
					continue;
				}
				$out = array_merge( $out, self::lost( $value, $clean[ $key ], $path . '.' . $key ) );
			}
			return $out;
		}
		if ( null === $given || self::same( $given, $clean ) ) {
			return array();
		}
		return array( $path . ': "' . mb_substr( is_scalar( $given ) ? (string) $given : 'value', 0, 60 ) . '" is not allowed' . ( is_scalar( $clean ) && '' !== (string) $clean ? ' (it would become "' . mb_substr( (string) $clean, 0, 60 ) . '")' : '' ) );
	}

	private static function same( $a, $b ) {
		if ( is_bool( $a ) || is_bool( $b ) ) {
			$on = array( true, 1, '1', 'true' );
			return in_array( $a, $on, true ) === in_array( $b, $on, true );
		}
		if ( ! is_scalar( $b ) ) {
			return false;
		}
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			return abs( (float) $a - (float) $b ) < 0.001;
		}
		$norm = function ( $v ) {
			return trim( preg_replace( '/\s+/u', ' ', str_replace( '&amp;', '&', (string) $v ) ) );
		};
		return $norm( $a ) === $norm( $b );
	}

	/** Errors in the attributes of one SNN block. */
	public static function block_errors( $name, array $attrs, $path ) {
		$errors = array();
		$known  = SNN_Blocks::attributes( $name );
		$table  = SNN_Style_Props::TABLE;
		$style  = array();
		$rest   = array();
		foreach ( $attrs as $key => $value ) {
			if ( in_array( $key, array( 'metadata', 'lock' ), true ) ) {
				continue;
			}
			if ( ! array_key_exists( $key, $known ) ) {
				$errors[] = $path . '.' . $key . ': ' . $name . ' has no such setting' . self::nearest( $key, array_keys( $known ) );
			} elseif ( isset( $table[ $key ] ) ) {
				$style[ $key ] = $value;
			} else {
				$rest[ $key ] = $value;
			}
		}
		$errors = array_merge( $errors, self::style_errors( $style, $path ) );
		foreach ( (array) ( $rest['responsive'] ?? array() ) as $view => $values ) {
			if ( ! isset( SNN_Style::view_widths()[ $view ] ) ) {
				$errors[] = $path . '.' . $view . ': not a screen size of this site (' . implode( ', ', array_keys( SNN_Style::view_widths() ) ) . ')';
			} else {
				$errors = array_merge( $errors, self::style_errors( (array) $values, $path . '.' . $view ) );
			}
		}
		if ( isset( $rest['states'] ) ) {
			$errors = array_merge( $errors, self::states_errors( (array) $rest['states'], $path . '.states', true ) );
		}
		unset( $rest['responsive'], $rest['states'], $rest[ SNN_Block_Migrations::KEY ] );

		$clean = SNN_Blocks::clean( array( SNN_Block_Migrations::KEY => SNN_Block_Migrations::VERSION ) + $attrs, $name );
		if ( isset( $rest['tagName'] ) && ! in_array( $rest['tagName'], SNN_Blocks::definition( $name )['tags'], true ) ) {
			$errors[] = $path . '.tag: "' . ( is_scalar( $rest['tagName'] ) ? $rest['tagName'] : '' ) . '" is not a tag of ' . $name . ' (' . implode( ', ', SNN_Blocks::definition( $name )['tags'] ) . ')';
			unset( $rest['tagName'] );
		}
		foreach ( $rest as $key => $value ) {
			$errors = array_merge( $errors, self::lost( $value, $clean[ $key ] ?? null, $path . '.' . $key ) );
		}
		if ( ! empty( $rest['icon']['name'] ) && ! empty( $clean['icon']['name'] ) && ! self::icon_exists( $clean['icon'] ) ) {
			$errors[] = $path . '.icon: ' . $clean['icon']['library'] . ' has no icon ' . $clean['icon']['name'] . self::nearest( $clean['icon']['name'], self::icons()[ $clean['icon']['library'] ] ?? array() );
		}
		if ( '' !== (string) ( $rest['htmlId'] ?? '' ) && ! preg_match( '/^[A-Za-z][A-Za-z0-9_{}-]*$/', (string) $rest['htmlId'] ) ) {
			$errors[] = $path . '.id: letters, digits, - and _ only, starting with a letter';
		}
		if ( 'snn/code' === $name && ! current_user_can( 'unfiltered_html' ) ) {
			$errors[] = $path . ': a Code block needs the unfiltered_html capability';
		}
		$classes = SNN_Global_Classes::by_id();
		foreach ( (array) ( $rest['globalClasses'] ?? array() ) as $id ) {
			if ( ! isset( $classes[ $id ] ) ) {
				$errors[] = $path . '.classes: no global class with the id ' . ( is_scalar( $id ) ? $id : '?' );
			}
		}
		return $errors;
	}

	/** The icon names of each library. */
	public static function icons() {
		static $icons = null;
		if ( null === $icons ) {
			$file  = SNN_PATH . 'includes/block/icons/icon-lists.json';
			$icons = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$icons = is_array( $icons ) ? $icons : array();
		}
		return $icons;
	}

	private static function icon_exists( array $icon ) {
		$list = self::icons()[ $icon['library'] ] ?? null;
		return ! is_array( $list ) || in_array( $icon['name'], $list, true );
	}

	/** " (did you mean x, y?)" for a name close to known ones, or ''. */
	public static function nearest( $name, array $known ) {
		$scores = array();
		foreach ( $known as $one ) {
			similar_text( strtolower( (string) $name ), strtolower( (string) $one ), $percent );
			if ( $percent >= 60 ) {
				$scores[ (string) $one ] = $percent;
			}
		}
		arsort( $scores );
		$best = array_slice( array_keys( $scores ), 0, 3 );
		return $best ? ' (did you mean ' . implode( ', ', $best ) . '?)' : '';
	}

	/** Many errors as one WP_Error with a text an agent can work through. */
	public static function fail( array $errors ) {
		$errors = array_values( array_unique( $errors ) );
		$count  = count( $errors );
		$shown  = array_slice( $errors, 0, 40 );
		return new WP_Error(
			'snn_native_invalid',
			'Nothing was saved. ' . $count . ( 1 === $count ? ' problem' : ' problems' ) . ":\n- " . implode( "\n- ", $shown ) . ( $count > 40 ? "\n(and " . ( $count - 40 ) . ' more)' : '' ),
			array( 'status' => 400, 'errors' => $errors )
		);
	}
}
