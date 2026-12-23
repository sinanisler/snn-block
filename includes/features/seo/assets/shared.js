/**
 * What the settings screen and the editor panel share: the width of a title in Google's results, the tags one can insert,
 * and opening hours as rows. The width table is the same as SNN_SEO_Checks::width().
 */
( function ( wp ) {
	const { __ } = wp.i18n;
	const WIDTH = 580;
	const SIZES = [ [ /[iljI.,:;|!'’‘]/, 5 ], [ /[ftr()[\]\- ]/, 6.4 ], [ /[mwMW@%–—…&]/, 16.5 ], [ /[\u3000-\u9FFF\uAC00-\uD7AF]/, 20 ], [ /\p{Lu}/u, 13.8 ] ];
	const one = ( c ) => ( SIZES.find( ( s ) => s[ 0 ].test( c ) ) || [ 0, 10.8 ] )[ 1 ];
	const width = ( text ) => Math.round( [ ...( text || '' ) ].reduce( ( n, c ) => n + one( c ), 0 ) );
	const cut = ( s, n ) => ( s.length > n ? s.slice( 0, n ).replace( /\s+\S*$/, '' ) + ' …' : s );
	/** A title as the results show it: cut at a word. */
	const cutTitle = ( text, max = WIDTH ) => {
		if ( width( text ) <= max ) {
			return text;
		}
		let sum = 0;
		let out = '';
		for ( const c of text ) {
			sum += one( c );
			if ( sum > max - 22 ) {
				break;
			}
			out += c;
		}
		return out.replace( /\s+\S*$/, '' ) + ' …';
	};

	const SITE = [ [ 'site_title', __( 'Site title', 'snn' ) ], [ 'site_tagline', __( 'Tagline', 'snn' ) ] ];
	const POST = [ [ 'the_title', __( 'Title', 'snn' ) ], [ 'the_excerpt', __( 'Excerpt or first sentences', 'snn' ) ], [ 'the_category', __( 'First category', 'snn' ) ], [ 'the_author', __( 'Author', 'snn' ) ], [ 'the_date', __( 'Date', 'snn' ) ], ...SITE ];
	const LIST = [ [ 'the_archive_title', __( 'Name of the list', 'snn' ) ], [ 'the_archive_description', __( 'Its description', 'snn' ) ], ...SITE ];
	const TERM = [ [ 'term_name', __( 'Name', 'snn' ) ], [ 'term_description', __( 'Its description', 'snn' ) ], ...SITE ];

	/* Opening hours: "Mo-Fr 08:00-12:00, 13:00-18:00" as seven days with up to two times each, and back. */
	const DAYS = [ [ 'Mo', __( 'Monday', 'snn' ) ], [ 'Tu', __( 'Tuesday', 'snn' ) ], [ 'We', __( 'Wednesday', 'snn' ) ], [ 'Th', __( 'Thursday', 'snn' ) ], [ 'Fr', __( 'Friday', 'snn' ) ], [ 'Sa', __( 'Saturday', 'snn' ) ], [ 'Su', __( 'Sunday', 'snn' ) ] ];
	const KEYS = { mo: 0, tu: 1, di: 1, we: 2, mi: 2, th: 3, do: 3, fr: 4, sa: 5, su: 6, so: 6 };
	/** Seven lists of [ from, to ], or null when the text cannot be shown as rows. */
	const readHours = ( text ) => {
		const out = DAYS.map( () => [] );
		let last = [];
		for ( const part of ( text || '' ).split( /[,;]+/ ).map( ( p ) => p.trim() ).filter( Boolean ) ) {
			const m = part.match( /^(?:([a-z]{2})[a-z.]*\s*(?:[-–—]\s*([a-z]{2})[a-z.]*)?\s+)?(\d{1,2})(?:[:.](\d{2}))?\s*[-–—]\s*(\d{1,2})(?:[:.](\d{2}))?$/i );
			if ( ! m ) {
				return null;
			}
			if ( m[ 1 ] ) {
				const a = KEYS[ m[ 1 ].toLowerCase() ];
				const b = m[ 2 ] ? KEYS[ m[ 2 ].toLowerCase() ] : a;
				if ( a === undefined || b === undefined ) {
					return null;
				}
				last = [];
				for ( let i = a; ; i = ( i + 1 ) % 7 ) {
					last.push( i );
					if ( i === b ) {
						break;
					}
				}
			}
			if ( ! last.length ) {
				return null;
			}
			const time = ( h, n ) => h.padStart( 2, '0' ) + ':' + ( n || '00' );
			last.forEach( ( d ) => out[ d ].push( [ time( m[ 3 ], m[ 4 ] ), time( m[ 5 ], m[ 6 ] ) ] ) );
		}
		return out.some( ( d ) => d.length > 2 ) ? null : out;
	};
	/** Days with the same times next to each other become one: "Mo-Fr 08:00-18:00". */
	const writeHours = ( days ) => {
		const text = days.map( ( d ) => d.filter( ( t ) => t[ 0 ] && t[ 1 ] ).map( ( t ) => t.join( '-' ) ).join( ', ' ) );
		const out = [];
		for ( let i = 0; i < 7; i++ ) {
			if ( ! text[ i ] ) {
				continue;
			}
			let end = i;
			while ( end < 6 && text[ end + 1 ] === text[ i ] ) {
				end++;
			}
			out.push( DAYS[ i ][ 0 ] + ( end > i ? '-' + DAYS[ end ][ 0 ] : '' ) + ' ' + text[ i ] );
			i = end;
		}
		return out.join( ', ' );
	};

	/** Starting points for own data; the tags are filled in by the page. */
	const EXAMPLES = {
		Event: { '@type': 'Event', name: '{the_title}', startDate: '2027-05-01T19:00+02:00', endDate: '2027-05-01T22:00+02:00', location: { '@type': 'Place', name: 'Name', address: 'Street 1, 10115 Berlin' }, description: '{the_excerpt}' },
		JobPosting: { '@type': 'JobPosting', title: '{the_title}', description: '{the_excerpt}', datePosted: '2027-01-15', validThrough: '2027-03-31', employmentType: 'FULL_TIME', hiringOrganization: { '@type': 'Organization', name: '{site_title}' }, jobLocation: { '@type': 'Place', address: { '@type': 'PostalAddress', streetAddress: 'Street 1', postalCode: '10115', addressLocality: 'Berlin', addressCountry: 'DE' } } },
		Recipe: { '@type': 'Recipe', name: '{the_title}', description: '{the_excerpt}', totalTime: 'PT45M', recipeYield: '4', recipeIngredient: [ '500 g flour', '350 ml water' ], recipeInstructions: [ { '@type': 'HowToStep', text: 'Mix.' }, { '@type': 'HowToStep', text: 'Bake.' } ] },
		VideoObject: { '@type': 'VideoObject', name: '{the_title}', description: '{the_excerpt}', thumbnailUrl: 'https://…/picture.jpg', uploadDate: '2027-01-15T08:00+01:00', duration: 'PT2M30S', contentUrl: 'https://…/video.mp4' },
	};

	window.snnSeoShared = { WIDTH, width, cut, cutTitle, SITE, POST, LIST, TERM, DAYS, readHours, writeHours, EXAMPLES };
} )( window.wp );
