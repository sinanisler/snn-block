<?php
/**
 * The block tree of the native MCP tools: our blocks written as plain objects, in both directions.
 *
 * A node is close to the block itself. Everything in "set" is an attribute of the block, by its own name:
 *
 *   { "block": "section", "name": "Hero", "id": "hero", "tag": "header", "classes": ["hero"],
 *     "set": { "paddingTop": "96px" }, "tablet": { "paddingTop": "48px" }, "hover": { "color": "var(--acc)" },
 *     "children": [ { "block": "text", "tag": "h1", "text": "Hello" } ] }
 *
 *   block     section, container, div, text ... (snn/ is added), or a full name such as core/template-part
 *   classes   global classes by name; css_classes: plain class names as text
 *   set       the block's settings; padding and margin may be short ("24px 32px")
 *   tablet, mobile, views   style values of a screen size; hover and states: style values of a state
 *   component { "component": 12, "props": {}, "slots": { "body": [nodes] } }: an instance of a component
 *
 * Block markup (<!-- wp:snn/... -->) is taken wherever nodes are.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Native_Tree {

	const MAX_BLOCKS = 3000;
	const NODE_KEYS  = array( 'block', 'name', 'id', 'tag', 'text', 'classes', 'css_classes', 'set', 'hover', 'states', 'views', 'css', 'children', 'component', 'props', 'slots', 'markup' );

	/** The attribute that "text" writes, by block. */
	const TEXT_KEY = array( 'snn/text' => 'content', 'snn/button' => 'text', 'snn/code' => 'code', 'snn/image' => 'altText', 'snn/search' => 'label' );

	/* ------------------------------------------------------------------
	 * Nodes to blocks
	 * ---------------------------------------------------------------- */

	/** Nodes (a list, one node, or block markup) as parsed blocks. Errors are added to $errors. */
	public static function to_blocks( $nodes, array &$errors, $path = 'blocks' ) {
		if ( is_string( $nodes ) ) {
			if ( false === strpos( $nodes, '<!-- wp:' ) ) {
				$errors[] = $path . ': send a list of block objects (or block markup), not HTML';
				return array();
			}
			$blocks = array_values( array_filter( parse_blocks( $nodes ), function ( $b ) {
				return ! empty( $b['blockName'] );
			} ) );
			self::check( $blocks, $errors, $path );
			return $blocks;
		}
		if ( ! is_array( $nodes ) ) {
			$errors[] = $path . ': must be a list of blocks';
			return array();
		}
		if ( ! array_is_list( $nodes ) ) {
			$nodes = array( $nodes );
		}
		$out = array();
		foreach ( $nodes as $i => $node ) {
			foreach ( self::node( $node, $errors, $path . '[' . $i . ']' ) as $block ) {
				$out[] = $block;
			}
		}
		return $out;
	}

	/** The full name of a block: section is snn/section. */
	public static function full_name( $name ) {
		$name = strtolower( trim( (string) $name ) );
		return false === strpos( $name, '/' ) ? 'snn/' . $name : $name;
	}

	/** One node as parsed blocks (block markup may hold several). */
	private static function node( $node, array &$errors, $path ) {
		if ( is_string( $node ) ) {
			return self::to_blocks( $node, $errors, $path );
		}
		if ( ! is_array( $node ) ) {
			$errors[] = $path . ': must be a block object';
			return array();
		}
		if ( isset( $node['markup'] ) ) {
			return self::to_blocks( (string) $node['markup'], $errors, $path . '.markup' );
		}
		if ( isset( $node['component'] ) ) {
			return self::component( $node, $errors, $path );
		}
		if ( empty( $node['block'] ) || ! is_string( $node['block'] ) ) {
			$errors[] = $path . ': "block" is missing (for example "section" or "text")';
			return array();
		}
		$name = self::full_name( $node['block'] );
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $type ) {
			$errors[] = $path . ': unknown block ' . $name . '. Blocks: ' . implode( ', ', array_map( array( __CLASS__, 'short_name' ), array_keys( SNN_Blocks::definitions() ) ) );
			return array();
		}
		$ours  = isset( SNN_Blocks::definitions()[ $name ] );
		$attrs = $ours ? self::attrs( $name, $node, array(), $errors, $path ) : self::other_attrs( $name, $type, $node, $errors, $path );
		$inner = array();
		if ( isset( $node['children'] ) && array() !== $node['children'] ) {
			$inner = self::to_blocks( $node['children'], $errors, $path . '.children' );
		}
		return array( self::block( $name, $attrs, $inner ) );
	}

	/** A block of WordPress or a plugin: only one drawn on the server, since its HTML is not ours to write. */
	private static function other_attrs( $name, $type, array $node, array &$errors, $path ) {
		if ( ! $type->is_dynamic() && 'core/pattern' !== $name ) {
			$errors[] = $path . ': ' . $name . ' keeps its own HTML. Use our blocks, or send its block markup in "markup"';
			return array();
		}
		$attrs = is_array( $node['set'] ?? null ) ? $node['set'] : array();
		if ( isset( $node['tag'] ) ) {
			$attrs['tagName'] = $node['tag'];
		}
		if ( isset( $node['name'] ) ) {
			$attrs['metadata'] = array( 'name' => sanitize_text_field( (string) $node['name'] ) );
		}
		foreach ( array_diff( array_keys( $attrs ), array_keys( (array) $type->attributes ), array( 'metadata', 'lock' ) ) as $key ) {
			$errors[] = $path . '.set.' . $key . ': ' . $name . ' has no such attribute';
		}
		if ( 'core/template-part' === $name && empty( $attrs['theme'] ) ) {
			$attrs['theme'] = get_stylesheet();
		}
		return $attrs;
	}

	/** An instance of a component. */
	private static function component( array $node, array &$errors, $path ) {
		$id     = (int) $node['component'];
		$master = SNN_Components::master( $id );
		if ( ! $master ) {
			$errors[] = $path . ': no component ' . $id . ' (see snn/list-components)';
			return array();
		}
		$given = is_array( $node['props'] ?? null ) ? $node['props'] : array();
		$props = SNN_Components::props( $id );
		$clean = SNN_Components::clean_instance_props( $given, $props );
		$names = array_column( $props, 'id' );
		foreach ( array_diff( array_keys( $given ), array_keys( $clean ) ) as $lost ) {
			$errors[] = $path . '.props.' . $lost . ': ' . ( in_array( $lost, $names, true ) ? 'value not allowed' : 'not a property of this component (' . implode( ', ', $names ) . ')' );
		}
		$slots = is_array( $node['slots'] ?? null ) ? $node['slots'] : array();
		$inner = array();
		$known = array();
		foreach ( SNN_Components::slots( $id ) as $slot ) {
			$known[] = $slot['name'];
			$blocks  = array_key_exists( $slot['name'], $slots ) ? self::to_blocks( $slots[ $slot['name'] ], $errors, $path . '.slots.' . $slot['name'] ) : parse_blocks( $slot['content'] );
			$inner[] = self::block( SNN_Components::SLOT, array( 'name' => $slot['name'], 'label' => $slot['label'], 'allowedBlocks' => $slot['allowedBlocks'] ), array_values( array_filter( $blocks, function ( $b ) {
				return ! empty( $b['blockName'] );
			} ) ) );
		}
		foreach ( array_diff( array_keys( $slots ), $known ) as $lost ) {
			$errors[] = $path . '.slots.' . $lost . ': not a slot of this component' . ( $known ? ' (' . implode( ', ', $known ) . ')' : '' );
		}
		$attrs = array( 'componentId' => $id );
		if ( $clean ) {
			$attrs['props'] = $clean;
		}
		if ( ! empty( $node['id'] ) ) {
			$attrs['htmlId'] = (string) $node['id'];
		}
		return array( self::block( SNN_Components::BLOCK, $attrs, $inner ) );
	}

	/** A parsed block, ready to be written. Our blocks keep nothing but their inner blocks between the comments. */
	public static function block( $name, array $attrs, array $inner = array() ) {
		return array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => array_values( $inner ),
			'innerHTML'    => '',
			'innerContent' => $inner ? array_fill( 0, count( $inner ), null ) : array(),
		);
	}

	/**
	 * The attributes of one of our blocks: $attrs with the node's values laid over them. Used for a new block (from
	 * nothing) and for a change (from what is stored). A null value removes a setting, so its default applies again.
	 */
	public static function attrs( $name, array $node, array $attrs, array &$errors, $path ) {
		$before = $attrs;
		$views  = array_keys( SNN_Style::view_widths() );
		foreach ( array_diff( array_keys( $node ), self::NODE_KEYS, $views, array( 'op', 'target', 'add_classes', 'remove_classes' ) ) as $key ) {
			$errors[] = $path . '.' . $key . ': unknown here. ' . ( isset( SNN_Blocks::attributes( $name )[ $key ] ) ? 'Put it in "set"' : 'Use: ' . implode( ', ', array_merge( self::NODE_KEYS, $views ) ) );
		}

		foreach ( SNN_Native_Check::style_values( is_array( $node['set'] ?? null ) ? $node['set'] : array() ) as $key => $value ) {
			if ( null === $value ) {
				unset( $attrs[ $key ] );
			} elseif ( 'conditions' === $key && is_array( $value ) && isset( $value[0]['key'] ) ) {
				$attrs[ $key ] = array( $value ); // One set of conditions written without its outer list.
			} elseif ( 'query' === $key && is_array( $value ) ) {
				$attrs[ $key ] = $value + array( 'enabled' => true );
			} else {
				$attrs[ $key ] = $value;
			}
		}
		if ( isset( $node['tag'] ) ) {
			$attrs['tagName'] = $node['tag'];
		}
		if ( array_key_exists( 'text', $node ) ) {
			if ( isset( self::TEXT_KEY[ $name ] ) ) {
				$attrs[ self::TEXT_KEY[ $name ] ] = (string) $node['text'];
			} else {
				$errors[] = $path . '.text: ' . $name . ' has no text. Put a text block in its children';
			}
		}
		if ( ! empty( $node['id'] ) ) {
			$attrs['htmlId'] = (string) $node['id'];
		}
		if ( isset( $node['name'] ) ) {
			$attrs['metadata']         = is_array( $attrs['metadata'] ?? null ) ? $attrs['metadata'] : array();
			$attrs['metadata']['name'] = mb_substr( sanitize_text_field( (string) $node['name'] ), 0, 80 );
		}
		if ( isset( $node['css_classes'] ) ) {
			$attrs['cssClasses'] = trim( (string) $node['css_classes'] );
		}
		if ( isset( $node['css'] ) ) {
			$attrs['customCss'] = (string) $node['css'];
		}

		// Global classes, by name (an id works too).
		if ( isset( $node['classes'] ) ) {
			$attrs['globalClasses'] = self::class_ids( (array) $node['classes'], $errors, $path . '.classes' );
		}
		if ( isset( $node['add_classes'] ) ) {
			$attrs['globalClasses'] = array_values( array_unique( array_merge( (array) ( $attrs['globalClasses'] ?? array() ), self::class_ids( (array) $node['add_classes'], $errors, $path . '.add_classes' ) ) ) );
		}
		if ( isset( $node['remove_classes'] ) ) {
			$attrs['globalClasses'] = array_values( array_diff( (array) ( $attrs['globalClasses'] ?? array() ), self::class_ids( (array) $node['remove_classes'], $errors, $path . '.remove_classes' ) ) );
		}
		if ( isset( $attrs['globalClasses'] ) && array() === $attrs['globalClasses'] ) {
			unset( $attrs['globalClasses'] );
		}

		// Screen sizes and states.
		$own_views = is_array( $node['views'] ?? null ) ? $node['views'] : array();
		foreach ( $views as $view ) {
			if ( isset( $node[ $view ] ) ) {
				$own_views[ $view ] = $node[ $view ];
			}
		}
		foreach ( $own_views as $view => $values ) {
			$attrs['responsive']          = is_array( $attrs['responsive'] ?? null ) ? $attrs['responsive'] : array();
			$attrs['responsive'][ $view ] = self::lay( (array) ( $attrs['responsive'][ $view ] ?? array() ), SNN_Native_Check::style_values( (array) $values ) );
			if ( ! $attrs['responsive'][ $view ] ) {
				unset( $attrs['responsive'][ $view ] );
			}
		}
		$states = is_array( $node['states'] ?? null ) ? $node['states'] : array();
		if ( isset( $node['hover'] ) ) {
			$states['hover'] = self::state_layer( (array) $node['hover'] ) + (array) ( $states['hover'] ?? array() );
		}
		if ( $states ) {
			$attrs['states'] = self::lay_states( is_array( $attrs['states'] ?? null ) ? $attrs['states'] : array(), $states );
		}
		foreach ( array( 'responsive', 'states' ) as $key ) {
			if ( isset( $attrs[ $key ] ) && ! $attrs[ $key ] ) {
				unset( $attrs[ $key ] );
			}
		}
		if ( ! $before && 'snn/button' === $name && ! empty( $attrs['icon'] ) ) {
			// As a button from the inserter: its icon stands in the middle beside the text, with a small space.
			foreach ( array( 'alignItems', 'iconGap' ) as $key ) {
				if ( ! isset( $attrs[ $key ] ) && ! self::class_sets( (array) ( $attrs['globalClasses'] ?? array() ), $key ) ) {
					$attrs[ $key ] = SNN_Button_Block::STARTER[ $key ];
				}
			}
		}
		if ( $attrs !== $before || ! $before ) {
			$attrs[ SNN_Block_Migrations::KEY ] = SNN_Block_Migrations::VERSION;
		}
		$errors = array_merge( $errors, SNN_Native_Check::block_errors( $name, $attrs, $path ) );
		return $attrs;
	}

	/** Style values straight in a state ({ color: ... }) are its base values. */
	public static function state_layer( array $state ) {
		$levels = array_merge( SNN_Style::state_levels(), array( 'css', 'on', 'label', 'content' ) );
		$layer  = array_intersect_key( $state, array_flip( $levels ) );
		$plain  = array_diff_key( $state, $layer );
		if ( $plain ) {
			$layer['base'] = $plain + (array) ( $layer['base'] ?? array() );
		}
		return $layer;
	}

	/** $change laid over $values; null removes a value. */
	public static function lay( array $values, array $change ) {
		foreach ( $change as $key => $value ) {
			if ( null === $value || '' === $value ) {
				unset( $values[ $key ] );
			} else {
				$values[ $key ] = $value;
			}
		}
		return $values;
	}

	public static function lay_states( array $states, array $change ) {
		foreach ( $change as $id => $state ) {
			if ( null === $state ) {
				unset( $states[ $id ] );
				continue;
			}
			$states[ $id ] = self::lay_layer( is_array( $states[ $id ] ?? null ) ? $states[ $id ] : array(), self::state_layer( (array) $state ) );
			if ( ! $states[ $id ] ) {
				unset( $states[ $id ] );
			}
		}
		return $states;
	}

	/** A style layer { base, views, css } with a change laid over it. */
	public static function lay_layer( array $layer, array $change ) {
		foreach ( $change as $key => $value ) {
			if ( is_array( $value ) ) {
				$layer[ $key ] = self::lay( (array) ( $layer[ $key ] ?? array() ), SNN_Native_Check::style_values( $value ) );
				if ( ! $layer[ $key ] ) {
					unset( $layer[ $key ] );
				}
			} elseif ( null === $value || '' === $value ) {
				unset( $layer[ $key ] );
			} else {
				$layer[ $key ] = $value;
			}
		}
		return $layer;
	}

	/** Whether one of these global classes (ids) sets a style value on every screen. */
	private static function class_sets( array $ids, $key ) {
		foreach ( SNN_Global_Classes::get()['classes'] as $class ) {
			if ( in_array( $class['id'], $ids, true ) && isset( $class['style']['base'][ $key ] ) && '' !== $class['style']['base'][ $key ] ) {
				return true;
			}
		}
		return false;
	}

	private static function class_ids( array $names, array &$errors, $path ) {
		$by_name = array();
		foreach ( SNN_Global_Classes::get()['classes'] as $class ) {
			$by_name[ $class['name'] ] = $class['id'];
		}
		$ids = array();
		foreach ( $names as $name ) {
			$name = ltrim( trim( (string) $name ), '.' );
			if ( isset( $by_name[ $name ] ) ) {
				$ids[] = $by_name[ $name ];
			} elseif ( in_array( $name, $by_name, true ) ) {
				$ids[] = $name;
			} else {
				$errors[] = $path . ': no global class "' . $name . '"' . SNN_Native_Check::nearest( $name, array_keys( $by_name ) ) . '. Make it first with snn/save-classes, or use css_classes for a plain class';
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/* ------------------------------------------------------------------
	 * Checks of a whole tree
	 * ---------------------------------------------------------------- */

	/** The attributes of our blocks in parsed markup. */
	private static function check( array $blocks, array &$errors, $path ) {
		foreach ( array_values( $blocks ) as $i => $block ) {
			$here = $path . '[' . $i . ']';
			if ( isset( SNN_Blocks::definitions()[ $block['blockName'] ?? '' ] ) ) {
				$errors = array_merge( $errors, SNN_Native_Check::block_errors( $block['blockName'], (array) $block['attrs'], $here ) );
			} elseif ( ! empty( $block['blockName'] ) && ! WP_Block_Type_Registry::get_instance()->is_registered( $block['blockName'] ) ) {
				$errors[] = $here . ': unknown block ' . $block['blockName'];
			}
			self::check( array_values( array_filter( $block['innerBlocks'] ?? array(), function ( $b ) {
				return ! empty( $b['blockName'] );
			} ) ), $errors, $here . '.children' );
		}
	}

	/** Nesting (which block may sit where), IDs used twice, and the size of the page. */
	public static function structure_errors( array $blocks ) {
		$errors = array();
		$ids    = array();
		$count  = 0;
		$walk   = function ( array $list, array $parents ) use ( &$walk, &$errors, &$ids, &$count ) {
			foreach ( $list as $block ) {
				$name = $block['blockName'] ?? null;
				if ( ! $name ) {
					continue;
				}
				++$count;
				$id    = (string) ( $block['attrs']['htmlId'] ?? '' );
				$label = self::short_name( $name ) . ( '' !== $id ? ' #' . $id : '' );
				if ( '' !== $id && false === strpos( $id, '{' ) ) {
					if ( isset( $ids[ $id ] ) ) {
						$errors[] = $label . ': the id is used twice on this page';
					}
					$ids[ $id ] = true;
				}
				$def = SNN_Blocks::definitions()[ $name ] ?? null;
				if ( $def ) {
					if ( ! empty( $block['innerBlocks'] ) && empty( $def['supports']['children'] ) ) {
						$errors[] = $label . ': this block holds no other blocks';
					}
					if ( $def['parent'] && ! in_array( end( $parents ), $def['parent'], true ) ) {
						$errors[] = $label . ': must sit directly in ' . implode( ' or ', $def['parent'] );
					}
					if ( $def['ancestor'] && ! array_intersect( $parents, $def['ancestor'] ) ) {
						$errors[] = $label . ': must sit inside ' . implode( ' or ', $def['ancestor'] );
					}
					if ( null !== $def['allowedBlocks'] ) {
						foreach ( $block['innerBlocks'] as $child ) {
							if ( ! empty( $child['blockName'] ) && ! in_array( $child['blockName'], $def['allowedBlocks'], true ) ) {
								$errors[] = $label . ': may only hold ' . implode( ', ', $def['allowedBlocks'] );
							}
						}
					}
				}
				$walk( $block['innerBlocks'] ?? array(), array_merge( $parents, array( $name ) ) );
			}
		};
		$walk( $blocks, array() );
		if ( $count > self::MAX_BLOCKS ) {
			$errors[] = 'the page has ' . $count . ' blocks; the most is ' . self::MAX_BLOCKS;
		}
		return $errors;
	}

	/* ------------------------------------------------------------------
	 * Blocks to nodes
	 * ---------------------------------------------------------------- */

	public static function short_name( $name ) {
		return 0 === strpos( (string) $name, 'snn/' ) ? substr( $name, 4 ) : (string) $name;
	}

	/** A stored block as a node: what is set, by the names a change uses. Sending it back changes nothing. */
	public static function to_node( array $block, $deep = true ) {
		$name = (string) $block['blockName'];
		$a    = (array) $block['attrs'];
		$node = array();
		if ( SNN_Components::BLOCK === $name ) {
			$node['component'] = (int) ( $a['componentId'] ?? 0 );
			$node['id']        = (string) ( $a['htmlId'] ?? '' );
			$node['props']     = (object) ( $a['props'] ?? array() );
			$slots             = array();
			foreach ( $block['innerBlocks'] as $slot ) {
				if ( SNN_Components::SLOT === $slot['blockName'] ) {
					$slots[ (string) ( $slot['attrs']['name'] ?? 'content' ) ] = $deep ? self::to_nodes( $slot['innerBlocks'] ) : count( $slot['innerBlocks'] ) . ' blocks';
				}
			}
			if ( $slots ) {
				$node['slots'] = $slots;
			}
			return $node;
		}
		$node['block'] = self::short_name( $name );
		if ( ! isset( SNN_Blocks::definitions()[ $name ] ) ) {
			$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
			if ( ! $type || ! $type->is_dynamic() ) {
				$node['markup'] = serialize_block( $block );
				return $node;
			}
			if ( $a ) {
				$node['set'] = $a;
			}
		} else {
			$a = SNN_Block_Migrations::run( $a, SNN_Blocks::class_of( $name ) );
			if ( ! empty( $a['metadata']['name'] ) ) {
				$node['name'] = $a['metadata']['name'];
			}
			$node['id'] = (string) ( $a['htmlId'] ?? '' );
			if ( isset( $a['tagName'] ) ) {
				$node['tag'] = $a['tagName'];
			}
			$text = self::TEXT_KEY[ $name ] ?? null;
			if ( $text && isset( $a[ $text ] ) ) {
				$node['text'] = $a[ $text ];
			}
			if ( ! empty( $a['globalClasses'] ) ) {
				$by_id           = SNN_Global_Classes::by_id();
				$node['classes'] = array_map( function ( $id ) use ( $by_id ) {
					return $by_id[ $id ]['name'] ?? $id;
				}, (array) $a['globalClasses'] );
			}
			if ( ! empty( $a['cssClasses'] ) ) {
				$node['css_classes'] = $a['cssClasses'];
			}
			$set = array_diff_key( $a, array_flip( array_filter( array( 'metadata', 'htmlId', 'tagName', $text, 'globalClasses', 'cssClasses', 'responsive', 'states', 'customCss', SNN_Block_Migrations::KEY ) ) ) );
			if ( $set ) {
				$node['set'] = $set;
			}
			if ( ! empty( $a['customCss'] ) ) {
				$node['css'] = $a['customCss'];
			}
			if ( ! empty( $a['responsive'] ) ) {
				$node['views'] = $a['responsive'];
			}
			if ( ! empty( $a['states'] ) ) {
				$node['states'] = $a['states'];
			}
		}
		$inner = array_filter( $block['innerBlocks'] ?? array(), function ( $b ) {
			return ! empty( $b['blockName'] );
		} );
		if ( $inner ) {
			$node['children'] = $deep ? self::to_nodes( $inner ) : count( $inner ) . ' blocks';
		}
		return $node;
	}

	public static function to_nodes( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) ) {
				$out[] = self::to_node( $block );
			}
		}
		return $out;
	}

	/** The page as short lines: [id] block<tag> .classes "text" {what it has}. A block without an ID is named by its place (@0.2). */
	public static function outline( array $blocks, $max_depth = 0 ) {
		$lines  = array();
		$by_id  = SNN_Global_Classes::by_id();
		$walk   = function ( array $list, $depth, $place ) use ( &$walk, &$lines, $by_id, $max_depth ) {
			$n = 0;
			foreach ( $list as $block ) {
				if ( empty( $block['blockName'] ) ) {
					continue;
				}
				$here = '' === $place ? '@' . $n : $place . '.' . $n;
				++$n;
				$a    = (array) $block['attrs'];
				$line = str_repeat( '  ', $depth ) . '[' . ( $a['htmlId'] ?? $here ) . '] ' . self::short_name( $block['blockName'] );
				if ( SNN_Components::BLOCK === $block['blockName'] ) {
					$line .= ' ' . (int) ( $a['componentId'] ?? 0 ) . ' "' . get_the_title( (int) ( $a['componentId'] ?? 0 ) ) . '"';
				}
				if ( SNN_Components::SLOT === $block['blockName'] ) {
					$line .= ' ' . ( $a['name'] ?? '' );
				}
				if ( ! empty( $a['tagName'] ) ) {
					$line .= '<' . $a['tagName'] . '>';
				}
				foreach ( (array) ( $a['globalClasses'] ?? array() ) as $id ) {
					$line .= ' .' . ( $by_id[ $id ]['name'] ?? $id );
				}
				$text = self::text_of( $block );
				if ( '' !== $text ) {
					$line .= ' "' . mb_substr( $text, 0, 70 ) . ( mb_strlen( $text ) > 70 ? '…' : '' ) . '"';
				} elseif ( ! empty( $a['metadata']['name'] ) ) {
					$line .= ' (' . $a['metadata']['name'] . ')';
				}
				$has = array();
				foreach ( array( 'responsive' => 'screens', 'states' => 'states', 'conditions' => 'conditions', 'interactions' => 'interactions', 'gsapTweens' => 'animation' ) as $key => $word ) {
					if ( ! empty( $a[ $key ] ) ) {
						$has[] = $word;
					}
				}
				if ( ! empty( $a['query']['enabled'] ) ) {
					$has[] = 'loop: ' . ( 'field' === ( $a['query']['source'] ?? '' ) ? 'field ' . $a['query']['field'] : ( $a['query']['postType'] ?? 'post' ) );
				}
				if ( $has ) {
					$line .= ' {' . implode( ', ', $has ) . '}';
				}
				$lines[]  = $line;
				$children = $block['innerBlocks'] ?? array();
				if ( $children && $max_depth && $depth + 1 >= $max_depth ) {
					$lines[] = str_repeat( '  ', $depth + 1 ) . '… ' . count( $children ) . ' inside';
				} else {
					$walk( $children, $depth + 1, $here );
				}
			}
		};
		$walk( $blocks, 0, '' );
		return implode( "\n", $lines );
	}

	/** The words of one block itself (not of the blocks inside it). */
	public static function text_of( array $block ) {
		$name = (string) ( $block['blockName'] ?? '' );
		$a    = (array) ( $block['attrs'] ?? array() );
		$raw  = '';
		if ( isset( self::TEXT_KEY[ $name ] ) && 'snn/code' !== $name ) {
			$raw = $a[ self::TEXT_KEY[ $name ] ] ?? '';
		} elseif ( isset( $block['innerHTML'] ) && ! isset( SNN_Blocks::definitions()[ $name ] ) ) {
			$raw = $block['innerHTML'];
		}
		$raw = is_scalar( $raw ) ? str_replace( array( '<br>', '<br/>', '<br />', '</li>' ), ' ', (string) $raw ) : '';
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}
