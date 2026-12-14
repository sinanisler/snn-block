/**
 * SNN block editor: the Class Manager, the Classes page of the Global Styles window (global-styles.js), after the Classes
 * page of Bricks' Style Manager: a search (names to include and to exclude), sort and filter; the categories on the left
 * (All, Uncategorized, each category with its count, a field for a new one); the class list in the middle (select one or
 * several with the box, Shift for a range); the edit column on the right for the selection: rename, lock, duplicate,
 * delete, category, the class's custom CSS (%root% is the class), its CSS as printed, and the pages that use it. With
 * several selected the column acts on all of them (lock, category, export, delete). Import and export are JSON.
 * Delete moves a class to the Trash view (restore, delete forever, empty); the Log view lists the changes the server
 * recorded on save (SNN_Global_Classes::log_changes()), newest first.
 *
 * It works on the same store as the block panel (snn.globalClasses, the site entity), so the window's Save saves the
 * classes too (save()), and its Cancel puts back what the window found when it opened (snapshot() and revert()).
 *
 * snn.classManager: mount, snapshot, dirty, revert, save.
 */
( function ( wp ) {
	if ( ! wp || ! wp.data ) {
		return;
	}
	const { __, _n, sprintf } = wp.i18n;
	const G = () => snn.globalClasses;

	/** What the window found when it opened (JSON), for Cancel. */
	let opened = null;
	/** The manager's own state, kept while the window is open. */
	const ui = { view: 'classes', cat: 'all', q: '', qx: '', sort: 'order', filter: 'all', sel: [], anchor: '', usage: null, error: '' };

	function el( tag, attrs, children ) {
		const node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( ( key ) => {
			const v = attrs[ key ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( key === 'on' ) {
				Object.keys( v ).forEach( ( type ) => node.addEventListener( type, v[ type ] ) );
			} else if ( key === 'text' ) {
				node.textContent = v;
			} else if ( key === 'value' ) {
				node.value = v;
			} else if ( key === 'checked' || key === 'disabled' || key === 'selected' ) {
				node[ key ] = true;
			} else {
				node.setAttribute( key, v === true ? '' : v );
			}
		} );
		( children || [] ).forEach( ( c ) => {
			if ( c ) {
				node.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return node;
	}

	function store() {
		return G().current();
	}

	/* ------------------------------------------------------------------
	 * Window hooks
	 * ---------------------------------------------------------------- */

	function snapshot() {
		opened = JSON.stringify( store() );
		ui.sel = [];
		ui.usage = null;
		ui.error = '';
	}

	function dirty() {
		return opened !== null && JSON.stringify( store() ) !== opened;
	}

	/** Puts back the classes as the window found them (Cancel). */
	function revert() {
		if ( dirty() ) {
			wp.data.dispatch( 'core' ).editEntityRecord( 'root', 'site', undefined, { snn_global_classes: JSON.parse( opened ) } );
		}
		opened = null;
	}

	/** Saves the classes now (the window's Save), and takes the saved state as the new start. */
	function save() {
		if ( ! dirty() ) {
			return Promise.resolve();
		}
		return wp.data.dispatch( 'core' ).saveEditedEntityRecord( 'root', 'site' ).then( () => {
			opened = JSON.stringify( store() );
		} );
	}

	/* ------------------------------------------------------------------
	 * Usage: the saved pages (REST), and the blocks of the page open in the editor (not saved yet)
	 * ---------------------------------------------------------------- */

	function loadUsage( redraw ) {
		if ( ui.usage ) {
			return;
		}
		ui.usage = {};
		wp.apiFetch( { path: '/snn/v1/global-classes/usage' } )
			.then( ( res ) => {
				ui.usage = res || {};
				redraw();
			} )
			.catch( () => {} );
	}

	/** The number of blocks on the open page that carry each class. */
	function pageCounts() {
		const out = {};
		const be = wp.data.select( 'core/block-editor' );
		( be && be.getClientIdsWithDescendants ? be.getClientIdsWithDescendants() : [] ).forEach( ( cid ) => {
			const ids = ( be.getBlockAttributes( cid ) || {} ).globalClasses;
			( Array.isArray( ids ) ? ids : [] ).forEach( ( id ) => {
				out[ id ] = ( out[ id ] || 0 ) + 1;
			} );
		} );
		return out;
	}

	/** True when a class is used: on a saved page, or on the open page. */
	function used( id, counts ) {
		return !! ( counts[ id ] || ( ui.usage && ui.usage[ id ] && ui.usage[ id ].length ) );
	}

	/* ------------------------------------------------------------------
	 * The list as the controls show it
	 * ---------------------------------------------------------------- */

	function shown( s, counts ) {
		const inc = ui.q.trim().toLowerCase().replace( /^\./, '' );
		const exc = ui.qx.trim().toLowerCase().replace( /^\./, '' );
		let list = s.classes.filter( ( c ) => {
			if ( ui.cat === 'none' && c.category ) {
				return false;
			}
			if ( ui.cat !== 'all' && ui.cat !== 'none' && c.category !== ui.cat ) {
				return false;
			}
			const n = c.name.toLowerCase();
			if ( inc && n.indexOf( inc ) === -1 ) {
				return false;
			}
			if ( exc && n.indexOf( exc ) !== -1 ) {
				return false;
			}
			if ( ui.filter === 'used' && ! used( c.id, counts ) ) {
				return false;
			}
			if ( ui.filter === 'unused' && used( c.id, counts ) ) {
				return false;
			}
			if ( ui.filter === 'locked' && ! c.locked ) {
				return false;
			}
			if ( ui.filter === 'empty' && Object.keys( c.style || {} ).length ) {
				return false;
			}
			return true;
		} );
		if ( ui.sort === 'az' || ui.sort === 'za' ) {
			list = list.slice().sort( ( x, y ) => x.name.localeCompare( y.name ) * ( ui.sort === 'za' ? -1 : 1 ) );
		}
		return list;
	}

	/* ------------------------------------------------------------------
	 * Import and export
	 * ---------------------------------------------------------------- */

	function exportClasses( ids ) {
		const s = store();
		const list = ids && ids.length ? s.classes.filter( ( c ) => ids.indexOf( c.id ) !== -1 ) : s.classes;
		const cats = s.categories.filter( ( cat ) => list.some( ( c ) => c.category === cat.id ) );
		const blob = new Blob( [ JSON.stringify( { snnGlobalClasses: 1, classes: list, categories: cats }, null, 2 ) ], { type: 'application/json' } );
		const a = el( 'a', { href: URL.createObjectURL( blob ), download: 'snn-global-classes.json' } );
		document.body.appendChild( a );
		a.click();
		setTimeout( () => {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 0 );
	}

	/**
	 * Adds the classes of an export file. A class whose name exists is skipped (the site's class is kept); a category whose
	 * name exists is joined. Returns a message.
	 */
	function importText( text ) {
		let data;
		try {
			data = JSON.parse( text );
		} catch ( e ) {
			return __( 'This file is not JSON.', 'snn' );
		}
		if ( ! data || ! Array.isArray( data.classes ) ) {
			return __( 'This file has no global classes.', 'snn' );
		}
		const s = store();
		const catMap = {};
		const cats = s.categories.slice();
		( Array.isArray( data.categories ) ? data.categories : [] ).forEach( ( cat ) => {
			if ( ! cat || ! cat.id || ! cat.name ) {
				return;
			}
			const same = cats.find( ( x ) => x.name.toLowerCase() === String( cat.name ).toLowerCase() );
			if ( same ) {
				catMap[ cat.id ] = same.id;
			} else {
				const id = 'c' + Math.random().toString( 36 ).slice( 2, 8 );
				cats.push( { id, name: String( cat.name ).slice( 0, 60 ) } );
				catMap[ cat.id ] = id;
			}
		} );
		const names = {};
		const ids = {};
		s.classes.forEach( ( c ) => {
			names[ c.name.toLowerCase() ] = true;
			ids[ c.id ] = true;
		} );
		// An id in the trash stays taken: a restore brings it back.
		s.trash.forEach( ( t ) => {
			ids[ t.class && t.class.id ] = true;
		} );
		let added = 0;
		let skipped = 0;
		const add = [];
		data.classes.forEach( ( c ) => {
			const name = c && String( c.name || '' ).replace( /^\./, '' );
			if ( ! name || names[ name.toLowerCase() ] || ! snn.styleProps.CLASS_NAME_OK.test( name ) ) {
				skipped++;
				return;
			}
			let id = c.id && ! ids[ c.id ] ? c.id : '';
			while ( ! id || ids[ id ] ) {
				id = 'i' + Math.random().toString( 36 ).slice( 2, 7 );
			}
			ids[ id ] = true;
			names[ name.toLowerCase() ] = true;
			add.push( { id, name, category: catMap[ c.category ] || '', locked: !! c.locked, style: c.style && typeof c.style === 'object' ? c.style : {} } );
			added++;
		} );
		wp.data.dispatch( 'core' ).editEntityRecord( 'root', 'site', undefined, { snn_global_classes: { ...s, classes: s.classes.concat( add ), categories: cats } } );
		return sprintf( /* translators: 1: added, 2: skipped */ __( '%1$d added, %2$d skipped (the name exists or is not valid).', 'snn' ), added, skipped );
	}

	/* ------------------------------------------------------------------
	 * The page
	 * ---------------------------------------------------------------- */

	function mount() {
		const root = el( 'div', { class: 'snn-cm' } );
		let unsub = null;
		let queued = false;
		const redraw = () => {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( () => {
				queued = false;
				if ( ! root.isConnected ) {
					if ( unsub ) {
						unsub();
					}
					return;
				}
				draw();
			} );
		};
		// The store can change from elsewhere (undo, the block panel): the page follows it.
		let last = JSON.stringify( store() );
		unsub = wp.data.subscribe( () => {
			const now = JSON.stringify( store() );
			if ( now !== last ) {
				last = now;
				redraw();
			}
		} );
		loadUsage( redraw );

		// The toolbar is made once, so its fields keep their focus while the list redraws.
		const search = el( 'input', { type: 'search', class: 'snn-cm-search', placeholder: __( 'Name (include)', 'snn' ), 'aria-label': __( 'Show names that contain', 'snn' ), value: ui.q, on: { input: ( e ) => {
			ui.q = e.target.value;
			redraw();
		} } } );
		const exclude = el( 'input', { type: 'search', class: 'snn-cm-search', placeholder: __( 'Name (exclude)', 'snn' ), 'aria-label': __( 'Hide names that contain', 'snn' ), value: ui.qx, on: { input: ( e ) => {
			ui.qx = e.target.value;
			redraw();
		} } } );
		const option = ( v, label, cur ) => el( 'option', { value: v, selected: v === cur }, [ label ] );
		const sort = el( 'select', { class: 'snn-cm-select', 'aria-label': __( 'Sort', 'snn' ), on: { change: ( e ) => {
			ui.sort = e.target.value;
			redraw();
		} } }, [ option( 'order', __( 'Sort: load order', 'snn' ), ui.sort ), option( 'az', __( 'Sort: A → Z', 'snn' ), ui.sort ), option( 'za', __( 'Sort: Z → A', 'snn' ), ui.sort ) ] );
		const filter = el( 'select', { class: 'snn-cm-select', 'aria-label': __( 'Filter', 'snn' ), on: { change: ( e ) => {
			ui.filter = e.target.value;
			redraw();
		} } }, [
			option( 'all', __( 'Filter: all', 'snn' ), ui.filter ),
			option( 'used', __( 'Used', 'snn' ), ui.filter ),
			option( 'unused', __( 'Not used', 'snn' ), ui.filter ),
			option( 'locked', __( 'Locked', 'snn' ), ui.filter ),
			option( 'empty', __( 'No styles', 'snn' ), ui.filter ),
		] );
		const file = el( 'input', { type: 'file', accept: '.json,application/json', hidden: true, on: { change: ( e ) => {
			const f = e.target.files && e.target.files[ 0 ];
			if ( ! f ) {
				return;
			}
			f.text().then( ( text ) => {
				ui.error = importText( text );
				e.target.value = '';
				redraw();
			} );
		} } } );
		const views = el( 'div', { class: 'snn-cm-views', role: 'group', 'aria-label': __( 'View', 'snn' ) } );
		const tools = el( 'div', { class: 'snn-cm-tools' }, [
			views,
			search,
			exclude,
			sort,
			filter,
			el( 'button', { type: 'button', class: 'snn-cm-btn', title: __( 'Import classes from a JSON file', 'snn' ), on: { click: () => file.click() } }, [ __( 'Import', 'snn' ) ] ),
			el( 'button', { type: 'button', class: 'snn-cm-btn', title: __( 'Export all classes as JSON', 'snn' ), on: { click: () => exportClasses( [] ) } }, [ __( 'Export all', 'snn' ) ] ),
			file,
		] );
		const body = el( 'div', { class: 'snn-cm-body' } );
		root.appendChild( tools );
		root.appendChild( body );

		function draw() {
			const s = store();
			const counts = pageCounts();
			const byId = {};
			s.classes.forEach( ( c ) => {
				byId[ c.id ] = c;
			} );
			ui.sel = ui.sel.filter( ( id ) => byId[ id ] );
			const list = shown( s, counts );
			views.innerHTML = '';
			[ [ 'classes', __( 'Classes', 'snn' ), s.classes.length ], [ 'trash', __( 'Trash', 'snn' ), s.trash.length ], [ 'log', __( 'Log', 'snn' ), 0 ] ].forEach( ( [ v, label, n ] ) => {
				views.appendChild( el( 'button', { type: 'button', class: 'snn-cm-view' + ( ui.view === v ? ' is-on' : '' ), 'aria-pressed': ui.view === v ? 'true' : 'false', on: { click: () => {
					ui.view = v;
					redraw();
				} } }, [ label, n ? el( 'span', { class: 'snn-cm-count', text: String( n ) } ) : null ] ) );
			} );
			tools.classList.toggle( 'is-other-view', ui.view !== 'classes' );
			body.innerHTML = '';
			body.classList.toggle( 'is-single', ui.view !== 'classes' );
			if ( ui.view === 'trash' ) {
				body.appendChild( trashColumn( s ) );
				return;
			}
			if ( ui.view === 'log' ) {
				body.appendChild( logColumn( s ) );
				return;
			}
			body.appendChild( categoriesColumn( s ) );
			body.appendChild( classesColumn( s, list, counts ) );
			body.appendChild( editColumn( s, byId, counts ) );
		}

		/* Trash ----------------------------------------------------------- */
		function when( t ) {
			return t ? new Date( t * 1000 ).toLocaleString() : '';
		}

		function trashColumn( s ) {
			const items = s.trash.slice().reverse();
			const row = ( t ) => {
				const c = t.class || {};
				const pages = ui.usage && ui.usage[ c.id ] ? ui.usage[ c.id ].length : 0;
				return el( 'li', { class: 'snn-cm-row snn-cm-trash-row' }, [
					el( 'code', { class: 'snn-cm-name', text: '.' + c.name } ),
					el( 'span', { class: 'snn-cm-meta', text: [ when( t.deleted ), pages ? sprintf( /* translators: %d: count */ _n( 'still on %d saved page', 'still on %d saved pages', pages, 'snn' ), pages ) : '' ].filter( Boolean ).join( ' · ' ) } ),
					el( 'button', { type: 'button', class: 'snn-cm-btn', on: { click: () => G().restore( c.id ) } }, [ __( 'Restore', 'snn' ) ] ),
					el( 'button', { type: 'button', class: 'snn-cm-btn is-danger', on: { click: () => {
						if ( window.confirm( sprintf( /* translators: %s: class name */ __( 'Delete .%s for good? This cannot be undone after saving.', 'snn' ), c.name ) ) ) {
							G().deleteForever( c.id );
						}
					} } }, [ __( 'Delete forever', 'snn' ) ] ),
				] );
			};
			return el( 'section', { class: 'snn-cm-col snn-cm-trash' }, [
				el( 'div', { class: 'snn-cm-headrow' }, [
					el( 'h3', { class: 'snn-cm-head', text: __( 'Trash', 'snn' ) } ),
					items.length ? el( 'button', { type: 'button', class: 'snn-cm-btn is-danger', on: { click: () => {
						if ( window.confirm( sprintf( /* translators: %d: count */ _n( 'Delete %d class for good? This cannot be undone after saving.', 'Delete %d classes for good? This cannot be undone after saving.', items.length, 'snn' ), items.length ) ) ) {
							G().emptyTrash();
						}
					} } }, [ __( 'Empty trash', 'snn' ) ] ) : null,
				] ),
				el( 'p', { class: 'snn-cm-hint', text: __( 'Blocks keep a deleted class. It prints nothing while it is here, and comes back on every page when restored.', 'snn' ) } ),
				items.length ? el( 'ul', { class: 'snn-cm-list snn-cm-rows' }, items.map( row ) ) : el( 'p', { class: 'snn-cm-empty', text: __( 'The trash is empty.', 'snn' ) } ),
			] );
		}

		/* Log ------------------------------------------------------------- */
		function logColumn( s ) {
			const labels = {
				created: __( 'Created', 'snn' ),
				renamed: __( 'Renamed', 'snn' ),
				styles: __( 'Styles changed', 'snn' ),
				locked: __( 'Locked', 'snn' ),
				unlocked: __( 'Unlocked', 'snn' ),
				category: __( 'Category', 'snn' ),
				trashed: __( 'Moved to trash', 'snn' ),
				restored: __( 'Restored', 'snn' ),
				deleted: __( 'Deleted forever', 'snn' ),
			};
			const items = s.log.slice().reverse();
			return el( 'section', { class: 'snn-cm-col snn-cm-log' }, [
				el( 'h3', { class: 'snn-cm-head', text: __( 'Log', 'snn' ) } ),
				el( 'p', { class: 'snn-cm-hint', text: __( 'Written when the classes are saved. Changes not saved yet are not listed.', 'snn' ) } ),
				items.length
					? el( 'ul', { class: 'snn-cm-list snn-cm-rows' }, items.map( ( e ) =>
						el( 'li', { class: 'snn-cm-row snn-cm-log-row is-' + e.action }, [
							el( 'span', { class: 'snn-cm-log-act', text: labels[ e.action ] || e.action } ),
							el( 'code', { class: 'snn-cm-name', text: '.' + e.name } ),
							e.detail ? el( 'span', { class: 'snn-cm-log-detail', text: e.detail } ) : null,
							el( 'span', { class: 'snn-cm-meta', text: [ e.by, when( e.t ) ].filter( Boolean ).join( ' · ' ) } ),
						] )
					) )
					: el( 'p', { class: 'snn-cm-empty', text: __( 'No changes recorded yet.', 'snn' ) } ),
			] );
		}

		/* Categories ------------------------------------------------------ */
		function categoriesColumn( s ) {
			const count = ( fn ) => s.classes.filter( fn ).length;
			const item = ( id, name, n, removable ) =>
				el( 'li', { class: 'snn-cm-cat' + ( ui.cat === id ? ' is-on' : '' ) }, [
					el( 'button', { type: 'button', class: 'snn-cm-cat__pick', 'aria-pressed': ui.cat === id ? 'true' : 'false', on: { click: () => {
						ui.cat = id;
						redraw();
					} } }, [ el( 'span', { text: name } ), el( 'span', { class: 'snn-cm-count', text: String( n ) } ) ] ),
					removable
						? el( 'button', { type: 'button', class: 'snn-cm-x', 'aria-label': sprintf( /* translators: %s: category */ __( 'Delete the category %s (its classes stay)', 'snn' ), name ), title: __( 'Delete category (its classes stay)', 'snn' ), on: { click: () => {
							G().removeCategory( id );
							if ( ui.cat === id ) {
								ui.cat = 'all';
							}
						} } }, [ '×' ] )
						: null,
				] );
			const input = el( 'input', { type: 'text', class: 'snn-cm-new', placeholder: __( 'New category name …', 'snn' ), 'aria-label': __( 'New category name', 'snn' ), on: { keydown: ( e ) => {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					const id = G().addCategory( e.target.value );
					if ( id ) {
						ui.cat = id;
					}
				}
			} } } );
			return el( 'section', { class: 'snn-cm-col snn-cm-cats' }, [
				el( 'h3', { class: 'snn-cm-head', text: __( 'Categories', 'snn' ) } ),
				el( 'ul', { class: 'snn-cm-list' }, [
					item( 'all', __( 'All', 'snn' ), s.classes.length, false ),
					item( 'none', __( 'Uncategorized', 'snn' ), count( ( c ) => ! c.category ), false ),
				].concat( s.categories.map( ( cat ) => item( cat.id, cat.name, count( ( c ) => c.category === cat.id ), true ) ) ) ),
				input,
			] );
		}

		/* Classes --------------------------------------------------------- */
		function classesColumn( s, list, counts ) {
			const allOn = list.length && list.every( ( c ) => ui.sel.indexOf( c.id ) !== -1 );
			const pick = ( c, e ) => {
				if ( e.shiftKey && ui.anchor ) {
					const a = list.findIndex( ( x ) => x.id === ui.anchor );
					const b = list.findIndex( ( x ) => x.id === c.id );
					if ( a !== -1 && b !== -1 ) {
						const range = list.slice( Math.min( a, b ), Math.max( a, b ) + 1 ).map( ( x ) => x.id );
						ui.sel = Array.from( new Set( ui.sel.concat( range ) ) );
						redraw();
						return;
					}
				}
				ui.anchor = c.id;
				ui.sel = e.ctrlKey || e.metaKey || e.target.type === 'checkbox'
					? ( ui.sel.indexOf( c.id ) !== -1 ? ui.sel.filter( ( x ) => x !== c.id ) : ui.sel.concat( [ c.id ] ) )
					: [ c.id ];
				redraw();
			};
			const row = ( c ) => {
				const on = ui.sel.indexOf( c.id ) !== -1;
				const saved = ui.usage && ui.usage[ c.id ] ? ui.usage[ c.id ].length : 0;
				const here = counts[ c.id ] || 0;
				return el( 'li', { class: 'snn-cm-row' + ( on ? ' is-on' : '' ) }, [
					el( 'input', { type: 'checkbox', class: 'snn-cm-check', checked: on, 'aria-label': sprintf( /* translators: %s: class */ __( 'Select %s', 'snn' ), c.name ), on: { click: ( e ) => pick( c, e ) } } ),
					el( 'button', { type: 'button', class: 'snn-cm-row__name', on: { click: ( e ) => pick( c, e ) } }, [
						c.locked ? el( 'span', { class: 'snn-cm-lock', title: __( 'Locked', 'snn' ), text: '🔒' } ) : null,
						el( 'code', { text: '.' + c.name } ),
					] ),
					el( 'span', {
						class: 'snn-cm-use' + ( saved || here ? '' : ' is-none' ),
						title: sprintf( /* translators: 1: pages, 2: blocks */ __( 'Saved pages: %1$d. Blocks on this page: %2$d.', 'snn' ), saved, here ),
						text: saved || here ? String( Math.max( saved, here ) ) : '—',
					} ),
				] );
			};
			const add = el( 'input', { type: 'text', class: 'snn-cm-new is-code', placeholder: __( 'New class name …', 'snn' ), 'aria-label': __( 'New class name', 'snn' ), on: { keydown: ( e ) => {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					const [ name, why ] = G().validName( e.target.value );
					if ( ! name ) {
						ui.error = why;
						redraw();
						return;
					}
					ui.error = '';
					const id = G().create( name, {}, ui.cat !== 'all' && ui.cat !== 'none' ? ui.cat : '' );
					ui.sel = [ id ];
					ui.anchor = id;
				}
			} } } );
			return el( 'section', { class: 'snn-cm-col snn-cm-classes' }, [
				el( 'h3', { class: 'snn-cm-head' }, [
					el( 'span', { text: sprintf( /* translators: 1: shown, 2: all */ __( 'Classes (%1$d of %2$d)', 'snn' ), list.length, s.classes.length ) } ),
					el( 'label', { class: 'snn-cm-all' }, [
						el( 'input', { type: 'checkbox', checked: !! allOn, on: { change: ( e ) => {
							ui.sel = e.target.checked ? list.map( ( c ) => c.id ) : [];
							redraw();
						} } } ),
						__( 'All', 'snn' ),
					] ),
				] ),
				list.length
					? el( 'ul', { class: 'snn-cm-list snn-cm-rows' }, list.map( row ) )
					: el( 'p', { class: 'snn-cm-empty', text: s.classes.length ? __( 'No class matches.', 'snn' ) : __( 'No classes yet. Add one below, or with + Class in a block’s panel.', 'snn' ) } ),
				ui.error ? el( 'p', { class: 'snn-cm-error', role: 'alert', text: ui.error } ) : null,
				add,
			] );
		}

		/* Edit ------------------------------------------------------------- */
		function editColumn( s, byId, counts ) {
			const sel = ui.sel.map( ( id ) => byId[ id ] ).filter( Boolean );
			const head = el( 'h3', { class: 'snn-cm-head', text: sel.length > 1 ? sprintf( /* translators: %d: count */ __( 'Edit (%d)', 'snn' ), sel.length ) : __( 'Edit', 'snn' ) } );
			if ( ! sel.length ) {
				return el( 'section', { class: 'snn-cm-col snn-cm-edit' }, [ head, el( 'p', { class: 'snn-cm-empty', text: __( 'Select a class to edit it. Ctrl or Shift selects several.', 'snn' ) } ) ] );
			}
			const ids = sel.map( ( c ) => c.id );
			const allLocked = sel.every( ( c ) => c.locked );
			const catSelect = el( 'select', { class: 'snn-cm-select', 'aria-label': __( 'Category', 'snn' ), on: { change: ( e ) => G().setCategory( ids, e.target.value ) } }, [
				el( 'option', { value: '', selected: sel.every( ( c ) => ! c.category ) }, [ __( 'Uncategorized', 'snn' ) ] ),
			].concat( s.categories.map( ( cat ) => el( 'option', { value: cat.id, selected: sel.every( ( c ) => c.category === cat.id ) }, [ cat.name ] ) ) ) );
			const actions = el( 'div', { class: 'snn-cm-actions' }, [
				el( 'button', { type: 'button', class: 'snn-cm-btn', on: { click: () => G().setLocked( ids, ! allLocked ) } }, [ allLocked ? __( 'Unlock', 'snn' ) : __( 'Lock', 'snn' ) ] ),
				sel.length === 1 ? el( 'button', { type: 'button', class: 'snn-cm-btn', on: { click: () => {
					const id = G().duplicate( sel[ 0 ].id );
					ui.sel = id ? [ id ] : ui.sel;
				} } }, [ __( 'Duplicate', 'snn' ) ] ) : null,
				el( 'button', { type: 'button', class: 'snn-cm-btn', on: { click: () => exportClasses( ids ) } }, [ __( 'Export', 'snn' ) ] ),
				sel.length === 1 ? el( 'button', { type: 'button', class: 'snn-cm-btn', title: __( 'Copy the styles of this class. A block’s Paste styles takes them too.', 'snn' ), on: { click: () => {
					G().copyStyles( sel[ 0 ].id );
					redraw();
				} } }, [ __( 'Copy styles', 'snn' ) ] ) : null,
				el( 'button', { type: 'button', class: 'snn-cm-btn', disabled: ! G().canPaste() || sel.some( ( c ) => c.locked ), title: __( 'Paste copied styles (from a class or a block). Pasted values win; the rest stays.', 'snn' ), on: { click: () => G().pasteStyles( ids ) } }, [ __( 'Paste styles', 'snn' ) ] ),
				el( 'button', { type: 'button', class: 'snn-cm-btn', disabled: sel.some( ( c ) => c.locked ), on: { click: () => {
					if ( window.confirm( sprintf( /* translators: %d: count */ _n( 'Clear all styles of %d class?', 'Clear all styles of %d classes?', sel.length, 'snn' ), sel.length ) ) ) {
						G().resetStyles( ids );
					}
				} } }, [ __( 'Reset styles', 'snn' ) ] ),
				el( 'button', { type: 'button', class: 'snn-cm-btn is-danger', disabled: sel.some( ( c ) => c.locked ), title: sel.some( ( c ) => c.locked ) ? __( 'Unlock the class to delete it.', 'snn' ) : null, on: { click: () => {
					const n = sel.length;
					const where = sel.reduce( ( t, c ) => t + ( ui.usage && ui.usage[ c.id ] ? ui.usage[ c.id ].length : 0 ), 0 );
					const msg = sprintf( /* translators: 1: count, 2: pages */ _n( 'Move %1$d class to the trash? It is used on %2$d saved page(s); those blocks lose its style until you restore it.', 'Move %1$d classes to the trash? They are used on %2$d saved page(s); those blocks lose their style until you restore them.', n, 'snn' ), n, where );
					if ( window.confirm( msg ) ) {
						G().remove( ids );
						ui.sel = [];
					}
				} } }, [ __( 'Delete', 'snn' ) ] ),
			] );
			const parts = [ head, actions, el( 'label', { class: 'snn-cm-label', text: __( 'Category', 'snn' ) } ), catSelect ];

			if ( sel.length === 1 ) {
				const c = sel[ 0 ];
				const nameInput = el( 'input', { type: 'text', class: 'snn-cm-input is-code', value: c.name, 'aria-label': __( 'Class name', 'snn' ), disabled: c.locked } );
				const nameError = el( 'p', { class: 'snn-cm-error', role: 'alert' } );
				const rename = () => {
					if ( nameInput.value.trim().replace( /^\./, '' ) === c.name ) {
						return;
					}
					const why = G().rename( c.id, nameInput.value );
					nameError.textContent = why || '';
				};
				nameInput.addEventListener( 'keydown', ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						rename();
					}
				} );
				nameInput.addEventListener( 'blur', rename );
				const cssBox = el( 'textarea', { class: 'snn-cm-css', rows: 8, spellcheck: 'false', 'aria-label': __( 'Custom CSS of the class', 'snn' ), placeholder: '%root% {\n  \n}\n%root% > * { }', disabled: c.locked, value: ( c.style && c.style.css ) || '' } );
				cssBox.addEventListener( 'change', () => G().writer( c )( { customCss: cssBox.value } ) );
				// The same code editor as the Style tab's CSS group (highlighting, variables, %root% Tab, lint). It writes
				// when it loses focus, as the textarea did: a write redraws the manager.
				if ( ! c.locked && snn.panel && snn.panel.codeEditor ) {
					window.requestAnimationFrame( () => {
						if ( ! cssBox.isConnected ) {
							return;
						}
						let typed = null;
						const ed = snn.panel.codeEditor( cssBox, snn.data.controls && snn.data.controls.cssEditor, ( v ) => ( typed = v ) );
						if ( ed ) {
							ed.on( 'blur', () => {
								if ( typed !== null && typed !== ( ( c.style && c.style.css ) || '' ) ) {
									G().writer( c )( { customCss: typed } );
								}
							} );
						}
					} );
				}
				const pages = ui.usage && ui.usage[ c.id ] ? ui.usage[ c.id ] : [];
				parts.push(
					el( 'label', { class: 'snn-cm-label', text: __( 'Name', 'snn' ) } ),
					nameInput,
					nameError,
					el( 'div', { class: 'snn-cm-label-row' }, [
						el( 'label', { class: 'snn-cm-label', text: __( 'Custom CSS', 'snn' ) } ),
						// ⤢ opens the class's CSS in the code drawer (wide, or full screen), the same editor as a block's.
						! c.locked && snn.cssDrawer ? el( 'button', { type: 'button', class: 'snn-css-btn snn-css-expand snn-cm-expand', title: __( 'Open in the code drawer', 'snn' ), 'aria-label': __( 'Open the class CSS in the code drawer', 'snn' ), text: '⤢', on: { click: () => {
							snn.cssDrawer.bind( {
								id: 'class:' + c.id,
								read: () => {
									const now = ( ( G().current().classes ) || [] ).find( ( x ) => x.id === c.id );
									return ( now && now.style && now.style.css ) || '';
								},
								value: ( c.style && c.style.css ) || '',
								onChange: ( v ) => G().writer( c )( { customCss: v } ),
								label: '.' + c.name,
								views: false,
								onMove: null,
								note: __( 'Class CSS: %root% is the class. For one view only, write a @media (max-width: …) rule.', 'snn' ),
								hint: __( 'Use %root% for this class. Type r and press Tab to insert it.', 'snn' ),
								sticky: true,
							} );
							snn.cssDrawer.open( 'block' );
						} } } ) : null,
					] ),
					cssBox,
					el( 'p', { class: 'snn-cm-hint', text: __( '%root% is the class. The other values are set in a block’s Style tab with the class active.', 'snn' ) } ),
					el( 'label', { class: 'snn-cm-label', text: __( 'CSS (desktop)', 'snn' ) } ),
					el( 'pre', { class: 'snn-cm-pre', text: G().classCss( c, 'Desktop' ).replace( /\}/g, '}\n' ) || __( '(no styles yet)', 'snn' ) } ),
					el( 'label', { class: 'snn-cm-label', text: __( 'Used on', 'snn' ) } ),
					el( 'ul', { class: 'snn-cm-pages' }, [
						counts[ c.id ] ? el( 'li', { text: sprintf( /* translators: %d: count */ _n( 'This page: %d block', 'This page: %d blocks', counts[ c.id ], 'snn' ), counts[ c.id ] ) } ) : null,
					].concat( pages.map( ( p ) => el( 'li', null, [ p.edit ? el( 'a', { href: p.edit, target: '_blank', rel: 'noopener', text: p.title } ) : p.title ] ) ) ).concat(
						! counts[ c.id ] && ! pages.length ? [ el( 'li', { class: 'snn-cm-empty', text: __( 'Not used on any saved page.', 'snn' ) } ) ] : []
					) )
				);
			}
			return el( 'section', { class: 'snn-cm-col snn-cm-edit' }, parts );
		}

		draw();
		return root;
	}

	snn.classManager = { mount, snapshot, dirty, revert, save };
} )( window.wp );
