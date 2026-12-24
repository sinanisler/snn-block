<?php
/**
 * Section (snn/section): the outer part of a page. It stacks its children, as Bricks sections do.
 *
 * The engine (../../engine) builds the block from this class. Settings that only this block has go in this folder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Section_Block extends SNN_Block {

	public static function definition() {
		return array(
			'name'     => 'snn/section',
			'title'    => __( 'Section', 'snn' ),
			'tag'      => 'section',
			'tags'     => array( 'section', 'div', 'header', 'footer', 'main', 'article', 'aside', 'nav' ),
			'icon'     => 'editor-table',
			'order'    => 10,
			// Its defaults: a column that centres what is inside it, so a Container sits in the middle. No spacing: that is the author's choice.
			'layout'   => array(
				'display'       => 'flex',
				'flexDirection' => 'column',
				'alignItems'    => 'center',
			),
			// A new section holds a Container.
			'starterChildren' => array( 'snn/container' ),
			'supports' => array(
				'children' => true,
				'loop'     => true,
			),
		);
	}
}
