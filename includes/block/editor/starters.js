/**
 * SNN block editor: what a new block starts with. Each block's starter values (starter in its definition, block.php) are
 * a default variation of the block type, so WordPress writes them on the block when it comes from the inserter. They are
 * ordinary values of that block: shown in the panel, changed or cleared like any other, and in no stylesheet.
 * A block that is loaded, pasted or made in code gets nothing.
 *
 * Where Global styles sets a field for the block type (Container: Maximum width), the starter leaves it out, so the site's
 * value applies (starterGlobal in the definition). Global styles calls refresh() when its values change.
 *
 * Loaded before register.js, which calls register() after the block types exist.
 */
( function ( wp ) {
	const NAME = 'snn-starter';
	const defs = snn.data.definitions || [];
	let globals = snn.data.globalBlocks || {};

	/** The starter values of a block as the site's Global styles leave them. */
	function valuesOf( def ) {
		const out = { ...( def.starter || {} ) };
		Object.entries( def.starterGlobal || {} ).forEach( ( [ field, swap ] ) => {
			if ( Object.keys( out ).length && ( globals[ def.name ] || {} )[ field ] ) {
				( swap.drop || [] ).forEach( ( key ) => delete out[ key ] );
				Object.assign( out, swap.add || {} );
			}
		} );
		return out;
	}

	/** Every value a starter of this block can write, whatever Global styles sets (register.js keeps these weak under a class). */
	function all( def ) {
		return Object.assign( {}, ...Object.values( def.starterGlobal || {} ).map( ( swap ) => swap.add || {} ), def.starter || {} );
	}

	const attributesOf = ( def ) => ( { ...valuesOf( def ), [ snn.migrations.KEY ]: snn.migrations.VERSION } );

	/** [ name, attributes, children ] of each child a new block starts with. */
	function childrenOf( def ) {
		return ( def.starterChildren || [] )
			.map( ( name ) => defs.find( ( d ) => d.name === name ) )
			.filter( ( child ) => child && child.name !== def.name )
			.map( ( child ) => [ child.name, attributesOf( child ) ] );
	}

	function register() {
		defs.forEach( ( def ) => {
			const children = childrenOf( def );
			wp.blocks.unregisterBlockVariation( def.name, NAME );
			if ( ! Object.keys( def.starter || {} ).length && ! children.length ) {
				return;
			}
			wp.blocks.registerBlockVariation( def.name, {
				name: NAME,
				title: def.title,
				isDefault: true,
				scope: [ 'inserter' ],
				attributes: attributesOf( def ),
				innerBlocks: children,
			} );
		} );
	}

	/** New values of Global styles (its blocks part): the starters are made again. */
	function refresh( blocks ) {
		if ( blocks ) {
			globals = blocks;
			register();
		}
	}

	snn.starters = { register, refresh, all };
} )( window.wp );
