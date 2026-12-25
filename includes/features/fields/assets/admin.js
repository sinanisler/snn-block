/* SNN Settings → Custom Fields. The data comes from admin.php (window.snnFieldsData). */
( function () {
	'use strict';
	const { __, _n, sprintf } = wp.i18n;
	const D = window.snnFieldsData, root = document.getElementById( 'snn-cf' );
	const $ = ( s, r ) => ( r || root ).querySelector( s ), $$ = ( s ) => [ ...root.querySelectorAll( s ) ];
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const clone = ( x ) => JSON.parse( JSON.stringify( x ) );
	const slug = ( s ) => String( s ).toLowerCase().replace( /ä/g, 'ae' ).replace( /ö/g, 'oe' ).replace( /ü/g, 'ue' ).replace( /ß/g, 'ss' ).replace( /ı/g, 'i' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 64 );

	/* ---------- the types ---------- */
	const C = { text: __( 'Text', 'snn' ), choice: __( 'Choice', 'snn' ), date: __( 'Date and time', 'snn' ), media: __( 'Media', 'snn' ), link: __( 'Connections', 'snn' ), more: __( 'Structure', 'snn' ) };
	const TYPES = {
		text: [ __( 'Text', 'snn' ), __( 'One line', 'snn' ), C.text ], textarea: [ __( 'Long text', 'snn' ), __( 'Several lines', 'snn' ), C.text ], rich: [ __( 'Formatted text', 'snn' ), __( 'Bold, italic, links, lists', 'snn' ), C.text ],
		number: [ __( 'Number', 'snn' ), __( 'Price, seats, size', 'snn' ), C.text ], email: [ __( 'Email', 'snn' ), __( 'Checked address', 'snn' ), C.text ],
		choice: [ __( 'One choice', 'snn' ), __( 'List or buttons', 'snn' ), C.choice ], choices: [ __( 'Several choices', 'snn' ), __( 'Checkboxes', 'snn' ), C.choice ], toggle: [ __( 'On or off', 'snn' ), __( 'One checkbox', 'snn' ), C.choice ],
		date: [ __( 'Date', 'snn' ), __( 'Can be sorted and filtered', 'snn' ), C.date ], time: [ __( 'Time', 'snn' ), __( 'Hours and minutes', 'snn' ), C.date ], datetime: [ __( 'Date with time', 'snn' ), __( 'Both in one field', 'snn' ), C.date ],
		image: [ __( 'Image', 'snn' ), __( 'One picture', 'snn' ), C.media ], gallery: [ __( 'Gallery', 'snn' ), __( 'Several pictures', 'snn' ), C.media ], file: [ __( 'File', 'snn' ), __( 'PDF, audio, video', 'snn' ), C.media ],
		link: [ __( 'Link', 'snn' ), __( 'Address, text, new tab', 'snn' ), C.link ], related: [ __( 'Related posts', 'snn' ), __( 'Connects posts with posts', 'snn' ), C.link ], map: [ __( 'Place', 'snn' ), __( 'Address and map point', 'snn' ), C.link ],
		rows: [ __( 'Rows', 'snn' ), __( 'Repeats a set of fields', 'snn' ), C.more ], note: [ __( 'Heading and text', 'snn' ), __( 'Explains, stores nothing', 'snn' ), C.more ], color: [ __( 'Color', 'snn' ), __( 'May stay empty', 'snn' ), C.more ],
	};
	const NOT_IN_ROWS = [ 'rows', 'note', 'gallery', 'map' ], LOOPS = [ 'rows', 'gallery', 'related' ], LISTED = [ 'text', 'textarea', 'number', 'choice', 'date', 'email' ], TIMED = [ 'date', 'time', 'datetime' ];
	const firstFormat = ( t ) => Object.keys( D.formats[ t ] || {} )[ 0 ] || '';

	// A new post type changes the menu: the page loads again, and the message has to survive that.
	const NOTE = 'snn-cf-note';
	const S = { tab: 'groups', groups: clone( D.groups ), saved: clone( D.groups ), undo: D.undo, sel: 0, open: null, add: null, gset: false, note: null, errors: {}, search: '', back: null, imp: null, exp: null, content: false, busy: false };
	S.groups.length || ( S.sel = -1 );
	// The page of the post types links to one group.
	const asked = S.groups.findIndex( ( g ) => g.id === new URLSearchParams( window.location.search ).get( 'group' ) );
	if ( asked > -1 ) S.sel = asked;
	const dirty = () => JSON.stringify( S.groups ) !== JSON.stringify( S.saved );
	const G = () => S.groups[ S.sel ];
	const parts = ( p ) => String( p ).split( '.' );
	const listOf = ( p ) => ( parts( p ).length > 1 ? G().fields[ parts( p )[ 0 ] ].fields : G().fields );
	const last = ( p ) => +parts( p ).pop();
	const at = ( p ) => listOf( p )[ last( p ) ];
	const say = ( text, kind, undo ) => { S.note = { text, kind: kind || 'good', undo }; if ( S.again ) { try { sessionStorage.setItem( NOTE, JSON.stringify( S.note ) ); } catch ( x ) {} window.location.reload(); } };
	const icon = ( n ) => `<span class="dashicons dashicons-${ e( n ) }" aria-hidden="true"></span>`;
	const opt = ( v, l, cur ) => `<option value="${ e( v ) }"${ String( v ) === String( cur ) ? ' selected' : '' }>${ e( l ) }</option>`;
	const nFields = ( n ) => sprintf( /* translators: %d: number of fields */ _n( '%d field', '%d fields', n, 'snn' ), n );
	const place = ( g ) => [ ...g.places.types.map( ( t ) => D.types[ t ] || t ), ...g.places.taxes.map( ( t ) => D.taxes[ t ] || t ), g.places.users ? __( 'Users', 'snn' ) : '', g.places.options ? __( 'Options page', 'snn' ) : '' ].filter( Boolean ).join( ', ' );
	const newPlaces = () => ( { types: [], taxes: [], users: false, options: false } );

	/* ---------- one field ---------- */
	function tagOf( g, f ) {
		if ( f.type === 'note' ) return '';
		if ( LOOPS.includes( f.type ) ) return 'loop';
		return '{' + ( g.places.types.length ? 'cf_' : g.places.options ? 'option:' : g.places.taxes.length ? 'term_meta:' : 'author_meta:' ) + f.name + '}';
	}
	const field = ( label, inner, cls, after ) => `<div class="f ${ cls || '' }"><label><span>${ label }</span>${ inner }</label>${ after || '' }</div>`;
	const text = ( key, p, val, more ) => `<input type="text" data-set="${ key }" data-p="${ p }" value="${ e( val ) }" ${ more || '' }>`;
	const small = ( t, c ) => `<small class="${ c || '' }">${ t }</small>`;
	function typeOptions( cur, inRow ) {
		const by = {};
		Object.entries( TYPES ).forEach( ( [ k, t ] ) => { if ( ! inRow || ! NOT_IN_ROWS.includes( k ) ) ( by[ t[ 2 ] ] = by[ t[ 2 ] ] || [] ).push( opt( k, t[ 0 ], cur ) ); } );
		return Object.entries( by ).map( ( [ g, o ] ) => `<optgroup label="${ e( g ) }">${ o.join( '' ) }</optgroup>` ).join( '' );
	}
	const choicesOf = ( f ) => String( f.choices || '' ).split( '\n' ).map( ( l ) => l.trim() ).filter( Boolean ).map( ( l ) => { const i = l.indexOf( ' : ' ); return i > 0 ? [ l.slice( 0, i ).trim(), l.slice( i + 3 ).trim() ] : [ l, l ]; } );
	function settingsOf( f, p ) {
		const inRow = p.includes( '.' ), sib = listOf( p ).filter( ( x ) => x !== f && x.name && ! [ 'note', 'rows' ].includes( x.type ) ), si = f.showIf, err = S.errors[ S.sel + '.' + p ];
		if ( f.type === 'note' ) return `<div class="set">${ field( __( 'Heading', 'snn' ), text( 'label', p, f.label ), 'wide' ) }${ field( __( 'Text', 'snn' ), `<textarea rows="3" data-set="help" data-p="${ p }">${ e( f.help ) }</textarea>`, 'wide' ) }</div>`;
		let own = '';
		if ( f.type === 'choice' || f.type === 'choices' ) own += field( __( 'Choices, one per line', 'snn' ), `<textarea rows="4" data-set="choices" data-p="${ p }">${ e( f.choices ) }</textarea>`, 'wide', small( __( '"Ticket" is enough. Write "paid : Ticket" to store another value than you show.', 'snn' ) ) );
		if ( f.type === 'choice' ) own += field( __( 'Look', 'snn' ), `<select data-set="look" data-p="${ p }">${ opt( '', __( 'Drop-down list', 'snn' ), f.look || '' ) }${ opt( 'buttons', __( 'Radio buttons', 'snn' ), f.look ) }</select>` );
		if ( TIMED.includes( f.type ) ) {
			const list = D.formats[ f.type ], mine = f.format && ! list[ f.format ];
			own += field( __( 'Show as', 'snn' ), `<select data-format data-p="${ p }">${ Object.entries( list ).map( ( [ k, l ] ) => opt( k, l, f.format ) ).join( '' ) }${ opt( '', __( 'As in the WordPress settings', 'snn' ), f.format || '' ) }${ opt( '*', __( 'Own format', 'snn' ), mine || f.own ? '*' : '' ) }</select>${ mine || f.own ? text( 'format', p, f.format, 'aria-label="' + e( __( 'Own format', 'snn' ) ) + '" placeholder="d.m.Y" spellcheck="false"' ) : '' }`, '', small( __( 'Only how it looks. It is always stored so that it can be sorted.', 'snn' ) ) );
		}
		if ( f.type === 'number' ) own += field( __( 'Unit', 'snn' ), text( 'unit', p, f.unit, 'placeholder="€, m², kg"' ) );
		if ( f.type === 'related' ) own += field( __( 'Which posts', 'snn' ), `<select data-set="target" data-p="${ p }">${ Object.entries( D.types ).filter( ( [ k ] ) => k !== 'attachment' ).map( ( [ k, l ] ) => opt( k, l, f.target ) ).join( '' ) }${ D.types[ f.target ] ? '' : opt( f.target, f.target, f.target ) }</select>` );
		if ( f.type === 'rows' ) own += field( __( 'Text of the button', 'snn' ), text( 'button', p, f.button, `placeholder="${ e( __( 'Add row', 'snn' ) ) }"` ) );
		const cond = si ? `<select data-if="op" data-p="${ p }" aria-label="${ e( __( 'Rule', 'snn' ) ) }">${ [ [ 'is', __( 'is', 'snn' ) ], [ 'not', __( 'is not', 'snn' ) ], [ 'filled', __( 'is filled in', 'snn' ) ], [ 'empty', __( 'is empty', 'snn' ) ] ].map( ( x ) => opt( x[ 0 ], x[ 1 ], si.op ) ).join( '' ) }</select>${ [ 'is', 'not' ].includes( si.op ) ? ifValue( f, p, sib ) : '' }` : '';
		return `<div class="set">
			${ field( __( 'Label', 'snn' ), text( 'label', p, f.label ) ) }
			${ field( __( 'Name in tags', 'snn' ), text( 'name', p, f.name, 'spellcheck="false" autocapitalize="off"' ), '', err ? small( e( err ), 'bad' ) : f.was && f.was !== f.name ? small( __( 'Content that is saved already moves along to the new name.', 'snn' ), 'warn' ) : '' ) }
			${ field( __( 'Type', 'snn' ), `<select data-set="type" data-p="${ p }">${ typeOptions( f.type, inRow ) }</select>`, '', f.wasType && f.wasType !== f.type ? small( __( 'Content that does not fit the new type is not shown any more.', 'snn' ), 'warn' ) : '' ) }
			${ field( __( 'Help text', 'snn' ), text( 'help', p, f.help ) ) }
			${ own }
			${ field( __( 'Width', 'snn' ), `<select data-set="width" data-p="${ p }">${ [ [ 100, __( 'Full', 'snn' ) ], [ 75, __( 'Three quarters', 'snn' ) ], [ 50, __( 'Half', 'snn' ) ], [ 33, __( 'One third', 'snn' ) ], [ 25, __( 'One quarter', 'snn' ) ] ].map( ( x ) => opt( x[ 0 ], x[ 1 ], f.width ) ).join( '' ) }${ [ 100, 75, 50, 33, 25 ].includes( +f.width ) ? '' : opt( f.width, f.width + ' %', f.width ) }</select>` ) }
			<div class="f chk"><label><input type="checkbox" data-set="required" data-p="${ p }" ${ f.required ? 'checked' : '' }> ${ __( 'Required to publish. Drafts can always be saved.', 'snn' ) }</label>
			${ ! inRow && LISTED.includes( f.type ) && G().places.types.length ? `<label><input type="checkbox" data-set="list" data-p="${ p }" ${ f.list ? 'checked' : '' }> ${ __( 'Column in the list of posts, with Quick Edit', 'snn' ) }</label>` : '' }</div>
			${ inRow ? '' : `<div class="f wide"><span>${ __( 'Show only if', 'snn' ) }</span><div class="line"><select data-if="field" data-p="${ p }" aria-label="${ e( __( 'Field', 'snn' ) ) }">${ opt( '', __( 'Always shown', 'snn' ), si ? '-' : '' ) }${ sib.map( ( x ) => opt( x.name, x.label, si && si.field ) ).join( '' ) }</select>${ cond }</div></div>` }
		</div>`;
	}
	function ifValue( f, p, sib ) {
		const t = sib.find( ( x ) => x.name === f.showIf.field ), c = t && [ 'choice', 'choices' ].includes( t.type ) ? choicesOf( t ) : t && t.type === 'toggle' ? [ [ '1', __( 'On', 'snn' ) ], [ '0', __( 'Off', 'snn' ) ] ] : null, a = `data-if="value" data-p="${ p }" aria-label="${ e( __( 'Value', 'snn' ) ) }"`;
		return c ? `<select ${ a }>${ c.map( ( x ) => opt( x[ 0 ], x[ 1 ], f.showIf.value ) ).join( '' ) }</select>` : `<input type="text" ${ a } value="${ e( f.showIf.value ) }">`;
	}
	function lines( list, base ) {
		return list.map( ( f, i ) => {
			const p = base + i, open = S.open === p, on = f.showIf && listOf( p ).find( ( x ) => x.name === f.showIf.field );
			const info = [ TYPES[ f.type ][ 0 ], f.required ? __( 'required', 'snn' ) : '', f.showIf ? sprintf( /* translators: %s: label of a field */ __( 'depends on %s', 'snn' ), on ? on.label : f.showIf.field ) : '' ].filter( Boolean ).join( ' · ' );
			const tag = base ? `{row:${ f.name }}` : tagOf( G(), f ), err = S.errors[ S.sel + '.' + p ], name = f.label || __( 'No label yet', 'snn' );
			return `<div class="fl${ open ? ' open' : '' }${ base ? ' sub' : '' }" data-line="${ p }">
				<div class="ln" draggable="true" data-drag="${ p }">
					<button type="button" class="grip" data-key="${ p }" aria-label="${ e( sprintf( /* translators: %s: label of a field */ __( 'Move %s with the arrow keys', 'snn' ), name ) ) }" title="${ e( __( 'Drag, or use the arrow keys', 'snn' ) ) }">⠿</button>
					<button type="button" class="nm" data-act="open" data-p="${ p }" aria-expanded="${ open }"><b>${ e( name ) }</b><small>${ e( info ) }</small></button>
					<span class="tg">${ tag === 'loop' ? `<span class="muted">${ __( 'for the Query loop', 'snn' ) }</span>` : tag ? `<button type="button" class="code" data-act="copytag" data-tag="${ e( tag ) }" title="${ e( __( 'Copy the tag', 'snn' ) ) }">${ e( tag ) }</button>` : '' }</span>
					<span class="ac"><button type="button" class="link" data-act="up" data-p="${ p }" aria-label="${ e( sprintf( /* translators: %s: label of a field */ __( 'Move %s up', 'snn' ), name ) ) }" ${ i ? '' : 'disabled' }>↑</button><button type="button" class="link" data-act="dup" data-p="${ p }">${ __( 'Duplicate', 'snn' ) }</button><button type="button" class="link red" data-act="del" data-p="${ p }">${ __( 'Delete', 'snn' ) }</button></span>
				</div>
				${ err && ! open ? `<p class="bad lnbad">${ e( err ) }</p>` : '' }${ open ? settingsOf( f, p ) : '' }
				${ f.type === 'rows' ? `<div class="subs"><small>${ __( 'Fields in one row', 'snn' ) }</small>${ lines( f.fields || [], p + '.' ) }${ adder( p ) }</div>` : '' }
			</div>`;
		} ).join( '' );
	}
	function adder( where ) {
		if ( S.add !== where ) return `<button type="button" class="button" data-act="add" data-w="${ where }">${ where === 'top' ? __( 'Add field', 'snn' ) : __( 'Add field to the row', 'snn' ) }</button>`;
		const cats = {};
		Object.entries( TYPES ).forEach( ( [ k, t ] ) => { if ( where === 'top' || ! NOT_IN_ROWS.includes( k ) ) ( cats[ t[ 2 ] ] = cats[ t[ 2 ] ] || [] ).push( [ k, t ] ); } );
		return `<div class="types" role="group" aria-label="${ e( __( 'Choose a type', 'snn' ) ) }"><div class="th"><b>${ __( 'What do you want to store?', 'snn' ) }</b><button type="button" class="link" data-act="add" data-w="">${ __( 'Cancel', 'snn' ) }</button></div>${ Object.entries( cats ).map( ( [ c, l ] ) => `<div class="tc"><small>${ e( c ) }</small>${ l.map( ( [ k, t ] ) => `<button type="button" data-act="newfield" data-w="${ where }" data-t="${ k }"><b>${ e( t[ 0 ] ) }</b><span>${ e( t[ 1 ] ) }</span></button>` ).join( '' ) }</div>` ).join( '' ) }</div>`;
	}

	/* ---------- the groups ---------- */
	const chip = ( kind, k, l, on ) => `<label class="chip"><input type="checkbox" data-place="${ kind }" value="${ e( k ) }" ${ on ? 'checked' : '' }> ${ e( l ) }</label>`;
	const chips = ( kind, all, on ) => [ ...Object.entries( all ), ...on.filter( ( k ) => ! all[ k ] ).map( ( k ) => [ k, k ] ) ].map( ( [ k, l ] ) => chip( kind, k, l, on.includes( k ) ) ).join( '' );
	const saveBar = () => ( dirty() ? `<button type="button" class="button button-primary" data-act="save" ${ S.busy ? 'disabled' : '' }>${ __( 'Save changes', 'snn' ) }</button><button type="button" class="link" data-act="discard">${ __( 'Discard', 'snn' ) }</button><span class="muted">${ __( 'Not saved yet', 'snn' ) }</span>` : `<button type="button" class="button button-primary" disabled>${ __( 'Save changes', 'snn' ) }</button><span class="muted">${ __( 'Everything is saved', 'snn' ) }</span>` );
	function groupSettings( g ) {
		return `<div class="gh" id="snn-cf-gset"><div class="gtop"><button type="button" class="bigicon" data-act="icons" aria-label="${ e( __( 'Change icon', 'snn' ) ) }" title="${ e( __( 'Change icon', 'snn' ) ) }">${ icon( g.icon ) }</button>${ field( __( 'Group name', 'snn' ), `<input type="text" data-g="title" value="${ e( g.title ) }">`, '', S.errors[ S.sel ] ? small( e( S.errors[ S.sel ] ), 'bad' ) : '' ) }</div>
			${ g.places.types.length ? field( __( 'Place in the editor', 'snn' ), `<select data-g="position">${ opt( 'below', __( 'Below the content', 'snn' ), g.position ) }${ opt( 'side', __( 'In the sidebar', 'snn' ), g.position ) }</select>` ) : '<div></div>' }
			<fieldset class="f wide"><legend>${ __( 'Show on', 'snn' ) }</legend><div class="chips">${ chips( 'types', D.types, g.places.types ) }</div><div class="chips">${ chips( 'taxes', D.taxes, g.places.taxes ) }</div><div class="chips">${ chip( 'users', '1', __( 'Users', 'snn' ), g.places.users ) }${ chip( 'options', '1', __( 'Own options page', 'snn' ), g.places.options ) }</div>${ g.places.options ? small( __( 'The options page is an entry of its own in the admin menu, with this name and icon. Editors fill it in; only admins change the fields.', 'snn' ) ) : '' }</fieldset>
			<div class="wide gacts"><button type="button" class="link" data-act="dupgroup">${ __( 'Duplicate group', 'snn' ) }</button><button type="button" class="link" data-act="exportone">${ __( 'Export group', 'snn' ) }</button><button type="button" class="link red" data-act="delgroup">${ __( 'Delete group', 'snn' ) }</button></div></div>`;
	}
	function groupsTab() {
		const g = G(), q = S.search.toLowerCase();
		if ( ! S.groups.length ) return `<section class="box start"><h2>${ __( 'Store more than a title and a text', 'snn' ) }</h2><p>${ __( 'An event has a date and a place, a person a job and a photo. Make a group of fields, and they appear in the editor and in your blocks.', 'snn' ) }</p><p><button type="button" class="button button-primary" data-act="newgroup">${ __( 'Make the first group', 'snn' ) }</button> <button type="button" class="link" data-act="tab" data-t="transfer">${ __( 'Import a file', 'snn' ) }</button></p></section>${ dirty() ? `<div class="save on">${ saveBar() }</div>` : '' }`;
		const hits = S.groups.map( ( x, i ) => [ x, i ] ).filter( ( [ x ] ) => ! q || x.title.toLowerCase().includes( q ) || x.fields.some( ( f ) => ( f.label + ' ' + f.name ).toLowerCase().includes( q ) ) );
		return `<div class="cols"><aside class="box"><div class="srch"><input type="search" placeholder="${ e( __( 'Search groups and fields', 'snn' ) ) }" aria-label="${ e( __( 'Search groups and fields', 'snn' ) ) }" value="${ e( S.search ) }" data-search></div>
			<nav aria-label="${ e( __( 'Field groups', 'snn' ) ) }">${ hits.map( ( [ x, i ] ) => `<button type="button" class="grp${ i === S.sel ? ' on' : '' }" data-act="sel" data-i="${ i }" ${ i === S.sel ? 'aria-current="true"' : '' }>${ icon( x.icon ) }<span><b>${ e( x.title || __( 'No name yet', 'snn' ) ) }</b><small>${ nFields( x.fields.length ) } · ${ e( place( x ) || __( 'nowhere yet', 'snn' ) ) }</small></span></button>` ).join( '' ) || `<p class="pad muted">${ __( 'Nothing found.', 'snn' ) }</p>` }</nav>
			<div class="pad"><button type="button" class="button" data-act="newgroup">${ __( 'Add group', 'snn' ) }</button></div></aside>
		${ g ? `<section class="box main" aria-labelledby="snn-cf-title"><div class="gbar">${ icon( g.icon ) }<div><h2 id="snn-cf-title">${ e( g.title || __( 'No name yet', 'snn' ) ) }</h2>${ place( g ) ? `<small>${ e( sprintf( /* translators: %s: names of post types, categories and so on */ __( 'Shown on %s', 'snn' ), place( g ) ) ) }</small>` : small( __( 'Not shown anywhere yet. Choose a place in the group settings.', 'snn' ), 'warn' ) }</div><button type="button" class="button" data-act="gset" aria-expanded="${ S.gset }" aria-controls="snn-cf-gset">${ icon( S.gset ? 'arrow-up-alt2' : 'admin-generic' ) } ${ __( 'Group settings', 'snn' ) }</button></div>
			${ S.gset ? groupSettings( g ) : '' }
			<div class="fields">${ g.fields.length ? lines( g.fields, '' ) : `<p class="pad muted">${ __( 'No fields yet. Add the first one.', 'snn' ) }</p>` }</div>
			<div class="pad">${ adder( 'top' ) }</div></section>` : '' }</div>
		<div class="save${ dirty() ? ' on' : '' }" id="snn-cf-save">${ saveBar() }</div>`;
	}

	/* ---------- icons ---------- */
	function iconWindow() {
		const d = document.createElement( 'dialog' );
		d.className = 'snn-cf-icons';
		d.setAttribute( 'aria-label', __( 'Choose an icon', 'snn' ) );
		const grid = ( q ) => { const hits = D.icons.filter( ( n ) => n.includes( q.trim().toLowerCase().replace( /\s+/g, '-' ) ) ); return hits.map( ( n ) => `<button type="button" data-icon="${ n }" title="${ n }" aria-label="${ n }" aria-pressed="${ G().icon === n }">${ icon( n ) }</button>` ).join( '' ) || `<p class="muted">${ __( 'Nothing found. The names are English, for example "calendar" or "cart".', 'snn' ) }</p>`; };
		d.innerHTML = `<div class="ih"><input type="search" placeholder="${ e( __( 'Search icons', 'snn' ) ) }" aria-label="${ e( __( 'Search icons', 'snn' ) ) }"><button type="button" class="button" data-close>${ __( 'Close', 'snn' ) }</button></div><div class="ig">${ grid( '' ) }</div>`;
		root.append( d );
		d.addEventListener( 'input', ( ev ) => { d.querySelector( '.ig' ).innerHTML = grid( ev.target.value ); } );
		d.addEventListener( 'click', ( ev ) => { const b = ev.target.closest( '[data-icon]' ); if ( b ) G().icon = b.dataset.icon; if ( b || ev.target === d || ev.target.closest( '[data-close]' ) ) d.close(); } );
		d.addEventListener( 'close', () => { d.remove(); draw( '[data-act=icons]' ); } );
		d.showModal();
		const on = d.querySelector( '[aria-pressed=true]' ); if ( on ) on.scrollIntoView( { block: 'center' } );
		d.querySelector( 'input' ).focus();
	}

	/* ---------- import and export ---------- */
	const F = ( label, type, more ) => Object.assign( { label, name: slug( label ), type, help: '', width: 100 }, more || {} );
	const ACF = { text: 'text', textarea: 'textarea', number: 'number', range: 'number', email: 'email', url: 'link', link: 'link', page_link: 'link', wysiwyg: 'rich', image: 'image', gallery: 'gallery', file: 'file', select: 'choice', radio: 'choice', button_group: 'choice', checkbox: 'choices', true_false: 'toggle', date_picker: 'date', time_picker: 'time', date_time_picker: 'datetime', color_picker: 'color', post_object: 'related', relationship: 'related', google_map: 'map', repeater: 'rows', message: 'note' };
	const OLD_FORMATS = { 'YYYY-MM-DD': 'Y-m-d', 'DD.MM.YYYY': 'd.m.Y', 'DD-MM-YYYY': 'd-m-Y', 'MM.DD.YYYY': 'm.d.Y' };
	const left = ( label, type ) => sprintf( /* translators: 1: label of a field, 2: its type in the other plugin */ __( '"%1$s" (%2$s) has no matching type here and is left out.', 'snn' ), label, String( type ).replace( /_/g, ' ' ) );
	function fromBrx( list, warn ) {
		const by = {};
		list.forEach( ( o ) => {
			if ( ! o || ! o.name || ! o.type ) return;
			const title = o.group_name || __( 'Custom Fields', 'snn' ), pl = { types: o.post_type || [], taxes: o.taxonomies || [], users: !! +o.author, options: !! +o.options_page }, key = title + JSON.stringify( pl );
			const n = Object.values( by ).filter( ( x ) => x.title === title ).length, g = by[ key ] = by[ key ] || { id: slug( title ) + ( n ? '_' + ( n + 1 ) : '' ), title, icon: 'admin-settings', position: 'below', places: pl, fields: [] };
			const label = o.label || o.name, more = { name: o.name, help: o.description || '', required: !! +o.required, width: +o.column_width || 100, list: !! +o.quick_edit };
			if ( o.choices ) more.choices = o.choices.split( '\n' ).map( ( l ) => l.replace( /\s*:\s*/, ' : ' ).trim() ).join( '\n' );
			if ( o.type === 'radio' ) more.look = 'buttons';
			if ( o.type === 'date' ) { more.was_format = o.date_format || 'YYYY-MM-DD'; more.format = OLD_FORMATS[ more.was_format ] || ''; }
			let t = D.oldTypes[ o.type ];
			if ( o.type === 'double_text' || o.type === 'double_textarea' ) { const k = o.type === 'double_text' ? 'text' : 'textarea'; t = 'rows'; more.fields = [ F( __( 'First', 'snn' ), k, { name: 'first', width: 50 } ), F( __( 'Second', 'snn' ), k, { name: 'second', width: 50 } ) ]; warn.push( sprintf( /* translators: %s: label of a field */ __( '"%s" had two parts without names. They are called "First" and "Second" now; you can rename them.', 'snn' ), label ) ); } else if ( +o.repeater && o.type === 'media' ) t = 'gallery'; else if ( +o.repeater && t ) { more.fields = [ F( label, t, { name: 'value' } ) ]; t = 'rows'; }
			if ( ! t ) { warn.push( left( label, o.type ) ); return; }
			g.fields.push( F( label, t, more ) );
		} );
		return Object.values( by );
	}
	function fromAcf( list, warn ) {
		const conv = ( fs, inRow ) => {
			const names = {};
			fs.forEach( ( x ) => { names[ x.key ] = x.name; } );
			return fs.map( ( x ) => {
				if ( [ 'tab', 'accordion' ].includes( x.type ) ) return inRow ? null : F( x.label, 'note', { name: '' } );
				const t = x.type === 'select' && x.multiple ? 'choices' : ACF[ x.type ];
				if ( ! t || ( inRow && NOT_IN_ROWS.includes( t ) ) ) { warn.push( x.type === 'flexible_content' ? sprintf( /* translators: %s: label of a field */ __( '"%s" (flexible content) is left out. Blocks and components do this job here.', 'snn' ), x.label ) : left( x.label, x.type ) ); return null; }
				const more = { name: x.name || slug( x.label ), help: x.instructions || ( t === 'note' && x.message ) || '', required: !! x.required, width: +( x.wrapper && x.wrapper.width ) || 100 };
				if ( x.append || x.prepend ) more.unit = x.append || x.prepend;
				if ( x.choices ) more.choices = Object.entries( x.choices ).map( ( [ a, b ] ) => ( a === String( b ) ? b : a + ' : ' + b ) ).join( '\n' );
				if ( x.type === 'radio' || x.type === 'button_group' ) more.look = 'buttons';
				if ( TIMED.includes( t ) ) more.format = x.return_format || x.display_format || '';
				if ( t === 'related' ) more.target = [].concat( x.post_type || [] )[ 0 ] || 'post';
				if ( t === 'rows' ) { more.fields = conv( x.sub_fields || [], true ); more.button = x.button_label || ''; }
				const c = Array.isArray( x.conditional_logic ) && x.conditional_logic[ 0 ] && x.conditional_logic[ 0 ][ 0 ];
				if ( c && names[ c.field ] && ! inRow ) { more.showIf = { field: names[ c.field ], op: { '==': 'is', '!=': 'not', '!=empty': 'filled', '==empty': 'empty', '==contains': 'is' }[ c.operator ] || 'is', value: String( c.value || '' ) }; if ( x.conditional_logic.length > 1 || x.conditional_logic[ 0 ].length > 1 ) warn.push( sprintf( /* translators: %s: label of a field */ __( '"%s" had several conditions. Only the first one is kept.', 'snn' ), x.label ) ); }
				return F( x.label, t, more );
			} ).filter( Boolean );
		};
		return list.filter( ( g ) => g && Array.isArray( g.fields ) ).map( ( g ) => {
			const pl = newPlaces();
			( g.location || [] ).flat().forEach( ( r ) => { if ( r.operator === '==' && r.param === 'post_type' ) pl.types.push( r.value ); else if ( r.operator === '==' && r.param === 'taxonomy' ) pl.taxes.push( r.value ); else if ( r.param === 'options_page' ) pl.options = true; else if ( /^user/.test( r.param ) ) pl.users = true; else warn.push( sprintf( /* translators: 1: name of a group, 2: name of a rule in the other plugin */ __( '"%1$s" had the rule "%2$s". It does not exist here, so please check where the group is shown.', 'snn' ), g.title, String( r.param ).replace( /_/g, ' ' ) ) ); } );
			return { id: slug( g.title ), title: g.title, icon: 'admin-settings', position: g.position === 'side' ? 'side' : 'below', places: pl, fields: conv( g.fields ) };
		} );
	}
	function readFile( raw ) {
		let d; const warn = [];
		try { d = JSON.parse( raw.replace( /^\ufeff/, '' ) ); } catch ( x ) { return { error: __( 'This file cannot be read. It is not a JSON file, or it is cut off. Nothing was changed.', 'snn' ) }; }
		let kind = '', groups = null, more = {};
		if ( d && d.snn_fields === 1 && Array.isArray( d.groups ) ) { kind = 'SNN Block'; groups = d.groups.filter( ( g ) => g && g.title && Array.isArray( g.fields ) && g.places ); more = { post_types: d.post_types || [], taxonomies: d.taxonomies || [], options: d.options || {} }; } else {
			if ( d && d.snn_brx_settings === 1 && d.options ) { more = { post_types: d.options.snn_custom_post_types || [], taxonomies: d.options.snn_taxonomies || [] }; d = d.options.snn_custom_fields || []; }
			if ( Array.isArray( d ) && d[ 0 ] && d[ 0 ].group_name !== undefined ) { kind = 'SNN-BRX'; groups = fromBrx( d, warn ); } else { const l = Array.isArray( d ) ? d : [ d ]; if ( l.some( ( g ) => g && g.location && g.fields ) ) { kind = 'Advanced Custom Fields'; groups = fromAcf( l, warn ); } }
		}
		if ( ! groups || ! groups.length ) return { error: __( 'There are no custom fields in this file. Files of SNN Block, SNN-BRX and Advanced Custom Fields can be read. Nothing was changed.', 'snn' ) };
		const ok = ( f ) => TYPES[ f.type ] && ( ! f.fields || f.fields.every( ok ) );
		groups.forEach( ( g ) => { g.fields = g.fields.filter( ( f ) => ok( f ) || ( warn.push( left( f.label, f.type ) ), false ) ); g.places = Object.assign( newPlaces(), g.places ); g.icon = g.icon || 'admin-settings'; } );
		more = { post_types: [], taxonomies: [], options: {}, ...more };
		const mk = ( l, have ) => l.filter( ( t ) => t && t.slug && ! have[ t.slug ] ), newT = mk( more.post_types, D.types ), newX = mk( more.taxonomies, D.taxes ), used = ( key ) => [ ...new Set( groups.flatMap( ( g ) => g.places[ key ] ) ) ];
		more.post_types = newT.filter( ( t ) => used( 'types' ).includes( t.slug ) || groups.some( ( g ) => g.fields.some( ( f ) => f.target === t.slug ) ) ); more.taxonomies = newX.filter( ( t ) => used( 'taxes' ).includes( t.slug ) );
		[ ...used( 'types' ).filter( ( t ) => ! D.types[ t ] && ! more.post_types.some( ( x ) => x.slug === t ) ), ...used( 'taxes' ).filter( ( t ) => ! D.taxes[ t ] && ! more.taxonomies.some( ( x ) => x.slug === t ) ) ].forEach( ( t ) => warn.push( sprintf( /* translators: %s: name of a post type or taxonomy */ __( '"%s" does not exist on this website yet. The fields appear there as soon as you make it.', 'snn' ), t ) ) );
		return { kind, groups, warn, more, pick: groups.map( ( g ) => ( S.saved.some( ( x ) => x.id === g.id ) ? 'merge' : 'new' ) ), makes: [ ...more.post_types, ...more.taxonomies ].map( ( t ) => t.name || t.slug ) };
	}
	function preview( im ) {
		return `<section class="box pad" id="snn-cf-preview"><h2>${ __( 'Check before importing', 'snn' ) }</h2><p>${ e( sprintf( /* translators: %s: name of a program */ __( 'File from %s. Nothing is saved yet.', 'snn' ), im.kind ) ) }</p>
			${ im.makes.length ? `<div class="msg"><p>${ e( sprintf( /* translators: %s: names of post types and taxonomies */ __( 'Also made on this website: %s', 'snn' ), im.makes.join( ', ' ) ) ) }</p></div>` : '' }
			${ im.more.options && Object.keys( im.more.options ).length ? `<label class="chkl"><input type="checkbox" data-takeoptions ${ im.take ? 'checked' : '' }> ${ __( 'Also take over the content of options pages. It replaces what is there now.', 'snn' ) }</label>` : '' }
			${ im.warn.length ? `<div class="msg wa"><p><b>${ __( 'Please note', 'snn' ) }</b></p><ul>${ im.warn.map( ( w ) => `<li>${ e( w ) }</li>` ).join( '' ) }</ul></div>` : '' }
			${ im.groups.map( ( g, i ) => { const old = S.saved.find( ( x ) => x.id === g.id ), has = old ? old.fields.map( ( f ) => f.name ) : [], add = g.fields.filter( ( f ) => f.name && ! has.includes( f.name ) ), gone = old ? old.fields.filter( ( f ) => f.name && ! g.fields.some( ( x ) => x.name === f.name ) ) : [], pick = im.pick[ i ]; return `<div class="ig2"><div><b>${ e( g.title ) }</b> <small>${ nFields( g.fields.length ) } · ${ e( place( g ) || __( 'nowhere yet', 'snn' ) ) }</small><p class="muted">${ g.fields.map( ( f ) => e( f.label ) + ' (' + e( TYPES[ f.type ][ 0 ] ) + ')' ).join( ', ' ) }</p>${ pick === 'merge' ? `<p>${ add.length ? e( sprintf( /* translators: %s: labels of fields */ __( 'New: %s. Your own fields stay.', 'snn' ), add.map( ( f ) => f.label ).join( ', ' ) ) ) : __( 'All fields are here already.', 'snn' ) }</p>` : '' }${ pick === 'replace' && gone.length ? `<p class="warn">${ e( sprintf( /* translators: %s: labels of fields */ __( 'Disappears from the editor: %s. The content stays in the database.', 'snn' ), gone.map( ( f ) => f.label ).join( ', ' ) ) ) }</p>` : '' }</div>${ field( old ? __( 'This group exists already', 'snn' ) : __( 'New group', 'snn' ), `<select data-pick="${ i }">${ old ? opt( 'merge', __( 'Add what is missing', 'snn' ), pick ) + opt( 'replace', __( 'Replace the group', 'snn' ), pick ) + opt( 'both', __( 'Keep both', 'snn' ), pick ) : opt( 'new', __( 'Import', 'snn' ), pick ) }${ opt( 'skip', __( 'Leave out', 'snn' ), pick ) }</select>` ) }</div>`; } ).join( '' ) }
			<p class="line"><button type="button" class="button button-primary" data-act="doimport" ${ S.busy || im.pick.every( ( x ) => x === 'skip' ) ? 'disabled' : '' }>${ __( 'Import', 'snn' ) }</button><button type="button" class="link" data-act="cancelimport">${ __( 'Cancel', 'snn' ) }</button></p></section>`;
	}
	function transferTab() {
		const im = S.imp, exp = S.exp || ( S.exp = S.saved.map( ( g ) => g.id ) );
		return `<div class="two"><section class="box pad"><h2>${ __( 'Export', 'snn' ) }</h2><p>${ __( 'Field groups as one file, for another website or as a backup. Post types and taxonomies made in SNN Settings come along when the fields need them.', 'snn' ) }</p>
			${ S.saved.length ? `<fieldset class="ck"><legend>${ __( 'Which groups', 'snn' ) }</legend>${ S.saved.map( ( g ) => `<label><input type="checkbox" data-exp="${ e( g.id ) }" ${ exp.includes( g.id ) ? 'checked' : '' }> ${ e( g.title ) } <small>${ nFields( g.fields.length ) }</small></label>` ).join( '' ) }</fieldset>
			${ S.saved.some( ( g ) => g.places.options ) ? `<label class="chkl"><input type="checkbox" data-content ${ S.content ? 'checked' : '' }> ${ __( 'Also the content of options pages. Usually off, because it belongs to one website.', 'snn' ) }</label>` : '' }
			${ dirty() ? `<p class="warn">${ __( 'You have changes that are not saved. The file holds the saved state.', 'snn' ) }</p>` : '' }
			<button type="button" class="button button-primary" data-act="download" ${ exp.length && ! S.busy ? '' : 'disabled' }>${ __( 'Download file', 'snn' ) }</button>` : `<p class="muted">${ __( 'There are no groups yet.', 'snn' ) }</p>` }</section>
		<section class="box pad"><h2>${ __( 'Import', 'snn' ) }</h2><p>${ __( 'Files of SNN Block, SNN-BRX and Advanced Custom Fields. You see everything before it is saved.', 'snn' ) }</p>
			${ dirty() ? `<p class="warn">${ __( 'Please save or discard your changes first.', 'snn' ) }</p>` : `<label class="drop"><input type="file" accept=".json,application/json" data-file><b>${ __( 'Choose a file', 'snn' ) }</b><span>${ __( 'or drop it here', 'snn' ) }</span></label>` }
			${ S.undo && ! dirty() ? `<p><button type="button" class="button" data-act="undoimport">${ __( 'Undo the last import', 'snn' ) }</button> ${ small( __( 'Brings back the groups from before it. Later changes to groups are lost.', 'snn' ) ) }</p>` : '' }</section></div>
		${ im ? ( im.error ? `<div class="msg err" role="alert"><p>${ e( im.error ) }</p></div>` : preview( im ) ) : '' }`;
	}
	function startImport( raw ) { S.imp = readFile( raw ); S.note = null; draw(); const p = $( '#snn-cf-preview, .msg.err' ); if ( p ) p.scrollIntoView( { block: 'nearest' } ); }

	/* ---------- drawing ---------- */
	const app = document.createElement( 'div' );
	root.append( app );
	function draw( focus ) {
		const y = window.scrollY, n = S.note;
		app.innerHTML = `<div class="tabs" role="tablist"><button type="button" role="tab" data-act="tab" data-t="groups" aria-selected="${ S.tab === 'groups' }">${ __( 'Field groups', 'snn' ) } (${ S.groups.length })</button><button type="button" role="tab" data-act="tab" data-t="transfer" aria-selected="${ S.tab === 'transfer' }">${ __( 'Import / Export', 'snn' ) }</button></div>
			${ n ? `<div class="msg ${ n.kind === 'bad' ? 'err' : 'ok' }" role="status"><p>${ e( n.text ) }</p>${ n.undo ? `<button type="button" class="link" data-act="undo">${ __( 'Undo', 'snn' ) }</button>` : '' }<button type="button" class="link" data-act="close">${ __( 'Close', 'snn' ) }</button></div>` : '' }
			${ S.tab === 'groups' ? groupsTab() : transferTab() }`;
		window.scrollTo( 0, y );
		if ( focus ) { const t = $( focus ); if ( t ) t.focus(); }
	}
	const refresh = () => { const b = $( '#snn-cf-save' ); if ( b ) { b.innerHTML = saveBar(); b.classList.toggle( 'on', dirty() ); } };
	const keep = () => { S.back = { groups: clone( S.groups ), sel: S.sel }; };
	function move( from, to ) { const l = listOf( from ), a = last( from ), b = last( to ); if ( b < 0 || b >= l.length || a === b ) return false; const [ x ] = l.splice( a, 1 ); l.splice( b, 0, x ); S.open = null; S.errors = {}; return true; }
	function send( data ) {
		S.busy = true; S.note = null; draw();
		return wp.apiFetch( { path: '/snn/v1/fields', method: 'POST', data } ).finally( () => { S.busy = false; } );
	}
	function take( r ) { S.saved = clone( r.groups ); S.groups = clone( r.groups ); S.undo = r.undo; S.errors = {}; S.exp = null; if ( S.sel >= S.groups.length || S.sel < 0 ) S.sel = S.groups.length ? 0 : -1; if ( r.reload ) { S.saved = S.groups; S.again = true; } }
	const failed = ( x ) => { say( x.message || __( 'That did not work. Please try again.', 'snn' ), 'bad' ); const bad = x.data && x.data.problems; if ( bad ) { S.errors = bad; const k = Object.keys( bad )[ 0 ]; const p = k.split( '.' ); S.tab = 'groups'; S.sel = +p.shift(); S.search = ''; if ( p.length ) S.open = p.join( '.' ); else S.gset = true; } draw(); const m = $( '.bad' ); if ( m ) m.scrollIntoView( { block: 'center' } ); };

	const ACT = {
		tab( b ) { S.tab = b.dataset.t; S.note = null; S.imp = null; S.exp = null; draw( `[data-t=${ S.tab }]` ); },
		sel( b ) { S.sel = +b.dataset.i; S.open = null; S.add = null; S.gset = false; draw( `.grp[data-i="${ b.dataset.i }"]` ); },
		gset() { S.gset = ! S.gset; draw( '[data-act=gset]' ); }, icons: iconWindow,
		open( b ) { S.open = S.open === b.dataset.p ? null : b.dataset.p; draw( `[data-act=open][data-p="${ b.dataset.p }"]` ); },
		add( b ) { S.add = b.dataset.w || null; draw( S.add ? '.types .tc button' : null ); },
		newfield( b ) { const w = b.dataset.w, t = b.dataset.t, l = w === 'top' ? G().fields : G().fields[ w ].fields, f = F( '', t, { auto: true } ); setup( f ); l.push( f ); S.open = ( w === 'top' ? '' : w + '.' ) + ( l.length - 1 ); S.add = null; draw( `[data-set=label][data-p="${ S.open }"]` ); },
		dup( b ) { const p = b.dataset.p, l = listOf( p ), i = last( p ), f = clone( l[ i ] ); f.label = sprintf( /* translators: %s: label of a field */ __( '%s copy', 'snn' ), f.label ); if ( f.type !== 'note' ) { f.name += '_copy'; while ( l.some( ( x ) => x.name === f.name ) ) f.name += '_2'; } delete f.was; l.splice( i + 1, 0, f ); S.open = p.replace( /\d+$/, i + 1 ); draw( `[data-set=label][data-p="${ S.open }"]` ); },
		up( b ) { const p = b.dataset.p, to = p.replace( /\d+$/, last( p ) - 1 ); if ( move( p, to ) ) draw( `[data-act=up][data-p="${ to }"]` ); },
		del( b ) { keep(); const f = at( b.dataset.p ); listOf( b.dataset.p ).splice( last( b.dataset.p ), 1 ); S.open = null; S.errors = {}; say( sprintf( /* translators: %s: label of a field */ __( '"%s" is removed. Its content stays in the database.', 'snn' ), f.label ), 'good', true ); draw(); },
		undo() { S.groups = S.back.groups; S.sel = S.back.sel; S.note = null; draw(); }, close() { S.note = null; draw(); },
		copytag( b ) { const t = b.dataset.tag, done = () => { b.textContent = __( 'Copied', 'snn' ); setTimeout( () => { b.textContent = t; }, 1200 ); }; if ( navigator.clipboard ) navigator.clipboard.writeText( t ).then( done, () => {} ); },
		newgroup() { S.groups.push( { id: '', title: '', icon: 'admin-settings', position: 'below', places: newPlaces(), fields: [] } ); S.sel = S.groups.length - 1; S.open = null; S.search = ''; S.gset = true; S.tab = 'groups'; draw( '[data-g=title]' ); },
		dupgroup() { const g = clone( G() ); g.id = ''; g.title = sprintf( /* translators: %s: name of a group */ __( '%s copy', 'snn' ), g.title ); g.places = newPlaces(); g.fields.forEach( ( f ) => { delete f.was; } ); S.groups.splice( S.sel + 1, 0, g ); S.sel++; S.gset = true; draw( '[data-g=title]' ); },
		delgroup() { keep(); const g = G(); S.groups.splice( S.sel, 1 ); S.sel = S.groups.length ? Math.max( 0, S.sel - 1 ) : -1; S.open = null; S.gset = false; say( sprintf( /* translators: %s: name of a group */ __( 'The group "%s" is removed. Its content stays in the database.', 'snn' ), g.title ), 'good', true ); draw(); },
		save() { const title = G() && G().title; send( { do: 'save', groups: JSON.stringify( S.groups ) } ).then( ( r ) => { take( r ); const i = S.groups.findIndex( ( g ) => g.title === title ); if ( i > -1 ) S.sel = i; S.gset = false; say( __( 'Saved.', 'snn' ) ); draw( '.gbar .button' ); }, failed ); },
		discard() { S.groups = clone( S.saved ); S.sel = S.groups.length ? Math.min( Math.max( S.sel, 0 ), S.groups.length - 1 ) : -1; S.open = null; S.gset = false; S.errors = {}; S.note = null; draw(); },
		exportone() { S.tab = 'transfer'; S.exp = S.saved.some( ( g ) => g.id === G().id ) ? [ G().id ] : []; draw(); },
		download() { send( { do: 'export', ids: S.exp, content: S.content } ).then( ( r ) => { const a = document.createElement( 'a' ); a.href = URL.createObjectURL( new Blob( [ JSON.stringify( r, null, 2 ) ], { type: 'application/json' } ) ); a.download = `snn-fields-${ D.host }-${ D.today }.json`; a.click(); setTimeout( () => URL.revokeObjectURL( a.href ), 5000 ); S.busy = false; draw(); }, failed ); },
		cancelimport() { S.imp = null; draw(); },
		doimport() {
			const out = clone( S.saved ), im = S.imp; let n = 0;
			im.groups.forEach( ( g, i ) => { const k = im.pick[ i ]; if ( k === 'skip' ) return; n++; g = clone( g ); const j = out.findIndex( ( x ) => x.id === g.id ); if ( k === 'replace' ) out[ j ] = g; else if ( k === 'merge' ) g.fields.forEach( ( f ) => { if ( f.name && ! out[ j ].fields.some( ( x ) => x.name === f.name ) ) out[ j ].fields.push( f ); } ); else { if ( j > -1 ) { g.id = ''; g.title += ' 2'; const ren = ( x ) => x && x + '_2'; g.fields.forEach( ( f ) => { f.name = ren( f.name ); if ( f.showIf ) f.showIf.field = ren( f.showIf.field ); } ); } out.push( g ); } } );
			if ( ! im.take ) delete im.more.options;
			send( { do: 'import', groups: JSON.stringify( out ), more: JSON.stringify( im.more ) } ).then( ( r ) => { S.imp = null; S.tab = 'groups'; S.sel = r.groups.length - 1; S.open = null; take( r ); say( sprintf( /* translators: %d: number of groups */ _n( '%d group imported. "Undo the last import" is under Import / Export.', '%d groups imported. "Undo the last import" is under Import / Export.', n, 'snn' ), n ) ); draw(); window.scrollTo( 0, 0 ); }, ( x ) => { const bad = x.data && x.data.problems; S.imp = im; say( ( x.message || '' ) + ' ' + ( bad ? __( 'Nothing was imported. "Keep both" or "Leave out" helps when names are taken.', 'snn' ) : '' ), 'bad' ); draw(); window.scrollTo( 0, 0 ); } );
		},
		undoimport() { send( { do: 'undo' } ).then( ( r ) => { take( r ); say( __( 'The field groups from before the import are back.', 'snn' ) ); draw(); }, failed ); },
	};
	/** What a type needs, when it is chosen. */
	function setup( f ) {
		if ( f.type === 'rows' && ! f.fields ) f.fields = [];
		if ( f.type === 'related' && ! f.target ) f.target = Object.keys( D.types ).find( ( k ) => k !== 'attachment' );
		if ( TIMED.includes( f.type ) ) f.format = firstFormat( f.type ); else { delete f.format; }
		delete f.own; delete f.was_format;
	}
	root.addEventListener( 'click', ( ev ) => { const b = ev.target.closest( '[data-act]' ); if ( b && ! b.disabled ) ACT[ b.dataset.act ]( b ); } );
	root.addEventListener( 'input', ( ev ) => {
		const t = ev.target, d = t.dataset;
		if ( d.set && t.tagName !== 'SELECT' && t.type !== 'checkbox' ) {
			const f = at( d.p );
			if ( d.set === 'name' ) { if ( ! f.auto && ! f.was ) f.was = f.name; f.manual = true; }
			f[ d.set ] = t.value;
			if ( d.set === 'label' ) { if ( f.auto && ! f.manual ) { f.name = slug( t.value ); const n = $( `[data-set=name][data-p="${ d.p }"]` ); if ( n ) n.value = f.name; } const b = $( `[data-act=open][data-p="${ d.p }"] b` ); if ( b ) b.textContent = t.value || __( 'No label yet', 'snn' ); }
			const c = $( `[data-line="${ d.p }"] > .ln .code` ); if ( c ) c.textContent = c.dataset.tag = d.p.includes( '.' ) ? `{row:${ f.name }}` : tagOf( G(), f );
			refresh();
		} else if ( d.g === 'title' ) { G().title = t.value; [ $( '#snn-cf-title' ), $( '.grp.on b' ) ].forEach( ( x ) => { if ( x ) x.textContent = t.value || __( 'No name yet', 'snn' ); } ); refresh(); } else if ( 'search' in d ) { S.search = t.value; const p = t.selectionStart; draw(); const n = $( '[data-search]' ); n.focus(); n.setSelectionRange( p, p ); } else if ( d.if === 'value' && t.tagName === 'INPUT' ) { at( d.p ).showIf.value = t.value; refresh(); }
	} );
	root.addEventListener( 'change', ( ev ) => {
		const t = ev.target, d = t.dataset;
		if ( d.set && ( t.tagName === 'SELECT' || t.type === 'checkbox' ) ) {
			const f = at( d.p );
			if ( d.set === 'type' ) { if ( ! f.auto && ! f.wasType ) f.wasType = f.type; f.type = t.value; setup( f ); } else if ( t.type === 'checkbox' ) { if ( t.checked ) f[ d.set ] = true; else delete f[ d.set ]; } else if ( d.set === 'width' ) f.width = +t.value; else if ( t.value ) f[ d.set ] = t.value; else delete f[ d.set ];
			draw( `[data-set="${ d.set }"][data-p="${ d.p }"]` );
		} else if ( 'format' in d ) { const f = at( d.p ); f.own = t.value === '*'; if ( ! f.own ) f.format = t.value; draw( f.own ? `[data-set=format][data-p="${ d.p }"]` : `[data-format][data-p="${ d.p }"]` ); } else if ( d.if ) {
			const f = at( d.p );
			if ( d.if === 'field' ) { if ( ! t.value ) delete f.showIf; else { const s = listOf( d.p ).find( ( x ) => x.name === t.value ), c = choicesOf( s ); f.showIf = { field: t.value, op: 'is', value: s.type === 'toggle' ? '1' : c[ 0 ] ? c[ 0 ][ 0 ] : '' }; } } else f.showIf[ d.if ] = t.value;
			draw( `[data-if="${ d.if }"][data-p="${ d.p }"]` );
		} else if ( d.g === 'position' ) { G().position = t.value; refresh(); } else if ( d.place ) { const p = G().places; if ( d.place === 'users' || d.place === 'options' ) p[ d.place ] = t.checked; else p[ d.place ] = t.checked ? [ ...p[ d.place ], t.value ] : p[ d.place ].filter( ( x ) => x !== t.value ); draw( `[data-place="${ d.place }"][value="${ t.value }"]` ); } else if ( d.exp !== undefined ) { S.exp = t.checked ? [ ...S.exp, d.exp ] : S.exp.filter( ( x ) => x !== d.exp ); draw( `[data-exp="${ d.exp }"]` ); } else if ( 'content' in d ) S.content = t.checked; else if ( 'takeoptions' in d ) S.imp.take = t.checked; else if ( d.pick !== undefined ) { S.imp.pick[ d.pick ] = t.value; draw( `[data-pick="${ d.pick }"]` ); } else if ( 'file' in d && t.files[ 0 ] ) t.files[ 0 ].text().then( startImport );
	} );
	root.addEventListener( 'keydown', ( ev ) => { const g = ev.target.closest( '[data-key]' ); if ( g && ( ev.key === 'ArrowUp' || ev.key === 'ArrowDown' ) ) { ev.preventDefault(); const p = g.dataset.key, n = last( p ) + ( ev.key === 'ArrowUp' ? -1 : 1 ), to = p.replace( /\d+$/, n ); if ( n >= 0 && move( p, to ) ) draw( `[data-key="${ to }"]` ); } } );
	let drag = null;
	const over = ( ev ) => { const l = drag !== null && ev.target.closest( '[data-drag]' ); return l && drag.replace( /\d+$/, '' ) === l.dataset.drag.replace( /\d+$/, '' ) ? l : null; };
	const clear = () => $$( '.over' ).forEach( ( x ) => x.classList.remove( 'over' ) );
	root.addEventListener( 'dragstart', ( ev ) => { const l = ev.target.closest( '[data-drag]' ); if ( l ) { drag = l.dataset.drag; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData( 'text/plain', drag ); } } );
	root.addEventListener( 'dragover', ( ev ) => { if ( drag === null && ev.target.closest( '.drop' ) ) { ev.preventDefault(); return; } const l = over( ev ); clear(); if ( l ) { ev.preventDefault(); l.classList.add( 'over' ); } } );
	root.addEventListener( 'drop', ( ev ) => { if ( drag === null && ev.target.closest( '.drop' ) ) { ev.preventDefault(); const f = ev.dataTransfer.files[ 0 ]; if ( f ) f.text().then( startImport ); return; } const l = over( ev ); if ( l ) { ev.preventDefault(); const from = drag; drag = null; move( from, l.dataset.drag ); draw( `[data-key="${ l.dataset.drag }"]` ); } } );
	root.addEventListener( 'dragend', () => { drag = null; clear(); } );
	window.addEventListener( 'beforeunload', ( ev ) => { if ( dirty() ) ev.preventDefault(); } );
	try { S.note = JSON.parse( sessionStorage.getItem( NOTE ) ); sessionStorage.removeItem( NOTE ); } catch ( x ) {}
	draw();
} )();
