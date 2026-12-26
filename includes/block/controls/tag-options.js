/**
 * The options of a dynamic tag, as a small form in the tag list (controls.js, TagPicker): shorten, case, replace, numbers,
 * if and else, another post, links. It writes the tag, so nobody has to know the spelling, and shows what it gives.
 * The server side is features/tag-options.php.
 */
( function ( wp ) {
	const { createElement: h, useState } = wp.element;
	const { __ } = wp.i18n;

	/** A value of an option: as it is, or in the quotation marks that are not in it. */
	function quoted( value ) {
		const v = String( value );
		if ( /^[^\s{}'"@]+$/.test( v ) ) {
			return v;
		}
		if ( v.indexOf( "'" ) === -1 ) {
			return "'" + v + "'";
		}
		// Both marks in one text: the single one becomes an apostrophe, which reads the same.
		return v.indexOf( '"' ) === -1 ? '"' + v + '"' : "'" + v.replace( /'/g, '’' ) + "'";
	}

	/** The tag with its options. o: what the form holds. */
	function write( key, o ) {
		const out = [];
		const add = ( name, value ) => out.push( '@' + name + ( value === undefined ? '' : ':' + quoted( value ) ) );
		const has = ( k ) => o[ k ] !== undefined && String( o[ k ] ) !== '';
		if ( has( 'id' ) ) {
			add( 'id', o.id );
		}
		if ( o.time ) {
			add( o.time );
		}
		if ( o.math && has( 'by' ) ) {
			add( o.math, o.by );
		}
		if ( has( 'decimals' ) ) {
			add( 'decimals', o.decimals );
		}
		if ( has( 'length' ) ) {
			add( o.unit || 'words', o.length );
		}
		if ( o.case ) {
			add( o.case );
		}
		if ( has( 'replace' ) ) {
			add( 'replace', o.replace );
			if ( has( 'with' ) ) {
				add( 'with', o.with );
			}
		}
		if ( o.compare && ( has( 'then' ) || has( 'else' ) || o.compare !== 'filled' ) ) {
			if ( o.compare !== 'filled' ) {
				add( o.compare, o.other || '' );
			}
			if ( has( 'then' ) ) {
				add( 'then', o.then );
			}
			if ( has( 'else' ) ) {
				add( 'else', o.else );
			}
		}
		if ( o.link === 'tel' || o.link === 'mailto' ) {
			add( o.link );
		} else if ( o.link ) {
			add( 'link' );
			if ( o.link === 'newtab' ) {
				add( 'newtab' );
			}
		}
		if ( has( 'before' ) ) {
			add( 'before', o.before );
		}
		if ( has( 'after' ) ) {
			add( 'after', o.after );
		}
		if ( has( 'fallback' ) ) {
			add( 'fallback', o.fallback );
		}
		return '{' + key + ( o.arg ? ':' + String( o.arg ).replace( /[{}]/g, '' ) : '' ) + ( out.length ? ' ' + out.join( ' ' ) : '' ) + '}';
	}

	/** The form. tag: a tag of the list. usePreview: controls.js's. */
	function TagOptions( { tag, onInsert, onBack, usePreview } ) {
		const parts = tag.key.split( ':' );
		const [ o, setO ] = useState( {} );
		const text = write( tag.key, o );
		const shown = usePreview( text );
		const set = ( k ) => ( e ) => setO( Object.assign( {}, o, { [ k ]: e.target.value } ) );
		const input = ( k, label, more ) => h( 'input', Object.assign( { type: 'text', className: 'snn-input', value: o[ k ] || '', 'aria-label': label, onChange: set( k ), spellCheck: false }, more ) );
		const select = ( k, label, list ) => h( 'select', { className: 'snn-select', value: o[ k ] || '', 'aria-label': label, onChange: set( k ) }, list.map( ( x ) => h( 'option', { key: x[ 0 ], value: x[ 0 ] }, x[ 1 ] ) ) );
		const row = ( label, ...fields ) => h( 'div', { className: 'snn-opt-row' }, h( 'span', null, label ), h( 'div', null, ...fields ) );
		const none = [ '', '–' ];
		return h(
			'form',
			{
				className: 'snn-opt',
				onSubmit: ( e ) => {
					e.preventDefault();
					e.stopPropagation();
					onInsert( text );
				},
			},
			h( 'div', { className: 'snn-opt-head' },
				h( 'button', { type: 'button', onClick: onBack, 'aria-label': __( 'Back to the list', 'snn' ), autoFocus: true }, '←' ),
				h( 'strong', null, tag.label )
			),
			h( 'div', { className: 'snn-opt-body' },
				tag.hint && parts.length === 1 ? row( __( 'Value', 'snn' ), input( 'arg', __( 'Value', 'snn' ) ), h( 'small', null, tag.hint ) ) : null,
				row( __( 'If empty', 'snn' ), input( 'fallback', __( 'If empty', 'snn' ), { placeholder: __( 'Text or tag', 'snn' ) } ) ),
				row( __( 'Before, after', 'snn' ), input( 'before', __( 'Before', 'snn' ) ), input( 'after', __( 'After', 'snn' ) ) ),
				row( __( 'Shorten to', 'snn' ), input( 'length', __( 'Shorten to', 'snn' ), { inputMode: 'numeric' } ), select( 'unit', __( 'Unit', 'snn' ), [ [ '', __( 'words', 'snn' ) ], [ 'chars', __( 'characters', 'snn' ) ] ] ) ),
				row( __( 'Case', 'snn' ), select( 'case', __( 'Case', 'snn' ), [ none, [ 'upper', __( 'UPPER', 'snn' ) ], [ 'lower', __( 'lower', 'snn' ) ], [ 'capitalize', __( 'Every Word', 'snn' ) ] ] ) ),
				row( __( 'Replace', 'snn' ), input( 'replace', __( 'Replace', 'snn' ) ), input( 'with', __( 'Replace with', 'snn' ), { placeholder: __( 'with', 'snn' ) } ) ),
				row( __( 'Calculate', 'snn' ), select( 'math', __( 'Calculate', 'snn' ), [ none, [ 'plus', '+' ], [ 'minus', '−' ], [ 'times', '×' ], [ 'divided_by', '÷' ] ] ), input( 'by', __( 'By', 'snn' ), { inputMode: 'decimal' } ) ),
				row( __( 'Decimals', 'snn' ), input( 'decimals', __( 'Decimals', 'snn' ), { inputMode: 'numeric' } ) ),
				row( __( 'As a time', 'snn' ), select( 'time', __( 'As a time', 'snn' ), [ none, [ 'relative', __( '3 days ago', 'snn' ) ], [ 'until', __( 'time until then', 'snn' ) ], [ 'since', __( 'time since then', 'snn' ) ], [ 'days', __( 'number of days', 'snn' ) ] ] ) ),
				row( __( 'If it', 'snn' ), select( 'compare', __( 'If it', 'snn' ), [ none, [ 'filled', __( 'is filled', 'snn' ) ], [ 'is', __( 'is', 'snn' ) ], [ 'is_not', __( 'is not', 'snn' ) ], [ 'has', __( 'contains', 'snn' ) ], [ 'more', __( 'is more than', 'snn' ) ], [ 'less', __( 'is less than', 'snn' ) ] ] ), o.compare && o.compare !== 'filled' ? input( 'other', __( 'Compare with', 'snn' ) ) : null ),
				o.compare ? row( __( 'then, else', 'snn' ), input( 'then', __( 'Then', 'snn' ), { placeholder: __( 'then', 'snn' ) } ), input( 'else', __( 'Else', 'snn' ), { placeholder: __( 'else', 'snn' ) } ) ) : null,
				row( __( 'Link', 'snn' ), select( 'link', __( 'Link', 'snn' ), [ none, [ 'link', __( 'to its page', 'snn' ) ], [ 'newtab', __( 'to its page, new tab', 'snn' ) ], [ 'tel', __( 'phone number', 'snn' ) ], [ 'mailto', __( 'mail address', 'snn' ) ] ] ) ),
				tag.group === 'post' || tag.group === 'terms' || tag.group === 'custom' || tag.group.indexOf( 'fields_' ) === 0 ? row( __( 'From ID', 'snn' ), input( 'id', __( 'From ID', 'snn' ), { inputMode: 'numeric', placeholder: __( 'this one', 'snn' ) } ) ) : null
			),
			h( 'div', { className: 'snn-opt-foot' },
				h( 'code', null, text ),
				h( 'div', { className: 'snn-preview', 'aria-live': 'polite' }, shown.of !== text ? '…' : shown.notes.length ? shown.notes.join( ' ' ) : '→ ' + ( shown.text || __( 'empty here', 'snn' ) ) ),
				h( 'button', { type: 'submit', className: 'button button-primary' }, __( 'Insert', 'snn' ) )
			)
		);
	}

	window.snn = window.snn || {};
	window.snn.tagOptions = { TagOptions, write, quoted };
} )( window.wp );
