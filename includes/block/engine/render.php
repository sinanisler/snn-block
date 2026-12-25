<?php
/**
 * Rendering: every block of ours is printed here, so a saved page never depends on the editor.
 *
 * A block is one element: its tag, ID, classes, style, custom attributes, animations and interactions, with its
 * inside (the inner blocks, or what the block's class prints). A block with a query loop is printed once for each
 * post. The block's class (blocks/<folder>/block.php) can change the tag, add attributes and declarations, and
 * print the inside.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Block_Render {

	/**
	 * What the outermost query loop has printed so far: its style rules (by class name) and its IDs (with a count).
	 * Null outside a loop. A loop repeats the same blocks for each post, so a rule is printed once (its class name
	 * is the hash of its text) and a repeated ID gets a number (card, card-2, card-3). It lives only while the loop
	 * renders, so a block rendered on its own (the post content tag, the MCP post content) keeps its own styles.
	 */
	private static $loop_printed = null;

	/** The render callback of every block (see SNN_Blocks::register()). */
	public static function render( $attributes, $content, $block ) {
		$a   = SNN_Blocks::clean( $attributes, $block->name );
		// The block type's own align, for a flex box that sets none (SNN_Style_Props::declarations()).
		$a['__align'] = SNN_Blocks::definition( $block->name )['layout']['alignItems'];
		$ctx = is_array( $block->context ) ? $block->context : array();

		if ( empty( $a['query']['enabled'] ) ) {
			// The conditions are checked for a block outside a loop here, and for each loop item below.
			if ( ! SNN_Block_Tools::passes( $a['conditions'], self::dynamic_context( $ctx ) ) ) {
				return '';
			}
			return self::element( $a, $block->name, $ctx, self::inner( $block, $a, $ctx ) );
		}

		// The query loop: the element, with its children, once for each post.
		$found = SNN_Query_Loop::posts( $a['query'], self::dynamic_context( $ctx ) );
		return implode( '', self::in_loop(
			function () use ( $a, $block, $ctx, $found ) {
				return self::loop_items( $a, $block, $ctx, $found );
			}
		) );
	}

	/**
	 * Runs a callback as a loop: the outermost loop owns the record of what is printed, and a loop inside it adds to
	 * the same record.
	 */
	public static function in_loop( callable $callback ) {
		$owner = null === self::$loop_printed;
		if ( $owner ) {
			self::$loop_printed = array(
				'styles' => array(),
				'ids'    => array(),
			);
		}
		try {
			return $callback();
		} finally {
			if ( $owner ) {
				self::$loop_printed = null;
			}
		}
	}

	/**
	 * The loop's element, with its children, once for each post found: one HTML string per post (empty when the
	 * post fails the conditions). $limit stops after that many posts (0: all of them); the editor's preview uses it.
	 */
	public static function loop_items( array $a, $block, array $ctx, array $found, $limit = 0 ) {
		$items = array();
		// Rows and pictures of a custom field: the post stays the one around the loop.
		foreach ( $found['rows'] ?? array() as $index => $row ) {
			if ( $limit && $index >= $limit ) {
				break;
			}
			$loop_ctx = array_merge( $ctx, array( SNN_Blocks::CONTEXT_INDEX => $index, SNN_Blocks::CONTEXT_COUNT => $found['found'] ) );
			$items[]  = (string) SNN_Fields::with_row(
				$row,
				function () use ( $a, $block, $loop_ctx ) {
					if ( ! SNN_Block_Tools::passes( $a['conditions'], self::dynamic_context( $loop_ctx ) ) ) {
						return '';
					}
					return self::element( $a, $block->name, $loop_ctx, self::inner( $block, $a, $loop_ctx, $loop_ctx ) );
				}
			);
		}
		foreach ( $found['posts'] ?? array() as $index => $post ) {
			if ( $limit && $index >= $limit ) {
				break;
			}
			// The loop's own keys, and core's postId and postType, so a core block inside (Post Title, Post Featured Image)
			// shows this item's post as it does in the core query loop.
			$loop_ctx = array_merge(
				$ctx,
				array(
					SNN_Blocks::CONTEXT_POST  => $post->ID,
					SNN_Blocks::CONTEXT_INDEX => $index,
					SNN_Blocks::CONTEXT_COUNT => $found['found'],
					'postId'                  => $post->ID,
					'postType'                => $post->post_type,
				)
			);
			$items[] = (string) SNN_Dynamic_Data::with_post(
				$post,
				function () use ( $a, $block, $loop_ctx ) {
					if ( ! SNN_Block_Tools::passes( $a['conditions'], self::dynamic_context( $loop_ctx ) ) ) {
						return '';
					}
					return self::element( $a, $block->name, $loop_ctx, self::inner( $block, $a, $loop_ctx, $loop_ctx ) );
				}
			);
		}
		return $items;
	}

	/**
	 * The inner blocks, rendered once, as WordPress renders the inner blocks of a block: with the context of every block
	 * around them (core's postId and postType, a synced pattern's overrides, what our blocks provide) and through the
	 * filters pre_render_block, render_block_data and render_block_context. Our blocks skip WordPress's own pass
	 * (skip_inner_blocks, see SNN_Blocks::register()), so this is the only one.
	 *
	 * In a loop item ($loop: the loop's keys for this post) each child is made again with those keys added to its
	 * context, so the item's blocks read the item's post. Outside a loop the children WordPress made are rendered as they are.
	 */
	private static function children( $block, array $loop = array() ) {
		$html = '';
		if ( ! $block->inner_blocks ) {
			return $html;
		}
		$child_ctx = null;
		if ( $loop ) {
			// What the children would get: the context around this block, what it provides, then the loop's keys.
			$child_ctx = array_merge( self::available_context( $block ), self::provided_context( $block ), $loop );
		}
		foreach ( $block->inner_blocks as $inner ) {
			$child = null === $child_ctx ? $inner : new WP_Block( $inner->parsed_block, $child_ctx );
			$pre   = apply_filters( 'pre_render_block', null, $child->parsed_block, $block );
			if ( null !== $pre ) {
				$html .= $pre;
				continue;
			}
			$source     = $child->parsed_block;
			$source_ctx = $child->context;
			$child->parsed_block = apply_filters( 'render_block_data', $child->parsed_block, $source, $block );
			$child->context      = apply_filters( 'render_block_context', $child->context, $child->parsed_block, $block );
			if ( $child->context !== $source_ctx ) {
				$child->refresh_context_dependents();
			} elseif ( $child->parsed_block !== $source ) {
				$child->refresh_parsed_block_dependents();
			}
			$html .= $child->render();
			// Outside a loop the child is WordPress's own object: put it back as it was, so a second render of this block
			// (a block printed twice) starts from the saved block again.
			if ( null === $child_ctx ) {
				$child->parsed_block = $source;
				$child->context      = $source_ctx;
			}
		}
		return $html;
	}

	/** The context a block was made with (everything the blocks around it gave). WordPress keeps it protected. */
	private static function available_context( WP_Block $block ) {
		$read = function () {
			return is_array( $this->available_context ?? null ) ? $this->available_context : array();
		};
		return array_merge( $read->call( $block ), (array) $block->context );
	}

	/** What a block provides to its children: its definition's provides, read from its attributes. */
	private static function provided_context( WP_Block $block ) {
		$out = array();
		$provides = $block->block_type && is_array( $block->block_type->provides_context ) ? $block->block_type->provides_context : array();
		foreach ( $provides as $name => $attribute ) {
			if ( array_key_exists( $attribute, (array) $block->attributes ) ) {
				$out[ $name ] = $block->attributes[ $attribute ];
			}
		}
		return $out;
	}

	/** What goes inside the element: what the block's class prints, or the inner blocks when it prints none (null). */
	private static function inner( $block, array $a, array $ctx, array $loop = array() ) {
		$html = call_user_func( array( SNN_Blocks::class_of( $block->name ), 'render' ), $a, self::dynamic_context( $ctx ) );
		return null === $html ? self::children( $block, $loop ) : (string) $html;
	}

	/** A style element, or nothing when the loop being rendered has printed the rule of this class already. */
	private static function loop_once( $class, $html ) {
		if ( null === self::$loop_printed ) {
			return $html;
		}
		if ( isset( self::$loop_printed['styles'][ $class ] ) ) {
			return '';
		}
		self::$loop_printed['styles'][ $class ] = true;
		return $html;
	}

	/** The ID as written, or with a number (-2, -3) when the loop being rendered has used it already. */
	private static function loop_id( $id ) {
		if ( '' === $id || null === self::$loop_printed ) {
			return $id;
		}
		$seen                             = self::$loop_printed['ids'][ $id ] ?? 0;
		self::$loop_printed['ids'][ $id ] = $seen + 1;
		return $seen ? $id . '-' . ( $seen + 1 ) : $id;
	}

	/** The element itself: tag, ID, classes and the style. */
	private static function element( array $a, $name, array $ctx, $inner ) {
		$dyn   = self::dynamic_context( $ctx );
		$def   = SNN_Blocks::definition( $name );
		$class = $def['class'];

		if ( call_user_func( array( $class, 'bare' ), $a ) ) {
			return $inner;
		}
		// What the block's class changes on the element: the tag (a for a link), attributes and declarations.
		$own = (array) call_user_func( array( $class, 'element' ), $a, $dyn ) + array(
			'tag'   => $a['tagName'],
			'attrs' => array(),
			'style' => array(),
		);
		// The a tag of a block that can be a link (Div, Container): a link with its settings, or a div when there is
		// no URL (an a without href is not a link).
		if ( 'a' === $a['tagName'] && $def['supports']['link'] ) {
			$link         = SNN_Block_Link::element_attrs( $a, $dyn );
			$own['tag']   = $link ? 'a' : 'div';
			$own['attrs'] = $link ? $link : array();
		}

		// The block's files: its look, and its front-end script when this block uses it.
		$folder = $def['folder'];
		if ( wp_style_is( SNN_Blocks::handle( $folder ), 'registered' ) ) {
			wp_enqueue_style( SNN_Blocks::handle( $folder ) );
		}
		if ( wp_script_is( SNN_Blocks::handle( $folder, true ), 'registered' ) && call_user_func( array( $class, 'uses_front' ), $a ) ) {
			wp_enqueue_script( SNN_Blocks::handle( $folder, true ) );
		}

		$id     = self::loop_id( preg_replace( '/[^A-Za-z0-9_-]/', '', SNN_Dynamic_Data::render( $a['htmlId'], $dyn, 'plain' ) ) );
		$custom = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( SNN_Dynamic_Data::render( $a['cssClasses'], $dyn, 'plain' ) ) ) ) );
		$style  = SNN_Style::style( $a, $dyn );
		// A background video sits at z-index -2 in the block's own stacking context, under the overlay and the content.
		$video = $def['supports']['children'] ? SNN_Background_Video::html( $a, $dyn ) : '';
		if ( '' !== $video ) {
			array_unshift( $own['style'], 'position:relative', 'isolation:isolate' );
		}
		// The class's own declarations come first, so the Style groups win where both set a property.
		if ( $own['style'] ) {
			$style = implode( ';', array_filter( $own['style'] ) ) . ( '' !== $style ? ';' . $style : '' );
		}

		// The global classes (features/global-classes.php): their names, and their rules added to the page once.
		list( $global_names, $global_prefix ) = SNN_Global_Classes::use_classes( $a['globalClasses'] ?? array() );

		// The block's own class (wp-block-snn-section and so on) first, then the global classes, then the author's classes.
		$classes = array_merge( array( SNN_Blocks::block_class( $name ) ), $global_names, $custom );

		// A block with global classes: the declarations it only has from its defaults (a Section is flex, column) go in a
		// weak rule (:where, 0-0-0), so a class can change them. What the author set stays in the block's own rule and wins.
		$weak = '';
		if ( $global_names && '' !== $style ) {
			$default_decls = self::default_declarations( $name, $dyn );
			$strong        = array();
			$weak_list     = array();
			foreach ( explode( ';', $style ) as $decl ) {
				if ( isset( $default_decls[ $decl ] ) ) {
					$weak_list[] = $decl;
				} else {
					$strong[] = $decl;
				}
			}
			$style = implode( ';', $strong );
			$weak  = implode( ';', $weak_list );
		}

		// The style is a rule of the block's own class, in the page's style sheet (style-sheet.php): the declarations, the
		// media rules of its views (only the values that change), and the overlay (the block's ::before, Apply to: Overlay).
		// The class is a hash of the rule's text, so a block with the same style as another (a loop's items) shares it.
		// The selector is the class twice: that is stronger than a theme's rule for one class, as an inline style was.
		$prefix       = '';
		$inline_style = '';
		$views        = SNN_Style::view_rules( $a, $dyn );
		$before       = implode( ';', SNN_Style_Props::overlay( $a ) );
		$after        = implode( ';', SNN_Style_Props::shapes( $a ) );
		$hover        = SNN_Style::all_state_rules( $a, $dyn );
		if ( '' === $views && '' === $before && '' === $after && '' === $hover && '' === $weak && ! SNN_Style_Sheet::in_page() ) {
			// Outside a page (a REST answer, a command-line render) a block with no view and no overlay keeps its inline style:
			// there is no page sheet to print its rule in, and nothing else needs a rule.
			$inline_style = $style;
		} elseif ( '' !== $style || '' !== $views || '' !== $before || '' !== $after || '' !== $hover || '' !== $weak ) {
			$rule      = 'snn-s-' . substr( md5( $style . '|' . $views . '|' . $before . '|' . $hover . '|' . $weak . ( '' !== $after ? '|' . $after : '' ) ), 0, 10 );
			$selector  = '.' . $rule . '.' . $rule;
			$classes[] = $rule;
			$css       = ( '' !== $weak ? ':where(.' . $rule . '){' . $weak . '}' : '' )
				. ( '' !== $style ? $selector . '{' . $style . '}' : '' )
				. ( '' !== $before ? $selector . '::before{' . $before . '}' : '' )
				. ( '' !== $after ? $selector . '::after{' . $after . '}' : '' )
				. str_replace( '%CLASS%', $rule . '.' . $rule, $views )
				. str_replace( '%CLASS%', $rule . '.' . $rule, $hover );
			$prefix    = self::loop_once( $rule, SNN_Style_Sheet::add( $rule, $css ) );
			// A preset animation needs its keyframes (front/keyframes.css), loaded once for the page.
			if ( false !== strpos( $css, 'animation-name:snn-' ) ) {
				SNN_Block_Editor_Assets::enqueue_keyframes();
			}
		}

		$extra = array(
			'class' => implode( ' ', $classes ),
		);
		if ( '' !== $id ) {
			$extra['id'] = $id;
		}
		// Custom CSS: %root% is the block. The block gets a class of its own, so the rule reaches only this block.
		$custom_css = SNN_Style::block_css( $a );
		if ( '' !== $custom_css ) {
			$custom_class    = 'snn-c-' . substr( md5( $custom_css ), 0, 10 );
			$extra['class'] .= ' ' . $custom_class;
			$prefix         .= self::loop_once( $custom_class, SNN_Style_Sheet::add( $custom_class, SNN_Style::scope_css( $custom_css, '.' . $custom_class ) ) );
		}
		// The class's attributes (a link's href, target and rel) come before the custom ones, which may change them.
		// get_block_wrapper_attributes escapes them.
		foreach ( $own['attrs'] as $attr_name => $attr_value ) {
			$extra[ $attr_name ] = $attr_value;
		}
		if ( $a['noSnippet'] && in_array( $own['tag'], array( 'div', 'section', 'span' ), true ) ) {
			$extra['data-nosnippet'] = 'true';
		}
		foreach ( $a['customAttributes'] as $row ) {
			$extra[ $row['name'] ] = $row['value'];
		}

		// GSAP animations (the Animations icon): the block's Scroll Trigger and tweens as one line of JSON. Written only
		// while the GSAP setting is on; that setting loads the runtime site-wide (assets/js/snn-animate.js).
		$animation = SNN_Animation::enabled() ? SNN_Animation::block_attribute( $a ) : '';
		if ( '' !== $animation ) {
			$extra['data-snn-anim'] = $animation;
		}
		// The interactions travel on the element as JSON; the front end script (front/interactions.js) runs them.
		// Start animation runs the Web Animations API there, so it needs no GSAP.
		$interactions = SNN_Block_Tools::interactions_attribute( $a['interactions'] );
		if ( '' !== $interactions ) {
			$extra['data-snn-interactions'] = $interactions;
			SNN_Block_Tools::enqueue_front();
		}
		$attrs = get_block_wrapper_attributes( $extra );
		// Outside a page only (see above): written here, not through the wrapper, which would drop grid-auto-flow. Every value
		// in it has already been checked by SNN_Style_Props::check().
		if ( '' !== $inline_style ) {
			$attrs .= ' style="' . esc_attr( $inline_style ) . '"';
		}

		$tag = $own['tag'];
		return $global_prefix . $prefix . '<' . $tag . ' ' . $attrs . '>' . $inner . $video . '</' . $tag . '>';
	}

	/**
	 * The declarations a block of this type writes with nothing set (its defaults: a Section's display flex, column, nowrap),
	 * and its starter values (what a new block gets from the inserter), so a class wins over a starter nobody changed,
	 * as a set: "property:value" => true. Kept per block type for the request.
	 */
	private static function default_declarations( $name, array $dyn ) {
		static $cache = array();
		if ( ! isset( $cache[ $name ] ) ) {
			$defaults = array();
			foreach ( SNN_Blocks::attributes( $name ) as $key => $spec ) {
				$defaults[ $key ] = $spec['default'] ?? '';
			}
			$defaults['__align'] = SNN_Blocks::definition( $name )['layout']['alignItems'];
			$class = SNN_Blocks::definition( $name )['class'];
			$own   = (array) call_user_func( array( $class, 'element' ), $defaults, $dyn );
			$decls = array_merge( array_filter( (array) ( $own['style'] ?? array() ) ), SNN_Style_Props::declarations( $defaults, $dyn, false ) );
			$def   = SNN_Blocks::definition( $name );
			$start = $def['starter'];
			foreach ( $def['starterGlobal'] as $swap ) {
				$start += $swap['add'] ?? array();
			}
			$decls = array_merge( $decls, SNN_Style_Props::declarations( array_merge( $defaults, $start ), $dyn, false ) );
			$cache[ $name ] = array_fill_keys( $decls, true );
		}
		return $cache[ $name ];
	}

	/**
	 * The context the dynamic tags read: the loop's post, index and count. Outside our loop the post is core's postId
	 * when a template or the core query loop gives one. 'context' holds every context value the block received, for its
	 * class (a parent's provided values).
	 */
	public static function dynamic_context( array $ctx ) {
		return array(
			'post_id' => (int) ( $ctx[ SNN_Blocks::CONTEXT_POST ] ?? ( $ctx['postId'] ?? 0 ) ),
			'index'   => $ctx[ SNN_Blocks::CONTEXT_INDEX ] ?? null,
			'count'   => $ctx[ SNN_Blocks::CONTEXT_COUNT ] ?? null,
			'context' => $ctx,
		);
	}
}
