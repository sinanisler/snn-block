<?php
/**
 * Pages for the native MCP tools: read, change by block ID, save once, undo.
 *
 * A change is a list of operations. All of them work on the page in memory; the page is saved only when every one
 * succeeded and the result is valid. A page that is open in the editor is not written (its next save would undo the
 * change), unless the caller says force. Every write keeps the state before it as a WordPress revision, for undo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Native_Page {

	/** Seconds after which an editor that stopped reporting counts as closed (WordPress uses the same). */
	const LOCK_SECONDS = 150;

	const OPS = array( 'set', 'insert', 'move', 'duplicate', 'delete', 'replace', 'wrap', 'unwrap', 'replace_text' );

	/* ------------------------------------------------------------------
	 * The post
	 * ---------------------------------------------------------------- */

	/** The post, when the user may edit it. The same answer for missing and forbidden, so IDs cannot be probed. */
	public static function post( $post_id ) {
		$post = get_post( (int) $post_id );
		$ok   = $post && 'trash' !== $post->post_status && ( snn_ability_post_type( $post->post_type ) || in_array( $post->post_type, array( 'wp_template', 'wp_template_part', 'wp_block' ), true ) );
		if ( ! $ok || ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'post_not_found', sprintf( 'No page %d that you can edit.', (int) $post_id ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/** A short fingerprint of the content: it changes when anybody changes the page. */
	public static function digest( $content ) {
		return substr( sha1( (string) $content ), 0, 12 );
	}

	/** Who has the page open in the editor now: a name, or ''. The user's own open tab counts too. */
	public static function open_by( $post_id ) {
		$lock = explode( ':', (string) get_post_meta( $post_id, '_edit_lock', true ) );
		if ( empty( $lock[0] ) || (int) $lock[0] < time() - self::LOCK_SECONDS ) {
			return '';
		}
		$user = get_userdata( (int) ( $lock[1] ?? 0 ) );
		return $user ? $user->display_name : 'somebody';
	}

	/** Reasons not to write now: the page is open, or changed since the caller read it. */
	public static function guard( WP_Post $post, array $input ) {
		$expected = (string) ( $input['expected_digest'] ?? '' );
		if ( '' !== $expected && self::digest( $post->post_content ) !== $expected ) {
			return new WP_Error( 'snn_native_changed', 'Nothing was saved: the page changed since you read it. Read it again with snn/get-page, then repeat the change.', array( 'status' => 409 ) );
		}
		$who = empty( $input['force'] ) ? self::open_by( $post->ID ) : '';
		if ( '' !== $who ) {
			return new WP_Error( 'snn_native_open', sprintf( 'Nothing was saved: %s has this page open in the editor, and a save there would undo your change. Ask the user to close it. Send force: true only when the user says so.', $who ), array( 'status' => 423 ) );
		}
		return true;
	}

	/** The blocks of a post, without the empty text WordPress keeps between them. */
	public static function blocks( $content ) {
		$content = SNN_Block_Ids::fill( (string) $content );
		$tidy    = function ( array $blocks ) use ( &$tidy ) {
			$out = array();
			foreach ( $blocks as $b ) {
				if ( empty( $b['blockName'] ) && '' === trim( (string) $b['innerHTML'] ) ) {
					continue;
				}
				if ( isset( SNN_Blocks::definitions()[ (string) $b['blockName'] ] ) || in_array( $b['blockName'], array( SNN_Components::BLOCK, SNN_Components::SLOT ), true ) ) {
					$b = SNN_Native_Tree::block( $b['blockName'], (array) $b['attrs'], $tidy( $b['innerBlocks'] ) );
				}
				$out[] = $b;
			}
			return $out;
		};
		return $tidy( parse_blocks( $content ) );
	}

	/** Saves blocks to a post, after keeping the state before as a revision. Returns the facts of the write. */
	public static function save( WP_Post $post, array $blocks, array $fields = array() ) {
		$markup = SNN_Block_Ids::fill( serialize_blocks( $blocks ) );
		$undo   = self::keep( $post->ID );
		$result = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $markup ) + $fields ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		clean_post_cache( $post->ID );
		$stored = (string) get_post( $post->ID )->post_content;
		return array(
			'saved'         => true,
			'digest'        => self::digest( $stored ),
			'undo_revision' => $undo,
			// WordPress filters the content of users who may not post free HTML: say so instead of claiming success.
			'filtered'      => trim( $stored ) !== trim( $markup ),
		);
	}

	/** The state now as a revision (0 when revisions are off for this post). */
	private static function keep( $post_id ) {
		$post = get_post( $post_id );
		if ( ! wp_revisions_enabled( $post ) ) {
			return 0;
		}
		wp_save_post_revision( $post_id );
		foreach ( wp_get_post_revisions( $post_id, array( 'posts_per_page' => 5 ) ) as $rev ) {
			if ( ! wp_is_post_autosave( $rev ) && $rev->post_content === $post->post_content ) {
				return (int) $rev->ID;
			}
		}
		return 0;
	}

	/** Renders blocks as the front end does and reports what went wrong. */
	public static function render_check( array $blocks, $post_id = 0 ) {
		$run = function () use ( $blocks ) {
			return do_blocks( serialize_blocks( $blocks ) );
		};
		try {
			$post = $post_id ? get_post( $post_id ) : null;
			$html = $post ? SNN_Dynamic_Data::with_post( $post, $run ) : $run();
		} catch ( Throwable $e ) {
			return array( 'ok' => false, 'error' => $e->getMessage() );
		}
		$out = array( 'ok' => true, 'elements' => preg_match_all( '/<[a-z]/', (string) $html ) );
		$h1  = preg_match_all( '/<h1[\s>]/', (string) $html );
		if ( $h1 > 1 ) {
			$out['notes'][] = $h1 . ' h1 headings on the page; one is usual';
		}
		if ( preg_match_all( '/<img (?![^>]*\salt=)/', (string) $html ) ) {
			$out['notes'][] = 'an image has no alt text (altText, or altDecorative: true)';
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Finding a block in the tree
	 * ---------------------------------------------------------------- */

	/** The path (list of indexes) of a block by its ID or its place (@0.2.1), or null. */
	public static function find( array $blocks, $id ) {
		$id = trim( (string) $id );
		if ( preg_match( '/^@(\d+(?:\.\d+)*)$/', $id, $m ) ) {
			$path = array_map( 'intval', explode( '.', $m[1] ) );
			$list = $blocks;
			foreach ( $path as $i ) {
				if ( ! isset( $list[ $i ] ) ) {
					return null;
				}
				$list = $list[ $i ]['innerBlocks'];
			}
			return $path;
		}
		$id = ltrim( $id, '#' );
		foreach ( $blocks as $i => $block ) {
			if ( '' !== $id && ( $block['attrs']['htmlId'] ?? '' ) === $id ) {
				return array( $i );
			}
			$inner = self::find( $block['innerBlocks'], $id );
			if ( null !== $inner ) {
				return array_merge( array( $i ), $inner );
			}
		}
		return null;
	}

	public static function at( array $blocks, array $path ) {
		$block = null;
		foreach ( $path as $i ) {
			$block  = $blocks[ $i ];
			$blocks = $block['innerBlocks'];
		}
		return $block;
	}

	/** Runs $change on the list of siblings that holds $path (an empty path: the page's own list). */
	private static function siblings( array $blocks, array $parent, callable $change ) {
		if ( ! $parent ) {
			return array_values( $change( $blocks ) );
		}
		$i            = array_shift( $parent );
		$blocks[ $i ] = self::with_inner( $blocks[ $i ], self::siblings( $blocks[ $i ]['innerBlocks'], $parent, $change ) );
		return $blocks;
	}

	/** A block with other inner blocks. A block with HTML of its own around them keeps it. */
	private static function with_inner( array $block, array $inner ) {
		$first = array_search( null, $block['innerContent'], true );
		$keys  = array_keys( $block['innerContent'], null, true );
		$head  = false === $first ? $block['innerContent'] : array_slice( $block['innerContent'], 0, $first );
		$tail  = false === $first ? array() : array_slice( $block['innerContent'], end( $keys ) + 1 );
		if ( false === $first && count( $head ) === 1 && preg_match( '#^(.*?>)(\s*</[a-z0-9]+>\s*)$#is', $head[0], $m ) ) {
			$head = array( $m[1] );
			$tail = array( $m[2] );
		}
		$block['innerBlocks']  = array_values( $inner );
		$block['innerContent'] = array_merge( $head, $inner ? array_fill( 0, count( $inner ), null ) : array(), $tail );
		return $block;
	}

	private static function remove( array $blocks, array $path ) {
		$index = array_pop( $path );
		return self::siblings( $blocks, $path, function ( $list ) use ( $index ) {
			array_splice( $list, $index, 1 );
			return $list;
		} );
	}

	/** Where to put blocks: into, before or after a block; without any, the end of the page. array( parent path, index ) or an error text. */
	private static function place( array $blocks, array $op ) {
		foreach ( array( 'before', 'after', 'into' ) as $where ) {
			if ( ! isset( $op[ $where ] ) ) {
				continue;
			}
			$path = self::find( $blocks, $op[ $where ] );
			if ( null === $path ) {
				return 'no block "' . $op[ $where ] . '" on this page';
			}
			if ( 'into' === $where ) {
				$count = count( self::at( $blocks, $path )['innerBlocks'] );
				return array( $path, self::index( $op['position'] ?? 'end', $count ) );
			}
			$index = array_pop( $path );
			return array( $path, 'after' === $where ? $index + 1 : $index );
		}
		return array( array(), self::index( $op['position'] ?? 'end', count( $blocks ) ) );
	}

	private static function index( $position, $count ) {
		if ( 'start' === $position ) {
			return 0;
		}
		return is_numeric( $position ) ? max( 0, min( $count, (int) $position ) ) : $count;
	}

	private static function put( array $blocks, array $place, array $new ) {
		return self::siblings( $blocks, $place[0], function ( $list ) use ( $place, $new ) {
			array_splice( $list, $place[1], 0, $new );
			return $list;
		} );
	}

	/* ------------------------------------------------------------------
	 * Operations
	 * ---------------------------------------------------------------- */

	/** Applies the operations in order. Stops at the first that fails. $done gets one line per operation. */
	public static function apply( array $blocks, array $ops, array &$errors, array &$done ) {
		foreach ( array_values( $ops ) as $n => $op ) {
			$at     = 'operations[' . $n . ']';
			$op     = is_array( $op ) ? $op : array();
			$before = count( $errors );
			$blocks = self::one( $blocks, $op, $errors, $done, $at );
			if ( count( $errors ) > $before ) {
				return $blocks;
			}
		}
		return $blocks;
	}

	private static function one( array $blocks, array $op, array &$errors, array &$done, $at ) {
		$kind = (string) ( $op['op'] ?? '' );
		if ( ! in_array( $kind, self::OPS, true ) ) {
			$errors[] = $at . '.op: one of ' . implode( ', ', self::OPS );
			return $blocks;
		}
		$path = null;
		if ( in_array( $kind, array( 'set', 'move', 'duplicate', 'delete', 'replace', 'unwrap' ), true ) ) {
			$path = self::find( $blocks, $op['target'] ?? '' );
			if ( null === $path ) {
				$errors[] = $at . '.target: no block "' . ( is_scalar( $op['target'] ?? null ) ? $op['target'] : '' ) . '" on this page. Get the ids from snn/get-page';
				return $blocks;
			}
		}

		switch ( $kind ) {
			case 'set':
				$block = self::at( $blocks, $path );
				$name  = $block['blockName'];
				if ( SNN_Components::BLOCK === $name ) {
					$node  = array( 'component' => (int) $block['attrs']['componentId'], 'id' => $op['id'] ?? ( $block['attrs']['htmlId'] ?? '' ), 'props' => self::null_free( (array) ( $op['props'] ?? array() ) + (array) ( $block['attrs']['props'] ?? array() ) ) );
					$made  = SNN_Native_Tree::to_blocks( $node, $errors, $at );
					$fresh = $made ? self::with_inner( array( 'attrs' => $made[0]['attrs'] ) + $block, $block['innerBlocks'] ) : $block;
				} elseif ( isset( SNN_Blocks::definitions()[ $name ] ) ) {
					$fresh          = $block;
					$fresh['attrs'] = SNN_Native_Tree::attrs( $name, $op, SNN_Block_Migrations::run( (array) $block['attrs'], SNN_Blocks::class_of( $name ) ), $errors, $at );
				} else {
					$fresh = $block;
					foreach ( (array) ( $op['set'] ?? array() ) as $key => $value ) {
						if ( null === $value ) {
							unset( $fresh['attrs'][ $key ] );
						} else {
							$fresh['attrs'][ $key ] = $value;
						}
					}
				}
				$index  = $path[ count( $path ) - 1 ];
				$blocks = self::siblings( $blocks, array_slice( $path, 0, -1 ), function ( $list ) use ( $index, $fresh ) {
					$list[ $index ] = $fresh;
					return $list;
				} );
				$changed = self::changed( (array) $block['attrs'], (array) $fresh['attrs'] );
				$done[]  = 'set ' . $op['target'] . ': ' . ( $changed ? implode( ', ', $changed ) : 'nothing changed (it already had these values)' );
				return $blocks;

			case 'insert':
				$new   = SNN_Native_Tree::to_blocks( $op['blocks'] ?? null, $errors, $at . '.blocks' );
				$place = self::place( $blocks, $op );
				if ( is_string( $place ) ) {
					$errors[] = $at . ': ' . $place;
					return $blocks;
				}
				if ( ! $new ) {
					$errors[] = $at . '.blocks: nothing to insert';
					return $blocks;
				}
				$done[] = 'inserted ' . count( $new ) . ( 1 === count( $new ) ? ' block' : ' blocks' );
				return self::put( $blocks, $place, self::with_ids( $new ) );

			case 'replace':
				$new = SNN_Native_Tree::to_blocks( $op['blocks'] ?? null, $errors, $at . '.blocks' );
				if ( ! $new ) {
					$errors[] = $at . '.blocks: nothing to put there (use delete to remove a block)';
					return $blocks;
				}
				// One block for one block keeps the ID, so links and interactions that point to it still work.
				$old = self::at( $blocks, $path );
				if ( 1 === count( $new ) && empty( $new[0]['attrs']['htmlId'] ) && ! empty( $old['attrs']['htmlId'] ) ) {
					$new[0]['attrs']['htmlId'] = $old['attrs']['htmlId'];
				}
				$index  = array_pop( $path );
				$blocks = self::remove( $blocks, array_merge( $path, array( $index ) ) );
				$done[] = 'replaced ' . $op['target'];
				return self::put( $blocks, array( $path, $index ), self::with_ids( $new ) );

			case 'delete':
				$done[] = 'deleted ' . $op['target'];
				return self::remove( $blocks, $path );

			case 'duplicate':
				$copy   = self::copy( self::at( $blocks, $path ) );
				$index  = array_pop( $path );
				$done[] = 'duplicated ' . $op['target'] . ' as ' . ( $copy['attrs']['htmlId'] ?? 'a copy after it' );
				return self::put( $blocks, array( $path, $index + 1 ), array( $copy ) );

			case 'move':
				if ( ! isset( $op['before'] ) && ! isset( $op['after'] ) && ! isset( $op['into'] ) && ! isset( $op['position'] ) ) {
					$errors[] = $at . ': say where: before, after or into a block, or position (start, end or a number) on the page';
					return $blocks;
				}
				$block = self::at( $blocks, $path );
				$goal  = $op['before'] ?? ( $op['after'] ?? ( $op['into'] ?? null ) );
				$to    = null === $goal ? null : self::find( $blocks, $goal );
				if ( null !== $goal && null === $to ) {
					$errors[] = $at . ': no block "' . $goal . '" on this page';
					return $blocks;
				}
				if ( null !== $to && array_slice( $to, 0, count( $path ) ) === $path ) {
					$errors[] = $at . ': a block cannot move into or next to itself';
					return $blocks;
				}
				// The goal keeps its ID while the block is taken out; a place (@0.2) would shift, so it is marked first.
				$mark = null;
				if ( null !== $to ) {
					$mark   = 'snn-move-' . wp_generate_password( 8, false );
					$blocks = self::mark( $blocks, $to, $mark );
				}
				$without = self::remove( $blocks, $path );
				$where   = null === $mark ? self::place( $without, $op ) : self::place_marked( $without, $op, $mark );
				$out     = self::put( $without, $where, array( $block ) );
				$done[]  = 'moved ' . $op['target'];
				return null === $mark ? $out : self::unmark( $out );

			case 'wrap':
				$targets = array_values( (array) ( $op['targets'] ?? ( isset( $op['target'] ) ? array( $op['target'] ) : array() ) ) );
				$paths   = array();
				foreach ( $targets as $t ) {
					$p = self::find( $blocks, $t );
					if ( null === $p ) {
						$errors[] = $at . '.targets: no block "' . $t . '" on this page';
						return $blocks;
					}
					$paths[] = $p;
				}
				usort( $paths, function ( $a, $b ) {
					return end( $a ) <=> end( $b );
				} );
				$parent = $paths ? array_slice( $paths[0], 0, -1 ) : array();
				foreach ( $paths as $i => $p ) {
					if ( array_slice( $p, 0, -1 ) !== $parent || end( $p ) !== end( $paths[0] ) + $i ) {
						$errors[] = $at . '.targets: the blocks must stand next to each other in the same box';
						return $blocks;
					}
				}
				$with = SNN_Native_Tree::to_blocks( $op['with'] ?? array( 'block' => 'div' ), $errors, $at . '.with' );
				if ( ! $paths || 1 !== count( $with ) || $with[0]['innerBlocks'] ) {
					$errors[] = $at . ': needs targets, and "with": one box without children';
					return $blocks;
				}
				$first  = end( $paths[0] );
				$box    = self::with_ids( $with )[0];
				$blocks = self::siblings( $blocks, $parent, function ( $list ) use ( $first, $paths, $box ) {
					$inner = array_slice( $list, $first, count( $paths ) );
					array_splice( $list, $first, count( $paths ), array( SNN_Native_Page::fill( $box, $inner ) ) );
					return $list;
				} );
				$done[] = 'wrapped ' . count( $paths ) . ' in ' . ( $box['attrs']['htmlId'] ?? 'a box' );
				return $blocks;

			case 'unwrap':
				$inner  = self::at( $blocks, $path )['innerBlocks'];
				$index  = array_pop( $path );
				$done[] = 'unwrapped ' . $op['target'];
				return self::put( self::remove( $blocks, array_merge( $path, array( $index ) ) ), array( $path, $index ), $inner );

			case 'replace_text':
				$find  = (string) ( $op['find'] ?? '' );
				$count = 0;
				if ( '' === $find || ! isset( $op['replace'] ) ) {
					$errors[] = $at . ': needs find and replace';
					return $blocks;
				}
				$scope = isset( $op['target'] ) ? self::find( $blocks, $op['target'] ) : array();
				if ( null === $scope ) {
					$errors[] = $at . '.target: no block "' . $op['target'] . '" on this page';
					return $blocks;
				}
				$out = self::replace_text( $blocks, $scope, $find, (string) $op['replace'], $count );
				if ( ! $count ) {
					$errors[] = $at . ': the text "' . mb_substr( $find, 0, 60 ) . '" is not in the blocks here (texts with formatting are written with their tags, see snn/get-page with block)';
					return $blocks;
				}
				$done[] = 'replaced the text ' . $count . ( 1 === $count ? ' time' : ' times' );
				return $out;
		}
		return $blocks;
	}

	/** A box filled with blocks (used by wrap). */
	public static function fill( array $box, array $inner ) {
		return self::with_inner( $box, $inner );
	}

	private static function null_free( array $values ) {
		return array_filter( $values, function ( $v ) {
			return null !== $v;
		} );
	}

	/** Every block of ours with an ID, so the answer can name the new blocks. */
	private static function with_ids( array $blocks ) {
		return self::blocks( serialize_blocks( $blocks ) );
	}

	private static function mark( array $blocks, array $path, $mark ) {
		$i = array_shift( $path );
		if ( ! $path ) {
			$blocks[ $i ]['__mark'] = $mark;
		} else {
			$blocks[ $i ]['innerBlocks'] = self::mark( $blocks[ $i ]['innerBlocks'], $path, $mark );
		}
		return $blocks;
	}

	private static function unmark( array $blocks ) {
		foreach ( $blocks as &$b ) {
			unset( $b['__mark'] );
			$b['innerBlocks'] = self::unmark( $b['innerBlocks'] );
		}
		unset( $b );
		return $blocks;
	}

	private static function find_mark( array $blocks, $mark ) {
		foreach ( $blocks as $i => $b ) {
			if ( ( $b['__mark'] ?? '' ) === $mark ) {
				return array( $i );
			}
			$inner = self::find_mark( $b['innerBlocks'], $mark );
			if ( null !== $inner ) {
				return array_merge( array( $i ), $inner );
			}
		}
		return null;
	}

	private static function place_marked( array $blocks, array $op, $mark ) {
		$path = self::find_mark( $blocks, $mark );
		if ( ! isset( $op['before'] ) && ! isset( $op['after'] ) ) {
			return array( $path, self::index( $op['position'] ?? 'end', count( self::at( $blocks, $path )['innerBlocks'] ) ) );
		}
		$index = array_pop( $path );
		return array( $path, isset( $op['before'] ) ? $index : $index + 1 );
	}

	/** A copy with new IDs. Links, interactions and animations inside it that point to its own blocks point to the copy's. */
	private static function copy( array $block ) {
		$ids  = array();
		$walk = function ( array $b ) use ( &$walk, &$ids ) {
			$old = (string) ( $b['attrs']['htmlId'] ?? '' );
			if ( '' !== $old && false === strpos( $old, '{' ) ) {
				$ids[ $old ]          = SNN_Block_Ids::new_id( array_flip( $ids ) );
				$b['attrs']['htmlId'] = $ids[ $old ];
			}
			unset( $b['attrs']['snnNodeId'] );
			$b['innerBlocks'] = array_map( $walk, $b['innerBlocks'] );
			return $b;
		};
		$copy  = $walk( $block );
		$point = function ( $value ) use ( &$point, &$ids ) {
			if ( is_array( $value ) ) {
				return array_map( $point, $value );
			}
			if ( ! is_string( $value ) || '' === $value ) {
				return $value;
			}
			if ( isset( $ids[ $value ] ) ) {
				return $ids[ $value ];
			}
			foreach ( $ids as $old => $new ) {
				$value = preg_replace( '/#' . preg_quote( $old, '/' ) . '(?![A-Za-z0-9_-])/', '#' . $new, $value );
			}
			return $value;
		};
		$links = function ( array $b ) use ( &$links, $point ) {
			foreach ( array( 'interactions', 'gsapTweens', 'gsapScroll', 'linkUrl', 'customCss', 'customAttributes' ) as $key ) {
				if ( isset( $b['attrs'][ $key ] ) ) {
					$b['attrs'][ $key ] = $point( $b['attrs'][ $key ] );
				}
			}
			$b['innerBlocks'] = array_map( $links, $b['innerBlocks'] );
			return $b;
		};
		return $links( $copy );
	}

	/** Replaces words in the texts of our blocks and in the properties of components, in the whole page or inside one block. */
	private static function replace_text( array $blocks, array $scope, $find, $replace, &$count ) {
		$swap = function ( $value ) use ( $find, $replace, &$count ) {
			if ( ! is_string( $value ) ) {
				return $value;
			}
			$n     = 0;
			$value = str_replace( $find, $replace, $value, $n );
			$count += $n;
			return $value;
		};
		$walk = function ( array $b ) use ( &$walk, $swap ) {
			$name = (string) $b['blockName'];
			if ( isset( SNN_Blocks::definitions()[ $name ] ) ) {
				foreach ( (array) call_user_func( array( SNN_Blocks::class_of( $name ), 'translatable' ) ) as $key => $type ) {
					if ( in_array( $type, array( 'rich', 'text' ), true ) && isset( $b['attrs'][ $key ] ) ) {
						$b['attrs'][ $key ] = $swap( $b['attrs'][ $key ] );
					}
				}
			} elseif ( SNN_Components::BLOCK === $name && ! empty( $b['attrs']['props'] ) ) {
				$b['attrs']['props'] = array_map( $swap, (array) $b['attrs']['props'] );
			}
			$b['innerBlocks'] = array_map( $walk, $b['innerBlocks'] );
			return $b;
		};
		if ( ! $scope ) {
			return array_map( $walk, $blocks );
		}
		$index = array_pop( $scope );
		return self::siblings( $blocks, $scope, function ( $list ) use ( $index, $walk ) {
			$list[ $index ] = $walk( $list[ $index ] );
			return $list;
		} );
	}

	/** The settings that differ between two versions of a block. */
	private static function changed( array $a, array $b ) {
		$out = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $key ) {
			if ( SNN_Block_Migrations::KEY !== $key && ( $a[ $key ] ?? null ) !== ( $b[ $key ] ?? null ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}
}
