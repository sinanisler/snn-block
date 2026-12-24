/**
 * The overview and the list of plugins: counting and scanning in steps, language packs, the text search and the names
 * of the parts of a bar. No build step.
 */
( function () {
	const { __, _n, sprintf } = wp.i18n;
	const api = ( route, data ) => wp.apiFetch( { path: '/snn/v1/translation/' + route, method: 'POST', data: data || {} } );
	const make = ( tag, props, ...children ) => {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children.filter( Boolean ) );
		return node;
	};

	/* The words of the website */

	const counting = document.querySelector( '[data-tr-count]' );
	if ( counting ) {
		( async () => {
			const bar = counting.querySelector( 'progress' );
			try {
				for ( let last = -1; ; ) {
					const now = await api( 'count' );
					bar.max = now.total;
					bar.value = now.done;
					/* translators: 1: counted, 2: all */
					counting.querySelector( 'p' ).textContent = sprintf( __( 'Counting the words of your website: %1$s of %2$s', 'snn' ), now.done.toLocaleString(), now.total.toLocaleString() );
					if ( now.done >= now.total ) {
						window.location.reload();
						return;
					}
					if ( now.done === last ) {
						throw new Error( __( 'Counting stopped. Reload the page to go on.', 'snn' ) );
					}
					last = now.done;
				}
			} catch ( e ) {
				counting.querySelector( 'p' ).textContent = e.message;
			}
		} )();
	}

	/* The names of the parts of a bar */

	const tip = make( 'div', { className: 'snn-tr-tip', hidden: true } );
	document.body.append( tip );
	document.addEventListener( 'pointerover', ( e ) => {
		const part = e.target.closest ? e.target.closest( '[data-tip]' ) : null;
		tip.hidden = ! part;
		if ( part ) {
			tip.textContent = part.dataset.tip;
			const box = part.getBoundingClientRect();
			const left = Math.min( Math.max( 8, box.left + box.width / 2 - tip.offsetWidth / 2 ), window.innerWidth - tip.offsetWidth - 8 );
			tip.style.left = left + 'px';
			tip.style.top = Math.max( 8, box.top - tip.offsetHeight - 8 ) + 'px';
		}
	} );

	/* The memory */

	const forget = document.querySelector( '[data-tr-forget]' );
	if ( forget ) {
		forget.addEventListener( 'click', async () => {
			if ( window.confirm( forget.dataset.trForget ) ) {
				try {
					await api( 'forget', { all: 1 } );
					forget.parentNode.textContent = __( 'Forgotten.', 'snn' );
				} catch ( e ) {
					window.alert( e.message );
				}
			}
		} );
	}

	/* Plugins and themes */

	const line = document.querySelector( '.snn-tr-status-line' );
	if ( ! line ) {
		return;
	}
	const say = ( text, error ) => {
		line.textContent = text;
		line.classList.toggle( 'is-error', !! error );
	};
	const lock = ( on ) => document.querySelectorAll( '[data-tr-scan], [data-tr-scan-all], [data-tr-packs]' ).forEach( ( b ) => ( b.disabled = on ) );
	let busy = false;
	window.addEventListener( 'beforeunload', ( e ) => busy && e.preventDefault() );

	const scan = async ( row, before ) => {
		const name = row.querySelector( 'strong' ).textContent;
		let step = { done: 0, id: 0 };
		do {
			step = await api( 'scan', { doc: row.dataset.doc, from: step.done, id: step.id } );
			/* translators: 1: plugin, 2: files read, 3: all files */
			say( before + sprintf( __( 'Reading %1$s: %2$s of %3$s files', 'snn' ), name, step.done.toLocaleString(), step.total.toLocaleString() ) );
		} while ( ! step.finished );
	};
	const run = async ( work ) => {
		busy = true;
		lock( true );
		try {
			await work();
			busy = false;
			window.location.reload();
		} catch ( e ) {
			busy = false;
			lock( false );
			say( e.message, true );
		}
	};
	document.querySelectorAll( '[data-tr-scan]' ).forEach( ( b ) => b.addEventListener( 'click', () => run( () => scan( b.closest( 'tr' ), '' ) ) ) );
	const all = document.querySelector( '[data-tr-scan-all]' );
	if ( all ) {
		all.addEventListener( 'click', () =>
			run( async () => {
				const rows = document.querySelectorAll( 'tr[data-todo]' );
				for ( let i = 0; i < rows.length; i++ ) {
					await scan( rows[ i ], i + 1 + ' / ' + rows.length + ' · ' );
				}
			} )
		);
	}
	const packs = document.querySelector( '[data-tr-packs]' );
	if ( packs ) {
		packs.addEventListener( 'click', () =>
			run( async () => {
				say( __( 'Getting the language packs from WordPress.org…', 'snn' ) );
				await api( 'packs' );
			} )
		);
	}

	/* Search */

	const form = document.querySelector( '.snn-tr-search' );
	const out = form.querySelector( '.snn-tr-found' );
	const plain = ( text ) => text.replace( /<\/?\d+\/?>/g, '' );
	form.addEventListener( 'submit', async ( e ) => {
		e.preventDefault();
		const s = form.elements.s.value.trim();
		if ( ! s ) {
			return;
		}
		out.textContent = __( 'Searching…', 'snn' );
		try {
			const found = await wp.apiFetch( { path: '/snn/v1/translation/search?s=' + encodeURIComponent( s ) + '&lang=' + form.elements.lang.value } );
			const open = document.querySelectorAll( 'tr[data-todo]' ).length;
			out.replaceChildren(
				make( 'p', {
					textContent:
						/* translators: %d: number of texts */
						( found.length ? sprintf( _n( '%d text found.', '%d texts found.', found.length, 'snn' ), found.length ) : __( 'Nothing found.', 'snn' ) ) +
						/* translators: %d: number of plugins and themes */
						( open ? ' ' + sprintf( _n( '%d active plugin or theme is not scanned, so it was not searched.', '%d active plugins and themes are not scanned or not up to date.', open, 'snn' ), open ) : '' ) +
						( found.length >= 60 ? ' ' + __( 'Only the best 60 are listed: type more of the text to narrow it down.', 'snn' ) : '' ),
				} ),
				make(
					'ul',
					{},
					...found.map( ( f ) =>
						make(
							'li',
							{},
							make(
								'a',
								{ href: f.url },
								make( 'strong', { textContent: plain( f.shown ) } ),
								make( 'span', { textContent: f.target ? plain( f.target ) : __( 'To translate', 'snn' ), className: f.target ? '' : 'is-open', dir: 'auto' } ),
								make( 'em', { textContent: f.name + ' · ' + f.label } )
							)
						)
					)
				)
			);
		} catch ( err ) {
			out.textContent = err.message;
		}
	} );
} )();
